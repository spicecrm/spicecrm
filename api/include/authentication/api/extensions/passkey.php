<?php
/***** SPICE-HEADER-SPACEHOLDER *****/

use SpiceCRM\includes\authentication\api\PasskeyController;
use SpiceCRM\includes\Middleware\ValidationMiddleware;
use SpiceCRM\includes\RESTManager;
use SpiceCRM\includes\SpiceSwagger\OpenApiResponse;

/**
 * get a Rest Manager Instance
 */
$RESTManager = RESTManager::getInstance();
$openAPI = new OpenApiResponse();

$routes = [
    [
        'method' => 'post',
        'route' => '/authentication/passkey/getArgs',
        'class' => PasskeyController::class,
        'function' => 'getArgs',
        'description' => 'passkey get args',
        'options' => ['noAuth' => true, 'adminOnly' => false, 'validate' => false],
        'parameters' => [
            'state' => [
                'in' => 'query',
                'description' => 'This is the value passed on from the login page. It should contain the session ID',
                'type' => ValidationMiddleware::TYPE_STRING,
                'required' => false,
            ],
            'breakGlass' => [
                'in' => 'body',
                'description' => "also offer the system-wide secrets vault break glass credential as an allowed credential, for the secrets vault's own break-glass unlock ceremony - never set for a regular login or personal-account ceremony",
                'type' => ValidationMiddleware::TYPE_BOOL,
                'required' => false,
            ]
        ]
    ],
    [
        'method' => 'post',
        'route' => '/authentication/passkey/createArgs',
        'class' => PasskeyController::class,
        'function' => 'createArgs',
        'description' => 'passkey create args, re-authenticated with the spice-reauth-password (base64) and spice-reauth-code2fa or the spice-reauth-token header',
        'options' => ['adminOnly' => false, 'validate' => false, 'requireReAuth' => true, 'denyImpersonation' => true],
        'parameters' => [
            'state' => [
                'in' => 'query',
                'description' => 'This is the value passed on from the login page. It should contain the session ID',
                'type' => ValidationMiddleware::TYPE_STRING,
                'required' => false,
            ]
        ]
    ],
    [
        'method' => 'post',
        'route' => '/authentication/passkey/processCreate',
        'class' => PasskeyController::class,
        'function' => 'processCreate',
        'description' => 'passkey process create',
        'options' => ['adminOnly' => false, 'validate' => false, 'denyImpersonation' => true],
        'parameters' => [
            'state' => [
                'in' => 'query',
                'description' => 'This is the value passed on from the login page. It should contain the session ID',
                'type' => ValidationMiddleware::TYPE_STRING,
                'required' => false,
            ]
        ]
    ],
    [
        'method' => 'get',
        'route' => '/authentication/passkey/{userId}',
        'class' => PasskeyController::class,
        'function' => 'checkPasskey',
        'description' => 'check passkey for user',
        'options' => ['adminOnly' => false, 'validate' => false],
        'parameters' => [
            'state' => [
                'in' => 'query',
                'description' => 'This is the value passed on from the login page. It should contain the session ID',
                'type' => ValidationMiddleware::TYPE_STRING,
                'required' => false,
            ]
        ]
    ],
    [
        'method' => 'delete',
        'route' => '/authentication/passkey/{userId}',
        'class' => PasskeyController::class,
        'function' => 'removePasskey',
        'description' => 'delete every passkey of the user, re-authenticated with the spice-reauth-password (base64) and spice-reauth-code2fa or the spice-reauth-token header',
        'options' => ['adminOnly' => false, 'validate' => false, 'requireReAuth' => true, 'denyImpersonation' => true],
        'parameters' => [
            'state' => [
                'in' => 'query',
                'description' => 'This is the value passed on from the login page. It should contain the session ID',
                'type' => ValidationMiddleware::TYPE_STRING,
                'required' => false,
            ]
        ]
    ],
    [
        'method' => 'get',
        'route' => '/authentication/passkey/{userId}/list',
        'class' => PasskeyController::class,
        'function' => 'listPasskeys',
        'description' => 'list every passkey the user has registered, each with its authenticator metadata',
        'options' => ['adminOnly' => false, 'validate' => false],
        'parameters' => [
            'rpId' => [
                'in' => 'query',
                'description' => 'the relying party id the passkeys were registered against',
                'type' => ValidationMiddleware::TYPE_STRING,
                'required' => true,
            ]
        ]
    ],
    [
        'method' => 'delete',
        'route' => '/authentication/passkey/{userId}/{id}',
        'class' => PasskeyController::class,
        'function' => 'removePasskeyById',
        'description' => "delete one specific passkey by its own id, leaving the user's other passkeys intact, re-authenticated with the spice-reauth-password (base64) and spice-reauth-code2fa or the spice-reauth-token header",
        'options' => ['adminOnly' => false, 'validate' => false, 'requireReAuth' => true, 'denyImpersonation' => true],
        'parameters' => [
            'rpId' => [
                'in' => 'query',
                'description' => 'the relying party id the passkey was registered against',
                'type' => ValidationMiddleware::TYPE_STRING,
                'required' => true,
            ]
        ]
    ],
    [
        'method' => 'put',
        'route' => '/authentication/passkey/{userId}/{id}',
        'class' => PasskeyController::class,
        'function' => 'renamePasskey',
        'description' => "rename one of the user's passkeys",
        'options' => ['adminOnly' => false, 'validate' => false, 'denyImpersonation' => true],
        'parameters' => [
            'rpId' => [
                'in' => 'body',
                'description' => 'the relying party id the passkey was registered against',
                'type' => ValidationMiddleware::TYPE_STRING,
                'required' => true,
            ],
            'name' => [
                'in' => 'body',
                'description' => 'the new label for this passkey',
                'type' => ValidationMiddleware::TYPE_STRING,
                'required' => true,
            ]
        ]
    ],
    [
        'method' => 'post',
        'route' => '/authentication/passkey/encryptionpublickey',
        'class' => PasskeyController::class,
        'function' => 'setEncryptionPublicKey',
        'description' => "store the secrets-vault encryption public key derived from the current user's own passkey prf output",
        'options' => ['adminOnly' => false, 'validate' => false, 'denyImpersonation' => true],
        'parameters' => [
            'rpId' => [
                'in' => 'body',
                'type' => ValidationMiddleware::TYPE_STRING,
                'description' => 'the relying party id the passkey was registered against',
                'required' => true,
            ],
            'encryptionPublicKey' => [
                'in' => 'body',
                'type' => ValidationMiddleware::TYPE_STRING,
                'description' => 'base64-encoded ECDH public key, derived client-side from the passkey prf output',
                'required' => true,
            ],
        ],
        'responses' => $openAPI->empty('the public key was stored'),
    ],
    [
        'method' => 'get',
        'route' => '/authentication/passkey/{userId}/encryptionpublickey',
        'class' => PasskeyController::class,
        'function' => 'getEncryptionPublicKey',
        'description' => "get a user's secrets-vault encryption public key, used to wrap a DEK for them",
        'options' => ['adminOnly' => false, 'validate' => false],
        'parameters' => [
            'rpId' => [
                'in' => 'query',
                'description' => 'the relying party id the passkey was registered against',
                'type' => ValidationMiddleware::TYPE_STRING,
                'required' => true,
            ]
        ]
    ],
    [
        'method' => 'post',
        'route' => '/authentication/passkey/encryptionpublickeys',
        'class' => PasskeyController::class,
        'function' => 'getEncryptionPublicKeys',
        'description' => "get several users' secrets-vault encryption public keys in one request, used to wrap a DEK for multiple recipients",
        'options' => ['adminOnly' => false, 'validate' => false],
        'parameters' => [
            'userIds' => [
                'in' => 'body',
                'type' => ValidationMiddleware::TYPE_ARRAY,
                'subtype' => ValidationMiddleware::TYPE_GUID,
                'description' => 'the ids of the users whose public keys should be returned',
                'required' => true,
            ],
            'rpId' => [
                'in' => 'body',
                'type' => ValidationMiddleware::TYPE_STRING,
                'description' => 'the relying party id the passkeys were registered against',
                'required' => true,
            ],
        ],
        'responses' => $openAPI->mapAsJson('public keys keyed by user id; a user with no stored key is omitted', ValidationMiddleware::TYPE_STRING, 'base64-encoded ECDH public key'),
    ],
    [
        'method' => 'get',
        'route' => '/authentication/passkey/grantableuserids',
        'class' => PasskeyController::class,
        'function' => 'getGrantableUserIds',
        'description' => 'get the ids of every user eligible to be granted decrypt access to a secret',
        'options' => ['adminOnly' => false, 'validate' => false],
        'parameters' => [
            'rpId' => [
                'in' => 'query',
                'description' => 'the relying party id the passkey was registered against',
                'type' => ValidationMiddleware::TYPE_STRING,
                'required' => true,
            ]
        ],
        'responses' => $openAPI->arrayAsJson('ids of every user who has derived and stored a secrets-vault encryption public key', ValidationMiddleware::TYPE_GUID),
    ],
];


/**
 * register the Extension
 */
$RESTManager->registerExtension(
    'passkey',
    '1.0',
    [],
    $routes
);