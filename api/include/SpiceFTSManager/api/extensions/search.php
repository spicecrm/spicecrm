<?php
/***** SPICE-HEADER-SPACEHOLDER *****/

use SpiceCRM\includes\RESTManager;
use SpiceCRM\includes\SpiceFTSManager\api\controllers\SearchController;
use SpiceCRM\includes\Middleware\ValidationMiddleware;
use SpiceCRM\includes\SugarObjects\SpiceConfig;

/**
 * get a Rest Manager Instance
 */
$RESTManager = RESTManager::getInstance();

/**
 * one found record of a searched module, the indexed values plus what the acl grants on it
 */
$searchHitSchema = [
    'type' => ValidationMiddleware::TYPE_OBJECT,
    'description' => 'one found record as elastic returns it, enriched with the acl of the current user',
    'properties' => [
        '_id' => [
            'type' => ValidationMiddleware::TYPE_GUID,
            'description' => 'id of the found record',
            'example' => '335115fd-5e75-5d34-5b33-6a82b0b19daa'
        ],
        '_score' => [
            'type' => ValidationMiddleware::TYPE_NUMERIC,
            'description' => 'relevance score the record was ranked with, null when the results are sorted by a field',
            'example' => '4.216'
        ],
        '_source' => [
            'type' => ValidationMiddleware::TYPE_BEAN_SCHEMA,
            'description' => 'the indexed field values of the record keyed by the field name, the string ones refreshed from the database record so a stale index does not show, fields the user may not see removed'
        ],
        'acl' => [
            'type' => ValidationMiddleware::TYPE_OBJECT,
            'description' => 'the acl actions the current user has on the record keyed by the action, empty when the module does not implement acl',
            'additionalProperties' => [
                'type' => ValidationMiddleware::TYPE_BOOL,
                'description' => 'whether the current user may run the action on the record'
            ]
        ],
        'acl_fieldcontrol' => [
            'type' => ValidationMiddleware::TYPE_OBJECT,
            'description' => 'the control level of the restricted fields of the record keyed by the field name, empty for an admin',
            'additionalProperties' => [
                'type' => ValidationMiddleware::TYPE_NUMERIC,
                'description' => 'the control level of the field, 1 hidden 2 read only'
            ]
        ]
    ]
];

/**
 * one aggregation of a searched module, the aggregated values plus what the field it aggregates is
 */
$searchAggregationSchema = [
    'type' => ValidationMiddleware::TYPE_OBJECT,
    'description' => 'one aggregation of a searched module, keyed by the indexfieldname of the aggregated field',
    'properties' => [
        'buckets' => [
            'type' => ValidationMiddleware::TYPE_ARRAY,
            'description' => 'the aggregated values, buckets counting zero records are dropped',
            'items' => [
                'type' => ValidationMiddleware::TYPE_OBJECT,
                'properties' => [
                    'key' => [
                        'type' => ValidationMiddleware::TYPE_STRING,
                        'description' => 'the aggregated value, a timestamp for the date aggregates',
                        'example' => 'Customer'
                    ],
                    'key_as_string' => [
                        'type' => ValidationMiddleware::TYPE_STRING,
                        'description' => 'the formatted key of a date aggregate, absent for the other aggregate types',
                        'example' => '01/2026'
                    ],
                    'doc_count' => [
                        'type' => ValidationMiddleware::TYPE_NUMERIC,
                        'description' => 'the number of records in the bucket',
                        'example' => '17'
                    ],
                    'displayName' => [
                        'type' => ValidationMiddleware::TYPE_STRING,
                        'description' => 'the label to show for the bucket, the quarter or month notation for a date aggregate',
                        'example' => 'Customer'
                    ],
                    'from' => [
                        'type' => ValidationMiddleware::TYPE_DATETIME,
                        'description' => 'start of the interval of a date aggregate bucket, absent for the other aggregate types',
                        'example' => '2026-01-01 00:00:00'
                    ],
                    'to' => [
                        'type' => ValidationMiddleware::TYPE_DATETIME,
                        'description' => 'end of the interval of a date aggregate bucket, absent for the other aggregate types',
                        'example' => '2026-01-31 23:59:59'
                    ],
                    'aggdata' => [
                        'type' => ValidationMiddleware::TYPE_BASE64,
                        'description' => 'the bucket without its doc count, base64 encoded json, to be sent back as the aggregates filter value to drill into the bucket',
                        'example' => 'eyJrZXkiOiJDdXN0b21lciJ9'
                    ]
                ]
            ]
        ],
        'aggregateindex' => [
            'type' => ValidationMiddleware::TYPE_STRING,
            'description' => 'the key of the aggregation, the indexfieldname of the aggregated field',
            'example' => 'account_type'
        ],
        'aggregatepriority' => [
            'type' => ValidationMiddleware::TYPE_NUMERIC,
            'description' => 'the sort priority the aggregation is configured with',
            'example' => '10'
        ],
        'fieldname' => [
            'type' => ValidationMiddleware::TYPE_STRING,
            'description' => 'the name of the aggregated field',
            'example' => 'account_type'
        ],
        'fielddetails' => [
            'type' => ValidationMiddleware::TYPE_OBJECT,
            'description' => 'where the aggregated field lives, so a field indexed over a link can be resolved',
            'properties' => [
                'module' => [
                    'type' => ValidationMiddleware::TYPE_MODULE,
                    'description' => 'the module the aggregated field belongs to, a related module when the field is indexed over a link',
                    'example' => 'Accounts'
                ],
                'field' => [
                    'type' => ValidationMiddleware::TYPE_STRING,
                    'description' => 'the name of the aggregated field in that module',
                    'example' => 'account_type'
                ]
            ]
        ],
        'name' => [
            'type' => ValidationMiddleware::TYPE_STRING,
            'description' => 'the display name the aggregation is configured with',
            'example' => 'account_type'
        ],
        'type' => [
            'type' => ValidationMiddleware::TYPE_STRING,
            'description' => 'the kind of aggregation, one of term, range, datew, datem, dateq, datey',
            'example' => 'term'
        ]
    ]
];

/**
 * the buckets of a bucketed search, echoed from the request and updated with the numbers per bucket
 */
$searchBucketsSchema = [
    'type' => ValidationMiddleware::TYPE_OBJECT,
    'description' => 'the buckets passed in with the request, updated with the hit counts and totals per bucket',
    'properties' => [
        'bucketfield' => [
            'type' => ValidationMiddleware::TYPE_STRING,
            'description' => 'the field the results are bucketed by, echoed from the request',
            'example' => 'sales_stage'
        ],
        'buckettotal' => [
            'type' => ValidationMiddleware::TYPE_ARRAY,
            'description' => 'the totals calculated per bucket, echoed from the request',
            'items' => [
                'type' => ValidationMiddleware::TYPE_OBJECT,
                'properties' => [
                    'name' => [
                        'type' => ValidationMiddleware::TYPE_STRING,
                        'description' => 'the field the total is calculated on',
                        'example' => 'amount'
                    ],
                    'function' => [
                        'type' => ValidationMiddleware::TYPE_STRING,
                        'description' => 'the elastic aggregation function the total is calculated with',
                        'example' => 'sum'
                    ]
                ]
            ]
        ],
        'bucketitems' => [
            'type' => ValidationMiddleware::TYPE_ARRAY,
            'description' => 'one entry per bucket, the hits of all buckets collected in the hits of the module',
            'items' => [
                'type' => ValidationMiddleware::TYPE_OBJECT,
                'properties' => [
                    'bucket' => [
                        'type' => ValidationMiddleware::TYPE_STRING,
                        'description' => 'the value of the bucket field the bucket collects the hits of',
                        'example' => 'Negotiation'
                    ],
                    'items' => [
                        'type' => ValidationMiddleware::TYPE_NUMERIC,
                        'description' => 'the number of hits loaded for the bucket so far, to be sent back to page into the bucket',
                        'example' => '25'
                    ],
                    'total' => [
                        'type' => ValidationMiddleware::TYPE_NUMERIC,
                        'description' => 'the number of records in the bucket',
                        'example' => '112'
                    ],
                    'values' => [
                        'type' => ValidationMiddleware::TYPE_OBJECT,
                        'description' => 'the calculated totals of the bucket, keyed by the total name prefixed with _bucket_agg_',
                        'additionalProperties' => [
                            'type' => ValidationMiddleware::TYPE_NUMERIC,
                            'description' => 'the calculated total of the bucket'
                        ]
                    ]
                ]
            ]
        ]
    ]
];

/**
 * the results of one searched module, the entry the search response holds per module name
 */
$searchModuleResultSchema = [
    'type' => ValidationMiddleware::TYPE_OBJECT,
    'description' => 'the results of one searched module, keyed by the name of that module',
    'properties' => [
        'hits' => [
            'type' => ValidationMiddleware::TYPE_ARRAY,
            'description' => 'the found records, at most the requested number of them',
            'items' => ['$ref' => '#/components/schemas/SearchHit']
        ],
        'total' => [
            'type' => ValidationMiddleware::TYPE_ONE_OF,
            'description' => 'the hit count of the module, shaped by which of the two searches ran',
            'oneOfSchemas' => [
                [
                    'type' => ValidationMiddleware::TYPE_OBJECT,
                    'description' => 'the hit count of the fts search',
                    'properties' => [
                        'value' => [
                            'type' => ValidationMiddleware::TYPE_NUMERIC,
                            'description' => 'the number of records matching the search, decremented for every hit whose record could no longer be retrieved',
                            'example' => '42'
                        ],
                        'relation' => [
                            'type' => ValidationMiddleware::TYPE_STRING,
                            'description' => 'whether the value is exact ("eq") or a lower bound ("gte")',
                            'example' => 'eq'
                        ]
                    ]
                ],
                [
                    'type' => ValidationMiddleware::TYPE_NUMERIC,
                    'description' => 'the plain number of matching records, the shape of the database fallback'
                ]
            ]
        ],
        'max_score' => [
            'type' => ValidationMiddleware::TYPE_NUMERIC,
            'description' => 'the highest relevance score of the hits, null when the results are sorted by a field',
            'example' => '4.216'
        ],
        'aggregations' => [
            'type' => ValidationMiddleware::TYPE_OBJECT,
            'description' => 'the aggregations of the module, one entry per aggregated field, empty in the database fallback',
            'additionalProperties' => ['$ref' => '#/components/schemas/SearchAggregation']
        ],
        'buckets' => [
            '$ref' => '#/components/schemas/SearchBuckets'
        ]
    ]
];

/**
 * one file whose extracted content matches an attachment search
 */
$searchAttachmentFileSchema = [
    'type' => ValidationMiddleware::TYPE_OBJECT,
    'description' => 'one file whose extracted content matches the searchterm',
    'properties' => [
        'filemd5' => [
            'type' => ValidationMiddleware::TYPE_STRING,
            'description' => 'md5 hash of the file, matching the filemd5 of the attachment records the file hangs off, falls back to the id of the indexed document',
            'example' => 'd41d8cd98f00b204e9800998ecf8427e'
        ],
        'highlight' => [
            'type' => ValidationMiddleware::TYPE_OBJECT,
            'description' => 'the matching text passages of the file keyed by the searched field, only the fields that matched are present',
            'additionalProperties' => [
                'type' => ValidationMiddleware::TYPE_ARRAY,
                'subtype' => ValidationMiddleware::TYPE_STRING,
                'description' => 'the matching passages of one searched field - content and text hold the text extracted from the file, title the document title, filename and display_name the name the file is filed under - with the matches wrapped in <em> tags'
            ]
        ]
    ]
];

/**
 * one record found by a phonenumber search
 */
$searchPhoneNumberHitSchema = [
    'type' => ValidationMiddleware::TYPE_OBJECT,
    'description' => 'one record carrying the searched phonenumber',
    'properties' => [
        'id' => [
            'type' => ValidationMiddleware::TYPE_GUID,
            'description' => 'id of the found record',
            'example' => '335115fd-5e75-5d34-5b33-6a82b0b19daa'
        ],
        'module' => [
            'type' => ValidationMiddleware::TYPE_MODULE,
            'description' => 'the module the record belongs to',
            'example' => 'Contacts'
        ],
        'data' => [
            'type' => ValidationMiddleware::TYPE_OBJECT,
            'description' => 'the field values of the record keyed by the field name, as the bean api maps them, without the fields flagged sensitive',
            'additionalProperties' => true
        ]
    ]
];

/**
 * routes
 */
$routes = [
    [
        'method' => 'post',
        'route' => '/search',
        'class' => SearchController::class,
        'function' => 'search',
        'scope' => 'search',
        'description' => 'process the search',
        'options' => ['noAuth' => false, 'adminOnly' => false, 'validate' => false],
        'parameters' => [
            'searchterm' => [
                'in' => 'body',
                'description' => 'a searchterm to search by',
                'type' => ValidationMiddleware::TYPE_STRING,
            ],
            'modules' => [
                'in' => 'body',
                'description' => 'a comma separated list of modules to search in',
                'type' => ValidationMiddleware::TYPE_STRING,
                'example' => 'Contacts,Accounts',
                'required' => true
            ],
            'records' => [
                'in' => 'body',
                'description' => 'the number of records to return',
                'type' => ValidationMiddleware::TYPE_STRING,
            ],
            'useGlobalFilter' => [
                'in' => 'body',
                'description' => 'enable/disable global filter',
                'type' => ValidationMiddleware::TYPE_STRING,
            ],
            'fields' => [
                'in' => 'body',
                'description' => 'only these fields are returned in the _source of each hit: a JSON-encoded array or a comma separated list of field names, the same for every searched module; the id is always included; all fields when empty or "*"',
                'type' => ValidationMiddleware::TYPE_STRING,
                'example' => 'name,description',
            ]
        ],
        'schemas' => [
            'SearchHit' => $searchHitSchema,
            'SearchAggregation' => $searchAggregationSchema,
            'SearchBuckets' => $searchBucketsSchema,
            'SearchModuleResult' => $searchModuleResultSchema,
        ],
        'responses' => [
            '200' => [
                'description' => 'the search results, one entry per searched module keyed by the name of that module. Modules without an initialized index or without list access are skipped and carry no entry at all. A module without any fts configuration makes the whole search fall back to a database query, which returns the total as a plain count and no aggregations.',
                'content' => [
                    'application/json' => [
                        'schema' => [
                            'type' => ValidationMiddleware::TYPE_OBJECT,
                            'propertyNames' => ['type' => ValidationMiddleware::TYPE_MODULE, 'description' => 'the name of the searched module'],
                            'additionalProperties' => ['$ref' => '#/components/schemas/SearchModuleResult']
                        ]
                    ]
                ]
            ]
        ]
    ],
    [
        'method' => 'post',
        'route' => '/search/attachments',
        'class' => SearchController::class,
        'function' => 'searchAttachment',
        'description' => 'search the text extracted from the files attached to one bean, returns the md5 hash and the matching text passages per file',
        'options' => ['noAuth' => false, 'adminOnly' => false, 'validate' => true],
        'parameters' => [
            'searchterm' => [
                'in' => 'body',
                'description' => 'a searchterm to search the extracted file content by',
                'type' => ValidationMiddleware::TYPE_STRING,
                'example' => 'invoice',
                'required' => true
            ],
            'bean_module' => [
                'in' => 'body',
                'description' => 'the module of the bean the files are attached to',
                'type' => ValidationMiddleware::TYPE_MODULE,
                'example' => 'Accounts',
                'required' => true
            ],
            'bean_id' => [
                'in' => 'body',
                'description' => 'the id of the bean the files are attached to',
                'type' => ValidationMiddleware::TYPE_GUID,
                'example' => '335115fd-5e75-5d34-5b33-6a82b0b19daa',
                'required' => true
            ],
            'folder_id' => [
                'in' => 'body',
                'description' => 'the id of the folder the files are filed in, searches all files of the bean when omitted',
                'type' => ValidationMiddleware::TYPE_STRING,
                'example' => '2a37b45c-1e64-4b21-9f0c-6a8daa82139b',
                'required' => false
            ]
        ],
        'schemas' => [
            'SearchAttachmentFile' => $searchAttachmentFileSchema,
        ],
        'responses' => [
            '200' => [
                'description' => 'the files of the bean whose extracted content matches the searchterm, empty when the attachments index does not exist yet',
                'content' => [
                    'application/json' => [
                        'schema' => [
                            'type' => ValidationMiddleware::TYPE_OBJECT,
                            'properties' => [
                                'total' => [
                                    'type' => ValidationMiddleware::TYPE_NUMERIC,
                                    'description' => 'the number of matching files',
                                    'example' => '3'
                                ],
                                'files' => [
                                    'type' => ValidationMiddleware::TYPE_ARRAY,
                                    'description' => 'the matching files',
                                    'items' => ['$ref' => '#/components/schemas/SearchAttachmentFile']
                                ]
                            ]
                        ]
                    ]
                ]
            ]
        ]
    ],
    [
        'method' => 'post',
        'route' => '/search/phonenumber',
        'class' => SearchController::class,
        'function' => 'searchPhone',
        'scope' => 'search_phone',
        'description' => 'process search based on a phonenumber sent in request or body',
        'options' => ['noAuth' => false, 'adminOnly' => false, 'validate' => false],
        'parameters' => [
            'searchterm' => [
                'in' => 'query', // or body
                'type' => ValidationMiddleware::TYPE_STRING,
                'description' => 'a search term',
                'example' => '12124353045',
                'required' => false
            ],
        ],
        'schemas' => [
            'SearchPhoneNumberHit' => $searchPhoneNumberHitSchema,
        ],
        'responses' => [
            '200' => [
                'description' => 'the records carrying the phonenumber, searched in every module the phonesearch is enabled for. A number that cannot be parsed into the E164 format the index holds is not searched for at all, the searchterm is echoed back instead.',
                'content' => [
                    'application/json' => [
                        'schema' => [
                            'type' => ValidationMiddleware::TYPE_ONE_OF,
                            'oneOfSchemas' => [
                                [
                                    'type' => ValidationMiddleware::TYPE_ARRAY,
                                    'description' => 'the records carrying the phonenumber, empty when none does',
                                    'items' => ['$ref' => '#/components/schemas/SearchPhoneNumberHit']
                                ],
                                [
                                    'type' => ValidationMiddleware::TYPE_STRING,
                                    'description' => 'the passed searchterm, echoed back unsearched when it cannot be parsed into the E164 format'
                                ]
                            ]
                        ]
                    ]
                ]
            ]
        ]
    ],
    [
        'method' => 'post',
        'route' => '/search/export',
        'class' => SearchController::class,
        'function' => 'export',
        'description' => 'process the export for an fts request',
        'options' => ['noAuth' => false, 'adminOnly' => false],
        'parameters' => [
            'module' => [
                'in' => 'body',
                'description' => 'the module to export the search results of',
                'type' => ValidationMiddleware::TYPE_MODULE,
                'example' => 'Accounts',
                'required' => true
            ],
            'fields' => [
                'in' => 'body',
                'description' => 'the fields to export, in the order they are written to the csv, and its header line',
                'type' => ValidationMiddleware::TYPE_ARRAY,
                'subtype' => ValidationMiddleware::TYPE_STRING,
                'required' => true
            ],
            'searchterm' => [
                'in' => 'body',
                'description' => 'a searchterm to search by',
                'type' => ValidationMiddleware::TYPE_STRING,
                'example' => 'bluedesk',
                'required' => false
            ],
            'aggregates' => [
                'in' => 'body',
                'description' => 'the aggregate filters to narrow the exported records down by, keyed by module, each entry an aggregate index and value joined by ::',
                'type' => ValidationMiddleware::TYPE_COMPLEX,
                'required' => false
            ],
            'sort' => [
                'in' => 'body',
                'description' => 'the field and direction to sort the exported records by',
                'type' => ValidationMiddleware::TYPE_COMPLEX,
                'required' => false
            ],
            'charset' => [
                'in' => 'body',
                'description' => 'the charset to write the csv in, has to be one the server supports, falls back to the export preference of the user',
                'type' => ValidationMiddleware::TYPE_STRING,
                'example' => 'UTF-8',
                'required' => false
            ]
        ],
        'responses' => [
            '200' => [
                'description' => 'the search results as a csv file, one line per record with the passed fields as its header line. The delimiter and the charset follow the export preferences of the user, the charset can be overridden per request.',
                'content' => [
                    'text/csv' => [
                        'schema' => [
                            'type' => 'string',
                            'format' => 'binary'
                        ]
                    ]
                ]
            ]
        ]
    ],
];

/**
 * register the Extension
 */
$ftsConfig = SpiceConfig::getInstance()->config['fts'];
$RESTManager->registerExtension('search', '1.0', ['min_ngram' => $ftsConfig['min_ngram'], 'max_ngram' => $ftsConfig['max_ngram']], $routes);
