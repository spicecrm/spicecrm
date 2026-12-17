<?php

namespace SpiceCRM\includes\authentication\PasskeyAuthenticate;

use DateInterval;
use lbuchs\WebAuthn\Binary\ByteBuffer;
use lbuchs\WebAuthn\WebAuthn;
use lbuchs\WebAuthn\WebAuthnException;
use SpiceCRM\includes\authentication\AuthenticationController;
use SpiceCRM\includes\ErrorHandlers\Exception;
use SpiceCRM\includes\SpiceBeans\BeanFactory;
use SpiceCRM\includes\SpiceDictionary\database\DBManager;
use SpiceCRM\includes\SpiceDictionary\database\DBManagerFactory;
use SpiceCRM\includes\SugarObjects\SpiceConfig;
use SpiceCRM\includes\TimeDate;
use SpiceCRM\includes\utils\SpiceUtils;
use SpiceCRM\modules\Users\User;

class PasskeyUtils
{
    /**
     * fixed app-specific salt evaluated by the WebAuthn prf extension; the same passkey always
     * returns the same output for this salt, which the frontend uses to derive the secrets-vault
     * encryption keypair deterministically, without ever storing a private key
     */
    private const SECRETS_PRF_SALT = 'spicecrm-secrets-vault-v1';

    /**
     * @var WebAuthn holds an instance of the WebAuthn library
     */
    public WebAuthn $webAuthn;
    /**
     * @var object the config params of the WebAuthn library
     */
    public object $config;
    /**
     * @var DBManager database instance
     */
    private DBManager $db;

    public function __construct(string $rpId)
    {
        $this->initialize($rpId);
    }

    /**
     * generate create passkey arguments
     * @param $params
     * @return object
     * @throws \Exception
     */
    public function generateCreateArgs($params): object
    {
        $createArgs = $this->webAuthn->getCreateArgs($params->userId, $params->userName, $params->userDisplayName, 60 * 4, $this->config->requireResidentKey, $this->config->userVerification, $this->config->crossPlatformAttachment);

        $this->addPrfExtension($createArgs->publicKey);

        $createArgs->secret = $this->saveChallenge($createArgs->publicKey->timeout, $params->userId);

        return $createArgs;
    }

    /**
     * create a new registration for the generated passkey, owned by whichever owner id was recorded
     * against this create challenge when it was issued (generateCreateArgs) - never trusts an owner id
     * supplied by the caller directly, since that would let any authenticated user hijack another
     * account's passkey registration by simply naming its user id
     * @param $params
     * @return array
     * @throws WebAuthnException
     */
    public function processCreate($params): array
    {
        $ownerId = $this->getChallengeOwnerId($params->secret) ?? AuthenticationController::getInstance()->getCurrentUser()->id;

        /** @var User $ownerUser */
        $ownerUser = BeanFactory::getBean('Users', $ownerId);
        $ownerName = $ownerUser ? $ownerUser->user_name : 'system';
        $ownerDisplayName = $ownerUser ? "$ownerUser->first_name $ownerUser->last_name" : 'System';

        $clientDataJSON = !empty($params->clientDataJSON) ? base64_decode($params->clientDataJSON) : null;
        $attestationObject = !empty($params->attestationObject) ? base64_decode($params->attestationObject) : null;
        $challenge = $this->getChallenge($params->secret);

        $data = $this->webAuthn->processCreate($clientDataJSON, $attestationObject, $challenge, $this->config->userVerification === 'required', true, false);

        $data->userId = $ownerId;
        $data->userName = $ownerName;
        $data->userDisplayName = $ownerDisplayName;

        $name = $params->name ?? '';
        $id = $this->registerUser($data, $name);

        return [
            'success' => true,
            'rootValid' => $data->rootValid,
            'id' => $id,
            'name' => $name,
            'metadata' => $this->getAuthenticatorMetadata(base64_decode($data->AAGUID)),
            // base64-encoded by registerUser() above; lets a caller that isn't tied to any Users record
            // (e.g. the break glass recovery key) identify this exact credential on its own later, without
            // needing to look it up by an owning user id
            'credentialId' => $data->credentialId,
        ];
    }

    /**
     * generate a challenge and temporarily save it until the next request, recording the owner id it was
     * issued for (only meaningful for create challenges - a get/login challenge has no owner to record)
     * used for the request pairs (createArgs, processCreate) and (getArgs, processGet)
     * @param int $timeout in milliseconds
     * @param string|null $ownerId the user id (or system-generated id) this challenge is being issued to register a passkey for
     * @return string
     * @throws Exception
     * @throws \Exception
     */
    private function saveChallenge(int $timeout, ?string $ownerId = null): string
    {
        $challenge = ($this->webAuthn->getChallenge())->getHex();
        $now = TimeDate::getInstance()->getNow();
        $challengeHash = md5($challenge);

        $db = DBManagerFactory::getInstance();
        $db->insertQuery('authentication_passkey_challenges', [
            'id' => SpiceUtils::createGuid(),
            'challenge' => $challenge,
            'challenge_hash' => $challengeHash,
            'owner_id' => $ownerId,
            'expire_in' => TimeDate::getInstance()->asDb(
                $now->add(DateInterval::createFromDateString("$timeout milliseconds"))
            )
        ]);

        return $challengeHash;
    }

    /**
     * get the owner id recorded against a create challenge when it was issued, without consuming the
     * challenge row - must be called before getChallenge(), which deletes the row as soon as it's read
     * @param string $challengeHash
     * @return string|null
     * @throws \Exception
     */
    private function getChallengeOwnerId(string $challengeHash): ?string
    {
        $db = DBManagerFactory::getInstance();
        $challengeHashQuoted = $db->quote($challengeHash);

        $ownerId = $db->getOne("SELECT owner_id FROM authentication_passkey_challenges WHERE challenge_hash = '$challengeHashQuoted' AND expire_in > " . $db->now());
        return $ownerId ?: null;
    }

    /**
     * get stored challenge only once and remove its file
     * If the challenge is expired then return null
     * @param string $challengeHash
     * @return ByteBuffer|null
     * @throws WebAuthnException
     * @throws \Exception
     */
    public function getChallenge(string $challengeHash): ?ByteBuffer
    {
        $db = DBManagerFactory::getInstance();
        $challengeHashQuoted = $db->quote($challengeHash);

        $challenge = (string) $db->getOne("SELECT challenge FROM authentication_passkey_challenges WHERE challenge_hash = '$challengeHashQuoted' AND expire_in > " . $db->now());
        if (!$challenge) return null;

        $db->query("DELETE FROM authentication_passkey_challenges WHERE challenge_hash = '$challengeHashQuoted' OR expire_in < " . $db->now());

        return ByteBuffer::fromHex($challenge);
    }

    /**
     * generate get arguments
     * @param $params
     * @return object
     * @throws \Exception
     */
    public function generateGetArgs($params): object
    {
        $ids = [];

        if (!empty($params->username)) {
            /** @var User $user */
            $user = BeanFactory::newBean('Users');
            $user = $user->findByUserName($params->username);
            if ($user) {
                // offer every passkey this user has registered, not just one, so login succeeds
                // regardless of which device/authenticator they have to hand
                $ids = array_merge($ids, $this->getAllCredentialIdsByUserId($user->id, $params->rpId));
            }
        }

        // the system-wide secrets vault break glass credential is only offered when the caller
        // explicitly asks for it - it isn't tied to any Users record, so including it unconditionally
        // would let it collide with a personal credential registered on the same physical authenticator,
        // with no way for the caller to tell which one an assertion actually came from
        $requestBreakGlass = !empty($params->breakGlass);

        // usernameless login: without a scoped credential id, a non-resident/non-discoverable
        // security key has nothing to check itself against, so offer every registered credential
        // id for this relying party - the physical key only recognizes and asserts its own; system-owned
        // registrations (e.g. the break glass credential) are excluded from this blanket scan unless
        // explicitly requested above
        if (empty($ids)) {
            $systemOwnerId = SpiceConfig::getInstance()->get('unique_key');
            $ids = $this->getAllCredentialIdsByRpId($params->rpId, $requestBreakGlass ? null : $systemOwnerId);
        }

        // also append the break glass credential by its own known id, covering the case where it was
        // requested but $ids was already non-empty (e.g. a username-scoped login) and so skipped the
        // blanket scan above entirely; array_unique covers the case where the scan already picked it up
        if ($requestBreakGlass) {
            $breakGlassCredentialId = SpiceConfig::getInstance()->get('system.decryption_break_glass_credential_id');
            if (!empty($breakGlassCredentialId)) {
                $ids[] = base64_decode($breakGlassCredentialId);
                $ids = array_values(array_unique($ids));
            }
        }

        $getArgs = $this->webAuthn->getGetArgs($ids, 60 * 4, true, true, true, true, true, $this->config->userVerification);
        $getArgs->publicKey->mediation = 'conditional';

        $this->addPrfExtension($getArgs->publicKey);

        $getArgs->secret = $this->saveChallenge($getArgs->publicKey->timeout);

        return $getArgs;
    }

    /**
     * request evaluation of the prf extension with this app's fixed salt, so the frontend can derive
     * the secrets-vault encryption keypair from the returned output; a no-op on authenticators that
     * don't support prf (they simply omit it from clientExtensionResults)
     * @param object $publicKey the publicKey options object (createArgs or getArgs), modified in place
     * @return void
     */
    private function addPrfExtension(object $publicKey): void
    {
        if (empty($publicKey->extensions)) {
            $publicKey->extensions = new \stdClass();
        }
        $publicKey->extensions->prf = new \stdClass();
        $publicKey->extensions->prf->eval = new \stdClass();
        $publicKey->extensions->prf->eval->first = new ByteBuffer(self::SECRETS_PRF_SALT);
    }

    /**
     * get registration by user id
     * @param string $userId
     * @param string $rpId
     * @return object|null
     */
    public function getRegistrationByUserId(string $userId, string $rpId): ?object
    {
        $rpId = $this->db->quote($rpId);
        $userId = $this->db->quote($userId);
        $registration = $this->db->fetchOne("SELECT * FROM authentication_passkeys WHERE relying_party = '$rpId' AND user_id = '$userId'");
        if (!$registration) return null;
        return $this->decodeRegistration(
            json_decode($registration['registration_data'])
        );
    }

    /**
     * get the (raw, decoded) credential ids of every passkey registered for this relying party, regardless of user
     * @param string $rpId
     * @param string|null $excludeUserId a user id to leave out, e.g. the system owner id credentials like
     * the break glass one are registered under, when one wasn't explicitly requested
     * @return string[]
     */
    public function getAllCredentialIdsByRpId(string $rpId, ?string $excludeUserId = null): array
    {
        $rpIdQuoted = $this->db->quote($rpId);
        $sql = "SELECT credential_id FROM authentication_passkeys WHERE relying_party = '$rpIdQuoted'";

        if ($excludeUserId !== null) {
            $excludeUserIdQuoted = $this->db->quote($excludeUserId);
            $sql .= " AND user_id != '$excludeUserIdQuoted'";
        }

        $rows = $this->db->fetchAll($sql) ?: [];
        return array_map(fn(array $row) => base64_decode($row['credential_id']), $rows);
    }

    /**
     * get the (raw, decoded) credential ids of every passkey this user has registered for this relying party
     * @param string $userId
     * @param string $rpId
     * @return string[]
     */
    public function getAllCredentialIdsByUserId(string $userId, string $rpId): array
    {
        $userIdQuoted = $this->db->quote($userId);
        $rpIdQuoted = $this->db->quote($rpId);
        $rows = $this->db->fetchAll("SELECT credential_id FROM authentication_passkeys WHERE relying_party = '$rpIdQuoted' AND user_id = '$userIdQuoted'") ?: [];
        return array_map(fn(array $row) => base64_decode($row['credential_id']), $rows);
    }

    /**
     * get every passkey this user has registered for this relying party
     * @param string $userId
     * @param string $rpId
     * @return object[] each decoded like getRegistrationByUserId(), plus its own id and name
     */
    public function getRegistrationsByUserId(string $userId, string $rpId): array
    {
        $rpIdQuoted = $this->db->quote($rpId);
        $userIdQuoted = $this->db->quote($userId);
        $rows = $this->db->fetchAll("SELECT * FROM authentication_passkeys WHERE relying_party = '$rpIdQuoted' AND user_id = '$userIdQuoted'") ?: [];

        return array_map(function (array $row): object {
            $registration = $this->decodeRegistration(json_decode($row['registration_data']));
            $registration->id = $row['id'];
            $registration->name = $row['name'];
            return $registration;
        }, $rows);
    }

    /**
     * store this user's secrets-vault encryption public key against their existing passkey registration
     * @param string $userId
     * @param string $rpId
     * @param string $encryptionPublicKey base64-encoded public key, derived client-side from the prf output
     * @return void
     */
    public function setEncryptionPublicKey(string $userId, string $rpId, string $encryptionPublicKey): void
    {
        $userIdQuoted = $this->db->quote($userId);
        $rpIdQuoted = $this->db->quote($rpId);
        $keyQuoted = $this->db->quote($encryptionPublicKey);

        $this->db->query("UPDATE authentication_passkeys SET encryption_public_key = '$keyQuoted' WHERE user_id = '$userIdQuoted' AND relying_party = '$rpIdQuoted'");
    }

    /**
     * get a user's stored secrets-vault encryption public key
     * @param string $userId
     * @param string $rpId
     * @return string|null null if the user has no passkey registration or hasn't derived a key yet
     */
    public function getEncryptionPublicKey(string $userId, string $rpId): ?string
    {
        $userIdQuoted = $this->db->quote($userId);
        $rpIdQuoted = $this->db->quote($rpId);

        $key = $this->db->getOne("SELECT encryption_public_key FROM authentication_passkeys WHERE user_id = '$userIdQuoted' AND relying_party = '$rpIdQuoted'");
        return !empty($key) ? $key : null;
    }

    /**
     * get several users' stored secrets-vault encryption public keys in one query, so a caller
     * wrapping a DEK for multiple recipients does not need one request per recipient
     * @param array $userIds
     * @param string $rpId
     * @return array<string, string> keyed by userId; a userId with no stored key is omitted
     */
    public function getEncryptionPublicKeys(array $userIds, string $rpId): array
    {
        if (empty($userIds)) {
            return [];
        }

        $rpIdQuoted = $this->db->quote($rpId);
        $userIdsQuoted = implode(',', array_map(fn(string $userId) => "'" . $this->db->quote($userId) . "'", $userIds));

        $rows = $this->db->fetchAll("SELECT user_id, encryption_public_key FROM authentication_passkeys WHERE user_id IN ($userIdsQuoted) AND relying_party = '$rpIdQuoted' AND encryption_public_key IS NOT NULL");

        $keysByUserId = [];
        foreach ($rows as $row) {
            $keysByUserId[$row['user_id']] = $row['encryption_public_key'];
        }
        return $keysByUserId;
    }

    /**
     * get the ids of every user who has derived and stored a secrets-vault encryption public key -
     * i.e. every user eligible to be granted decrypt access to a secret
     * @param string $rpId
     * @return string[]
     */
    public function getGrantableUserIds(string $rpId): array
    {
        $rpIdQuoted = $this->db->quote($rpId);

        $rows = $this->db->fetchAll("SELECT DISTINCT user_id FROM authentication_passkeys WHERE relying_party = '$rpIdQuoted' AND encryption_public_key IS NOT NULL");
        return array_map(fn(array $row) => $row['user_id'], $rows);
    }

    /**
     * remove user registration
     * @param string $userId
     * @param string $rpId
     * @return bool|resource
     */
    public function removeUserRegistration(string $userId, string $rpId)
    {
        $userId = $this->db->quote($userId);
        $rpId = $this->db->quote($rpId);

        return $this->db->query("DELETE FROM authentication_passkeys WHERE relying_party = '$rpId' AND user_id = '$userId'");
    }

    /**
     * remove one specific passkey registration of the user by its own id, leaving this user's other passkeys intact
     * @param string $id
     * @param string $userId
     * @return bool
     */
    public function removeRegistrationById(string $id, string $userId): bool
    {
        $idQuoted = $this->db->quote($id);
        $userIdQuoted = $this->db->quote($userId);

        return !!$this->db->query("DELETE FROM authentication_passkeys WHERE id = '$idQuoted' AND user_id = '$userIdQuoted'");
    }

    /**
     * rename one of this user's passkeys
     * @param string $id
     * @param string $userId
     * @param string $name
     * @return bool
     */
    public function renamePasskey(string $id, string $userId, string $name): bool
    {
        $idQuoted = $this->db->quote($id);
        $userIdQuoted = $this->db->quote($userId);
        $nameQuoted = $this->db->quote($name);

        return !!$this->db->query("UPDATE authentication_passkeys SET name = '$nameQuoted' WHERE id = '$idQuoted' AND user_id = '$userIdQuoted'");
    }

    /**
     * get registration by credential id
     * @param string $credentialId
     * @param string $rpId
     * @return object|null
     */
    public function getRegistrationByCredentialId(string $credentialId, string $rpId): ?object
    {
        $rpId = $this->db->quote($rpId);
        $credentialId = $this->db->quote(base64_encode($credentialId));

        $registration = $this->db->fetchOne("SELECT * FROM authentication_passkeys WHERE relying_party = '$rpId' AND credential_id = '$credentialId'");
        if (!$registration) return null;
        return $this->decodeRegistration(
            json_decode($registration['registration_data'])
        );
    }

    /**
     * decode registration
     * @param $registration
     * @return object
     */
    private function decodeRegistration($registration): object
    {
        $registration->credentialId = base64_decode($registration->credentialId);
        $registration->AAGUID = base64_decode($registration->AAGUID);
        return $registration;
    }

    /**
     * create and save a new user registration, alongside any passkeys the user already has -
     * a user may register several passkeys (e.g. one per device)
     * @param $data
     * @param string $name a user-chosen label for this passkey; the column is NOT NULL, so an empty
     * string (not null) is stored when the caller doesn't supply one
     * @return string the id of the newly created registration
     * @throws \Exception
     */
    private function registerUser($data, string $name = ''): string
    {
        $data->credentialId = base64_encode($data->credentialId);
        $data->AAGUID = base64_encode($data->AAGUID);
        $id = SpiceUtils::createGuid();
        $entry = [
            'id' => $id,
            'user_id' => $data->userId,
            'relying_party' => $data->rpId,
            'registration_data' => $data,
            'credential_id' => $data->credentialId,
            'name' => $name
        ];

        $this->db->insertQuery('authentication_passkeys', $entry);

        return $id;
    }

    /**
     * initialize a new authenticator instance and load the config
     * @throws WebAuthnException
     */
    private function initialize(string $rpId): void
    {
        $this->webAuthn = new WebAuthn('SpiceCRM WebAuthn', $rpId);
        $this->config = SpiceConfig::getInstance()->get('authentication.passkey') ?? new \stdClass();
        $this->db = DBManagerFactory::getInstance();
    }

    /**
     * get authenticator metadata, falling back to a generic entry if the aaguid isn't in aaguid.json
     * @param string $aaGuid
     * @return object
     */
    public function getAuthenticatorMetadata(string $aaGuid): object
    {
        $aaGuidList = json_decode(file_get_contents(__DIR__ . DIRECTORY_SEPARATOR . 'metadata' . DIRECTORY_SEPARATOR . 'aaguid.json'));
        $hex = bin2hex($aaGuid);
        $guid = join('-', [substr($hex, 0, 8), substr($hex, 8, 4), substr($hex, 12, 4), substr($hex, 16, 4), substr($hex, 20) ]);
        return $aaGuidList->$guid ?? (object) ['name' => 'Unrecognized Authenticator'];
    }
}