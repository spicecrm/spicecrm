<?php
/***** SPICE-HEADER-SPACEHOLDER *****/

use SpiceCRM\includes\authentication\api\controllers\APIUserScopesController;
use SpiceCRM\includes\Middleware\ValidationMiddleware;
use SpiceCRM\includes\RESTManager;

$restManager = RESTManager::getInstance();

$routes = [
    [
        'method' => 'get',
        'route' => '/authentication/administration/scopes',
        'class' => APIUserScopesController::class,
        'function' => 'getAdministrationScopes',
        'description' => 'lists the ACL actions of the module Administration with their admin components (admin actions), the building blocks of the administration scopes Administration:<aclaction>:<adminaction>.<read|edit|delete>, Administration:<aclaction>:<adminaction>:*, Administration:<aclaction>:* and Administration:*; names are lowercase with spaces replaced by underscores',
        'options' => ['adminOnly' => true, 'validate' => true],
        'responses' => [
            '200' => [
                'description' => 'the ACL actions with their admin actions',
                'schema' => [
                    'type' => 'array',
                    'subtype' => [
                        'type' => 'object',
                        'properties' => [
                            'name' => ['type' => ValidationMiddleware::TYPE_STRING, 'description' => 'normalized ACL action, e.g. configurationbasic'],
                            'label' => ['type' => ValidationMiddleware::TYPE_STRING, 'description' => 'the ACL action as defined'],
                            'adminActions' => ['type' => 'array', 'description' => 'the admin components of the ACL action: name (normalized admin action, e.g. domain_manager), label (label key of the admin component), component and dictionaries (the tables it edits)'],
                        ]
                    ]
                ]
            ]
        ]
    ],
    [
        'method' => 'get',
        'route' => '/authentication/scopes/{user_id}',
        'class' => APIUserScopesController::class,
        'function' => 'getUserScopes',
        'description' => 'get the api_user_scopes granted to a user; requires view ACL on Users',
        'options' => ['validate' => true],
        'parameters' => [
            'user_id' => [
                'in' => 'path',
                'description' => 'user id',
                'type' => ValidationMiddleware::TYPE_GUID
            ]
        ],
        'responses' => [
            '200' => [
                'description' => 'granted scopes list',
                'schema' => [
                    'type' => 'array',
                    'subtype' => [
                        'type' => 'object',
                        'properties' => [
                            'id' => [
                                'type' => ValidationMiddleware::TYPE_GUID,
                                'description' => 'scope row id'
                            ],
                            'user_scope' => [
                                'type' => ValidationMiddleware::TYPE_STRING,
                                'description' => 'the granted scope, "extension.property", "extension.*" or an administration scope like "Administration:configurationbasic:status_networks:*"'
                            ]
                        ]
                    ]
                ]
            ]
        ]
    ],
    [
        'method' => 'post',
        'route' => '/authentication/scopes/{user_id}',
        'class' => APIUserScopesController::class,
        'function' => 'addScope',
        'description' => 'grant one or more scopes to a user; requires edit ACL on Users',
        'options' => ['validate' => true, 'denyImpersonation' => true],
        'parameters' => [
            'user_id' => [
                'in' => 'path',
                'description' => 'user id',
                'type' => ValidationMiddleware::TYPE_GUID
            ],
            'user_scopes' => [
                'in' => 'body',
                'description' => 'the scopes to grant, each "extension.property", "extension.*" or an administration scope: "Administration:*", "Administration:<aclaction>:*", "Administration:<aclaction>:<adminaction>:*" or "Administration:<aclaction>:<adminaction>.<read|edit|delete>" (stored lowercase with underscores)',
                'type' => ValidationMiddleware::TYPE_ARRAY,
                'subtype' => ValidationMiddleware::TYPE_STRING,
                'required' => true
            ]
        ],
        'responses' => [
            '200' => [
                'description' => 'the created scope rows',
                'schema' => [
                    'type' => 'array',
                    'subtype' => [
                        'type' => 'object',
                        'properties' => [
                            'id' => [
                                'type' => ValidationMiddleware::TYPE_GUID,
                                'description' => 'scope row id'
                            ],
                            'user_id' => [
                                'type' => ValidationMiddleware::TYPE_GUID,
                                'description' => 'user id'
                            ],
                            'user_scope' => [
                                'type' => ValidationMiddleware::TYPE_STRING,
                                'description' => 'the granted scope'
                            ]
                        ]
                    ]
                ]
            ]
        ]
    ],
    [
        'method' => 'delete',
        'route' => '/authentication/scopes/{user_id}',
        'class' => APIUserScopesController::class,
        'function' => 'deleteScopes',
        'description' => 'revoke one or more granted scopes from a user in a single call; requires edit ACL on Users',
        'options' => ['validate' => true, 'denyImpersonation' => true],
        'parameters' => [
            'user_id' => [
                'in' => 'path',
                'description' => 'user id',
                'type' => ValidationMiddleware::TYPE_GUID
            ],
            'ids' => [
                'in' => 'query',
                'description' => 'JSON-encoded array of scope row ids to revoke',
                'type' => ValidationMiddleware::TYPE_ARRAY,
                'subtype' => ValidationMiddleware::TYPE_GUID,
                'required' => true
            ]
        ],
        'responses' => [
            '204' => [
                'description' => 'scopes were successfully revoked'
            ]
        ]
    ]
];

$restManager->registerExtension('api_user_scopes', '1.0', [], $routes);
