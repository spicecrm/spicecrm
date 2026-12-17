<?php
/*********************************************************************************
 * This file is part of SpiceCRM. SpiceCRM is an enhancement of SugarCRM Community Edition
 * and is developed by SpiceCRM Flexco. All rights are (c) 2016 by SpiceCRM Flexco.
 * You can contact us at info@spicecrm.io
 *
 * SpiceCRM is free software: you can redistribute it and/or modify
 * it under the terms of the GNU General Public License as published by
 * the Free Software Foundation, either version 3 of the License, or
 * (at your option) any later version
 *
 * The interactive user interfaces in modified source and object code versions
 * of this program must display Appropriate Legal Notices, as required under
 * Section 5 of the GNU Affero General Public License version 3.
 *
 * In accordance with Section 7(b) of the GNU Affero General Public License version 3,
 * these Appropriate Legal Notices must retain the display of the "Powered by
 * SugarCRM" logo. If the display of the logo is not reasonably feasible for
 * technical reasons, the Appropriate Legal Notices must display the words
 * "Powered by SugarCRM".
 *
 * SpiceCRM is distributed in the hope that it will be useful,
 * but WITHOUT ANY WARRANTY; without even the implied warranty of
 * MERCHANTABILITY or FITNESS FOR A PARTICULAR PURPOSE.  See the
 * GNU General Public License for more details.
 * You should have received a copy of the GNU General Public License
 * along with this program.  If not, see <http://www.gnu.org/licenses/>.
 ********************************************************************************/

use SpiceCRM\includes\RESTManager;
use SpiceCRM\modules\Users\api\controllers\UsersController;
use SpiceCRM\modules\Users\api\controllers\ACLforPortalUserController;
use SpiceCRM\includes\Middleware\ValidationMiddleware;
use SpiceCRM\includes\SpiceSwagger\OpenApiResponse;

/**
 * get a Rest Manager Instance
 */
$RESTManager = RESTManager::getInstance();
$openAPI = new OpenApiResponse();

$routes = [
    [
        'method'      => 'post',
        'route'       => '/module/Users/{id}',
        'class'       => UsersController::class,
        'function'    => 'saveUser',
        'description' => '',
        'options'     => ['noAuth' => false, 'adminOnly' => false],
        'parameters' => [
            'email1' => [
                'in' => 'body',
                'description' => 'Force user to change the password on next login',
                'type' => ValidationMiddleware::TYPE_EMAIL,
                'required' => true,
            ],
            'id' => [
                'in' => 'path',
                'description' => '',
                'type' => ValidationMiddleware::TYPE_GUID,
                'required' => true,
            ],
            'userId' => [
                'in' => 'query',
                'description' => '',
                'type' => ValidationMiddleware::TYPE_GUID,
                'required' => true,
            ],
            'credentials' => [
                'in' => 'body',
                'description' => 'credentials for the user',
                'type' => ValidationMiddleware::TYPE_OBJECT,
                'properties' => [
                    'newPassword' => [
                        'description' => 'password for the user',
                        'type' => ValidationMiddleware::TYPE_STRING,
                    ],
                    'forceReset' => [
                        'description' => 'Force user to change the password on next login',
                        'type' => ValidationMiddleware::TYPE_BOOL,
                    ],
                    'sendBySystem' => [
                        'description' => 'Whether send the credentials to the user by the system',
                        'type' => ValidationMiddleware::TYPE_BOOL,
                    ],
                ]
            ],
        ]
    ],
    [
        'method'      => 'post',
        'route'       => '/module/Users/Employees/create',
        'class'       => UsersController::class,
        'function'    => 'generateEmployees',
        'description' => 'generates Employees for all users and links them',
        'options'     => ['noAuth' => false, 'adminOnly' => true, 'validate' => true ]
    ],
    [
        'method'      => 'post',
        'route'       => '/module/Users/{id}/create',
        'class'       => UsersController::class,
        'function'    => 'createUser',
        'description' => 'an all-in-one endpoint to create a user from a BEAN',
        'options'     => [],
        'parameters' => [
            'id' => [
                'in' => 'path',
                'description' => '',
                'type' => ValidationMiddleware::TYPE_GUID
            ]
        ]
    ],
    [
        'method'      => 'delete',
        'route'       => '/module/Users/{id}',
        'class'       => UsersController::class,
        'function'    => 'setUserInactive',
        'description' => '',
        'options'     => ['noAuth' => false, 'adminOnly' => false],
        'parameters' => [
            'id' => [
                'in' => 'path',
                'description' => '',
                'type' => ValidationMiddleware::TYPE_GUID
            ],
            'userId' => [
                'in' => 'query',
                'description' => '',
                'type' => ValidationMiddleware::TYPE_GUID,
                'required' => true,
            ],
        ]
    ],
    [
        'method'      => 'get',
        'route'       => '/module/Users/parentmodules',
        'class'       => UsersController::class,
        'function'    => 'getUsedParentModules',
        'description' => 'the distinct parent types of the active users the current user may list that have a parent, plus Users when there are such users without parent',
        'options'     => ['noAuth' => false, 'adminOnly' => false],
        'parameters'  => [],
        'responses'   => $openAPI->arrayAsJson('the module names, e.g. ["Employees", "Consumers", "Users"]', 'string')
    ],
    [
        'method'      => 'get',
        'route'       => '/module/Users/byparent/{parenttype}/{parentid}',
        'class'       => UsersController::class,
        'function'    => 'getUserByParent',
        'description' => '',
        'options'     => ['validate' => true],
        'parameters' => [
            'parenttype' => [
                'in' => 'path',
                'description' => 'the parent type',
                'type' => ValidationMiddleware::TYPE_MODULE,
                'required' => true,
            ],
            'parentid' => [
                'in' => 'path',
                'description' => 'the parent id',
                'type' => ValidationMiddleware::TYPE_GUID,
                'required' => true,
            ],
        ]
    ],
    [
        'method'      => 'get',
        'route'       => '/module/Users/{id}/deactivate',
        'class'       => UsersController::class,
        'function'    => 'getDeactivateUserStats',
        'description' => '',
        'options'     => ['noAuth' => false, 'adminOnly' => false],
        'parameters' => [
            'id' => [
                'in' => 'path',
                'description' => '',
                'type' => ValidationMiddleware::TYPE_GUID,
                'required' => true,
            ],
        ]
    ],
    [
        'method'      => 'post',
        'route'       => '/module/Users/{id}/deactivate',
        'class'       => UsersController::class,
        'function'    => 'deactivateUser',
        'description' => '',
        'options'     => ['noAuth' => false, 'adminOnly' => false],
        'parameters' => [
            'id' => [
                'in' => 'path',
                'description' => '',
                'type' => ValidationMiddleware::TYPE_GUID,
                'required' => true,
            ],
        ]
    ],
    [
        'method'      => 'post',
        'route'       => '/module/Users/{id}/activate',
        'class'       => UsersController::class,
        'function'    => 'activateUser',
        'description' => '',
        'options'     => ['noAuth' => false, 'adminOnly' => true],
        'parameters' => [
            'id' => [
                'in' => 'path',
                'description' => '',
                'type' => ValidationMiddleware::TYPE_GUID,
                'required' => true,
            ],
        ]
    ],
    [
        'method'      => 'post',
        'route'       => '/module/Users/{id}/roles',
        'class'       => UsersController::class,
        'function'    => 'setUserRoles',
        'description' => '',
        'options'     => ['noAuth' => false, 'adminOnly' => false],
        'parameters' => [
            'id' => [
                'in' => 'path',
                'description' => '',
                'type' => ValidationMiddleware::TYPE_GUID,
                'required' => true,
            ],
        ]
    ],
    [
        'method'      => 'post',
        'route'       => '/module/Users/ACLforPortalUsers/set',
        'class'       => ACLforPortalUserController::class,
        'function'    => 'setACLprofile',
        'description' => 'Script (to execute by Postman) to set an ACL profile for all portal users. The ACL profile ID has to be set in config.php or config DB table (acl/portal_user_profile).',
        'options'     => ['noAuth' => false, 'adminOnly' => true, 'validate' => true ],
        'parameters' => [
            'doIt' => [
                'in' => 'body',
                'description' => 'Ensures that the script won´t get startet unintended.',
                'type' => ValidationMiddleware::TYPE_BOOL,
                'required' => true
            ],
        ]
    ],
    [
        'method'      => 'post',
        'route'       => '/module/Users/session/admin',
        'class'       => UsersController::class,
        'function'    => 'switchSessionToAdmin',
        'description' => 'switch the session of an admin user from regular user to admin after re-authentication with the spice-reauth-password (base64) or spice-reauth-token header, responds 204 without body on success, 401 if the re-authentication failed and 403 if the user is not defined as admin',
        'options'     => ['noAuth' => false, 'adminOnly' => false, 'requireReAuth' => true],
        'parameters'  => [],
        'responses'   => $openAPI->empty('the session was switched to admin')
    ],
    [
        'method'      => 'delete',
        'route'       => '/module/Users/session/admin',
        'class'       => UsersController::class,
        'function'    => 'switchSessionToRegularUser',
        'description' => 'switch the session of an admin user back to regular user, responds 204 without body on success',
        'options'     => ['noAuth' => false, 'adminOnly' => false],
        'parameters'  => [],
        'responses'   => $openAPI->empty('the session was switched to regular user')
    ]
];

/**
 * register the Extension
 */
$RESTManager->registerExtension('users', '1.0', [], $routes);
