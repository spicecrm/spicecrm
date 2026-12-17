<?php
/***** SPICE-HEADER-SPACEHOLDER *****/
use SpiceCRM\includes\RESTManager;
use SpiceCRM\includes\SpiceFTSManager\api\controllers\FTSManagerController;
use SpiceCRM\includes\Middleware\ValidationMiddleware;

/**
 * routes
 */
$routes = [
    [
        'method'      => 'get',
        'route'       => '/configuration/elastic/core/modules',
        'class'       => FTSManagerController::class,
        'function'    => 'getModules',
        'description' => 'get modules having fts config',
        'options'     => ['noAuth' => false, 'adminOnly' => true, 'validate' => true],
    ],
    [
        'method'      => 'get',
        'route'       => '/configuration/elastic/core/analyzers',
        'class'       => FTSManagerController::class,
        'function'    => 'getAnalyzers',
        'description' => 'get analyzers',
        'options'     => ['noAuth' => false, 'adminOnly' => true, 'validate' => true],
    ],
    [
        'method'      => 'post',
        'route'       => '/configuration/elastic/core/initialize',
        'class'       => FTSManagerController::class,
        'function'    => 'initialize',
        'description' => 'initialize all indexes for all modules. Existing indexes will be deleted first.',
        'options'     => ['noAuth' => false, 'adminOnly' => true, 'validate' => true],
        'parameters' => [
            'emptyonly' => [
                'in' => 'query',
                'type' => ValidationMiddleware::TYPE_BOOL,
                'description' => 'to only delte empty indexes',
                'required' => false
            ],
            'deletemoduleindexes' => [
                'in' => 'query',
                'type' => ValidationMiddleware::TYPE_BOOL,
                'description' => 'to delete the module indexes and reset the index date of their records, one of deletemoduleindexes and deleteattachmentsindex is required',
                'example' => '1',
                'required' => false
            ],
            'deleteattachmentsindex' => [
                'in' => 'query',
                'type' => ValidationMiddleware::TYPE_BOOL,
                'description' => 'to delete the separate attachments index holding the extracted file content, one of deletemoduleindexes and deleteattachmentsindex is required',
                'example' => '1',
                'required' => false
            ]
        ]
    ],
    [
        'method'      => 'get',
        'route'       => '/configuration/elastic/{module}/fields',
        'class'       => FTSManagerController::class,
        'function'    => 'getFTSFields',
        'description' => 'get fts fields',
        'options'     => ['noAuth' => false, 'adminOnly' => true, 'validate' => true],
        'parameters' => [
            'module' => [
                'in' => 'path',
                'type' => ValidationMiddleware::TYPE_MODULE,
                'description' => 'a module name',
                'example' => 'Accounts',
                'required' => true
            ]
        ]
    ],
    [
        'method'      => 'get',
        'route'       => '/configuration/elastic/{module}/settings',
        'class'       => FTSManagerController::class,
        'function'    => 'getFTSSettings',
        'description' => 'get fts settings for specific module',
        'options'     => ['noAuth' => false, 'adminOnly' => true, 'validate' => true],
        'parameters' => [
            'module' => [
                'in' => 'path',
                'type' => ValidationMiddleware::TYPE_MODULE,
                'description' => 'a module name',
                'example' => 'Accounts',
                'required' => true
            ]
        ]
    ],
    [
        'method'      => 'delete',
        'route'       => '/configuration/elastic/{module}',
        'class'       => FTSManagerController::class,
        'function'    => 'deleteIndexSettings',
        'description' => 'delete fts settings for specific module',
        'options'     => ['noAuth' => false, 'adminOnly' => true, 'validate' => true],
        'parameters' => [
            'module' => [
                'in' => 'path',
                'type' => ValidationMiddleware::TYPE_MODULE,
                'description' => 'a module name',
                'example' => 'Accounts',
                'required' => true
            ]
        ]
    ],
    [
        'method'      => 'post',
        'route'       => '/configuration/elastic/{module}',
        'class'       => FTSManagerController::class,
        'function'    => 'setFTSFields',
        'description' => 'set fts fields config + fts index config for specific module',
        'options'     => ['noAuth' => false, 'adminOnly' => true, 'validate' => true],
        'parameters' => [
            'module' => [
                'in' => 'path',
                'type' => ValidationMiddleware::TYPE_MODULE,
                'description' => 'a module name',
                'example' => 'Accounts',
                'required' => true
            ],
            'fields' => [
                'in' => 'body',
                'type' => ValidationMiddleware::TYPE_ARRAY,
                'subtype' => ValidationMiddleware::TYPE_ARRAY,
                'description' => 'a array of fts fields and their settings',
                'example' => '[
                    {
                        "id": "9d730d91-788c-bfd2-bdba-c73a317019c9",
                        "fieldid": "9d730d91-788c-bfd2-bdba-c73a317019c9",
                        "fieldname": "name",
                        "indexfieldname": "name",
                        "name": "LBL_COMPETITOR",
                        "path": "root:CompetitorAssessments::field:name",
                        "indextype": "text",
                        "search": true,
                        "enablesort": true,
                        "analyzer": "spice_ngram_all"
                    },
                    {
                        "id": "96a76266-b441-adb9-aa9c-f62a54e1f6ae",
                        "fieldid": "96a76266-b441-adb9-aa9c-f62a54e1f6ae",
                        "fieldname": "account_name",
                        "indexfieldname": "account_name",
                        "name": "LBL_ACCOUNT",
                        "path": "root:CompetitorAssessments::link:CompetitorAssessments:opportunities::field:account_name",
                        "indextype": "text",
                        "search": true,
                        "analyzer": "spice_ngram_all"
                    }
                ]',
                'required' => true
            ],
            'settings' => [
                'in' => 'body',
                'type' => ValidationMiddleware::TYPE_ARRAY,
                'description' => 'an array of fts index settings',
                'example' => '[]',
                'required' => true
            ]
        ]
    ],
    [
        'method'      => 'post',
        'route'       => '/configuration/elastic/{module}/index',
        'class'       => FTSManagerController::class,
        'function'    => 'index',
        'description' => 'index a number of records for specified module',
        'options'     => ['noAuth' => false, 'adminOnly' => true, 'validate' => true],
        'parameters' => [
            'module' => [
                'in' => 'path',
                'type' => ValidationMiddleware::TYPE_MODULE,
                'description' => 'a module name',
                'example' => 'Accounts',
                'required' => true
            ],
            'resetIndexDates' => [
                'in' => 'query',
                'type' => ValidationMiddleware::TYPE_BOOL,
                'description' => 'reset indexed date if set',
                'example' => true,
                'required' => false
            ],
            'bulkAmount' => [
                'in' => 'query',
                'type' => ValidationMiddleware::TYPE_NUMERIC,
                'description' => 'number of records to index',
                'example' => 100,
                'required' => false
            ],
        ]
    ],
    [
        'method'      => 'delete',
        'route'       => '/configuration/elastic/{module}/index',
        'class'       => FTSManagerController::class,
        'function'    => 'deleteIndex',
        'description' => 'delete index',
        'options'     => ['noAuth' => false, 'adminOnly' => true, 'validate' => true],
        'parameters' => [
            'module' => [
                'in' => 'path',
                'type' => ValidationMiddleware::TYPE_MODULE,
                'description' => 'a module name',
                'example' => 'Accounts',
                'required' => true
            ]
        ]
    ],
    [
        'method'      => 'post',
        'route'       => '/configuration/elastic/{module}/index/reset',
        'class'       => FTSManagerController::class,
        'function'    => 'resetIndex',
        'description' => 'reset fts index for specfied module',
        'options'     => ['noAuth' => false, 'adminOnly' => true, 'validate' => true],
        'parameters' => [
            'module' => [
                'in' => 'path',
                'type' => ValidationMiddleware::TYPE_MODULE,
                'description' => 'a module name',
                'example' => 'Accounts',
                'required' => true
            ],
            'action' => [
                'in' => 'query',
                'type' => ValidationMiddleware::TYPE_ENUM,
                'description' => 'teh action',
                'options' => ['reset', 'map'],
                'required' => true
            ]
        ]
    ],
];

/**
 * register the Extension
 */
RESTManager::getInstance()->registerExtension('adminftsmanager', '2.0', [], $routes);
