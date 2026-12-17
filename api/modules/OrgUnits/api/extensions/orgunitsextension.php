<?php
/***** SPICE-HEADER-SPACEHOLDER *****/

use SpiceCRM\includes\RESTManager;
use SpiceCRM\includes\Middleware\ValidationMiddleware;
use SpiceCRM\modules\OrgUnits\api\controller\OrgUnitsController;

/**
 * get a Rest Manager Instance
 */
$RESTManager = RESTManager::getInstance();

/**
 * register the Extension
 */
$RESTManager->registerExtension('OrgUnits', '1.0');

$routes = [
    [
        'method' => 'get',
        'route' => '/module/OrgUnits/{id}/employees',
        'class' => OrgUnitsController::class,
        'function' => 'getEmployees',
        'description' => 'returns all employees assigned via job positons to an org unit',
        'options' => ['validate' => true],
        'parameters' => [
            'id' => [
                'in' => 'path',
                'description' => 'OrgUnit id',
                'type' => 'guid',
                'required' => true
            ],
            'module' => [
                'in' => 'query',
                'description' => 'the related mpdule',
                'type' => ValidationMiddleware::TYPE_MODULE,
                'required' => false
            ],
            'getcount' => [
                'in' => 'query',
                'type' => ValidationMiddleware::TYPE_BOOL,
                'required' => false
            ],
            'offset' => [
                'in' => 'query',
                'type' => ValidationMiddleware::TYPE_NUMERIC,
                'required' => false
            ],
            'limit' => [
                'in' => 'query',
                'type' => ValidationMiddleware::TYPE_NUMERIC,
                'required' => false
            ],
            'fieldfilters' => [
                'in' => 'query',
                'type' => ValidationMiddleware::TYPE_COMPLEX,
                'required' => false
            ],
            'searchterm' => [
                'in' => 'query',
                'type' => ValidationMiddleware::TYPE_STRING,
                'required' => false
            ],
            'filterown' => [
                'in' => 'query',
                'type' => ValidationMiddleware::TYPE_BOOL,
                'required' => false
            ]
        ]
    ],
    [
        'method' => 'get',
        'route' => '/module/OrgUnits/{id}/figures',
        'class' => OrgUnitsController::class,
        'function' => 'getFigures',
        'description' => 'returns the figures an org chart shows on an org unit, taken from the employees holding a position of the unit today: the headcount (hc, every employee counted once), the summed FTE of their assignments (an assignment without FTE counts as one) and the heads, the employees holding a position marked as head as full employee records (a unit can have several, the list is empty when none is held). Without the HCM positions module all figures are zero. Fails with a not found error when the unit does not exist and with a forbidden error when the user may not view org units.',
        'options' => ['validate' => true],
        'parameters' => [
            'id' => [
                'in' => 'path',
                'description' => 'the id of the org unit',
                'example' => '482d4526-5182-3731-e4b2-67d44bef81c5',
                'type' => 'guid',
                'required' => true
            ]
        ],
        'responses' => [
            '200' => [
                'description' => 'the figures of the org unit',
                'content' => [
                    'application/json' => [
                        'schema' => [
                            'type' => 'object',
                            'properties' => [
                                'hc' => ['type' => ValidationMiddleware::TYPE_NUMERIC, 'description' => 'the employees holding a position of the unit today'],
                                'fte' => ['type' => ValidationMiddleware::TYPE_NUMERIC, 'description' => 'the summed FTE of the current assignments'],
                                'heads' => ['type' => ValidationMiddleware::TYPE_ARRAY, 'subtype' => ValidationMiddleware::TYPE_BEAN_SCHEMA, 'description' => 'the employees holding a head position today as full employee records, including the assignment fields jobposition_date_start, jobposition_date_end and jobposition_fte'],
                                'hasHeadPosition' => ['type' => ValidationMiddleware::TYPE_BOOL, 'description' => 'whether a position of the unit is marked as head, held or vacant']
                            ]
                        ]
                    ]
                ]
            ]
        ]
    ],
    [
        'method' => 'get',
        'route' => '/module/OrgUnits/{id}/members',
        'class' => OrgUnitsController::class,
        'function' => 'getMembers',
        'description' => 'returns the employees holding a position of an org unit today as a list of full employee records, one per position assignment, each with the assignment fields (jobposition_date_start, jobposition_date_end, jobposition_fte) and the position it holds: hcmjobposition_id, hcmjobposition_name and is_head (whether the position is marked as head of the unit). Heads come first, then the positions in their sequence and the employees by name. An assignment without start or end is open on that side. Without the HCM positions module the list is empty. Fails with a not found error when the unit does not exist and with a forbidden error when the user may not view org units.',
        'options' => ['validate' => true],
        'parameters' => [
            'id' => [
                'in' => 'path',
                'description' => 'the id of the org unit',
                'example' => '482d4526-5182-3731-e4b2-67d44bef81c5',
                'type' => 'guid',
                'required' => true
            ]
        ],
        'responses' => [
            '200' => [
                'description' => 'the employees of the org unit with their positions',
                'content' => [
                    'application/json' => [
                        'schema' => [
                            'type' => ValidationMiddleware::TYPE_ARRAY,
                            'subtype' => ValidationMiddleware::TYPE_BEAN_SCHEMA
                        ]
                    ]
                ]
            ]
        ]
    ]
];

$RESTManager->registerRoutes($routes);

