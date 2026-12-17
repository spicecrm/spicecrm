<?php
/***** SPICE-HEADER-SPACEHOLDER *****/

use SpiceCRM\includes\Middleware\ValidationMiddleware;
use SpiceCRM\includes\RESTManager;
use SpiceCRM\includes\SpiceSecrets\api\controllers\SecretsController;
use SpiceCRM\includes\SpiceSwagger\OpenApiResponse;

$RESTManager = RESTManager::getInstance();
$openAPI = new OpenApiResponse();

$routes = [
    [
        'method' => 'post',
        'route' => '/secrets/{secretId}/grants',
        'class' => SecretsController::class,
        'function' => 'addGrants',
        'description' => 'grant additional users decrypt access to an already-created secret',
        'options' => ['adminOnly' => false, 'validate' => false],
        'parameters' => [
            'secretId' => ['in' => 'path', 'type' => ValidationMiddleware::TYPE_GUID, 'description' => 'the secret id', 'example' => '91e35ad0-947a-11eb-ac92-00fffe0c4f07', 'required' => true],
            'grants' => [
                'in' => 'body',
                'type' => ValidationMiddleware::TYPE_ARRAY,
                'subtype' => ValidationMiddleware::TYPE_OBJECT,
                'description' => 'one entry per newly granted user, each already wrapped client-side: {userId, wrappedDek, dekIv, ephemeralPublicKey}',
                'required' => true,
            ],
        ],
        'responses' => $openAPI->beanAsJson('the secret, re-retrieved with its "users" relationship resolved so the caller can update its own copy without a separate fetch'),
    ],
    [
        'method' => 'get',
        'route' => '/secrets/{secretId}/reveal',
        'class' => SecretsController::class,
        'function' => 'reveal',
        'description' => 'get the ciphertext and the current users wrapped DEK for one secret, so it can be decrypted client-side',
        'options' => ['adminOnly' => false, 'validate' => false],
        'parameters' => [
            'secretId' => ['in' => 'path', 'type' => ValidationMiddleware::TYPE_GUID, 'description' => 'the secret id', 'example' => '91e35ad0-947a-11eb-ac92-00fffe0c4f07', 'required' => true],
            'breakGlass' => ['in' => 'query', 'type' => ValidationMiddleware::TYPE_BOOL, 'description' => 'when set, return this secret\'s break glass grant wrap instead of the caller\'s own personal grant - used when the caller\'s own passkey ceremony was performed with the break glass credential rather than their personal one', 'required' => false],
        ],
        'responses' => $openAPI->json('the ciphertext and the current user\'s wrapped DEK, so it can be decrypted client-side')->object(
            $openAPI->property('ciphertext', ValidationMiddleware::TYPE_STRING, 'eF/steUhelXbQ6suA8KUoxs6J2Lv8IoP', [], true),
            $openAPI->property('iv', ValidationMiddleware::TYPE_STRING, 'eaVWhFToBxPLInAX', [], true),
            $openAPI->property('wrappedDek', ValidationMiddleware::TYPE_STRING, '', [], true),
            $openAPI->property('dekIv', ValidationMiddleware::TYPE_STRING, '', [], true),
            $openAPI->property('ephemeralPublicKey', ValidationMiddleware::TYPE_STRING, '', [], true),
        ),
    ],
    [
        'method' => 'delete',
        'route' => '/secrets/{secretId}/grants/{userId}',
        'class' => SecretsController::class,
        'function' => 'removeGrant',
        'description' => "'revoke a user's decrypt grant on a secret'",
        'options' => ['adminOnly' => false, 'validate' => false],
        'parameters' => [
            'secretId' => ['in' => 'path', 'type' => ValidationMiddleware::TYPE_GUID, 'description' => 'the secret id', 'example' => '91e35ad0-947a-11eb-ac92-00fffe0c4f07', 'required' => true],
            'userId' => ['in' => 'path', 'type' => ValidationMiddleware::TYPE_GUID, 'description' => 'the user id whose grant should be revoked', 'example' => '91e35ad0-947a-11eb-ac92-00fffe0c4f07', 'required' => true],
        ],
        'responses' => $openAPI->beanAsJson('the secret, re-retrieved with its "users" relationship resolved so the caller can update its own copy without a separate fetch'),
    ],
    [
        'method' => 'get',
        'route' => '/secrets/breakglass/publickey',
        'class' => SecretsController::class,
        'function' => 'getBreakGlassPublicKey',
        'description' => "get the system-wide break glass recovery key's stored secrets-vault public key alone, so a newly created secret can silently wrap a grant for it - null if no break glass key is registered",
        'options' => ['adminOnly' => false, 'validate' => false],
        'parameters' => [],
    ],
    [
        'method' => 'get',
        'route' => '/secrets/grants/mine',
        'class' => SecretsController::class,
        'function' => 'hasGrants',
        'description' => 'check whether the current user holds any decrypt grant, so the frontend can warn before they delete their passkey',
        'options' => ['adminOnly' => false, 'validate' => false],
        'parameters' => [],
    ],
    [
        'method' => 'get',
        'route' => '/secrets/accessible',
        'class' => SecretsController::class,
        'function' => 'getAccessible',
        'description' => 'list the secrets the current user created or holds a decrypt grant for',
        'options' => ['adminOnly' => false, 'validate' => false],
        'parameters' => [],
        'responses' => $openAPI->arrayAsJson('the secrets the current user created or was granted decrypt access to, sorted by name, each mapped like a regular Secrets record (id, name, username, parent_type, parent_id, parent_name, created_by, created_by_user, ...) with its "users" relationship - the users holding a decrypt grant - resolved under users.beans; never with its ciphertext or wrapped DEKs', ValidationMiddleware::TYPE_OBJECT),
    ],
    [
        'method' => 'get',
        'route' => '/secrets/breakglass/hasgrants',
        'class' => SecretsController::class,
        'function' => 'hasBreakGlassGrants',
        'description' => 'check whether any secret currently carries a break glass grant, so the general settings screen can warn before removing the break glass key',
        'options' => ['adminOnly' => true, 'validate' => false],
        'parameters' => [],
    ],
];

$RESTManager->registerExtension(
    'secrets',
    '1.0',
    [],
    $routes
);
