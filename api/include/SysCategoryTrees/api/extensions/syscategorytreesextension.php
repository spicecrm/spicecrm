<?php
/***** SPICE-HEADER-SPACEHOLDER *****/

use SpiceCRM\includes\RESTManager;
use SpiceCRM\includes\Middleware\ValidationMiddleware;
use SpiceCRM\includes\SpiceUI\api\controllers\SystemUIController;
use SpiceCRM\includes\SugarObjects\SpiceConfig;
use SpiceCRM\includes\SysCategoryTrees\api\controllers\SysCategoryTreesController;

$routes = [
    [
        'method' => 'get',
        'route' => '/configuration/spiceui/core/categorytrees',
        'class' => SysCategoryTreesController::class,
        'function' => 'getTrees',
        'description' => 'selects a tree without param',
        'options' => ['noAuth' => false, 'adminOnly' => false, 'validate' => true],
        'parameters' => []
    ],
    [
        'method' => 'post',
        'route' => '/configuration/spiceui/core/categorytrees/{id}',
        'class' => SysCategoryTreesController::class,
        'function' => 'addTree',
        'scope' => 'edit',
        'dictionaries' => ['syscategorytrees'],
        'description' => 'adds a new tree',
        'options' => ['noAuth' => false, 'adminOnly' => true, 'validate' => true],
        'parameters' => [
            'id' => [
                'in' => 'path',
                'description' => 'the id of the tree',
                'type' => ValidationMiddleware::TYPE_GUID
            ],
            'name' => [
                'in' => 'body',
                'description' => 'the name of the node',
                'type' => ValidationMiddleware::TYPE_STRING
            ],
            'add_params_component' => [
                'in' => 'body',
                'description' => 'the name of the selected component',
                'type' => ValidationMiddleware::TYPE_STRING,
                'required' => false
            ],
            'sysjsonschema_id' => [
                'in' => 'body',
                'description' => 'the id of the json schema describing the additional parameters of the nodes, empty for none',
                'type' => ValidationMiddleware::TYPE_STRING,
                'example' => '2c1d1b5e-8a8f-4a8e-9a43-0f3b3c7e9d21',
                'required' => false
            ]
        ]
    ],
    [
        'method' => 'put',
        'route' => '/configuration/spiceui/core/categorytrees/{id}',
        'class' => SysCategoryTreesController::class,
        'function' => 'updateTree',
        'scope' => 'edit',
        'dictionaries' => ['syscategorytrees'],
        'description' => 'updates the name, the add params component and the json schema of the add params of an existing tree',
        'options' => ['noAuth' => false, 'adminOnly' => true, 'validate' => true],
        'parameters' => [
            'id' => [
                'in' => 'path',
                'description' => 'the id of the tree',
                'type' => ValidationMiddleware::TYPE_GUID
            ],
            'name' => [
                'in' => 'body',
                'description' => 'the name of the tree',
                'type' => ValidationMiddleware::TYPE_STRING
            ],
            'add_params_component' => [
                'in' => 'body',
                'description' => 'the name of the component rendering the additional parameters of a node, empty to clear it',
                'type' => ValidationMiddleware::TYPE_STRING,
                'required' => false
            ],
            'sysjsonschema_id' => [
                'in' => 'body',
                'description' => 'the id of the json schema describing the additional parameters of the nodes, empty for none',
                'type' => ValidationMiddleware::TYPE_STRING,
                'example' => '2c1d1b5e-8a8f-4a8e-9a43-0f3b3c7e9d21',
                'required' => false
            ]
        ]
    ],
    [
        'method' => 'get',
        'route' => '/configuration/spiceui/core/categorytrees/{id}/categorytreenodes',
        'class' => SysCategoryTreesController::class,
        'function' => 'getTreeNodes',
        'description' => 'gets all the nodes of a tree',
        'options' => ['noAuth' => false, 'adminOnly' => false, 'validate' => true],
        'parameters' => [
            'id' => [
                'in' => 'path',
                'description' => 'the id of the tree',
                'type' => ValidationMiddleware::TYPE_GUID
            ],
            'all' => [
                'in' => 'query',
                'description' => 'set to true to retuns all (active and inactive and invalid)',
                'type' => ValidationMiddleware::TYPE_BOOL
            ]
        ]
    ],
    [
        'method' => 'post',
        'route' => '/configuration/spiceui/core/categorytrees/{id}/categorytreenodes',
        'class' => SysCategoryTreesController::class,
        'function' => 'postTreeNodes',
        'description' => 'saves all the nodes',
        'options' => ['noAuth' => false, 'adminOnly' => true, 'validate' => true, 'excludeBodyValidation' => true],
        'parameters' => [
            'id' => [
                'in' => 'path',
                'description' => 'the id of the tree',
                'type' => ValidationMiddleware::TYPE_GUID
            ]
        ]
    ],
    [
        'method' => 'get',
        'route' => '/configuration/spiceui/core/categorytrees/{id}/links',
        'class' => SysCategoryTreesController::class,
        'function' => 'getTreeLinks',
        'description' => 'gets linked data for a category Tree',
        'options' => ['noAuth' => false, 'adminOnly' => false, 'validate' => true],
        'parameters' => [
            'id' => [
                'in' => 'path',
                'description' => 'the id of the tree',
                'type' => ValidationMiddleware::TYPE_GUID
            ]
        ]
    ],
    [
        'method' => 'post',
        'route' => '/configuration/spiceui/core/categorytrees/{id}/links',
        'class' => SysCategoryTreesController::class,
        'function' => 'setTreeLinks',
        'description' => 'adds or updates a tree links',
        'options' => ['noAuth' => false, 'adminOnly' => true, 'validate' => true, 'excludeBodyValidation' => true],
        'parameters' => [
            'id' => [
                'in' => 'path',
                'description' => 'the id of the tree',
                'type' => ValidationMiddleware::TYPE_GUID
            ]
        ]
    ],
];

/**
 * register the Extension
 */
RESTManager::getInstance()->registerExtension(
    'categorytrees',
    '2.0',
    SpiceConfig::getInstance()->config['ui'],
    $routes
);
