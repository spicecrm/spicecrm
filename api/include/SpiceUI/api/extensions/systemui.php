<?php
/***** SPICE-HEADER-SPACEHOLDER *****/

use SpiceCRM\includes\RESTManager;
use SpiceCRM\includes\Middleware\ValidationMiddleware;
use SpiceCRM\includes\SpiceUI\api\controllers\SpiceUIActionsetsController;
use SpiceCRM\includes\SpiceUI\api\controllers\SpiceUIFieldsetsController;
use SpiceCRM\includes\SpiceUI\api\controllers\SpiceUILoadtasksController;
use SpiceCRM\includes\SpiceUI\api\controllers\SpiceUIModelValidationsController;
use SpiceCRM\includes\SpiceUI\api\controllers\SystemUIController;
use SpiceCRM\includes\SugarObjects\SpiceConfig;

$routes = [
    [
        'method' => 'get',
        'route' => '/system/spiceui/admin/navigation',
        'class' => SystemUIController::class,
        'function' => 'SystemGetAdminNav',
        'description' => 'returns the admin navigation of the current user: the global and custom admin groups (id, name, label, sequence, scope) that hold at least one admin component the user may open, each with its groupcomponents (id, adminaction, aclaction, sequence, component, componentconfig as decoded object, admin_label, icon, readme as markdown text). Empty for users who are neither admin nor have Administration access.',
        'options' => ['adminOnly' => false],
        'parameters' => []
    ],
    [
        'method' => 'get',
        'route' => '/system/spiceui/admin/modules',
        'class' => SystemUIController::class,
        'function' => 'SystemGetAllModules',
        'description' => 'gets all modules from the database',
        'options' => ['adminOnly' => false],
        'parameters' => []
    ],
    [
        'method' => 'get',
        'route' => '/system/spiceui/admin/assets',
        'class' => SystemUIController::class,
        'function' => 'SystemGetAssets',
        'description' => 'gets all assets nd css settoings',
        'options' => ['adminOnly' => true],
        'parameters' => []
    ],
    [
        'method' => 'post',
        'route' => '/system/spiceui/admin/assets',
        'class' => SystemUIController::class,
        'function' => 'SystemSetAssets',
        'description' => 'sets all assets nd css settoings',
        'options' => ['adminOnly' => true],
        'parameters' => []
    ],
    [
        'method' => 'get',
        'route' => '/system/spiceui/core/loadtasks',
        'class' => SpiceUILoadtasksController::class,
        'function' => 'getLoadTasks',
        'description' => 'loads the tasks from the database to get the system going',
        'options' => ['noAuth' => false, 'adminOnly' => false, 'valdiate' => true],
        'parameters' => []
    ],
    [
        'method' => 'get',
        'route' => '/system/spiceui/core/loadtasks/{loadtaskid}',
        'class' => SpiceUILoadtasksController::class,
        'function' => 'executeLoadTask',
        'description' => 'executes the loaded task',
        'options' => ['noAuth' => false, 'adminOnly' => false, 'validate' => true],
        'parameters' => [
            'loadtaskid' => [
                'in' => 'path',
                'description' => 'the id of the loadtask',
                'type' => ValidationMiddleware::TYPE_GUID,
                'example' => '24f0fdda-79f0-4054-acb9-c8cce36e5fdc',
            ]
        ]
    ],
    [
        'method' => 'get',
        'route' => '/system/spiceui/core/loadtaskitem/{name}',
        'class' => SpiceUILoadtasksController::class,
        'function' => 'executeLoadTaskItemByName',
        'scope' => 'read',
        'mcpToolName' => 'get_ui_metadata',
        'description' => 'reads one part of the UI metadata the frontend loads at login, by the name of its load task item, and returns it as {"<name>": <data>}. Names include: componentsets (all componentsets keyed by id, each {id, name, module, type: global|custom, package, version, items: [{id, component, sequence, componentconfig, package}]}), actionsets (keyed by id, each {id, name, module, grouped, type, package, version, actions: [{id, action, component, sequence, singlebutton, actionconfig, package, version}]}), fieldsets, componentmoduleconfigs (the component configurations per module, component and role), componentdefaultconfigs, components (the object repository: component name to module), modules, fielddefs, fieldtypemappings, routes, roles, validationrules, domainvalidations. An unknown name returns an empty result.',
        'options' => ['noAuth' => false, 'adminOnly' => false, 'validate' => true],
        'parameters' => [
            'name' => [
                'in' => 'path',
                'description' => 'the name of the load task item, e.g. componentsets, actionsets, componentmoduleconfigs',
                'type' => ValidationMiddleware::TYPE_STRING,
                'example' => 'componentsets',
                'validationOptions' => [
                    ValidationMiddleware::VOPT_REGEX => '/^[A-Za-z0-9_]+$/',
                ],
            ]
        ]
    ],
    [
        'method' => 'post',
        'route' => '/configuration/spiceui/core/modules/{module}/listtypes',
        'class' => SystemUIController::class,
        'function' => 'SystemAddListType',
        'description' => 'add a list type',
        'options' => ['noAuth' => false, 'adminOnly' => false, 'validate' => true],
        'parameters' => [
            'module' => [
                'in' => 'path',
                'description' => 'the name of the module',
                'type' => ValidationMiddleware::TYPE_MODULE,
                'example' => 'Contacts',
            ],
            'global' => [
                'in' => 'query',
                'description' => 'designates if a list is global',
                'type' => ValidationMiddleware::TYPE_BOOL,
                'example' => '1',
            ],
            'name' => [
                'in' => 'query',
                'description' => 'the name of the list',
                'type' => ValidationMiddleware::TYPE_STRING,
                'example' => 'My list',
            ],
            'listcomponent' => [
                'in' => 'query',
                'description' => 'the used component',
                'type' => ValidationMiddleware::TYPE_STRING,
                'example' => 'ObjectList',
            ]
        ]
    ],
    [
        'method' => 'post',
        'route' => '/configuration/spiceui/core/modules/{module}/listtypes/{id}',
        'class' => SystemUIController::class,
        'function' => 'SystemSetListType',
        'description' => 'sets a list type',
        'options' => ['noAuth' => false, 'adminOnly' => false, 'validate' => true],
        'parameters' => [
            'module' => [
                'in' => 'path',
                'description' => 'the name of the module',
                'type' => ValidationMiddleware::TYPE_MODULE,
                'example' => 'Contacts',
            ],
            'id' => [
                'in' => 'path',
                'description' => 'the id of the list',
                'type' => ValidationMiddleware::TYPE_GUID,
                'example' => '24f0fdda-79f0-4054-acb9-c8cce36e5fdc',
            ],
            'aggregates' => [
                'in' => 'body',
                'description' => 'the set of aggregates',
                'type' => ValidationMiddleware::TYPE_BASE64
            ],
            'fielddefs' => [
                'in' => 'body',
                'description' => 'the fields et ',
                'type' => ValidationMiddleware::TYPE_BASE64
            ],
            'filterdefs' => [
                'in' => 'body',
                'description' => 'the fields et ',
                'type' => ValidationMiddleware::TYPE_JSON
            ],
            'sortfields' => [
                'in' => 'body',
                'description' => 'the fields et ',
                'type' => ValidationMiddleware::TYPE_BASE64
            ],
            'listcomponent' => [
                'in' => 'body',
                'description' => 'the used component',
                'type' => ValidationMiddleware::TYPE_STRING,
                'example' => 'ObjectList',
            ],
            'name' => [
                'in' => 'body',
                'description' => 'the name of the list',
                'type' => ValidationMiddleware::TYPE_STRING
            ],
            'global' => [
                'in' => 'body',
                'description' => 'if the list is global',
                'type' => ValidationMiddleware::TYPE_BOOL
            ]
        ]
    ],
    [
        'method' => 'delete',
        'route' => '/configuration/spiceui/core/modules/{module}/listtypes/{id}',
        'class' => SystemUIController::class,
        'function' => 'SystemDeleteListType',
        'description' => 'delete a list type',
        'options' => ['noAuth' => false, 'adminOnly' => false, 'validate' => true],
        'parameters' => [
            'module' => [
                'in' => 'path',
                'description' => 'the name of the module',
                'type' => ValidationMiddleware::TYPE_MODULE,
                'example' => 'Contacts',
            ],
            'id' => [
                'in' => 'path',
                'description' => 'the id of the list',
                'type' => ValidationMiddleware::TYPE_GUID,
                'example' => '24f0fdda-79f0-4054-acb9-c8cce36e5fdc',
            ]
        ]
    ],
    [
        'method' => 'get',
        'route' => '/configuration/spiceui/core/components',
        'class' => SystemUIController::class,
        'function' => 'SystemReturnListType',
        'description' => 'returns list types',
        'options' => ['noAuth' => false, 'adminOnly' => false, 'validate' => true],
        'parameters' => []
    ],
    [
        'method' => 'get',
        'route' => '/configuration/spiceui/core/roles/{userid}',
        'class' => SystemUIController::class,
        'function' => 'SystemGetAllRoles',
        'description' => 'get all roles of users',
        'options' => ['noAuth' => false, 'adminOnly' => false, 'validate' => true],
        'parameters' => [
            'userid' => [
                'in' => 'path',
                'description' => 'the id of the user',
                'type' => ValidationMiddleware::TYPE_GUID,
                'example' => '24f0fdda-79f0-4054-acb9-c8cce36e5fdc',
            ]
        ]
    ],
    [
        'method' => 'get',
        'route' => '/configuration/spiceui/core/roles',
        'class' => SystemUIController::class,
        'function' => 'getSystemRoles',
        'description' => 'get all system roles',
        'options' => ['noAuth' => false, 'adminOnly' => false, 'validate' => true]
    ],
    [
        'method' => 'get',
        'route' => '/configuration/spiceui/core/rolemodules/{role_id}',
        'class' => SystemUIController::class,
        'function' => 'getRoleModules',
        'description' => 'get all role corresponding modules',
        'options' => ['noAuth' => false, 'adminOnly' => false, 'validate' => true],
        'parameters' => [
            'role_id' => [
                'in' => 'path',
                'description' => 'the id of the role',
                'type' => ValidationMiddleware::TYPE_GUID,
                'example' => '24f0fdda-79f0-4054-acb9-c8cce36e5fdc',
            ],
        ]
    ],
    [
        'method'      => 'get',
        'route'       => '/configuration/spiceui/core/module/dashboardsets',
        'class'       => SystemUIController::class,
        'function'    => 'getDashboardSets',
        'description' => 'selects all dashboardsets',
        'options'     => ['noAuth' => false, 'adminOnly' => false],
    ],
    [
        'method'      => 'get',
        'route'       => '/configuration/spiceui/core/module/dashboards',
        'class'       => SystemUIController::class,
        'function'    => 'getDashboards',
        'description' => 'selects all dashboards',
        'options'     => ['noAuth' => false, 'adminOnly' => false],
    ],
    [
        'method'      => 'get',
        'route'       => '/configuration/spiceui/core/module/hooks',
        'class'       => SystemUIController::class,
        'function'    => 'getAllHooks',
        'description' => 'selects all global and custom hooks',
        'options'     => ['noAuth' => false, 'adminOnly' => false],
    ],
    [
        'method'      => 'get',
        'route'       => '/configuration/spiceui/core/module/syswebhooks',
        'class'       => SystemUIController::class,
        'function'    => 'getAllWebHooks',
        'description' => 'selects all global and custom hooks',
        'options'     => ['noAuth' => false, 'adminOnly' => false],
    ],
    [
        'method' => 'post',
        'route' => '/configuration/spiceui/core/roles/{roleid}/{userid}/{action}',
        'class' => SystemUIController::class,
        'function' => 'SystemSetUserRole',
        'description' => 'sets the roles of a user',
        'options' => ['noAuth' => false, 'adminOnly' => true, 'validate' => true],
        'parameters' => [
            'userid' => [
                'in' => 'path',
                'description' => 'the id of the user',
                'type' => ValidationMiddleware::TYPE_GUID,
                'example' => '24f0fdda-79f0-4054-acb9-c8cce36e5fdc',
            ],
            'roleid' => [
                'in' => 'path',
                'description' => 'the id of the role',
                'type' => ValidationMiddleware::TYPE_GUID,
                'example' => '24f0fdda-79f0-4054-acb9-c8cce36e5fdc',
            ],
            'action' => [
                'in' => 'path',
                'description' => 'if this should be set as default role',
                'type' => ValidationMiddleware::TYPE_STRING,
                'example' => 'default or new',
            ],
        ]
    ],
    [
        'method' => 'delete',
        'route' => '/configuration/spiceui/core/roles/{roleid}/{userid}',
        'class' => SystemUIController::class,
        'function' => 'SystemDeleteUserRole',
        'description' => 'deletes the roles of an user',
        'options' => ['noAuth' => false, 'adminOnly' => true, 'validate' => true],
        'parameters' => [
            'userid' => [
                'in' => 'path',
                'description' => 'the id of the user',
                'type' => ValidationMiddleware::TYPE_GUID,
                'example' => '24f0fdda-79f0-4054-acb9-c8cce36e5fdc',
            ],
            'roleid' => [
                'in' => 'path',
                'description' => 'the id of the role',
                'type' => ValidationMiddleware::TYPE_GUID,
                'example' => '24f0fdda-79f0-4054-acb9-c8cce36e5fdc',
            ]
        ]
    ],
    [
        'method' => 'get',
        'route' => '/configuration/spiceui/core/componentmodulealreadyexists',
        'class' => SystemUIController::class,
        'function' => 'SystemCheckForExist',
        'scope' => 'read',
        'dictionaries' => ['sysuicomponentmoduleconf', 'sysuicustomcomponentmoduleconf'],
        'mcpToolName' => 'check_component_module_config_exists',
        'description' => 'checks whether a module specific component configuration already exists for a component, module and role: looks up sysuicomponentmoduleconf (type global) or sysuicustomcomponentmoduleconf (type custom) by component, module and role_id. Returns the existing row (id, module, component, role_id, componentconfig, version, package) or false if there is none, so a duplicate is not created. Only component, module, role_id and type are evaluated.',
        'options' => ['noAuth' => false, 'adminOnly' => true, 'validate' => true],
        'parameters' => [
            'component' => [
                'in' => 'query',
                'description' => 'the name of the component',
                'type' => ValidationMiddleware::TYPE_STRING,
                'example' => 'HomeAssistantTile',
            ],
            'componentconfig' => [
                'in' => 'query',
                'description' => 'the configuration of the component',
                'type' => ValidationMiddleware::TYPE_STRING,
                'example' => '{"fieldset":"123562d5-d74b-4587-a10a-fabe7ec2f696"}',
            ],
            'id' => [
                'in' => 'query',
                'description' => 'the id of the component',
                'type' => ValidationMiddleware::TYPE_GUID,
                'example' => '894562d5-d74b-4587-a10a-fabe7ec2f696',
            ],
            'role_id' => [
                'in' => 'query',
                'description' => 'the id of the assigned role for the component',
                'type' => ValidationMiddleware::TYPE_STRING,
                'example' => '894562d5-d74b-4587-a10a-fabe7ec2f696',
            ],
            'module' => [
                'in' => 'query',
                'description' => 'the name of the module',
                'type' => ValidationMiddleware::TYPE_STRING,
                'example' => 'Accounts',
            ],
            'type' => [
                'in' => 'query',
                'description' => 'the type of configuration',
                'type' => ValidationMiddleware::TYPE_STRING,
                'example' => 'global',
            ],
            'package' => [
                'in' => 'query',
                'description' => 'the package of configuration',
                'type' => ValidationMiddleware::TYPE_STRING,
                'example' => 'core',
            ],
            'version' => [
                'in' => 'query',
                'description' => 'the version of configuration',
                'type' => ValidationMiddleware::TYPE_STRING,
                'example' => '2024.01.001',
            ]
        ]
    ],
    [
        'method' => 'get',
        'route' => '/configuration/spiceui/core/componentdefaultalreadyexists',
        'class' => SystemUIController::class,
        'function' => 'SystemCheckForDefault',
        'scope' => 'read',
        'dictionaries' => ['sysuicomponentdefaultconf', 'sysuicustomcomponentdefaultconf'],
        'mcpToolName' => 'check_component_default_config_exists',
        'description' => 'checks whether a default (module independent) component configuration already exists for a component and role: looks up sysuicomponentdefaultconf (type global) or sysuicustomcomponentdefaultconf (type custom) by component and role_id. Returns the existing row (id, component, role_id, componentconfig, version, package) or false if there is none. Only component, role_id and type are evaluated.',
        'options' => ['noAuth' => false, 'adminOnly' => true, 'validate' => true],
        'parameters' => [
            'component' => [
                'in' => 'query',
                'description' => 'the name of the component',
                'type' => ValidationMiddleware::TYPE_STRING,
                'example' => 'ActivityCloseCreateModal',
            ],
            'componentconfig' => [
                'in' => 'query',
                'description' => 'the configuration of the component',
                'type' => ValidationMiddleware::TYPE_STRING,
                'example' => '{"newBeanModules":"Tasks,Meetings,Calls"}',
            ],
            'id' => [
                'in' => 'query',
                'description' => 'the id of the component',
                'type' => ValidationMiddleware::TYPE_GUID,
                'example' => '894562d5-d74b-4587-a10a-fabe7ec2f696',
            ],
            'role_id' => [
                'in' => 'query',
                'description' => 'the id of the assigned role for the component',
                'type' => ValidationMiddleware::TYPE_STRING,
                'example' => '894562d5-d74b-4587-a10a-fabe7ec2f696',
            ],
            'type' => [
                'in' => 'query',
                'description' => 'the type of configuration',
                'type' => ValidationMiddleware::TYPE_STRING,
                'example' => 'global',
            ],
            'package' => [
                'in' => 'query',
                'description' => 'the package of configuration',
                'type' => ValidationMiddleware::TYPE_STRING,
                'example' => 'core',
            ],
            'version' => [
                'in' => 'query',
                'description' => 'the version of configuration',
                'type' => ValidationMiddleware::TYPE_STRING,
                'example' => '2024.01.001',
            ]
        ]
    ],
    [
        'method' => 'post',
        'route' => '/configuration/spiceui/core/componentsets',
        'class' => SystemUIController::class,
        'function' => 'SystemSetComponentSet',
        'scope' => 'edit',
        'dictionaries' => ['sysuicomponentsets', 'sysuicustomcomponentsets', 'sysuicomponentsetscomponents', 'sysuicustomcomponentsetscomponents'],
        'mcpToolName' => 'save_componentsets',
        'description' => 'creates and updates componentsets (an ordered list of frontend components with their configuration, e.g. the tabs or panels of a view), requires an admin user. add and update are both objects keyed by the componentset id (a new random GUID for a new componentset), each value {"type": "global"|"custom", "module": "Accounts", "name": "...", "package": "...", "version": "...", "items": [{"id": "<GUID>", "component": "ObjectPageHeader", "sequence": 0, "componentconfig": {}, "package": "...", "version": "..."}]}. add inserts the componentset and all its items. update changes name/package/version when they differ (inserting the componentset if it does not exist) and treats items as the complete new list: items with a known id are updated, new ids are inserted and existing items missing from the list are deleted - so always send all items. Every write is recorded in the currently active change request. To delete a componentset use delete_componentset. Returns true.',
        'options' => ['noAuth' => false, 'adminOnly' => true, 'validate' => true, 'excludeBodyValidation' => true],
        'parameters' => [
            'add' => [
                'in' => 'body',
                'description' => 'new componentsets with their components, keyed by the componentset id',
                'type' => ValidationMiddleware::TYPE_COMPLEX,
                'schema' => [
                    'type' => 'object',
                    'additionalProperties' => [
                        'type' => 'object',
                        'properties' => [
                            'type' => ['type' => 'string', 'enum' => ['global', 'custom'], 'description' => 'custom writes to sysuicustomcomponentsets/sysuicustomcomponentsetscomponents, global (default) to sysuicomponentsets/sysuicomponentsetscomponents'],
                            'module' => ['type' => 'string', 'description' => 'the module name in plural (e.g. Accounts) or * for a componentset usable in every module'],
                            'name' => ['type' => 'string', 'description' => 'the name of the componentset'],
                            'package' => ['type' => 'string', 'description' => 'the package of the componentset'],
                            'version' => ['type' => 'string', 'description' => 'the version of the componentset'],
                            'items' => [
                                'type' => 'array',
                                'description' => 'the complete list of the componentset\'s components; on an update every existing component not in this list is deleted',
                                'items' => [
                                    'type' => 'object',
                                    'properties' => [
                                        'id' => ['type' => 'string', 'format' => 'guid', 'description' => 'the id of the component entry, a new random GUID for a new one'],
                                        'component' => ['type' => 'string', 'description' => 'the name of the frontend component, e.g. ObjectPageHeader; it needs an entry in the object repository'],
                                        'sequence' => ['type' => 'number', 'description' => 'the position of the component, starting at 0'],
                                        'componentconfig' => ['type' => 'object', 'description' => 'the component\'s configuration as an object (not a JSON string), e.g. {"fieldset": "<fieldset id>"} or {}'],
                                        'package' => ['type' => 'string', 'description' => 'the package of the component entry, required as it does not fall back to the componentset\'s'],
                                        'version' => ['type' => 'string', 'description' => 'the version of the component entry, required as it does not fall back to the componentset\'s'],
                                    ],
                                ],
                            ],
                        ],
                    ],
                ],
                'example' => '{"9c1452fe-6009-f75b-6e0f-de124ab0e86f": {"type": "global", "module": "Accounts", "name": "Account Tabs", "package": "core", "version": "2026.01.001", "items": [{"id": "1d2c3b4a-5f6e-4d7c-8b9a-0f1e2d3c4b5a", "component": "ObjectRecordViewDetailsTab", "sequence": 0, "componentconfig": {}, "package": "core", "version": "2026.01.001"}]}}',
            ],
            'update' => [
                'in' => 'body',
                'description' => 'existing componentsets with the complete new list of their components, keyed by the componentset id',
                'type' => ValidationMiddleware::TYPE_COMPLEX,
                'schema' => [
                    'type' => 'object',
                    'additionalProperties' => [
                        'type' => 'object',
                        'properties' => [
                            'type' => ['type' => 'string', 'enum' => ['global', 'custom'], 'description' => 'custom writes to sysuicustomcomponentsets/sysuicustomcomponentsetscomponents, global (default) to sysuicomponentsets/sysuicomponentsetscomponents'],
                            'module' => ['type' => 'string', 'description' => 'the module name in plural (e.g. Accounts) or * for a componentset usable in every module'],
                            'name' => ['type' => 'string', 'description' => 'the name of the componentset'],
                            'package' => ['type' => 'string', 'description' => 'the package of the componentset'],
                            'version' => ['type' => 'string', 'description' => 'the version of the componentset'],
                            'items' => [
                                'type' => 'array',
                                'description' => 'the complete list of the componentset\'s components; on an update every existing component not in this list is deleted',
                                'items' => [
                                    'type' => 'object',
                                    'properties' => [
                                        'id' => ['type' => 'string', 'format' => 'guid', 'description' => 'the id of the component entry, a new random GUID for a new one'],
                                        'component' => ['type' => 'string', 'description' => 'the name of the frontend component, e.g. ObjectPageHeader; it needs an entry in the object repository'],
                                        'sequence' => ['type' => 'number', 'description' => 'the position of the component, starting at 0'],
                                        'componentconfig' => ['type' => 'object', 'description' => 'the component\'s configuration as an object (not a JSON string), e.g. {"fieldset": "<fieldset id>"} or {}'],
                                        'package' => ['type' => 'string', 'description' => 'the package of the component entry, required as it does not fall back to the componentset\'s'],
                                        'version' => ['type' => 'string', 'description' => 'the version of the component entry, required as it does not fall back to the componentset\'s'],
                                    ],
                                ],
                            ],
                        ],
                    ],
                ],
                'example' => '{"9c1452fe-6009-f75b-6e0f-de124ab0e86f": {"type": "global", "module": "Accounts", "name": "Account Tabs", "package": "core", "version": "2026.01.001", "items": []}}',
            ]
        ]
    ],
    [
        'method' => 'delete',
        'route' => '/configuration/spiceui/core/componentsets',
        'class' => SystemUIController::class,
        'function' => 'SystemDeleteComponentSet',
        'scope' => 'delete',
        'dictionaries' => ['{table}', 'sysuicomponentsetscomponents', 'sysuicustomcomponentsetscomponents'],
        'mcpToolName' => 'delete_componentset',
        'description' => 'deletes a componentset together with all its components, requires an admin user. table is sysuicomponentsets for a global componentset or sysuicustomcomponentsets for a custom one. The deletions are recorded in the currently active change request. Returns true.',
        'options' => ['noAuth' => false, 'adminOnly' => true, 'validate' => true],
        'parameters' => [
            'table' => [
                'in' => 'query',
                'description' => 'the table holding the componentset: sysuicomponentsets (global) or sysuicustomcomponentsets (custom)',
                'type' => ValidationMiddleware::TYPE_ENUM,
                'options' => ['sysuicomponentsets', 'sysuicustomcomponentsets'],
                'required' => true,
                'example' => 'sysuicustomcomponentsets'
            ],
            'id' => [
                'in' => 'query',
                'description' => 'the id of the componentset to delete',
                'type' => ValidationMiddleware::TYPE_GUID,
                'required' => true,
                'example' => '9c1452fe-6009-f75b-6e0f-de124ab0e86f'
            ]
        ]
    ],
    [
        'method' => 'get',
        'route' => '/configuration/spiceui/core/fieldsets',
        'class' => SpiceUIFieldsetsController::class,
        'function' => 'getFieldsetsWithItems',
        'scope' => 'read',
        'dictionaries' => ['sysuifieldsets', 'sysuicustomfieldsets', 'sysuifieldsetsitems', 'sysuicustomfieldsetsitems'],
        'mcpToolName' => 'get_fieldsets',
        'description' => 'reads all fieldsets (the ordered field lists the views render) with their items, global and custom, requires an admin user. Returns {"fieldsets": {"<id>": {id, module, name, version, package, scope: global|custom}}, "fieldsetItems": {"<id>": {id, fieldset_id (the fieldset it belongs to), field (module field name) or fieldset (id of an embedded fieldset), sequence, fieldconfig (JSON string), version, package, scope}}}.',
        'options' => ['noAuth' => false, 'adminOnly' => true, 'validate' => true],
    ],
    [
        'method' => 'post',
        'route' => '/configuration/spiceui/core/fieldsets',
        'class' => SpiceUIFieldsetsController::class,
        'function' => 'setFieldSets',
        'scope' => 'edit',
        'dictionaries' => ['sysuifieldsets', 'sysuicustomfieldsets', 'sysuifieldsetsitems', 'sysuicustomfieldsetsitems'],
        'mcpToolName' => 'save_fieldsets',
        'description' => 'creates and updates fieldsets (the ordered field lists the details and list views render), requires an admin user. add and update are both objects keyed by the fieldset id (a new random GUID for a new fieldset), each value {"type": "global"|"custom", "module": "Accounts", "name": "...", "package": "...", "version": "...", "items": [{"id": "<GUID>", "field": "<module field name>" or "fieldset": "<id of an embedded fieldset>", "sequence": 0, "fieldconfig": {}, "package": "...", "version": "..."}]}. add inserts the fieldset and all its items. update changes name/package/version when they differ (inserting the fieldset if it does not exist) and treats items as the complete new list: items with a known id are updated, new ids are inserted and existing items missing from the list are deleted - so always send all items. Every write is recorded in the currently active change request. To delete a fieldset use delete_fieldset. Returns true.',
        'options' => ['noAuth' => false, 'adminOnly' => true, 'validate' => true, 'excludeBodyValidation' => true],
        'parameters' => [
            'add' => [
                'in' => 'body',
                'description' => 'new fieldsets with their items, keyed by the fieldset id',
                'type' => ValidationMiddleware::TYPE_COMPLEX,
                'schema' => [
                    'type' => 'object',
                    'additionalProperties' => [
                        'type' => 'object',
                        'properties' => [
                            'type' => ['type' => 'string', 'enum' => ['global', 'custom'], 'description' => 'custom writes to sysuicustomfieldsets/sysuicustomfieldsetsitems, global (default) to sysuifieldsets/sysuifieldsetsitems'],
                            'module' => ['type' => 'string', 'description' => 'the module name in plural (e.g. Accounts) or * for a fieldset usable in every module'],
                            'name' => ['type' => 'string', 'description' => 'the name of the fieldset'],
                            'package' => ['type' => 'string', 'description' => 'the package of the fieldset, also used for items without their own'],
                            'version' => ['type' => 'string', 'description' => 'the version of the fieldset, also used for items without their own'],
                            'items' => [
                                'type' => 'array',
                                'description' => 'the complete list of the fieldset\'s items; on an update every existing item not in this list is deleted',
                                'items' => [
                                    'type' => 'object',
                                    'properties' => [
                                        'id' => ['type' => 'string', 'format' => 'guid', 'description' => 'the id of the item, a new random GUID for a new item'],
                                        'field' => ['type' => 'string', 'description' => 'the name of the module field shown by this item, empty when the item embeds a fieldset'],
                                        'fieldset' => ['type' => 'string', 'description' => 'the id of a fieldset embedded by this item, empty when the item shows a field'],
                                        'sequence' => ['type' => 'number', 'description' => 'the position of the item, starting at 0'],
                                        'fieldconfig' => ['type' => 'object', 'description' => 'the item\'s display configuration as an object (not a JSON string), e.g. {"fieldtype": "text"} or {}'],
                                        'package' => ['type' => 'string', 'description' => 'the package of the item'],
                                        'version' => ['type' => 'string', 'description' => 'the version of the item'],
                                    ],
                                ],
                            ],
                        ],
                    ],
                ],
                'example' => '{"9c1452fe-6009-f75b-6e0f-de124ab0e86f": {"type": "global", "module": "Accounts", "name": "Account Details", "package": "core", "version": "2026.01.001", "items": [{"id": "1d2c3b4a-5f6e-4d7c-8b9a-0f1e2d3c4b5a", "field": "name", "sequence": 0, "fieldconfig": {}}]}}',
            ],
            'update' => [
                'in' => 'body',
                'description' => 'existing fieldsets with the complete new list of their items, keyed by the fieldset id',
                'type' => ValidationMiddleware::TYPE_COMPLEX,
                'schema' => [
                    'type' => 'object',
                    'additionalProperties' => [
                        'type' => 'object',
                        'properties' => [
                            'type' => ['type' => 'string', 'enum' => ['global', 'custom'], 'description' => 'custom writes to sysuicustomfieldsets/sysuicustomfieldsetsitems, global (default) to sysuifieldsets/sysuifieldsetsitems'],
                            'module' => ['type' => 'string', 'description' => 'the module name in plural (e.g. Accounts) or * for a fieldset usable in every module'],
                            'name' => ['type' => 'string', 'description' => 'the name of the fieldset'],
                            'package' => ['type' => 'string', 'description' => 'the package of the fieldset, also used for items without their own'],
                            'version' => ['type' => 'string', 'description' => 'the version of the fieldset, also used for items without their own'],
                            'items' => [
                                'type' => 'array',
                                'description' => 'the complete list of the fieldset\'s items; on an update every existing item not in this list is deleted',
                                'items' => [
                                    'type' => 'object',
                                    'properties' => [
                                        'id' => ['type' => 'string', 'format' => 'guid', 'description' => 'the id of the item, a new random GUID for a new item'],
                                        'field' => ['type' => 'string', 'description' => 'the name of the module field shown by this item, empty when the item embeds a fieldset'],
                                        'fieldset' => ['type' => 'string', 'description' => 'the id of a fieldset embedded by this item, empty when the item shows a field'],
                                        'sequence' => ['type' => 'number', 'description' => 'the position of the item, starting at 0'],
                                        'fieldconfig' => ['type' => 'object', 'description' => 'the item\'s display configuration as an object (not a JSON string), e.g. {"fieldtype": "text"} or {}'],
                                        'package' => ['type' => 'string', 'description' => 'the package of the item'],
                                        'version' => ['type' => 'string', 'description' => 'the version of the item'],
                                    ],
                                ],
                            ],
                        ],
                    ],
                ],
                'example' => '{"9c1452fe-6009-f75b-6e0f-de124ab0e86f": {"type": "global", "module": "Accounts", "name": "Account Details", "package": "core", "version": "2026.01.001", "items": []}}',
            ]
        ]
    ],
    [
        'method' => 'delete',
        'route' => '/configuration/spiceui/core/{tableName}/{id}',
        'class' => SpiceUIFieldsetsController::class,
        'function' => 'deleteFieldset',
        'scope' => 'delete',
        'dictionaries' => ['{tableName}', 'sysuifieldsetsitems', 'sysuicustomfieldsetsitems'],
        'mcpToolName' => 'delete_fieldset',
        'description' => 'deletes a fieldset together with all its items, requires an admin user. tableName is sysuifieldsets for a global fieldset or sysuicustomfieldsets for a custom one. Items of other fieldsets embedding this fieldset are deleted as well. The deletions are recorded in the currently active change request. Returns true.',
        'options' => ['noAuth' => false, 'adminOnly' => true, 'validate' => true, 'excludeBodyValidation' => true],
        'parameters' => [
            'tableName' => [
                'in' => 'path',
                'description' => 'the table holding the fieldset: sysuifieldsets (global) or sysuicustomfieldsets (custom)',
                'type' => ValidationMiddleware::TYPE_ENUM,
                'options' => ['sysuifieldsets', 'sysuicustomfieldsets'],
                'required' => true,
                'example' => 'sysuifieldsets'
            ],
            'id' => [
                'in' => 'path',
                'description' => 'the id of the fieldset to delete',
                'type' => ValidationMiddleware::TYPE_GUID,
                'example' => '9c1452fe-6009-f75b-6e0f-de124ab0e86f'
            ]
        ]
    ],
    [
        'method' => 'post',
        'route' => '/configuration/spiceui/core/actionsets',
        'class' => SpiceUIActionsetsController::class,
        'function' => 'setActionSets',
        'scope' => 'edit',
        'dictionaries' => ['sysuiactionsets', 'sysuicustomactionsets', 'sysuiactionsetitems', 'sysuicustomactionsetitems'],
        'mcpToolName' => 'save_actionsets',
        'description' => 'creates and updates actionsets (the ordered buttons/actions shown on a record, list or view), requires an admin user. add and update are both objects keyed by the actionset id (a new random GUID for a new actionset), each value {"id": "<the same id>", "type": "global"|"custom", "module": "Accounts", "name": "...", "grouped": 1, "package": "...", "version": "...", "actions": [{"id": "<GUID>", "action": "EDIT", "component": "ObjectActionEditButton", "sequence": 0, "singlebutton": 1, "actionconfig": {}, "requiredmodelstate": "", "package": "...", "version": "..."}]}. add inserts the actionset and all its actions. update changes name/grouped/package/version when they differ (inserting the actionset if it does not exist) and treats actions as the complete new list: actions with a known id are updated, new ids are inserted and existing actions missing from the list are deleted - so always send all actions and the actionset id inside the value. Every write is recorded in the currently active change request. To delete an actionset use delete_actionset. Returns true.',
        'options' => ['noAuth' => false, 'adminOnly' => true, 'validate' => true, 'excludeBodyValidation' => true],
        'parameters' => [
            'add' => [
                'in' => 'body',
                'description' => 'new actionsets with their actions, keyed by the actionset id',
                'type' => ValidationMiddleware::TYPE_COMPLEX,
                'schema' => [
                    'type' => 'object',
                    'additionalProperties' => [
                        'type' => 'object',
                        'properties' => [
                            'id' => ['type' => 'string', 'format' => 'guid', 'description' => 'the id of the actionset again, the same as its key; required on update'],
                            'type' => ['type' => 'string', 'enum' => ['global', 'custom'], 'description' => 'custom writes to sysuicustomactionsets/sysuicustomactionsetitems, global (default) to sysuiactionsets/sysuiactionsetitems'],
                            'module' => ['type' => 'string', 'description' => 'the module name in plural (e.g. Accounts) or * for an actionset usable in every module'],
                            'name' => ['type' => 'string', 'description' => 'the name of the actionset'],
                            'grouped' => ['type' => 'number', 'description' => '1 to render the actions as one button group with a dropdown, 0 as single buttons'],
                            'package' => ['type' => 'string', 'description' => 'the package of the actionset'],
                            'version' => ['type' => 'string', 'description' => 'the version of the actionset'],
                            'actions' => [
                                'type' => 'array',
                                'description' => 'the complete list of the actionset\'s actions; on an update every existing action not in this list is deleted',
                                'items' => [
                                    'type' => 'object',
                                    'properties' => [
                                        'id' => ['type' => 'string', 'format' => 'guid', 'description' => 'the id of the action, a new random GUID for a new action'],
                                        'action' => ['type' => 'string', 'description' => 'the action name, e.g. EDIT, DELETE or a custom one'],
                                        'component' => ['type' => 'string', 'description' => 'the name of the frontend action component, e.g. ObjectActionEditButton; it needs an entry in the object repository'],
                                        'sequence' => ['type' => 'number', 'description' => 'the position of the action, starting at 0'],
                                        'singlebutton' => ['type' => 'number', 'description' => '1 to show the action as its own button outside the dropdown, 0 otherwise'],
                                        'actionconfig' => ['type' => 'object', 'description' => 'the action\'s configuration as an object (not a JSON string), or {}'],
                                        'requiredmodelstate' => ['type' => 'string', 'description' => 'optional model state the action requires, e.g. editing'],
                                        'package' => ['type' => 'string', 'description' => 'the package of the action'],
                                        'version' => ['type' => 'string', 'description' => 'the version of the action'],
                                    ],
                                ],
                            ],
                        ],
                    ],
                ],
                'example' => '{"9c1452fe-6009-f75b-6e0f-de124ab0e86f": {"id": "9c1452fe-6009-f75b-6e0f-de124ab0e86f", "type": "global", "module": "Accounts", "name": "Account Header", "grouped": 1, "package": "core", "version": "2026.01.001", "actions": [{"id": "1d2c3b4a-5f6e-4d7c-8b9a-0f1e2d3c4b5a", "action": "EDIT", "component": "ObjectActionEditButton", "sequence": 0, "singlebutton": 1, "actionconfig": {}, "package": "core", "version": "2026.01.001"}]}}',
            ],
            'update' => [
                'in' => 'body',
                'description' => 'existing actionsets with the complete new list of their actions, keyed by the actionset id; each value must repeat the id',
                'type' => ValidationMiddleware::TYPE_COMPLEX,
                'schema' => [
                    'type' => 'object',
                    'additionalProperties' => [
                        'type' => 'object',
                        'properties' => [
                            'id' => ['type' => 'string', 'format' => 'guid', 'description' => 'the id of the actionset again, the same as its key; required on update'],
                            'type' => ['type' => 'string', 'enum' => ['global', 'custom'], 'description' => 'custom writes to sysuicustomactionsets/sysuicustomactionsetitems, global (default) to sysuiactionsets/sysuiactionsetitems'],
                            'module' => ['type' => 'string', 'description' => 'the module name in plural (e.g. Accounts) or * for an actionset usable in every module'],
                            'name' => ['type' => 'string', 'description' => 'the name of the actionset'],
                            'grouped' => ['type' => 'number', 'description' => '1 to render the actions as one button group with a dropdown, 0 as single buttons'],
                            'package' => ['type' => 'string', 'description' => 'the package of the actionset'],
                            'version' => ['type' => 'string', 'description' => 'the version of the actionset'],
                            'actions' => [
                                'type' => 'array',
                                'description' => 'the complete list of the actionset\'s actions; on an update every existing action not in this list is deleted',
                                'items' => [
                                    'type' => 'object',
                                    'properties' => [
                                        'id' => ['type' => 'string', 'format' => 'guid', 'description' => 'the id of the action, a new random GUID for a new action'],
                                        'action' => ['type' => 'string', 'description' => 'the action name, e.g. EDIT, DELETE or a custom one'],
                                        'component' => ['type' => 'string', 'description' => 'the name of the frontend action component, e.g. ObjectActionEditButton; it needs an entry in the object repository'],
                                        'sequence' => ['type' => 'number', 'description' => 'the position of the action, starting at 0'],
                                        'singlebutton' => ['type' => 'number', 'description' => '1 to show the action as its own button outside the dropdown, 0 otherwise'],
                                        'actionconfig' => ['type' => 'object', 'description' => 'the action\'s configuration as an object (not a JSON string), or {}'],
                                        'requiredmodelstate' => ['type' => 'string', 'description' => 'optional model state the action requires, e.g. editing'],
                                        'package' => ['type' => 'string', 'description' => 'the package of the action'],
                                        'version' => ['type' => 'string', 'description' => 'the version of the action'],
                                    ],
                                ],
                            ],
                        ],
                    ],
                ],
                'example' => '{"9c1452fe-6009-f75b-6e0f-de124ab0e86f": {"id": "9c1452fe-6009-f75b-6e0f-de124ab0e86f", "type": "global", "module": "Accounts", "name": "Account Header", "grouped": 1, "package": "core", "version": "2026.01.001", "actions": []}}',
            ]
        ]
    ],
    [
        'method' => 'delete',
        'route' => '/configuration/spiceui/core/actionsets',
        'class' => SpiceUIActionsetsController::class,
        'function' => 'deleteActionSets',
        'scope' => 'delete',
        'dictionaries' => ['{table}', 'sysuiactionsetitems', 'sysuicustomactionsetitems'],
        'mcpToolName' => 'delete_actionset',
        'description' => 'deletes an actionset together with all its actions, requires an admin user. table is sysuiactionsets for a global actionset or sysuicustomactionsets for a custom one. The deletions are recorded in the currently active change request. Returns true.',
        'options' => ['noAuth' => false, 'adminOnly' => true, 'validate' => true, 'excludeBodyValidation' => true],
        'parameters' => [
            'table' => [
                'in' => 'query',
                'description' => 'the table holding the actionset: sysuiactionsets (global) or sysuicustomactionsets (custom)',
                'type' => ValidationMiddleware::TYPE_ENUM,
                'options' => ['sysuiactionsets', 'sysuicustomactionsets'],
                'required' => true,
                'example' => 'sysuiactionsets',
            ],
            'id' => [
                'in' => 'query',
                'description' => 'the id of the actionset to delete',
                'type' => ValidationMiddleware::TYPE_GUID,
                'required' => true,
                'example' => '9c1452fe-6009-f75b-6e0f-de124ab0e86f'
            ]
        ]
    ],
    [
        'method' => 'get',
        'route' => '/configuration/spiceui/core/fieldsetalreadyexists',
        'class' => SystemUIController::class,
        'function' => 'SystemCheckForFieldSet',
        'scope' => 'read',
        'dictionaries' => ['sysuifieldsets', 'sysuicustomfieldsets'],
        'mcpToolName' => 'check_fieldset_exists',
        'description' => 'checks whether a fieldset with the given name already exists for a module: looks up sysuifieldsets (type global) or sysuicustomfieldsets (type custom) by module and name, module global meaning *. Returns the existing fieldset row (id, module, name, version, package) or false if there is none.',
        'options' => ['noAuth' => false, 'adminOnly' => true, 'validate' => true],
        'parameters' => [
            'module' => [
                'in' => 'query',
                'description' => 'the name of the module',
                'type' => ValidationMiddleware::TYPE_STRING,
                'example' => 'Accounts',
            ],
            'type' => [
                'in' => 'query',
                'description' => 'the type of configuration',
                'type' => ValidationMiddleware::TYPE_STRING,
                'example' => 'global',
            ],
            'name' => [
                'in' => 'query',
                'description' => 'the name of the fieldset',
                'type' => ValidationMiddleware::TYPE_STRING,
                'example' => 'Task ActivityTimeline Container',
            ],
        ]
    ],
    [
        'method' => 'get',
        'route' => '/configuration/spiceui/core/servicecategories',
        'class' => SystemUIController::class,
        'function' => 'SystemGetServiceCategory',
        'description' => 'gets the service category',
        'options' => ['noAuth' => false, 'adminOnly' => false, 'validate' => true],
        'parameters' => []
    ],
    [
        'method' => 'get',
        'route' => '/configuration/spiceui/core/servicecategories/tree',
        'class' => SystemUIController::class,
        'function' => 'SystemGetServiceTree',
        'description' => 'gets the service category tree',
        'options' => ['noAuth' => false, 'adminOnly' => false, 'validate' => true],
        'parameters' => []
    ],
    [
        'method' => 'post',
        'route' => '/configuration/spiceui/core/servicecategories/tree',
        'class' => SystemUIController::class,
        'function' => 'SystemGetServiceTreeBody',
        'description' => 'gets the service category tree with a parsed body',
        'options' => ['noAuth' => false, 'adminOnly' => true, 'validate' => true],
        'parameters' => [
            ValidationMiddleware::ANONYMOUS_ARRAY => [
                'in' => 'body',
                'description' => 'the tree categories',
                'type' => ValidationMiddleware::TYPE_COMPLEX,
                'example' => '',
            ],
        ]
    ],
    [
        'method' => 'get',
        'route' => '/configuration/spiceui/core/selecttree/trees',
        'class' => SystemUIController::class,
        'function' => 'SystemGetSelectTree',
        'description' => 'selects a tree without param',
        'options' => ['noAuth' => false, 'adminOnly' => false, 'validate' => true],
        'parameters' => []
    ],
    [
        'method' => 'get',
        'route' => '/configuration/spiceui/core/selecttree/list/{id}',
        'class' => SystemUIController::class,
        'function' => 'SystemGetSelectTreeListById',
        'description' => 'selects a tree list by id',
        'options' => ['noAuth' => false, 'adminOnly' => false,'validate' => true],
        'parameters' => [
            'id' => [
                'in' => 'path',
                'description' => 'the id of the tree',
                'type' => ValidationMiddleware::TYPE_GUID,
                'example' => '894562d5-d74b-4587-a10a-fabe7ec2f696',
            ],
        ]
    ],
    [
        'method' => 'get',
        'route' => '/configuration/spiceui/core/selecttree/tree/{id}',
        'class' => SystemUIController::class,
        'function' => 'SystemGetSelectTreeById',
        'description' => 'selects a tree by id',
        'options' => ['noAuth' => false, 'adminOnly' => false, 'validate' => true],
        'parameters' => [
            'id' => [
                'in' => 'path',
                'description' => 'the id of the tree',
                'type' => ValidationMiddleware::TYPE_GUID,
                'example' => '894562d5-d74b-4587-a10a-fabe7ec2f696',
            ],
        ]
    ],
    [
        'method' => 'post',
        'route' => '/configuration/spiceui/core/selecttree/tree',
        'class' => SystemUIController::class,
        'function' => 'SystemSetSelectTree',
        'description' => 'writes a tree in the database',
        'options' => ['noAuth' => false, 'adminOnly' => true, 'validate' => true, 'excludeBodyValidation' => true],
        'parameters' => [
            ValidationMiddleware::ANONYMOUS_ARRAY => [
                'in' => 'body',
                'description' => 'the tree categories',
                'type' => ValidationMiddleware::TYPE_COMPLEX,
                'example' => '',
            ],
        ]
    ],
    [
        'method' => 'post',
        'route' => '/configuration/spiceui/core/selecttree/newtree',
        'class' => SystemUIController::class,
        'function' => 'SystemSetTree',
        'description' => 'creates a new tree with from a parsed body',
        'options' => ['noAuth' => false, 'adminOnly' => true, 'validate' => true],
        'parameters' => [
            'id' => [
                'in' => 'body',
                'description' => 'the id of the tree',
                'type' => ValidationMiddleware::TYPE_GUID,
                'example' => '894562d5-d74b-4587-a10a-fabe7ec2f696',
            ],
            'name' => [
                'in' => 'body',
                'description' => 'the name of the tree',
                'type' => ValidationMiddleware::TYPE_STRING,
                'example' => 'My tree',
            ],
        ]
    ],
    [
        'method' => 'post',
        'route' => '/configuration/spiceui/core/modelvalidations',
        'class' => SystemUIController::class,
        'function' => 'SystemSetModelValidation',
        'description' => 'sets a model validation',
        'options' => ['noAuth' => false, 'adminOnly' => true, 'validate' => true],
        'parameters' => [
            'id' => [
                'in' => 'body',
                'description' => 'the id of the validation rule',
                'type' => ValidationMiddleware::TYPE_GUID,
                'example' => '894562d5-d74b-4587-a10a-fabe7ec2f696',
            ],
            'actions' => [
                'in' => 'body',
                'description' => 'the id of the validation rule',
                'type' => ValidationMiddleware::TYPE_COMPLEX,
                'example' => '[{}]',
            ],
            'active' => [
                'in' => 'body',
                'description' => 'tells if validation rule is active or not',
                'type' => ValidationMiddleware::TYPE_BOOL,
                'example' => '1',
            ],
            'conditions' => [
                'in' => 'body',
                'description' => 'the id of the validation rule',
                'type' => ValidationMiddleware::TYPE_COMPLEX,
                'example' => '[{}]',
            ],
            'deleted' => [
                'in' => 'body',
                'description' => 'the priority of the rule',
                'type' => ValidationMiddleware::TYPE_BOOL,
                'example' => '0',
            ],
            'isnewrecord' => [
                'in' => 'body',
                'description' => 'indicates if the validation rule is new',
                'type' => ValidationMiddleware::TYPE_BOOL,
                'example' => 'true',
            ],
            'logicoperator' => [
                'in' => 'body',
                'description' => 'operator and | or',
                'type' => ValidationMiddleware::TYPE_ENUM,
                'options' => ['and', 'or']
            ],
            'module' => [
                'in' => 'body',
                'description' => 'the name of the module',
                'type' => ValidationMiddleware::TYPE_STRING,
                'example' => 'Opportunities',
            ],
            'name' => [
                'in' => 'body',
                'description' => 'the name of the rule',
                'type' => ValidationMiddleware::TYPE_STRING,
                'example' => 'Set field readonly',
            ],
            'onevents' => [
                'in' => 'body',
                'description' => 'the name of the event to apply the rule',
                'type' => ValidationMiddleware::TYPE_STRING,
                'example' => 'all',
            ],
            'priority' => [
                'in' => 'body',
                'description' => 'the priority of the rule',
                'type' => ValidationMiddleware::TYPE_NUMERIC,
                'example' => '0',
            ]
        ]
    ],
    [
        'method' => 'delete',
        'route' => '/configuration/spiceui/core/modelvalidations/{id}',
        'class' => SystemUIController::class,
        'function' => 'SystemDeleteModelValidation',
        'description' => 'deletes a model validation',
        'options' => ['noAuth' => false, 'adminOnly' => true, 'validate' => true],
        'parameters' => [
            'id' => [
                'in' => 'path',
                'description' => 'the id of the validation rule',
                'type' => ValidationMiddleware::TYPE_GUID,
                'example' => '894562d5-d74b-4587-a10a-fabe7ec2f696',
            ]
        ]
    ],
];

/**
 * register the Extension
 */
RESTManager::getInstance()->registerExtension(
    'spiceui',
    '2.0',
    SpiceConfig::getInstance()->config['ui'],
    $routes
);
