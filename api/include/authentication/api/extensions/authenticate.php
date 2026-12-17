<?php
/***** SPICE-HEADER-SPACEHOLDER *****/

use SpiceCRM\includes\authentication\SpiceCRMAuthenticate\SpiceCRMPasswordUtils;
use SpiceCRM\includes\Middleware\ValidationMiddleware;
use SpiceCRM\includes\RESTManager;
use SpiceCRM\includes\SugarObjects\SpiceConfig;
use SpiceCRM\includes\authentication\api\controllers\AuthenticateController;

$RESTManager = RESTManager::getInstance();

$routes = [
    [
        'method' => 'post',
        'route' => '/authentication/passwordtoken/token/{token}',
        'class' => AuthenticateController::class,
        'function' => 'authResetPasswordByToken',
        'description' => '',
        'options' => ['noAuth' => true, 'adminOnly' => false, 'validate' => true],
        'parameters' => [
            'token' => [
                'in' => 'path',
                'description' => '',
                'type' => ValidationMiddleware::TYPE_STRING,
                'required' => true,
                'example' => 'iie94894hjf'
            ],
            'newPassword' => [
                'in' => 'body',
                'description' => '',
                'type' => ValidationMiddleware::TYPE_STRING,
                'required' => true,
                'example' => 'newP@$$word1!!'
            ],
        ]
    ],
    [
        'method' => 'get',
        'route' => '/authentication/passwordtoken/email/{emailAddress}',
        'class' => AuthenticateController::class,
        'function' => 'authSendTokenToUser',
        'description' => '',
        'options' => ['noAuth' => true, 'adminOnly' => false],
        'parameters' => [
            'emailAddress' => [
                'in' => 'path',
                'description' => '',
                'type' => ValidationMiddleware::TYPE_EMAIL,
                'required' => true,
                'example' => 'max.mustermann@twentyreasons.com'
            ],
        ],
    ],
    [
        'method' => 'post',
        'route' => '/authentication/changepassword',
        'class' => AuthenticateController::class,
        'function' => 'authChangePassword',
        'description' => 'change the password of the authenticated user re-authenticated with the spice-reauth-password (base64) and, if 2FA is required, the spice-reauth-code2fa header, responds true on success',
        'options' => ['noAuth' => false, 'adminOnly' => false, 'requireReAuth' => true, 'denyImpersonation' => true],
        'parameters' => [

            'newPassword' => [
                'in' => 'body',
                'description' => 'The new Password',
                'type' => 'string',
                'example' => 'newpassword',
                'required' => true
            ]
        ],
    ],
    [
        'method' => 'post',
        'route' => '/authentication/expiredpassword',
        'class' => AuthenticateController::class,
        'function' => 'authChangeExpiredPassword',
        'description' => 'change the expired or system generated password of a not logged in user after checking the old password and, if required, the 2FA code, responds true on success, 401 on invalid credentials and 403 with error code 4 if a 2FA code is required',
        'options' => ['noAuth' => true, 'adminOnly' => false],
        'parameters' => [
            'username' => [
                'in' => 'body',
                'description' => 'The Username',
                'type' => 'string',
                'example' => 'admin',
                'required' => true
            ],
            'password' => [
                'in' => 'body',
                'description' => 'The old Password',
                'type' => 'string',
                'example' => 'oldpassword',
                'required' => true
            ],
            'newPassword' => [
                'in' => 'body',
                'description' => 'The new Password',
                'type' => 'string',
                'example' => 'newpassword',
                'required' => true
            ],
            'code2fa' => [
                'in' => 'body',
                'description' => 'The 2FA code if 2FA is required for the user',
                'type' => 'string',
                'example' => '123456',
                'required' => false
            ]
        ],
    ],
    [
        'method' => 'post',
        'route' => '/module/Users/{id}/password/reset',
        'class' => AuthenticateController::class,
        'function' => 'authSetNewPassword',
        'description' => '',
        'options' => ['noAuth' => false, 'adminOnly' => false, 'denyImpersonation' => true],
        'parameters' => [
            'id' => [
                'in' => 'path',
                'description' => 'ID of the user',
                'type' => ValidationMiddleware::TYPE_GUID,
                'required' => true,
                'example' => '40109eab-ddc0-01fb-3a85-b3f3f87cfa1c'
            ],
            'newPassword' => [
                'in' => 'body',
                'description' => 'ID of the user',
                'type' => ValidationMiddleware::TYPE_STRING,
                'required' => true,
                'example' => 'newP@$$word1!!'
            ],
            'sendBySystem' => [
                'in' => 'body',
                'description' => 'Whether send the password to the user by the system',
                'type' => ValidationMiddleware::TYPE_BOOL,
                'required' => true,
                'example' => true
            ],
            'forceReset' => [
                'in' => 'body',
                'description' => 'Force user to change the password on next login',
                'type' => ValidationMiddleware::TYPE_BOOL,
                'required' => true,
                'example' => false
            ],
        ],
    ],
    [
        'method' => 'put',
        'route' => '/module/Users/{id}/externalauthonly',
        'class' => AuthenticateController::class,
        'function' => 'authSetExternalAuthOnly',
        'description' => '',
        'options' => ['adminOnly' => true],
        'parameters' => [
            'id' => [
                'in' => 'path',
                'description' => 'ID of the user',
                'type' => ValidationMiddleware::TYPE_GUID,
                'required' => true,
                'example' => '40109eab-ddc0-01fb-3a85-b3f3f87cfa1c'
            ]
        ]
    ],
    [
        'method' => 'delete',
        'route' => '/module/Users/{id}/externalauthonly',
        'class' => AuthenticateController::class,
        'function' => 'authDeleteExternalAuthOnly',
        'description' => '',
        'options' => ['adminOnly' => true],
        'parameters' => [
            'id' => [
                'in' => 'path',
                'description' => 'ID of the user',
                'type' => ValidationMiddleware::TYPE_GUID,
                'required' => true,
                'example' => '40109eab-ddc0-01fb-3a85-b3f3f87cfa1c'
            ]
        ]
    ],
    [
        'method' => 'put',
        'route' => '/module/Users/{id}/canimpersonate',
        'class' => AuthenticateController::class,
        'function' => 'authSetCanImpersonate',
        'description' => '',
        'options' => ['adminOnly' => true],
        'parameters' => [
            'id' => [
                'in' => 'path',
                'description' => 'ID of the user',
                'type' => ValidationMiddleware::TYPE_GUID,
                'required' => true,
                'example' => '40109eab-ddc0-01fb-3a85-b3f3f87cfa1c'
            ]
        ]
    ],
    [
        'method' => 'delete',
        'route' => '/module/Users/{id}/canimpersonate',
        'class' => AuthenticateController::class,
        'function' => 'authDeleteCanImpersonate',
        'description' => '',
        'options' => ['adminOnly' => true],
        'parameters' => [
            'id' => [
                'in' => 'path',
                'description' => 'ID of the user',
                'type' => ValidationMiddleware::TYPE_GUID,
                'required' => true,
                'example' => '40109eab-ddc0-01fb-3a85-b3f3f87cfa1c'
            ]
        ]
    ],
    [
        'method' => 'get',
        'route' => '/module/Users/preferencesformats',
        'class' => AuthenticateController::class,
        'function' => 'authGetFormat',
        'description' => '',
        'options' => ['noAuth' => false, 'adminOnly' => false],
        'parameters' => [

        ]
    ],
    [
        'method' => 'get',
        'route' => '/authentication/totp',
        'class' => AuthenticateController::class,
        'function' => 'checkTOTPActive',
        'description' => '',
        'options' => ['noAuth' => false, 'adminOnly' => false],
        'parameters' => [
            'onBehalfUserId' => [
                'in' => 'query',
                'description' => '',
                'type' => ValidationMiddleware::TYPE_GUID,
                'required' => false
            ]
        ]
    ],
    [
        'method' => 'delete',
        'route' => '/authentication/totp',
        'class' => AuthenticateController::class,
        'function' => 'deleteTOTPActive',
        'description' => '',
        'options' => ['noAuth' => false, 'adminOnly' => false, 'denyImpersonation' => true],
        'parameters' => [
            'onBehalfUserId' => [
                'in' => 'query',
                'description' => '',
                'type' => ValidationMiddleware::TYPE_GUID,
                'required' => false
            ]
        ]
    ],
    [
        'method' => 'post',
        'route' => '/authentication/totp/generate',
        'class' => AuthenticateController::class,
        'function' => 'generateTOTPSecret',
        'description' => '',
        'options' => ['noAuth' => true, 'adminOnly' => false, 'denyImpersonation' => true],
        'parameters' => [
            'onBehalfUserId' => [
                'in' => 'query',
                'description' => '',
                'type' => ValidationMiddleware::TYPE_GUID,
                'required' => false
            ]
        ]
    ],
    [
        'method' => 'put',
        'route' => '/authentication/totp/validate/{code}',
        'class' => AuthenticateController::class,
        'function' => 'validateTOTPCode',
        'description' => '',
        'options' => ['noAuth' => true, 'adminOnly' => false, 'denyImpersonation' => true],
        'parameters' => [
            'code' => [
                'in' => 'path',
                'description' => '',
                'type' => ValidationMiddleware::TYPE_STRING,
                'required' => true,
                'example' => 'iie94894hjf'
            ],
            'onBehalfUserId' => [
                'in' => 'query',
                'description' => '',
                'type' => ValidationMiddleware::TYPE_GUID,
                'required' => false
            ]
        ]
    ],
    [
        'method' => 'get',
        'route' => '/authentication/2fa/{method}',
        'class' => AuthenticateController::class,
        'function' => 'generate2FAToken',
        'description' => '',
        'options' => ['validate' => true],
        'parameters' => [
            'method' => [
                'in' => 'path',
                'description' => 'the 2FA Method requested',
                'type' => ValidationMiddleware::TYPE_ENUM,
                'options' => ['sms', 'email']
            ]
        ]
    ],
    [
        'method' => 'put',
        'route' => '/authentication/2fa/{method}/{code}',
        'class' => AuthenticateController::class,
        'function' => 'set2FAMethod',
        'description' => '',
        'options' => ['validate' => true, 'denyImpersonation' => true],
        'parameters' => [
            'method' => [
                'in' => 'path',
                'description' => 'the 2FA Method to b e set',
                'type' => ValidationMiddleware::TYPE_ENUM,
                'options' => ['sms', 'email']
            ],
            'code' => [
                'in' => 'path',
                'description' => 'code that was sent',
                'type' => ValidationMiddleware::TYPE_NUMERIC,
                'options' => ['sms', 'email']
            ]
        ]
    ],
    [
        'method' => 'delete',
        'route' => '/authentication/2fa/{method}/{code}',
        'class' => AuthenticateController::class,
        'function' => 'delete2FASettings',
        'description' => '',
        'options' => ['validate' => true, 'denyImpersonation' => true],
        'parameters' => [
            'code' => [
                'in' => 'path',
                'description' => 'code that was sent',
                'type' => ValidationMiddleware::TYPE_NUMERIC
            ],
            'method' => [
                'in' => 'path',
                'description' => '2fa method',
                'type' => ValidationMiddleware::TYPE_STRING
            ]
        ]
    ],
    [
        'method' => 'post',
        'route' => '/authentication/2fa/{method}/send',
        'class' => AuthenticateController::class,
        'function' => 'send2FACode',
        'description' => 'send 2fa code to user.',
        'options' => ['noAuth' => true, 'adminOnly' => false],
        'parameters' => [
            'method' => [
                'in' => 'path',
                'description' => 'Method options: sms, email',
                'type' => ValidationMiddleware::TYPE_STRING,
                'required' => true,
                'example' => 'sms'
            ]
        ]
    ],
    [
        'method' => 'post',
        'route' => '/authentication/2fa/{method}/validate/{code}',
        'class' => AuthenticateController::class,
        'function' => 'validate2FACode',
        'description' => 'validate 2fa code.',
        'options' => ['noAuth' => true, 'adminOnly' => false],
        'parameters' => [
            'method' => [
                'in' => 'path',
                'description' => 'Method options: sms, email',
                'type' => ValidationMiddleware::TYPE_STRING,
                'required' => true,
                'example' => 'sms'
            ],
            'code' => [
                'in' => 'path',
                'description' => 'the 2fa code sent to use by method',
                'type' => ValidationMiddleware::TYPE_STRING,
                'required' => true,
                'example' => '342234'
            ]
        ]
    ]
];

/**
 * Configuration settings for the application.
 *
 * @var array $config {
 *     Array of configuration settings.
 *
 * @type string $app_name The name of the application.
 * @type string $app_version The version of the application.
 * @type boolean $debug Whether to enable debug mode.
 * @type array $db_settings {
 *         Database connection settings.
 *
 * @type string $host The database host.
 * @type string $database The name of the database.
 * @type string $username The username for database authentication.
 * @type string $password The password for database authentication.
 *     }
 * @type array $email_settings {
 *         Email configuration settings.
 *
 * @type string $sender The email address of the sender.
 * @type string $smtp_host The SMTP host for sending emails.
 * @type int $smtp_port The SMTP port to use.
 * @type string $username The username for email authentication.
 * @type string $password The password for email authentication.
 *     }
 * }
 */
$config = SpiceConfig::getInstance()->config;

$RESTManager->registerExtension('userpassword', '2.0', [
    'oneupper' => (bool)$config['passwordsetting']['oneupper'],
    'onelower' => (bool)$config['passwordsetting']['onelower'],
    'onenumber' => (bool)$config['passwordsetting']['onenumber'],
    'onespecial' => (bool)$config['passwordsetting']['onespecial'],
    'minpwdlength' => $config['passwordsetting']['minpwdlength'],
    'regex' => '^' . SpiceCRMPasswordUtils::getPwdCheckRegex() . '$',
    'sendCredentialsEnabled' => !empty($config['passwordsetting']['send_password_channel']) && !empty($config['passwordsetting']['send_password_channel_mailbox_id']),
    'sendPasswordChannel' => $config['passwordsetting']['send_password_channel'],
    'sendUsernameChannel' => $config['passwordsetting']['send_username_channel'],
],
    $routes
);