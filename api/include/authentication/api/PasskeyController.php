<?php

namespace SpiceCRM\includes\authentication\api;

use Exception;
use lbuchs\WebAuthn\WebAuthnException;
use Psr\Http\Message\ServerRequestInterface as Request;
use SpiceCRM\includes\authentication\api\controllers\AuthenticateController;
use SpiceCRM\includes\authentication\AuthenticationController;
use SpiceCRM\includes\authentication\PasskeyAuthenticate\PasskeyUtils;
use SpiceCRM\includes\ErrorHandlers\ForbiddenException;
use SpiceCRM\includes\SpiceSlim\SpiceResponse as Response;
use SpiceCRM\includes\SugarObjects\SpiceConfig;

class PasskeyController
{
    /**
     * check that the passkeys of the given user belong to the current user, administrators may change any user's passkeys
     * @param string $userId
     * @return void
     * @throws ForbiddenException when the passkeys belong to another user and the current user is no administrator
     */
    private function checkOwnPasskeys(string $userId): void
    {
        $authController = AuthenticationController::getInstance();
        if ($authController->getCurrentUser()?->id !== $userId && !$authController->isAdmin()) {
            throw new ForbiddenException('Forbidden to change the passkeys of another user.');
        }
    }
    /**
     * generate create args, either for the currently authenticated user's own passkey, or - when
     * systemOwned is set - for a credential deliberately not tied to any Users record (e.g. the secrets
     * vault break glass recovery key), scoped to a freshly generated owner id instead; the chosen owner
     * id is recorded server-side against the issued challenge (not trusted back from the client on
     * processCreate), so a caller can never register a credential under an owner id they weren't issued
     * @param Request $req
     * @param Response $res
     * @param array $args
     * @return Response
     * @throws Exception
     * @throws ForbiddenException when a system-owned passkey is requested by a user who is no administrator
     */
    public function createArgs(Request $req, Response $res, array $args): Response
    {
        $body = $req->getParsedBody();
        $rpId = $body['rpId'];

        if (!empty($body['systemOwned'])) {
            if (!AuthenticationController::getInstance()->isAdmin()) {
                throw (new ForbiddenException('Only administrators may register a system-owned passkey.'))->setErrorCode('notAdmin');
            }
            $params = (object)[
                'userName' => 'system',
                'userDisplayName' => 'System',
                'userId' => SpiceConfig::getInstance()->get('unique_key'),
                'rpId' => $rpId
            ];
        } else {
            $user = AuthenticationController::getInstance()->getCurrentUser();
            $params = (object)[
                'userName' => $user->user_name,
                'userDisplayName' => "$user->first_name $user->last_name",
                'userId' => $user->id,
                'rpId' => $rpId
            ];
        }

        $passkeyAuthenticate = new PasskeyUtils($params->rpId);
        $response = $passkeyAuthenticate->generateCreateArgs($params);

        return $res->withJson($response);
    }

    /**
     * process create passkey, for whichever owner id was recorded against the issued challenge (by
     * createArgs) - never trusts an owner id supplied directly in this request's body, since that would
     * let any authenticated user hijack another account's passkey registration
     * @param Request $req
     * @param Response $res
     * @param array $args
     * @return Response
     * @throws WebAuthnException
     * @throws Exception
     */
    public function processCreate(Request $req, Response $res, array $args): Response
    {
        $params = (object) $req->getParsedBody();

        $passkeyAuthenticate = new PasskeyUtils($params->rpId);
        $response = $passkeyAuthenticate->processCreate($params);

        return $res->withJson($response);
    }

    /**
     * generate get args
     * @param Request $req
     * @param Response $res
     * @param array $args
     * @return Response
     * @throws Exception
     */
    public function getArgs(Request $req, Response $res, array $args): Response
    {
        $params = (object) $req->getParsedBody();

        $passkeyAuthenticate = new PasskeyUtils($params->rpId);
        $response = $passkeyAuthenticate->generateGetArgs($params);
        return $res->withJson($response);
    }

    /**
     * check if the user has a passkey
     * @param Request $req
     * @param Response $res
     * @param array $args
     * @return Response
     * @throws Exception
     */
    public function checkPasskey(Request $req, Response $res, array $args): Response
    {
        $params = (object) $req->getQueryParams();

        $passkeyAuthenticate = new PasskeyUtils($params->rpId);
        $response = $passkeyAuthenticate->getRegistrationByUserId($args['userId'], $params->rpId);
        if (!$response) {
            return $res->withJson(null);
        }
        $metadata = $passkeyAuthenticate->getAuthenticatorMetadata($response->AAGUID);
        return $res->withJson($metadata);
    }

    /**
     * delete the user passkey
     * @param Request $req
     * @param Response $res
     * @param array $args
     * @return Response
     * @throws Exception
     * @throws ForbiddenException when the passkeys belong to another user and the current user is no administrator
     */
    public function removePasskey(Request $req, Response $res, array $args): Response
    {
        $this->checkOwnPasskeys($args['userId']);

        $params = (object) $req->getQueryParams();

        $passkeyAuthenticate = new PasskeyUtils($params->rpId);
        $response = $passkeyAuthenticate->removeUserRegistration($args['userId'], $params->rpId);

        return $res->withJson(!!$response);
    }

    /**
     * list every passkey the user has registered, each with its authenticator metadata
     * @param Request $req
     * @param Response $res
     * @param array $args
     * @return Response
     * @throws Exception
     */
    public function listPasskeys(Request $req, Response $res, array $args): Response
    {
        $params = (object) $req->getQueryParams();

        $passkeyAuthenticate = new PasskeyUtils($params->rpId);
        $registrations = $passkeyAuthenticate->getRegistrationsByUserId($args['userId'], $params->rpId);

        $response = array_map(fn(object $registration): array => [
            'id' => $registration->id,
            'name' => $registration->name,
            'metadata' => $passkeyAuthenticate->getAuthenticatorMetadata($registration->AAGUID),
        ], $registrations);

        return $res->withJson($response);
    }

    /**
     * delete one specific passkey by its own id, leaving the user's other passkeys intact
     * @param Request $req
     * @param Response $res
     * @param array $args
     * @return Response
     * @throws Exception
     * @throws ForbiddenException when the passkey belongs to another user and the current user is no administrator
     */
    public function removePasskeyById(Request $req, Response $res, array $args): Response
    {
        $this->checkOwnPasskeys($args['userId']);

        $params = (object) $req->getQueryParams();

        $passkeyAuthenticate = new PasskeyUtils($params->rpId);
        $response = $passkeyAuthenticate->removeRegistrationById($args['id'], $args['userId']);

        return $res->withJson($response);
    }

    /**
     * rename one of the user's passkeys
     * @param Request $req
     * @param Response $res
     * @param array $args
     * @return Response
     * @throws Exception
     * @throws ForbiddenException when the passkey belongs to another user and the current user is no administrator
     */
    public function renamePasskey(Request $req, Response $res, array $args): Response
    {
        $this->checkOwnPasskeys($args['userId']);

        $params = (object) $req->getParsedBody();

        $passkeyAuthenticate = new PasskeyUtils($params->rpId);
        $response = $passkeyAuthenticate->renamePasskey($args['id'], $args['userId'], $params->name);

        return $res->withJson($response);
    }

    /**
     * store the secrets-vault encryption public key derived client-side for the current user's own
     * passkey, or - when systemOwned is set - for the system-owned break glass passkey instead; never
     * targets any other arbitrary userId, so nobody can plant a public key for another user's account
     * @param Request $req
     * @param Response $res
     * @param array $args
     * @return Response
     * @throws Exception
     * @throws ForbiddenException
     */
    public function setEncryptionPublicKey(Request $req, Response $res, array $args): Response
    {
        $params = (object) $req->getParsedBody();

        if (!empty($params->systemOwned)) {
            if (!AuthenticationController::getInstance()->isAdmin()) {
                throw (new ForbiddenException('Only administrators may set the system-owned passkey\'s public key.'))->setErrorCode('notAdmin');
            }
            $userId = SpiceConfig::getInstance()->get('unique_key');
        } else {
            $userId = AuthenticationController::getInstance()->getCurrentUser()->id;
        }

        $passkeyAuthenticate = new PasskeyUtils($params->rpId);
        $passkeyAuthenticate->setEncryptionPublicKey($userId, $params->rpId, $params->encryptionPublicKey);

        return $res->withStatus(204);
    }

    /**
     * get a user's stored secrets-vault encryption public key, so it can be used to wrap a DEK for them
     * @param Request $req
     * @param Response $res
     * @param array $args
     * @return Response
     * @throws Exception
     */
    public function getEncryptionPublicKey(Request $req, Response $res, array $args): Response
    {
        $params = (object) $req->getQueryParams();

        $passkeyAuthenticate = new PasskeyUtils($params->rpId);
        $response = $passkeyAuthenticate->getEncryptionPublicKey($args['userId'], $params->rpId);

        return $res->withJson($response);
    }

    /**
     * get several users' stored secrets-vault encryption public keys in one request, so a caller
     * wrapping a DEK for multiple recipients does not need one request per recipient
     * @param Request $req
     * @param Response $res
     * @param array $args
     * @return Response
     * @throws Exception
     */
    public function getEncryptionPublicKeys(Request $req, Response $res, array $args): Response
    {
        $params = (object) $req->getParsedBody();

        $passkeyAuthenticate = new PasskeyUtils($params->rpId);
        $response = $passkeyAuthenticate->getEncryptionPublicKeys($params->userIds, $params->rpId);

        return $res->withJson($response);
    }

    /**
     * get the ids of every user eligible to be granted decrypt access to a secret - i.e. every user
     * who has derived and stored a secrets-vault encryption public key
     * @param Request $req
     * @param Response $res
     * @param array $args
     * @return Response
     * @throws Exception
     */
    public function getGrantableUserIds(Request $req, Response $res, array $args): Response
    {
        $params = (object) $req->getQueryParams();

        $passkeyAuthenticate = new PasskeyUtils($params->rpId);
        $response = $passkeyAuthenticate->getGrantableUserIds($params->rpId);

        return $res->withJson($response);
    }
}