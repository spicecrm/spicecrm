<?php
/***** SPICE-HEADER-SPACEHOLDER *****/
use SpiceCRM\includes\RESTManager;
use SpiceCRM\modules\History\api\controllers\HistoryAISummaryController;
use SpiceCRM\includes\Middleware\ValidationMiddleware;

/**
 * get a Rest Manager Instance
 */
$RESTManager = RESTManager::getInstance();

/**
 * register the Extension
 */
$RESTManager->registerExtension('historyaisummary', '1.0');

$routes = [
    [
        'method'      => 'post',
        'route'       => '/module/History/fts/{parentmodule}/{parentid}/aisummary',
        'class'       => HistoryAISummaryController::class,
        'function'    => 'loadFTSHistoryAISummary',
        'description' => 'get an AI generated summary of the activity history of the specified bean',
        'options'     => ['noAuth' => false, 'adminOnly' => false, 'validate' => true],
        'parameters'  => [
            'parentmodule' => [
                'in' => 'path',
                'description' => 'name of the parent module',
                'type' => ValidationMiddleware::TYPE_MODULE,
                'example' => 'Accounts',
                'required' => true
            ],
            'parentid' => [
                'in' => 'path',
                'description' => 'id of the parent bean',
                'type' => ValidationMiddleware::TYPE_GUID,
                'example' => 'cda04b43-89b8-11eb-9bff-00fffe0c4f07',
                'required' => true
            ],
            'limit' => [
                'in' => 'body',
                'description' => 'maximum number of history entries to summarize. Capped by the configured maximum',
                'type' => ValidationMiddleware::TYPE_NUMERIC,
                'example' => '100',
                'required' => false
            ],
            'searchterm' => [
                'in' => 'body',
                'description' => 'optional searchterm to summarize only the matching history entries',
                'type' => ValidationMiddleware::TYPE_STRING,
                'example' => 'proposal January',
                'required' => false
            ],
            'own' => [
                'in' => 'body',
                'description' => '',
                'type' => ValidationMiddleware::TYPE_STRING,
                'example' => 'true',
                'required' => false
            ],
            'objects' => [
                'in' => 'body',
                'description' => '',
                'type' => ValidationMiddleware::TYPE_STRING,
                'example' => '[]',
                'required' => false
            ]
        ],
        'responses' => [
            '200' => [
                'description' => 'OK',
                'content' => [
                    'application/json' => [
                        'schema' => [
                            'type' => ValidationMiddleware::TYPE_OBJECT,
                            'properties' => [
                                'summary' => ['type' => ValidationMiddleware::TYPE_STRING],
                                'itemcount' => ['type' => ValidationMiddleware::TYPE_NUMERIC],
                                'totalcount' => ['type' => ValidationMiddleware::TYPE_NUMERIC]
                            ]
                        ]
                    ]
                ]
            ]
        ]
    ],
    [
        'method'      => 'get',
        'route'       => '/module/History/fts/{parentmodule}/{parentid}/aisummary/activities',
        'class'       => HistoryAISummaryController::class,
        'function'    => 'loadFTSHistoryAISummaryActivities',
        'description' => 'for summary agents: the activity history of a record, newest first, condensed to the module, the date and the content fields of every activity, with the number of activities returned and the number the record has in total',
        'mcpToolName' => 'get_activity_history',
        'scope'       => 'read',
        'options'     => ['noAuth' => false, 'adminOnly' => false, 'validate' => true],
        'parameters'  => [
            'parentmodule' => [
                'in' => 'path',
                'description' => 'name of the module of the record the history belongs to',
                'type' => ValidationMiddleware::TYPE_MODULE,
                'example' => 'Accounts',
                'required' => true
            ],
            'parentid' => [
                'in' => 'path',
                'description' => 'id of the record the history belongs to',
                'type' => ValidationMiddleware::TYPE_GUID,
                'example' => 'cda04b43-89b8-11eb-9bff-00fffe0c4f07',
                'required' => true
            ],
            'limit' => [
                'in' => 'query',
                'description' => 'maximum number of activities to return, capped by the configured maximum',
                'type' => ValidationMiddleware::TYPE_NUMERIC,
                'example' => '100',
                'required' => false
            ]
        ],
        'responses' => [
            '200' => [
                'description' => 'the condensed activities of the history with their counts',
                'content' => [
                    'application/json' => [
                        'schema' => [
                            'type' => ValidationMiddleware::TYPE_OBJECT,
                            'properties' => [
                                'activities' => ['type' => ValidationMiddleware::TYPE_ARRAY, 'subtype' => ValidationMiddleware::TYPE_OBJECT, 'description' => 'the activities, newest first: module, date and the content fields name, description, status, direction, date_start, date_due, date_entered, assigned_user_name, from_addr and to_addrs where set; long texts are truncated with an ellipsis'],
                                'itemcount' => ['type' => ValidationMiddleware::TYPE_NUMERIC, 'description' => 'the number of activities returned'],
                                'totalcount' => ['type' => ValidationMiddleware::TYPE_NUMERIC, 'description' => 'the number of activities the record has in total, more than itemcount when the history is longer than the maximum']
                            ]
                        ]
                    ]
                ]
            ]
        ]
    ]
];

$RESTManager->registerRoutes($routes, 'historyaisummary');
