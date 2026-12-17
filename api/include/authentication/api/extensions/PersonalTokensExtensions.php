<?php
/***** SPICE-HEADER-SPACEHOLDER *****/

use SpiceCRM\includes\authentication\api\controllers\PersonalTokensController;
use SpiceCRM\includes\Middleware\ValidationMiddleware;
use SpiceCRM\includes\RESTManager;

$restManager = RESTManager::getInstance();

$tokenProperties = [
    'id' => [
        'type' => ValidationMiddleware::TYPE_GUID,
        'description' => 'token id'
    ],
    'name' => [
        'type' => ValidationMiddleware::TYPE_STRING,
        'description' => 'name to recognize the token by'
    ],
    'created_by_id' => [
        'type' => ValidationMiddleware::TYPE_GUID,
        'description' => 'id of the user that created the token'
    ],
    'date_entered' => [
        'type' => ValidationMiddleware::TYPE_DATETIME,
        'description' => 'date the token was created'
    ],
    'expire_on' => [
        'type' => ValidationMiddleware::TYPE_DATETIME,
        'description' => 'date the token is valid until, empty if the token does not expire'
    ]
];

$routes = [
    [
        'method' => 'get',
        'route' => '/authentication/personaltokens',
        'class' => PersonalTokensController::class,
        'function' => 'getTokens',
        'description' => 'get the personal tokens of the current user, never including the token values',
        'options' => ['validate' => true, 'denyImpersonation' => true],
        'parameters' => [],
        'responses' => [
            '200' => [
                'description' => 'personal tokens of the current user',
                'schema' => [
                    'type' => 'array',
                    'subtype' => [
                        'type' => 'object',
                        'properties' => $tokenProperties
                    ]
                ]
            ]
        ]
    ],
    [
        'method' => 'post',
        'route' => '/authentication/personaltokens/{token_id}',
        'class' => PersonalTokensController::class,
        'function' => 'createToken',
        'description' => 'create a personal token for the current user, re-authenticated with the spice-reauth-password (base64) and spice-reauth-code2fa or the spice-reauth-token header. The token value is only returned by this response and has to be handed over to the api user that impersonates the user with it in the header x-on-behalf-of-personal-token',
        'options' => ['validate' => true, 'requireReAuth' => true, 'denyImpersonation' => true, 'maskResponseBody' => true],
        'parameters' => [
            'token_id' => [
                'in' => 'path',
                'description' => 'id of the new token',
                'type' => ValidationMiddleware::TYPE_GUID,
                'example' => '6a2b1f3c-0d4e-4c5a-9b7e-1f2a3b4c5d6e'
            ],
            'name' => [
                'in' => 'body',
                'description' => 'name to recognize the token by, 100 characters at most',
                'type' => ValidationMiddleware::TYPE_STRING,
                'required' => false,
                'example' => 'Claude Code'
            ],
            'expire_on' => [
                'in' => 'body',
                'description' => 'UTC date time the token is valid until, it must lie in the future, empty for a token that does not expire',
                'type' => ValidationMiddleware::TYPE_DATETIME,
                'required' => false,
                'example' => '2027-06-30 12:00:00'
            ]
        ],
        'responses' => [
            '200' => [
                'description' => 'the created token including its clear text value, which can not be retrieved again',
                'schema' => [
                    'type' => 'object',
                    'properties' => $tokenProperties + [
                        'value' => [
                            'type' => ValidationMiddleware::TYPE_STRING,
                            'description' => 'clear text token value, shown only once'
                        ]
                    ]
                ]
            ]
        ]
    ],
    [
        'method' => 'delete',
        'route' => '/authentication/personaltokens/{token_id}',
        'class' => PersonalTokensController::class,
        'function' => 'deleteToken',
        'description' => 'delete a personal token of the current user, api keys can not impersonate the user with it anymore',
        'options' => ['validate' => true, 'denyImpersonation' => true],
        'parameters' => [
            'token_id' => [
                'in' => 'path',
                'description' => 'id of the token to delete',
                'type' => ValidationMiddleware::TYPE_GUID,
                'example' => '6a2b1f3c-0d4e-4c5a-9b7e-1f2a3b4c5d6e'
            ]
        ],
        'responses' => [
            '204' => [
                'description' => 'Token was successfully deleted'
            ]
        ]
    ]
];

$restManager->registerExtension('personalTokens', '1.0', [], $routes);
