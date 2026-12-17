<?php
/***** SPICE-HEADER-SPACEHOLDER *****/
use SpiceCRM\includes\RESTManager;
use SpiceCRM\includes\Logger\api\controllers\LogViewController;
use SpiceCRM\includes\Middleware\ValidationMiddleware;

$routes = [
    [
        'method'      => 'get',
        'route'       => '/admin/crmlog/entries',
        'class'       => LogViewController::class,
        'function'    => 'CRMLogGetEntries',
        'description' => 'Get the entries of the error log.',
        'options'     => ['noAuth' => false, 'adminOnly' => true, 'validate' => false],
        'parameters'  => [
            'level' => [
                'in' => 'query',
                'type'        => ValidationMiddleware::TYPE_ENUM,
                'options'     => ['debug', 'info', 'warn', 'deprecated', 'login', 'error', 'fatal', 'security', 'workflow'],
                'description' => 'Error level of the requested error log entries.',
            ],
            'limit' => [
                'in' => 'query',
                'description' => 'Maximal numbers of requested error log entries.',
                'type' => ValidationMiddleware::TYPE_NUMERIC,
                'default' => 250
            ],
            'processId' => [
                'in' => 'query',
                'description' => 'Process ID of the requested error log entries.',
                'type' => ValidationMiddleware::TYPE_NUMERIC
            ],
            'transactionId' => [
                'in' => 'query',
                'description' => 'Transaction ID of the requested error log entries.',
                'type' => ValidationMiddleware::TYPE_GUID,
            ],
            'userId' => [
                'in' => 'query',
                'description' => 'User ID of the requested error log entries.',
                'type' => ValidationMiddleware::TYPE_GUID
            ],
            'text' => [
                'in' => 'query',
                'description' => 'Filter text for the requested error log entries.',
                'type' => ValidationMiddleware::TYPE_STRING
            ],
            'end' => [
                'in' => 'query',
                'description' => 'End date and hour of the requested error log entries.',
                'type' => ValidationMiddleware::TYPE_STRING,
                'validationOptions' => [
                    ValidationMiddleware::VOPT_REGEX => '/^\d{10}$/',
                ],
            ],
            'pinned' => [
                'in' => 'query',
                'description' => 'Pinned log entries.',
                'type' => ValidationMiddleware::TYPE_BOOL
            ]
        ]
    ],
    [
        'method'      => 'get',
        'route'       => '/admin/crmlog/entry/{id}',
        'class'       => LogViewController::class,
        'function'    => 'CRMLogGetFullEntry',
        'description' => 'Get a specific full (not truncated) entry of the error log.',
        'options'     => ['noAuth' => false, 'adminOnly' => true, 'validate' => true ],
        'parameters'  => [
            'id' => [
                'in' => 'path',
                'description' => 'GUID of the requested error log entry.',
                'type' => ValidationMiddleware::TYPE_GUID,
                'required' => true
            ]
        ],
    ],
    [
        'method'      => 'delete',
        'route'       => '/admin/crmlog',
        'class'       => LogViewController::class,
        'function'    => 'CRMlogTruncate',
        'description' => 'Deletes all the CRM log data.',
        'options'     => ['noAuth' => false, 'adminOnly' => true]
    ],
    [
        'method'      => 'get',
        'route'       => '/admin/apilog/config',
        'class'       => LogViewController::class,
        'function'    => 'APIlogGetConfig',
        'description' => 'Get the config for the api log',
        'options'     => ['adminOnly' => true]
    ],
    [
        'method'      => 'get',
        'route'       => '/admin/apilog/logtables',
        'class'       => LogViewController::class,
        'function'    => 'APIlogGetAdditionalLogTables',
        'description' => 'returns the available apilog tables',
        'options'     => ['adminOnly' => true]
    ],
    [
        'method'      => 'put',
        'route'       => '/admin/apilog/config/{id}/activate/{status}',
        'class'       => LogViewController::class,
        'function'    => 'APIlogSetActive',
        'description' => 'Get the config for the api log',
        'options'     => ['adminOnly' => true, 'validate' => true],
        'parameters'  => [
            'id' => [
                'in' => 'path',
                'description' => 'the id of the entry',
                'type' => ValidationMiddleware::TYPE_GUID
            ],
            'status' => [
                'in' => 'path',
                'description' => 'ttruw or false to activate or deactivate ',
                'type' => ValidationMiddleware::TYPE_BOOL
            ]
        ]
    ],
    [
        'method'      => 'post',
        'route'       => '/admin/apilog/config/{id}',
        'class'       => LogViewController::class,
        'function'    => 'APIlogConfigSet',
        'description' => 'Get the config for the api log',
        'options'     => ['adminOnly' => true, 'validate' => true, 'excludeBodyValidation' => true],
        'parameters'  => [
            'id' => [
                'in' => 'path',
                'description' => 'the id of the entry',
                'type' => ValidationMiddleware::TYPE_GUID
            ]
        ]
    ],
    [
        'method'      => 'delete',
        'route'       => '/admin/apilog/config/{id}',
        'class'       => LogViewController::class,
        'function'    => 'APIlogConfigDelete',
        'description' => 'Deletes a config entry for the api log',
        'options'     => ['adminOnly' => true, 'validate' => true],
        'parameters'  => [
            'id' => [
                'in' => 'path',
                'description' => 'the id of the entry',
                'type' => ValidationMiddleware::TYPE_GUID
            ]
        ]
    ],
    [
        'method'      => 'get',
        'route'       => '/admin/apilog',
        'class'       => LogViewController::class,
        'function'    => 'APIlogGetRecords',
        'description' => 'Get the entries of the REST log.',
        'options'     => ['noAuth' => false, 'adminOnly' => true, 'validate' => true],
        'parameters'  => [
            'logtable' => [
                'in' => 'query',
                'description' => 'the name of the logtable',
                'type' => ValidationMiddleware::TYPE_STRING
            ],
            'limit' => [
                'in' => 'query',
                'description' => 'Maximal numbers of requested REST log entries.',
                'type' => ValidationMiddleware::TYPE_NUMERIC,
                'default' => 5000
            ],
            'session_id' => [
                'in' => 'query',
                'description' => 'Transaction ID of the requested REST log entries.',
                'type' => ValidationMiddleware::TYPE_STRING
            ],
            'user_id' => [
                'in' => 'query',
                'description' => 'User ID of the requested REST log entries.',
                'type' => ValidationMiddleware::TYPE_STRING
            ],
            'method' => [
                'in' => 'query',
                'type'        => ValidationMiddleware::TYPE_ENUM,
                'options'     => ['CONNECT', 'DELETE', 'GET', 'HEAD', 'OPTIONS', 'POST', 'PATCH', 'PUT', 'TRACE', 'SOAP'],
                'description' => 'HTTP method of the requested REST log entries.',
            ],
            'route' => [
                'in' => 'query',
                'description' => 'url or route fragment of the requested REST log entries.',
                'type' => ValidationMiddleware::TYPE_STRING
            ],
            'filter' => [
                'in' => 'query',
                'description' => 'Route arguments fragment of the requested REST log entries.',
                'type' => ValidationMiddleware::TYPE_STRING
            ],
            'status' => [
                'in' => 'query',
                'description' => 'HTTP status code of the requested REST log entries.',
                'type' => ValidationMiddleware::TYPE_NUMERIC
            ],
            'direction' => [
                'in' => 'query',
                'description' => 'either inbound or outbound.',
                'type' => ValidationMiddleware::TYPE_ENUM,
                'options' => ['I', 'O']
            ],
            'ip' => [
                'in' => 'query',
                'description' => 'IP address of the requested REST log entries.',
                'type' => ValidationMiddleware::TYPE_STRING,
                'validationOptions' => [
                    ValidationMiddleware::VOPT_REGEX => '#^\d+\.\d+\.\d+\.\d+$#',
                ]
            ],
            'end' => [
                'in' => 'query',
                'description' => 'End date and hour of the requested REST log entries.',
                'type' => ValidationMiddleware::TYPE_DATETIME
            ],
            'start' => [
                'in' => 'query',
                'description' => 'Start date and hour of the requested REST log entries.',
                'type' => ValidationMiddleware::TYPE_DATETIME
            ],
            'pinned' => [
                'in' => 'query',
                'description' => 'Pinned log entries.',
                'type' => ValidationMiddleware::TYPE_BOOL
            ]
        ]
    ],
    [
        'method'      => 'delete',
        'route'       => '/admin/apilog',
        'class'       => LogViewController::class,
        'function'    => 'APIlogTruncate',
        'description' => 'truncates the API log',
        'options'     => ['noAuth' => false, 'adminOnly' => true, 'validate' => true],
        'parameters'  => [
            'logtable' => [
                'in' => 'query',
                'description' => 'the name of the logtable',
                'type' => ValidationMiddleware::TYPE_STRING
            ]
        ]
    ],
    [
        'method'      => 'get',
        'route'       => '/admin/apilog/{id}',
        'class'       => LogViewController::class,
        'function'    => 'APIlogGetRecord',
        'description' => 'Get a specific full (not truncated) entry of the REST log.',
        'options'     => [ 'noAuth' => false, 'adminOnly' => true, 'validate' => true ],
        'parameters'  => [
            'logtable' => [
                'in' => 'query',
                'description' => 'the name of the logtable',
                'type' => ValidationMiddleware::TYPE_STRING
            ],
            'id' => [
                'in' => 'path',
                'description' => 'GUID of the requested REST log entry.',
                'type' => ValidationMiddleware::TYPE_GUID,
                'required' => true
            ]
        ]
    ],
    [
        'method'      => 'post',
        'route'       => '/admin/apilog/replay/{id}',
        'class'       => LogViewController::class,
        'function'    => 'APIlogReplay',
        'description' => '',
        'options'     => [ 'noAuth' => false, 'adminOnly' => true, 'validate' => true ],
        'parameters'  => [
            'id' => [
                'in' => 'path',
                'description' => 'GUID of the requested REST log entry.',
                'type' => ValidationMiddleware::TYPE_GUID,
                'required' => true
            ],
            'bodyParams' => [
                'in' => 'body',
                'description' => '',
                'type' => ValidationMiddleware::TYPE_COMPLEX
            ],
            'getParams' => [
                'in' => 'body',
                'description' => '',
                'type' => ValidationMiddleware::TYPE_COMPLEX
            ],
            'headers' => [
                'in' => 'body',
                'description' => '',
                'type' => ValidationMiddleware::TYPE_COMPLEX
            ],
            'password' => [
                'in' => 'body',
                'description' => '',
                'type' => ValidationMiddleware::TYPE_STRING
            ]
        ]
    ],
    [
        'method'      => 'post',
        'route'       => '/admin/apilog/{id}/pin',
        'class'       => LogViewController::class,
        'function'    => 'APIlogSetPinned',
        'description' => 'Get the config for the api log',
        'options'     => ['adminOnly' => true, 'validate' => true],
        'parameters'  => [
            'id' => [
                'in' => 'path',
                'description' => 'the id of the entry',
                'type' => ValidationMiddleware::TYPE_GUID
            ],
            'pinned' => [
                'in' => 'body',
                'description' => 'ttruw or false to activate or deactivate ',
                'type' => ValidationMiddleware::TYPE_BOOL
            ],
            'logtable' => [
                'in' => 'query',
                'description' => 'the name of the logtable',
                'type' => ValidationMiddleware::TYPE_STRING
            ]
        ]
    ],
    [
        'method'      => 'post',
        'route'       => '/admin/crmlog/{id}/pin',
        'class'       => LogViewController::class,
        'function'    => 'CRMlogSetPinned',
        'description' => 'todo',
        'options'     => ['adminOnly' => true, 'validate' => true],
        'parameters'  => [
            'id' => [
                'in' => 'path',
                'description' => 'the id of the entry',
                'type' => ValidationMiddleware::TYPE_GUID
            ],
            'pinned' => [
                'in' => 'body',
                'description' => 'todo',
                'type' => ValidationMiddleware::TYPE_BOOL
            ]
        ]
    ]
];

/**
 * register the Extension
 */
RESTManager::getInstance()->registerExtension('crmlog', '2.0', [], $routes);
