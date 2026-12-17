<?php
/***** SPICE-SUGAR-HEADER-SPACEHOLDER *****/

namespace SpiceCRM\includes\authentication;

use SpiceCRM\includes\authentication\GoogleAuthenticate\GoogleAuthenticate;
use SpiceCRM\includes\authentication\interfaces\AccessUtilsI;
use SpiceCRM\includes\authentication\interfaces\AuthenticatorI;
use SpiceCRM\includes\authentication\interfaces\AuthResponse;
use SpiceCRM\includes\authentication\LDAPAuthenticate\LDAPAuthenticate;
use SpiceCRM\includes\authentication\OAuth2Authenticate\OAuth2Authenticate;
use SpiceCRM\includes\authentication\SpiceCRMAuthenticate\SpiceCRM2FAUtils;
use SpiceCRM\includes\authentication\SpiceCRMAuthenticate\SpiceCRMAccessUtils;
use SpiceCRM\includes\authentication\SpiceCRMAuthenticate\SpiceCRMAuthenticate;
use SpiceCRM\includes\authentication\SpiceCRMAuthenticate\SpiceCRMPasswordUtils;
use SpiceCRM\includes\ErrorHandlers\BadRequestException;
use SpiceCRM\includes\ErrorHandlers\Exception;
use SpiceCRM\includes\ErrorHandlers\ForbiddenException;
use SpiceCRM\includes\ErrorHandlers\NotFoundException;
use SpiceCRM\includes\ErrorHandlers\ServiceUnavailableException;
use SpiceCRM\includes\ErrorHandlers\UnauthorizedException;
use SpiceCRM\includes\LogicHook\LogicHook;
use SpiceCRM\includes\RESTManager;
use SpiceCRM\includes\SpiceBeans\api\handlers\SpiceBeanHandler;
use SpiceCRM\includes\SpiceBeans\BeanFactory;
use SpiceCRM\includes\SpiceBeans\SpiceBean;
use SpiceCRM\includes\SpiceDictionary\database\DBManagerFactory;
use SpiceCRM\includes\SpiceLanguages\SpiceLanguageManager;
use SpiceCRM\includes\SugarObjects\SpiceConfig;
use SpiceCRM\includes\SystemStartupMode\SystemStartupMode;
use SpiceCRM\includes\TimeDate;
# Todo remove in 2027.01.001 CR1002808
use SpiceCRM\includes\utils\SecurityUtils;
use SpiceCRM\modules\SystemTenants\SystemTenant;
use SpiceCRM\modules\UserAccessLogs\UserAccessLog;
use SpiceCRM\modules\Users\User;

class AuthenticationController
{
    /**
     * config value of session.admin_login_as to log in admins immediately as admin
     */
    public const ADMIN_LOGIN_AS_ADMIN = 'Admin';

    /**
     * issuers whose re-authentication requires the user password instead of a token
     */
    private const PASSWORD_ISSUERS = ['SpiceCRM', 'LDAP'];

    /**
     * error code of a failed re-authentication
     */
    public const ERROR_REAUTH_FAILED = 'reAuthenticationFailed';

    /**
     * Stores the User object of the user that is currently logged in.
     * @var User|null
     */
    private $currentUser = null;
    /**
     * instance of this class
     */
    protected static $authControllerInstance = null;

    /**
     * the systemtenant id if we are in a tenant
     *
     * @var null
     */
    public $systemtenantid = null;

    /**
     * the name of the tenant
     *
     * @var null
     */
    public $systemtenantname = null;
    /**
     * holds a boolean of the legal notice acceptance
     *
     * @var bool
     */
    public $systemTenantLegalNoticeAccepted = false;
    /**
     * holds a boolean of the wizard completion
     *
     * @var bool
     */
    public $systemTenantWizardCompleted = false;

    /**
     * id of the user impersonating the current user, set only by the authentication
     */
    private ?string $impersonatingUserId = null;

    public $errorReason;
    public $errorCode;
    /**
     * holds the device token 
     * @var string 
     */
    public string $deviceID = '';

    /**
     * The Singleton's constructor should always be private to prevent direct
     * construction calls with the `new` operator.
     */
    protected function __construct(){}

    /**
     * get a single tone instance
     * @return AuthenticationController
     */
    public static function getInstance(): ?AuthenticationController
    {
        if (empty(self::$authControllerInstance)) {
            self::$authControllerInstance = new static();
        }
        return self::$authControllerInstance;
    }

    /**
     * check if the user can change his password
     * @return bool
     */
    public function getCanChangePassword(): bool
    {
        if (LDAPAuthenticate::isLdapEnabled() || isset($_SESSION['OAuth2TokenObject'])) {
            return false;
        }
        if ($this->currentUser && in_array($this->currentUser->external_auth_only, [0, "0"])) {
            return true;
        }
        return false;

    }

    /**
     * Singletons should not be restorable from strings.
     */
    public function __wakeup()
    {
        throw new \Exception("Cannot unserialize a singleton.");
    }

    /**
     * set current user
     * @param User $userBean
     */
    public function setCurrentUser(User $userBean)
    {
        $this->currentUser = $userBean;

        SpiceLanguageManager::getInstance()::setCurrentLanguage();
    }

    /**
     * get current user
     * @return ?User
     */
    public function getCurrentUser(): ?User
    {
        return $this->currentUser;
    }

    /**
     * check if the authentication was successful
     * @return bool
     */
    public function isAuthenticated(): bool
    {
        return $this->currentUser instanceof User;
    }

    /**
     * get the id of the user impersonating the current user
     * @return string|null
     */
    public function getImpersonatingUserId(): ?string
    {
        return $this->impersonatingUserId;
    }

    /**
     * get the username of the user impersonating the current user
     * @return string|null
     * @throws \Exception
     */
    public function getImpersonatingUserName(): ?string
    {
        if (!$this->isImpersonated()) {
            return null;
        }

        $db = DBManagerFactory::getInstance();
        $impersonatingUserName = $db->getOne("SELECT user_name FROM users WHERE id = '" . $db->quote($this->impersonatingUserId) . "' AND deleted = 0");

        return $impersonatingUserName ?: null;
    }

    /**
     * check if the current user is impersonated
     * @return bool
     */
    public function isImpersonated(): bool
    {
        return !empty($this->impersonatingUserId);
    }

    /**
     * check if the current user is admin
     * @return bool
     */
    public function isAdmin(): bool
    {
        return $this->currentUser instanceof User && $this->currentUser->isAdmin();
    }

    /**
     * @throws BadRequestException | Exception | UnauthorizedException
     * @throws \Exception
     */
    public function authenticate($authParams = null)
    {
        RESTManager::getInstance()->excludeImageFields = true;

        if(!$authParams) {
            $authParams = RESTManager::getInstance()->getAuthParams();
        }

        if ($authParams->authType == 'none') return;

        try {
            $authenticator = $this->getAuthenticator($authParams->authData);

            $authResponse = $authenticator->authenticate($authParams->authData, $authParams->authType);
            $this->handleSuccessfulAuthentication($authParams->authData, $authResponse, $authParams->authType);

            if (method_exists($authenticator, 'afterSuccessfulAuthentication')) {
                $authenticator->afterSuccessfulAuthentication($authParams->authData);
            }

        } catch (UnauthorizedException $e) {
            $this->handleFailedAuthentication($e, $authParams->authData);
        }

        RESTManager::getInstance()->excludeImageFields = false;
    }

    /**
     * get password utils handler
     * @return SpiceCRMPasswordUtils
     */
    public function getPasswordUtilsInstance()
    {
        $type = $this->getAuthenticatorType();

        $namespace = "SpiceCRM\includes\authentication\\{$type}Authenticate\\{$type}PasswordUtils";

        if (!class_exists($namespace, true)) {
            $namespace = "SpiceCRM\includes\authentication\\SpiceCRMAuthenticate\\SpiceCRMPasswordUtils";
        }

        return new $namespace();
    }

    /**
     * determine the authenticator type based on the token issuer or the default system authenticator
     * default type is SpiceCRM
     * @return string
     */
    private function getAuthenticatorType($authData = null): string
    {
        $type = 'SpiceCRM';

        if (LDAPAuthenticate::isLdapEnabled()) $type = 'LDAP';

        // if we do not have the audata get it from teh REST Call
        if(!$authData) $authData = RESTManager::getInstance()->getAuthParams()->authData;
        $tokenIssuer = $authData->tokenIssuer;

        if (!empty($tokenIssuer)) $type = $tokenIssuer;

        $config = SpiceConfig::getInstance()->config;

        if ($type == 'SpiceCRM' && !empty($config['system']['defaultAuthenticator'])) {
            $type = $config['system']['defaultAuthenticator'];
        }

        return $type;
    }

    /**
     * handle failed authentication
     * @throws BadRequestException | Exception | UnauthorizedException
     * @throws \Exception
     */
    private function handleFailedAuthentication(UnauthorizedException $e, object $authData)
    {
        if ( !$e->isUserBlocked() and !empty( $authData->username )) {
           $this->blockUserByUsername($authData);
        }

        $this->blockUserIp($e);

        $this->errorReason = $e->getMessage();
        $this->errorCode = $e->getErrorCode();

        throw (new UnauthorizedException($e->getMessage(), $e->getErrorCode()))->setDetails($e->getDetails());
    }

    /**
     * block user ip if the max login attempts exceeded
     * @param UnauthorizedException $e
     * @return void
     * @throws BadRequestException | \Exception | Exception
     */
    private function blockUserIp(UnauthorizedException $e) {

        $accessUtils = $this->getAccessUtilsInstance();
        $config = SpiceConfig::getInstance()->config;
        $maxAttemptsExceeded = UserAccessLog::getNumberLoginAttemptsByIp() >= (int)$config['login_attempt_restriction']['ip_number_attempts'];

        if ( $config['login_attempt_restriction']['ip_enabled'] and $maxAttemptsExceeded and !$accessUtils::ipAddressIsWhite() and !$e->isIPblocked()) {
            $accessUtils::addIpAddress('b');
            $e->setIPblocked( true );
        };
    }

    /**
     * block the user if the max login attempts exceeded
     * @param object $authData
     * @return void
     * @throws \Exception
     */
    private function blockUserByUsername(object $authData)
    {
        $config = SpiceConfig::getInstance()->config;
        $accessUtils = $this->getAccessUtilsInstance();

        /** @var UserAccessLog $userAccessLogObj */
        $userAccessLogObj = BeanFactory::getBean('UserAccessLogs');
        $loginName = empty($authData->onBehalfOfUser) ? $authData->username : $authData->username . '#as#' . $authData->onBehalfOfUser;
        $userAccessLogObj->addRecord("loginfail", $loginName);

        unset($userAccessLogObj);

        if (!$config['login_attempt_restriction']['user_enabled']) return;

        $amountFailedLogins = UserAccessLog::getAmountFailedLoginsWithinByUsername($authData->username, $config['login_attempt_restriction']['user_monitored_period']);

        if ($amountFailedLogins >= $config['login_attempt_restriction']['user_number_attempts']) {
            $accessUtils->blockUserByName($authData->username, $config['login_attempt_restriction']['user_blocking_duration']);
        }
    }

    /**
     * get access utils instance
     * @return SpiceCRMAccessUtils
     * @throws \Exception
     */
    public function getAccessUtilsInstance()
    {
        $type = $this->getAuthenticatorType();

        $namespace = "SpiceCRM\includes\authentication\\{$type}Authenticate\\{$type}AccessUtils";

        if (!class_exists($namespace, true)) {
            $namespace = "SpiceCRM\includes\authentication\\SpiceCRMAuthenticate\\SpiceCRMAccessUtils";
        }

        /** @var SpiceCRMAccessUtils $accessUtilsInstance */
        $accessUtilsInstance = new $namespace();

        if (!($accessUtilsInstance instanceof AccessUtilsI)) {
            throw new \Exception("Authentication Class {$namespace} must implement AuthenticatorI");
        }

        return $accessUtilsInstance;
    }

    /**
     * handle successful authentication
     * @param object $authData
     * @param AuthResponse $authResponse
     * @param string $authType 'token' | 'credentials'
     * @throws NotFoundException | UnauthorizedException | \Exception
     */
    private function handleSuccessfulAuthentication(object $authData, AuthResponse $authResponse, string $authType)
    {
        if ($authType == 'credentials') {
            $this->checkUserBlocked($authData);
        }

        if (!empty($authResponse->tenantId)) {
            $this->connectToTenant($authResponse->tenantId);
        }

        $userObj = $this->getUserByUsername($authResponse->username);

        $this->checkUserStatus($userObj);

        // retrieve impersonation user
        if ($authResponse->isImpersonated) {
            $this->impersonatingUserId = $authResponse->ownerUserId;
        }

        $this->setCurrentUser($userObj);

        if (!$userObj->canBeAdmin() && SystemStartupMode::recoveryModeEnabled()) {
            throw (new ServiceUnavailableException('System is in recovery mode. Only admin can login'))->setFatal( false )
                ->setErrorCode('recoveryModeEnabled');
        }

        if ($authType == 'credentials') {
            SpiceCRM2FAUtils::handle2FAFlow($userObj, $authData);
            $this->checkPasswordExpire($userObj);
        }

        if (!empty($authResponse->tenantId)) {
            $userObj->reloadPreferences();
        }

        if (LDAPAuthenticate::isLdapEnabled()) {
            $userObj->call_custom_logic('after_ldap_login', $authResponse);
        }

        // if there was no session started create a new one
        if (empty($_SESSION['authenticated_user_id'])) {
            SpiceCRMAuthenticate::createSession($this->currentUser, $this->getAuthenticatorType($authData));
        }
    }

    /**
     * check if the user was blocked by login attempts policy or by ip
     * @param object $authData
     * @return void
     * @throws UnauthorizedException | \Exception
     */
    private function checkUserBlocked(object $authData)
    {
        $accessUtils = $this->getAccessUtilsInstance();
        $isBlocked = $accessUtils->isBlocked($authData->username);

        if ($isBlocked === true) {
            throw (new UnauthorizedException('User is blocked. Contact the admin for access.', 3))->setUserBlocked(true);
        } elseif ($isBlocked !== false) {
            throw (new UnauthorizedException('User is blocked temporary. Access again in ' . $isBlocked . ' Minutes.', 3))->setUserBlocked(true);
        }

        if (!$accessUtils::checkIpAddress() && !User::isAdmin_byName($authData->username)) {
            throw (new UnauthorizedException('No access from this IP address. Contact the admin.', 11))->setIPblocked(true);
        }
    }

    /**
     * throw an exception if the password expired
     * @param User $userObj
     * @return void
     * @throws UnauthorizedException
     */
    private function checkPasswordExpire(User $userObj)
    {
        if (( $userObj->system_generated_password || $userObj->hasExpiredPassword() ) && !$userObj->is_api_user && !$userObj->external_auth_only) {
            throw ( new UnauthorizedException('Password expired.', 2 ));
        }
    }

    /**
     * get user by username
     * @param string $username
     * @return User
     * @throws UnauthorizedException | NotFoundException
     */
    public function getUserByUsername(string $username): User
    {
        /** @var User $userObj */
        $userObj = BeanFactory::newBean('Users');

        if (!$userObj->findByUserName($username)) {
            throw new UnauthorizedException('User not found', 404);
        }

        $userObj->retrieveViewDetails();

        return $userObj;
    }

    /**
     * re-authenticate the authenticated user with the issuer of his session followed by the 2FA check for passwords, fails if the request is not authenticated
     * @param array{username: string, issuer: string, password: ?string, token: ?string, code2fa: ?string} $reAuthData
     * @return void
     * @throws ForbiddenException | UnauthorizedException | \Exception
     */
    public function reAuthenticate(array $reAuthData): void
    {
        if (!$this->isAuthenticated()) {
            throw new UnauthorizedException('Re-authentication requires an authenticated user');
        }

        $reAuthData['issuer'] = $this->resolveReAuthIssuer($reAuthData);
        $authData = $this->buildReAuthData($reAuthData);
        $authType = empty($authData->password) ? 'token' : 'credentials';

        try {
            $authResponse = self::getAuthenticatorObject($reAuthData['issuer'])->authenticate($authData, $authType);

            if ($authResponse->isImpersonated || strtolower((string) $authResponse->username) !== strtolower($reAuthData['username'])) {
                throw new UnauthorizedException('Re-authentication failed');
            }
        } catch (UnauthorizedException $e) {
            if ($authType == 'credentials') {
                $this->blockUserByUsername($authData);
            }
            # forbidden instead of unauthorized, the session itself is still valid
            throw new ForbiddenException('Re-authentication failed', self::ERROR_REAUTH_FAILED);
        }

        # token issuers (passkey, oauth2) handle the second factor themselves
        if ($authType == 'credentials') {
            SpiceCRM2FAUtils::handleReAuth2FA($this->currentUser, $reAuthData['code2fa'] ?? null);
        }
    }

    /**
     * authenticate a not logged in user with the old password and the 2FA code to change an expired or system generated password, sets the current user
     * @param array{username: string, password: string, code2fa: ?string} $credentials
     * @return void
     * @throws UnauthorizedException | ForbiddenException | Exception | \Exception
     */
    public function authenticateForPasswordChange(array $credentials): void
    {
        # the user and the credentials are stored in the tenant database, the request has no tenant yet
        if (SystemTenant::multitenancyEnabled()) {
            SystemTenant::processTenantSwitchByUsername($credentials['username']);
        }

        try {
            $userId = (new SpiceCRMAuthenticate())->handleCredentials($credentials['username'], $credentials['password'])['userId'];
        } catch (UnauthorizedException $e) {
            $this->blockUserByUsername((object) ['username' => $credentials['username']]);
            throw $e;
        }

        /** @var User $user */
        $user = BeanFactory::getBean('Users', $userId);
        $this->setCurrentUser($user);

        SpiceCRM2FAUtils::handleReAuth2FA($user, $credentials['code2fa']);
    }

    /**
     * change the password of the current user
     * @param string $newPassword
     * @return void
     * @throws \Exception
     */
    public function changeCurrentUserPassword(string $newPassword): void
    {
        $this->getPasswordUtilsInstance()->changePassword($this->currentUser->user_name, $newPassword);
    }

    /**
     * resolve the re-authentication issuer, a password is always checked against the password authenticator
     * @param array{username: string, issuer: string, password: ?string, token: ?string} $reAuthData
     * @return string
     */
    private function resolveReAuthIssuer(array $reAuthData): string
    {
        if (empty($reAuthData['password']) || in_array($reAuthData['issuer'], self::PASSWORD_ISSUERS)) {
            return $reAuthData['issuer'];
        }

        return LDAPAuthenticate::isLdapEnabled() ? 'LDAP' : 'SpiceCRM';
    }

    /**
     * build the authenticator auth data for the re-authentication, password for password issuers and token for all others
     * @param array{username: string, issuer: string, password: ?string, token: ?string} $reAuthData
     * @return object
     * @throws ForbiddenException
     */
    private function buildReAuthData(array $reAuthData): object
    {
        $isPasswordIssuer = in_array($reAuthData['issuer'], self::PASSWORD_ISSUERS);

        if (empty($reAuthData['username'])) {
            throw new ForbiddenException('Re-authentication requires a user', self::ERROR_REAUTH_FAILED);
        }

        if ($isPasswordIssuer && !empty($reAuthData['password'])) {
            return (object) ['tokenIssuer' => $reAuthData['issuer'], 'username' => $reAuthData['username'], 'password' => $reAuthData['password']];
        }

        # a SpiceCRM token is the session id itself and can not prove the identity again
        if (!$isPasswordIssuer && !empty($reAuthData['token'])) {
            return (object) ['tokenIssuer' => $reAuthData['issuer'], 'token' => (object) ['access_token' => $reAuthData['token']]];
        }

        throw new ForbiddenException('Re-authentication credentials missing', self::ERROR_REAUTH_FAILED);
    }

    /**
     * close the session of the current user and open a new one as the impersonated user
     * @param string $targetUserId id of the user to be impersonated
     * @return array the login data of the new session
     * @throws ForbiddenException | \Exception
     */
    public function impersonateUser(string $targetUserId): array
    {
        $ownerUser = $this->currentUser;

        if (!SpiceConfig::getInstance()->get('system.impersonation_enabled') || !$ownerUser instanceof User || $this->isImpersonated() || $ownerUser->id === $targetUserId) {
            throw new ForbiddenException('User can not be impersonated');
        }

        $targetRow = (new SpiceCRMAuthenticate())->getImpersonationTargetById($ownerUser->id, $targetUserId);
        $issuer = $_SESSION['issuer'] ?? 'SpiceCRM';

        $this->logout();
        $_SESSION = [];
        session_id(session_create_id());

        $this->impersonatingUserId = $ownerUser->id;
        $this->setCurrentUser($this->getUserByUsername($targetRow['user_name']));

        SpiceCRMAuthenticate::createSession($this->currentUser, $issuer);

        return $this->getLoginData();
    }

    /**
     * switch the current session to admin, requires the user to be defined as admin and the session not to be impersonated
     * @return void
     * @throws ForbiddenException
     */
    public function switchSessionToAdmin(): void
    {
        if (!$this->currentUser instanceof User || !$this->currentUser->canBeAdmin()) {
            throw new ForbiddenException('User can not be admin');
        }

        $_SESSION['is_admin'] = true;
    }

    /**
     * switch the current session back to regular user
     * @return void
     */
    public function switchSessionToRegularUser(): void
    {
        $_SESSION['is_admin'] = false;
    }

    /**
     * get authenticator class
     * @return SpiceCRMAuthenticate | GoogleAuthenticate | OAuth2Authenticate
     * @throws \Exception
     */
    public function getAuthenticator($authData = null)
    {
        $type = $this->getAuthenticatorType($authData);

        return $this->getAuthenticatorObject($type);
    }

    /**
     * get authenticator class instance
     * @param string $type
     * @return SpiceCRMAuthenticate | OAuth2Authenticate | LDAPAuthenticate | GoogleAuthenticate
     * @throws \Exception
     */
    public static function getAuthenticatorObject(string $type)
    {
        $db = DBManagerFactory::getInstance('master');
        $service = $db->fetchOne("SELECT class_name FROM authentication_services WHERE issuer = " . $db->quoted($type));

        $authenticationClass = "SpiceCRM\includes\authentication\\{$type}Authenticate\\{$type}Authenticate";

        if (!empty($service)) $authenticationClass = $service['class_name'];

        if (class_exists($authenticationClass, true)) {

            /** @var SpiceCRMAuthenticate | OAuth2Authenticate | LDAPAuthenticate | GoogleAuthenticate $classInstance */
            $classInstance = new $authenticationClass($type);

            if (!($classInstance instanceof AuthenticatorI)) {
                throw new \Exception("Authentication Class {$authenticationClass} must implement AuthenticatorI");
            }

            return $classInstance;
        } else {
            throw new \Exception("Authentication Class {$authenticationClass} not found");
        }
    }

    /**
     * load all the oauth services
     * @return array
     * @throws Exception|\Exception
     */
    public static function loadServices(): array
    {
        $services = [];
        $db = DBManagerFactory::getInstance('master');
        $query = $db->query("SELECT s.*, c.id sysauthconfig_id, c.issuer_url, c.client_id, c.client_secret, c.scope, c.login_url, c.token_endpoint, c.userinfo_endpoint, c.redirect_uri, c.with_login_hint, c.config FROM authentication_services s INNER JOIN sysauthconfig c ON s.issuer = c.issuer ORDER BY sequence");

        while ($service = $db->fetchByAssoc($query)) {

            # Todo remove in 2027.01.001 CR1002808
            if (!empty($service['config']) && empty($service['client_id']) && empty($service['client_secret'])) {
                $service = self::migrateLegacyAuthConfig($service);
            }

            // client_secret and the legacy config blob are deliberately excluded - they must never reach the frontend
            unset($service['sysauthconfig_id'], $service['client_secret'], $service['config']);
            $services[] = $service;
        }

        return $services;
    }

    /**
     * @deprecated self-healing fallback for a sysauthconfig row that still carries the legacy JSON config blob and has never been migrated to the discrete columns - extracts and persists them, and merges them into the given service row;
     * Todo remove in 2027.01.001 CR1002808
     * @param array $service a row from loadServices()'s join, including sysauthconfig_id and config
     * @return array the service row with the extracted discrete fields merged in
     */
    private static function migrateLegacyAuthConfig(array $service): array
    {
        $cfg = json_decode($service['config'], true) ?? [];

        $service['issuer_url'] = $cfg['issuer'] ?? null;
        $service['client_id'] = $cfg['client_id'] ?? null;
        $service['client_secret'] = !empty($cfg['client_secret']) ? SecurityUtils::encrypt($cfg['client_secret']) : null;
        $service['scope'] = $cfg['scope'] ?? null;
        $service['login_url'] = $cfg['login_url'] ?? null;
        $service['token_endpoint'] = $cfg['token_endpoint'] ?? null;
        $service['userinfo_endpoint'] = $cfg['userinfo_endpoint'] ?? null;
        $service['redirect_uri'] = $cfg['redirect_uri'] ?? null;
        $service['with_login_hint'] = !empty($cfg['with_login_hint']) ? 1 : 0;

        DBManagerFactory::getInstance()->updateQuery('sysauthconfig', ['id' => $service['sysauthconfig_id']], [
            'issuer_url' => $service['issuer_url'],
            'client_id' => $service['client_id'],
            'client_secret' => $service['client_secret'],
            'scope' => $service['scope'],
            'login_url' => $service['login_url'],
            'token_endpoint' => $service['token_endpoint'],
            'userinfo_endpoint' => $service['userinfo_endpoint'],
            'redirect_uri' => $service['redirect_uri'],
            'with_login_hint' => $service['with_login_hint'],
            'config' => null,
        ]);

        return $service;
    }

    /**
     * throw exception if the user is inactive
     * @param User $userObj
     * @throws UnauthorizedException
     */
    private function checkUserStatus(User $userObj)
    {
        switch ($userObj->status) {
            case "Active":
                return;
            case "Inactive":
                throw new UnauthorizedException("User is inactive", 4);
            default:
                throw new UnauthorizedException("User Status is unknown", 5);
        }
    }

    /**
     * connect to the tenant database
     * @param string $tenantId
     * @return void
     * @throws UnauthorizedException
     */
    private function connectToTenant(string $tenantId)
    {
        /** @var SystemTenant $tenant */
        $tenant = BeanFactory::getBean('SystemTenants', $tenantId);

        if ($tenant->valid_until < TimeDate::getInstance()->nowDbDate() && $tenant->valid_until =! null) {
            throw new UnauthorizedException('Tenant expired', 401);
        }

        SystemTenant::switchToTenant($tenant->id);

        $this->systemtenantid = $tenant->id;
        $this->systemtenantname = $tenant->name;
        $this->systemTenantLegalNoticeAccepted = !empty($tenant->accept_data) && $tenant->accept_data != '{}';
        $this->systemTenantWizardCompleted = boolval($tenant->wizard_completed);
    }

    /**
     * return an array with basic current user data
     * @return array
     * @throws UnauthorizedException
     * @throws ServiceUnavailableException
     */
    public function getLoginData(): array
    {
        $authenticationController = AuthenticationController::getInstance();
        if ($authenticationController->getCurrentUser() === null) {
            throw new UnauthorizedException($authenticationController->errorReason, $authenticationController->errorCode);
        }

        # try to retrieve the current user with relationship. If failed use the retrieved user without relationship
        try {
            $loadFullUserDataSuccess = true;
            $currentUser = BeanFactory::getBean('Users', $this->getCurrentUser()->id, ['forceRetrieve' => true]);
        } catch (\Throwable $_) {
            $loadFullUserDataSuccess = false;
            $currentUser = $authenticationController->getCurrentUser();
        }

        // get a module handler to map the current user
        $moduleHandler = new SpiceBeanHandler();

        $loginData = [
            'admin' => $currentUser->isAdmin(),
            'can_be_admin' => $currentUser->canBeAdmin(),
            'impersonated' => $this->isImpersonated(),
            'can_impersonate' => $currentUser->can_impersonate == 1,
            'impersonating_user_name' => $this->getImpersonatingUserName(),
            'issuer' => $_SESSION['issuer'] ?? null,
            'is_api_user' => $currentUser->is_api_user == '1' ? true : false,
            'display_name' => $currentUser->get_summary_text(),
            'email' => $currentUser->email1,
            'first_name' => $currentUser->first_name,
            'address_country' => $currentUser->address_country,
            'id' => session_id(),
            'last_name' => $currentUser->last_name,
            'portal_only' => $currentUser->portal_only == '1' ? true : false,
            'user_name' => $currentUser->user_name,
            'userid' => $currentUser->id,
            'user_image' => $currentUser->user_image,
            'companycode_id' => $currentUser->companycode_id,
            'tenant_id' => SystemTenant::$currentTenantID,
            'tenant_name' => $this->systemtenantname,
            'tenant_accepted_legal_notice' => $this->systemTenantLegalNoticeAccepted,
            'tenant_wizard_completed' => $this->systemTenantWizardCompleted,
            'obtainGDPRconsent' => false,
            'canchangepassword' => AuthenticationController::getInstance()->getCanChangePassword(),
            'expiringPasswordValidityDays' => AuthenticationController::getInstance()->expiringPasswordValidityDays,
            'user' => $moduleHandler->mapBean($currentUser),
            'parent_type' => $currentUser->parent_type,
            'parent_id' => $currentUser->parent_id,
            'deviceID' => $this->deviceID
        ];

        if ($currentUser->portal_only && !$loadFullUserDataSuccess) {
            throw new ServiceUnavailableException('Failed to loaded user data. Contact administrator.');
        }

        $parent = null;

        if ($loadFullUserDataSuccess) {
            // check if we have a parent
            if($currentUser->parent_id && $currentUser->parent_type){
                $parent = BeanFactory::getBean($currentUser->parent_type, $currentUser->parent_id, ['forceRetrieve' => true]);
                $loginData['user_image'] = $parent->image;
                $loginData['parent'] = $moduleHandler->mapBean($parent);
            }

            // Is it a portal user? And the GDPR consent for portal users is configured?
            if ($currentUser->portal_only and @SpiceConfig::getInstance()->config['portal_gdpr']['obtain_consent']) {
                $contactOfPortalUser = BeanFactory::getBean('Contacts');
                $contactOfPortalUser->retrieve_by_string_fields(['portal_user_id' => $this->getCurrentUser()->id]);
                // gdpr_marketing_agreement not 'g' and not 'r' indicates that the user has not yet been asked for consent of GDPR in general (data AND marketing)
                if (($contactOfPortalUser->gdpr_marketing_agreement !== 'g' and $contactOfPortalUser->gdpr_marketing_agreement !== 'r')
                    and !$contactOfPortalUser->gdpr_data_agreement) {
                    $loginData['obtainGDPRconsent'] = true;
                }
            }
        }

        $loginData['orgunit'] = $this->getAssignedOrgunit($currentUser, $parent ?: null);

        return $loginData;
    }

    /**
     * the org unit new records of the user are assigned to: the primary org unit of the user's employee, otherwise the user's own one
     * @param User $user
     * @param SpiceBean|null $parent the user's parent record, its employee when the user is one
     * @return array{id: string, name: string}|null null when the user has no org unit or it cannot be read
     */
    private function getAssignedOrgunit(User $user, ?SpiceBean $parent): ?array
    {
        $orgunitId = $user->parent_type == 'Employees' && $parent ? $parent->orgunit_id : $user->orgunit_id;

        if (empty($orgunitId)) return null;

        # the org unit is only a default for new records, a failed read must not fail the login
        try {
            $orgunit = BeanFactory::getBean('OrgUnits', $orgunitId);
        } catch (\Throwable $_) {
            return null;
        }

        return $orgunit ? ['id' => $orgunit->id, 'name' => $orgunit->name] : null;
    }

    /**
     * Called when a user requests to logout. Should invalidate the session and redirect
     * to the login page.
     */
    public function logout()
    {
        $this->getCurrentUser()->call_custom_logic('before_logout');
        session_destroy();
        LogicHook::getInstance()->call_custom_logic('Users', null,'after_logout');
    }
}
