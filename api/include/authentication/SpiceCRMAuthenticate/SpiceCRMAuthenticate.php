<?php
/***** SPICE-HEADER-SPACEHOLDER *****/

namespace SpiceCRM\includes\authentication\SpiceCRMAuthenticate;

use Exception;
use SpiceCRM\includes\authentication\AuthenticationController;
use SpiceCRM\includes\authentication\interfaces\AuthenticatorI;
use SpiceCRM\includes\authentication\interfaces\AuthResponse;
use SpiceCRM\includes\ErrorHandlers\ForbiddenException;
use SpiceCRM\includes\ErrorHandlers\SessionExpiredException;
use SpiceCRM\includes\ErrorHandlers\UnauthorizedException;
use SpiceCRM\includes\SpiceBeans\BeanFactory;
use SpiceCRM\includes\SpiceDictionary\database\DBManagerFactory;
use SpiceCRM\includes\SpiceLanguages\SpiceLanguageManager;
use SpiceCRM\includes\SugarObjects\LanguageManager;
use SpiceCRM\includes\SugarObjects\SpiceConfig;
use SpiceCRM\includes\utils\SpiceUtils;
use SpiceCRM\modules\SystemTenants\SystemTenant;
use SpiceCRM\modules\Users\User;

class SpiceCRMAuthenticate implements AuthenticatorI
{
    /**
     * @param object $authData
     * @param string $authType
     * @return AuthResponse
     * @throws SessionExpiredException | Exception | UnauthorizedException
     */
    public function authenticate(object $authData, string $authType): AuthResponse
    {
        $ownerUserId = null;

        switch ($authType) {
            case 'token':
                $userId = $this->handleToken($authData->token->access_token);
                $ownerUserId = $_SESSION['impersonating_user_id'] ?? null;
                break;
            case 'credentials':
                $credentials = $this->handleCredentials($authData->username, $authData->password, $authData->onBehalfOfUser ?? null);
                $userId = $credentials['userId'];
                $ownerUserId = $credentials['ownerUserId'];
                break;
            default:
                throw new UnauthorizedException("Invalid authentication method", 6);
        }

        return $this->generateAuthResponse($userId, $ownerUserId, !empty($ownerUserId));
    }

    /**
     * get the username by id
     * @param string $userId
     * @param string|null $ownerUserId id of the user impersonating $userId, if applicable
     * @param bool $isImpersonated whether $userId was reached through impersonation
     * @return AuthResponse
     * @throws UnauthorizedException
     * @throws Exception
     */
    public function generateAuthResponse(string $userId, ?string $ownerUserId = null, bool $isImpersonated = false): AuthResponse
    {
        $username = DBManagerFactory::getInstance()->getOne("SELECT user_name FROM users WHERE id = '$userId' AND deleted = 0");
        return new AuthResponse($username, $ownerUserId, $isImpersonated);
    }

    /**
     * handle token
     * @throws SessionExpiredException
     * @throws Exception
     */
    public function handleToken(string $token): string
    {
        session_id($token);
        session_start();
        $language = SpiceLanguageManager::getInstance()->getSystemDefaultLanguage();
        $label = LanguageManager::getLabelTranslation('ERR_SESSION_EXPIRED', $language);

        if (!isset($_SESSION['authenticated_user_id'])) {
            throw new SessionExpiredException($label['default'] ?: "Session Expired", 0);
        }

        if (!empty($_SESSION['systemtenant_id']) && (!SystemTenant::isInTenantSystem() || $_SESSION['systemtenant_id'] !== SystemTenant::$currentTenantID)) {
            throw new SessionExpiredException("Session Expired");
        }

        return $_SESSION['authenticated_user_id'];
    }

    /**
     * Handles the authentication with username/password credentials, belonging to the owner. If $onBehalfOfUsername is set, the owner's credentials are verified and the resolved user is the impersonated target instead.
     * @param string $username the owner's username
     * @param string $password the owner's password
     * @param string|null $onBehalfOfUsername the username of the target user to impersonate
     * @return array{userId: string, ownerUserId: ?string} ownerUserId is the owner's id, set only when $onBehalfOfUsername was used
     * @throws UnauthorizedException | Exception
     */
    public function handleCredentials(string $username, string $password, ?string $onBehalfOfUsername = null): array
    {
        $sqlWhere = "status = 'Active' AND deleted = 0 and external_auth_only = 0";
        $ownerUserId = null;

        # authenticate the owner
        $owner = $this->findUserPassword($username, $password, $sqlWhere);

        if (!$owner) {
            throw new UnauthorizedException("Invalid Username/Password combination", 1);
        }

        # Usual case, no impersonation:
        if (empty($onBehalfOfUsername)) {
            $row = $owner;
        } else {
            # fetch the user impersonated by the owner, enforcing can_impersonate and not-admin
            $row = $this->resolveImpersonatedUser($owner, $onBehalfOfUsername, $sqlWhere);
            $ownerUserId = $owner['id'];
        }

        if (!$row) {
            throw new UnauthorizedException("Invalid Username/Password combination", 1);
        }

        return ['userId' => $row['id'], 'ownerUserId' => $ownerUserId];
    }

    /**
     * fetch the user to impersonate, an admin only while admins log in as regular user; the impersonator's can_impersonate flag is only checked when $requireCanImpersonate is true
     * @param array $impersonatingUserRow
     * @param string $impersonatedUsername
     * @param string $sqlWhere
     * @param bool $requireCanImpersonate
     * @return array|null
     * @throws Exception
     */
    protected function resolveImpersonatedUser(array $impersonatingUserRow, string $impersonatedUsername, string $sqlWhere, bool $requireCanImpersonate = true): ?array
    {
        if ($requireCanImpersonate && $impersonatingUserRow['can_impersonate'] != 1) {
            return null;
        }

        $impersonatedUser = $this->getUser($impersonatedUsername, $sqlWhere);

        # an admin target is allowed while admins log in as regular user, the impersonated session never becomes admin
        $isAdminLoginAsAdmin = SpiceConfig::getInstance()->get('session.admin_login_as') === AuthenticationController::ADMIN_LOGIN_AS_ADMIN;

        if (!$impersonatedUser || ($isAdminLoginAsAdmin && $this->isRowAdmin($impersonatedUser))) {
            return null;
        }

        return $impersonatedUser;
    }

    /**
     * get the database row of the user the owner is allowed to impersonate
     * @param string $ownerUserId id of the user that wants to impersonate
     * @param string $targetUserId id of the user to be impersonated
     * @return array
     * @throws ForbiddenException | Exception
     */
    public function getImpersonationTargetById(string $ownerUserId, string $targetUserId): array
    {
        $db = DBManagerFactory::getInstance();
        $sqlWhere = "status = 'Active' AND deleted = 0";

        $owner = $db->fetchOne("SELECT * FROM users WHERE id = '" . $db->quote($ownerUserId) . "' AND $sqlWhere");
        $target = $db->fetchOne("SELECT user_name FROM users WHERE id = '" . $db->quote($targetUserId) . "' AND $sqlWhere");

        $targetRow = $owner && $target ? $this->resolveImpersonatedUser($owner, $target['user_name'], $sqlWhere) : null;

        if (!$targetRow) {
            throw new ForbiddenException('User can not be impersonated');
        }

        return $targetRow;
    }

    /**
     * mirrors User::isAdmin() for a raw database row
     * @param array $userRow
     * @return bool
     */
    protected function isRowAdmin(array $userRow): bool
    {
        return $userRow['is_admin'] == 1;
    }

    /**
     * create the session for the user, store the authentication issuer and the admin flags
     * @param User $userObj
     * @param string $issuer authenticator type used to authenticate the user
     * @return string session_id
     * @throws Exception
     */
    public static function createSession(User $userObj, string $issuer = 'SpiceCRM'): string
    {
        session_start();

        $_SESSION['is_valid_session'] = true;
        $_SESSION['ip_address'] = SpiceUtils::getClientIP();
        $_SESSION['user_id'] = $userObj->id;
        $_SESSION['type'] = 'user';
        $_SESSION['KREST'] = true;

        $_SESSION['authenticated_user_id'] = $userObj->id;
        $_SESSION['authenticated_user_name'] = $userObj->user_name;
        $_SESSION['unique_key'] = SpiceConfig::getInstance()->config['unique_key'];

        $_SESSION['systemtenant_id'] = SystemTenant::$currentTenantID;

        $_SESSION['issuer'] = $issuer;
        $_SESSION['impersonating_user_id'] = AuthenticationController::getInstance()->getImpersonatingUserId();
        $_SESSION['can_be_admin'] = $userObj->canBeAdmin();
        # an admin works as regular user until switching to admin with re-authentication unless configured otherwise
        $_SESSION['is_admin'] = $_SESSION['can_be_admin']
            && SpiceConfig::getInstance()->get('session.admin_login_as') === AuthenticationController::ADMIN_LOGIN_AS_ADMIN;

        $userObj->applySessionAdminMask();

        $token = session_id();

        $accessLog = BeanFactory::getBean('UserAccessLogs');
        $accessLog->addRecord('loginsuccess', $userObj->user_name);

        return $token;
    }

    /**
     * @param string $username
     * @param string $sqlWhere
     * @return array|false
     * @throws Exception
     */
    public function getUser(string $username, string $sqlWhere) {

        $db = DBManagerFactory::getInstance();

        return $db->fetchOne(sprintf("SELECT * from users where user_name='%s' AND $sqlWhere", $db->quote($username)));
    }


    /** find the user password
     * @param string $name
     * @param string $password
     * @param string $where
     * @return array|false
     */
    public function findUserPassword(string $name, string $password, string $where = '') # : array|boolean
    {
        return User::findUserPassword($name, $password, $where);
    }
}