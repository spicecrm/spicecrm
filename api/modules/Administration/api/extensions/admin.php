<?php
/***** SPICE-HEADER-SPACEHOLDER *****/

use SpiceCRM\includes\RESTManager;
use SpiceCRM\modules\Administration\api\controllers\AdminController;
use SpiceCRM\modules\Administration\api\controllers\AdminUserController;
use SpiceCRM\includes\Middleware\ValidationMiddleware;
use SpiceCRM\includes\SpiceSwagger\OpenApiResponse;

$openAPI = new OpenApiResponse();

$routes = [
    [
        'method' => 'delete',
        'route' => '/system/cache',
        'class' => AdminController::class,
        'function' => 'resetCache',
        'description' => 'clears the cache (REDIS, MEMCAHCE, File, ..',
        'options' => ['adminOnly' => true]
    ],
    [
        'method' => 'get',
        'route' => '/configuration/systemstats',
        'class' => AdminController::class,
        'function' => 'systemstats',
        'description' => 'get some system statistics: per table record counts and sizes, the elastic index stats, the upload file stats and the key facts on the database, the search engine and the upload stream, the latter two including their health. pass summary=1 to get the totals only',
        'options' => ['adminOnly' => true, 'validate' => true],
        'parameters' => [],
        'responses' => $openAPI->json('the storage statistics of the system')->object(
            $openAPI->propertyArrayOfObjects('database',
                $openAPI->property('name', ValidationMiddleware::TYPE_STRING, 'accounts'),
                $openAPI->property('records', ValidationMiddleware::TYPE_NUMERIC, '1024'),
                $openAPI->property('size', ValidationMiddleware::TYPE_NUMERIC, '1867776')
            ),
            $openAPI->property('elastic', ValidationMiddleware::TYPE_OBJECT, '{"_all":{"primaries":{"docs":{"count":1024}}}}'),
            $openAPI->propertyObject('uploadfiles',
                $openAPI->property('count', ValidationMiddleware::TYPE_NUMERIC, '312'),
                $openAPI->property('size', ValidationMiddleware::TYPE_NUMERIC, '48234496')
            ),
            $openAPI->propertyObject('databasedetails',
                $openAPI->property('engine', ValidationMiddleware::TYPE_STRING, 'MySQL'),
                $openAPI->property('version', ValidationMiddleware::TYPE_STRING, '8.0.36'),
                $openAPI->property('name', ValidationMiddleware::TYPE_STRING, 'spicecrm'),
                $openAPI->property('host', ValidationMiddleware::TYPE_STRING, 'localhost via TCP/IP'),
                $openAPI->property('charset', ValidationMiddleware::TYPE_STRING, 'utf8mb4')
            ),
            $openAPI->propertyObject('searchenginedetails',
                $openAPI->property('name', ValidationMiddleware::TYPE_STRING, 'spicecrm-cluster'),
                $openAPI->property('node', ValidationMiddleware::TYPE_STRING, 'elastic-node-1'),
                $openAPI->property('type', ValidationMiddleware::TYPE_STRING, 'elasticsearch'),
                $openAPI->property('version', ValidationMiddleware::TYPE_STRING, '8.11.3'),
                $openAPI->property('server', ValidationMiddleware::TYPE_STRING, 'http://localhost:9200'),
                $openAPI->property('prefix', ValidationMiddleware::TYPE_STRING, 'spicecrm_'),
                $openAPI->propertyObject('health',
                    $openAPI->property('status', ValidationMiddleware::TYPE_STRING, 'green'),
                    $openAPI->propertyArrayOf('errors', ValidationMiddleware::TYPE_STRING),
                    $openAPI->propertyArrayOf('warnings', ValidationMiddleware::TYPE_STRING)
                )
            ),
            $openAPI->propertyObject('streamdetails',
                $openAPI->property('name', ValidationMiddleware::TYPE_STRING, 'upload'),
                $openAPI->property('class', ValidationMiddleware::TYPE_STRING, 'SpiceCRM\\includes\\DataStreams\\wrappers\\UploadStream'),
                $openAPI->property('path', ValidationMiddleware::TYPE_STRING, 'upload/'),
                $openAPI->propertyObject('health',
                    $openAPI->property('status', ValidationMiddleware::TYPE_STRING, 'green'),
                    $openAPI->propertyArrayOf('errors', ValidationMiddleware::TYPE_STRING),
                    $openAPI->propertyArrayOf('warnings', ValidationMiddleware::TYPE_STRING)
                )
            )
        )
    ],
    [
        'method' => 'get',
        'route' => '/configuration/settings',
        'class' => AdminController::class,
        'function' => 'getGeneralSettings',
        'description' => 'get some system config variables',
        'options' => ['adminOnly' => true, 'validate' => true],
        'parameters' => []
    ],
    [
        'method' => 'post',
        'route' => '/configuration/settings',
        'class' => AdminController::class,
        'function' => 'writeGeneralSettings',
        'description' => 'save some system config variables',
        'options' => ['adminOnly' => true, 'validate' => true],
        'parameters' => [
            'system' => [
                'in' => 'body',
                'description' => 'the system settings',
                'type' => ValidationMiddleware::TYPE_ARRAY,
                'example' => '{"name":"SpiceCRM","site_url":"http://localhost/spicecrm_be_factory","unique_key":"03324ddd8cf6dedcebcc717c8c0066ce"}',
            ],
            'advanced' => [
                'in' => 'body',
                'description' => 'the advanced settings',
                'type' => ValidationMiddleware::TYPE_ARRAY,
                'example' => '{"stack_trace_errors":1,"dump_slow_queries":null,"log_memory_usage":null,"slow_query_time_msec":null,"upload_maxsize":30000000,"upload_dir":"upload/"}'
            ],
            'logger' => [
                'in' => 'body',
                'description' => 'the logger settings',
                'type' => ValidationMiddleware::TYPE_ARRAY,
                'example' => '{"level":"error"}'
            ],
            'cache' => [
                'in' => 'body',
                'description' => 'the cache settings',
                'type' => ValidationMiddleware::TYPE_ARRAY
            ],
            'session' => [
                'in' => 'body',
                'description' => 'the session handling settings',
                'type' => ValidationMiddleware::TYPE_ARRAY
            ],
            'validation' => [
                'in' => 'body',
                'description' => 'the validation settings',
                'type' => ValidationMiddleware::TYPE_ARRAY
            ],
            'currencies' => [
                'in' => 'body',
                'description' => 'the default currency settings',
                'type' => ValidationMiddleware::TYPE_ARRAY,
                'example' => '{"default_currency_iso4217":"EUR","default_currency_name":"Euro","default_currency_symbol":"€","default_currency_conversion_rate":1}'
            ]
        ]
    ],
    [
        'method' => 'post',
        'route' => '/admin/user',
        'class' => AdminUserController::class,
        'function' => 'createFirstAdminUser',
        'description' => 'creates the initial administrator user for the first-startup flow shown right after installation. Skips authentication, but only runs while the system is empty (no users, only the tables shipped with the system package)',
        'options' => ['noAuth' => true, 'validate' => true],
        'responses' => $openAPI->json('the administrator is created; the english language package was loaded from the default repository right afterwards, or why it could not be', 201)->object(
            $openAPI->property('languageLoaded', ValidationMiddleware::TYPE_BOOL, 'true', ['description' => 'true when the english language package (en_us) was loaded']),
            $openAPI->property('languageError', ValidationMiddleware::TYPE_STRING, 'the repository could not be reached', ['description' => 'only when languageLoaded is false: why the language package could not be loaded; the administrator is created anyway'])
        ),
        'parameters' => [
            'username' => [
                'in' => 'body',
                'description' => 'the user name for the administrator account',
                'type' => ValidationMiddleware::TYPE_STRING,
                'example' => 'admin',
                'required' => true,
            ],
            'password' => [
                'in' => 'body',
                'description' => 'the password for the administrator account',
                'type' => ValidationMiddleware::TYPE_STRING,
                'example' => 'Sup3rSecret!',
                'required' => true,
            ],
        ],
    ],
];

/**
 * register the Extension
 */
RESTManager::getInstance()->registerExtension('admin', '2.0', [], $routes);