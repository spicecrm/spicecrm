<?php
/***** SPICE-HEADER-SPACEHOLDER *****/

use SpiceCRM\includes\RESTManager;
use SpiceCRM\modules\UOMUnits\api\controllers\UOMUnitsController;

/**
 * get a Rest Manager Instance
 */
$RESTManager = RESTManager::getInstance();

/**
 * register the Extension
 */
$RESTManager->registerExtension('uomunits', '1.0');

/**
 * fill in routes array
 */
$routes = [
    [
        'method' => 'get',
        'route' => '/system/uomunits',
        'class' => UOMUnitsController::class,
        'function' => 'getUnits',
        'description' => 'loads the units of measure',
        'options' => ['validate' => true],
        'parameters' => []
    ],
    [
        'method' => 'put',
        'route' => '/system/uomunits/loadfromfile',
        'class' => UOMUnitsController::class,
        'function' => 'loadDefaultUnits',
        'description' => 'loads the most common units of measure into the uomunits table',
        'options' => ['adminOnly' => true],
        'parameters' => []
    ]
];

$RESTManager->registerRoutes($routes);
