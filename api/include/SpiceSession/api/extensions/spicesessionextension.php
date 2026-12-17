<?php

/***** SPICE-HEADER-SPACEHOLDER *****/
use SpiceCRM\includes\RESTManager;
use SpiceCRM\includes\SpiceSession\api\controllers\SpiceSessionController;
use SpiceCRM\includes\Middleware\ValidationMiddleware;

/**
 * register the Extension
 */
RESTManager::getInstance()->registerExtension('spicesession', '1.0', [], [
    [
        'method' => 'get',
        'route' => '/admin/spicesession/sessions',
        'class' => SpiceSessionController::class,
        'function' => 'getSessions',
        'description' => 'returns all sessions currently held by the configured session handler',
        'options' => ['adminOnly' => true]
    ],
    [
        'method' => 'get',
        'route' => '/admin/spicesession/session/{id}',
        'class' => SpiceSessionController::class,
        'function' => 'getSession',
        'description' => 'returns the deserialized content of a session',
        'options' => ['adminOnly' => true],
        'parameters' => [
            'id' => [
                'in' => 'path',
                'description' => '',
                'type' => ValidationMiddleware::TYPE_ALPHANUMERIC
            ]
        ]
    ],
    [
        'method' => 'delete',
        'route' => '/admin/spicesession/session/{id}',
        'class' => SpiceSessionController::class,
        'function' => 'deleteSession',
        'description' => 'deletes a session, e.g. to force a user to log out',
        'options' => ['adminOnly' => true],
        'parameters' => [
            'id' => [
                'in' => 'path',
                'description' => '',
                'type' => ValidationMiddleware::TYPE_ALPHANUMERIC
            ]
        ]
    ],
]);
