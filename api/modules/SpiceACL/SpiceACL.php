<?php
/***** SPICE-HEADER-SPACEHOLDER *****/

namespace SpiceCRM\modules\SpiceACL;

use Exception;
use SpiceCRM\extensions\modules\SpiceACLTerritories\SpiceACLTerritory;
use SpiceCRM\includes\authentication\AuthenticationController;
use SpiceCRM\includes\SpiceBeans\BeanFactory;
use SpiceCRM\includes\SpiceBeans\SpiceBean;
use SpiceCRM\includes\SpiceBeans\SpiceModules;
use SpiceCRM\includes\SpiceDictionary\database\DBManagerFactory;
use SpiceCRM\includes\utils\SpiceUtils;

class SpiceACL
{
    /**
     * modules that are never covered by the 'all' action on the module Application and always require their own acl objects
     */
    const APPLICATION_ALL_EXCLUDED_MODULES = ['Users', 'UserAccessLogs', 'UserAliases', 'UserPreferences', 'Administration', 'SpiceACLProfiles', 'SpiceACLTerritories', 'SpiceACLObjects', 'SystemTenants'];

    private $aclActions = [];

    var $useraclobjects = [];

    /**
     * caches the modules actions so they are not loaded repeatedly
     *
     * @var array
     */
    var $standardActions;
    var $moduleActions;

    /**
     * the ids of the module actions with the module id and the lower case action name as keys
     */
    private array $moduleActionIds = [];

    var $aclObject = null;
    var $territory = null;

    /**
     * cached Object Values
     */
    var $aclObjectValues = [];

    /**
     * cached result of the application wide 'all' action check, null as long as it was not determined
     */
    private ?bool $hasApplicationAllAccess = null;

    /**
     * cached access rights per module, the rights of the current user cannot change within a request
     */
    private array $moduleAccess = [];


    private static $instance;

    /**
     * the results of the record checks of this request, per record id and activity
     * @var array<string, array<string, bool>>
     */
    private array $checkedBeans = [];

    private function __construct()
    {
        // $this->migrate();
    }

    private function __clone()
    {
    }

    private function __wakeup()
    {
    }

    /**
     * @return SpiceACL
     */
    static function getInstance()
    {
        if (self::$instance === null) {

            //set instance
            self::$instance = new self;
        }
        return self::$instance;
    }

    private function migrate(){
        $db = DBManagerFactory::getInstance();
        $toBeMigrated = $db->fetchAll("SELECT * FROM spiceaclmoduleactions WHERE package IS NULL");
        foreach ($toBeMigrated as $action) {
            $db->insertQuery('spiceaclcustommoduleactions', $action);
            $db->query("DELETE FROM spiceaclmoduleactions WHERE id='{$action['id']}'");
        }
    }

    public function createVardefs($module)
    {
        if (!$this->territory) {
            $this->territory = BeanFactory::getBean('SpiceACLTerritories');
        }

        if ($this->territory && $this->territory instanceof SpiceACLTerritory) {
            $this->territory->createVardefs($module);
        }
    }

    public function addFTSData($bean)
    {
        $addData = array_merge(SpiceACLUsers::addFTSData($bean), SpiceACLLinkedAccess::addFTSData($bean));

        $territory = BeanFactory::getBean('SpiceACLTerritories');
        if ($territory instanceof SpiceACLTerritory) {
            $territoryData = $territory->addFTSData($bean);
            $addData = array_merge($addData, $territoryData);
        }

        return $addData;
    }

    public function getFTSQuery($module)
    {

        // users with the action 'all' on the module Application see everything but the excluded modules
        if ($this->checkApplicationAllAccess($module))
            return [];

        $FTSFilters = [];
        $shoudlAll = false;

        $aclObject = BeanFactory::getBean('SpiceACLObjects');
        $userObjects = $aclObject->getUserACLObjects($module);
        foreach ($userObjects as $userObjectId => $userObjectData) {
            $aclObject = BeanFactory::getBean('SpiceACLObjects', $userObjectId);

            $objectQuery = $aclObject->getFTSObjectQuery();
            if (count($objectQuery) > 0) {
                switch ($aclObject->spiceaclobjecttype) {
                    case '0':
                        $FTSFilters['should'][] = $objectQuery;
                        break;
                    case '1':
                        $FTSFilters['must'][] = $objectQuery;
                        break;
                    case '2':
                        $FTSFilters['must_not'][] = $objectQuery;
                        break;
                }
            } else {
                if ($aclObject->spiceaclobjecttype == '0') {
                    // found at least one object that has no restrictions .. so view all is granted
                    $shoudlAll = true;
                }
            }
        }

        // if we have a should all .. remove all shoudl criteria
        if ($shoudlAll) $FTSFilters['should'] = [];

        return $FTSFilters;

    }

    /*
     * adds the object specific Where Clause to the where array
     * called in data/SpiceBean.php in function create_new_list_query
     */
    public function addACLAccessToListArray(&$selectArray, $bean, $tableName = '', $retArray = false)
    {
        $current_user = AuthenticationController::getInstance()->getCurrentUser();

        // admin sees everything
        if ($current_user->is_admin)
            return '';

        // users with the action 'all' on the module Application see everything but the excluded modules
        if ($this->checkApplicationAllAccess($bean))
            return '';

        if (!$this->aclObject)
            $this->aclObject = BeanFactory::getBean('SpiceACLObjects');

        $userObjects = $this->aclObject->getUserACLObjects($bean->_module ?: $bean->_module);

        // concatenate the where string
        if (count($userObjects) == 0) {
            if ($selectArray['where'] != '')
                $selectArray['where'] .= ' AND ';

            $selectArray['where'] .= ' (( 1 = 2 )) ';
        }

        foreach ($userObjects as $userObjectId => $userObjectData) {
            $aclObject = BeanFactory::getBean('SpiceACLObjects', $userObjectId);
            $filters = $aclObject->getListObjectQuery($tableName ?: $bean->_tablename, $bean);
            if ($filters != '') {
                switch ($aclObject->spiceaclobjecttype) {
                    case '0':
                        $shouldFilters[] = $filters;
                        break;
                    case '1':
                        $mustFilters[] = $filters;
                        break;
                    case '2':
                        $mustnotFilters[] = $filters;
                        break;
                }
            }
        }

        // build Filter
        if ($shouldFilters) $listFilters[] = ' ((' . implode(') OR (', $shouldFilters) . ')) ';
        if ($mustFilters) $listFilters[] = ' ((' . implode(') AND (', $mustFilters) . ')) ';
        if ($mustnotFilters) $listFilters[] = ' NOT ((' . implode(') AND (', $mustnotFilters) . ')) ';

        // concatenate the where string
        if (!empty($listFilters)) {
            if ($selectArray['where'] != '')
                $selectArray['where'] .= ' AND ';

            $selectArray['where'] .= ' (( ' . implode(' ) AND ( ', $listFilters) . ' )) ';
        }
    }

    /*
     * updated and checked
     */

    public function filterModuleList(&$moduleList, $by_value = true)
    {

        $current_user = AuthenticationController::getInstance()->getCurrentUser();

        if (!$current_user->is_admin && $current_user->id) {

            $spiceACLObject = BeanFactory::getBean('SpiceACLObjects');
            $this->useraclobjects = $spiceACLObject->getUserACLObjects();

            $authModules = [];
            foreach ($this->useraclobjects as $useraclobjectId => $useraclobjectData) {
                $authModules[$useraclobjectData['module']] = true;
            }

            foreach ($moduleList as $moduleindex => $modulename) {
                if (!$authModules[$modulename]) {
                    SpiceModules::getInstance()->unsetModule($moduleindex);
                }
            }
        }

    }

    /**
     * Check to see if the module is available for this user.
     *
     * @param String $module_name
     * @param $actions Array only place holder for ACLController compatibility
     * @return true if they are allowed.  false otherwise.
     */
    public function checkModuleAllowed($module, $actions = [])
    {
        $current_user = AuthenticationController::getInstance()->getCurrentUser();

        if (!$current_user->is_admin && $current_user->id) {

            $spiceACLObject = BeanFactory::getBean('SpiceACLObjects');
            $this->useraclobjects = $spiceACLObject->getUserACLObjects();

            $authModules = [];
            foreach ($this->useraclobjects as $useraclobjectId => $useraclobjectData) {
                $authModules[$useraclobjectData['module']] = true;
            }

            if (!$authModules[$module])
                return false;
        }
        return true;
    }

    public function disabledModuleList($moduleList, $by_value = true, $view = 'list')
    {
        return [];
    }

    /**
     * @param $bean SpiceBean or String module name
     * @param $action
     * @param bool $is_owner
     * @param string $type
     * @return mixed
     */
    public function checkAccess($bean, $action, $is_owner = false, $type = 'module', ?array $changes = null)
    {
        return $this->checkACLAccess($bean, $action, $changes);
    }


    public function requireOwner($category, $value, $type = 'module')
    {
        return false;

    }

    public function getOwnerWhereClause($bean, $table_name = '')
    {
        $current_user = AuthenticationController::getInstance()->getCurrentUser();
        return SpiceACLUsers::generateCurrentUserWhereClause($table_name, $bean);
    }

    public function orgManaged($module)
    {
        // return true;
        return $this->moduleSupportsACL($module);
    }

    public function moduleSupportsACL($module)
    {
        if (empty($module)) {
            return false;
        }
        if (!isset($_SESSION['spiceaclaccess']['aclmoduleactions'][$module])) {
            //check acl support on sysmodules table, as loaded by SpiceModules with a custom entry overriding the global one
            if (DBManagerFactory::getInstance()) {
                SpiceModules::getInstance()->getModuleList();
                $moduleDetails = SpiceModules::getInstance()->modules[$module] ?? null;
                if ($moduleDetails) {
                    $_SESSION['spiceaclaccess']['aclmoduleactions'][$module] = (bool)$moduleDetails['acl'];
                }
            }
            //check acl support on bean
            if (!isset($_SESSION['spiceaclaccess']['aclmoduleactions'][$module])) {
                $seed = BeanFactory::getBean($module);
                if (!$seed) {
                    $_SESSION['spiceaclaccess']['aclmoduleactions'][$module] = false;
                } else {
                    $_SESSION['spiceaclaccess']['aclmoduleactions'][$module] = $seed->bean_implements('ACL');
                }
            }
        }

        return $_SESSION['spiceaclaccess']['aclmoduleactions'][$module];
    }


    /*
     *
     * our own functions
     */
    private function getActivityValueByAction($action, $module = null)
    {
        switch ($action) {
            case 'index':
            case 'listview':
            case 'popup':
            case 'loadtabsubpanels':
                return 'list';
            case 'detail':
            case 'display':
            case 'detailview':
                return 'view';
            case 'save':
            case 'popupeditview':
            case 'editview':
                return 'edit';
            default:
                // check if we have a custom action
                if (!$module) return $action;

                if (!$this->standardActions) $this->loadActions();

                $moduleId = SpiceModules::getInstance()->getModuleId($module) ?? '';

                # lower case on both sides: the database compared the action without regard to case
                return $this->moduleActionIds[$moduleId][strtolower((string) $action)] ?? $action;
            /*
        default:
            if (\SpiceCRM\includes\SugarObjects\SpiceConfig::getInstance()->config['acl']['disable_cache'] || !isset($_SESSION['spiceaclaccess']['aclmoduleactions'][$module][$action])) {
                $actionRecord = $db->fetchByAssoc($db->query("SELECT spiceacltypeactions.id FROM spiceacltypeactions, spiceacltypes WHERE spiceacltypes.id = spiceacltypeactions.sysmodule_id AND sysmodule_id.action='$action'"));
                $_SESSION['spiceaclaccess']['aclmoduleactions'][$module][$action] = $actionRecord && $actionRecord['id'] ? $actionRecord['id'] : false;
            }
            return $_SESSION['spiceaclaccess']['aclmoduleactions'][$module][$action];
            */
        }
    }

    /**
     * loads all standard and module actions into the singelton
     *
     * @return void
     * @throws Exception
     */
    private function loadActions()
    {

        $db = DBManagerFactory::getInstance();

        $standardActions = $db->query("SELECT action FROM spiceaclstandardactions");
        while ($s = $db->fetchByAssoc(($standardActions))) {
            $this->standardActions[] = $s['action'];
        }

        $moduleActions = $db->query("SELECT id, sysmodule_id, action FROM spiceaclmoduleactions");
        while ($m = $db->fetchByAssoc(($moduleActions))) {
            $this->moduleActions[$m['sysmodule_id']][] = $m['action'];
            $this->moduleActionIds[$m['sysmodule_id']][strtolower($m['action'])] ??= $m['id'];
        }

        $moduleActions = $db->query("SELECT id, sysmodule_id, action FROM spiceaclcustommoduleactions");
        while ($m = $db->fetchByAssoc(($moduleActions))) {
            $this->moduleActions[$m['sysmodule_id']][] = $m['action'];
            $this->moduleActionIds[$m['sysmodule_id']][strtolower($m['action'])] ??= $m['id'];
        }

    }

    /**
     * returns an array with all access right per module
     *
     * @param $module
     *
     * @return array
     */
    function getModuleAccess($module)
    {
        if (isset($this->moduleAccess[$module])) return $this->moduleAccess[$module];

        $aclArray = [];

        // load the actins if not loaded
        if (!$this->standardActions) $this->loadActions();

        // get the moduleid and the combined actions
        $moduleId = SpiceModules::getInstance()->getModuleId($module);
        $aclActions = array_values(array_merge($this->standardActions, isset($this->moduleActions[$moduleId]) ? $this->moduleActions[$moduleId] : []));

        foreach ($aclActions as $aclAction) {
            // $aclArray[$aclAction] = $seed->ACLAccess($aclAction);
            $aclArray[$aclAction] = $this->checkAccess($module, $aclAction, true);
        }

        # a bean class can withhold actions on its module whatever the roles grant, e.g. one maintained in the
        # administration without a record view, so the frontend knows before it loads a single record
        $beanClass = BeanFactory::getBeanClass($module);
        if (!empty($beanClass) && method_exists($beanClass, 'getRestrictedACLActions')) {
            foreach ($beanClass::getRestrictedACLActions() as $restrictedAction) {
                $aclArray[$restrictedAction] = false;
            }
        }

        return $this->moduleAccess[$module] = $aclArray;
    }

    /**
     * tells whether the user holds any access right on the module, the check that decides whether the module is part of the ui at all
     *
     * @param string $module
     * @return bool
     */
    public function hasAnyModuleAccess(string $module): bool
    {
        return $module == 'Home' || count(array_filter($this->getModuleAccess($module), function($access){return $access;})) > 0;
    }

    /**
     * checks if the current user holds the action 'all' on the module Application, which grants access to all modules except the excluded ones
     * @param $bean SpiceBean or String module name the access is checked for
     */
    private function checkApplicationAllAccess($bean): bool
    {
        if (in_array(is_object($bean) ? $bean->_module : $bean, self::APPLICATION_ALL_EXCLUDED_MODULES)) {
            return false;
        }

        if ($this->hasApplicationAllAccess !== null) {
            return $this->hasApplicationAllAccess;
        }

        $this->hasApplicationAllAccess = false;

        if (!$this->aclObject) {
            $this->aclObject = BeanFactory::getBean('SpiceACLObjects');
        }

        $activity = $this->getActivityValueByAction('all', 'Application');
        if ($activity === false) {
            return $this->hasApplicationAllAccess;
        }

        foreach ($this->aclObject->getUserACLObjects('Application') as $aclObjectData) {
            # only basic access objects grant actions
            if ($aclObjectData['spiceaclobjecttype'] != 0) continue;

            if (array_search($activity, $aclObjectData['objectactions']) === false) continue;

            $this->hasApplicationAllAccess = true;
            break;
        }

        return $this->hasApplicationAllAccess;
    }

    /**
     * checks the ACL access of the current user to a bean or module, called in SpiceBean::ACLAccess; for an edit the changes are considered: a status managed field only changes along its status network, a pure status change is allowed by edit or the ACL action of the transition, any other change needs edit and that action
     * @param SpiceBean|string $bean the bean or the module name
     * @param string $view the action or view
     * @param array|null $changes the new values per field an edit is about to save
     * @return bool
     * @throws Exception
     */
    public function checkACLAccess($bean, $view, ?array $changes = null)
    {
        $current_user = AuthenticationController::getInstance()->getCurrentUser();
        $db = DBManagerFactory::getInstance();

        if (!$this->aclObject)
            $this->aclObject = BeanFactory::getBean('SpiceACLObjects');

        // admins have access
        if (AuthenticationController::getInstance()->getCurrentUser()->is_admin)
            return true;

        // users with the action 'all' on the module Application have access to everything but the excluded modules
        if ($this->checkApplicationAllAccess($bean))
            return true;

        // 2013-05-08 save is allowed
        // 2013-10-14 empty view can happen in Subpanel Reload case
        // 2026-06-16 this shoudl not be allowed and not happen
        //if ($view == '' || $view == 'save')
        //    return true;

        // flag that we do not have a custom activity
        // required for later processing
        $isCustomActivity = false;

        // get the activitiy
        $thisActivity = $this->getActivityValueByAction($view, $bean->_module ?: $bean);
        // if activitiy is not found return false
        if ($thisActivity === false) {
            return false;
        }

        //by default no access;
        $allowAccess = false;

        if (is_object($bean)) {

            # a record that is not saved yet is checked against the values it is about to be saved with, which can still change
            $isNewRecord = $bean->isNew();

            # an edit that changes a status managed field only moves along its status network: a pure status change is allowed by edit or the acl action of the transition, any other change needs edit and that action
            $activities = [$thisActivity];
            $statusChange = !empty($changes) && $thisActivity == 'edit' ? SpiceACLStatusNetwork::getStatusChange($bean, $changes) : null;
            if ($statusChange) {
                if (!$statusChange['transition']) return false;

                $statusAction = $statusChange['transition']['required_model_acl_action'];
                if (!empty($statusAction)) {
                    if (SpiceACLStatusNetwork::changesOnlyStatus($bean, $changes, $statusChange['statusfield'])) {
                        $activities[] = $this->getActivityValueByAction($statusAction, $bean->_module);
                    } elseif (!$this->checkACLAccess($bean, $statusAction)) {
                        return false;
                    }
                }
            }

            // check if we did the check already, a status change is decided on its own
            if (!$isNewRecord && !$statusChange && isset($this->checkedBeans[$bean->id][$thisActivity]))
                return $this->checkedBeans[$bean->id][$thisActivity];

            // get a territory Object
            if (!$this->territory) {
                $this->territory = BeanFactory::getBean('SpiceACLTerritories');
            }

            $aclObjects = $this->aclObject->getUserACLObjects($bean->_module ?: $bean->_module);

            // check basic access or extended access
            foreach ($aclObjects as $aclObjectId => $aclObjectData) {
                // only check type 0
                if ($aclObjectData['spiceaclobjecttype'] != 0 && $aclObjectData['spiceaclobjecttype'] != 6)
                    continue;

                $matchesActivity = false;
                foreach ($activities as $activity) {
                    if ($this->aclObject->matchBean2Object($bean, $activity, $aclObjectData, !$isNewRecord)) {
                        $matchesActivity = true;
                        break;
                    }
                }
                if (!$matchesActivity) continue;

                $allowAccess = true;
                break;
            }

            // check if we should limit
            if ($allowAccess) {
                foreach ($aclObjects as $aclObjectId => $aclObjectData) {
                    // only check type 0
                    if ($aclObjectData['spiceaclobjecttype'] != 3)
                        continue;

                    // match the object without activitiy
                    if ($this->aclObject->matchBean2Object($bean, '', $aclObjectData, !$isNewRecord) && !$this->aclObject->matchObject2Activity($thisActivity, $aclObjectData)) {
                        $allowAccess = false;
                        break;
                    }
                }
            }

            // memorize the bean and also the min activititylevel, not for a status change as it depends on the changes
            if (!empty($bean->id) && !$isNewRecord && !$statusChange)
                $this->checkedBeans[$bean->id][$thisActivity] = $allowAccess;

            // return the value
            return $allowAccess;
        } else {
            //check if module is under ACL. Useful for modules like Activities, History, Calendar
            //and corresponding subpanel display
            if (!SpiceACL::getInstance()->moduleSupportsACL($bean))
                return true;

            # a creation with known values is checked against the record it is about to save: an acl object with create has to allow these values
            if (!empty($changes) && $thisActivity == 'create') {
                $newRecord = BeanFactory::newBean($bean);
                if ($newRecord) {
                    foreach ($changes as $fieldName => $value) {
                        if (isset($newRecord->field_defs[$fieldName]) && $newRecord->field_defs[$fieldName]['type'] != 'link' && !is_array($value)) {
                            $newRecord->{$fieldName} = $value;
                        }
                    }
                    # the id makes the linked access read the keys of the record, the assigned user is the one the save defaults to
                    $newRecord->id = $changes['id'] ?? SpiceUtils::createGuid();
                    $newRecord->new_with_id = true;
                    if (empty($newRecord->assigned_user_id)) $newRecord->assigned_user_id = $current_user->id;

                    return $this->checkACLAccess($newRecord, $view);
                }
            }

            foreach ($this->aclObject->getUserACLObjects($bean) as $aclObjectId => $aclObjectData) {
                // only check type 0
                if ($aclObjectData['spiceaclobjecttype'] != 0)
                    continue;

                // if we ask for just any view .. any we found at least one object return access allowed
                if($thisActivity == '*'){
                    $allowAccess = true;
                    break;
                }

                // check the activity .. if it is noit found .. cointinue
                if (array_search($thisActivity, $aclObjectData['objectactions']) === false)
                    continue;

                $allowAccess = true;
                break;
            }

            // return the value
            return $allowAccess;
        }
    }

    /**
     * drops the cached access results of a record, e.g. after it has been saved with values that change what the user may do with it
     * @param string $beanId
     * @return void
     */
    public function forgetCheckedBean(string $beanId): void
    {
        unset($this->checkedBeans[$beanId]);
    }

    /**
     * returns all actions (Standatd & Custom) defined for the module
     *
     * @param $module
     */
    private function getModuleActions($module)
    {
        if (!isset($this->moduleActions[$module])) {
            $db = DBManagerFactory::getInstance();
            $actions = [];

            // get the Actions
            $standardActions = $db->fetchAll("SELECT action id, action FROM spiceaclstandardactions");
            $globalActions = $db->fetchAll("SELECT spiceaclmoduleactions.id, action FROM spiceaclmoduleactions, sysmodules WHERE spiceaclmoduleactions.sysmodule_id = sysmodules.id AND sysmodules.module = '$module' UNION SELECT spiceaclmoduleactions.id, action FROM spiceaclmoduleactions, syscustommodules WHERE spiceaclmoduleactions.sysmodule_id = syscustommodules.id AND syscustommodules.module = '$module'");
            $customActions = $db->fetchAll("SELECT spiceaclcustommoduleactions.id, action FROM spiceaclcustommoduleactions, sysmodules WHERE spiceaclcustommoduleactions.sysmodule_id = sysmodules.id AND sysmodules.module = '$module' UNION SELECT spiceaclcustommoduleactions.id, action FROM spiceaclcustommoduleactions, syscustommodules WHERE spiceaclcustommoduleactions.sysmodule_id = syscustommodules.id AND syscustommodules.module = '$module'");
            $allActions = array_merge($standardActions ?: [], $globalActions ?: [], $customActions ?: []);
            foreach ($allActions as $action) {
                $actions[$action['id']] = $action['action'];
            }
            $this->moduleActions[$module] = $actions;
        }

        return $this->moduleActions[$module];
    }

    /**
     * returns all ACL Actions the user is allowed to do on the bean
     *
     * returns an array with the actionname and true or false
     *
     * @param $bean
     * @return array
     */
    public function getBeanActions($bean)
    {
        $current_user = AuthenticationController::getInstance()->getCurrentUser();
        $db = DBManagerFactory::getInstance();

        if (!$this->aclObject)
            $this->aclObject = BeanFactory::getBean('SpiceACLObjects');

        // get the actions
        $actions = $this->getModuleActions($bean->_module ?: $bean->_module);

        // array for actions with status true or false
        $aArray = [];
        // admins and users with the action 'all' on the module Application have access to all actions
        if (AuthenticationController::getInstance()->getCurrentUser()->is_admin || $this->checkApplicationAllAccess($bean)) {
            foreach ($actions as $actionid => $actionname) {
                $aArray[$actionname] = true;
            }
            return $aArray;
        }

        $activitiesAllowed = [];
        if (is_object($bean)) {

            // get a territory Object
            if (!$this->territory)
                $this->territory = BeanFactory::getBean('SpiceACLTerritories');

            $userObjects = $this->aclObject->getUserACLObjects($bean->_module ?: $bean->_module);
            foreach ($userObjects as $aclObjectId => $aclObjectData) {
                // only check type 0
                if ($aclObjectData['spiceaclobjecttype'] != 0)
                    continue;

                $activitiesAllowed = array_merge($activitiesAllowed, $this->aclObject->getObjectActivities($bean, $aclObjectData) ?: []);
            }

            // only unique values
            $activitiesAllowed = array_unique($activitiesAllowed);

            // check if we shodul limit
            if (count($activitiesAllowed) > 0) {
                foreach ($userObjects as $aclObjectId => $aclObjectData) {
                    // only check type 0
                    if ($aclObjectData['spiceaclobjecttype'] != 3 && $aclObjectData['spiceaclobjecttype'] != 6)
                        continue;

                    // match the object without activitiy
                    $activities = $this->aclObject->getObjectActivities($bean, $aclObjectData);
                    if ($activities !== false) {
                        switch ($aclObjectData['spiceaclobjecttype']) {
                            case 3:
                                foreach ($activitiesAllowed as $allowedid => $allwoedaction) {
                                    if (in_array($allwoedaction, $activities) === false) {
                                        unset($activitiesAllowed[$allowedid]);
                                    }
                                }
                                break;
                            case 6:
                                foreach ($activities as $allowedAction) {
                                    if (in_array($allowedAction, $activitiesAllowed) === false) {
                                        $activitiesAllowed[] = $allowedAction;
                                    }
                                }
                                break;
                        }
                    }
                }
            }

            // build the access array
            foreach ($actions as $actionid => $actionname) {
                $aArray[$actionname] = array_search($actionid, $activitiesAllowed) !== false;
            }
        } else {
            //check if module is under ACL. Useful for modules like Activities, History, Calendar
            //and corresponding subpanel display
            if (!SpiceACL::getInstance()->moduleSupportsACL($bean))
                return true;

            foreach ($this->aclObject->getUserACLObjects($bean) as $aclObjectId => $aclObjectData) {
                $activitiesAllowed = array_merge($activitiesAllowed, $aclObjectData['objectactions']);
            }

            // only unique values
            $activitiesAllowed = array_unique($activitiesAllowed);
            // build the access array
            foreach ($actions as $actionid => $actionname) {
                $aArray[$actionname] = array_search($actionid, $activitiesAllowed) !== false;
            }
        }

        return $aArray;
    }

    /*
     * function to get the field config
     */
    public function getFieldAccess($beanOrModuleName, $view)
    {
        $current_user = AuthenticationController::getInstance()->getCurrentUser();

        $aclObject = BeanFactory::getBean('SpiceACLObjects');

        // admins have access
        if (AuthenticationController::getInstance()->getCurrentUser()->is_admin)
            return [];

        // get the activitiy
        $thisActivity = $this->getActivityValueByAction($view);
        // if activitiy is not found return false
        if ($thisActivity === false) {
            return false;
        }

        $fieldControlArray = [];

        if (!$this->territory)
            $this->territory = BeanFactory::getBean('SpiceACLTerritories');

        if (is_object($beanOrModuleName)) {
            foreach ($aclObject->getUserACLObjects($beanOrModuleName->_module) as $aclObjectData) {

                if ($aclObjectData['spiceaclobjecttype'] != '0' && $aclObjectData['spiceaclobjecttype'] != '3')
                    continue;

                if ($this->aclObject->matchBean2Object($beanOrModuleName, $thisActivity, $aclObjectData)) {
                    foreach ($aclObjectData['objectfieldcontrols'] as $fieldName => $fieldControl) {
                        if ($fieldControl > $fieldControlArray[$fieldName]) {
                            $fieldControlArray[$fieldName] = $fieldControl;
                        }
                    }
                }
            }
        } else {
            foreach ($aclObject->getUserACLObjects($beanOrModuleName) as $aclObjectData) {
                if (array_search($thisActivity, $aclObjectData['objectactions']) === false)
                    continue;

                foreach ($aclObjectData['objectfieldcontrols'] as $fieldName => $fieldControl) {
                    $fieldControlArray[$fieldName] = $fieldControl;
                }
            }
        }

        return $fieldControlArray;
    }

    /**
     * fetches and caches the objectvalues
     *
     * @param $aclObjectId
     * @return array|mixed
     * @throws Exception
     */
    public function getACLObjectValues($aclObjectId){
        if(!isset($this->aclObjectValues[$aclObjectId])){
            $standardValues = DBManagerFactory::getInstance()->fetchAll("SELECT spiceaclobjectvalues.*, spiceaclmodulefields.name FROM spiceaclobjectvalues, spiceaclmodulefields WHERE spiceaclobjectvalues.spiceaclmodulefield_id = spiceaclmodulefields.id AND spiceaclobject_id='$aclObjectId'");
            $customValues = DBManagerFactory::getInstance()->fetchAll("SELECT spiceaclobjectvalues.*, spiceaclcustommodulefields.name FROM spiceaclobjectvalues, spiceaclcustommodulefields WHERE spiceaclobjectvalues.spiceaclmodulefield_id = spiceaclcustommodulefields.id AND spiceaclobject_id='$aclObjectId'");
            $this->aclObjectValues[$aclObjectId] = array_merge($standardValues ?: [], $customValues ?: []);
        }
        return $this->aclObjectValues[$aclObjectId];
    }
}
