<?php
/*********************************************************************************
 * This file is part of SpiceCRM. SpiceCRM is an enhancement of SugarCRM Community Edition
 * and is developed by SpiceCRM Flexco. All rights are (c) 2016 by SpiceCRM Flexco.
 * You can contact us at info@spicecrm.io
 *
 * SpiceCRM is free software: you can redistribute it and/or modify
 * it under the terms of the GNU General Public License as published by
 * the Free Software Foundation, either version 3 of the License, or
 * (at your option) any later version
 *
 * The interactive user interfaces in modified source and object code versions
 * of this program must display Appropriate Legal Notices, as required under
 * Section 5 of the GNU Affero General Public License version 3.
 *
 * In accordance with Section 7(b) of the GNU Affero General Public License version 3,
 * these Appropriate Legal Notices must retain the display of the "Powered by
 * SugarCRM" logo. If the display of the logo is not reasonably feasible for
 * technical reasons, the Appropriate Legal Notices must display the words
 * "Powered by SugarCRM".
 *
 * SpiceCRM is distributed in the hope that it will be useful,
 * but WITHOUT ANY WARRANTY; without even the implied warranty of
 * MERCHANTABILITY or FITNESS FOR A PARTICULAR PURPOSE.  See the
 * GNU General Public License for more details.
 * You should have received a copy of the GNU General Public License
 * along with this program.  If not, see <http://www.gnu.org/licenses/>.
 ********************************************************************************/

namespace SpiceCRM\includes;

/**
 * @OA\Info(title="SpiceCRM Api", version="0.1")
 */

use Psr\Http\Message\ResponseInterface;
use Psr\Http\Message\ServerRequestInterface;
use Slim\App;
use Slim\Exception\HttpNotFoundException;
use SpiceCRM\includes\authentication\ApiUserScopes;
use Slim\Factory\AppFactory;
use SpiceCRM\includes\authentication\AuthenticationController;
use SpiceCRM\includes\ErrorHandlers\Exception;
use SpiceCRM\includes\Logger\LoggerManager;
use SpiceCRM\includes\Middleware\ApiOnlyAccessMiddleware;
use SpiceCRM\includes\Middleware\AdministrationAccessMiddleware;
use SpiceCRM\includes\Middleware\ApiUserScopeMiddleware;
use SpiceCRM\modules\Administration\AdministrationScopes;
use SpiceCRM\includes\Middleware\CompressionMiddleware;
use SpiceCRM\includes\Middleware\DenyImpersonationMiddleware;
use SpiceCRM\includes\Middleware\DeveloperMiddleware;
use SpiceCRM\includes\Middleware\ErrorMiddleware;
use SpiceCRM\includes\Middleware\ExceptionMiddleware;
use SpiceCRM\includes\Middleware\ipClientsMiddleware;
use SpiceCRM\includes\Middleware\LoggerMiddleware;
use SpiceCRM\includes\Middleware\ModuleRouteMiddleware;
use SpiceCRM\includes\Middleware\RequireAuthenticationMiddleware;
use SpiceCRM\includes\Middleware\RequireReAuthenticationMiddleware;
use SpiceCRM\includes\Middleware\TenantMiddleware;
use SpiceCRM\includes\Middleware\TransactionMiddleware;
use SpiceCRM\includes\Middleware\ValidationMiddleware;
use SpiceCRM\includes\Middleware\IdentifierValidationMiddleware;
use SpiceCRM\includes\SpiceBeans\BeanFactory;
use SpiceCRM\includes\SpiceDictionary\database\DBManagerFactory;
use SpiceCRM\includes\SpiceDictionary\SpiceDictionaryDomainLoader;
use SpiceCRM\includes\SpiceSlim\SpiceResponseFactory;
use SpiceCRM\includes\SpiceSwagger\SpiceSwaggerGenerator;
use SpiceCRM\includes\SpiceRateLimiter\SpiceRateLimiter;
use SpiceCRM\includes\SugarObjects\SpiceConfig;
use SpiceCRM\includes\utils\SpiceUtils;
use SpiceCRM\modules\UserAliases\UserAlias;
use SpiceCRM\modules\Users\User;

class RESTManager
{
    /**
     * the instance for the singleton pattern
     *
     * @var null
     */
    private static $_instance = null;

    /**
     * the SLIM app
     * @var null
     */
    public $app = null;
    /**
     * the id of the user the routes of the main app are registered for, null for an anonymous request
     */
    private ?string $appUserId = null;
    /**
     * apps with the routes of another user than the main app, by user id, see handleInProcess()
     * @var array<string, App>
     */
    private array $userApps = [];
    /**
     * the app handling an in process request at the moment, null while the main app handles the request, see handleInProcess()
     */
    private ?App $activeApp = null;
    /**
     * All extensions registered in the API.
     *
     * @var array
     */
    public $extensions = [];
    /**
     * The names of the extensions the login screen needs before a user is authenticated.
     */
    private const INITIAL_EXTENSIONS = ['login', 'userpassword', 'oauth2', 'theme', 'google_oauth', 'msgraphconfig', 'generative_ai_public'];
    /**
     * All routes registered in the API.
     *
     * @var array
     */
    private $routes = [];
    /**
     * Route keys that got registered more than once. Registration overwrites silently, so the later
     * registration wins and the earlier route becomes unreachable - this keeps a record for tooling.
     *
     * @var array
     */
    private array $routeCollisions = [];
    /**
     * Used during route registration to decide if a route is custom or not.
     *
     * @var bool
     */
    private $isCustomExtension = false;
    /**
     * holds the auth params
     * @var object|null
     */
    private ?object $authParams = null;
    /**
     * if true, SpiceBean will exclude the image field from retrieve for the whole request
     * To be set in the controller before processing when needed
     * @var bool
     */
    public bool $excludeImageFields = false;

    private function __construct()
    {
    }

    private function __clone()
    {
    }

    /**
     * Returns an instance of the RESTManager singleton.
     *
     * @return RESTManager|null
     */
    public static function getInstance(): ?RESTManager {
        if (!is_object(self::$_instance)) {
            self::$_instance = new RESTManager();
        }
        return self::$_instance;
    }

    /**
     * Initializes the RESTManager.
     *
     * @param App $app
     * @throws ErrorHandlers\TooManyRequestsException
     */
    public function initialize(App $app)
    {
        // link the app and the request params
        $this->app = $app;

        $this->initGlobals();
        $this->initRateLimiter();

        $this->app->options('/{routes:.+}', function ($request, $response, $args) {
            return $response;
        });

        if(class_exists('\SpiceCRM\custom\includes\Middleware\TransactionMiddleware')){
            $this->app->add(\SpiceCRM\custom\includes\Middleware\TransactionMiddleware::class);
        } else if(class_exists('\SpiceCRM\extensions\includes\Middleware\TransactionMiddleware')){
            $this->app->add(\SpiceCRM\extensions\includes\Middleware\TransactionMiddleware::class);
        } else {
            $this->app->add(TransactionMiddleware::class);
        }


        $this->app->add(function ($req, $next) {
            return $next->handle($req)
                ->withHeader('Access-Control-Allow-Origin', '*')
                ->withHeader('Access-Control-Allow-Headers', 'X-Requested-With, Content-Type, Accept, Origin, Authorization')
                ->withHeader('Access-Control-Allow-Methods', 'GET, POST, PUT, DELETE, PATCH, OPTIONS');
        });

        $this->initErrorHandling();

        // if we are still installing skip the restlogger
        if (!($_GET['installer'])) {
            $this->initLogging();
        }


        $this->app->addRoutingMiddleware();

        # added last so it is the outermost middleware and sees the final body of every response, error responses included
        $this->app->add(CompressionMiddleware::class);

        $this->initExtensions();

        $this->initRoutes();

        // Catch-all route to serve a 404 Not Found page if none of the routes match
        // NOTE: make sure this route is defined last
        $app->map(['GET', 'POST', 'PUT', 'DELETE', 'PATCH'], '/{routes:.+}', function ($req, $res) {
            throw new HttpNotFoundException($req);
        });

        $this->appUserId = AuthenticationController::getInstance()->getCurrentUser()?->id;
    }

    /**
     * handles a request in process, e.g. the tool call of an agent, with the routes the current user may use, also when the request switched the user after the routes of the main app were registered
     * @param ServerRequestInterface $request
     * @return ResponseInterface
     * @throws Exception when a route of the sub app names a class that does not exist
     * @throws ErrorHandlers\TooManyRequestsException when the sub app is set up while the rate limit is exceeded
     * @throws \Exception when the routes of the sub app can not be registered
     */
    public function handleInProcess(ServerRequestInterface $request): ResponseInterface
    {
        $previousApp = $this->activeApp;
        $this->activeApp = $this->getAppForCurrentUser();

        try {
            return $this->activeApp->handle($request);
        } finally {
            $this->activeApp = $previousApp;
        }
    }

    /**
     * the app with the routes of the current user: the main app when its routes are registered for the current user, else a sub app created for the current user once per request
     * @return App
     * @throws Exception when a route of the sub app names a class that does not exist
     * @throws ErrorHandlers\TooManyRequestsException when the sub app is set up while the rate limit is exceeded
     * @throws \Exception when the routes of the sub app can not be registered
     */
    private function getAppForCurrentUser(): App
    {
        $userId = AuthenticationController::getInstance()->getCurrentUser()?->id;

        if ($userId === $this->appUserId) return $this->app;

        return $this->userApps[(string)$userId] ??= $this->createApp();
    }

    /**
     * a sub app set up by initialize() like the main app, with the routes the current user may use; the main app stays the app of the request
     * @return App
     * @throws Exception when a route names a class that does not exist
     * @throws ErrorHandlers\TooManyRequestsException when the app is set up while the rate limit is exceeded
     * @throws \Exception when the routes can not be registered
     */
    private function createApp(): App
    {
        $mainApp = $this->app;
        $mainAppUserId = $this->appUserId;

        # set up like the main app in index.php: its container, body parsing, mode, base path and developer middleware
        $app = AppFactory::create(new SpiceResponseFactory(), $mainApp->getContainer());
        $app->addBodyParsingMiddleware();
        $app->mode = $mainApp->mode ?? 'production';
        $app->setBasePath($mainApp->getBasePath());
        $app->add(DeveloperMiddleware::class);

        try {
            # the extension files are required once per request, so they do not register their routes again
            $this->initialize($app);
        } finally {
            $this->app = $mainApp;
            $this->appUserId = $mainAppUserId;
        }

        return $app;
    }

    /**
     * Registers the routes from the extensions
     *
     * @param array $routeArray
     * @param string|null $extension
     */
    public function registerRoutes(array $routeArray, ?string $extension = null): void {
        foreach ($routeArray as $route) {
            $route['extension'] = $extension;
            $route['custom']    = $this->isCustomExtension;
            $this->registerRoute($route['method'].':'.$route['route'], $route);
            // check on aliases
            if (isset($route['aliases']) && !empty($route['aliases'])) {
                foreach ($route['aliases'] as $alias) {
                    $routeAlias = $route;
                    $routeAlias['route'] = $alias;
                    unset($routeAlias['aliases']);
                    $this->registerRoute($route['method'].':'.$alias, $routeAlias);
                }
            }
        }
    }

    /**
     * Puts a single route into the route table, recording the previous holder when the key is already taken
     *
     * @param string $routeKey
     * @param array $route
     */
    private function registerRoute(string $routeKey, array $route): void {
        if (isset($this->routes[$routeKey])) {
            $this->routeCollisions[] = [
                'routeKey'          => $routeKey,
                'overwrittenClass'  => $this->routes[$routeKey]['class'] ?? '',
                'overwrittenBy'     => $route['class'] ?? '',
                'previousExtension' => $this->routes[$routeKey]['extension'] ?? '',
                'extension'         => $route['extension'] ?? '',
            ];
        }

        $this->routes[$routeKey] = $route;
    }

    /**
     * Loads all api extension files and returns the resulting route table. For tooling that needs the
     * route registry outside of a request - there is no authentication and no middleware involved, so
     * unlike initRoutes() the result contains the routes that require a logged in user as well.
     *
     * @param App|null $app
     * @return array
     */
    public function loadRouteRegistry(?App $app = null): array {
        # extension files read $this->app while they are being required - some branch on the slim
        # version - so an app instance has to exist before initExtensions() pulls them in
        if (!$this->app) {
            $this->app = $app ?? AppFactory::create(new SpiceResponseFactory());
        }

        if (empty($this->routes)) {
            $this->initExtensions();
        }

        return $this->getRoutes();
    }

    /**
     * Returns the route keys that were registered more than once during the last registry load
     *
     * @return array
     */
    public function getRouteCollisions(): array {
        return $this->routeCollisions;
    }

    /**
     * Check on function getallheaders! Not all PHP distributions have this function
     * Example: Nginx, PHP-FPM or any other FastCGI method of running PHP
     *
     * @return array|false
     */
    private function getallheaders()
    {
        if (!function_exists('getallheaders')) {
            $headers = [];
            foreach ($_SERVER as $name => $value) {
                if (substr($name, 0, 5) == 'HTTP_') {
                    $headers[str_replace(' ', '-', ucwords(strtolower(str_replace('_', ' ', substr($name, 5)))))] = $value;
                }
            }
            return $headers;
        } else {
            return getallheaders();
        }
    }

    /**
     * Registers an extension.
     *
     * @param string $extension
     * @param string $version
     * @param array|null $config
     * @param array $routes
     */
    public function registerExtension(string $extension, string $version, ?array $config = [], array $routes = []): void {
        $this->extensions[$extension] = [
            'version' => $version,
            'config' => $config,
        ];

        if (!empty($routes)) {
            $this->registerRoutes($routes, $extension);
        }
    }

    /**
     * Excludes the given path from authentication.
     *
     * @param $path
     * @deprecated delete this once all the calls to this function are removed
     */
    public function excludeFromAuthentication($path)
    {
    }

    /**
     * Makes a given path accessible only for admins.
     *
     * @param $path
     * @deprecated delete this once all the calls to this function are removed
     */
    public function adminAccessOnly($path) {
    }

    /**
     * Returns all headers converted to lower case.
     *
     * @return array
     */
    private function getHeaders(): array {
        $retHeaders = [];
        $headers = $this->getallheaders();
        foreach ($headers as $key => $value) {
            $retHeaders[strtolower($key)] = $value;
        }
        return $retHeaders;
    }

    /**
     * get/parse the auth params
     * @return object {authType: 'credentials' | 'token', authData: {token?: string, username?: string, password?: string, tokenIssuer?: string, onBehalfOfUser?: string, onBehalfOfPersonalToken?: string}
     */
    public function getAuthParams(): object
    {
        if (!$this->authParams) {
            $this->parseAuthParams();
        }

        return $this->authParams;
    }

    /**
     * parse the auth params from the server data
     * authParams: object {authType: 'credentials' | 'token', authData: {token?: string, username?: string, password?: string, tokenIssuer?: string, onBehalfOfUser?: string, onBehalfOfPersonalToken?: string}, reAuthData: {password: ?string, token: ?string, code2fa: ?string}
     */
    private function parseAuthParams(): void
    {
        // set SetEnvIf Authorization "(.*)" HTTP_AUTHORIZATION=$1 in .htaccessfile

        // get the headers
        $headers = $this->getHeaders();

        // specific handling if header sets enforced authorization none we process unauthorized
        // this uspports passing by any accidentially or unwanted added authorization headers
        // it can be overwritten e.g. in .htaccess or any other rule in between
        // in this ca<se the user will simply not be authorized and the request will be handled anonymously
        if($headers['force-authorization-none'] == 'true') {
            $this->authParams = (object) [ 'authType' => 'none'];
            return;
        }

        $token = null;
        $tokenIssuer = null;
        $user = null;
        $pass = null;

        # some SAPIs/webserver configs do not surface the Authorization header through getallheaders()
        $authorizationHeader = $headers['authorization'] ?? $_SERVER['HTTP_AUTHORIZATION'] ?? null;

        if (!empty($headers['oauth-token'])) {

            $token = (object) [
                'access_token' => $headers['oauth-token'],
                'refresh_token' => $headers['oauth-refresh-token'],
                'expires_in' => $headers['oauth-token-valid-until'],
            ];

            $tokenIssuer = $headers['oauth-issuer'];

            if(empty($tokenIssuer)) {
                $tokenIssuer="SpiceCRM";
            }

        } elseif (!empty($authorizationHeader) && stripos($authorizationHeader, 'Bearer ') === 0) {

            # a standard "Authorization: Bearer <token>" header (used by generic API/MCP clients that
            # don't know about our oauth-token/oauth-issuer headers) is treated as an api key, exactly
            # like the same token presented via oauth-token with oauth-issuer: APIKey
            $token = (object) [
                'access_token' => trim(substr($authorizationHeader, 7)),
            ];

            $tokenIssuer = 'APIKey';

        } elseif (!empty($_SERVER['PHP_AUTH_USER']) && !empty($_SERVER['PHP_AUTH_PW'])) {

            $user = $_SERVER['PHP_AUTH_USER'];
            $pass = $_SERVER['PHP_AUTH_PW'];

        } elseif (!empty($_GET['PHP_AUTH_DIGEST_RAW'])) {

            list($user, $pass) = explode(':', base64_decode(str_replace('Basic ', '', $_GET['PHP_AUTH_DIGEST_RAW'])));

        } elseif (isset($_SERVER['REDIRECT_HTTP_AUTHORIZATION'])) {

            list($user, $pass) = explode(':', base64_decode(substr($_SERVER['REDIRECT_HTTP_AUTHORIZATION'], 6)));
        }

        $authType = !empty($token) ? 'token' : ($user && $pass ? 'credentials' : 'none');

        $authData = [
            'tokenIssuer' => $tokenIssuer
        ];

        # delegation: the authenticated owner (api key owner or credentials owner) acts on behalf of the target user
        if (SpiceConfig::getInstance()->get('system.impersonation_enabled')) {
            if (!empty($headers['x-on-behalf-of'])) {
                $authData['onBehalfOfUser'] = self::getUsername($headers['x-on-behalf-of']);
            }

            # personal token of the target user, identifies the user for api keys that enforce impersonation
            if (!empty($headers['x-on-behalf-of-personal-token'])) {
                $authData['onBehalfOfPersonalToken'] = $headers['x-on-behalf-of-personal-token'];
            }
        }

        if ($authType == 'token') {
            $authData['token'] = $token;
        } elseif ($user && $pass) {
            $authData['username'] = self::getUsername($user);
            $authData['password'] = $pass;
            $authData['code2fa'] = $headers['code2fa'];
            $authData['deviceID'] = $headers['device-id'];
            $authData['rememberDevice'] = $headers['remember-device'];
        }

        # credentials to re-authenticate the authenticated user, the password is base64 encoded
        $reAuthData = [
            'password' => !empty($headers['spice-reauth-password']) ? base64_decode($headers['spice-reauth-password']) : null,
            'token' => !empty($headers['spice-reauth-token']) ? $headers['spice-reauth-token'] : null,
            'code2fa' => !empty($headers['spice-reauth-code2fa']) ? $headers['spice-reauth-code2fa'] : null,
        ];

        $this->authParams = (object) ['authData' => (object) $authData, 'authType' => $authType, 'tenantID' => $headers['tenant-id'], 'reAuthData' => (object) $reAuthData];
    }

    /**
     * find user by username or check alias
     * @param string $username
     * @return User|null
     */
    private static function getUsername(string $username): ?string
    {
        $user = (BeanFactory::newBean('Users'))->findByUsername($username);

        if (!$user) $user = UserAlias::findUser($username);

        return $user?->user_name ?: $username;
    }


    /**
     * Initialize Error Handling
     * Each thrown Exception is caught here and is available in $exception.
     */
    private function initErrorHandling() {
        $this->app->add(ErrorMiddleware::class);
        $this->app->add(ExceptionMiddleware::class);
        # displayErrorDetails must stay tied to stack_trace_errors and require an authenticated caller:
        # this is Slim's own fallback handler, reached for any \Throwable that ExceptionMiddleware does not
        # catch (e.g. \Error, \TypeError), and it must never leak details to an unauthenticated request.
        # authenticate() already ran in index.php before RESTManager::initialize() gets here, so the
        # current request's auth state is already settled by this point.
        $this->app->addErrorMiddleware(SpiceUtils::getResponseStackTraceLevel() > 0, true, true);
    }

    /**
     * kind of deprecated... only use outside of slim
     *
     * todo should be moved to some error handler/logger class. if it's even still necessary at all.
     * @param $exception
     * @return string
     */
    public function outputError($exception) {
        $stackTraceLevel = SpiceUtils::getResponseStackTraceLevel();

        if (is_object($exception)) {
            if (is_a( $exception, Exception::class)) {
                if ($exception->isFatal()) {
                    LoggerManager::getLogger()->fatal($exception->getMessageToLog() . ' in '
                        . $exception->getFile() . ':' . $exception->getLine() );
                }
                $responseData = $exception->getResponseData();
                if (get_class( $exception ) === Exception::class && $stackTraceLevel > 0) {
                    $responseData['line']  = $exception->getLine();
                    $responseData['file']  = $exception->getFile();
                    $responseData['trace'] = $exception->getTrace();
                }
                $httpCode = $exception->getHttpCode();
            } else {
                if ($stackTraceLevel > 0) {
                    $responseData = [
                        'message' => $exception->getMessage(),
                        'line'    => $exception->getLine(),
                        'file'    => $exception->getFile(),
                    ];
                    if($stackTraceLevel > 1) {
                        $responseData['trace'] = $exception->getTrace();
                    }
                } else {
                    $responseData['error'] = ['message' => 'Application Error.'];
                }
                $httpCode = $exception->getCode();
            }
        } else {
            LoggerManager::getLogger()->fatal($exception);
            $responseData['error'] = ['message' => $stackTraceLevel ? $exception : 'Application Error.'];
            $httpCode = 500;
        }

        http_response_code($httpCode ? $httpCode : 500);
        $json = json_encode(['error' => $responseData], JSON_PARTIAL_OUTPUT_ON_ERROR);
        if (!$json) {
            echo json_encode(['error' => 'Error while JSON encoding of an exception: '
                . json_last_error_msg() . '... with exception message: ' . $exception->getMessage()]);
        } else {
            echo $json;
        }

        exit;

    }

    /**
     * Generates the swagger definition of the API;
     * @param string $node
     * @param array|null $extensions
     * @param array|null $modules
     * @return string
     */
    public function getSwagger(string|null $selectedRoute, bool $includeSubroutes ,?array $extensions, ?array $modules, string $node = "/"): string {
        $swaggerGenerator = new SpiceSwaggerGenerator($selectedRoute, $includeSubroutes,$this->routes,  $this->extensions, $extensions, $modules, $node);
        return $swaggerGenerator->generateSwaggerFile();
    }

    /**
     * Initializes the logger middleware. It logs the traffic into the sysapilog table.
     */
    private function initLogging(): void {
        $this->app->add(LoggerMiddleware::class);
    }


    /**
     * Sets general global settings.
     */
    private function initGlobals(): void {
        // some general global settings
        // disable fixup format added to pürevent fixup format in sugarbean .. invalidates float based on user settings
        global $disable_fixup_format;
        $disable_fixup_format = true;

        if (isset(SpiceConfig::getInstance()->config['sessionMaxLifetime'])) {
            ini_set('session.gc_maxlifetime', SpiceConfig::getInstance()->config['sessionMaxLifetime']);
        }

        // handle the error reporting for the REST APOI accoridng to the Config Settings
        if (isset(SpiceConfig::getInstance()->config['krest']['error_reporting'])) {
            error_reporting(SpiceConfig::getInstance()->config['krest']['error_reporting']);
        }

        if (isset(SpiceConfig::getInstance()->config['krest']['display_errors'])) {
            ini_set('display_errors', SpiceConfig::getInstance()->config['krest']['display_errors']);
        }
    }

    /**
     * Preflight rate limit check, meant to be run as early as possible in the request lifecycle
     * (before routing/dispatch, but once the DB connection is available).
     *
     * Extracts the requested username and OAuth token (if present) from the raw auth headers, as well
     * as the client IP address, and checks each of them against the rate limiter.
     *
     * @throws ErrorHandlers\TooManyRequestsException
     * @throws ErrorHandlers\UnauthorizedException
     */
    public function preflightRateLimitCheck(): void {
        if (!SpiceRateLimiter::getInstance()->hasRules()) return;

        $httpMethod = $_SERVER['REQUEST_METHOD'] ?? 'GET';
        $authParams = $this->getAuthParams();

        SpiceRateLimiter::getInstance()->check($httpMethod, 'ip', SpiceUtils::getClientIP());

        $username = $authParams->authData->username ?? null;

        if (!empty($authParams->authData->token->access_token)) {
            SpiceRateLimiter::getInstance()->check($httpMethod, 'token', $authParams->authData->token->access_token);

            if ($authParams->authType === 'token') {
                $username = $this->getUsernameFromToken($authParams->authData->token->access_token);
            }
        }

        if (!empty($username)) {
            SpiceRateLimiter::getInstance()->check($httpMethod, 'username', $username);
        }
    }

    /**
     * Resolves the username behind a token, by loading the session the token identifies  and reading the authenticated user name it holds.
     *
     * @param string $token
     * @return string|null
     */
    private function getUsernameFromToken(string $token): ?string {
        session_id($token);
        session_start();
        $username = $_SESSION['authenticated_user_name'] ?? null;
        session_write_close();

        return $username ?? null;
    }

    /**
     * Add the rate limiter if necessary.
     *
     * @throws ErrorHandlers\TooManyRequestsException
     */
    private function initRateLimiter() {
        // check if the rate Limiter is active
        if (SpiceRateLimiter::getInstance()->hasRules()) {
            $this->app->add(
                function ($request, $next) {
                    $userId = AuthenticationController::getInstance()->getCurrentUser()->id ?? null;
                    SpiceRateLimiter::getInstance()->check($request->getMethod(), 'userid', $userId);
                    return $next->handle($request);
                }
            );
        }
    }

    /**
     * Initializes extensions and routes.
     * todo in the route definition save an info if a route is custom or core
     */
    private function initExtensions() {
        // check if we have extension in the local path
        $checkRootPaths = ['include', 'modules',
            'extensions/include', 'extensions/modules',
            'custom/modules', 'custom/include'];
        foreach ($checkRootPaths as $checkRootPath) {
            $KRestDirHandle = opendir("./$checkRootPath");
            if ($KRestDirHandle) {
                while (($KRestNextDir = readdir($KRestDirHandle)) !== false) {
                    if ($KRestNextDir != '.' && $KRestNextDir != '..' && is_dir("./$checkRootPath/$KRestNextDir")) {
                        $this->initExtensionsInFolder("./$checkRootPath/$KRestNextDir");
                    }
                }
            }
        }

        $this->sortRoutes();
    }

    private function initExtensionsInFolder(string $folderPath) {
        $apiExtensionPath = $folderPath . '/api/extensions';
        if (file_exists($apiExtensionPath)) {
            $extensionPath = $apiExtensionPath;
        } else {
            return;
        }

        $this->isCustomExtension = (bool) strpos($extensionPath, 'custom');
        $dirHandle = opendir($extensionPath);
        if ($dirHandle) {
            while (false !== ($nextFile = readdir($dirHandle))) {
                if (preg_match('/.php$/', $nextFile)) {
                    require_once ($extensionPath . '/' . $nextFile);
                }
            }
        }
    }

    /**
     * Initializes the routes, by iterating over the $routes array and registering them with the slim app.
     * @throws Exception
     * @throws \Exception
     */
    public function initRoutes(): void {

        $authController = AuthenticationController::getInstance();

        # api users are additionally restricted to routes whose scope is covered by their api_user_scopes grants;
        $currentUser = $authController->getCurrentUser();
        $userId = $currentUser->id;
        $isApiUser = $authController->isAuthenticated() && ($currentUser->is_api_user == 1);

        # an impersonating request is scoped against the impersonating user, not the impersonated user itself
        if ($authController->isAuthenticated() && $authController->isImpersonated()) {
            $db = DBManagerFactory::getInstance();
            $userId = $authController->getImpersonatingUserId();
            $quotedUserId = $db->quote($userId);
            $isApiUser = (bool) $db->getOne("SELECT is_api_user FROM users WHERE id = '$quotedUserId' AND is_api_user = 1 AND deleted = 0 AND status = 'Active'");
        }

        $userScopes  = $isApiUser ? ApiUserScopes::getScopesForUser($userId) : [];

        # a route the caller may not use is normally not registered at all, so the answer is the 404 of
        # a route that does not exist. With system.disclose_protected_routes the route is registered
        # and answers for itself instead: 401 when nobody is authenticated, 403 when somebody is but
        # may not use it. The three questions - does the route exist, is the caller authenticated, may
        # this caller use it - then have three different answers rather than one.
        $discloseProtectedRoutes = !empty(SpiceConfig::getInstance()->config['system']['disclose_protected_routes']);

        foreach ($this->routes as $route) {
            if (isset($route['method']) && isset($route['route']) && isset($route['class'])
                && isset($route['function'])) {

                $isPublic = isset($route['options']['noAuth']) && $route['options']['noAuth'] === true;
                $requiresAuthentication = false;
                $deniedByScope = false;

                # prevent access to routes that require authentication when the user is not authenticated
                if (!$authController->isAuthenticated() && !$isPublic) {
                    if (!$discloseProtectedRoutes) continue;

                    $requiresAuthentication = true;
                }

                if ($isApiUser && !$isPublic && !ApiUserScopes::routeIsAllowed($route, $userScopes)) {
                    if (!$discloseProtectedRoutes) continue;

                    $deniedByScope = true;
                }

                if (!class_exists($route['class'])) {
                    throw new Exception("RestManager failed initialize route. Class does not exist calling {$route['class']}");
                }

                $routeObject = $this->app->{$route['method']}($route['route'], [new $route['class'](), $route['function']]);

                # an administration route (admin only, or open to the Administration ACL action of its dictionaries) is guarded per call
                if (AdministrationScopes::isAdministrationRoute($route)) {
                    $isAdminOnly = isset($route['options']['adminOnly']) && $route['options']['adminOnly'] === true;
                    $isScopeChecked = $isApiUser && !$isPublic && !$deniedByScope;
                    $routeObject->add(new AdministrationAccessMiddleware($route, $isAdminOnly, $isScopeChecked ? $userScopes : null));
                }

                // add validation for API only
                if (isset($route['options']['apiOnly']) && $route['options']['apiOnly'] === true) {
                    $routeObject->add(ApiOnlyAccessMiddleware::class);
                }

                // add validation for specific IP addresses only
                if ( isset( $route['options']['ipClients'] ) and ( is_string( $route['options']['ipClients'] ) or is_array( $route['options']['ipClients'] ) or $route['options']['ipClients'] === true )) {
                    $routeObject->add(ipClientsMiddleware::class);
                }

                if (isset($route['options']['moduleRoute']) && $route['options']['moduleRoute'] === true) {
                    $routeObject->add(ModuleRouteMiddleware::class);
                }

                if (isset($route['options']['validate']) && $route['options']['validate'] === true) {
                    $routeObject->add(ValidationMiddleware::class);
                }

                # ids and modules are checked on every route, also on routes without full validation
                $routeObject->add(IdentifierValidationMiddleware::class);

                if (!$authController->isAdmin() && !empty($authController->systemtenantid) && in_array($route['method'], ['put', 'post', 'delete']) && $route['function'] !== 'acceptLegalNotice') {
                    $routeObject->add(TenantMiddleware::class);
                }

                if (isset($route['options']['middleware']) && is_array($route['options']['middleware'])) {
                    foreach ($route['options']['middleware'] as $middlewareClass) {
                        if (class_exists($middlewareClass)) {
                            $routeObject->add($middlewareClass);
                        }
                    }
                }

                # runs before the route middlewares so none of them acts before the user proved the identity again
                if (!empty($route['options']['requireReAuth'])) {
                    $routeObject->add(RequireReAuthenticationMiddleware::class);
                }

                # runs before the re-authentication so an impersonating user is refused before proving any identity
                if (!empty($route['options']['denyImpersonation'])) {
                    $routeObject->add(DenyImpersonationMiddleware::class);
                }

                # added last so they run first: a caller who may not be here is turned away before any
                # middleware of the route itself opens a transaction or reads a body
                if ($deniedByScope) {
                    $routeObject->add(ApiUserScopeMiddleware::class);
                }

                if ($requiresAuthentication) {
                    $routeObject->add(RequireAuthenticationMiddleware::class);
                }
            }
        }
    }

    public function getRoutes(): array {
        return array_values($this->routes);
    }

    /**
     * the definition of a route by the identifier Slim gave it, with the options of its enum parameters loaded, null when the app handling the request has no such route
     * @param string $routeIdentifier e.g. route17
     * @param string $method in lower case, e.g. post
     * @return array|null
     * @throws \Exception when the options of an enum parameter can not be loaded
     */
    public function getRoute($routeIdentifier, $method) {
        # each app numbers its routes itself, so the identifier is resolved in the app handling the request at the moment
        $routes = ($this->activeApp ?? $this->app)->getRouteCollector()->getRoutes();

        if (isset($routes[$routeIdentifier])) {
            $routeKey = $method . ':' . $routes[$routeIdentifier]->getPattern();

            $route = $this->routes[$routeKey];

            foreach ($route['parameters'] as $paramName => $paramDefinition) {
                if ($paramDefinition['type'] == 'enum' && is_string($paramDefinition['options'])) {
                    $domainLoader = new SpiceDictionaryDomainLoader();
                    $route['parameters'][$paramName]['options'] = $domainLoader->loadValidationValuesForDomain($paramDefinition['options']);
                }
            }

            return $route;
        }
    }

    /**
     * Returns the registered extensions the login screen needs, the only ones handed to an unauthenticated client.
     *
     * @return array<string, array{version: string, config: array|null}>
     */
    public function getInitialExtensions(): array {
        return array_intersect_key($this->extensions, array_flip(self::INITIAL_EXTENSIONS));
    }

    /**
     * Performs a check if the given is string is a name of a extension registered in the system.
     *
     * @param string $searchedExtension
     * @return bool
     */
    public function extensionExists(string $searchedExtension): bool {
        foreach ($this->extensions as $extensionName => $extension) {
            if ($extensionName == $searchedExtension) {
                return true;
            }
        }

        return false;
    }

    private function sortRoutes(): void
    {
        uksort($this->routes, function($a, $b) {
            return $this->countRouteParameters($a) - $this->countRouteParameters($b);
        });
    }

    /**
     * Returns the number of nonspecific parameters in a route.
     * For example '/module/{beanName}/export/{beanId}' return 2.
     *
     * @param string $routeString
     * @return int
     */
    private function countRouteParameters(string $routeString): int
    {
        preg_match_all('/\{[^}]+\}/', $routeString, $matches);

        return count($matches[0]);
    }
}
