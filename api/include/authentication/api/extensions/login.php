<?php
/***** SPICE-HEADER-SPACEHOLDER *****/

use SpiceCRM\includes\authentication\SpiceCRMAuthenticate\SpiceCRM2FAUtils;
use SpiceCRM\includes\RESTManager;
use SpiceCRM\modules\Users\api\controllers\UsersController;
use SpiceCRM\includes\authentication\api\controllers\LoginController;
use SpiceCRM\includes\Middleware\ValidationMiddleware;
use SpiceCRM\includes\SugarObjects\SpiceConfig;

/**
 * get a Rest Manager Instance
 */
$RESTManager = RESTManager::getInstance();

$routes = [
    [
        'method'      => 'post',
        'route'       => '/authentication/login',
        'class'       => LoginController::class,
        'function'    => 'getCurrentUserData',
        'description' => '',
        'options'     => ['noAuth' => false, 'adminOnly' => false],
        'parameters'  => []
    ],
    [
        'method'      => 'get',
        'route'       => '/authentication/login',
        'class'       => LoginController::class,
        'function'    => 'getCurrentUserData',
        'description' => '',
        'options'     => ['noAuth' => false, 'adminOnly' => false],
        'parameters'  => [
            'impersonationuser'       => [
                'in'          => 'query',
                'description' => 'the user that is requesting the login impersonated as an other user',
                'type'        => ValidationMiddleware::TYPE_STRING
            ]
        ]
    ],
    [
        'method'      => 'delete',
        'route'       => '/authentication/login',
        'class'       => LoginController::class,
        'function'    => 'loginDelete',
        'description' => '',
        'options'     => ['noAuth' => false, 'adminOnly' => false],
        'parameters'  => []
    ],
    [
        'method'      => 'post',
        'route'       => '/authentication/login/impersonate/{id}',
        'class'       => LoginController::class,
        'function'    => 'impersonateUser',
        'description' => 'Closes the session of the current user and opens a new session as the given user. Requires the system impersonation to be enabled and the current user to be allowed to impersonate, the current session must not be impersonated itself.',
        'options'     => ['noAuth' => false, 'adminOnly' => false],
        'parameters'  => [
            'id' => [
                'in'          => 'path',
                'description' => 'ID of the user to be impersonated',
                'type'        => ValidationMiddleware::TYPE_GUID,
                'required'    => true,
                'example'     => '40109eab-ddc0-01fb-3a85-b3f3f87cfa1c'
            ]
        ],
        'responses'   => [
            '200' => [
                'description' => 'The login data of the new session of the impersonated user, the id is the token of the new session. The session used for the request is closed.'
            ],
            '403' => [
                'description' => 'Impersonation is not enabled, the current user is not allowed to impersonate or the given user can not be impersonated'
            ]
        ]
    ]
];

/**
 * build the 2fa settings
 */
$config = SpiceCRM2FAUtils::get2FAConfig();
$loginConfig = [
    'twofactor' => [
        'sms' => !empty($config->sms_mailbox_id),
        'email' => !empty($config->email_mailbox_id),
        'onlogin' => [
            'enforced' => $config->require_on ?: '',
            'method' => $config->method,
            'trustenabled' => $config->trust_device_days > 0
        ]
    ],
    'impersonation_enabled' => (bool) SpiceConfig::getInstance()->get('system.impersonation_enabled')
];

/**
 * register the Extension
 */
$RESTManager->registerExtension('login', '1.0', $loginConfig, $routes);
