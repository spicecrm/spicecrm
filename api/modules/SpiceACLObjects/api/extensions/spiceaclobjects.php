<?php
/***** SPICE-HEADER-SPACEHOLDER *****/
use SpiceCRM\includes\RESTManager;
use SpiceCRM\modules\SpiceACLObjects\api\controllers\SpiceACLObjectsController;
use SpiceCRM\includes\Middleware\ValidationMiddleware;
use SpiceCRM\includes\SpiceSwagger\OpenApiResponse;

/**
 * get a Rest Manager Instance
 */
$RESTManager = RESTManager::getInstance();

/**
 * register the Extension
 */
$RESTManager->registerExtension('spiceaclobjects', '1.0');

$openAPI = new OpenApiResponse();


$routes = [
    [
        'method'      => 'get',
        'route'       => '/module/SpiceACLObjects/fieldhandlers',
        'class'       => SpiceACLObjectsController::class,
        'function'    => 'getFieldHandlerClasses',
        'description' => 'lists the system handler classes an acl object field value can use with the operator SYSHANDLER',
        'options'     => ['noAuth' => false, 'adminOnly' => true],
        'responses'   => $openAPI->json('the system handler classes found in the ACLObjectFieldHandlers directories of the modules')->object(
            $openAPI->propertyArrayOf('handlers', ValidationMiddleware::TYPE_STRING, ['description' => 'the fully qualified names of the classes implementing SpiceACLObjectFieldHandlerI, sorted'])
        )
    ],
    [
        'method'      => 'get',
        'route'       => '/module/SpiceACLObjects',
        'class'       => SpiceACLObjectsController::class,
        'function'    => 'getSpiceACLObjects',
        'description' => 'returns the ACL objects, all of them or those of a module or matching a search term, each mapped like a record with used_by_profile telling whether an existing profile uses it; an inactive object no profile uses can be deleted with the regular delete of the record',
        'options'     => ['noAuth' => false, 'adminOnly' => false, 'validate' => true],
        'parameters'  => [
            'moduleid' => [
                'in' => 'query',
                'type' => ValidationMiddleware::TYPE_GUID,
                'description' => 'id of the module',
                'example' => '3f3b8d46-fa1f-49de-8b29-e04e4a183c99',
                'required' => false
            ],
            'searchterm' => [
                'in' => 'query',
                'type' => ValidationMiddleware::TYPE_STRING,
                'description' => 'a search term',
                'example' => '',
                'required' => false
            ]
        ]
    ],
    [
        'method'      => 'post',
        'route'       => '/module/SpiceACLObjects/defaultobjects',
        'class'       => SpiceACLObjectsController::class,
        'function'    => 'createDefaultObjects',
        'description' => 'Create default ACL objects',
        'options'     => ['noAuth' => false, 'adminOnly' => true],
        'parameters'  => [
            'moduleid' => [
                'in' => 'body',
                'type' => ValidationMiddleware::TYPE_GUID,
                'description' => 'a module id',
                'example' => '3f3b8d46-fa1f-49de-8b29-e04e4a183c99',
                'required' => false
            ],
            'modulename' => [
                'in' => 'body',
                'type' => ValidationMiddleware::TYPE_STRING,
                'description' => 'a module name',
                'example' => 'Accounts',
                'required' => false
            ]
        ]
    ],
    [
        'method'      => 'get',
        'route'       => '/module/SpiceACLObjects/modules',
        'class'       => SpiceACLObjectsController::class,
        'function'    => 'getACLModules',
        'description' => 'get usage count of SpiceACLObjects for all modules under acl',
        'options'     => ['noAuth' => false, 'adminOnly' => false],
    ],
//    [
//        'method'      => 'delete',
//        'route'       => '/spiceaclobjects/authtypes/{id}',
//        'class'       => SpiceACLObjectsController::class,
//        'function'    => 'deleteAuthType',
//        'description' => 'Delete Auth Type',
//        'options'     => ['noAuth' => false, 'adminOnly' => false],
//    ],
    [
        'method'      => 'get',
        'route'       => '/module/SpiceACLObjects/modules/{moduleid}',
        'class'       => SpiceACLObjectsController::class,
        'function'    => 'getACLModule',
        'description' => 'get ACL module name, including fields and actions for specified module',
        'options'     => ['noAuth' => false, 'adminOnly' => false, 'validate' => true],
        'parameters'   => [
            'moduleid' => [
                'in' => 'path',
                'type' => ValidationMiddleware::TYPE_GUID,
                'description' => 'id of module which is under acl',
                'example' => '3f3b8d46-fa1f-49de-8b29-e04e4a183c99',
                'required' => true
            ]
        ]
    ],
    [
        'method'      => 'post',
        'route'       => '/module/SpiceACLObjects/modules/{moduleid}/fields/{fieldid}',
        'class'       => SpiceACLObjectsController::class,
        'function'    => 'addACLModuleField',
        'description' => 'Create  field entry for specified module',
        'options'     => ['noAuth' => false, 'adminOnly' => true],
        'parameters'   => [
            'moduleid' => [
                'in' => 'path',
                'type' => ValidationMiddleware::TYPE_GUID,
                'description' => 'id of ACL module',
                'example' => '3f3b8d46-fa1f-49de-8b29-e04e4a183c99',
                'required' => true
            ],
            'fieldid' => [
                'in' => 'path',
                'type' => ValidationMiddleware::TYPE_GUID,
                'description' => 'field id',
                'required' => true
            ]
        ]
    ],
    [
        'method'      => 'delete',
        'route'       => '/module/SpiceACLObjects/modules/{moduleid}/fields/{scope}/{fieldid}',
        'class'       => SpiceACLObjectsController::class,
        'function'    => 'deleteACLModuleField',
        'description' => 'Delete field entry for specified module; refused with 409 while an acl object that is not deleted uses the field',
        'options'     => ['noAuth' => false, 'adminOnly' => true],
        'parameters'   => [
            'moduleid' => [
                'in' => 'path',
                'type' => ValidationMiddleware::TYPE_GUID,
                'description' => 'id of ACL module',
                'example' => '3f3b8d46-fa1f-49de-8b29-e04e4a183c99',
                'required' => true
            ],
            'scope' => [
                'in' => 'path',
                'type' => ValidationMiddleware::TYPE_ENUM,
                'description' => 'the scope',
                'options' => ['c', 'g'],
                'required' => true
            ],
            'fieldid' => [
                'in' => 'path',
                'type' => ValidationMiddleware::TYPE_GUID,
                'description' => 'id of field',
                'example' => '37fdc731-3fa0-11eb-94d8-42010a9c008e',
                'required' => true
            ]
        ]
    ],
    [
        'method'      => 'get',
        'route'       => '/module/SpiceACLObjects/modules/{moduleid}/linkedaccesstypes',
        'class'       => SpiceACLObjectsController::class,
        'function'    => 'getACLModuleLinkedAccessTypes',
        'description' => 'returns the linked access types of a module under acl: links to a record the current user is represented by (user, employee, contact) that grant access to the linked records, each with its id, link, name, optional role field and role values and scope (g = global, c = custom)',
        'options'     => ['noAuth' => false, 'adminOnly' => false, 'validate' => true],
        'parameters'   => [
            'moduleid' => [
                'in' => 'path',
                'type' => ValidationMiddleware::TYPE_GUID,
                'description' => 'id of the module under acl (sysmodules or syscustommodules)',
                'example' => '3f3b8d46-fa1f-49de-8b29-e04e4a183c99',
                'required' => true
            ],
        ]
    ],
    [
        'method'      => 'post',
        'route'       => '/module/SpiceACLObjects/modules/{moduleid}/linkedaccesstypes/{linkid}',
        'class'       => SpiceACLObjectsController::class,
        'function'    => 'addACLModuleLinkedAccessType',
        'description' => 'adds a linked access type to a module under acl and returns the stored record; rejects a link that does not point at a module a user can be represented by, a role field that is not a field of the link table and a name that is not unique within the module',
        'options'     => ['noAuth' => false, 'adminOnly' => true],
        'parameters'   => [
            'moduleid' => [
                'in' => 'path',
                'type' => ValidationMiddleware::TYPE_GUID,
                'description' => 'id of the module under acl (sysmodules or syscustommodules)',
                'example' => '3f3b8d46-fa1f-49de-8b29-e04e4a183c99',
                'required' => true
            ],
            'linkid' => [
                'in' => 'path',
                'type' => ValidationMiddleware::TYPE_GUID,
                'description' => 'id of the new linked access type',
                'example' => '5b1f2d0e-6a4c-4b7e-9f1a-2c3d4e5f6a7b',
                'required' => true
            ],
            'scope' => [
                'in' => 'query',
                'type' => ValidationMiddleware::TYPE_ENUM,
                'description' => 'g stores the linked access type in the global configuration, c in the custom configuration',
                'options' => ['c', 'g'],
                'example' => 'c',
                'required' => true
            ],
            'linkname' => [
                'in' => 'query',
                'type' => ValidationMiddleware::TYPE_STRING,
                'description' => 'name of the link field of the module',
                'example' => 'participants_employees',
                'required' => true
            ],
            'linkedaccesstype' => [
                'in' => 'query',
                'type' => ValidationMiddleware::TYPE_STRING,
                'description' => 'name of the linked access type, also the field name in the _acl object of the fts index',
                'example' => 'participant',
                'required' => true
            ],
            'rolefield' => [
                'in' => 'query',
                'type' => ValidationMiddleware::TYPE_STRING,
                'description' => 'field of the link table that restricts the links that grant access',
                'example' => 'employee_role',
                'required' => false
            ],
            'rolevalues' => [
                'in' => 'query',
                'type' => ValidationMiddleware::TYPE_STRING,
                'description' => 'comma separated values of the role field that grant access',
                'example' => 'owner,member',
                'required' => false
            ],
            'package' => [
                'in' => 'query',
                'type' => ValidationMiddleware::TYPE_STRING,
                'description' => 'package of the configuration record',
                'example' => 'core',
                'required' => false
            ],
            'version' => [
                'in' => 'query',
                'type' => ValidationMiddleware::TYPE_STRING,
                'description' => 'version of the configuration record',
                'example' => '2026.03.001',
                'required' => false
            ]
        ]
    ],
    [
        'method'      => 'post',
        'route'       => '/module/SpiceACLObjects/modules/{moduleid}/references/{referenceid}',
        'class'       => SpiceACLObjectsController::class,
        'function'    => 'addACLModuleReference',
        'description' => 'adds an acl reference to a module under acl and returns the stored record, resolved to the referenced module (module, sysmodule_reference_id) and the field on the record holding its id (fieldname); an acl object of the module can then set conditions that are evaluated on the referenced record. Rejects a link that is not a many-to-one link storing the id on the record itself, a referenced module that is not under acl and a link the module already references',
        'options'     => ['noAuth' => false, 'adminOnly' => true],
        'parameters'   => [
            'moduleid' => [
                'in' => 'path',
                'type' => ValidationMiddleware::TYPE_GUID,
                'description' => 'id of the module under acl (sysmodules or syscustommodules)',
                'example' => '3f3b8d46-fa1f-49de-8b29-e04e4a183c99',
                'required' => true
            ],
            'referenceid' => [
                'in' => 'path',
                'type' => ValidationMiddleware::TYPE_GUID,
                'description' => 'id of the new acl reference',
                'example' => '7c2e4a1b-3d5f-4e6a-8b9c-0d1e2f3a4b5c',
                'required' => true
            ],
            'scope' => [
                'in' => 'query',
                'type' => ValidationMiddleware::TYPE_ENUM,
                'description' => 'g stores the acl reference in the global configuration, c in the custom configuration',
                'options' => ['c', 'g'],
                'example' => 'c',
                'required' => true
            ],
            'linkname' => [
                'in' => 'query',
                'type' => ValidationMiddleware::TYPE_STRING,
                'description' => 'name of the many-to-one link field of the module pointing at the referenced record',
                'example' => 'project',
                'required' => true
            ],
            'package' => [
                'in' => 'query',
                'type' => ValidationMiddleware::TYPE_STRING,
                'description' => 'package of the configuration record',
                'example' => 'core',
                'required' => false
            ],
            'version' => [
                'in' => 'query',
                'type' => ValidationMiddleware::TYPE_STRING,
                'description' => 'version of the configuration record',
                'example' => '2026.11.001',
                'required' => false
            ]
        ]
    ],
    [
        'method'      => 'delete',
        'route'       => '/module/SpiceACLObjects/modules/{moduleid}/references/{scope}/{referenceid}',
        'class'       => SpiceACLObjectsController::class,
        'function'    => 'deleteACLModuleReference',
        'description' => 'deletes an acl reference of a module under acl; refused with 409 while an acl object that is not deleted sets a condition on it, otherwise returns success true',
        'options'     => ['noAuth' => false, 'adminOnly' => true],
        'parameters'   => [
            'moduleid' => [
                'in' => 'path',
                'type' => ValidationMiddleware::TYPE_GUID,
                'description' => 'id of the module under acl (sysmodules or syscustommodules)',
                'example' => '3f3b8d46-fa1f-49de-8b29-e04e4a183c99',
                'required' => true
            ],
            'scope' => [
                'in' => 'path',
                'type' => ValidationMiddleware::TYPE_ENUM,
                'description' => 'the scope of the acl reference, g = global, c = custom',
                'options' => ['c', 'g'],
                'example' => 'c',
                'required' => true
            ],
            'referenceid' => [
                'in' => 'path',
                'type' => ValidationMiddleware::TYPE_GUID,
                'description' => 'id of the acl reference',
                'example' => '7c2e4a1b-3d5f-4e6a-8b9c-0d1e2f3a4b5c',
                'required' => true
            ]
        ]
    ],
    [
        'method'      => 'delete',
        'route'       => '/module/SpiceACLObjects/modules/{moduleid}/linkedaccesstypes/{scope}/{linkid}',
        'class'       => SpiceACLObjectsController::class,
        'function'    => 'deleteACLModuleLinkedAccessType',
        'description' => 'deletes a user access link of a module under acl; refused with 409 while an acl object that is not deleted uses it, otherwise returns success true',
        'options'     => ['noAuth' => false, 'adminOnly' => true],
        'parameters'   => [
            'moduleid' => [
                'in' => 'path',
                'type' => ValidationMiddleware::TYPE_GUID,
                'description' => 'id of the module under acl (sysmodules or syscustommodules)',
                'example' => '3f3b8d46-fa1f-49de-8b29-e04e4a183c99',
                'required' => true
            ],
            'scope' => [
                'in' => 'path',
                'type' => ValidationMiddleware::TYPE_ENUM,
                'description' => 'the scope of the linked access type, g = global, c = custom',
                'options' => ['c', 'g'],
                'example' => 'c',
                'required' => true
            ],
            'linkid' => [
                'in' => 'path',
                'type' => ValidationMiddleware::TYPE_GUID,
                'description' => 'id of the linked access type',
                'example' => '5b1f2d0e-6a4c-4b7e-9f1a-2c3d4e5f6a7b',
                'required' => true
            ]
        ]
    ],
    [
        'method'      => 'get',
        'route'       => '/module/SpiceACLObjects/modules/{moduleid}/actions',
        'class'       => SpiceACLObjectsController::class,
        'function'    => 'getACLModuleActions',
        'description' => 'Get Auth Type Action',
        'options'     => ['noAuth' => false, 'adminOnly' => false, 'validate' => true],
        'parameters'   => [
            'moduleid' => [
                'in' => 'path',
                'type' => ValidationMiddleware::TYPE_GUID,
                'description' => 'id of ACL module',
                'example' => '3f3b8d46-fa1f-49de-8b29-e04e4a183c99',
                'required' => true
            ],
        ]
    ],
    [
        'method'      => 'post',
        'route'       => '/module/SpiceACLObjects/modules/{moduleid}/actions/{actionid}',
        'class'       => SpiceACLObjectsController::class,
        'function'    => 'addACLModuleAction',
        'description' => 'Create ACL action for specified module',
        'options'     => ['noAuth' => false, 'adminOnly' => true],
        'parameters'   => [
            'moduleid' => [
                'in' => 'path',
                'type' => ValidationMiddleware::TYPE_GUID,
                'description' => 'id of ACL module',
                'example' => '3f3b8d46-fa1f-49de-8b29-e04e4a183c99',
                'required' => true
            ],
            'actionid' => [
                'in' => 'path',
                'type' => ValidationMiddleware::TYPE_STRING,
                'description' => 'action itself',
                'example' => 'edit',
                'required' => true
            ]
        ]
    ],
    [
        'method'      => 'delete',
        'route'       => '/module/SpiceACLObjects/modules/{moduleid}/actions/{scope}/{actionid}',
        'class'       => SpiceACLObjectsController::class,
        'function'    => 'deleteACLModuleAction',
        'description' => 'Delete action for specified module; refused with 409 while an acl object that is not deleted uses the action',
        'options'     => ['noAuth' => false, 'adminOnly' => true],
        'parameters'   => [
            'moduleid' => [
                'in' => 'path',
                'type' => ValidationMiddleware::TYPE_GUID,
                'description' => 'id of ACL Module',
                'example' => '3f3b8d46-fa1f-49de-8b29-e04e4a183c99',
                'required' => true
            ],
            'scope' => [
                'in' => 'path',
                'type' => ValidationMiddleware::TYPE_ENUM,
                'description' => 'the scope',
                'options' => ['c', 'g'],
                'required' => true
            ],
            'actionid' => [
                'in' => 'path',
                'type' => ValidationMiddleware::TYPE_GUID,
                'description' => 'id of ACL Module action',
                'example' => '37e9c102-3fa0-11eb-94d8-42010a9c008e',
                'required' => true
            ]
        ]
    ],
    [
        'method'      => 'post',
        'route'       => '/module/SpiceACLObjects/{id}/activation',
        'class'       => SpiceACLObjectsController::class,
        'function'    => 'activateObject',
        'description' => 'activate specified ACL Object',
        'options'     => ['noAuth' => false, 'adminOnly' => true],
        'parameters'   => [
            'id' => [
                'in' => 'path',
                'type' => ValidationMiddleware::TYPE_GUID,
                'description' => 'id for ACL Object',
                'example' => '19c16e85-d253-4015-9cf5-5e4fa12ada50',
                'required' => true
            ]
        ]
    ],
    [
        'method'      => 'delete',
        'route'       => '/module/SpiceACLObjects/{id}/activation',
        'class'       => SpiceACLObjectsController::class,
        'function'    => 'deactivateObject',
        'description' => 'deactivate specified ACL Object',
        'options'     => ['noAuth' => false, 'adminOnly' => true],
        'parameters'   => [
            'id' => [
                'in' => 'path',
                'type' => ValidationMiddleware::TYPE_GUID,
                'description' => 'id for ACL Object',
                'example' => '19c16e85-d253-4015-9cf5-5e4fa12ada50',
                'required' => true
            ]
        ]
    ],
];

$RESTManager->registerRoutes($routes);
