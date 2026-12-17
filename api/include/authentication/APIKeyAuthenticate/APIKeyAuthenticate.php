<?php

namespace SpiceCRM\includes\authentication\APIKeyAuthenticate;

use Exception;
use SpiceCRM\includes\authentication\interfaces\AuthenticatorI;
use SpiceCRM\includes\authentication\interfaces\AuthResponse;
use SpiceCRM\includes\authentication\PersonalTokens\PersonalTokenHandler;
use SpiceCRM\includes\authentication\SpiceCRMAuthenticate\SpiceCRMAuthenticate;
use SpiceCRM\includes\SpiceDictionary\database\DBManagerFactory;
use SpiceCRM\includes\ErrorHandlers\UnauthorizedException;
use SpiceCRM\includes\SugarObjects\SpiceConfig;
use SpiceCRM\includes\utils\SecurityUtils;

class APIKeyAuthenticate extends SpiceCRMAuthenticate implements AuthenticatorI
{
    /**
     * @param object $authData contains $onBehalfOfUser (the user to impersonate), $onBehalfOfPersonalToken (the personal token of that user, required when the key enforces impersonation and then replacing $onBehalfOfUser) and, based on $authType, $token
     * @param string $authType
     * @return AuthResponse
     * @throws UnauthorizedException | Exception
     */
    public function authenticate(object $authData, string $authType): AuthResponse
    {
        switch ($authType) {
            case 'token':
                $db = DBManagerFactory::getInstance();
                $now = $db->now();
                $apiKey = $this->encrypt($authData->token->access_token);
                $keyRow = $db->fetchOne("SELECT user_id, enforce_impersonation FROM api_keys WHERE is_active = 1 AND (expire_on IS NULL OR expire_on > $now) AND api_key = '$apiKey'");

                if (!$keyRow) {
                    throw new UnauthorizedException('Invalid API Key', 'InvalidToken');
                }

                $apiUserId = $db->quote($keyRow['user_id']);
                $apiUser = $db->fetchOne("SELECT * FROM users WHERE id = '$apiUserId' AND status = 'Active' AND deleted = 0 AND external_auth_only = 0");

                if (!$apiUser) {
                    throw new UnauthorizedException('Invalid API Key', 'InvalidToken');
                }

                $onBehalfOfUser = $authData->onBehalfOfUser ?? null;
                $onBehalfOfPersonalToken = $authData->onBehalfOfPersonalToken ?? null;
                $enforceImpersonation = $keyRow['enforce_impersonation'] == 1;

                # an enforced key identifies the impersonated user by their personal token alone, x-on-behalf-of is not needed
                if ($enforceImpersonation) {
                    $onBehalfOfUser = $this->getUserNameOfPersonalToken($onBehalfOfPersonalToken);
                }

                # if impersonation is enforced on the key, the api user's own can_impersonate flag is not required
                # but the impersonated user has to consent by handing over one of their personal tokens
                if (!empty($onBehalfOfUser)) {
                    $userId = $this->handleApiKeyImpersonation($apiUser, $onBehalfOfUser, $enforceImpersonation);
                } else {
                    $userId = $apiUser['id'];
                }

                break;
            default:
                throw new UnauthorizedException("Invalid authentication method", 6);
        }

        return $this->generateAuthResponse($userId, $apiUser['id'], !empty($onBehalfOfUser));
    }

    /**
     * the user name of the user the given personal token belongs to
     * @param string|null $personalToken
     * @return string
     * @throws UnauthorizedException when the token is missing, unknown or expired, or its user is not active
     * @throws Exception when a query fails
     */
    private function getUserNameOfPersonalToken(?string $personalToken): string
    {
        $userId = empty($personalToken) ? null : PersonalTokenHandler::getUserIdByToken($personalToken);
        $db = DBManagerFactory::getInstance();
        $user = $userId ? $db->fetchOne("SELECT user_name FROM users WHERE id = '" . $db->quote($userId) . "' AND status = 'Active' AND deleted = 0") : null;

        if (!$user) {
            throw new UnauthorizedException('Invalid API Key', 'InvalidToken');
        }

        return $user['user_name'];
    }

    /**
     * resolve the impersonated user for an API key request, applying the same admin guard as credential-based impersonation; the can_impersonate guard is skipped when impersonation is enforced on the key itself
     * @param array $apiUserRow
     * @param string $impersonatedUsername
     * @param bool $enforced
     * @return string
     * @throws UnauthorizedException | Exception
     */
    private function handleApiKeyImpersonation(array $apiUserRow, string $impersonatedUsername, bool $enforced): string
    {
        $sqlWhere = "status = 'Active' AND deleted = 0";
        $impersonatedUser = $this->resolveImpersonatedUser($apiUserRow, $impersonatedUsername, $sqlWhere, !$enforced);

        if (!$impersonatedUser) {
            throw new UnauthorizedException('Invalid API Key', 'InvalidToken');
        }

        return $impersonatedUser['id'];
    }

    /**
     * encrypt the key
     * @param string $key
     * @return string
     * @throws Exception
     */
    public static function encrypt(string $key): string
    {
                return hash_hmac('sha256', $key, SecurityUtils::getPassphrase());
    }
}