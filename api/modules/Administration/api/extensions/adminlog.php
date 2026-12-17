<?php
/***** SPICE-HEADER-SPACEHOLDER *****/

use SpiceCRM\includes\Middleware\ValidationMiddleware;
use SpiceCRM\includes\RESTManager;
use SpiceCRM\modules\Administration\api\controllers\AdminLogController;

$routes = [
    [
        'method' => 'get',
        'route' => '/admin/log/info',
        'class' => AdminLogController::class,
        'function' => 'logInfo',
        'description' => 'returns which logs are available to read on this server',
        'options' => ['adminOnly' => true, 'validate' => true],
        'parameters' => []
    ],
    [
        'method' => 'get',
        'route' => '/admin/log/tail',
        'class' => AdminLogController::class,
        'function' => 'tailLog',
        'description' => 'returns new lines appended to the selected log file since the given offset, optionally filtered by a grep string',
        'options' => ['adminOnly' => true, 'validate' => true],
        'parameters' => [
            'log' => [
                'in' => 'query',
                'type' => ValidationMiddleware::TYPE_ENUM,
                'options' => ['spicecrm', 'phperror'],
                'description' => 'which log to read; defaults to the spicecrm application log',
                'required' => false
            ],
            'offset' => [
                'in' => 'query',
                'type' => ValidationMiddleware::TYPE_NUMERIC,
                'description' => 'byte offset to read the log file from; omit for the initial tail',
                'required' => false
            ],
            'grep' => [
                'in' => 'query',
                'type' => ValidationMiddleware::TYPE_STRING,
                'description' => 'only return lines containing this string',
                'required' => false
            ],
        ]
    ],
    [
        'method' => 'get',
        'route' => '/admin/log/download',
        'class' => AdminLogController::class,
        'function' => 'downloadLog',
        'description' => 'downloads the full selected log file',
        'options' => ['adminOnly' => true, 'validate' => true],
        'parameters' => [
            'log' => [
                'in' => 'query',
                'type' => ValidationMiddleware::TYPE_ENUM,
                'options' => ['spicecrm', 'phperror'],
                'description' => 'which log to download; defaults to the spicecrm application log',
                'required' => false
            ],
        ]
    ],
];

/**
 * register the Extension
 */
RESTManager::getInstance()->registerExtension('adminlog', '1.0', [], $routes);
