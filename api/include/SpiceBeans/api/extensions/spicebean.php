<?php
/***** SPICE-HEADER-SPACEHOLDER *****/

use SpiceCRM\includes\Middleware\ValidationMiddleware;
use SpiceCRM\includes\RESTManager;
use SpiceCRM\includes\SpiceBeans\api\controllers\SpiceBeanController;
use SpiceCRM\includes\SpiceSwagger\OpenApiResponse;
use SpiceCRM\includes\SugarObjects\SpiceConfig;

$RESTManager = RESTManager::getInstance();

/**
 * register the extension
 */
$RESTManager->registerExtension('module', '2.0', ['disableAutoloadListAll' => SpiceConfig::getInstance()->config['module_list']['disable_autoload_list_all']]);
$res = new OpenApiResponse();

$routes = [
    [
        'method' => 'get',
        'route' => '/module/{beanName}',
        'class' => SpiceBeanController::class,
        'function' => 'getBeanList',
        'scope' => 'read',
        'description' => 'lists the records of a module the current user may see, newest first unless sorted otherwise. Returns {"list": [records, each with all its fields], "totalcount": number of all matching records, "source": "db" or "fts", "aggregations": {}, "buckets": {}}. Page with limit (default 25, "all" for every record up to the system cap) and offset. Narrow the result with any combination of: searchterm - free text, every word must match one of the module\'s unified search fields; filter - a JSON-encoded condition group {"logicaloperator": "and"|"or", "groupscope": "all"|"own"|"ownorgunit"|"creator", "conditions": [{"field": "<field name>", "operator": "<operator>", "filtervalue": "<value>", "filtervalueto": "<upper bound, only for between/betweend>"}, ...]} where a condition may itself be a nested group; operators: equals, notequals, starts, contains, ncontains, oneof and notoneof (filtervalue comma separated or an array), greater, gequal, less, lequal, between, betweend (date range), empty, notempty, true, false, today, past, future, thismonth, nextmonth, thisyear, inlastndays and inndays (filtervalue = number of days); for a relate field use equalr, notequalr, emptyr, notemptyr with the related record id as filtervalue; listid - "all" (default, active records), "owner" (records assigned to the current user) or the id of a saved list; sortfields - JSON-encoded array [{"sortfield": "<field name>", "sortdirection": "ASC"|"DESC"}]. Return only the fields you need with fields - a JSON-encoded array or a comma separated list of field names, e.g. ["name","date_closed","amount"]; id, summary_text and the acl data are always included. Call get_module_schema first to learn the module\'s field names.',
        'options' => ['noAuth' => false, 'adminOnly' => false, 'moduleRoute' => true, 'validate' => true],
        'responses' => [
            '200' => [
                'description' => 'OK',
                'content' => [
                    'application/json' => [
                        'schema' => [
                            'type' => 'object',
                            'properties' => [
                                'list' => [
                                    'type' => ValidationMiddleware::TYPE_ARRAY,
                                    'subtype' => ValidationMiddleware::TYPE_BEAN_SCHEMA
                                ],
                                'aggregations' => [
                                    'type' => ValidationMiddleware::TYPE_OBJECT,
                                ],
                                'buckets' => [
                                    'type' => ValidationMiddleware::TYPE_OBJECT,
                                ],
                                'source' => [
                                    'type' => ValidationMiddleware::TYPE_STRING,
                                ],
                                'totalcount' => [
                                    'type' => ValidationMiddleware::TYPE_NUMERIC,
                                ]
                            ]
                        ]
                    ]
                ]
            ]
        ],
        'parameters' => [
            'beanName' => [
                'in' => 'path',
                'type' => ValidationMiddleware::TYPE_MODULE,
                'required' => true,
                'description' => 'The name of the module',
            ],
            'aggregates' => [
                'in' => 'query',
                'description' => 'a JSON object for selected aggregates',
                'type' => ValidationMiddleware::TYPE_JSON,
            ],
            'buckets' => [
                'in' => 'query',
                'type' => ValidationMiddleware::TYPE_COMPLEX,
                'required' => false,
                'description' => '',
            ],
            'filter' => [
                'in' => 'query',
                'type' => ValidationMiddleware::TYPE_COMPLEX,
                'required' => false,
                'description' => 'JSON-encoded condition group the records must match: {"logicaloperator": "and"|"or", "groupscope": "all"|"own"|"ownorgunit"|"creator", "conditions": [{"field": "status", "operator": "equals", "filtervalue": "Active"}, ...]}, a condition can be a nested group',
                'example' => '{"logicaloperator":"and","groupscope":"all","conditions":[{"field":"account_type","operator":"equals","filtervalue":"Customer"}]}',
                'schema' => [
                    'type' => 'string',
                    'description' => 'JSON-encoded condition group the records must match: {"logicaloperator": "and"|"or", "groupscope": "all"|"own"|"ownorgunit"|"creator", "conditions": [{"field": "<field name>", "operator": "<operator>", "filtervalue": "<value>", "filtervalueto": "<upper bound for between>"}, ...]}, a condition can be a nested group. Example: {"logicaloperator":"and","groupscope":"all","conditions":[{"field":"account_type","operator":"equals","filtervalue":"Customer"}]}',
                ],
            ],
            'filtercontext' => [
                'in' => 'query',
                'type' => ValidationMiddleware::TYPE_STRING,
                'required' => false,
                'description' => 'additonal values that can be passed in',
            ],
            'limit' => [
                'in' => 'query',
                'description' => 'the maximum number of records to return, default 25; "all" (or -99) returns every matching record up to the system cap',
                'type' => ValidationMiddleware::TYPE_NUMERIC,
                'default' => 25,
                'required' => false
            ],
            'listid' => [
                'in' => 'query',
                'description' => 'the list to load: "all" (default, active records), "owner" (records assigned to the current user) or the id of a list saved in the database',
                'type' => ValidationMiddleware::TYPE_STRING,
                'required' => false,
                'default' => 'all',
            ],
            'offset' => [
                'in' => 'query',
                'description' => 'the offset to start from for a paginated query',
                'type' => ValidationMiddleware::TYPE_NUMERIC,
                'default' => 0,
                'required' => false
            ],
            'orderby' => [
                'in' => 'query',
                'type' => ValidationMiddleware::TYPE_COMPLEX,
                'required' => false,
                'description' => '',
            ],
            'searchtags' => [
                'in' => 'query',
                'type' => ValidationMiddleware::TYPE_ARRAY,
                'subtype' => ValidationMiddleware::TYPE_STRING,
                'required' => false,
                'description' => '',
            ],
            'searchfields' => [
                'in' => 'query',
                'type' => ValidationMiddleware::TYPE_COMPLEX,
                'description' => '',
            ],
            'searchgeo' => [
                'in' => 'query',
                'type' => ValidationMiddleware::TYPE_STRING,
                'required' => false,
                'description' => 'json string containing radius and start geocoded point for radius search',
            ],
            'searchterm' => [
                'in' => 'query',
                'description' => 'free text to search by, every word must match one of the module\'s unified search fields (e.g. name, email address)',
                'type' => ValidationMiddleware::TYPE_STRING,
            ],
            'sortfields' => [
                'in' => 'query',
                'type' => ValidationMiddleware::TYPE_COMPLEX,
                'description' => 'JSON-encoded array of sort criteria in order of priority: [{"sortfield": "<field name>", "sortdirection": "ASC"|"DESC"}]',
                'example' => '[{"sortfield":"date_entered","sortdirection":"DESC"}]',
                'schema' => [
                    'type' => 'string',
                    'description' => 'JSON-encoded array of sort criteria in order of priority: [{"sortfield": "<field name>", "sortdirection": "ASC"|"DESC"}]. Example: [{"sortfield":"date_entered","sortdirection":"DESC"}]',
                ],
            ],
            'source' => [
                'in' => 'query',
                'type' => ValidationMiddleware::TYPE_STRING,
                'required' => false,
                'description' => '',
            ],
            'start' => [
                'in' => 'query',
                'type' => ValidationMiddleware::TYPE_NUMERIC,
                'required' => false,
                'description' => '',
            ],
            'modulefilter' => [
                'in' => 'query',
                'type' => ValidationMiddleware::TYPE_STRING,
                'required' => false,
                'description' => 'a module filter to be applied',
            ],
            'relatefilter' => [
                'in' => 'query',
                'type' => ValidationMiddleware::TYPE_STRING,
                'required' => false,
                'description' => 'a relate module filter to be applied',
            ],
            'fields' => [
                'in' => 'query',
                'type' => ValidationMiddleware::TYPE_STRING,
                'required' => false,
                'description' => 'the fields each record contains: a JSON-encoded array or a comma separated list of field names; id, summary_text and the acl data are always included; all fields when left out or "*"',
                'example' => '["name","date_closed","amount","sales_stage"]',
            ],
            'resolvelinks' => [
                'in' => 'query',
                'type' => ValidationMiddleware::TYPE_BOOL,
                'required' => false,
                'description' => 'telling to resolve the links in that particular request',
            ],
            'loadimages' => [
                'in' => 'query',
                'type' => ValidationMiddleware::TYPE_BOOL,
                'required' => false,
                'description' => 'send true if the image fields shoudl be loaded',
            ],
            'searchtermattachments' => [
                'in' => 'query',
                'type' => ValidationMiddleware::TYPE_STRING,
                'required' => false,
                'example' => 'invoice',
                'description' => 'a searchterm the attachments of the records are searched by, narrowing the result down to the records whose attachments hold it',
            ]
        ]
    ],
    [
        'method' => 'post',
        'route' => '/module/{beanName}',
        'class' => SpiceBeanController::class,
        'function' => 'postBean',
        'description' => 'Post bean (insert or update)',
        'options' => ['noAuth' => false, 'adminOnly' => false, 'moduleRoute' => true, 'validate' => true],
        'parameters' => [
            'beanName' => [
                'in' => 'path',
                'type' => ValidationMiddleware::TYPE_MODULE,
                'required' => true,
                'description' => 'The name of the module',
            ],
            // bean in body
            ValidationMiddleware::ANONYMOUS_ARRAY => [
                'in' => 'body',
                'type' => ValidationMiddleware::TYPE_COMPLEX,
                'description' => 'array with bean data',
                'example' => '',
                'required' => true
            ],
        ],
    ],
    [
        'method' => 'post',
        'route' => '/module/{beanName}/export',
        'class' => SpiceBeanController::class,
        'function' => 'exportBeanList',
        'description' => 'Export bean list',
        'options' => ['noAuth' => false, 'adminOnly' => false, 'moduleRoute' => true, 'validate' => true],
        'parameters' => [
            'beanName' => [
                'in' => 'path',
                'type' => ValidationMiddleware::TYPE_MODULE,
                'required' => true,
                'description' => 'The name of the module',
            ],
            'listid' => [
                'in' => 'body',
                'description' => 'a listid that identifies the list to be loaded. Allowed values are all, own or the guid of a listid stored in teh database',
                'type' => ValidationMiddleware::TYPE_STRING,
                'required' => false,
                'default' => 'all',
            ],
            'fields' => [
                'in' => 'body',
                'type' => ValidationMiddleware::TYPE_COMPLEX,
                'required' => false,
                'description' => 'can be a string, or an array or a json encoded array',
            ],
            'ids' => [
                'in' => 'body',
                'type' => ValidationMiddleware::TYPE_ARRAY,
                'subtype' => ValidationMiddleware::TYPE_GUID,
                'required' => false,
                'description' => 'An array of GUIDs',
            ],
            'whereclause' => [
                'in' => 'body',
                'type' => ValidationMiddleware::TYPE_STRING,
                'required' => false,
                'description' => 'this does not seem to come from the request. it is just set later on. (╯°□°）╯︵ ┻━┻',
            ],
            'orderby' => [
                'in' => 'body',
                'type' => ValidationMiddleware::TYPE_STRING,
                'required' => false,
                'description' => '',
            ],
            'source' => [
                'in' => 'body',
                'type' => ValidationMiddleware::TYPE_STRING,
                'required' => false,
                'description' => '',
            ],
            'filter' => [
                'in' => 'query',
                'type' => ValidationMiddleware::TYPE_COMPLEX,
                'required' => false,
                'description' => '',
            ],
            'records' => [
                'in' => 'body',
                'type' => ValidationMiddleware::TYPE_COMPLEX,
                'required' => false,
                'description' => 'this does not seem to come from the request. it is just set later on. (╯°□°）╯︵ ┻━┻',
            ],
            'searchterm' => [
                'in' => 'body',
                'description' => 'a searchterm to search by',
                'type' => ValidationMiddleware::TYPE_STRING,
                'required' => false,
            ],
            'searchtags' => [
                'in' => 'body',
                'type' => ValidationMiddleware::TYPE_ARRAY,
                'subtype' => ValidationMiddleware::TYPE_STRING,
                'required' => false,
                'description' => '',
            ],
            'aggregates' => [
                'in' => 'body',
                'description' => 'a JSON object for selected aggregates',
                'type' => ValidationMiddleware::TYPE_STRING,
                'required' => false,
            ],
            'sortfields' => [
                'in' => 'query',
                'type' => ValidationMiddleware::TYPE_COMPLEX,
                'description' => '',
                'required' => false,
            ],

        ],
    ],
    [
        'method' => 'post',
        'route' => '/module/{beanName}/duplicates',
        'class' => SpiceBeanController::class,
        'function' => 'checkBeanDuplicates',
        'description' => 'Check bean duplicates',
        'options' => ['noAuth' => false, 'adminOnly' => false, 'moduleRoute' => true, 'validate' => true, 'excludeBodyValidation' => true],
        'parameters' => [
            'beanName' => [
                'in' => 'path',
                'type' => ValidationMiddleware::TYPE_MODULE,
                'required' => true,
                'description' => 'The name of the module',
            ]
        ]
    ],

    [
        'method' => 'post',
        'route' => '/module/{beanName}/massupdate/{action}',
        'class' => SpiceBeanController::class,
        'function' => 'massUpdate',
        'description' => 'massupdate beans',
        'options' => ['noAuth' => false, 'adminOnly' => false, 'validate' => true, 'excludeBodyValidation' => true],
        'parameters' => [
            'beanName' => [
                'in' => 'path',
                'type' => ValidationMiddleware::TYPE_MODULE,
                'required' => true,
                'description' => 'The name of the module',
            ],
            'action' => [
                'in' => 'path',
                'type' => ValidationMiddleware::TYPE_ENUM,
                'required' => true,
                'description' => 'the action to be performed',
                'options' => ['assign']
            ]
        ]
    ],
    [
        'method' => 'patch',
        'route' => '/module/{beanName}',
        'class' => SpiceBeanController::class,
        'function' => 'patchBeans',
        'description' => 'Delete or mass update beans',
        'options' => ['noAuth' => false, 'adminOnly' => false, 'moduleRoute' => true, 'validate' => true],
        'parameters' => [
            'beanName' => [
                'in' => 'path',
                'type' => ValidationMiddleware::TYPE_MODULE,
                'required' => true,
                'description' => 'The name of the module',
            ],
            'action' => [
                'in' => 'body',
                'type' => ValidationMiddleware::TYPE_ENUM,
                'options' => ['DELETE', 'UPDATE'],
                'required' => true,
                'description' => 'the action to be performed'
            ],
            'ids' => [
                'in' => 'body',
                'type' => ValidationMiddleware::TYPE_ARRAY,
                'subtype' => ValidationMiddleware::TYPE_GUID,
                'required' => true,
                'description' => 'Bean GUIDs'
            ],
        ],
    ],
    [
        'method' => 'get',
        'route' => '/module/{beanName}/find',
        'class' => SpiceBeanController::class,
        'scope' => 'read',
        'function' => 'findBeanByStringFields',
        'description' => 'finds ONE record of a module by exact field values, e.g. a contact by its email address or an account by its external id. retrieveFields is a JSON-encoded object of field name/value pairs that must all match ({"name": "ACME Inc."}); fields is an optional comma-separated list of the fields to return (id is always included). Returns the first matching record with its fields, or a not found error if no record matches. Use the list tool with a filter instead when several records may match.',
        'options' => ['noAuth' => false, 'adminOnly' => false, 'moduleRoute' => true, 'validate' => true],
        'parameters' => [
            'beanName' => [
                'in' => 'path',
                'type' => ValidationMiddleware::TYPE_MODULE,
                'required' => true,
                'description' => 'The name of the module',
            ],
            'retrieveFields' => [
                'in' => 'query',
                'type' => ValidationMiddleware::TYPE_STRING,
                'description' => 'JSON-encoded object of field/value pairs to find the bean by',
                'example' => '{"active": true}',
                'required' => true,
            ],
            'fields' => [
                'in' => 'query',
                'type' => ValidationMiddleware::TYPE_STRING,
                'description' => 'comma-separated list of field names to include in the response (id is always included); omit to return the full bean',
                'example' => 'id,name',
                'required' => false,
            ]
        ],
        'responses' => $res->beanAsJson()
    ],
    [
        'method' => 'get',
        'route' => '/module/{beanName}/{beanId}',
        'class' => SpiceBeanController::class,
        'function' => 'getBean',
        'scope' => 'read',
        'description' => 'reads one record of a module by its id (GUID) and returns it as a flat JSON object holding all its fields the current user may see, including the names of related records (e.g. assigned_user_name, account_name). Fails with a not found error when no record with this id exists or with a forbidden error when the user may not view it.',
        'options' => ['noAuth' => false, 'adminOnly' => false, 'moduleRoute' => true, 'validate' => true],
        'parameters' => [
            'beanName' => [
                'in' => 'path',
                'type' => ValidationMiddleware::TYPE_MODULE,
                'required' => true,
                'description' => 'The name of the module',
            ],
            'beanId' => [
                'in' => 'path',
                'type' => ValidationMiddleware::TYPE_GUID,
                'required' => true,
                'description' => 'GUID of the bean',
            ],
            'trackaction' => [
                'in' => 'query',
                'type' => ValidationMiddleware::TYPE_STRING, // maybe change to enum
                'required' => false,
                'description' => 'optional action (e.g. detailview) under which the read is recorded in the user\'s tracker (recently viewed records); leave empty to not record it',
            ],
            'includeReminder' => [
                'in' => 'query',
                'type' => ValidationMiddleware::TYPE_STRING, // should actually be bool
                'required' => false,
                'description' => 'not evaluated, leave empty',
            ],
            'includeNotes' => [
                'in' => 'query',
                'type' => ValidationMiddleware::TYPE_STRING, // should actually be bool
                'required' => false,
                'description' => 'not evaluated, leave empty',
            ],
            'fields' => [
                'in' => 'query',
                'type' => ValidationMiddleware::TYPE_STRING,
                'required' => false,
                'description' => 'only these fields are returned: a JSON-encoded array or a comma separated list of field names; id, summary_text and the acl data are always included; all fields when empty or "*"',
                'example' => 'name,description',
            ],
        ],
        'responses' => [
            '200' => [
                'description' => 'OK',
                'content' => [
                    'application/json' => [
                        'schema' => [
                            'type' => ValidationMiddleware::TYPE_BEAN_SCHEMA
                        ]
                    ]
                ]
            ]
        ]
    ],
    [
        'method' => 'post',
        'route' => '/module/{beanName}/{beanId}',
        'class' => SpiceBeanController::class,
        'function' => 'addBean',
        'scope' => 'edit',
        'description' => 'creates or updates one record of a module. beanId is the record\'s id: to create a record generate a new random GUID (e.g. 6f0e2b1a-3c4d-4e5f-8a9b-0c1d2e3f4a5b) and pass it as beanId, to update pass the id of the existing record. The body (beanData) is a flat JSON object of field name/value pairs, e.g. {"name": "ACME Inc.", "account_type": "Customer"}; on an update only the fields given are changed, all others keep their value. Never send "deleted" (it deletes the record) and only send date_modified (the value last read) to have a concurrent change detected as a conflict. Call get_module_schema first for the valid field names and enum values. Returns the saved record with all its fields.',
        'options' => ['noAuth' => false, 'adminOnly' => false, 'moduleRoute' => true, 'validate' => true, 'excludeBodyValidation' => true],
        'parameters' => [
            'beanName' => [
                'in' => 'path',
                'type' => ValidationMiddleware::TYPE_MODULE,
                'required' => true,
                'description' => 'The name of the module',
            ],
            'beanId' => [
                'in' => 'path',
                'type' => ValidationMiddleware::TYPE_GUID,
                'required' => true,
                'description' => 'GUID of the bean',
            ],
            'templateId' => [
                'in' => 'query',
                'type' => ValidationMiddleware::TYPE_STRING,
                'required' => false,
                'description' => 'GUID or other id type for a bean that is being duplicated',
            ]
        ],
        'bodySchemaType' => ValidationMiddleware::TYPE_BEAN_SCHEMA,
        'responses' => [
            '200' => [
                'description' => 'OK',
                'content' => [
                    'application/json' => [
                        'schema' => [
                            'type' => ValidationMiddleware::TYPE_BEAN_SCHEMA
                        ]
                    ]
                ]
            ]
        ]
    ],
    [
        'method' => 'delete',
        'route' => '/module/{beanName}/{beanId}',
        'class' => SpiceBeanController::class,
        'function' => 'deleteBean',
        'scope' => 'delete',
        'description' => 'deletes one record of a module by its id (GUID); the record is marked deleted and no longer shows up in lists or reads. Requires delete access to the record. Returns true when the record was deleted.',
        'options' => ['noAuth' => false, 'adminOnly' => false, 'moduleRoute' => true, 'validate' => true],
        'parameters' => [
            'beanName' => [
                'in' => 'path',
                'type' => ValidationMiddleware::TYPE_MODULE,
                'required' => true,
                'description' => 'The name of the module',
            ],
            'beanId' => [
                'in' => 'path',
                'type' => ValidationMiddleware::TYPE_GUID,
                'required' => true,
                'description' => 'GUID of the bean',
            ],
        ],
        'responses' => [
            '200' => [
                'description' => 'OK',
                'content' => [
                    'application/json' => [
                        'schema' => [
                            'type' => ValidationMiddleware::TYPE_BOOL
                        ]
                    ]
                ]
            ]
        ]

    ],
    [
        'method' => 'get',
        'route' => '/module/{beanName}/{beanId}/duplicates',
        'class' => SpiceBeanController::class,
        'function' => 'getBeanDuplicates',
        'description' => 'Get bean duplicates',
        'options' => ['noAuth' => false, 'adminOnly' => false, 'moduleRoute' => true, 'validate' => true],
        'parameters' => [
            'beanName' => [
                'in' => 'path',
                'type' => ValidationMiddleware::TYPE_MODULE,
                'required' => true,
                'description' => 'The name of the module',
            ],
            'beanId' => [
                'in' => 'path',
                'type' => ValidationMiddleware::TYPE_GUID,
                'required' => true,
                'description' => 'GUID of the bean',
            ],
        ],
    ],
    [
        'method' => 'get',
        'route' => '/module/{beanName}/{externalId}/external',
        'class' => SpiceBeanController::class,
        'function' => 'getBeanByExternalId',
        'description' => 'Get bean by external id',
        'options' => ['moduleRoute' => true, 'validate' => true],
        'parameters' => [
            'beanName' => [
                'in' => 'path',
                'type' => ValidationMiddleware::TYPE_MODULE,
                'required' => true,
                'description' => 'The name of the module',
            ],
            'externalId' => [
                'in' => 'path',
                'type' => ValidationMiddleware::TYPE_STRING,
                'required' => true,
                'description' => 'an external id',
            ],
            'idonly' => [
                'in' => 'query',
                'type' => ValidationMiddleware::TYPE_BOOL,
                'required' => false,
                'description' => 'set to true to only get the id in response',
            ],
        ],
    ],
    [
        'method' => 'get',
        'route' => '/module/{beanName}/{beanId}/auditlog',
        'class' => SpiceBeanController::class,
        'function' => 'getBeanAuditlog',
        'description' => 'Get bean auditlog',
        'options' => ['noAuth' => false, 'adminOnly' => false, 'moduleRoute' => true, 'validate' => true],
        'parameters' => [
            'beanName' => [
                'in' => 'path',
                'type' => ValidationMiddleware::TYPE_MODULE,
                'required' => true,
                'description' => 'The name of the module',
            ],
            'beanId' => [
                'in' => 'path',
                'type' => ValidationMiddleware::TYPE_GUID,
                'required' => true,
                'description' => 'GUID of the bean',
            ],
            'grouped' => [
                'in' => 'query',
                'type' => ValidationMiddleware::TYPE_BOOL,
                'required' => false,
                'description' => 'if the result shoudl be returned as an array grouped by the transaction id',
            ],
            'user' => [
                'in' => 'query',
                'type' => ValidationMiddleware::TYPE_STRING,
                'required' => false,
                'description' => 'User name',
            ],
            'field' => [
                'in' => 'query',
                'type' => ValidationMiddleware::TYPE_STRING,
                'required' => false,
                'description' => 'Field name',
            ],
        ],
    ],
    [
        'method' => 'post',
        'route' => '/module/Timeline/{beanName}/{beanId}',
        'class' => SpiceBeanController::class,
        'function' => 'loadFTSTimeline',
        'description' => 'get held items in timeline stream for specified bean',
        'options' => ['noAuth' => false, 'adminOnly' => false, 'validate' => true],
        'parameters' => [
            'beanName' => [
                'in' => 'path',
                'type' => ValidationMiddleware::TYPE_MODULE,
                'required' => true,
                'description' => 'name of the module'
            ],
            'beanId' => [
                'in' => 'path',
                'type' => ValidationMiddleware::TYPE_GUID,
                'required' => true,
                'description' => 'id of the parent bean'
            ],
            'startDate' => [
                'in' => 'body',
                'type' => ValidationMiddleware::TYPE_STRING,
                'required' => false,
                'description' => 'tracks the last date to avoid double loading of records'
            ],
            'endDate' => [
                'in' => 'body',
                'type' => ValidationMiddleware::TYPE_STRING,
                'required' => false,
                'description' => 'if a record was deleted while opened timeline it the date of the oldest displayed entry to load the same timespan as currently shown'
            ],
            'searchTerm' => [
                'in' => 'body',
                'type' => ValidationMiddleware::TYPE_STRING,
                'required' => true
            ],
            'moduleSearch' => [
                'in' => 'body',
                'type' => ValidationMiddleware::TYPE_BOOL,
                'required' => true,
                'description' => 'indicates if searching for module records is allowed'
            ],
            'auditSearch' => [
                'in' => 'body',
                'type' => ValidationMiddleware::TYPE_BOOL,
                'required' => true,
                'description' => 'indicates if searching for audit records is allowed'
            ],
            'own' => [
                'in' => 'body',
                'type' => ValidationMiddleware::TYPE_STRING,
                'example' => 'true',
                'required' => true
            ],
            'objects' => [
                'in' => 'body',
                'type' => ValidationMiddleware::TYPE_STRING,
                'example' => '[]',
                'required' => true
            ],
            'timeRangeStart' => [
                'in' => 'body',
                'type' => ValidationMiddleware::TYPE_STRING,
                'required' => false,
                'description' => 'holds a start date to search from - chosen by the user'
            ]
        ]
    ],
    [
        'method' => 'post',
        'route' => '/module/{beanName}/{beanId}/checklist/{fieldName}/{item}',
        'class' => SpiceBeanController::class,
        'function' => 'postChecklist',
        'description' => 'Post checklist',
        'options' => ['noAuth' => false, 'adminOnly' => false, 'moduleRoute' => true, 'validate' => true],
        'parameters' => [
            'beanName' => [
                'in' => 'path',
                'type' => ValidationMiddleware::TYPE_MODULE,
                'required' => true,
                'description' => 'The name of the module',
            ],
            'beanId' => [
                'in' => 'path',
                'type' => ValidationMiddleware::TYPE_GUID,
                'required' => true,
                'description' => 'GUID of the bean',
            ],
            'fieldName' => [
                'in' => 'path',
                'type' => ValidationMiddleware::TYPE_STRING,
                'required' => true,
                'description' => '',
            ],
            'item' => [
                'in' => 'path',
                'type' => ValidationMiddleware::TYPE_STRING,
                'required' => true,
                'description' => ''
            ],
        ],
    ],
    [
        'method' => 'delete',
        'route' => '/module/{beanName}/{beanId}/checklist/{fieldName}/{item}',
        'class' => SpiceBeanController::class,
        'function' => 'deleteChecklist',
        'description' => 'Delete checklist',
        'options' => ['noAuth' => false, 'adminOnly' => false, 'moduleRoute' => true, 'validate' => true],
        'parameters' => [
            'beanName' => [
                'in' => 'path',
                'type' => ValidationMiddleware::TYPE_MODULE,
                'required' => true,
                'description' => 'The name of the module',
            ],
            'beanId' => [
                'in' => 'path',
                'type' => ValidationMiddleware::TYPE_GUID,
                'required' => true,
                'description' => 'GUID of the bean',
            ],
            'fieldName' => [
                'in' => 'path',
                'type' => ValidationMiddleware::TYPE_STRING,
                'required' => true,
                'description' => '',
            ],
            'item' => [
                'in' => 'path',
                'type' => ValidationMiddleware::TYPE_STRING,
                'required' => true,
                'description' => ''
            ],
        ],
    ],
    [
        'method' => 'get',
        'route' => '/module/{beanName}/{beanId}/related/{linkName}',
        'class' => SpiceBeanController::class,
        'function' => 'getRelatedBean',
        'description' => 'Get related bean',
        'options' => ['noAuth' => false, 'adminOnly' => false, 'moduleRoute' => true, 'validate' => true],
        'parameters' => [
            'beanName' => [
                'in' => 'path',
                'type' => ValidationMiddleware::TYPE_MODULE,
                'required' => true,
                'description' => 'The name of the module',
            ],
            'beanId' => [
                'in' => 'path',
                'type' => ValidationMiddleware::TYPE_GUID,
                'required' => true,
                'description' => 'GUID of the bean',
            ],
            'linkName' => [
                'in' => 'path',
                'type' => ValidationMiddleware::TYPE_STRING,
                'required' => true,
                'description' => 'The name of the link',
                'example' => 'projects',
            ],
            'additionallinks' => [
                'in' => 'query',
                'type' => ValidationMiddleware::TYPE_ARRAY,
                'subtype' => ValidationMiddleware::TYPE_STRING,
                'required' => false,
                'description' => 'a JSON array of further link names read together with linkName, all pointing to the same module as linkName. Every related record then appears once with relatedlinks; all parameters apply as for a single link except searchterm and relationshipFields, which are not evaluated, and links on the many side of a one-to-many relationship cannot be combined',
                'example' => '["projects_as_accountop","projects_as_accountrp"]',
            ],
            'modulefilter' => [
                'in' => 'query',
                'type' => ValidationMiddleware::TYPE_GUID,
                'required' => false,
                'description' => 'Module filter GUID',
            ],
            'fieldfilters' => [
                'in' => 'query',
                'type' => ValidationMiddleware::TYPE_COMPLEX,
                'required' => false,
                'description' => '',
            ],
            'sort' => [
                'in' => 'query',
                'type' => ValidationMiddleware::TYPE_OBJECT,
                'required' => false,
                'description' => '',
                'parameters' => [
                    'sortfield' => [
                        'type' => ValidationMiddleware::TYPE_STRING,
                        'required' => true,
                        'description' => 'the sort fieldname'
                    ],
                    'sortdirection' => [
                        'type' => ValidationMiddleware::TYPE_ENUM,
                        'required' => true,
                        'description' => 'the sort direction',
                        'options' => ['ASC', 'DESC']
                    ]
                ]
            ],
            'offset' => [
                'in' => 'query',
                'type' => ValidationMiddleware::TYPE_NUMERIC,
                'required' => false,
                'description' => '',
            ],
            'limit' => [
                'in' => 'query',
                'type' => ValidationMiddleware::TYPE_NUMERIC,
                'required' => false,
                'description' => '',
            ],
            'relationshipFields' => [
                'in' => 'query',
                'type' => ValidationMiddleware::TYPE_COMPLEX,
                'required' => false,
                'description' => '',
            ],
            'fields' => [
                'in' => 'query',
                'type' => ValidationMiddleware::TYPE_STRING,
                'required' => false,
                'description' => 'the fields each related record contains: a JSON-encoded array or a comma separated list of field names; id, summary_text and the acl data are always included; all fields when left out or "*"',
                'example' => '["name","status","parent_id"]',
            ],
            'getcount' => [
                'in' => 'query',
                'type' => ValidationMiddleware::TYPE_BOOL,
                'required' => false,
                'description' => '',
            ],
            'countonly' => [
                'in' => 'query',
                'type' => ValidationMiddleware::TYPE_BOOL,
                'required' => false,
                'description' => 'if true, only the number of related records is returned as {"count": number}, without loading the records; the filters apply, offset, limit and sort are ignored',
                'example' => true,
            ],
            'excludeinactive' => [
                'in' => 'query',
                'type' => ValidationMiddleware::TYPE_BOOL,
                'required' => false,
                'description' => 'set to excludeinactive',
            ],
            'module' => [
                'in' => 'query',
                'type' => ValidationMiddleware::TYPE_MODULE,
                'required' => false,
                'description' => 'The name of the module',
            ],
            'forceResolveLinks' => [
                'in' => 'query',
                'type' => ValidationMiddleware::TYPE_STRING,
                'required' => false,
                'description' => 'Forces resolving the links (when default=true in vardefs).',
            ],
            'searchterm' => [
                'in' => 'query',
                'description' => 'a searchterm to search by',
                'type' => ValidationMiddleware::TYPE_STRING,
            ],
            'filterown' => [
                'in' => 'query',
                'description' => 'if true, filter the items based on assigned user id',
                'type' => ValidationMiddleware::TYPE_BOOL,
            ]
        ],
        'responses' => [
            '200' => [
                'description' => 'When the param countonly is set to true, the response is an object with only count => total count. When the param getcount is set to true, the response will be an object with list => array of beans and count => total count. 
                Otherwise the response will be an array of beans.
                In addition to the bean schema a property relid is added to the bean representing the m2m join table record id.
                With additionallinks every bean carries relatedlinks, the names of the links it is related through in the order linkName, additionallinks, and count is the number of distinct related beans',
                'content' => [
                    'application/json' => [
                        'schema' => [
                            'type' => ValidationMiddleware::TYPE_ONE_OF,
                            'oneOfSchemas' =>  [
                                [
                                    'type' => ValidationMiddleware::TYPE_OBJECT,
                                    'properties' => [
                                        'list' => [
                                            'type' => ValidationMiddleware::TYPE_ARRAY,
                                            'subtype' => ValidationMiddleware::TYPE_BEAN_SCHEMA
                                        ],
                                        'count' => [
                                            'type' => ValidationMiddleware::TYPE_NUMERIC,
                                        ]
                                    ]
                                ],
                                [
                                    'type' => ValidationMiddleware::TYPE_ARRAY,
                                    'subtype' => ValidationMiddleware::TYPE_BEAN_SCHEMA
                                ]
                            ]

                        ]
                    ]
                ]
            ]
        ],
    ],
    [
        'method' => 'post',
        'route' => '/module/{beanName}/{beanId}/related/{linkName}',
        'class' => SpiceBeanController::class,
        'function' => 'addRelatedBean',
        'description' => 'Add related bean',
        'options' => ['noAuth' => false, 'adminOnly' => false, 'moduleRoute' => true, 'validate' => false],
        'parameters' => [
            'beanName' => [
                'in' => 'path',
                'type' => ValidationMiddleware::TYPE_MODULE,
                'required' => true,
                'description' => 'The name of the module',
            ],
            'beanId' => [
                'in' => 'path',
                'type' => ValidationMiddleware::TYPE_GUID,
                'required' => true,
                'description' => 'GUID of the bean',
            ],
            'linkName' => [
                'in' => 'path',
                'type' => ValidationMiddleware::TYPE_STRING,
                'required' => true,
                'description' => 'The name of the link',
            ],
            'beansData' => [
                'in' => 'body',
                'type' => ValidationMiddleware::TYPE_ARRAY,
                'subtype' => ValidationMiddleware::TYPE_OBJECT,
                'required' => true,
                'description' => 'An array with GUIDs of related beans',
            ],
        ],
    ],
    [
        'method' => 'put',
        'route' => '/module/{beanName}/{beanId}/related/{linkName}',
        'class' => SpiceBeanController::class,
        'function' => 'setRelatedBean',
        'description' => 'Set related bean',
        'options' => ['noAuth' => false, 'adminOnly' => false, 'moduleRoute' => true, 'validate' => true, 'excludeBodyValidation' => true],
        'parameters' => [
            'beanName' => [
                'in' => 'path',
                'type' => ValidationMiddleware::TYPE_MODULE,
                'required' => true,
                'description' => 'The name of the module',
            ],
            'beanId' => [
                'in' => 'path',
                'type' => ValidationMiddleware::TYPE_GUID,
                'required' => true,
                'description' => 'GUID of the bean',
            ],
            'linkName' => [
                'in' => 'path',
                'type' => ValidationMiddleware::TYPE_STRING,
                'required' => true,
                'description' => 'The name of the link',
            ],
            'id' => [
                'in' => 'body',
                'type' => ValidationMiddleware::TYPE_GUID,
                'required' => true,
                'description' => 'GUID of the related bean',
            ],
            'deleted' => [
                'in' => 'body',
                'type' => ValidationMiddleware::TYPE_BOOL,
                'required' => false,
                'description' => 'Deleted flag',
            ],
            'date_modified' => [
                'in' => 'body',
                'type' => ValidationMiddleware::TYPE_DATETIME,
                'required' => false,
                'description' => 'Date modified',
            ],
            'date_entered' => [
                'in' => 'body',
                'type' => ValidationMiddleware::TYPE_DATETIME,
                'required' => false,
                'description' => 'Date entered',
            ],
            'date_indexed' => [
                'in' => 'body',
                'type' => ValidationMiddleware::TYPE_DATETIME,
                'required' => false,
                'description' => 'Date indexed',
            ],
            'name' => [
                'in' => 'body',
                'type' => ValidationMiddleware::TYPE_STRING,
                'required' => false,
                'description' => '',
            ],
            'emailaddresses' => [
                'in' => 'body',
                'type' => ValidationMiddleware::TYPE_ARRAY,
                'subtype' => ValidationMiddleware::TYPE_EMAIL,
                'required' => false,
                'description' => '',
            ],
            'file' => [
                'in' => 'body',
                'type' => ValidationMiddleware::TYPE_BASE64,
                'required' => false,
                'description' => 'The base64 contents of the file',
            ],
            'filename' => [
                'in' => 'body',
                'type' => ValidationMiddleware::TYPE_STRING,
                'required' => false,
                'description' => 'The file name',
            ],
            'favorite' => [
                'in' => 'body',
                'type' => ValidationMiddleware::TYPE_BOOL,
                'required' => false,
                'description' => '',
            ],
            // possibly there are more
        ],
    ],
    [
        'method' => 'put',
        'route' => '/module/{beanName}/{beanId}/related/beans/{linkName}',
        'class' => SpiceBeanController::class,
        'function' => 'setRelatedBeans',
        'description' => 'Set related beans',
        'options' => ['noAuth' => false, 'adminOnly' => false, 'moduleRoute' => true, 'validate' => true, 'excludeBodyValidation' => true],
        'parameters' => [
            'beanName' => [
                'in' => 'path',
                'type' => ValidationMiddleware::TYPE_MODULE,
                'required' => true,
                'description' => 'The name of the module',
            ],
            'beanId' => [
                'in' => 'path',
                'type' => ValidationMiddleware::TYPE_GUID,
                'required' => true,
                'description' => 'GUID of the bean',
            ],
            'linkName' => [
                'in' => 'path',
                'type' => ValidationMiddleware::TYPE_STRING,
                'required' => true,
                'description' => 'The name of the link',
            ],
            'id' => [
                'in' => 'body',
                'type' => ValidationMiddleware::TYPE_GUID,
                'required' => false,
                'description' => 'GUID of the related bean',
            ],
            'deleted' => [
                'in' => 'body',
                'type' => ValidationMiddleware::TYPE_BOOL,
                'required' => false,
                'description' => 'Deleted flag',
            ],
            'date_modified' => [
                'in' => 'body',
                'type' => ValidationMiddleware::TYPE_DATETIME,
                'required' => false,
                'description' => 'Date modified',
            ],
            'date_entered' => [
                'in' => 'body',
                'type' => ValidationMiddleware::TYPE_DATETIME,
                'required' => false,
                'description' => 'Date entered',
            ],
            'date_indexed' => [
                'in' => 'body',
                'type' => ValidationMiddleware::TYPE_DATETIME,
                'required' => false,
                'description' => 'Date indexed',
            ],
            'name' => [
                'in' => 'body',
                'type' => ValidationMiddleware::TYPE_STRING,
                'required' => false,
                'description' => '',
            ],
            'emailaddresses' => [
                'in' => 'body',
                'type' => ValidationMiddleware::TYPE_ARRAY,
                'required' => false,
                'description' => 'array of related beans to be updated',
            ]
            // possibly there are more
        ],
    ],
    [
        'method' => 'delete',
        'route' => '/module/{beanName}/{beanId}/related/{linkName}',
        'class' => SpiceBeanController::class,
        'function' => 'deleteRelatedBean',
        'description' => 'Delete related bean',
        'options' => ['noAuth' => false, 'adminOnly' => false, 'moduleRoute' => true, 'validate' => true],
        'parameters' => [
            'beanName' => [
                'in' => 'path',
                'type' => ValidationMiddleware::TYPE_MODULE,
                'required' => true,
                'description' => 'The name of the module',
            ],
            'beanId' => [
                'in' => 'path',
                'type' => ValidationMiddleware::TYPE_GUID,
                'required' => true,
                'description' => 'GUID of the bean',
            ],
            'linkName' => [
                'in' => 'path',
                'type' => ValidationMiddleware::TYPE_STRING,
                'required' => true,
                'description' => 'The name of the link',
            ],
            'relatedids' => [
                'in' => 'query',
                'type' => ValidationMiddleware::TYPE_COMPLEX,
                'required' => true,
                'description' => 'An array of GUIDs or just a GUID',
            ],
        ],
    ],
    [
        'method' => 'post',
        'route' => '/module/{beanName}/{beanId}/mergebeans',
        'class' => SpiceBeanController::class,
        'function' => 'mergeBeans',
        'description' => 'Merge beans',
        'options' => ['noAuth' => false, 'adminOnly' => false, 'moduleRoute' => true, 'validate' => true],
        'parameters' => [
            'beanName' => [
                'in' => 'path',
                'type' => ValidationMiddleware::TYPE_MODULE,
                'required' => true,
                'description' => 'The name of the module',
            ],
            'beanId' => [
                'in' => 'path',
                'type' => ValidationMiddleware::TYPE_GUID,
                'required' => true,
                'description' => 'GUID of the bean',
            ],
            'duplicates' => [
                'in' => 'body',
                'type' => ValidationMiddleware::TYPE_ARRAY,
                'subtype' => ValidationMiddleware::TYPE_GUID,
                'required' => true,
                'description' => '',
            ],
            'fields' => [
                'in' => 'body',
                'type' => ValidationMiddleware::TYPE_ARRAY,
                // todo array fieldName => beanId
                'required' => true,
                'description' => '',
            ],

        ],
    ],
    [
        'method' => 'get',
        'route' => '/module/{beanName}/{beanId}/{fieldName}/html',
        'class' => SpiceBeanController::class,
        'function' => 'getBeanFieldHtmlContent',
        'description' => 'get bean field html content ',
        'options' => ['noAuth' => false, 'adminOnly' => false, 'moduleRoute' => true, 'validate' => true],
        'parameters' => [
            'beanName' => [
                'in' => 'path',
                'type' => ValidationMiddleware::TYPE_MODULE,
                'required' => true,
                'description' => 'The name of the module',
            ],
            'beanId' => [
                'in' => 'path',
                'type' => ValidationMiddleware::TYPE_GUID,
                'required' => true,
                'description' => 'The id of the bean',
            ],
            'fieldName' => [
                'in' => 'path',
                'type' => ValidationMiddleware::TYPE_STRING,
                'required' => true,
                'description' => 'field name to get the html content',
            ]
        ]
    ],
    [
        'method' => 'put',
        'route' => '/module/{beanName}/{beanId}/inactive',
        'class' => SpiceBeanController::class,
        'function' => 'manageActiveState',
        'description' => 'manages the is_inactive flag on a Bean',
        'options' => ['noAuth' => false, 'adminOnly' => false, 'moduleRoute' => true, 'validate' => true],
        'parameters' => [
            'beanName' => [
                'in' => 'path',
                'type' => ValidationMiddleware::TYPE_MODULE,
                'required' => true,
                'description' => 'The name of the module',
            ],
            'beanId' => [
                'in' => 'path',
                'type' => ValidationMiddleware::TYPE_GUID,
                'required' => true,
                'description' => 'The id of the bean',
            ],
            'isInactive' => [
                'in' => 'body',
                'type' => ValidationMiddleware::TYPE_STRING,
                'required' => true,
                'description' => 'value if the Bean is active or inactive',
            ]
        ]
    ],
    [
        'method' => 'delete',
        'route' => '/module/{beanName}/{beanId}/inactive',
        'class' => SpiceBeanController::class,
        'function' => 'deleteInactiveBean',
        'description' => 'sets delete flag on a Bean',
        'options' => ['noAuth' => false, 'adminOnly' => false, 'moduleRoute' => true, 'validate' => true],
        'parameters' => [
            'beanName' => [
                'in' => 'path',
                'type' => ValidationMiddleware::TYPE_MODULE,
                'required' => true,
                'description' => 'The name of the module',
            ],
            'beanId' => [
                'in' => 'path',
                'type' => ValidationMiddleware::TYPE_GUID,
                'required' => true,
                'description' => 'The id of the bean',
            ]
        ]
    ],
    [
        'method' => 'post',
        'route' => '/module/{beanName}/{beanId}/{beanIdRight}/acceptasduplicate',
        'class' => SpiceBeanController::class,
        'function' => 'acceptAsDuplicate',
        'description' => 'Sets accepted status on two duplicate Beans',
        'options' => ['noAuth' => false, 'adminOnly' => false, 'moduleRoute' => true, 'validate' => true],
        'parameters' => [
            'beanName' => [
                'in' => 'path',
                'type' => ValidationMiddleware::TYPE_MODULE,
                'required' => true,
                'description' => 'The name of the module',
            ],
            'beanId' => [
                'in' => 'path',
                'type' => ValidationMiddleware::TYPE_GUID,
                'required' => true,
                'description' => 'GUID of the duplicate Parent bean',
            ],
            'beanIdRight' => [
                'in' => 'path',
                'type' => ValidationMiddleware::TYPE_GUID,
                'required' => true,
                'description' => 'GUID of the duplicate Child bean',
            ],
            'deleted' => [
                'in' => 'body',
                'type' => ValidationMiddleware::TYPE_BOOL,
                'required' => false,
                'description' => 'bool if the deleted flag should be set on the record',
            ]
        ],
    ],
    [
        'method' => 'post',
        'route' => '/module/{beanName}/{beanId}/image/{imagefield}',
        'class' => SpiceBeanController::class,
        'function' => 'saveImageData',
        'description' => 'saves the Image',
        'options' => ['validate' => true],
        'parameters' => [
            'beanName' => [
                'in' => 'path',
                'description' => 'the module',
                'type' => ValidationMiddleware::TYPE_MODULE,
                'required' => true
            ],
            'beanId' => [
                'in' => 'path',
                'description' => 'ID of the bean',
                'type' => ValidationMiddleware::TYPE_GUID,
                'required' => true,
                'example' => '40109eab-ddc0-01fb-3a85-b3f3f87cfa1c'
            ],
            'imagedata' => [
                'in' => 'body',
                'description' => 'base64 encoded String for the image',
                'type' => ValidationMiddleware::TYPE_BASE64,
                'required' => true
            ],
            'imagefield' => [
                'in' => 'path',
                'description' => 'the field to save the image to',
                'type' => ValidationMiddleware::TYPE_STRING,
                'required' => true
            ]
        ]
    ],
    [
        'method' => 'delete',
        'route' => '/module/{beanName}/{beanId}/image/{imagefield}',
        'class' => SpiceBeanController::class,
        'function' => 'deleteImageData',
        'description' => 'deletes the Image',
        'options' => ['validate' => true],
        'parameters' => [
            'beanName' => [
                'in' => 'path',
                'description' => 'the module',
                'type' => ValidationMiddleware::TYPE_MODULE,
                'required' => true
            ],
            'beanId' => [
                'in' => 'path',
                'description' => 'ID of the bean',
                'type' => ValidationMiddleware::TYPE_GUID,
                'required' => true,
                'example' => '40109eab-ddc0-01fb-3a85-b3f3f87cfa1c'
            ],
            'imagefield' => [
                'in' => 'path',
                'description' => 'the field to save the image to',
                'type' => ValidationMiddleware::TYPE_STRING,
                'required' => true
            ]
        ]
    ],
    [
        'method' => 'get',
        'route' => '/module/{beanName}/{beanId}/ics',
        'class' => SpiceBeanController::class,
        'function' => 'convertToIcs',
        'description' => 'converts a meeting or a call to ics format',
        'options'     => ['noAuth' => false, 'adminOnly' => false, 'validate' => true],
        'parameters'  => [
            'beanName' => [
                'in'          => 'path',
                'type'        => ValidationMiddleware::TYPE_MODULE,
                'required'    => true,
                'description' => 'The name of the module',
            ],
            'beanId'     => [
                'in'          => 'path',
                'type'        => ValidationMiddleware::TYPE_GUID,
                'required'    => true,
                'description' => 'GUID of the bean',
            ],
        ],
    ]
];

/**
 * register the extension
 */
$RESTManager->registerExtension('module', '2.0', [], $routes);

