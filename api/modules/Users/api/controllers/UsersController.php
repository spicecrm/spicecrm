<?php

namespace SpiceCRM\modules\Users\api\controllers;

use Psr\Http\Message\ServerRequestInterface as Request;
use SpiceCRM\includes\authentication\api\controllers\AuthenticateController;
use SpiceCRM\includes\authentication\AuthenticationController;
use SpiceCRM\includes\authentication\SpiceCRMAuthenticate\SpiceCRMPasswordUtils;
use SpiceCRM\includes\ErrorHandlers\BadRequestException;
use SpiceCRM\includes\ErrorHandlers\Exception;
use SpiceCRM\includes\ErrorHandlers\ForbiddenException;
use SpiceCRM\includes\ErrorHandlers\NotFoundException;
use SpiceCRM\includes\SpiceBeans\api\handlers\SpiceBeanHandler;
use SpiceCRM\includes\SpiceBeans\BeanFactory;
use SpiceCRM\includes\SpiceDictionary\database\DBManagerFactory;
use SpiceCRM\includes\SpiceSlim\SpiceResponse as Response;
use SpiceCRM\includes\SpiceTemplateCompiler\System;
use SpiceCRM\includes\SpiceUI\api\controllers\SpiceUIModulesController;
use SpiceCRM\includes\SugarObjects\SpiceConfig;
use SpiceCRM\includes\SysModuleFilters\SysModuleFilters;
use SpiceCRM\includes\TimeDate;
use SpiceCRM\includes\utils\SpiceUtils;
use SpiceCRM\modules\SpiceACL\SpiceACL;
use SpiceCRM\modules\Users\User;

class UsersController
{
    /**
     * switch the current session to admin, the re-authentication is handled by the RequireReAuthenticationMiddleware
     * @param Request $req
     * @param Response $res
     * @param array $args
     * @return Response
     * @throws ForbiddenException
     */
    public function switchSessionToAdmin(Request $req, Response $res, array $args): Response
    {
        AuthenticationController::getInstance()->switchSessionToAdmin();
        return $res->withStatus(204);
    }

    /**
     * switch the current session back to regular user
     * @param Request $req
     * @param Response $res
     * @param array $args
     * @return Response
     */
    public function switchSessionToRegularUser(Request $req, Response $res, array $args): Response
    {
        AuthenticationController::getInstance()->switchSessionToRegularUser();
        return $res->withStatus(204);
    }

    /**
     * @param Request $req
     * @param Response $res
     * @param array $args
     * @return Response
     * @throws BadRequestException
     * @throws NotFoundException
     * @throws \Exception
     */
    public function saveUser(Request $req, Response $res, array $args): Response {
        $db = DBManagerFactory::getInstance();
        $params = $req->getParsedBody();

        $email1 = $params['user_email'];
        if (!empty($email1)) {

            $row = $db->fetchOne("SELECT id FROM users WHERE UPPER(user_email) = '{$db->quote(strtoupper($email1))}' AND deleted = 0");

            if ($row && $row['id'] != $params['id'])
                throw (new BadRequestException("Email already exists."))->setErrorCode('duplicateEmail1');

            $email1 = htmlspecialchars(stripslashes(trim($params['user_email'])));
            if (!filter_var($email1, FILTER_VALIDATE_EMAIL))
                throw (new BadRequestException("Invalid email format."))->setErrorCode('invalidEmailFormat');
        }

        $userId = $db->quote($args['id']);
        $exists = (bool) $db->getOne("SELECT id FROM users WHERE id = '$userId'");

        $KRESTModuleHandler = new SpiceBeanHandler();
        $beanResponse = $KRESTModuleHandler->add_bean("Users", $args['id'], $params);

        if (!$exists && !$params['external_auth_only']) {

            /** @var User $user */
            $user = BeanFactory::getBean('Users', $args['id']);

            if ($params['credentials']['sendBySystem']) {
                $this->sendUsernameBySystem($user);
            }

            $this->setNewUserPassword($user, $params['credentials']['newPassword'], $params['credentials']['sendBySystem'], $params['credentials']['forceReset']);;
        }

        return $res->withJson($beanResponse);
    }

    /**
     * send username to the person by system
     * @param User $user
     * @return void
     * @throws \Exception
     */
    private function sendUsernameBySystem(User $user): void
    {
        $configs = SpiceCRMPasswordUtils::getSendCredentialConfigs('username');
        $template = null;

        if (!$configs->channel) {
            throw new ForbiddenException("Send username not allowed check login management settings");
        }

        # gateway mailbox does not require email template. The template must be defined on the gateway server
        if ($configs->mailboxId != 'gateway') {
            $template = SpiceCRMPasswordUtils::getChannelTemplateByType($user, 'sendUsername', $configs->channel);
        }

        $user->sendCredentialToUser($template, 'username', ['username' => $user->user_name, 'source_frontend_url' => (new System())->frontend_url()]);
    }

    /**
     * set a new user password
     * @param User $user
     * @param string $newPassword
     * @param bool $sendBySystem
     * @param bool $forceReset
     * @return void
     * @throws ForbiddenException
     * @throws \Exception
     */
    private function setNewUserPassword(User $user, string $newPassword, bool $sendBySystem, bool $forceReset): void
    {
        AuthenticateController::checkCanSetPassword();
        $sugarAuthenticationObj = AuthenticationController::getInstance()->getPasswordUtilsInstance();
        $sugarAuthenticationObj->setNewPassword($user, $newPassword, $sendBySystem, $forceReset);
    }

    /**
     * @param Request $req
     * @param Response $res
     * @param array $args
     * @return Response
     * @throws BadRequestException
     * @throws NotFoundException
     * @throws \SpiceCRM\includes\ErrorHandlers\ConflictException
     * @throws Exception
     */
    public function createUser(Request $req, Response $res, array $args): Response {
        $db = DBManagerFactory::getInstance();
        $params = $req->getParsedBody();

        if (!SpiceACL::getInstance()->checkAccess('Users', 'create')) {
            throw (new ForbiddenException("not authorized to create new Users"));
        }

        // check user id
        if(BeanFactory::getBean('Users', $args['id'])){
            throw new BadRequestException('User with the given ID exists already');
        }

        // check username
        if(BeanFactory::getBean('Users')->retrieve_by_string_fields(['user_name' => $params['data']['user_name']])){
            throw new BadRequestException('User with the given username exists already');
        }

        // check parent
        if(BeanFactory::getBean('Users')->retrieve_by_string_fields(['parent_type' => $params['data']['parent_type'], 'parent_id' => $params['data']['parent_id']])){
            throw new BadRequestException('User for the parent exists already');
        }

        $KRESTModuleHandler = new SpiceBeanHandler();
        $beanResponse = $KRESTModuleHandler->add_bean("Users", $args['id'], $params['data']);

        $user = BeanFactory::getBean('Users', $args['id']);

        // set the roles
        foreach ($params['roles'] as $sysuirole){
            $exists = $db->fetchOne("SELECT id FROM sysuiuserroles WHERE sysuirole_id ='{$sysuirole['id']}' AND user_id='{$user->id}'");
            if(!$exists){
                $db->insertQuery('sysuiuserroles', [
                    'id' => SpiceUtils::createGuid(),
                    'sysuirole_id' => $sysuirole['id'],
                    'user_id' => $user->id,
                    'defaultrole' => $sysuirole['default'] ? 1 : 0

                ]);
            }
        }

        // add the profiles
        $user->load_relationship('spiceaclprofiles');
        foreach ($params['profiles'] as $profileId){
            $user->spiceaclprofiles->add($profileId);
        }

        // set the password
        if ($user->external_auth_only != "1") {
            $sugarAuthenticationObj = AuthenticationController::getInstance()->getPasswordUtilsInstance();
            $sugarAuthenticationObj->setNewPassword($user, $params['credentials']['newPassword'], $params['credentials']['sendEmail'], $params['credentials']['forceReset']);
        }

        return $res->withJson($beanResponse);
    }

    /**
     * setUserInactive
     *
     * Sets a user inactive.
     * You should know: Normally a user should not be deleted. Instead: Set to inactive.
     *
     * @param Request $req
     * @param Response $res
     * @param array $args
     * @return Response
     * @throws ForbiddenException
     * @throws NotFoundException
     */
    public function setUserInactive(Request $req, Response $res, array $args): Response {
        if (!SpiceACL::getInstance()->checkAccess('Users', 'edit', true))
            throw (new ForbiddenException("Forbidden to edit in module Users."))->setErrorCode('noModuleEdit');

        $user = BeanFactory::getBean('Users');
        $user->retrieve($args['id']);
        if (!isset($user->id)) throw (new NotFoundException('Record not found.'))->setLookedFor(['id' => $args['id'], 'module' => 'Users']);

        if (!$user->ACLAccess('edit'))
            throw (new ForbiddenException('Forbidden to edit record.'))->setErrorCode('noRecordEdit');

        $user->status = 'Inactive';
        $user->save();

        return $res->withJson(['success' => true]);

    }


    /**
     * get modules and records count information before deactivating user
     *
     * @param Request $req
     * @param Response $res
     * @param array $args
     * @return Response
     */
    public function getDeactivateUserStats(Request $req, Response $res, array $args): Response {
        $params = [];
        $params['userid'] = $args['id'];
        $list = $this->getReassignModuleData($params);
        return $res->withJson($list);
    }


    /**
     * the distinct parent types of the active users the current user may list that have a parent, plus Users when there are such users without parent
     * @param Request $req
     * @param Response $res
     * @param array $args
     * @return Response
     */
    public function getUsedParentModules(Request $req, Response $res, array $args): Response
    {
        return $res->withJson(User::getUsedParentModules());
    }

    /**
     * gets a user based on the parent type & id
     *
     * @param Request $req
     * @param Response $res
     * @param array $args
     * @return Response
     */
    public function getUserByParent(Request $req, Response $res, array $args): Response {
        $seed = BeanFactory::getBean('Users')->retrieve_by_string_fields(['parent_type' => $args['parenttype'], 'parent_id' => $args['parentid']]);

        if(!$seed){
            throw new NotFoundException('User with the given Parent exists not found');
        }

        return $res->withJson((new SpiceBeanHandler())->mapBean($seed));
    }

    /**
     * CR1000453
     * get information about modules and records counts to reassign
     * @param $params
     * @param false $return_record_ids
     * @return array
     */
    public function getReassignModuleData($params, $get_records = false)
    {
        $list = [];

        // for deactivatesuser GET
        if (!isset($params['modules'])) {
            $params['modules'] = [];
        }

        // get modules
        $sysmoduleCtrl = new SpiceUIModulesController;
        $modules = $sysmoduleCtrl->getReassignModules($params['modules']);

        // build list
        foreach ($modules as $moduleid => $moduledata) {
            $list[$moduleid] = [
                'id' => $moduleid,
                'module' => $moduledata['module'],
                'totalcount' => $this->getRecordsCountForUser($moduledata['module'], $params['userid'], $moduledata['filterid'])
            ];
            // check on totalcount is null
            if (is_null($list[$moduleid]['totalcount'])) {
                unset($list[$moduleid]);
            }

            // get records count for user for deactivatesuser POST
            if ($get_records && $list[$moduleid]['totalcount'] > 0) {
                $list[$moduleid]['records'] = $this->getRecordsIdsForUser($moduledata['module'], $params['userid'], $moduledata['filterid']);
            }
        }
        return $list;
    }

    /**
     * CR1000453
     * get records count for user. consider module filter
     * @param $module
     * @param $userid
     * @param null $filterid
     */
    public function getRecordsCountForUser($module, $userid, $filterid = null)
    {
        $count = null;
        if ($tmpBean = BeanFactory::getBean($module)) {
            $addWhere = "";
            // check if assigned_user_id is defined
            if (isset($tmpBean->field_defs['assigned_user_id'])) {
                $q = "SELECT count(0) totalcount from {$tmpBean->_tablename} WHERE assigned_user_id = '{$userid}' AND deleted=0";
                if (!empty($filterid)) {
                    $filter = new SysModuleFilters();
                    $addWhere .= " " . $filter->generateWhereClauseForFilterId($filterid);
                    if (!empty($addWhere)) {
                        $q .= ' AND ' . $addWhere;
                    }
                }
                if ($results = DBManagerFactory::getInstance()->query($q)) {
                    while ($row = DBManagerFactory::getInstance()->fetchByAssoc($results)) {
                        $count = $row['totalcount'];
                    }
                }

            }

            unset($tmpBean);
        }

        return $count;
    }

    /**
     * CR1000453
     * get records ids for user. consider module filter.
     * @param $module
     * @param $userid
     * @param null $filterid
     */
    public function getRecordsIdsForUser($module, $userid, $filterid = null)
    {
        $records = [];
        if ($tmpBean = BeanFactory::getBean($module)) {
            $addWhere = "";
            $q = "SELECT id from {$tmpBean->_tablename} WHERE assigned_user_id = '{$userid}' AND deleted=0";
            if (!empty($filterid)) {
                $filter = new SysModuleFilters();
                $addWhere .= " " . $filter->generateWhereClauseForFilterId($filterid);
                if (!empty($addWhere)) {
                    $q .= ' AND ' . $addWhere;
                }
            }
            if ($results = DBManagerFactory::getInstance()->query($q)) {
                while ($row = DBManagerFactory::getInstance()->fetchByAssoc($results)) {
                    $records[] = $row['id'];
                }
            }
            unset($tmpBean);
        }

        return $records;
    }


    /**
     * CR1000453
     * getReassignModules
     *
     * @param Request $req
     * @param Response $res
     * @param array $args
     * @return Response
     * @throws BadRequestException
     * @throws ForbiddenException
     * @throws NotFoundException
     */
    public function deactivateUser(Request $req, Response $res, array $args): Response {
        $success = false;

        // grab post params
        $params = $req->getParsedBody();
        $params['userid'] = $args['id'];

        // check permissions
        if (!SpiceACL::getInstance()->checkAccess('Users', 'edit', true))
            throw (new ForbiddenException("Forbidden to edit in module Users."))->setErrorCode('noModuleEdit');

        $user = BeanFactory::getBean('Users', $args['id']);
        if (!isset($user->id)) throw (new NotFoundException('Record not found.'))->setLookedFor(['id' => $args['id'], 'module' => 'Users']);

        if (isset($params['newuserid'])) {
            $newuser = BeanFactory::getBean('Users', $params['newuserid']);
            if (!isset($newuser->id)) throw (new NotFoundException('Record not found.'))->setLookedFor(['id' => $params['newuserid'], 'module' => 'Users']);

            if (!$user->ACLAccess('edit'))
                throw (new ForbiddenException('Forbidden to edit record.'))->setErrorCode('noRecordEdit');

            // get reassign data
            $reassigndata = $this->getReassignModuleData($params, true);

            // prepare queries to reassign user.
            // -> Update Query assigned_user_id, date_modified, modified_user_id
            // -> Audit entry
            foreach ($reassigndata as $moduleid => $data) {
                $tmpBean = BeanFactory::getBean($data['module']);
                // update query
                $q = "UPDATE {$tmpBean->_tablename} SET assigned_user_id = '{$params['newuserid']}', modified_user_id='{\SpiceCRM\includes\authentication\AuthenticationController::getInstance()->getCurrentUser()->id}', date_modified='" . gmdate(TimeDate::getInstance()->nowDb()) . "'
                WHERE assigned_user_id='{$params['userid']}' AND  deleted=0";
                if (!empty($data['filterid'])) {
                    $filter = new SysModuleFilters();
                    $q .= " AND " . $filter->generateWhereClauseForFilterId($data['filterid']);
                }
                if (!$tmpBean->db->query($q)) {
                    throw (new BadRequestException("Update Query error: " . $q))->setErrorCode('400');
                }

                // audit query
                if ($tmpBean->get_audit_table_name()) {
                    foreach ($data['records'] as $record) {
                        $tmpBean->id = $record;
                        $changes = ['field_name' => 'assigned_user_id', 'data_type' => 'id', 'before' => $params['userid'], 'after' => $params['newuserid']];
                        $tmpBean->db->save_audit_records($tmpBean, $changes);
                    }
                }
                unset($tmpBean);
            }
        }

        // set user inactive
        $success = $this->setUserStatus($params['userid'], 'Inactive');

        // return
        return $res->withJson(['success' => $success]);
    }

    /**
     * CR1000453
     *
     * @param Request $req
     * @param Response $res
     * @param array $args
     * @return Response
     * @throws ForbiddenException
     * @throws NotFoundException
     */
    public function activateUser(Request $req, Response $res, array $args): Response {

        // check permissions
        if (!SpiceACL::getInstance()->checkAccess('Users', 'edit', true))
            throw (new ForbiddenException("Forbidden to edit in module Users."))->setErrorCode('noModuleEdit');

        $user = BeanFactory::getBean('Users', $args['id']);
        if (!isset($user->id)) throw (new NotFoundException('Record not found.'))->setLookedFor(['id' => $args['id'], 'module' => 'Users']);

        // return
        return $res->withJson(['success' => $this->setUserStatus($args['id'], 'Active')]);
    }


    /**
     * add endpoint to set roles
     *
     * @param Request $req
     * @param Response $res
     * @param array $args
     * @return Response
     * @throws ForbiddenException
     * @throws NotFoundException
     */
    public function setUserRoles(Request $req, Response $res, array $args): Response {

        $user = BeanFactory::getBean('Users', $args['id']);
        if (!$user) {
            throw (new NotFoundException('Record not found.'))->setLookedFor(['id' => $args['id'], 'module' => 'Users']);
        }

        // check permissions
        if(!$user->ACLAccess('edit')) {
            throw (new ForbiddenException("Forbidden to edit in module Users."))->setErrorCode('noModuleEdit');
        }

        $db = DBManagerFactory::getInstance();
        $sysuiroles = $req->getParsedBody();
        foreach ($sysuiroles as $sysuirole){
            $exists = $db->fetchOne("SELECT id FROM sysuiuserroles WHERE sysuirole_id ='{$sysuirole['id']}' AND user_id='{$user->id}'");
            if(!$exists){
                $db->insertQuery('sysuiuserroles', [
                    'id' => SpiceUtils::createGuid(),
                    'sysuirole_id' => $sysuirole['id'],
                    'user_id' => $user->id,
                    'defaultrole' => $sysuirole['default'] ? 1 : 0

                ]);
            }
        }

        // return
        return $res->withJson(['success' => true]);
    }

    /**
     * generates Employee Records for all users that not yet do have one and links the employee to the user
     * does not do it for admin and API users
     *
     * @param Request $req
     * @param Response $res
     * @param array $args
     * @return Response
     * @throws ForbiddenException
     * @throws NotFoundException
     */
    public function generateEmployees(Request $req, Response $res, array $args): Response {

        set_time_limit(120);

        $seed = BeanFactory::getBean('Users');

        $users = $seed->get_full_list([], "status = 'Active' AND (parent_id IS NULL OR parent_id = '') AND is_admin = 0 AND is_api_user = 0");

        foreach ($users as $user) {
            $e = BeanFactory::getBean('Employees');

            $e->salutation = 'Mr.';
            $e->first_name = $user->first_name;
            $e->last_name = $user->last_name;
            $e->phone_home = $user->phone_home;
            $e->phone_mobile = $user->phone_mobile;
            $e->phone_work = $user->phone_work;
            $e->address_street = $user->address_street;
            $e->address_street_number = $user->address_street_number;
            $e->address_city = $user->address_city;
            $e->address_state = $user->address_state;
            $e->address_country = $user->address_country;
            $e->email1 = $user->email1;
            $e->save();

            $user->parent_type = 'Employees';
            $user->parent_id = $e->id;
            $user->save();
        }

        // return
        return $res->withJson(['success' => true]);
    }


    /**
     * CR1000453
     * @param $userid
     * @param $status
     * @param null $employeestatus
     * @return bool
     */
    public function setUserStatus($userid, $status, $employeestatus = null)
    {
        $success = false;
        $user = BeanFactory::getBean('Users', $userid);
        $user->status = $status;

        // BWC
        if (empty($employeestatus)) {
            $user->employee_status = $user->status;
        }

        if ($user->save()) {
            $success = true;
        }
        return $success;
    }

}
