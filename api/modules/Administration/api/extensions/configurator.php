<?php
/***** SPICE-HEADER-SPACEHOLDER *****/

use SpiceCRM\includes\RESTManager;
use SpiceCRM\modules\Administration\api\controllers\ConfiguratorController;
use SpiceCRM\includes\Middleware\ValidationMiddleware;


$routes = [
    [
        'method'      => 'get',
        'route'       => '/configuration/configurator/editor/{admincomponentid}',
        'class'       => ConfiguratorController::class,
        'function'    => 'checkForConfig',
        'description' => 'checks if an config exists if not create an stdclass',
        'options'     => ['adminOnly' => false, 'validate' => true ],
        'parameters'  => [
            'admincomponentid' => [
                'in' => 'path',
                'description' => 'the id of the admin action',
                'type' => ValidationMiddleware::TYPE_GUID,
                'required' => true
            ]
        ]
    ],
    [
        'method'      => 'post',
        'route'       => '/configuration/configurator/editor/{admincomponentid}',
        'class'       => ConfiguratorController::class,
        'function'    => 'writeConfToDb',
        'description' => 'writes not forbidden categories to the database',
        'options'     => ['adminOnly' => false, 'validate' => true, 'excludeBodyValidation' => true],
        'parameters'  => [
            'admincomponentid' => [
                'in' => 'path',
                'description' => 'the id of the admin action',
                'type' => ValidationMiddleware::TYPE_GUID,
                'required' => true
            ],
            'config' => [
                'in' => 'body',
                'description' => 'Various fields of the configuration DB table.',
                'type' => ValidationMiddleware::TYPE_COMPLEX,
                'required' => true
            ]
        ]
    ],
    [
        'method'      => 'get',
        'route'       => '/configuration/configurator/editor/bycategory/{category}',
        'class'       => ConfiguratorController::class,
        'function'    => 'checkForConfigByCategory',
        'description' => 'checks if an config exists if not create an stdclass',
        'options'     => ['adminOnly' => false, 'validate' => true ],
        'parameters'  => [
            'category' => [
                'in' => 'path',
                'description' => 'the category',
                'type' => ValidationMiddleware::TYPE_STRING,
                'required' => true
            ]
        ]
    ],
    [
        'method'      => 'post',
        'route'       => '/configuration/configurator/editor/bycategory/{category}',
        'class'       => ConfiguratorController::class,
        'function'    => 'writeConfToDbByCategory',
        'description' => 'writes not forbidden categories to the database',
        'options'     => ['adminOnly' => false, 'validate' => true, 'excludeBodyValidation' => true],
        'parameters'  => [
            'category' => [
                'in' => 'path',
                'description' => 'the category',
                'type' => ValidationMiddleware::TYPE_STRING,
                'required' => true
            ],
            'config' => [
                'in' => 'body',
                'description' => 'Various fields of the configuration DB table.',
                'type' => ValidationMiddleware::TYPE_COMPLEX,
                'required' => true
            ]
        ]
    ],
    [
        'method'      => 'get',
        'route'       => '/configuration/configurator/entries/{table}',
        'class'       => ConfiguratorController::class,
        'function'    => 'readConfig',
        'scope'       => 'read',
        'dictionaries' => ['{table}'],
        'mcpToolName' => 'read_config_table',
        'description' => 'reads all rows of a configuration table, e.g. sysuiobjectrepository, sysuimodulerepository or sysuiadmincomponents (custom variants: sysuicustom...). Only tables that have a dictionary definition whose content type is config, custom_config or local_config are allowed; any other table is refused (not a known table / not a config table). Requires an admin user. Returns a JSON array with one object per row, keyed by the table\'s column names (id, the table specific columns and, where the table has them, version and package); values are strings with HTML entities decoded; sensitive values are masked for the assistant. Use it to look up existing rows and their ids before writing or deleting one.',
        'options'     => ['adminOnly' => false, 'validate' => true ],
        'parameters'  => [
            'table' => [
                'in' => 'path',
                'description' => 'the name of the database table to read, it must be a config, custom_config or local_config table of the dictionary',
                'type' => ValidationMiddleware::TYPE_STRING,
                'example' => 'sysuiobjectrepository',
                'required' => true
            ],
            'filter' => [
                'in' => 'query',
                'description' => 'optional JSON object of column => value pairs, only rows matching all of them are returned, e.g. {"module":"Accounts","component":"ObjectRecordDetails"}; columns that are not part of the table are ignored. Always filter large tables such as sysuifieldsetsitems or sysuicomponentsetscomponents (e.g. by fieldset_id or componentset_id).',
                'type' => ValidationMiddleware::TYPE_STRING,
                'schema' => ['type' => 'string'],
                'example' => '{"module":"Accounts"}',
                'required' => false
            ]
        ]
    ],
    [
        'method'      => 'get',
        'route'       => '/configuration/configurator/byid/{actionid}',
        'class'       => ConfiguratorController::class,
        'function'    => 'readConfigById',
        'description' => 'reads the config from a db table as generic interface',
        'options'     => ['adminOnly' => false, 'validate' => true ],
        'parameters'  => [
            'actionid' => [
                'in' => 'path',
                'description' => 'Table',
                'type' => ValidationMiddleware::TYPE_GUID,
                'required' => true
            ]
        ]
    ],
    [
        'method'      => 'delete',
        'route'       => '/configuration/configurator/{table}/{id}',
        'class'       => ConfiguratorController::class,
        'function'    => 'deleteConfig',
        'scope'       => 'delete',
        'dictionaries' => ['{table}'],
        'mcpToolName' => 'delete_config_row',
        'description' => 'deletes one row, identified by its id, from a configuration table. Only tables that have a dictionary definition whose content type is config, custom_config or local_config are allowed; any other table is refused. Requires an admin user or the Administration ACL action configured on the table\'s dictionary definition. The deletion is recorded in the currently active change request so it is deployed with it, and the whole system cache is reset afterwards. Returns {"status": "success"}.',
        'options'     => ['adminOnly' => false, 'validate' => true ],
        'parameters'  => [
            'table' => [
                'in' => 'path',
                'description' => 'the name of the configuration table to delete the row from, it must be a config, custom_config or local_config table of the dictionary',
                'type' => ValidationMiddleware::TYPE_STRING,
                'example' => 'sysuiobjectrepository',
                'required' => true
            ],
            'id' => [
                'in' => 'path',
                'description' => 'the id (GUID) of the row to delete',
                'type' => ValidationMiddleware::TYPE_GUID,
                'example' => '6588d3f8-2321-8a94-d72c-6286678f44db',
                'required' => true
            ]
        ]
    ],
    [
        'method'      => 'post',
        'route'       => '/configuration/configurator/{table}/{id}',
        'class'       => ConfiguratorController::class,
        'function'    => 'writeConfig',
        'scope'       => 'edit',
        'dictionaries' => ['{table}'],
        'mcpToolName' => 'write_config_row',
        'description' => 'creates or updates one row of a configuration table (insert if no row with this id exists, otherwise update). Only tables that have a dictionary definition whose content type is config, custom_config or local_config are allowed; any other table is refused. Requires an admin user or the Administration ACL action configured on the table\'s dictionary definition. The id in the path is the row\'s id: generate a new random GUID to create a row, pass the existing id to update it. The body is {"config": {"<column>": <value>, ...}} - a single flat row of the table\'s columns (read_config_table shows them); on an update only the columns given are changed. A value given as an array or object is stored JSON-encoded. Always set version and package on tables that have these columns, otherwise the row is lost on the next reference reload. The write is recorded in the currently active change request so it is deployed with it, and the whole system cache is reset afterwards. Returns {"status": "success"}.',
        'options'     => ['adminOnly' => false, 'validate' => true, 'excludeBodyValidation' => true],
        'parameters'  => [
            'table' => [
                'in' => 'path',
                'description' => 'the name of the configuration table to write to, it must be a config, custom_config or local_config table of the dictionary',
                'type' => ValidationMiddleware::TYPE_STRING,
                'example' => 'sysuiobjectrepository',
                'required' => true
            ],
            'id' => [
                'in' => 'path',
                'description' => 'the id (GUID) of the row; a new random GUID creates a row, an existing id updates that row',
                'type' => ValidationMiddleware::TYPE_GUID,
                'example' => '6588d3f8-2321-8a94-d72c-6286678f44db',
                'required' => true
            ],
            'config' => [
                'in' => 'body',
                'description' => 'the row as a flat object of column name to value, e.g. {"component": "MyComponent", "module": "a1b2c3d4-...", "description": "...", "version": "2026.01.001", "package": "core"}; id may be omitted, it is taken from the path; array/object values are stored JSON-encoded',
                'type' => ValidationMiddleware::TYPE_COMPLEX,
                'required' => true
            ]
        ]
    ],
    [
        'method'      => 'post',
        'route'       => '/configuration/configurator/{table}',
        'class'       => ConfiguratorController::class,
        'function'    => 'writeConfigList',
        'description' => 'writes config list to database',
        'options'     => ['adminOnly' => false, 'validate' => true, 'excludeBodyValidation' => true],
        'parameters'  => [
            'table' => [
                'in' => 'path',
                'description' => 'Table',
                'type' => ValidationMiddleware::TYPE_STRING,
                'required' => true
            ],
            'config' => [
                'in' => 'body',
                'description' => 'Various fields of the configuration DB table.',
                'type' => ValidationMiddleware::TYPE_ARRAY,
                'required' => true
            ]
        ]
    ],
    [
        'method'      => 'get',
        'route'       => '/configuration/configurator/load',
        'class'       => ConfiguratorController::class,
        'function'    => 'loadDefaultConfig',
        'description' => 'loads clears the default config',
        'options'     => ['adminOnly' => false, 'validate' => true ],
        'parameters'  => [
            'versions' => [
                'in' => 'query',
                'description' => 'Versions',
                'type' => ValidationMiddleware::TYPE_STRING,
                'required' => true
            ],
            'packages' => [
                'in' => 'query',
                'description' => 'Packages',
                'type' => ValidationMiddleware::TYPE_STRING,
                'required' => true
            ]
        ]

    ],
    [
        'method'      => 'get',
        'route'       => '/configuration/configurator/objectrepository',
        'class'       => ConfiguratorController::class,
        'function'    => 'getObjectRepositoryItems',
        'description' => 'Gets the object repository items as string, comma separated.',
        'options'     => ['adminOnly' => true, 'validate' => true ],
    ],
    [
        'method'      => 'get',
        'route'       => '/configuration/configurator/records',
        'class'       => ConfiguratorController::class,
        'function'    => 'getTablesRecords',
        'description' => 'retrieve all records for the given tables',
        'options'     => ['adminOnly' => true, 'validate' => true ],
        'parameters'  => [
            'tables' => [
                'in' => 'query',
                'description' => 'tables names',
                'type' => ValidationMiddleware::TYPE_ARRAY,
                'subtype' => ValidationMiddleware::TYPE_STRING,
                'required' => true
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
                                'id' => [
                                    'type' => ValidationMiddleware::TYPE_STRING,
                                ]
                            ],
                            'additionalProperties' => [
                                'type' => ValidationMiddleware::TYPE_COMPLEX,
                            ]
                        ]
                    ]
                ]
            ]
        ]
    ],
    [
        'method'      => 'post',
        'route'       => '/configuration/configurator/records',
        'class'       => ConfiguratorController::class,
        'function'    => 'writeTablesRecords',
        'description' => 'writes tables records to database',
        'options'     => ['adminOnly' => true, 'validate' => true, 'excludeBodyValidation' => true],
        'parameters'  => [
            ValidationMiddleware::ANONYMOUS_ARRAY => [
                'in' => 'body',
                'description' => 'object key is table name, value is array of records',
                'type' => ValidationMiddleware::TYPE_COMPLEX,
                'subtype' => ValidationMiddleware::TYPE_COMPLEX,
                'required' => true
            ]
        ]
    ],
    [
        'method'      => 'delete',
        'route'       => '/configuration/configurator/records',
        'class'       => ConfiguratorController::class,
        'function'    => 'deleteTablesRecords',
        'description' => 'delete tables records',
        'options'     => ['adminOnly' => true, 'validate' => false ],
        'parameters'  => [
            ValidationMiddleware::ANONYMOUS_ARRAY => [
                'in' => 'query',
                'description' => 'object key is table name, value is array of record ids',
                'type' => ValidationMiddleware::TYPE_COMPLEX,
                'subtype' => ValidationMiddleware::TYPE_STRING,
                'required' => true
            ]
        ]
    ],
];

/**
 * register the Extension
 */
RESTManager::getInstance()->registerExtension('adminconfigurator', '1.0', [], $routes);

