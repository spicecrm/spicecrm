<?php

/***** SPICE-HEADER-SPACEHOLDER *****/
use SpiceCRM\includes\RESTManager;
use SpiceCRM\includes\SpiceRateLimiter\api\controllers\SpiceRateLimiterController;
use SpiceCRM\includes\Middleware\ValidationMiddleware;

/**
 * register the Extension
 */
RESTManager::getInstance()->registerExtension('spiceratelimiter', '1.0', [], [
    [
        'method' => 'get',
        'route' => '/admin/spiceratelimiter/blocked',
        'class' => SpiceRateLimiterController::class,
        'function' => 'getBlocked',
        'description' => 'returns the list of currently blocked allocations',
        'options' => ['adminOnly' => true]
    ],
    [
        'method' => 'delete',
        'route' => '/admin/spiceratelimiter/blocked/{key}',
        'class' => SpiceRateLimiterController::class,
        'function' => 'deleteBlocked',
        'description' => 'lifts the permanent block for a key',
        'options' => ['adminOnly' => true, 'validate' => true],
        'parameters' => [
            'key' => [
                'in' => 'path',
                'description' => 'the blocked key, as returned by GET /admin/spiceratelimiter/blocked',
                'type' => ValidationMiddleware::TYPE_STRING
            ]
        ]
    ],
]);
