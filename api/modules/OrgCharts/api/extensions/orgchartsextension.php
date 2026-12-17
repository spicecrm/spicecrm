<?php
/***** SPICE-HEADER-SPACEHOLDER *****/

use SpiceCRM\includes\RESTManager;
use SpiceCRM\includes\Middleware\ValidationMiddleware;
use SpiceCRM\modules\OrgCharts\api\controller\OrgChartsController;

/**
 * get a Rest Manager Instance
 */
$RESTManager = RESTManager::getInstance();

/**
 * register the Extension
 */
$RESTManager->registerExtension('OrgCharts', '1.0');

$routes = [
    [
        'method' => 'get',
        'route' => '/module/OrgCharts/{id}/allOrgunits',
        'class' => OrgChartsController::class,
        'function' => 'getOrgUnits',
        'description' => 'returns all orgunits for a chart to display in the org chart',
        'options' => ['validate' => true],
        'parameters' => [
            'id' => [
                'in' => 'path',
                'description' => 'Orgchart id',
                'type' => 'guid',
                'required' => true
            ]
        ]
    ],
    [
        'method' => 'put',
        'route' => '/module/OrgCharts/{id}/orgunit/{orgunitid}/{suborgunit}',
        'class' => OrgChartsController::class,
        'function' => 'addExistingOrgUnit',
        'description' => 'allocates an orgunit to the orgunit in the orgchart',
        'options' => ['validate' => true],
        'parameters' => [
            'id' => [
                'in' => 'path',
                'description' => 'Orgchart id',
                'type' => 'guid',
                'required' => true
            ],
            'orgunitid' => [
                'in' => 'path',
                'description' => 'Orgunit id',
                'type' => 'guid',
                'required' => true
            ],
            'suborgunit' => [
                'in' => 'path',
                'description' => 'Orgunit id of the id to be allocated',
                'type' => 'guid',
                'required' => true
            ]
        ]
    ],
    [
        'method' => 'get',
        'route' => '/module/OrgCharts/{id}/export',
        'class' => OrgChartsController::class,
        'function' => 'export',
        'description' => 'renders an org chart into a png image on the locally configured chrome, drawn by the org chart renderer the output templates use: all units expanded, staff units beside the line, user colors, remarks, heads, headcount and FTE, linked org charts as stacked cards. The response holds the image base64 encoded (content) with its mime type (mimetype). Fails with a forbidden error when the user may not export org charts and with a not found error when the org chart does not exist.',
        'options' => ['validate' => true],
        'parameters' => [
            'id' => [
                'in' => 'path',
                'description' => 'the id of the org chart',
                'example' => '3251c93f-0bec-1ab7-7f59-b55957d4c71c',
                'type' => 'guid',
                'required' => true
            ]
        ],
        'responses' => [
            '200' => [
                'description' => 'the rendered chart image',
                'content' => [
                    'application/json' => [
                        'schema' => [
                            'type' => 'object',
                            'properties' => [
                                'content' => ['type' => ValidationMiddleware::TYPE_STRING, 'description' => 'the png image, base64 encoded'],
                                'mimetype' => ['type' => ValidationMiddleware::TYPE_STRING, 'description' => 'image/png']
                            ]
                        ]
                    ]
                ]
            ]
        ]
    ]
];

$RESTManager->registerRoutes($routes);

