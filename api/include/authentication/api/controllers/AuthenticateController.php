<?php
/***** SPICE-HEADER-SPACEHOLDER *****/

namespace SpiceCRM\includes\authentication\api\controllers;

use Psr\Http\Message\ServerRequestInterface as Request;
use SpiceCRM\includes\authentication\AuthenticationController;
use SpiceCRM\includes\authentication\SpiceCRMAuthenticate\SpiceCRM2FAUtils;
use SpiceCRM\includes\authentication\SpiceCRMAuthenticate\SpiceCRMAuthenticate;
use SpiceCRM\includes\authentication\SpiceCRMAuthenticate\SpiceCRMPasswordUtils;
use SpiceCRM\includes\authentication\TOTPAuthentication\TOTPAuthentication;
use SpiceCRM\includes\ErrorHandlers\BadRequestException;
use SpiceCRM\includes\ErrorHandlers\Exception;
use SpiceCRM\includes\ErrorHandlers\ForbiddenException;
use SpiceCRM\includes\ErrorHandlers\NotFoundException;
use SpiceCRM\includes\ErrorHandlers\SessionExpiredException;
use SpiceCRM\includes\ErrorHandlers\UnauthorizedException;
use SpiceCRM\includes\SpiceBeans\BeanFactory;
use SpiceCRM\includes\SpiceDictionary\database\DBManagerFactory;
use SpiceCRM\includes\SpiceSlim\SpiceResponse as Response;
use SpiceCRM\includes\SugarObjects\SpiceConfig;
use SpiceCRM\includes\utils\SpiceUtils;
use SpiceCRM\modules\SpiceACL\SpiceACL;
use SpiceCRM\modules\SystemTenants\SystemTenant;
use SpiceCRM\modules\Users\User;


class AuthenticateController
{
    /**
     * reset password by token
     * @param Request $req
     * @param Response $res
     * @param array $args
     * @return Response
     * @throws ForbiddenException
     */
    public function authResetPasswordByToken(Request $req, Response $res, array $args): Response
    {
        $parsedBody = $req->getParsedBody();
        $userAuthenticationController = new SpiceCRMPasswordUtils();
        $userAuthenticationController->resetPasswordByToken($args['token'], $parsedBody['newPassword']);
        return $res->withJson($res);

    }

    /**
     * send password token to user
     * @param Request $req
     * @param Response $res
     * @param array $args
     * @return Response
     * @throws Exception
     */
    public function authSendTokenToUser(Request $req, Response $res, array $args): Response
    {
        $sugarAuthenticationObj = new SpiceCRMPasswordUtils();
        try {
            $sugarAuthenticationObj->sendTokenToUser($args['emailAddress']);
        } catch (Exception $exception) {
            throw new Exception();
            //catch error of sending token in order to hide success of action
        }
        return $res->withJson($res);
    }

    /**
     * change the password of the user re-authenticated (including 2FA) by the RequireReAuthenticationMiddleware
     * @param Request $req
     * @param Response $res
     * @param array $args
     * @return Response
     * @throws Exception
     * @throws UnauthorizedException | \Exception | ForbiddenException
     */
    public function authChangePassword(Request $req, Response $res, array $args): Response
    {
        AuthenticationController::getInstance()->changeCurrentUserPassword($req->getParsedBody()['newPassword']);

        return $res->withJson(true);
    }

    /**
     * change the expired or system generated password of a not logged in user after checking the old password and 2FA
     * @param Request $req
     * @param Response $res
     * @param array $args
     * @return Response
     * @throws UnauthorizedException | ForbiddenException | Exception | \Exception
     */
    public function authChangeExpiredPassword(Request $req, Response $res, array $args): Response
    {
        $parsedBody = $req->getParsedBody();
        $authController = AuthenticationController::getInstance();

        $authController->authenticateForPasswordChange([
            'username' => $parsedBody['username'],
            'password' => $parsedBody['password'],
            'code2fa' => $parsedBody['code2fa'] ?? null,
        ]);
        $authController->changeCurrentUserPassword($parsedBody['newPassword']);

        return $res->withJson(true);
    }

    /**
     * set new user password
     * @param Request $req
     * @param Response $res
     * @param array $args
     * @return Response
     * @throws ForbiddenException
     * @throws UnauthorizedException
     * @throws \Exception
     */
    public function authSetNewPassword(Request $req, Response $res, array $args): Response
    {
        $parsedBody = $req->getParsedBody();

        /** @var User $userObj */
        $userObj = BeanFactory::getBean("Users", $args['id']);

        if (!$userObj) {
            throw new UnauthorizedException("No User with id " . $args['id']);
        }

        if ($userObj->external_auth_only == 1) {
            throw new UnauthorizedException("Password Reset due to external_auth_only unavailable");
        }

        self::checkCanSetPassword();

        $sugarAuthenticationObj = AuthenticationController::getInstance()->getPasswordUtilsInstance();
        $sugarAuthenticationObj->setNewPassword($userObj, $parsedBody['newPassword'], $parsedBody['sendBySystem'], $parsedBody['forceReset']);

        return $res->withJson(['success' => true]);
    }

    /**
     * check if the current user can set a new password for other users
     * @return void
     * @throws ForbiddenException
     */
    public static function checkCanSetPassword(): void
    {
        $current_user = AuthenticationController::getInstance()->getCurrentUser();
        $editEnabled = false;

        if (SpiceConfig::getInstance()->config['acl']['controller'] && !preg_match('/SpiceACL/', SpiceConfig::getInstance()->config['acl']['controller'])) {
            if ($current_user->is_admin) {
                $editEnabled = true;
            }
        } else {
            if (SpiceACL::getInstance()->checkAccess('Users', 'create')) {
                $editEnabled = true;
            }
        }

        if (!$editEnabled) throw (new ForbiddenException('No administration privileges.'))->setErrorCode('notAdmin');
    }

    /**
     * marks the user as external auth only
     *
     * @param Request $req
     * @param Response $res
     * @param array $args
     * @return Response
     */
    public function authSetExternalAuthOnly(Request $req, Response $res, array $args): Response
    {
        $seed = BeanFactory::getBean('Users', $args['id']);
        if(!$seed){
            throw new NotFoundException("User not found");
        }

        if($seed->external_auth_only){
            throw new BadRequestException("User already has external only flag set");
        }

        $seed->external_auth_only = 1;
        $seed->save();

        return $res->withJson(['success' => true]);
    }

    /**
     * marks the user as external auth only
     *
     * @param Request $req
     * @param Response $res
     * @param array $args
     * @return Response
     */
    public function authDeleteExternalAuthOnly(Request $req, Response $res, array $args): Response
    {
        $seed = BeanFactory::getBean('Users', $args['id']);
        if(!$seed){
            throw new NotFoundException("User not found");
        }

        if(!$seed->external_auth_only){
            throw new BadRequestException("User already has external only flag not set");
        }

        $seed->external_auth_only = 0;
        $seed->save();

        return $res->withJson(['success' => true]);
    }

    /**
     * marks the user as allowed to impersonate other users
     *
     * @param Request $req
     * @param Response $res
     * @param array $args
     * @return Response
     */
    public function authSetCanImpersonate(Request $req, Response $res, array $args): Response
    {
        $seed = BeanFactory::getBean('Users', $args['id']);
        if(!$seed){
            throw new NotFoundException("User not found");
        }

        if($seed->can_impersonate){
            throw new BadRequestException("User already has can impersonate flag set");
        }

        $seed->can_impersonate = 1;
        $seed->save();

        return $res->withJson(['success' => true]);
    }

    /**
     * marks the user as not allowed to impersonate other users
     *
     * @param Request $req
     * @param Response $res
     * @param array $args
     * @return Response
     */
    public function authDeleteCanImpersonate(Request $req, Response $res, array $args): Response
    {
        $seed = BeanFactory::getBean('Users', $args['id']);
        if(!$seed){
            throw new NotFoundException("User not found");
        }

        if(!$seed->can_impersonate){
            throw new BadRequestException("User already has can impersonate flag not set");
        }

        $seed->can_impersonate = 0;
        $seed->save();

        return $res->withJson(['success' => true]);
    }

    public function authGetFormat(Request $req, Response $res, array $args): Response
    {
        return $res->withJson([
            'dateFormats' => SpiceConfig::getInstance()->config['date_formats'],
            'nameFormats' => array_values(@SpiceConfig::getInstance()->config['name_formats']),
            'timeFormats' => SpiceConfig::getInstance()->config['time_formats']
        ]);
    }


    /**
     * generates one time Password Secret
     * @param Request $req
     * @param Response $res
     * @param array $args
     * @return Response
     * @throws BadRequestException
     * @throws SessionExpiredException
     * @throws UnauthorizedException
     * @throws \Com\Tecnick\Color\Exception
     */
    public function generateTOTPSecret( Request $req, Response $res, array $args): Response
    {
        $db = DBManagerFactory::getInstance();
        $forUser = $this->get2FAUserObject($req);

        $secret = TOTPAuthentication::generateSecret();

        // delete all old not confirmed records
        $db->query("UPDATE users_totp SET deleted = 1 WHERE user_id='{$forUser->id}'AND auth_status='C' AND deleted = 0");

        // generate a new pending record
        $id = SpiceUtils::createGuid();
        $db->query("INSERT INTO users_totp (id, user_id, user_secret, date_generated,auth_status, deleted) VALUES('{$id}', '{$forUser->id}', '{$secret}', {$db->now()}, 'C', 0)");

        $hostname = str_replace(' ', '_', SpiceConfig::getInstance()->get('system.name'));

        return $res->withJson(['secret' => $secret, 'name' => "{$forUser->user_name}@{$hostname}"  , 'qrcode' => TOTPAuthentication::getQRCode($forUser->user_name, $hostname, $secret)]);
    }

    /**
     * validate the one time password code
     * @param Request $req
     * @param Response $res
     * @param array $args
     * @return Response
     * @throws NotFoundException
     * @throws SessionExpiredException
     * @throws UnauthorizedException
     * @throws \Exception
     */
    public function validateTOTPCode( Request $req, Response $res, array $args): Response
    {
        $db = DBManagerFactory::getInstance();
        $forUser = $this->get2FAUserObject($req);

        AuthenticationController::getInstance()->setCurrentUser($forUser);

        $this->checkCanManage2FA();

        $record = $db->fetchOne("SELECT * FROM users_totp WHERE user_id = '{$forUser->id}' AND auth_status = 'C' AND deleted = 0");

        if(!$record){
            throw new NotFoundException('no record to validate');
        }

        $validated = false;
        if(TOTPAuthentication::checkCode($record['user_secret'], $args['code'])){
            $db->query("UPDATE users_totp SET deleted=1 WHERE user_id='{$forUser->id}' AND auth_status='A'");
            $db->query("UPDATE users_totp SET auth_status='A' WHERE id='{$record['id']}'");

            // update the user
            $forUser->user_2fa_method = 'one_time_password';
            $forUser->save();

            $validated = true;
        }

        return $res->withJson(['validated' => $validated]);
    }

    /**
     * check if user can manage security settings
     * @return void
     * @throws ForbiddenException
     */
    private function checkCanManage2FA(): void
    {
        if (!AuthenticationController::getInstance()->isAdmin() && !AuthenticationController::getInstance()->getCanChangePassword()) {
            throw new ForbiddenException('User is not authorized to change security settings');
        }
    }

    /**
     * check if one time password is active (has a secret entry)
     * @param Request $req
     * @param Response $res
     * @param array $args
     * @return Response
     * @throws SessionExpiredException
     * @throws UnauthorizedException
     */
    public function checkTOTPActive( Request $req, Response $res, array $args): Response
    {
        $forUser = $this->get2FAUserObject($req);

        return $res->withJson(['active' => TOTPAuthentication::checkTOTPActive( $forUser->id )]);
    }

    /**
     * deletes an active one time password Code
     * @param Request $req
     * @param Response $res
     * @param array $args
     * @return mixed
     * @throws SessionExpiredException
     * @throws UnauthorizedException
     */
    public function deleteTOTPActive( Request $req, Response $res, array $args): Response
    {
        $forUser = $this->get2FAUserObject($req);

        return $res->withJson(['success' => TOTPAuthentication::deleteTOTP( $forUser->id )]);
    }

    /**
     * validate 2fa code for the given method
     * @param Request $req
     * @param Response $res
     * @param array $args
     * @return Response
     * @throws SessionExpiredException | UnauthorizedException|BadRequestException | \Exception
     */
    public function validate2FACode( Request $req, Response $res, array $args): Response
    {
        $forUser = $this->get2FAUserObject($req);
        $methods = array_column(SpiceCRM2FAUtils::getAvailableMethods($forUser), 'value');

        if (!in_array($args['method'], $methods)) {
            throw new BadRequestException('2FA method does not exist');
        }

        $valid = SpiceCRM2FAUtils::check2FACode($forUser, $args['method'], $args['code']);

        if ($valid) {
            $db = DBManagerFactory::getInstance();
            $db->updateQuery('users', ['id' => $forUser->id], ['user_2fa_method' => $args['method']]);
        }

        return $res->withJson(['success' => $valid]);
    }

    /**
     * send 2fa code to user by the given method
     * @param Request $req
     * @param Response $res
     * @param array $args
     * @return Response
     * @throws SessionExpiredException | UnauthorizedException
     */
    public function send2FACode( Request $req, Response $res, array $args): Response
    {
        $forUser = $this->get2FAUserObject($req);

        switch ($args['method']) {
            case 'sms':
                SpiceCRM2FAUtils::send2FACodeBySMS($forUser);
                break;
            case 'email':
                SpiceCRM2FAUtils::send2FACodeByEmail($forUser);
                break;
        }

        return $res->withJson(['success' => true]);
    }

    /**
     * get 2FA user object from request
     * @param Request $req
     * @return User
     * @throws UnauthorizedException
     * @throws SessionExpiredException
     */
    private function get2FAUserObject(Request $req): User
    {
        $queryParams = $req->getQueryParams();
        $currentUser = AuthenticationController::getInstance()->getCurrentUser();

        if ( isset( $queryParams['onBehalfUserId'] ) && $currentUser && $currentUser->isAdmin() ) {
            $forUser = BeanFactory::getBean('Users', $queryParams['onBehalfUserId'] );
        } else {
            $forUser = $currentUser;
        }

        if ( !$forUser ) {
            $body = $req->getParsedBody();
            if ( !empty( $body['username'] ) && !empty( $body['password'] )) {

                $userAuthenticateObj = new SpiceCRMAuthenticate();

                $authData = (object) [
                    'username' => $body['username'],
                    'password' => $body['password']
                ];

                $authResponse = $userAuthenticateObj->authenticate($authData, 'credentials');
                // load a User object
                $forUser = BeanFactory::getBean('Users');
                $forUser->retrieve_by_string_fields(['user_name' => $authResponse->username]);
            }
        }

        if (!$forUser) {
            throw new UnauthorizedException('This API is can only be accessed with an authenticated admin user or credentials');
        }

        return $forUser;
    }

    /**
     * generates a 2FA token and sends it out
     *
     * @param Request $req
     * @param Response $res
     * @param array $args
     * @return mixed
     * @throws ForbiddenException
     * @throws UnauthorizedException
     */
    public function generate2FAToken( Request $req, Response $res, array $args): Response
    {
        $this->checkCanManage2FA();

        $currentUser = AuthenticationController::getInstance()->getCurrentUser();

        switch ($args['method']){
            case 'sms':
                 SpiceCRM2FAUtils::send2FACodeBySMS($currentUser);
                break;
            case 'email':
                 SpiceCRM2FAUtils::send2FACodeByEmail($currentUser);
                break;
        }

        return $res->withJson(['success' => true]);
    }

    /**
     * sets a 2FA method
     *
     * @param Request $req
     * @param Response $res
     * @param array $args
     * @return Response
     */
    public function set2FAMethod( Request $req, Response $res, array $args): Response
    {
        $currentUser = AuthenticationController::getInstance()->getCurrentUser();

        $response = true;
        try {
            if (SpiceCRM2FAUtils::check2FACode($currentUser, $args['method'], $args['code'])) {
                $currentUser->user_2fa_method = $args['method'];
                $currentUser->save();
            }
        } catch (\Throwable $e){
            $response = false;
        }

        return $res->withJson(['success' => $response]);
    }

    /**
     * delete 2FA method
     *
     * @param Request $req
     * @param Response $res
     * @param array $args
     * @return mixed
     * @throws ForbiddenException
     */
    public function delete2FASettings( Request $req, Response $res, array $args): Response
    {
        $this->checkCanManage2FA();

        $currentUser = AuthenticationController::getInstance()->getCurrentUser();

        $response = true;
        try {
            if (SpiceCRM2FAUtils::check2FACode($currentUser, $args['method'], $args['code'])) {

                if($args['method'] == 'one_time_password'){
                    TOTPAuthentication::deleteTOTP($currentUser->id);
                }

                if ($args['method'] == $currentUser->user_2fa_method) {
                    $currentUser->user_2fa_method = '';
                    $currentUser->save();
                }
            }
        } catch (\Throwable $e){
            $response = false;
        }

        return $res->withJson(['success' => $response]);
    }
}
