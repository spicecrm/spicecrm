<?php

namespace SpiceCRM\includes\SpiceUI;

use stdClass;
use Psr\Http\Message\ServerRequestInterface;
use SpiceCRM\modules\Administration\AdministrationAccess;
use SpiceCRM\modules\SystemDeploymentCRs\SystemDeploymentCR;
use SpiceCRM\includes\authentication\AuthenticationController;
use SpiceCRM\includes\ErrorHandlers\DatabaseException;
use SpiceCRM\includes\ErrorHandlers\Exception;
use SpiceCRM\includes\ErrorHandlers\ForbiddenException;
use SpiceCRM\includes\SpiceBeans\BeanFactory;
use SpiceCRM\includes\SpiceBeans\SpiceModules;
use SpiceCRM\includes\SpiceCache\SpiceCache;
use SpiceCRM\includes\SpiceDictionary\database\DBManagerFactory;
use SpiceCRM\includes\SpiceFavorites\SpiceFavorites;
use SpiceCRM\includes\SpiceFTSManager\SpiceFTSActivityHandler;
use SpiceCRM\includes\SpiceFTSManager\SpiceFTSHandler;
use SpiceCRM\includes\SpiceFTSManager\SpiceFTSUtils;
use SpiceCRM\includes\SpiceUI\api\controllers\SpiceUIModulesController;
use SpiceCRM\includes\SugarObjects\SpiceConfig;
use SpiceCRM\includes\utils\SpiceUtils;
use SpiceCRM\modules\SpiceACL\SpiceACL;

class SpiceUIRESTHandler
{
    var $db;

    function __construct()
    {
        $db = DBManagerFactory::getInstance();
        $this->db = $db;
    }


    /**
     * @deprected move to controller
     */
    function getModuleRepository()
    {
        $retArray = [];
        $modules = $this->db->query("SELECT * FROM sysuimodulerepository UNION ALL SELECT * FROM sysuicustommodulerepository");
        while ($module = $this->db->fetchByAssoc($modules)) {
            $retArray[$module['id']] = [
                'id' => $module['id'],
                'path' => $module['path'],
                'module' => $module['module']
            ];
        }

        return $retArray;
    }

    /**
     * @deprectaed moved to controller
     *
     * @return array
     */
    function getComponents()
    {
        $retArray = [];
        $components = $this->db->query("SELECT * FROM sysuiobjectrepository UNION ALL SELECT * FROM sysuicustomobjectrepository");
        while ($component = $this->db->fetchByAssoc($components)) {
            $retArray[$component['object']] = [
                'path' => $component['path'],
                'component' => $component['component'],
                'module' => $component['module'],
                'componentconfig' => json_decode(str_replace(["\r", "\n", "\t", "&#039;", "'"], ['', '', '', '"', '"'], html_entity_decode($component['componentconfig'])), true) ?: []
            ];
        }

        return $retArray;
    }

    /**
     * @deprectaed ... moved to modulesController
     *
     * @return array
     */
    function getModules()
    {

        $globalModuleList = SpiceModules::getInstance()->getModuleList();
        $current_user = AuthenticationController::getInstance()->getCurrentUser();

        SpiceACL::getInstance()->filterModuleList($globalModuleList);

        $retArray = [];

        $dbresult = $this->db->query("SELECT * FROM sysmodules UNION SELECT * FROM syscustommodules");
        while ($m = $this->db->fetchByAssoc($dbresult)) {
            // check if we have the module or if it has been filtered out
            if (!$m['acl'] || $current_user->is_admin || array_search($m['module'], $globalModuleList) !== false)
                $modules[$m['module']] = $m;
        }

        foreach ($modules as $module) {

            // load custom lists for the module
            $listArray = [];
            $lists = $this->db->query("SELECT * FROM sysmodulelists WHERE module='" . $module['module'] . "' AND (created_by_id = '$current_user->id' OR global = 1)");
            while ($list = $this->db->fetchByAssoc($lists))
                $listArray[] = $list;

            // get acls for the module
            $aclArray = [];
            $seed = BeanFactory::getBean($module['module']);
            if ($seed) {
                $aclActions = ['list', 'listrelated', 'view', 'delete', 'edit', 'create', 'export', 'import'];
                foreach ($aclActions as $aclAction) {
                    // $aclArray[$aclAction] = $seed->ACLAccess($aclAction);
                    $aclArray[$aclAction] = SpiceACL::getInstance()->checkAccess($module['module'], $aclAction, true);
                }
            } else {
                $aclArray['list'] = true;
            }

            // check if we have any ACL right
            if ($aclArray['list'] || $aclArray['view'] || $aclArray['edit']) {
                $retArray[$module['module']] = [
                    'icon' => $module['icon'],
                    'actionset' => $module['actionset'],
                    'module' => $module['module'],
                    'module_label' => $module['module_label'],
                    'singular' => $module['singular'],
                    'singular_label' => $module['singular_label'],
                    'track' => $module['track'],
                    'visible' => $module['visible'] ? true : false,
                    'audited' => $seed ? $seed->is_AuditEnabled() : false,
                    'tagging' => SpiceModules::getInstance()->taggingActive($module['module']),
                    'workflow' => (bool)SpiceModules::getInstance()->getModuleDetails($module['module'])['workflow'],
                    'duplicatecheck' => $module['duplicatecheck'],
                    'favorites' => $module['favorites'],
                    'listtypes' => $listArray,
                    'acl' => $aclArray,
                    'ftsactivities' => SpiceFTSActivityHandler::checkActivities($module['module']),
                    'ftsgeo' => SpiceFTSHandler::checkGeo($module['module'])
                ];
            }
        }

        return $retArray;
    }

    /**
     * @deprectaed .. moved to controller
     *
     * http://localhost/spicecrm_dev/KREST/spiceui/core/components
     * @return array
     */
    function getComponentSets()
    {
        $retArray = [];
        $componentsets = $this->db->query("SELECT sysuicomponentsetscomponents.*, sysuicomponentsets.id cid, sysuicomponentsets.name, sysuicomponentsets.module, sysuicomponentsets.package componentsetpackage, sysuicomponentsets.version componentsetversion FROM sysuicomponentsets LEFT JOIN sysuicomponentsetscomponents ON sysuicomponentsetscomponents.componentset_id = sysuicomponentsets.id ORDER BY componentset_id, sequence");

        while ($componentset = $this->db->fetchByAssoc($componentsets)) {

            if (!isset($retArray[$componentset['cid']])) {
                $retArray[$componentset['cid']] = [
                    'id' => $componentset['cid'],
                    'name' => $componentset['name'],
                    'package' => $componentset['componentsetpackage'],
                    'version' => $componentset['componentsetversion'],
                    'module' => $componentset['module'] ?: '*',
                    'type' => 'global',
                    'items' => []
                ];
            }

            $retArray[$componentset['componentset_id']]['items'][] = [
                'id' => $componentset['id'],
                'sequence' => $componentset['sequence'],
                'component' => $componentset['component'],
                'package' => $componentset['package'],
                //'componentconfig' => json_decode(str_replace(array("\r", "\n", "&#039;"), array('', '', '"'), html_entity_decode($componentset['componentconfig'], ENT_QUOTES)), true) ?: new \stdClass()
                'componentconfig' => json_decode(str_replace(["\r", "\n", "&#039;", "'"], ['', '', '"', '"'], $componentset['componentconfig']), true) ?: []
            ];
        }

        $componentsets = $this->db->query("SELECT sysuicustomcomponentsetscomponents.*, sysuicustomcomponentsets.id cid, sysuicustomcomponentsets.name, sysuicustomcomponentsets.module, sysuicustomcomponentsets.package componentsetpackage FROM sysuicustomcomponentsets LEFT JOIN sysuicustomcomponentsetscomponents ON sysuicustomcomponentsetscomponents.componentset_id = sysuicustomcomponentsets.id ORDER BY componentset_id, sequence");

        while ($componentset = $this->db->fetchByAssoc($componentsets)) {

            if (!isset($retArray[$componentset['cid']])) {
                $retArray[$componentset['cid']] = [
                    'id' => $componentset['cid'],
                    'name' => $componentset['name'],
                    'package' => $componentset['componentsetpackage'],
                    'module' => $componentset['module'] ?: '*',
                    'type' => 'custom',
                    'items' => []
                ];
            }

            $retArray[$componentset['cid']]['items'][] = [
                'id' => $componentset['id'],
                'sequence' => $componentset['sequence'],
                'component' => $componentset['component'],
                'package' => $componentset['package'],
                'componentconfig' => json_decode(str_replace(["\r", "\n", "&#039;", "'"], ['', '', '"', '"'], $componentset['componentconfig']), true) ?: []
            ];
        }
        return $retArray;
    }

    /**
     * @throws ForbiddenException
     * @throws \Exception
     */
    function setComponentSets($data, ?ServerRequestInterface $request = null): bool
    {
        $db = DBManagerFactory::getInstance();

        AdministrationAccess::checkAdministrator($request);

        foreach ($data['add'] as $componentsetId => $componentsetData) {

            $componentsetItemTable = "sysui" . ($componentsetData['type'] == 'custom' ? 'custom' : '') . "componentsetscomponents";

            self::insertComponentset($componentsetId, $componentsetData);

            foreach ($componentsetData['items'] as $componentsetItem) {

                self::insertComponentsetItem($componentsetItem, $componentsetId, $componentsetData, $componentsetItemTable);
            }
        }

        // handle the update
        foreach ($data['update'] as $componentsetId => $componentsetData) {

            $componentsetTable = "sysui" . ($componentsetData['type'] == 'custom' ? 'custom' : '') . "componentsets";
            $name = $componentsetData['module'] . "/" . $componentsetData['name'];

            $existingSet = $db->fetchByAssoc($db->query("SELECT * FROM $componentsetTable WHERE id='$componentsetId'"));

            // update the componentset
            if ($existingSet && SystemDeploymentCR::hasChanged($existingSet, $componentsetData, ['name', 'package', 'version'])) {

                $data = [
                    'name' => $componentsetData['name'],
                    'package' => $componentsetData['package'],
                    'version' => $componentsetData['version'],
                ];

                SystemDeploymentCR::writeDBEntry($componentsetTable, $componentsetId, $data, $name, SystemDeploymentCR::ACTION_UPDATE);

            } else if (!$existingSet) {

                self::insertComponentset($componentsetId, $componentsetData);

            }

            self::setComponentsetItems($componentsetId, $componentsetData);
        }

        SpiceCache::clear('spiceComponentSets');

        return true;
    }

    /**
     * set componentset items
     * @throws Exception | \Exception
     */
    private static function setComponentsetItems(string $componentsetId, array $componentsetData)
    {
        $db = DBManagerFactory::getInstance();

        $componentsetItemTable = "sysui" . ($componentsetData['type'] == 'custom' ? 'custom' : '') . "componentsetscomponents";
        $name = $componentsetData['module'] . "/" . $componentsetData['name'];

        // get all componentset components
        $query = $db->query("SELECT * FROM $componentsetItemTable WHERE componentset_id = '$componentsetId'");

        while ($existingItem = $db->fetchByAssoc($query)) {

            $componentsetItem = null;

            // check if the existing item exists in the update array
            $existingItemInPostData = false;

            foreach ($componentsetData['items'] as $index => $componentsetItem) {
                if ($componentsetItem['id'] == $existingItem['id']) {

                    $componentsetItem = $componentsetData['items'][$index];
                    // remove the item from items array
                    unset($componentsetData['items'][$index]);
                    $existingItemInPostData = true;
                    break;
                }
            }

            // prepare for check
            $existingItem['componentconfig'] = json_decode($existingItem['componentconfig']);

            // if we have the entry
            if ($existingItemInPostData && SystemDeploymentCR::hasChanged($existingItem, $componentsetItem, ['sequence', 'component', 'componentconfig', 'version', 'package'])) {

                $data = [
                    'sequence' => $componentsetItem['sequence'],
                    'componentconfig' => json_encode($componentsetItem['componentconfig'] ?: new stdClass()),
                    'package' => $componentsetItem['package'],
                    'version' => $componentsetItem['version']
                ];

                $name = $name . '/' . $componentsetItem['component'];

                SystemDeploymentCR::writeDBEntry($componentsetItemTable, $existingItem['id'], $data, $name, SystemDeploymentCR::ACTION_UPDATE);

            } else if (!$existingItemInPostData) {

                $name = $name . '/' . $existingItem['component'];

                SystemDeploymentCR::deleteDBEntry($componentsetItemTable, $existingItem['id'], $name);
            }
        }

        // add all items
        foreach ($componentsetData['items'] as $componentsetItem) {

            self::insertComponentsetItem($componentsetItem, $componentsetId, $componentsetData, $componentsetItemTable);
        }
    }

    /**
     * insert componentset item
     * @param array $componentsetItem
     * @param string $componentsetId
     * @param array $componentsetData
     * @param string $componentsetItemTable
     * @throws Exception|\Exception
     */
    private static function insertComponentsetItem(array $componentsetItem, string $componentsetId, array $componentsetData, string $componentsetItemTable)
    {
        $dbData = [
            'id' => $componentsetItem['id'],
            'componentset_id' => $componentsetId,
            'component' => $componentsetItem['component'],
            'sequence' => $componentsetItem['sequence'],
            'componentconfig' => json_encode($componentsetItem['componentconfig'] ?: new stdClass()),
            'package' => $componentsetItem['package'],
            'version' => $componentsetItem['version']
        ];

        $name = $componentsetData['module'] . "/" . $componentsetData['name'] . '/' . $componentsetItem['component'];

        SystemDeploymentCR::writeDBEntry($componentsetItemTable, $componentsetItem['id'], $dbData, $name, SystemDeploymentCR::ACTION_INSERT);
    }

    /**
     * insert componentset item
     * @param string $componentsetId
     * @param array $componentsetData
     * @throws \Exception
     */
    private static function insertComponentset(string $componentsetId, array $componentsetData)
    {
        $tableName = "sysui" . ($componentsetData['type'] == 'custom' ? 'custom' : '') . "componentsets";

        $dbData = [
            'id' => $componentsetId,
            'module' => $componentsetData['module'],
            'name' => $componentsetData['name'],
            'package' => $componentsetData['package'],
            'version' => $componentsetData['version']
        ];

        $name = $componentsetData['module'] . "/" . $componentsetData['name'];

        SystemDeploymentCR::writeDBEntry($tableName, $componentsetId, $dbData, $name, SystemDeploymentCR::ACTION_INSERT);
    }

    /**
     * @param $params
     * @return bool
     * @throws \Exception
     */
    function deleteComponentset($params, ?ServerRequestInterface $request = null): bool
    {
        $db = DBManagerFactory::getInstance();
        AdministrationAccess::checkAdministrator($request);

        $componentsetComponentsTable = strpos($params['table'], 'custom') ? 'sysuicustomcomponentsetscomponents' : 'sysuicomponentsetscomponents';
        $componentsetComponentsQuery = "SELECT id FROM {$componentsetComponentsTable} WHERE componentset_id = '{$params['id']}'";
        $queryResult = $db->query($componentsetComponentsQuery);

        SystemDeploymentCR::deleteDBEntry($params['table'], $params['id'], $params['table']);

        while ($row = $db->fetchByAssoc($queryResult)) {
            SystemDeploymentCR::deleteDBEntry($componentsetComponentsTable, $row['id'], $componentsetComponentsTable);
        }

        SpiceCache::clear('spiceComponentSets');

        return true;
    }

    /**
     * @deprected .. moved to controller
     *
     * @return array
     */
    function getActionSets()
    {
        $retArray = [];
        $actionsets = $this->db->query("SELECT sysuiactionsetitems.*, sysuiactionsets.module, sysuiactionsets.name  FROM sysuiactionsetitems, sysuiactionsets WHERE sysuiactionsets.id = sysuiactionsetitems.actionset_id ORDER BY actionset_id, sequence");
        while ($actionset = $this->db->fetchByAssoc($actionsets)) {

            if (!isset($retArray[$actionset['actionset_id']])) {
                $retArray[$actionset['actionset_id']] = [
                    'id' => $actionset['actionset_id'],
                    'name' => $actionset['name'],
                    'module' => $actionset['module'],
                    'type' => 'global',
                    'actions' => []
                ];
            }


            $retArray[$actionset['actionset_id']]['actions'][] = [
                'id' => $actionset['id'],
                'action' => $actionset['action'],
                'component' => $actionset['component'],
                'singlebutton' => $actionset['singlebutton'],
                'actionconfig' => json_decode(str_replace(["\r", "\n", "\t", "&#039;", "'"], ['', '', '', '"', '"'], html_entity_decode($actionset['actionconfig'])), true) ?: []
            ];
        }

        $actionsets = $this->db->query("SELECT sysuicustomactionsetitems.*, sysuicustomactionsets.module, sysuicustomactionsets.name  FROM sysuicustomactionsetitems, sysuicustomactionsets WHERE sysuicustomactionsets.id = sysuicustomactionsetitems.actionset_id ORDER BY actionset_id, sequence");
        while ($actionset = $this->db->fetchByAssoc($actionsets)) {

            if (!isset($retArray[$actionset['actionset_id']])) {
                $retArray[$actionset['actionset_id']] = [
                    'id' => $actionset['actionset_id'],
                    'name' => $actionset['name'],
                    'module' => $actionset['module'],
                    'type' => 'custom',
                    'actions' => []
                ];
            }


            $retArray[$actionset['actionset_id']]['actions'][] = [
                'id' => $actionset['id'],
                'action' => $actionset['action'],
                'component' => $actionset['component'],
                'singlebutton' => $actionset['singlebutton'],
                'actionconfig' => json_decode(str_replace(["\r", "\n", "\t", "&#039;", "'"], ['', '', '', '"', '"'], html_entity_decode($actionset['actionconfig'])), true) ?: []
            ];
        }

        return $retArray;
    }

    /**
     *
     * @deprectaed .. moved to controller
     *
     * @return array
     */
    function getSysRoles()
    {
        $current_user = AuthenticationController::getInstance()->getCurrentUser();

        $roleids = [];
        $retArray = [];
        if ($current_user->portal_only)
            $sysuiroles = $this->db->query("select * from (SELECT sysuiroles.*, sysuiuserroles.defaultrole FROM sysuiroles, sysuiuserroles WHERE sysuiroles.id = sysuiuserroles.sysuirole_id AND sysuiuserroles.user_id = '$current_user->id' UNION ALL SELECT sysuiroles.*, 0 defaultrole FROM sysuiroles WHERE sysuiroles.portaldefault = 1) roles order by name");
        else
            $sysuiroles = $this->db->query("select * from (SELECT sysuiroles.*, sysuiuserroles.defaultrole FROM sysuiroles, sysuiuserroles WHERE sysuiroles.id = sysuiuserroles.sysuirole_id AND sysuiuserroles.user_id = '$current_user->id' UNION ALL SELECT sysuiroles.*, 0 defaultrole FROM sysuiroles WHERE sysuiroles.systemdefault = 1) roles order by name");
        while ($sysuirole = $this->db->fetchByAssoc($sysuiroles)) {
            if (array_search($sysuirole['id'], $roleids) === false) {
                $retArray[] = $sysuirole;
                $roleids[] = $sysuirole['id'];
            }
        }

        // same for custom
        if ($current_user->portal_only)
            $sysuiroles = $this->db->query("select * from (SELECT sysuicustomroles.*, sysuiuserroles.defaultrole FROM sysuicustomroles, sysuiuserroles WHERE sysuicustomroles.id = sysuiuserroles.sysuirole_id AND sysuiuserroles.user_id = '$current_user->id' UNION ALL SELECT sysuicustomroles.*, 0 defaultrole FROM sysuicustomroles WHERE sysuicustomroles.portaldefault = 1) roles order by name");
        else
            $sysuiroles = $this->db->query("select * from (SELECT sysuicustomroles.*, sysuiuserroles.defaultrole FROM sysuicustomroles, sysuiuserroles WHERE sysuicustomroles.id = sysuiuserroles.sysuirole_id AND sysuiuserroles.user_id = '$current_user->id' UNION ALL SELECT sysuicustomroles.*, 0 defaultrole FROM sysuicustomroles WHERE sysuicustomroles.systemdefault = 1) roles order by name");
        while ($sysuirole = $this->db->fetchByAssoc($sysuiroles)) {
            if (array_search($sysuirole['id'], $roleids) === false) {
                $retArray[] = $sysuirole;
                $roleids[] = $sysuirole['id'];
            }
        }

        return $retArray;
    }

    function getAllRoles($userId)
    {
        $current_user = AuthenticationController::getInstance()->getCurrentUser();

        $roleids = [];
        $allRoles = [];
        $userRoles = [];

        $userroles = $this->db->query("SELECT user_id, sysuirole_id, defaultrole FROM sysuiuserroles WHERE user_id = '$userId'");
        while ($userrole = $this->db->fetchByAssoc($userroles))
            $userRoles[] = $userrole;

        if ($current_user->portal_only)
            $sysuiroles = $this->db->query("SELECT * FROM sysuiroles WHERE portaldefault = 1 ORDER BY name");
        else
            $sysuiroles = $this->db->query("SELECT * FROM sysuiroles ORDER BY name");

        while ($sysuirole = $this->db->fetchByAssoc($sysuiroles)) {
            if (array_search($sysuirole['id'], $roleids) === false) {
                $allRoles[] = $sysuirole;
                $roleids[] = $sysuirole['id'];
            }
        }

        // same for custom
        if ($current_user->portal_only)
            $sysuiroles = $this->db->query("SELECT * FROM sysuicustomroles WHERE portaldefault = 1 ORDER BY name");
        else
            $sysuiroles = $this->db->query("SELECT * FROM sysuicustomroles ORDER BY name");

        while ($sysuirole = $this->db->fetchByAssoc($sysuiroles)) {
            if (array_search($sysuirole['id'], $roleids) === false) {
                $allRoles[] = array_merge($sysuirole, ['custom' => true]);
                $roleids[] = $sysuirole['id'];
            }
        }

        return ['userRoles' => $userRoles, 'allRoles' => $allRoles];
    }

    function setUserRole($args)
    {
        $user_id = $args['userid'];
        $sysuirole_id = $args['roleid'];
        $retArray = [];

        switch ($args['action']) {
            case 'new':
                $guid = SpiceUtils::createGuid();
                $entry = $this->db->fetchByAssoc($this->db->query("SELECT * FROM sysuiuserroles WHERE sysuirole_id = '$sysuirole_id' AND user_id = '$user_id'"));
                if (!$entry) {
                    $insertData = [
                        'id' => $guid,
                        'user_id' => $user_id,
                        'sysuirole_id' => $sysuirole_id,
                        'defaultrole' => 0
                    ];
                    $this->db->insertQuery('sysuiuserroles', $insertData);
                    $retArray = ['status' => 'success', 'roleId' => $sysuirole_id];
                } else
                    $retArray = ['status' => 'error', 'message' => 'Role already assigned.'];
                break;
            case 'default':
                $this->db->updateQuery('sysuiuserroles', ['user_id' => $user_id], ['defaultrole' => 0]);
                $this->db->updateQuery('sysuiuserroles', ['user_id' => $user_id, 'sysuirole_id' => $sysuirole_id], ['defaultrole' => 1]);
                $retArray = ['status' => 'success'];
                break;
        }

        return $retArray;
    }

    function deleteUserRole($args)
    {
        $user_id = $args['userid'];
        $sysuirole_id = $args['roleid'];
        $entry = $this->db->fetchByAssoc($this->db->query("SELECT * FROM sysuiuserroles WHERE sysuirole_id = '$sysuirole_id' AND user_id = '$user_id'"));
        if (!$entry)
            return ['status' => 'error', 'message' => 'Role not found'];
        $delPks = ['user_id' => $user_id, 'sysuirole_id' => $sysuirole_id];
        $this->db->deleteQuery('sysuiuserroles', $delPks);
        return ['status' => 'success'];

    }

    /**
     * @deprectaed ... moved to controller
     * @return array
     */
    function getSysRoleModules()
    {
        $current_user = AuthenticationController::getInstance()->getCurrentUser();

        $retArray = [];
        $modules = [];
        if ($current_user->portal_only)
            $sysuiroles = $this->db->query("select * from (SELECT sysuiroles.*, sysuiuserroles.defaultrole FROM sysuiroles, sysuiuserroles WHERE sysuiroles.id = sysuiuserroles.sysuirole_id AND sysuiuserroles.user_id = '$current_user->id' UNION ALL SELECT sysuiroles.*, 0 defaultrole FROM sysuiroles WHERE sysuiroles.portaldefault = 1) roles order by name");
        else
            $sysuiroles = $this->db->query("select * from (SELECT sysuiroles.*, sysuiuserroles.defaultrole FROM sysuiroles, sysuiuserroles WHERE sysuiroles.id = sysuiuserroles.sysuirole_id AND sysuiuserroles.user_id = '$current_user->id' UNION ALL SELECT sysuiroles.*, 0 defaultrole FROM sysuiroles WHERE sysuiroles.systemdefault = 1) roles order by name");
        while ($sysuirole = $this->db->fetchByAssoc($sysuiroles)) {
            if (isset($retArray[$sysuirole['id']])) continue;
            $sysuirolemodules = $this->db->query("SELECT * FROM sysuirolemodules WHERE sysuirole_id in ('*', '" . $sysuirole['id'] . "') ORDER BY sequence");
            while ($sysuirolemodule = $this->db->fetchByAssoc($sysuirolemodules)) {
                $retArray[$sysuirole['id']][] = $sysuirolemodule;
            }

            // get potential custom modules added to the role
            $sysuirolemodules = $this->db->query("SELECT * FROM sysuicustomrolemodules WHERE sysuirole_id in ('*', '" . $sysuirole['id'] . "') ORDER BY sequence");
            while ($sysuirolemodule = $this->db->fetchByAssoc($sysuirolemodules)) {
                $retArray[$sysuirole['id']][] = $sysuirolemodule;
            }
        }

        // same for custom
        if ($current_user->portal_only)
            $sysuiroles = $this->db->query("select * from (SELECT sysuicustomroles.*, sysuiuserroles.defaultrole FROM sysuicustomroles, sysuiuserroles WHERE sysuicustomroles.id = sysuiuserroles.sysuirole_id AND sysuiuserroles.user_id = '$current_user->id' UNION SELECT sysuicustomroles.*, 0 defaultrole FROM sysuicustomroles WHERE sysuicustomroles.portaldefault = 1) roles order by name");
        else
            $sysuiroles = $this->db->query("select * from (SELECT sysuicustomroles.*, sysuiuserroles.defaultrole FROM sysuicustomroles, sysuiuserroles WHERE sysuicustomroles.id = sysuiuserroles.sysuirole_id AND sysuiuserroles.user_id = '$current_user->id' UNION SELECT sysuicustomroles.*, 0 defaultrole FROM sysuicustomroles WHERE sysuicustomroles.systemdefault = 1) roles order by name");
        while ($sysuirole = $this->db->fetchByAssoc($sysuiroles)) {
            // if (isset($retArray[$sysuirole['id']])) continue;
            $sysuirolemodules = $this->db->query("SELECT * FROM sysuicustomrolemodules WHERE sysuirole_id in ('*', '" . $sysuirole['id'] . "') ORDER BY sequence");
            while ($sysuirolemodule = $this->db->fetchByAssoc($sysuirolemodules)) {
                $retArray[$sysuirole['id']][] = $sysuirolemodule;
            }
        }

        foreach ($retArray as $sysuiroleid => &$sysuirolemodules) {
            usort($retArray[$sysuiroleid], function($a, $b) {
                return (int) $a['sequence'] > (int) $b['sequence'] ? 1 : -1;
            });
        }

        return $retArray;
    }


    /**
     * @return array
     * @deprecated moved to controller
     *
     */
    function getSysCopyRules()
    {
        $retArray = [];
        $sysuirules = $this->db->query("SELECT * FROM sysuicopyrules");
        while ($sysuirule = $this->db->fetchByAssoc($sysuirules)) {
            $retArray[$sysuirule['frommodule']][$sysuirule['tomodule']][] = [
                'fromfield' => $sysuirule['fromfield'],
                'tofield' => $sysuirule['tofield'],
                'fixedvalue' => $sysuirule['fixedvalue'],
                'calculatedvalue' => $sysuirule['calculatedvalue'],
                'params' => $sysuirule['params']
            ];
        }

        $sysuirules = $this->db->query("SELECT * FROM sysuicustomcopyrules");
        while ($sysuirule = $this->db->fetchByAssoc($sysuirules)) {
            $retArray[$sysuirule['frommodule']][$sysuirule['tomodule']][] = [
                'fromfield' => $sysuirule['fromfield'],
                'tofield' => $sysuirule['tofield'],
                'fixedvalue' => $sysuirule['fixedvalue'],
                'calculatedvalue' => $sysuirule['calculatedvalue'],
                'params' => $sysuirule['params']
            ];
        }

        return $retArray;
    }

    /**
     * @deprectaed moved to controller
     *
     * @return array
     */
    function getComponentDefaultConfigs()
    {
        $retArray = [];
        $componentconfigs = $this->db->query("SELECT * FROM sysuicomponentdefaultconf");
        while ($componentconfig = $this->db->fetchByAssoc($componentconfigs)) {
            $retArray[$componentconfig['component']][trim($componentconfig['role_id'])] = json_decode(str_replace(["\r", "\n", "\t", "&#039;", "'"], ['', '', '', '"', '"'], html_entity_decode($componentconfig['componentconfig'])), true) ?: [];
        }

        $componentconfigs = $this->db->query("SELECT * FROM sysuicustomcomponentdefaultconf");
        while ($componentconfig = $this->db->fetchByAssoc($componentconfigs)) {
            $retArray[$componentconfig['component']][trim($componentconfig['role_id'])] = json_decode(str_replace(["\r", "\n", "\t", "&#039;", "'"], ['', '', '', '"', '"'], html_entity_decode($componentconfig['componentconfig'])), true) ?: [];
        }

        return $retArray;
    }

    /**
     * @deprectaed moved to controller
     *
     * @return array
     */
    function getComponentModuleConfigs()
    {
        $retArray = [];
        $componentconfigs = $this->db->query("SELECT * FROM sysuicomponentmoduleconf");
        while ($componentconfig = $this->db->fetchByAssoc($componentconfigs)) {
            $retArray[$componentconfig['module']][$componentconfig['component']][trim($componentconfig['role_id'])] = json_decode(str_replace(["\r", "\n", "\t", "&#039;", "'"], ['', '', '', '"', '"'], html_entity_decode($componentconfig['componentconfig'])), true) ?: [];
        }

        $componentconfigs = $this->db->query("SELECT * FROM sysuicustomcomponentmoduleconf");
        while ($componentconfig = $this->db->fetchByAssoc($componentconfigs)) {
            $retArray[$componentconfig['module']][$componentconfig['component']][trim($componentconfig['role_id'])] = json_decode(str_replace(["\r", "\n", "\t", "&#039;", "'"], ['', '', '', '"', '"'], html_entity_decode($componentconfig['componentconfig'])), true) ?: [];
        }

        return $retArray;
    }

    /**
     * returns the component module config of the component, role and module, false if none exists
     * @param array{component?: string, role_id?: string, module?: string, type?: string} $params type custom checks the custom table
     * @return array|false
     * @throws \Exception
     */
    function checkComponentModuleAlreadyExists($params)
    {
        return $this->findConfigRow('sysuicomponentmoduleconf', 'sysuicustomcomponentmoduleconf', ($params['type'] ?? '') === 'custom', [
            'component' => $params['component'] ?? '',
            'role_id' => $params['role_id'] ?? '',
            'module' => $params['module'] ?? '',
        ]);
    }

    /**
     * returns the component default config of the component and role, false if none exists
     * @param array{component?: string, role_id?: string, type?: string} $params type custom checks the custom table
     * @return array|false
     * @throws \Exception
     */
    function checkComponentDefaultAlreadyExists(array $params): false|array
    {
        return $this->findConfigRow('sysuicomponentdefaultconf', 'sysuicustomcomponentdefaultconf', ($params['type'] ?? '') === 'custom', [
            'component' => $params['component'] ?? '',
            'role_id' => $params['role_id'] ?? '',
        ]);
    }

    /**
     * returns the fieldset of the module (global for all modules) with the name, false if none exists
     * @param array{module?: string, name?: string, type?: string} $params type custom checks the custom table
     * @return array|false
     * @throws \Exception
     */
    function checkFieldSetAlreadyExists($params)
    {
        $module = ($params['module'] ?? '') === 'global' ? '*' : ($params['module'] ?? '');

        return $this->findConfigRow('sysuifieldsets', 'sysuicustomfieldsets', ($params['type'] ?? '') === 'custom', [
            'module' => $module,
            'name' => $params['name'] ?? '',
        ]);
    }

    /**
     * returns the first row of the global or custom config table matching all conditions, false if none matches; the table is one of the two given names and every value is quoted
     * @param string $globalTable
     * @param string $customTable
     * @param bool $isCustom
     * @param array<string, string> $conditions column => value
     * @return array|false
     * @throws \Exception
     */
    private function findConfigRow(string $globalTable, string $customTable, bool $isCustom, array $conditions): array|false
    {
        $where = [];
        foreach ($conditions as $column => $value) {
            $where[] = "$column = '" . $this->db->quote((string)$value) . "'";
        }

        $table = $isCustom ? $customTable : $globalTable;

        return $this->db->fetchByAssoc($this->db->query("SELECT * FROM $table WHERE " . implode(' AND ', $where)));
    }

    /**
     * @return mixed
     * @deprecated moved to controller
     *
     */
    function getFieldDefs($modules)
    {
        $retArray = [
            'fielddefs' => [],
            'fieldtypemappings' => $this->getFieldDefMapping(),
            'fieldstatusnetworks' => SpiceUIModulesController::getModuleStatusNetworks()
        ];
        foreach ($modules as $module) {
            $seed = BeanFactory::getBean($module);
            $retArray['fielddefs'][$module] = $seed->field_defs;
            $indexProperties = SpiceFTSUtils::getBeanIndexProperties($module);
            if ($indexProperties) {
                foreach ($indexProperties as $indexProperty) {
                    if ($indexProperty['index'] == 'analyzed' && $indexProperty['duplicatecheck'] && isset($retArray['fielddefs'][$module][$indexProperty['indexfieldname']])) {
                        $retArray['fielddefs'][$module][$indexProperty['indexfieldname']]['duplicatecheck'] = true;
                    }
                }
            }
        }

        return $retArray;
    }

    /**
     * @return array
     * @deprecated moved to controller
     *
     */
    private function getStatusNetworks()
    {
        $db = DBManagerFactory::getInstance();
        $retArray = [];

        // check custom first
        if ($db->tableExists('systcustomstatusnetworks')) { // for BWC
            $statuscustomnetworks = $db->query("SELECT * FROM systcustomstatusnetworks ORDER BY domain, status_priority");
            while ($statusnetwork = $db->fetchByAssoc($statuscustomnetworks)) {
                $retArray[$statusnetwork['domain']][] = $statusnetwork;
            }
        }

        // skip core domains if any found in custom
        $customizedDomains = array_keys($retArray);

        $statusnetworks = $db->query("SELECT * FROM syststatusnetworks ORDER BY domain, status_priority");
        while ($statusnetwork = $db->fetchByAssoc($statusnetworks)) {
            if (!in_array($statusnetwork['domain'], $customizedDomains)) {
                $retArray[$statusnetwork['domain']][] = $statusnetwork;
            }
        }
        return $retArray;
    }

    /**
     * VALIDATIONs
     */

    public function setModelValidation(array $data)
    {
        $failed = false;

        $sql = "INSERT IGNORE INTO sysuimodelvalidations SET
                  id = '{$data['id']}',
                  name = '{$data['name']}',
                  module = '{$data['module']}',
                  onevents = '" . $this->db->quote($data['onevents']) . "',
                  active = " . (int)$data['active'] . ",
                  logicoperator = '{$data['logicoperator']}',
                  priority = " . (int)$data['priority'] . ",
                  deleted = " . (int)$data['deleted'] . "
                ON DUPLICATE KEY UPDATE
                  name = '{$data['name']}',
                  module = '{$data['module']}',
                  onevents = '" . $this->db->quote($data['onevents']) . "',
                  active = " . (int)$data['active'] . ",
                  logicoperator = '{$data['logicoperator']}',
                  priority = " . (int)$data['priority'] . ",
                  deleted = " . (int)$data['deleted'];
        if (!$this->db->query($sql)) {
            $failed = true;
            $error = 'INSERT INTO sysuimodelvalidations failed!';
        }

        if (!$failed) {
            foreach ($data['conditions'] as $con) {
                $sql = "INSERT IGNORE INTO sysuimodelvalidationconditions SET
                      id = '{$con['id']}',
                      sysuimodelvalidation_id = '{$con['sysuimodelvalidation_id']}',
                      fieldname = '{$con['fieldname']}',
                      comparator = '{$con['comparator']}',
                      valuations = '" . $this->db->quote($con['valuations']) . "',
                      onchange = '{$con['onchange']}',
                      deleted = " . (int)$con['deleted'] . "
                    ON DUPLICATE KEY UPDATE
                      sysuimodelvalidation_id = '{$con['sysuimodelvalidation_id']}',
                      fieldname = '{$con['fieldname']}',
                      comparator = '{$con['comparator']}',
                      valuations = '" . $this->db->quote($con['valuations']) . "',
                      onchange = '{$con['onchange']}',
                      deleted = " . (int)$con['deleted'];
                if (!$this->db->query($sql)) {
                    $failed = true;
                    $error = 'INSERT INTO sysuimodelvalidationconditions failed!';
                }
            }

            foreach ($data['actions'] as $act) {
                $sql = "INSERT IGNORE INTO sysuimodelvalidationactions SET
                      id = '{$act['id']}',
                      sysuimodelvalidation_id = '{$act['sysuimodelvalidation_id']}',
                      fieldname = '{$act['fieldname']}',
                      action = '{$act['action']}',
                      params = '" . $this->db->quote(is_array($act['params']) ? json_encode($act['params']) : $act['params']) . "',
                      priority = " . (int)$act['priority'] . ",
                      deleted = " . (int)$act['deleted'] . "
                    ON DUPLICATE KEY UPDATE
                      sysuimodelvalidation_id = '{$act['sysuimodelvalidation_id']}',
                      fieldname = '{$act['fieldname']}',
                      action = '{$act['action']}',
                      params = '" . $this->db->quote(is_array($act['params']) ? json_encode($act['params']) : $act['params']) . "',
                      priority = " . (int)$act['priority'] . ",
                      deleted = " . (int)$act['deleted'];
                if (!$this->db->query($sql)) {
                    $failed = true;
                    $error = 'INSERT INTO sysuimodelvalidationactions failed!';
                }
            }
        }

        if ($failed) {
            var_dump($error);
            throw (new Exception($error))->setFatal(true);
        }

        // handle caching
        SpiceCache::clear('spiceModelValidations');
        return true;
    }

    /**
     * @return mixed
     * @deprecated can be deleted with next cleanup
     *
     */
    public function getAllModelValidations()
    {
        $sql = "SELECT id, module 
                FROM sysuimodelvalidations 
                WHERE deleted = 0 AND active = 1
                ORDER BY priority ASC";
        $res = $this->db->query($sql);
        while ($row = $this->db->fetchByAssoc($res)) {
            $return[$row['module']]['validations'][] = $this->getModelValidations($row['id']);
        }
        return $return;
    }

    public function getModuleModelValidations($module)
    {
        $sql = "SELECT id FROM sysuimodelvalidations 
                WHERE " . $this->db->quoteIdentifier('module') . " = '{$module}' AND deleted = 0 AND active = 1
                ORDER BY priority ASC";
        $res = $this->db->query($sql);
        while ($row = $this->db->fetchByAssoc($res)) {
            $return['validations'] = $this->getModelValidations($row['id']);
        }
        return $return;
    }

    public function getModelValidations($id)
    {
        $sql = "SELECT * FROM sysuimodelvalidations WHERE id = '{$id}'";
        $res = $this->db->query($sql);
        $return = $this->db->fetchByAssoc($res);
        if (!$return['logicoperator']) {
            $return['logicoperator'] = 'and';
        }
        if (json_decode($return['onevents'])) {
            $return['onevents'] = json_decode($return['onevents']);
        }

        $return['conditions'] = $return['actions'] = [];

        $sql = "SELECT * FROM sysuimodelvalidationconditions 
                WHERE sysuimodelvalidation_id = '{$return['id']}' AND deleted = 0";
        $res = $this->db->query($sql);
        while ($row = $this->db->fetchByAssoc($res)) {
            if (json_decode($row['valuations'])) {
                $row['valuations'] = json_decode($row['valuations']);
            }
            $return['conditions'][] = $row;
        }

        $sql = "SELECT * FROM sysuimodelvalidationactions 
                WHERE sysuimodelvalidation_id = '{$return['id']}' AND deleted = 0
                ORDER BY priority ASC";
        $res = $this->db->query($sql);
        while ($row = $this->db->fetchByAssoc($res))  // <--- fucking dont encode html entities...!!!
        {
            if (json_decode($row['params'])) {
                $row['params'] = json_decode($row['params']);
            }
            $return['actions'][] = $row;
        }

        return $return;
    }

    public function deleteModelValidation($id)
    {
        $sql = "UPDATE sysuimodelvalidations SET deleted = 1 WHERE id = '$id'";
        //$sql = "DELETE FROM sysuimodelvalidations WHERE id = '$id'";
        $res = $this->db->query($sql);

        $sql = "UPDATE sysuimodelvalidationconditions SET deleted = 1 WHERE sysuimodelvalidation_id = '$id'";
        //$sql = "DELETE FROM sysuimodelvalidationconditions WHERE sysuimodelvalidation_id = '$id'";
        $res = $this->db->query($sql);

        $sql = "UPDATE sysuimodelvalidationactions SET deleted = 1 WHERE sysuimodelvalidation_id = '$id'";
        //$sql = "DELETE FROM sysuimodelvalidationactions WHERE sysuimodelvalidation_id = '$id'";
        $res = $this->db->query($sql);

        return true;
    }

    /**
     * @deprectaed .. moved to controllers
     *
     * @return array
     *
     */
    public function getLibraries()
    {
        $return = [];
        $sql = "SELECT * FROM (SELECT * FROM sysuilibs UNION SELECT * FROM sysuicustomlibs) libs ORDER BY libs.libsequence ASC";
        $res = $this->db->query($sql);
        while ($row = $this->db->fetchByAssoc($res)) {
            $return[$row['name']][] = ['loaded' => false, 'src' => $row['src']];
        }

        return $return;
    }

    public function getServiceCategories()
    {
        $return = [];
        $sql = "SELECT * FROM sysservicecategories ORDER BY keyname ASC, name ASC";
        $res = $this->db->query($sql);
        while ($row = $this->db->fetchByAssoc($res)) {
            $return[$row['id']] = $row;
        }
        return $return;
    }

    public function getServiceCategoryTree()
    {
        $return = [];
        $sql = "SELECT cat.*, queue.name AS servicequeue_name 
                FROM sysservicecategories AS cat 
                LEFT JOIN servicequeues AS queue ON(queue.id = cat.servicequeue_id) 
                WHERE IFNULL(parent_id,'') = ''
                ORDER BY keyname ASC, cat.name ASC";
        $res = $this->db->query($sql);
        while ($row = $this->db->fetchByAssoc($res)) {
            $row['level'] = 0;
            $return[] = $this->getServiceCategoryChilds($row);
        }
        return $return;
    }

    private function getServiceCategoryChilds(&$cat)
    {
        $sql = "SELECT cat.*, queue.name AS servicequeue_name 
                FROM sysservicecategories AS cat 
                LEFT JOIN servicequeues AS queue ON(queue.id = cat.servicequeue_id) 
                WHERE parent_id = '" . $cat['id'] . "' 
                ORDER BY keyname ASC, cat.name ASC";
        $res = $this->db->query($sql);
        while ($row = $this->db->fetchByAssoc($res)) {
            $row['level'] = $cat['level'] + 1;
            $cat['categories'][] = $this->getServiceCategoryChilds($row);
        }
        return $cat;
    }

    public function setServiceCategoryTree($tree)
    {
        $sql = "TRUNCATE TABLE sysservicecategories";
        $this->db->query($sql);

        $categories = $this->flattenOutServiceCategoryTree($tree);
        //var_dump($tree, $categories);

        # start rewriting by looping through the tree...
        foreach ($categories as $cat) {
            $sql = "INSERT INTO sysservicecategories SET 
                      id = '" . $cat['id'] . "',
                      name = '" . $cat['name'] . "',
                      keyname = '" . $cat['keyname'] . "',
                      selectable = '" . $cat['selectable'] . "',
                      favorite = '" . $cat['favorite'] . "',
                      parent_id = '" . $cat['parent_id'] . "',
                      servicequeue_id = '" . $cat['servicequeue_id'] . "'";
            $this->db->query($sql);
        }
    }

    private function flattenOutServiceCategoryTree($tree)
    {
        $cats = [];
        foreach ($tree as $cat) {
            $cats[] = $cat;
            if ($cat['categories']) {
                $this->flattenOutServiceCategoryChildren($cat['categories'], $cats);
            }
        }
        return $cats;
    }

    private function flattenOutServiceCategoryChildren($childs, &$cats)
    {
        foreach ($childs as $cat) {
            $cats[] = $cat;
            if ($cat['categories']) {
                $this->flattenOutServiceCategoryChildren($cat['categories'], $cats);
            }
        }
    }

    /**
     * @deprecated
     * @return array
     * @throws DatabaseException
     */
    public function getSelectTrees()
    {
        $return = [];
        $sql = "SELECT * FROM sysselecttree_tree ORDER BY name ASC";
        $res = $this->db->query($sql);
        while ($row = $this->db->fetchByAssoc($res)) {
//           /* $return[$row['id']] = $row;*/
            array_push($return, $row);
        }
        return $return;
    }

    /**
     * @deprecated
     * @param $id
     * @return array
     * @throws DatabaseException
     */
    public function getSelectTreeList($id)
    {
        $return = [];
        $sql = "SELECT * FROM sysselecttree_fields 
                WHERE tree = '" . $id . "'
                ORDER BY keyname ASC, name ASC";
        $res = $this->db->query($sql);
        while ($row = $this->db->fetchByAssoc($res)) {
            $return[$row['id']] = $row;
        }
        return $return;
    }

    /**
     * @deprecated
     * @param $id
     * @return array
     * @throws DatabaseException
     */
    public function getSelectTree($id)
    {
        $return = [];
        $sql = "SELECT * FROM sysselecttree_fields 
                WHERE tree = '" . $id . "' 
                AND IFNULL(parent_id,'') = '' 
                ORDER BY name ASC";
        $res = $this->db->query($sql);
        while ($row = $this->db->fetchByAssoc($res)) {
            $row['level'] = 0;
            $return[] = $this->getSelectTreeChilds($row);
        }
        return $return;
    }

    /**
     * @deprecated
     * @param $cat
     * @return array
     * @throws DatabaseException
     */
    private function getSelectTreeChilds(&$cat)
    {
        $sql = "SELECT * FROM sysselecttree_fields 
                WHERE parent_id = '" . $cat['id'] . "' 
                ORDER BY keyname ASC, name ASC";
        $res = $this->db->query($sql);
        while ($row = $this->db->fetchByAssoc($res)) {
            $row['level'] = $cat['level'] + 1;
            $cat['childs'][] = $this->getSelectTreeChilds($row);
        }
        return $cat;
    }

    /**
     * @deprecated
     * @param $selecttree
     * @return bool
     * @throws ForbiddenException
     * @throws DatabaseException
     */
    public function setSelectTree($selecttree)
    {
        AdministrationAccess::checkAdministrator();
        $table = 'sysselecttree_fields';
        $sql = "DELETE FROM {$table} WHERE tree = '" . $selecttree[0]['tree'] . "'";
        $this->db->query($sql);
        $categories = $this->flattenOutSelectTree($selecttree);
        //var_dump($tree, $categories);
        # start rewriting by looping through the tree...
        foreach ($categories as $cat) {
            $insertData = [
                'id' => $cat['id'],
                'name' => $cat['name'],
                'keyname' => $cat['keyname'],
                'selectable' => $cat['selectable'],
                'favorite' => $cat['favorite'],
                'parent_id' => $cat['parent_id'],
                'tree' => $cat['tree']
            ];
            $this->db->insertQuery($table, $insertData);
        }
        return true;
    }

    private function flattenOutSelectTree($selecttree)
    {
        $cats = [];
        foreach ($selecttree as $cat) {
            $cats[] = $cat;
            if ($cat['childs']) {
                $this->flattenOutSelectTreeChildren($cat['childs'], $cats);
            }
        }
        return $cats;
    }

    private function flattenOutSelectTreeChildren($childs, &$cats)
    {
        foreach ($childs as $cat) {
            $cats[] = $cat;
            if ($cat['childs']) {
                $this->flattenOutSelectTreeChildren($cat['childs'], $cats);
            }
        }
    }

    /**
     * @deprecated
     * @param $tree
     * @return bool
     * @throws ForbiddenException
     */
    public function setTree($tree)
    {
        AdministrationAccess::checkAdministrator();
        $insertData = [
            'id' => $tree['id'],
            'name' => $tree['name'],
        ];
        $this->db->insertQuery('sysselecttree_tree', $insertData);
        return true;
    }


    function getFieldDefMapping()
    {
        $db = DBManagerFactory::getInstance();
        $mappingArray = [];

        $mappings = $db->query("SELECT * FROM sysuifieldtypemapping");
        while ($mapping = $db->fetchByAssoc($mappings)) {
            $mappingArray[$mapping['fieldtype']] = $mapping['component'];
        }

        $mappings = $db->query("SELECT * FROM sysuicustomfieldtypemapping");
        while ($mapping = $db->fetchByAssoc($mappings)) {
            $mappingArray[$mapping['fieldtype']] = $mapping['component'];
        }

        return $mappingArray;
    }


    /**
     * @deprectaed .. moved to trackers controller and loader
     *
     * @param string $module
     * @param int $limit
     * @return array
     */
    function getRecent($module = '', $limit = 5)
    {
        $current_user = AuthenticationController::getInstance()->getCurrentUser();
        $tracker = BeanFactory::getBean('Trackers');
        $history = $tracker->get_recently_viewed($current_user->id, $module ? [$module] : '', $limit);
        $recentItems = [];
        foreach ($history as $key => $row) {
            if (empty($history[$key]['module_name']) || empty($row['item_summary'])) {
                unset($history[$key]);
                continue;
            }

            $recentItems[] = $row;
        }
        return $recentItems;
    }

    /**
     * @return array
     * @deprecated
     *
     */
    function getFavorites()
    {
        return SpiceFavorites::getFavoritesRaw('', 0);
    }

    // for the listtypes
    function addListType($module, $params)
    {
        $current_user = AuthenticationController::getInstance()->getCurrentUser();
        $newGuid = SpiceUtils::createGuid();
        $insertData = array_merge([
            'id' => $newGuid,
            'created_by_id' => $current_user->id,
            'module' => $module,
        ],
            $params
        );
        $this->db->insertQuery('sysmodulelists', $insertData);
        return $insertData;
    }

    function setListType($id, $params)
    {
        # only dictionary fields of sysmodulelists are written, every value is quoted
        if (!empty($params)) $this->db->updateQuery('sysmodulelists', ['id' => $id], $params);
        return true;
    }

    function deleteListType($id)
    {
        $this->db->query("DELETE FROM sysmodulelists WHERE id = " . $this->db->quoted($id));
        return true;
    }

    function getAdminNavigation()
    {
        $current_user = AuthenticationController::getInstance()->getCurrentUser();
        $db = DBManagerFactory::getInstance();
        $navElements = [];

        if ($current_user->is_admin || SpiceACL::getInstance()->checkAccess('Administration', '*')) {
            $globalGroups = $db->query("SELECT id, name, label, sequence FROM sysuiadmingroups ORDER BY sequence ASC");
            $customGroups = $db->query("SELECT id, name, label, sequence FROM sysuicustomadmingroups ORDER BY sequence ASC");

            $groups = [];
            while ($group = $db->fetchByAssoc($globalGroups)) {
                $groups[] = array_merge($group, ['scope' => 'global']);
            }
            while ($group = $db->fetchByAssoc($customGroups)) {
                $groups[] = array_merge($group, ['scope' => 'custom']);
            }

            foreach ($groups as $group) {
                $groupComponents = [];
                $groupComponentsObjects = $db->query("SELECT id, adminaction, aclaction, sequence, component, componentconfig, admin_label, icon, readme FROM sysuiadmincomponents WHERE admingroup='{$group['name']}' UNION ALL SELECT id, adminaction, aclaction, sequence, component, componentconfig, admin_label, icon, readme FROM sysuicustomadmincomponents WHERE admingroup='{$group['name']}' ORDER BY sequence ASC");
                while ($groupComponent = $db->fetchByAssoc($groupComponentsObjects)) {
                    // chek that the user is either admin or has the proper adminisztration access right
                    if($current_user->is_admin || (!empty($groupComponent['aclaction']) && SpiceACL::getInstance()->checkAccess('Administration', $groupComponent['aclaction']))){
                        $groupComponent['componentconfig'] = json_decode(str_replace(["\r", "\n", "\t", "&#039;", "'"], ['', '', '', '"', '"'], html_entity_decode($groupComponent['componentconfig'])), true) ?: [];
                        $groupComponents[] = $groupComponent;
                    }
                }

                if (!empty($groupComponents)) {
                    $navElements[] = array_merge($group, ['groupcomponents' => $groupComponents]);
                }
            }
        }

        return $navElements;
    }

    function getAllModules()
    {
        $current_user = AuthenticationController::getInstance()->getCurrentUser();
        $db = DBManagerFactory::getInstance();

        $modules = [];
        $modulestmp = []; // CR1000442

        if ($current_user->is_admin) {
            $sysmodules = $db->query("SELECT * FROM sysmodules");
            while ($sysmodule = $db->fetchByAssoc($sysmodules)) {
                // CR1000442 enable custom data to override a core module definition
                // $modules[] = $sysmodule;
                $modulestmp[$sysmodule['module']] = $sysmodule;
            }
            $sysmodules = $db->query("SELECT * FROM syscustommodules");
            while ($sysmodule = $db->fetchByAssoc($sysmodules)) {
                // CR1000442 enable custom data to override a core module definition
                // $modules[] = $sysmodule;
                $modulestmp[$sysmodule['module']] = $sysmodule;
            }
        }

        // CR1000442 make $modulestmp to numeric array
        foreach ($modulestmp as $module => $moduledata) {
            $modules[] = $moduledata;
        }

        usort($modules, function ($a, $b) {
            return strcasecmp($a['module'], $b['module']);
        });

        return $modules;
    }


    public function getHtmlStyling()
    {
        $db = DBManagerFactory::getInstance();
        $response = ['stylesheets' => []];

        $dbResult = $db->query('SELECT id, name, csscode FROM sysuihtmlstylesheets WHERE inactive <> 1');
        while ($row = $db->fetchByAssoc($dbResult)) {
            $response['stylesheets'][$row['id']] = $row;
        }

        $dbResult = $db->query('SELECT id, name, inline, block, classes, styles, stylesheet_id, wrapper FROM sysuihtmlformats WHERE inactive <> 1 ORDER BY name');
        while ($row = $db->fetchByAssoc($dbResult)) {
            if (isset($response['stylesheets'][$row['stylesheet_id']])) {
                $response['stylesheets'][$row['stylesheet_id']]['formats'][] = $row;
            }
        }

        $response['stylesheetsToUse'] = isset(SpiceConfig::getInstance()->config['htmlStylesheetsToUse']) ? SpiceConfig::getInstance()->config['htmlStylesheetsToUse'] : (object)[];

        return $response;
    }

    /**
     * gets all asstes stored in the databasae
     *
     * @return void
     */
    public function getAssets()
    {
        $db = DBManagerFactory::getInstance();

        $assets = [];
        $assetsObj = $db->query("SELECT assetkey, assetvalue FROM sysuiassets");
        while ($asset = $db->fetchByAssoc($assetsObj)) {
            $assets[] = $asset;
        }
        return $assets;
    }

    /**
     * gets all asstes stored in the databasae
     *
     * @return void
     */
    public function setAssets($assets)
    {
        $db = DBManagerFactory::getInstance();

        foreach ($assets as $asset) {
            // check if we have the asset
            $asssetRecord = $db->fetchOne("SELECT id FROM sysuiassets WHERE assetkey='{$asset['assetkey']}'");
            $asset['id'] = $asssetRecord['id'] ?: SpiceUtils::createGuid();
            if($asset['assetvalue']) {
                // upsert it
                $db->upsertQuery('sysuiassets', ['id' => $asset['id'] ?: SpiceUtils::createGuid()], $asset);
            } elseif ($asssetRecord['id']) {
                // delete it
                $db->query("DELETE FROM sysuiassets WHERE id='{$asssetRecord['id']}'");
            }
        }
        return $this->getAssets();
    }
}
