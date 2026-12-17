<?php
/***** SPICE-HEADER-SPACEHOLDER *****/

namespace SpiceCRM\modules\Secrets;

use SpiceCRM\includes\SpiceBeans\api\handlers\SpiceBeanHandler;
use SpiceCRM\includes\SpiceBeans\BeanFactory;
use SpiceCRM\includes\SpiceBeans\SpiceBean;
use SpiceCRM\includes\SpiceDictionary\database\DBManagerFactory;

class Secret extends SpiceBean
{
    /**
     * save the secret, then apply any decrypt grants passed in via the non-db "grants" json field -
     * a json array of {userId, wrappedDek, dekIv, ephemeralPublicKey}, already encrypted client-side,
     * so this bean never sees a plaintext secret or DEK
     * @param bool $check_notify
     * @param bool $fts_index_bean
     * @return bool
     * @throws \Exception
     */
    public function save($check_notify = false, $fts_index_bean = true)
    {
        $grants = $this->grants;
        $this->grants = null;

        $ret = parent::save($check_notify, $fts_index_bean);

        if (!empty($grants)) {
            foreach (json_decode($grants) as $grant) {
                $this->addGrant($grant->userId, $grant->wrappedDek, $grant->dekIv, $grant->ephemeralPublicKey);
            }
        }

        return $ret;
    }

    /**
     * apply decrypt grants already wrapped client-side and save, so Secret::save() turns them into
     * grants on the "users" relationship
     * @param array $grants array of {userId, wrappedDek, dekIv, ephemeralPublicKey}
     * @return void
     * @throws \Exception
     */
    public function applyGrants(array $grants): void
    {
        $this->grants = json_encode($grants);
        $this->save();
    }

    /**
     * revoke a user's decrypt grant on this secret, without touching the ciphertext or anyone else's grant
     * @param string $userId
     * @return void
     */
    public function revokeGrant(string $userId): void
    {
        $this->load_relationship('users');
        $this->users->delete($this->id, $userId);
    }

    /**
     * get the wrapped DEK grant row for a given user on this secret
     * @param string $userId
     * @return array|null
     */
    public function getGrant(string $userId): ?array
    {
        $db = DBManagerFactory::getInstance();
        $secretIdQuoted = $db->quote($this->id);
        $userIdQuoted = $db->quote($userId);

        $row = $db->fetchOne("SELECT wrapped_dek, dek_iv, ephemeral_public_key FROM secrets_users WHERE secret_id = '$secretIdQuoted' AND user_id = '$userIdQuoted' AND deleted = 0");
        return $row ?: null;
    }

    /**
     * get this secret's own system-wide break glass grant, stored directly on its own break_glass_*
     * fields rather than through the "users" relationship, since the break glass key isn't tied to
     * any Users record
     * @return array|null null if this secret has no break glass grant (e.g. it predates one being registered)
     */
    public function getBreakGlassGrant(): ?array
    {
        if (empty($this->break_glass_wrapped_dek)) {
            return null;
        }

        return [
            'wrapped_dek' => $this->break_glass_wrapped_dek,
            'dek_iv' => $this->break_glass_dek_iv,
            'ephemeral_public_key' => $this->break_glass_ephemeral_public_key,
        ];
    }

    /**
     * the secrets the given user created or holds a decrypt grant for, sorted by name and mapped to their
     * REST array representation with the "users" relationship resolved
     * @param string $userId
     * @return array
     */
    public function getAccessibleSecrets(string $userId): array
    {
        $userIdQuoted = $this->db->quote($userId);
        $where = "secrets.created_by = '$userIdQuoted' OR secrets.id IN (SELECT secret_id FROM secrets_users WHERE user_id = '$userIdQuoted' AND deleted = 0)";

        $beanHandler = new SpiceBeanHandler();
        return array_map(
            fn(Secret $secret) => self::withoutEncryptedData($beanHandler->mapBeanToArray('Secrets', $secret)),
            $this->get_full_list('secrets.name', "($where)") ?: []
        );
    }

    /**
     * remove the ciphertext, the break glass grant and every grantee's wrapped DEK from a mapped secret
     * @param array $secretData
     * @return array
     */
    private static function withoutEncryptedData(array $secretData): array
    {
        $grantFields = ['wrapped_dek', 'dek_iv', 'ephemeral_public_key'];
        $secretFields = ['secret', 'iv', 'grants', 'break_glass_wrapped_dek', 'break_glass_dek_iv', 'break_glass_ephemeral_public_key'];
        $secretData = array_diff_key($secretData, array_flip(array_merge($secretFields, $grantFields)));

        foreach ($secretData['users']['beans'] ?? [] as $userId => $userData) {
            $secretData['users']['beans']->$userId = array_diff_key($userData, array_flip($grantFields));
        }
        return $secretData;
    }

    /**
     * re-retrieve this secret fresh and map it to its REST array representation with relationships
     * resolved, so a caller can hand a mutation's result straight back to the frontend
     * @return array
     */
    public function toFreshRestArray(): array
    {
        $fresh = BeanFactory::getBean('Secrets', $this->id);
        return (new SpiceBeanHandler())->mapBeanToArray('Secrets', $fresh);
    }

    /**
     * add a decrypt grant on the "users" relationship via the dictionary link, so wrapped_dek/dek_iv/
     * ephemeral_public_key are persisted through the relationship's own rel_fields rather than raw SQL
     * against the join table; the link itself is a no-op if this user is already granted
     * @param string $userId
     * @param string $wrappedDek
     * @param string $dekIv
     * @param string $ephemeralPublicKey the one-time public key used for this grant's ECDH wrap
     * @return void
     */
    private function addGrant(string $userId, string $wrappedDek, string $dekIv, string $ephemeralPublicKey): void
    {
        $this->load_relationship('users');
        $this->users->add($userId, [
            'wrapped_dek' => $wrappedDek,
            'dek_iv' => $dekIv,
            'ephemeral_public_key' => $ephemeralPublicKey,
        ]);
    }
}
