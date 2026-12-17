<?php
use SpiceCRM\includes\SpiceInstaller\REST\controllers\SpiceInstallerController;
use SpiceCRM\includes\RESTManager;
use SpiceCRM\includes\Middleware\ValidationMiddleware;


$RESTManager = RESTManager::getInstance();

$routes = [
    [
        'method'      => 'get',
        'route'       => '/install/sysinfo',
        'class'       => SpiceInstallerController::class,
        'function'    => 'getSysInfo',
        'description' => 'check on url rewrite',
        'options'     => ['noAuth' => true, 'true' => false],
    ],
    [
        'method'      => 'get',
        'route'       => '/install/check',
        'class'       => SpiceInstallerController::class,
        'function'    => 'checkSystem',
        'description' => 'get an array of systemrequirements and their status',
        'options'     => ['noAuth' => true, 'true' => false],
    ],
    [
        'method'      => 'get',
        'route'       => '/install/checkreference',
        'class'       => SpiceInstallerController::class,
        'function'    => 'checkReference',
        'description' => 'check if reference database is accessible',
        'options'     => ['noAuth' => true, 'true' => false],
    ],
    [
        'method'      => 'get',
        'route'       => '/install/getlanguages',
        'class'       => SpiceInstallerController::class,
        'function'    => 'getLanguages',
        'description' => 'get config data from reference database',
        'options'     => ['noAuth' => true, 'true' => false],
    ],
    [
        'method'      => 'post',
        'route'       => '/install/checkfts',
        'class'       => SpiceInstallerController::class,
        'function'    => 'checkFTS',
        'description' => 'check connection to elactic server',
        'options'     => ['noAuth' => true, 'true' => false],
        'parameters'  => [
            'protocol' => [
                'in' => 'body',
                'type' => ValidationMiddleware::TYPE_STRING,
                'description' => 'the protocol used to access server http|https',
                'example' => 'http',
                'required' => true,
            ],
            'server' => [
                'in' => 'body',
                'type' => ValidationMiddleware::TYPE_STRING,
                'description' => 'the name of the class to to create a database instance in CRM',
                'example' => 'localhost',
                'required' => true,
            ],
            'port' => [
                'in' => 'body',
                'type' => ValidationMiddleware::TYPE_STRING,
                'description' => 'the port to access elatic server',
                'example' => '9200',
                'required' => true,
            ],
            'prefix' => [
                'in' => 'body',
                'type' => ValidationMiddleware::TYPE_STRING,
                'description' => 'the prefix to set in index names',
                'example' => 'spicecrm_',
                'required' => true,
            ],
        ]
    ],
    [
        'method'      => 'post',
        'route'       => '/install/process',
        'class'       => SpiceInstallerController::class,
        'function'    => 'install',
        'description' => 'run installation process',
        'options'     => ['noAuth' => true, 'true' => false],
    ],
];

$RESTManager->registerExtension('spiceinstaller', '1.0', [], $routes);
