<?php

/***** SPICE-HEADER-SPACEHOLDER *****/
use SpiceCRM\includes\RESTManager;
use SpiceCRM\includes\SpiceBeanGuides\api\controllers\SpiceBeanGuidesController;
use SpiceCRM\includes\Middleware\ValidationMiddleware;
use SpiceCRM\includes\SpiceBeanGuides\api\controllers\SpiceBeanGuidesKanbanMigrationController;

/**
 * get a Rest Manager Instance
 */
$RESTManager = RESTManager::getInstance();

$routes = [
    [
        'method' => 'get',
        'route'  => '/common/spicebeanguide/kanbanMigration',
        'class'  => SpiceBeanGuidesKanbanMigrationController::class,
        'function' => 'kanbanMigrationQuery',
        'description' => '',
        'options' => ['noAuth' => false, 'adminOnly' => true],
    ],
    [
        'method' => 'post',
        'route'  => '/common/spicebeanguide/kanbanMigration',
        'class'  => SpiceBeanGuidesKanbanMigrationController::class,
        'function' => 'migrateKanban',
        'description' => '',
        'options' => ['noAuth' => false, 'adminOnly' => true],
    ],
    [
        'method' => 'get',
        'route' => '/common/spicebeanguide/{guideId}/{module}/{beanid}/timetracking',
        'class' => SpiceBeanGuidesController::class,
        'function' => 'getBeanStageTimes',
        'description' => 'returns the seconds the record spent in each active stage of the bean guide, as an object keyed by the id of the stage. Only the stages of a bean guide flagged as time tracked are recorded, and the stage the record is on right now carries the time since it was entered.',
        'options' => ['noAuth' => false, 'adminOnly' => false],
        'parameters' => [
            'module' => [
                'in' => 'path',
                'description' => 'the module of the record',
                'type' => ValidationMiddleware::TYPE_MODULE,
                'example' => 'Opportunities'
            ],
            'beanid' => [
                'in' => 'path',
                'description' => 'the id of the record',
                'type' => ValidationMiddleware::TYPE_GUID,
                'example' => '894562d5-d74b-4587-a10a-fabe7ec2f696',
            ],
            'guideId' => [
                'in' => 'path',
                'description' => 'the id of the bean guide the stages belong to',
                'type' => ValidationMiddleware::TYPE_GUID,
                'example' => '894562d5-d74b-4587-a10a-fabe7ec2f696',
            ]
        ]
    ],
    [
        'method' => 'get',
        'route' => '/common/spicebeanguide/{guideId}/{module}/{beanid}',
        'class' => SpiceBeanGuidesController::class,
        'function' => 'getBeanStages',
        'description' => '',
        'options' => ['noAuth' => false, 'adminOnly' => false],
        'parameters' => [
            'module' => [
                'in' => 'path',
                'description' => 'the module',
                'type' => ValidationMiddleware::TYPE_MODULE,
                'example' => 'Opportunities'
            ],
            'beanid' => [
                'in' => 'path',
                'description' => 'the id of the record',
                'type' => ValidationMiddleware::TYPE_GUID,
                'example' => '894562d5-d74b-4587-a10a-fabe7ec2f696',
            ],
            'guideId' => [
                'in' => 'path',
                'description' => 'the bean guide id',
                'type' => ValidationMiddleware::TYPE_GUID,
                'example' => '894562d5-d74b-4587-a10a-fabe7ec2f696',
            ]
        ]
    ],
];

/**
 * register the Extension
 */
$RESTManager->registerExtension('spicebeanguides', '1.0', [], $routes);
