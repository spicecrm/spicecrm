<?php
/*********************************************************************************
* SugarCRM Community Edition is a customer relationship management program developed by
* SugarCRM, Inc. Copyright (C) 2004-2013 SugarCRM Inc.
*
* This program is free software; you can redistribute it and/or modify it under
* the terms of the GNU Affero General Public License version 3 as published by the
* Free Software Foundation with the addition of the following permission added
* to Section 15 as permitted in Section 7(a): FOR ANY PART OF THE COVERED WORK
* IN WHICH THE COPYRIGHT IS OWNED BY SUGARCRM, SUGARCRM DISCLAIMS THE WARRANTY
* OF NON INFRINGEMENT OF THIRD PARTY RIGHTS.
*
* This program is distributed in the hope that it will be useful, but WITHOUT
* ANY WARRANTY; without even the implied warranty of MERCHANTABILITY or FITNESS
* FOR A PARTICULAR PURPOSE.  See the GNU Affero General Public License for more
* details.
*
* You should have received a copy of the GNU Affero General Public License along with
* this program; if not, see http://www.gnu.org/licenses or write to the Free
* Software Foundation, Inc., 51 Franklin Street, Fifth Floor, Boston, MA
* 02110-1301 USA.
*
* You can contact SugarCRM, Inc. headquarters at 10050 North Wolfe Road,
* SW2-130, Cupertino, CA 95014, USA. or at email address contact@sugarcrm.com.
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
********************************************************************************/

namespace SpiceCRM\modules\Users;

use DateTime;
use Exception;
use SpiceCRM\extensions\modules\TextMessages\TextMessage;
use SpiceCRM\extensions\modules\TextMessageTemplates\TextMessageTemplate;
use SpiceCRM\includes\authentication\AuthenticationController;
use SpiceCRM\includes\ErrorHandlers\BadRequestException;
use SpiceCRM\includes\ErrorHandlers\NotFoundException;
use SpiceCRM\includes\Logger\LoggerManager;
use SpiceCRM\includes\SpiceBeans\BeanFactory;
use SpiceCRM\includes\SpiceBeans\SpiceBean;
use SpiceCRM\includes\SpiceDictionary\database\DBManagerFactory;
use SpiceCRM\includes\SpiceFTSManager\SpiceFTSUserHandler;
use SpiceCRM\includes\SpiceGateway\SpiceGatewayClientHandler;
use SpiceCRM\includes\SugarObjects\LanguageManager;
use SpiceCRM\includes\SugarObjects\SpiceConfig;
use SpiceCRM\includes\TimeDate;
use SpiceCRM\includes\utils\DBUtils;
use SpiceCRM\includes\utils\SpiceUtils;
use SpiceCRM\modules\Emails\Email;
use SpiceCRM\modules\EmailTemplates\EmailTemplate;
use SpiceCRM\modules\SpiceACL\SpiceACL;
use SpiceCRM\modules\SystemTenants\hooks\TenantUserHooks;
use SpiceCRM\modules\UserPreferences\UserPreference;
use Throwable;

// workaround for spiceinstaller

// User is used to store customer information.
class User extends SpiceBean
{
    var $user_preferences;
    public $_userPreferenceFocus;

    /**
     * keeps is_admin of the session user only in the bean values so every read goes through __get and can be masked by the session
     * @param string $attributeName
     * @param mixed $attributeValue
     * @return void
     * @throws \SpiceCRM\includes\ErrorHandlers\ValidationException
     */
    public function __set(string $attributeName, mixed $attributeValue): void
    {
        parent::__set($attributeName, $attributeValue);

        # checked on id too since the field order is not fixed
        if (in_array($attributeName, ['is_admin', 'id'])) {
            $this->applySessionAdminMask();
        }
    }

    /**
     * remove the dynamic is_admin property of the session user so every read goes through __get, required after the session was created for an already loaded user
     * @return void
     */
    public function applySessionAdminMask(): void
    {
        # the existence check is required, unset of a missing property calls __unset which clears the bean value
        if ($this->isSessionUser() && property_exists($this, 'is_admin')) {
            unset($this->is_admin);
        }
    }

    /**
     * is_admin is not set for the database update unless the current user has an admin session
     * @param string $attributeName
     * @return bool
     */
    public function __isset(string $attributeName): bool
    {
        if ($attributeName === 'is_admin' && !AuthenticationController::getInstance()->isAdmin()) {
            return false;
        }
        return parent::__isset($attributeName);
    }

    /**
     * fields an impersonating user can not change on the impersonated user, they receive password reset links and 2FA codes or define the 2FA method
     */
    private const IMPERSONATION_PROTECTED_FIELDS = ['user_email', 'email1', 'phone_mobile', 'user_2fa_method'];

    /**
     * reset the email, mobile phone and 2FA method of the impersonated session user to the stored values
     * @return void
     * @throws \SpiceCRM\includes\ErrorHandlers\ValidationException
     */
    private function keepContactDataOnImpersonation(): void
    {
        if (!$this->isImpersonatedCurrentUser() || empty($this->fetched_row)) {
            return;
        }

        foreach (self::IMPERSONATION_PROTECTED_FIELDS as $field) {
            $this->$field = $this->fetched_row[$field] ?? null;
        }
    }

    /**
     * check if this bean is the current user and the current user is impersonated
     * @return bool
     */
    private function isImpersonatedCurrentUser(): bool
    {
        $authController = AuthenticationController::getInstance();
        return !empty($this->id) && $authController->isImpersonated() && $this->id === $authController->getCurrentUser()?->id;
    }

    /**
     * check if this bean is the user of the current session
     * @return bool
     */
    private function isSessionUser(): bool
    {
        return !empty($this->id) && $this->id === ($_SESSION['authenticated_user_id'] ?? null);
    }

    /**
     * is_admin returns 0 for the session user while the session is not switched to admin
     * @param string $attributeName
     * @return mixed
     */
    public function __get(string $attributeName): mixed
    {
        if ($attributeName === 'is_admin' && $this->isAdminMaskedBySession()) {
            return 0;
        }
        return parent::__get($attributeName);
    }

    /**
     * check if this is the session user working as regular user although defined as admin, an impersonated user is always masked
     * @return bool
     */
    private function isAdminMaskedBySession(): bool
    {
        if ($this->isImpersonatedCurrentUser()) {
            return true;
        }

        return $this->isSessionUser()
            && isset($_SESSION['is_admin'])
            && $_SESSION['is_admin'] === false;
    }

    public function __construct()
    {
        parent::__construct();

        $this->_loadUserPreferencesFocus();

        return $this;
    }

    protected function _loadUserPreferencesFocus()
    {
        $this->_userPreferenceFocus = BeanFactory::getBean('UserPreferences')->setUser($this);
    }

    /**
     * returns an admin user
     */
    public function getSystemUser()
    {
        if (null === $this->retrieve('1'))
            // handle cases where someone deleted user with id "1"
            $this->retrieve_by_string_fields([
                'status' => 'Active',
                'is_admin' => '1',
            ]);

        return $this;
    }

    /**
     * Interface for the User object to calling the UserPreference::setPreference() method in modules/UserPreferences/UserPreference.php
     *
     * @param string $name Name of the preference to set
     * @param string $value Value to set preference to
     * @param null $nosession For BC, ignored
     * @param string $category Name of the category to retrieve
     * @see UserPreference::setPreference()
     *
     */
    public function setPreference(
        $name, $value, $nosession = 0, $category = 'global'
    )
    {

        $this->_userPreferenceFocus->setPreference($name, $value, $category);
    }

    /**
     * Interface for the User object to calling the UserPreference::resetPreferences() method in modules/UserPreferences/UserPreference.php
     *
     * @param string $category category to reset
     * @see UserPreference::resetPreferences()
     *
     */
    public function resetPreferences(
        $category = null
    )
    {
        $this->_userPreferenceFocus->resetPreferences($category);
    }

    /**
     * Interface for the User object to calling the UserPreference::savePreferencesToDB() method in modules/UserPreferences/UserPreference.php
     *
     * @see UserPreference::savePreferencesToDB()
     */
    public function savePreferencesToDB()
    {
        $this->_userPreferenceFocus->savePreferencesToDB();
    }

    /**
     * Unconditionally reloads user preferences from the DB and updates the session
     * @param string $category name of the category to retreive, defaults to global scope
     * @return bool successful?
     */
    public function reloadPreferences($category = 'global')
    {
        return $this->_userPreferenceFocus->reloadPreferences($category = 'global');
    }

    /**
     * Interface for the User object to calling the UserPreference::getUserDateTimePreferences() method in modules/UserPreferences/UserPreference.php
     *
     * @return array 'date' - date format for user ; 'time' - time format for user
     * @see UserPreference::getUserDateTimePreferences()
     *
     */
    public function getUserDateTimePreferences()
    {

        return $this->_userPreferenceFocus->getUserDateTimePreferences();
    }

    /**
     * Interface for the User object to calling the UserPreference::loadPreferences() method in modules/UserPreferences/UserPreference.php
     *
     * @param string $category name of the category to retreive, defaults to global scope
     * @return bool successful?
     * @see UserPreference::loadPreferences()
     *
     */
    public function loadPreferences(
        $category = 'global'
    )
    {
        return $this->_userPreferenceFocus->loadPreferences($category);
    }


    /**
     * CR1000267: additional user prefs like datef... Set default from spice_config when not set yet
     * Needed for UI
     * @param string $category
     * @return mixed
     */
    public function loadEnrichedPreferences(
        $category = 'global'
    )
    {
        return $this->_userPreferenceFocus->loadEnrichedPreferences($category);
    }

    /**
     * get user preference by name and category
     * @param string $name
     * @param string $category
     * @param $default
     * @return mixed
     */
    public function getPreference(string $name, string $category = 'global', $default = null)
    {
        return $this->_userPreferenceFocus->getPreference($name, $category, $default);
    }

    function save($check_notify = false, $fts_index_bean = true)
    {
        $this->keepContactDataOnImpersonation();
        $this->clearIncompleteParent();

        # is_admin can only be changed by an admin user with admin session
        if (!SpiceConfig::getInstance()->installing && !AuthenticationController::getInstance()->isAdmin()) {
            $this->__set('is_admin', $this->fetched_row['is_admin'] ?? 0);
        }

        $current_user = AuthenticationController::getInstance()->getCurrentUser();

        if (!SpiceConfig::getInstance()->installing && $current_user !== null) {
            if ($current_user->isAdmin()) {
                if (!empty($this->UserType)) {
                    switch ($this->UserType) {
                        case 'Administrator':
                            $this->is_admin = 1;
                            $this->portal_only = $this->is_api_user = 0;
                            break;
                        case 'PortalUser':
                            $this->is_admin = $this->is_api_user = 0;
                            $this->portal_only = 1;
                            break;
                        case 'RegularUser':
                            $this->is_admin = $this->portal_only = $this->is_api_user = 0;
                            break;
                        case 'APIuser':
                            $this->is_admin = $this->portal_only = 0;
                            $this->is_api_user = 1;
                            break;
                        default:
                            unset($this->UserType);
                    }
                }
            } else unset($this->UserType);
        }


        // is_group & portal should be set to 0 by default
//        if (!isset($this->is_group)) {
//            $this->is_group = 0;
//        }
//        if (!isset($this->portal_only)) {
//            $this->portal_only = 0;
//        }

        // wp: do not save user_preferences in this table, see user_preferences module
        $this->user_preferences = '';

//        // if this is an admin user, do not allow is_group or portal_only flag to be set.
//        if ($this->is_admin) {
//            $this->is_group = 0;
//            $this->portal_only = 0;
//        }

        // If ...
        // • the user name has been changed, or
        // • the status has been set from 'Inactive' to 'Active' (while the user is not deleted), or
        // • the deleted flag has been set from 1 to 0 (undelete) (while the user status is 'Active')
        // ... check if the user name is already taken by another user. This would not be allowed!
        if (($this->user_name != $this->fetched_row['user_name']
                or ($this->fetched_row['status'] != $this->status and !$this->deleted)
                or ($this->fetched_row['deleted'] != $this->deleted and $this->status == 'Active'))
            and self::usernameAlreadyExists($this->user_name, $this->id)) {

            throw (new BadRequestException('User name \'' . $this->user_name . '\' already exists.'))->setErrorCode('duplicateUsername');

        }

        // set some default preferences when creating a new user
        $setNewUserPreferences = empty($this->id) || !empty($this->new_with_id);

        $previousValues = is_array($this->fetched_row) ? $this->fetched_row : [];

        parent::save($check_notify, $fts_index_bean);

        if ($fts_index_bean) SpiceFTSUserHandler::reindexParentsOfUser($this, $previousValues);

        // populate the name field
        // $this->_create_proper_name_field();

        // set some default preferences when creating a new user
        if ($setNewUserPreferences) {
            if (!$this->getPreference('calendar_publish_key')) {
                $this->setPreference('calendar_publish_key', SpiceUtils::createGuid());
            }
        }

        $this->savePreferencesToDB();
        return $this->id;
    }

    /**
     * built-in after save and delete tenant hooks to adjust the tenant mapping table
     * @param $event
     * @param $arguments
     * @return void
     * @throws Exception
     */
    public function call_custom_logic($event, $arguments = null): void
    {
        if ($this->processed) return;

        switch ($event) {
            case 'after_delete':
                TenantUserHooks::removeUserFromTenantMappingTable($this);
                break;
            case 'after_save':
                TenantUserHooks::addUserTOTenantMappingTable($this);
                break;
        }
        parent::call_custom_logic($event, $arguments);
    }

    function get_summary_text()
    {
        //$this->_create_proper_name_field();
        return $this->user_name;
    }

    /**
     * @param string $user_name - Must be non null and at least 2 characters
     * @param string $user_password - Must be non null and at least 1 character.
     * @desc Take an unencrypted username and password and return the encrypted password
     * @return string encrypted password for storage in DB and comparison against DB password.
     * @deprecated
     */
    function encrypt_password($user_password)
    {
        $salt = [];
        // encrypt the password.
        $salt = substr($this->user_name, 0, 2);
        $encrypted_password = crypt($user_password, $salt);

        return $encrypted_password;
    }


    /**
     * retrieves an User bean
     * preformat name & full_name attribute with first/last
     * loads User's preferences
     *
     * @param string id ID of the User
     * @param bool encode encode the result
     * @return object User bean
     * @return null null if no User found
     */
    function retrieve($id = -1, $encode = true, $deleted = true, $relationships = true)
    {
        $ret = parent::retrieve($id, $encode, $deleted, $relationships);

        // get the parent if we have one
        if($this->parent_type && $this->parent_id){

            # ignore parent load exception to make sure a user can always be retrieved for successful authentication flow
            try {
                $parent = BeanFactory::getBean($this->parent_type, $this->parent_id, ['relationships' => false]);
            } catch (Throwable $_) {
                $parent = null;
            }

            if($parent){
                if ($parent->image) {
                    $this->user_image = $parent->image;
                }
                $this->salutation = $parent->salutation;
                $this->first_name = $parent->first_name;
                $this->last_name = $parent->last_name;
                $this->full_name = $parent->full_name;
                $this->title = $parent->title;
                $this->phone_home = $parent->phone_home;
                $this->phone_mobile = $parent->phone_mobile;
                $this->phone_work = $parent->phone_work;
                $this->phone_other = $parent->phone_other;
                $this->parent_name = $parent->full_name;
            }
        }

        $this->summary_text = $this->get_summary_text();

        if ($ret && isset($_SESSION) && $this->id ==  AuthenticationController::getInstance()->getCurrentUser()->id) {
            $this->loadPreferences();
            // BEGIN CR1000267: additional user prefs like datef... Set default from spice_config when not set yet
            // Needed for UI
            // $this->loadEnrichedPreferences();
            // END
            $this->getPrimaryOrgUnit();
        }

        // auto self healing and set email 1 - to be @deprecated inj one of the future releases
        if(empty($this->user_email)){
            if($this->email1) {
                // populate the email field
                $this->user_email = $this->email1;

                // update the user and cut the email1 field
                $this->db->query("UPDATE users SET user_email = '{$this->user_email}' WHERE id = '{$this->id}'");
                $this->db->query("UPDATE email_addr_bean_rel SET deleted = 1 WHERE bean_id = '{$this->id}' AND bean_module='Users' AND deleted = 0");
            }
        } else {
            $this->email1 = $this->user_email;
        }

        return $ret;
    }

    public function retrieveViewDetails()
    {
        parent::retrieveViewDetails(); // TODO: Change the autogenerated stub

        // get the parent if we have one
        /* moved to the retrieve
        if($this->parent_type && $this->parent_id){
            $parent = BeanFactory::getBean($this->parent_type, $this->parent_id);
            if($parent){
                $this->user_image = $parent->image;
                $this->salutation = $parent->salutation;
                $this->first_name = $parent->first_name;
                $this->last_name = $parent->last_name;
                $this->full_name = $parent->full_name;
                $this->title = $parent->title;
                $this->phone_home = $parent->phone_home;
                $this->phone_mobile = $parent->phone_mobile;
                $this->phone_work = $parent->phone_work;
                $this->phone_other = $parent->phone_other;
                $this->parent_name = $parent->full_name;
            }
        }
        */

        $this->getPrimaryOrgUnit();
    }

    public function retrieveListDetails()
    {
        parent::retrieveListDetails(); // TODO: Change the autogenerated stub
        $this->getPrimaryOrgUnit();
    }

    /**
     * the user as the REST responses return it: everything but the password hash, also when the user is mapped as linked user of another record
     * @param array $beanDataArray
     * @return array
     */
    public function mapToRestArray($beanDataArray)
    {
        unset($beanDataArray['user_hash']);
        return $beanDataArray;
    }

    public function retrieve_by_email_address($email, $encode = true, $deleted = true, $relationships = true)
    {
        return $this->retrieve_by_string_fields(['user_email' => $email], $encode, $deleted, $relationships);
    }

    /**
     * In 2023.03.001 the usdrs.orgunit_id was moved to orgunits_employees table is_primary
     * THe property orgunit_id in User Object still exists but is non DB
     * We know grab it from there
     * @return void
     */
    public function getPrimaryOrgUnit(){
        if($this->parent_id && !empty($this->parent_type)){
            $orgUnitId = $this->db->getOne("SELECT orgunit_id FROM orgunits_beans WHERE bean_id = '{$this->parent_id}' AND is_primary = 1 AND deleted != 1");
            $orgUnit = $orgUnitId ? BeanFactory::getBean('OrgUnits', $orgUnitId) : null;

            if($orgUnit){
                $this->orgunit_id = $orgUnit->id;
                $this->orgunit_name = $orgUnit->name;
                $this->orgunit_assigned_user_id = $orgUnit->assigned_user_id;
            }
        }
    }

    /**
     * will get all the orgunits allocated to the user
     * @return array
     */
    public function getOrgUnits($idsOnly = false): array
    {
        $orgUnits = [];

        if ($this->parent_id && !empty($this->parent_type)) {

            $query = $this->db->query("SELECT orgunit_id FROM orgunits_beans WHERE bean_id = '$this->id' AND deleted != 1");

            while ($row = $this->db->fetchByAssoc($query)) {
                if ($idsOnly) {
                    $orgUnits[] = $row['orgunit_id'];
                } else if ($orgUnit = BeanFactory::getBean('OrgUnits', $row['orgunit_id'])) {
                    $orgUnits[] = $orgUnit;
                }
            }
        }

        return $orgUnits;
    }

    /**
     * Generate a new hash from plaintext password
     * @param string $password
     */
    public static function getPasswordHash($password)
    {
        return crypt(strtolower(md5($password)), "_.012" . substr(str_shuffle('./ABCDEFGHIJKLMNOPQRSTUVWXYZabcdefghijklmnopqrstuvwxyz0123456789'), -4));
    }

    /**
     * Check that password matches existing hash
     * @param string $password Plaintext password
     * @param string $user_hash DB hash
     */
    public static function checkPassword($password, $user_hash)
    {
        return self::checkPasswordMD5(md5($password), $user_hash);
    }

    /**
     * Check that md5-encoded password matches existing hash
     * @param string $password MD5-encoded password
     * @param string $user_hash DB hash
     * @return bool Match or not?
     */
    public static function checkPasswordMD5($password_md5, $user_hash)
    {
        if (empty($user_hash))
            return false;
        if (substr($user_hash, 0, 1) != '$' && strlen($user_hash) == 32) {
            // Old way - just md5 password
            return hash_equals($user_hash, strtolower($password_md5));
        }
        return hash_equals($user_hash, crypt(strtolower($password_md5), $user_hash));
    }

    /**
     * Find user with matching password
     * @param string $name Username
     * @param string $password MD5-encoded password
     * @param string $where Limiting query
     * @return array | false the matching User of false if not found
     * @throws Exception
     */
    public static function findUserPassword($name, $password, $where = '')
    {
        $db = DBManagerFactory::getInstance();
        $query = "SELECT * from users where user_name='" . $db->quote($name) . "'";
        if (!empty($where)) {
            $query .= " AND $where";
        }

        $row = $db->fetchOne($query);

        if (!empty($row)) {
            if (self::checkPasswordMD5(md5($password), $row['user_hash'])) {
                return $row;
            }
        }
        return false;
    }

    /**
     * Sets new password and resets password expiration timers
     * @param string $new_password
     */
    public function setNewPassword($new_password, $system_generated = '0')
    {
        $user_hash = self::getPasswordHash($new_password); //todo $new_password should be checked for password complexity
        $this->setPreference('loginexpiration', '0');
        $this->setPreference('lockout', '');
        $this->setPreference('loginfailed', '0');
        $this->savePreferencesToDB();
        //set new password
        $now = TimeDate::getInstance()->nowDb();
        $query = "UPDATE $this->_tablename SET user_hash='$user_hash', system_generated_password='$system_generated', pwd_last_changed='$now' where id='$this->id'";
        $this->db->query($query, true, "Error setting new password for $this->user_name: ");
        $_SESSION['hasExpiredPassword'] = '0';

        // call the after save hook
        $this->user_hash = $user_hash;
        $this->call_custom_logic('after_save', '');
    }


    function is_authenticated()
    {
        return $this->authenticated;
    }

    function fill_in_additional_list_fields()
    {
        $this->fill_in_additional_detail_fields();
    }

    function fill_in_additional_detail_fields()
    {
        // jmorais@dri Bug #56269
        parent::fill_in_additional_detail_fields();

        if ($this->is_admin) $this->UserType = 'Administrator';
        elseif ($this->portal_only) $this->UserType = 'PortalUser';
        elseif ($this->is_api_user) $this->UserType = 'APIuser';
        else $this->UserType = 'RegularUser';

    }

    /**
     * Is this user a system wide admin, for the session user it is true only after switching the session to admin
     *
     * @return bool
     */
    public function isAdmin()
    {
        return $this->canBeAdmin() && !$this->isAdminMaskedBySession();
    }

    /**
     * Can this user switch to admin, false for an impersonated user and for the session user as stored in the session
     *
     * @return bool
     */
    public function canBeAdmin(): bool
    {
        if ($this->isImpersonatedCurrentUser()) {
            return false;
        }

        if ($this->isSessionUser() && isset($_SESSION['can_be_admin'])) {
            return (bool) $_SESSION['can_be_admin'];
        }

        return ($this->beanValues['is_admin'] ?? null) == 1;
    }

    function create_new_list_query($order_by, $where, $filter = [], $params = [], $show_deleted = 0, $join_type = '', $return_array = false, $parentbean = null, $singleSelect = false, $ifListForExport = false)
    {

        $ret_array = parent::create_new_list_query($order_by, $where, $filter, $params, $show_deleted, $join_type, true, $parentbean, $singleSelect);

        //if this is being called from webservices, then run additional code
        if (!empty($GLOBALS['soap_server_object'])) {

            //if this is a single select, then secondary queries are being run that may result in duplicate rows being returned through the
            //left joins with meetings/tasks/call.  We need to change the left joins to include a null check (bug 40250)
            if ($singleSelect) {
                //retrieve the 'from' string and make lowercase for easier manipulation
                $left_str = strtolower($ret_array['from']);
                $lefts = explode('left join', $left_str);
                $new_left_str = '';

                //explode on the left joins and process each one
                foreach ($lefts as $ljVal) {
                    //grab the join alias
                    $onPos = strpos($ljVal, ' on');
                    if ($onPos === false) {
                        $new_left_str .= ' ' . $ljVal . ' ';
                        continue;
                    }
                    $spacePos = strrpos(substr($ljVal, 0, $onPos), ' ');
                    $alias = substr($ljVal, $spacePos, $onPos - $spacePos);

                    //add null check to end of the Join statement
                    // Bug #46390 to use id_c field instead of id field for custom tables
// CR1000452
//                    if (substr($alias, -5) != '_cstm') {
                    $ljVal = '  LEFT JOIN ' . $ljVal . ' and ' . $alias . '.id is null ';
//                    }
//                    else {
//                        $ljVal = '  LEFT JOIN ' . $ljVal . ' and ' . $alias . '.id_c is null ';
//                    }

                    //add statement into new string
                    $new_left_str .= $ljVal;
                }
                //replace the old string with the new one
                $ret_array['from'] = $new_left_str;
            }
        }

        //return array or query string
        if ($return_array) {
            return $ret_array;
        }

        return $ret_array['select'] . $ret_array['from'] . $ret_array['where'] . $ret_array['order_by'];
    }


    /**
     * Method for password generation
     *
     * @static
     * @return string password
     */
    public function generatePassword()
    {

        $length =
            (isset(SpiceConfig::getInstance()->config['passwordsetting']['minpwdlength']) and (int)SpiceConfig::getInstance()->config['passwordsetting']['minpwdlength'] > 0)
                ? (int)SpiceConfig::getInstance()->config['passwordsetting']['minpwdlength'] : 6;

        // chars to select from (without specific characters to prevent confusion when reading and retyping the password)
        $LOWERCASE = 'abcdefghijkmnpqrstuvwxyz'; // without "l"!
        $NUMBER = '23456789'; // without "0" and "1"!
        $UPPERCASE = 'ABCDEFGHIJKLMNPQRSTUVWXYZ'; // without "O"!
        $charBKT = $UPPERCASE . $LOWERCASE . $NUMBER;

        $condition = 0;
        $password = '';

        // Create random characters for the ones that doesnt have requirements
        for ($i = 0; $i < $length - $condition; $i++) {  // loop and create password
            $password = $password . substr($charBKT, rand() % strlen($charBKT), 1);
        }

        return $password;

    }

    /**
     * sendPasswordToUser
     *
     * Replacement for the deprecated sendEmailForPassword function, to be used with KREST.
     * Sends a new password to the user.
     *
     * @param EmailTemplate|TextMessageTemplate|null $template
     * @param string $type
     * @param array $additionalData
     * @return array
     * @throws Exception
     */
    public function sendCredentialToUser(EmailTemplate | TextMessageTemplate | null  $template, string $type, array $additionalData = []): array
    {
        $result = ['status' => false];

        $sendChannel = SpiceConfig::getInstance()->get("passwordsetting.send_{$type}_channel");
        $mailboxId = SpiceConfig::getInstance()->get("passwordsetting.send_{$type}_channel_mailbox_id");

        if ($mailboxId == 'gateway') {

            $channelType = 'send' . ucfirst($type);

            if ($sendChannel == 'sms') {
                SpiceGatewayClientHandler::sendTemplateTypeSMS(
                    $this->phone_mobile, $channelType, $additionalData, $this->getPreference('language')
                );
            } else {
                SpiceGatewayClientHandler::sendTemplateTypeEmail(
                    [['type' => 'to', 'email' => $this->email1]], $channelType, $additionalData, $this->getPreference('language')
                );
            }

            $result['status'] = true;
        } else {

            $compiledContent = $template->parse($this, $additionalData);

            if ($sendChannel == 'sms') {

                /** @var TextMessage $sms */
                $sms = BeanFactory::newBean('TextMessages');
                $sms->description = $compiledContent;
                $sms->msisdn = $this->phone_mobile;
                $sms->mailbox_id = $mailboxId;

                try {
                    $response = $sms->send();
                } catch (Exception $e) {
                    $result['message'] = $e->getMessage();
                }

            } else {
                $template->body_html = $compiledContent['body_html'];
                $template->body = $compiledContent['body'];
                $template->subject = $compiledContent['subject'];

                $itemail = $this->email1;

                /** @var Email $emailObj */
                $emailObj = BeanFactory::getBean('Emails');
                $emailObj->name = DBUtils::fromHtml($template->subject);
                $emailObj->body = DBUtils::fromHtml($template->body_html);
                $emailObj->mailbox_id = $mailboxId;
                $emailObj->addEmailAddress('to', $itemail);

                try {
                    $response = $emailObj->sendEmail();
                } catch (Exception $e) {
                    $result['message'] = $e->getMessage();
                    return $result;
                }
            }


            if ($response['result']) {
                $result['status'] = true;
                if ($type == 'password' && !$additionalData['link']) {
                    $this->setNewPassword($additionalData['password'], '1');
                }
            } else {
                $result['message'] = 'The Email was not sent. Check Mailbox settings.';
            }
        }

        return $result;
    }

    /**
     * getNewPasswordEmailTemplate
     *
     * Generates and returns the Email Template used to send a new password to a user.
     *
     * @param $templateId
     * @param array $additionalData
     * @return EmailTemplate
     * @throws Exception
     */
    private function getNewPasswordEmailTemplate($templateId, $additionalData = [])
    {
        $current_user = AuthenticationController::getInstance()->getCurrentUser();
        $mod_strings = LanguageManager::loadDatabaseLanguage(LanguageManager::getDefaultLanguage());

        $emailTemp = BeanFactory::getBean('EmailTemplates');
        if ($emailTemp->retrieve($templateId) == '') {
            $result['message'] = $mod_strings['LBL_EMAIL_TEMPLATE_MISSING']['default'];
            return $result;
        }

        //replace instance variables in email templates
        $htmlBody = $emailTemp->body_html;
        $body = $emailTemp->body;
        if (isset($additionalData['link']) && $additionalData['link'] == true) {
            $htmlBody = str_replace('$contact_user_link_guid', $additionalData['url'], $htmlBody);
            $body = str_replace('$contact_user_link_guid', $additionalData['url'], $body);
        } else {
            $htmlBody = str_replace('$contact_user_user_hash', $additionalData['password'], $htmlBody);
            $body = str_replace('$contact_user_user_hash', $additionalData['password'], $body);
        }
        // Bug 36833 - Add replacing of special value $instance_url
        //workaround due to UI email templates for backend. Placeholder for $config_site_url was changed
        $htmlBody = str_replace('{config.frontend_url}', '$config_site_url', $htmlBody);
        $body = str_replace('{config.frontend_url}', '$config_site_url', $body);

        $htmlBody = str_replace('$config_site_url', SpiceConfig::getInstance()->config['site_url'], $htmlBody);
        $body = str_replace('$config_site_url', SpiceConfig::getInstance()->config['site_url'], $body);

        $htmlBody = str_replace('$contact_user_user_name', $this->user_name, $htmlBody);
        $htmlBody = str_replace('$contact_user_pwd_last_changed', TimeDate::getInstance()->nowDb(), $htmlBody);
        $body = str_replace('$contact_user_user_name', $this->user_name, $body);
        $body = str_replace('$contact_user_pwd_last_changed', TimeDate::getInstance()->nowDb(), $body);
        $emailTemp->body_html = $htmlBody;
        $emailTemp->body = $body;

        if (DBUtils::fromHtml($emailTemp->body_html) == '' && $current_user->is_admin) {
            global $app_strings;
            throw new Exception($result['message'] = $app_strings['LBL_EMAIL_TEMPLATE_EDIT_PLAIN_TEXT']);
        }

        return $emailTemp;
    }

    /**
     * introduced 2018-06-06
     * get syslogusers entry
     */
    public function getSysLogConfig()
    {
        $q = "SELECT * FROM syslogusers WHERE user_id = '" . $this->id . "' AND logstatus = 1";
        $res = $this->db->query($q);
        $syslogconfig = [];
        while ($row = $this->db->fetchByAssoc($res)) {
            $syslogconfig['user_id'] = $row['user_id'];
            $syslogconfig['level'][$row['level']] = $row['logstatus'];
        }
        return $syslogconfig;
    }

    /**
     * Checks if another user with a specific/same user name already exists.
     * @username The user name to check for.
     * @userIdToIgnore The id of the user who should own the user name. The check will ignore this user.
     */
    public static function usernameAlreadyExists($username, $userIdToIgnore)
    {
        $db = DBManagerFactory::getInstance();
        $sql = "SELECT id,user_name FROM users WHERE status = 'Active' AND deleted = 0";
        if (!empty($userIdToIgnore))
            $sql .= " AND id <> '".$db->quote($userIdToIgnore) . "'";
        $sql .= " AND LOWER(user_name) = '" . $db->quote(mb_strtolower($username)) . "'";
        $user = $db->fetchOne($sql);
        return $user !== false;
    }

    /**
     * clears the parent type and parent id when only one of them is set, so a user has either both or none
     * @return void
     */
    private function clearIncompleteParent(): void
    {
        if (empty($this->parent_type) == empty($this->parent_id)) return;

        # an empty string is written as NULL, while a null value would leave the column untouched
        $this->parent_type = '';
        $this->parent_id = '';
    }

    /**
     * the distinct parent types of the active users the current user may list that have a parent, plus Users when the current user may list users and there are such users without parent
     * @return string[]
     */
    public static function getUsedParentModules(): array
    {
        $db = DBManagerFactory::getInstance();

        $query = self::getListableActiveUsersQuery('users.parent_id IS NOT NULL');
        $parentModules = array_column($db->fetchAll("SELECT DISTINCT users.parent_type {$query['from']} {$query['where']}") ?: [], 'parent_type');

        if (!SpiceACL::getInstance()->checkAccess('Users', 'list')) return $parentModules;

        $query = self::getListableActiveUsersQuery("(users.parent_type IS NULL OR users.parent_type = '')");
        $result = $db->limitQuery("SELECT users.id {$query['from']} {$query['where']}", 0, 1);
        if ($db->fetchByAssoc($result)) $parentModules[] = 'Users';

        return $parentModules;
    }

    /**
     * the list query of the active users matching the condition, with the list access rights of the current user applied
     * @param string $condition
     * @return array{select: string, from: string, where: string, order_by: string}
     */
    private static function getListableActiveUsersQuery(string $condition): array
    {
        return BeanFactory::getBean('Users')->create_new_list_query('', "users.status = 'Active' AND $condition", [], [], 0, '', true);
    }

    /**
     * findByName
     *
     * Searches for a User by its name.
     *
     * @param $name
     * @return User
     * @throws NotFoundException
     */
    public static function findByName($name)
    {
        $db = DBManagerFactory::getInstance();

        $sql = "SELECT * FROM users WHERE LOWER(CONCAT(first_name, ' ' , last_name)) LIKE LOWER('{$name}')";
        $result = $db->query($sql);

        if ($db->getRowCount($result) > 0) {
            $row = $db->fetchByAssoc($result);

            $user = BeanFactory::getBean('Users', $row['id']);

            return $user;
        } else {
            throw (new NotFoundException('User not found'))->setLookedFor($name);
        }
    }

    /**
     * findByUserName
     *
     * Searches for a User by its user name.
     *
     * @param $name
     * @return User
     * @throws NotFoundException
     */
    public function findByUserName($name)
    {
        return $this->retrieve_by_string_fields(['user_name' => $name], true, true, false);
    }

    /**
     * hasExpiredPassword
     *
     * Checks if the password of the user is expired (returns true) or will expire soon (returns the number of days of remaining validity).
     *
     * @return True If the password is expired.
     * @return False If the password is not expired and will not expire soon.
     * @return Integer Number of days of remaining validity, in case the password will expire soon.
     */
    function hasExpiredPassword()
    {
        $config = SpiceConfig::getInstance()->config['passwordsetting'];
        $timedate = TimeDate::getInstance();

        # Password expiration is OFF or not configured.
        if ( empty( $config['pwdvaliditydays'] )) return false;

        # In case password expiration is used, we make sure the date of last password change is set.
        # If not, we set it. Then a further expiration check for this time makes no sense, so return true.
        if ( empty( $this->pwd_last_changed )) {
            $this->pwd_last_changed = $timedate->nowDb();
            $this->save();
            return false;
        }

        # Calculate the age of the password (in days).
        $passwordAge = ( new DateTime( $this->pwd_last_changed ))->setTime(0,0,0)->diff( $timedate->getNow()->setTime(0,0,0))->format('%r%a')*1;

        # Calculate the remaining days until expiration.
        $remainingDays = $config['pwdvaliditydays'] - $passwordAge;

        return $remainingDays < 1;
    }

    public static function isAdmin_byName( $username ) {
        $db = DBManagerFactory::getInstance();
        return (bool)$db->getOne("SELECT is_admin FROM users WHERE deleted = 0 AND user_name = '".$db->quote( $username )."'" );
    }

    /**
     * builds an array with the id of all ids reporting to the user
     *
     * @return array
     */
    public function getReporteesList(){
        if( $_SESSION['reportees'] && isset($_SESSION['reportees'][$this->id])){
            return $_SESSION['reportees'][$this->id];
        }

        $reportees = [];
        $this->buildReportees($this->id, $reportees);

        if(!$_SESSION['reportees']) $_SESSION['reportees'] = [];
        $_SESSION['reportees'][$this->id] = $reportees;

        return $reportees;
    }

    /**
     * recurisve function to build the reportees per id
     *
     * @param $userID
     * @param $reportees
     * @return void
     */
    private function buildReportees($userID, &$reportees){
        $reporttoIDs = $this->db->fetchAll("SELECT id FROM users WHERE reports_to_id='{$userID}' AND status = 'Active'");
        foreach ($reporttoIDs as $reporttoID) {
            if(!in_array($reporttoID['id'], $reportees) && $reporttoID['id'] != $this->id){
                $reportees[] = $reporttoID['id'];
                $this->buildReportees($reporttoID['id'], $reportees);
            }
        }
    }

    /**
     * @param bool $updateUser will update the user record
     * @return bool|string  false on employee save error or the employee ID
     * @throws Exception
     */
    public function convertUserToEmployee($updateUser = true) : bool| string
    {
        // check if you the user is elligible for conversion
        $convert = $this->canConvertUserToEmployee();
        if(!$convert){
            return false;
        }

        // map User to employee
        $employee = BeanFactory::newBean('Employees');
        $matchProperties = $this->getPropertiesConvertUserToEmployee();
        foreach($matchProperties as $matchProperty){
            if(property_exists($this, $matchProperty)){
                $employee->$matchProperty = $this->$matchProperty;
            }
        }
        $employee->assigned_user_id = $this->id;
        $employeeSaved = $employee->save();

        // add primary orgunit
        if($employeeSaved && $this->orgunit_id){
            $orgunit = BeanFactory::getBean('OrgUnits', $this->orgunit_id);
            if($orgunit && $orgunit->load_relationship('employeesasprimary')){
                if(!$orgunit->employeesasprimary->add($employee, ['bean_type' => $employee->_module])){
                    // log error
                    LoggerManager::getLogger()->error(__FUNCTION__.' Could not add primary orgunit to employee record');
                }
            }
        }

        // update user record
        if($updateUser && $employeeSaved){
            $this->parent_id = $employee->id;
            $this->parent_type = $employee->_module;
            $this->processed = true;
            $this->save();
        }

        return $employeeSaved;
    }

    /**
     * default handling: don't do anything if the user
     * -> already has a parent
     * -> or is an API User
     * -> or the user is inactive
     * @return void
     */
    public function canConvertUserToEmployee() : bool
    {
        if(!empty($this->parent_id) || $this->is_api_user || $this->status == 'Inactive'){
            // log error
            LoggerManager::getLogger()->info(__FUNCTION__.' User '.$this->user_name.' with id '.$this->id.' shall not be converted to an employee. Check existing parent value, api user flag and status');
            return false;
        }

        return true;
    }

    /**
     * the list of properties to map
     * @return string[]
     */
    public function getPropertiesConvertUserToEmployee() : array
    {
        return ['salutation', 'first_name', 'last_name', 'description', 'email1', 'title', 'department',
            'phone_home', 'phone_mobile', 'phone_work', 'phone_other', 'phone_fax',
            'primary_address_street', 'primary_address_city', 'primary_address_state', 'primary_address_postalcode', 'primary_address_country'
        ];
    }

    /**
     * returns "the reports to" record from the parent record
     * @params $level string employee|user user will force to return the related User object
     * @return false|SpiceBean|null
     */
    public function getParentReportsTo($level = 'employee') : bool|SpiceBean {
        $parentReportsTo = false;

        if($this->parent_id && $this->parent_type){
            $parent = BeanFactory::getBean($this->parent_type, $this->parent_id, ['relationships' => false]);
            if($parent && $parent->load_relationship('reports_to_link')){
                $parentReportsTo = BeanFactory::getBean($parent->_module, $parent->reports_to_id, ['relationships' => false]);
                // get corresponding user - needed for workflow
                if($level == 'user'){
                    $parentReportsToUser = $parentReportsTo->get_linked_beans('users');
                    if($parentReportsToUser[0]){
                        $parentReportsTo = $parentReportsToUser[0];
                    }
                }
            }
        }
        // fallback on user
        if(!$parentReportsTo && $this->reports_to_id){
            $parentReportsTo = BeanFactory::getBean($this->_module, $this->reports_to_id, ['relationships' => false]);
        }
        return $parentReportsTo;
    }
}
