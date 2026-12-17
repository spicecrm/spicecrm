<?php

/***** SPICE-HEADER-SPACEHOLDER *****/

// the php error settings come before everything else: php's built-in defaults display errors, and
// a deprecation raised while a vendor file is being compiled - php 8.4 against a library written
// for an older one - is printed by the require below, long before the settings further down could
// turn the display off. it lands in the response body ahead of the json and breaks every caller
error_reporting(E_ERROR);
ini_set('display_errors', 0);
ini_set('display_startup_errors', 0);

// require the autoloader
require_once 'vendor/autoload.php';

use DI\Container;
use Slim\Factory\AppFactory;
use SpiceCRM\includes\authentication\AuthenticationController;
use SpiceCRM\includes\DataStreams\StreamFactory;
use SpiceCRM\includes\ErrorHandlers\SystemNotInstalledException;
use SpiceCRM\includes\Middleware\DeveloperMiddleware;
use SpiceCRM\includes\SpiceBeans\SpiceModules;
use SpiceCRM\includes\SpiceDictionary\database\DBManagerFactory;
use SpiceCRM\includes\SpiceDictionary\SpiceDictionary;
use SpiceCRM\includes\SpiceDictionary\SpiceDictionaryHandler;
use SpiceCRM\includes\SpiceInstaller\SpiceInstaller;
use SpiceCRM\includes\SpiceLanguages\SpiceLanguageManager;
use SpiceCRM\includes\SpiceSlim\SpiceResponseFactory;
use SpiceCRM\includes\SugarObjects\SpiceConfig;
use SpiceCRM\includes\utils\SpiceUtils;
use SpiceCRM\modules\SystemTenants\SystemTenant;

register_shutdown_function([SpiceUtils::class, 'spiceCleanup']);

//set some basic php settings ensure they are proper if not set in the php.ini as it shoudl have been
ini_set('session.use_cookies', '0');
date_default_timezone_set('UTC');

// header('Access-Control-Allow-Origin: *');
header('Access-Control-Allow-Methods: *');
header('Content-Type: application/json');


$RESTManager = SpiceCRM\includes\RESTManager::getInstance();

try {
    // check that we have a config
    if(!SpiceConfig::getInstance()->configExists()){
        throw new SystemNotInstalledException();
    }

    // ToDo: remove this as we discontinue legacy support
    SpiceDictionaryHandler::loadLegacyFiles();

    // sets the DB Config
    DBManagerFactory::setDBConfig();

    // preflight rate limit check based on username, client IP and OAuth token
    $RESTManager->preflightRateLimitCheck();

    // if we have multitenenacy process the swiucth to the proper tenant
    SystemTenant::processTenantSwitch();

    // loads the config
    SpiceConfig::getInstance()->reloadConfig();

    // check if we have a system package change detected to process or are loading
    SpiceInstaller::checkForSystemPackageChanges();

    // set the current language
    SpiceLanguageManager::setCurrentLanguage();

    // initialize Slim
    $slimContainer = new Container();
    AppFactory::setContainer($slimContainer);
    $app = AppFactory::create(new SpiceResponseFactory());

    $app->addBodyParsingMiddleware();
    $app->mode = 'production';

    //determine base path
    $appBasePath = SpiceUtils::determineAppBasePath();
    if ($appBasePath !== null) {
        $app->setBasePath($appBasePath);
    } else {
        throw new Exception("Unable to determine App Base Path");
    }

    // add the developer middleware
    $app->add(DeveloperMiddleware::class);

    // authenticate
    AuthenticationController::getInstance()->authenticate();

    // load the data streams
    StreamFactory::initialize();

    // load the modules first
    SpiceModules::getInstance()->loadModules();

    if (!empty(SpiceConfig::getInstance()->config['session_dir'])) {
        session_save_path(SpiceConfig::getInstance()->config['session_dir']);
    }

    // initialize the REST Manager
    $RESTManager->initialize($app);

    // run the request
    $RESTManager->app->run();

} catch (SpiceCRM\includes\ErrorHandlers\Exception|Exception|Throwable $e) {
    $RESTManager->outputError($e);
}
