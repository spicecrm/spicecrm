<?php

namespace SpiceCRM\includes\SpiceUI\api\controllers;

use SpiceCRM\includes\authentication\AuthenticationController;
use SpiceCRM\includes\ErrorHandlers\Exception;
use SpiceCRM\includes\SpiceBeans\BeanFactory;
use SpiceCRM\includes\SpiceBeans\SpiceModules;
use SpiceCRM\includes\SpiceDictionary\database\DBManagerFactory;
use SpiceCRM\includes\SpiceDictionary\relationships\RelationshipFactory;
use SpiceCRM\includes\SpiceDictionary\SpiceDictionary;
use SpiceCRM\includes\SpiceDictionary\SpiceDictionaryDefinition;
use SpiceCRM\includes\SpiceDictionary\SpiceDictionaryDefinitions;
use SpiceCRM\includes\SpiceDictionary\SpiceDictionaryRelationships;
use SpiceCRM\includes\SpiceFTSManager\SpiceFTSActivityHandler;
use SpiceCRM\includes\SpiceFTSManager\SpiceFTSBeanHandler;
use SpiceCRM\includes\SpiceFTSManager\SpiceFTSHandler;
use SpiceCRM\includes\SpiceFTSManager\SpiceFTSUtils;
use SpiceCRM\includes\SysCategoryTrees\SysCategoryTree;
use SpiceCRM\includes\SysModuleLists\SysModuleListManager;
use SpiceCRM\modules\SpiceACL\SpiceACL;

class SpiceUIModulesController
{
    /**
     * the fts entries of a module that has no record in the fts configuration, the values every fts handler returns for one
     */
    const FTS_DEFAULTS = [
        'ftsactivities' => ['Activities' => false, 'History' => false, 'Assistant' => false],
        'ftsgeo' => false,
        'ftsaggregates' => [],
        'ftsmetrics' => [],
        'ftssortable' => [],
        'ftsglobalsearch' => false,
        'ftsphonesearch' => false,
        'ftsmentionsearch' => false,
        'ftsattachments' => false,
        'ftsindexed' => false,
    ];

    function geUnfilteredModules()
    {
        $current_user = AuthenticationController::getInstance()->getCurrentUser();

        // select from sysmodules
        $modules = SpiceModules::getInstance()->modules;
        foreach (SpiceModules::getInstance()->modules as $module => $moduleDetails) {
            // check if we have the module or if it has been filtered out
            if (!$moduleDetails['acl'] || (isset($current_user) and $current_user->is_admin) || $module == 'Home')
                $modules[$module] = $moduleDetails;
        }

        return $modules;
    }

    /**
     * returns the complete list of modules
     *
     * @return array|mixed
     * @throws \Exception
     *
     */
    static function getModules()
    {

        $globalModuleList = SpiceModules::getInstance()->getModuleList();

        // if we have no ACL Controller yet .. return an empty array
        if (!SpiceACL::getInstance()) return [];

        // filter the module list
        SpiceACL::getInstance()->filterModuleList($globalModuleList);

        $retArray = [];
        foreach (SpiceModules::getInstance()->modules as $module) {

            $aclArray = SpiceACL::getInstance()->getModuleAccess($module['module']);

            // check if we have any ACL right
            //if ($module['module'] == 'Home' || $aclArray['list'] || $aclArray['listrelated'] || $aclArray['view'] || $aclArray['edit']) {
            if(SpiceACL::getInstance()->hasAnyModuleAccess($module['module'])){
                $retArray[$module['module']] = [
                    'id' => $module['id'],
                    'scope' => $module['scope'],
                    'icon' => $module['icon'],
                    'actionset' => $module['actionset'],
                    'module' => $module['module'],
                    'bean' => $module['bean'],
                    'module_label' => $module['module_label'],
                    'singular' => $module['singular'],
                    'singular_label' => $module['singular_label'],
                    'track' => $module['track'],
                    'visible' => $module['visible'] ? true : false,
                    'visibleaclaction' => $module['visibleaclaction'],
                    'audited' => (bool) $module['audited'],
                    'tagging' => SpiceModules::getInstance()->taggingActive($module['module']),
                    'workflow' => $module['workflow'] ? true : false,
                    'duplicatecheck' => $module['duplicatecheck'],
                    'favorites' => $module['favorites'],
                    'listtypes' => SysModuleListManager::getInstance()->getListsForModule($module['module']),
                    'acl' => $aclArray,
                    'acl_fieldcontrol' => SpiceACL::getInstance()->getFieldAccess($module['module'], 'create'),
                    'acl_multipleusers' => $module['acl_multipleusers'],
                    'categorytrees' => SysCategoryTree::getInstance()->getTreeLinksByModule($module['module'])
                ];

                # every one of the calls below resolves to the module's fts record, so without one they all return their empty default
                if (empty(SpiceFTSHandler::getInstance()->modules[$module['module']])) {
                    $retArray[$module['module']] += self::FTS_DEFAULTS;
                } else {
                    $ftsBeanHandler = new SpiceFTSBeanHandler($module['module']);
                    $retArray[$module['module']]['ftsactivities'] = SpiceFTSActivityHandler::checkActivities($module['module']);
                    $retArray[$module['module']]['ftsgeo'] = SpiceFTSHandler::checkGeo($module['module']);
                    $retArray[$module['module']]['ftsaggregates'] = $ftsBeanHandler->getAggregates();
                    $retArray[$module['module']]['ftsmetrics'] = $ftsBeanHandler->getMetrics();
                    $retArray[$module['module']]['ftssortable'] = $ftsBeanHandler->getSortable();
                    $retArray[$module['module']]['ftsglobalsearch'] = SpiceFTSHandler::checkGlobal($module['module']);
                    $retArray[$module['module']]['ftsphonesearch'] = SpiceFTSHandler::checkPhone($module['module']);
                    $retArray[$module['module']]['ftsmentionsearch'] = SpiceFTSHandler::mentionEnabled($module['module']);
                    $retArray[$module['module']]['ftsattachments'] = SpiceFTSHandler::getInstance()->indexesAttachments($module['module']);
                    # the related lists search through the index, so they offer a search only once it is initialized
                    $retArray[$module['module']]['ftsindexed'] = (bool) SpiceFTSHandler::getInstance()->checkModule($module['module'], true);
                }
            }
        }

        return $retArray;
    }

    /**
     * CR1000453
     * @param $moduleid
     * @return array|false
     */
    public function getModuleDataById($moduleid)
    {
        $db = DBManagerFactory::getInstance();
        $ret = [];
        if (!empty($moduleid)) {
            $dbresult = $db->query("SELECT * FROM sysmodules WHERE id='{$moduleid}' UNION SELECT * FROM syscustommodules WHERE id='{$moduleid}'");
            while ($m = $db->fetchByAssoc($dbresult)) {
                // we should get only 1 record
                $ret = $m;
            }
        }
        return $ret;
    }


    /**
     * loads and returns the field defs of the various modules
     *
     * @return array
     */
    function getFieldDefs()
    {
        $retArray = [];

        # the ui has to end up with the field defs of exactly the modules getModules() reports, and that is the list the singleton holds
        foreach (SpiceModules::getInstance()->getUserModuleList() as $module) {

            $fieldDefs = self::getDictionaryFieldDefs($module);

            if (!$fieldDefs) continue;

            foreach ($fieldDefs as $fieldName => $fieldDef) {
                $retArray[$module][$fieldName] = $fieldDef;
            }

            $indexProperties = SpiceFTSUtils::getBeanIndexProperties($module);
            if ($indexProperties) {
                foreach ($indexProperties as $indexProperty) {
                    // set the info on the duplicate check
                    if ($indexProperty['duplicatecheck'] && isset($retArray[$module][$indexProperty['indexfieldname']])) {
                        $retArray[$module][$indexProperty['indexfieldname']]['duplicatecheck'] = true;
                    }

                    // set the info on the phone search
                    if ($indexProperty['phonesearch'] && isset($retArray[$module][$indexProperty['indexfieldname']])) {
                        $retArray[$module][$indexProperty['indexfieldname']]['phonesearch'] = true;
                    }
                }
            }
        }

        return $retArray;
    }

    /**
     * returns the field definitions of a module the way a bean of it would carry them, null when the module has no bean or no dictionary
     *
     * @param string $module
     * @return array|null
     * @throws \Exception
     */
    private static function getDictionaryFieldDefs(string $module): ?array
    {
        # a bean reads its field defs from the dictionary and nothing changes them afterwards, so building one per module only to read them is pure overhead
        $beanName = BeanFactory::resolveBeanName($module);

        if (empty($beanName)) return null;

        $definitionId = SpiceModules::getInstance()->getModuleDetails($module)['sysdictionarydefinition_id'];
        $definitionName = empty($definitionId) ? '' : SpiceDictionaryDefinitions::getInstance()->getDefinitionById($definitionId)['name'];

        # the bean falls back to its object name when the module carries no dictionary definition of its own
        return SpiceDictionary::getInstance()->getDefs($definitionName ?: $beanName)['fields'];
    }

    /**
     * loads the fieldtype mappings
     *
     * @return array
     * @throws \Exception
     */
    static function getFieldDefMapping()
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
     * loads the defined status networks
     *
     * @return array
     * @throws \Exception
     */
    static function getModuleStatusNetworks()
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
     * loads all the sysui roles
     *
     * @return array
     */
    static function getSysRolesAll()
    {
        $db = DBManagerFactory::getInstance();

        $retArray = [];

        # load all the global roles:
        $roles = $db->query("SELECT sysuiroles.*, 0 defaultrole, 'global' scope  FROM sysuiroles ORDER BY NAME");
        while ($role = $db->fetchByAssoc($roles)){
            if (is_null($role['systemdefault'])) $role['systemdefault'] = 0;
            if (is_null($role['portaldefault'])) $role['portaldefault'] = 0;
            if (is_null($role['showsearch'])) $role['showsearch'] = 1;
            if (is_null($role['showfavorites'])) $role['showfavorites'] = 1;
            $retArray[] = $role;
        }

        // load all the custom roles:
        $roles = $db->query("SELECT sysuicustomroles.*, 0 defaultrole, 'custom' scope FROM sysuicustomroles ORDER BY NAME");
        while ($role = $db->fetchByAssoc($roles)){
            if (is_null($role['systemdefault'])) $role['systemdefault'] = 0;
            if (is_null($role['portaldefault'])) $role['portaldefault'] = 0;
            if (is_null($role['showsearch'])) $role['showsearch'] = 1;
            if (is_null($role['showfavorites'])) $role['showfavorites'] = 1;
            $retArray[] = $role;
        }

        return array_values($retArray);
    }

    /**
     * loadsand combines the sysui roles
     *
     * @return array
     */
    static function getSysRoles()
    {
        $current_user = AuthenticationController::getInstance()->getCurrentUser();
        $db = DBManagerFactory::getInstance();

        $retArray = [];

        # Load the roles assigned to the user (custom and global roles):
        $roles = $db->query("SELECT sysuicustomroles.*, sysuiuserroles.defaultrole FROM sysuiuserroles INNER JOIN sysuicustomroles ON sysuicustomroles.id = sysuiuserroles.sysuirole_id WHERE sysuiuserroles.user_id = '$current_user->id' ORDER BY NAME");
        while ($role = $db->fetchByAssoc($roles)) $retArray[] = $role;
        $roles = $db->query("SELECT sysuiroles.*, sysuiuserroles.defaultrole FROM sysuiuserroles INNER JOIN sysuiroles ON sysuiroles.id = sysuiuserroles.sysuirole_id WHERE sysuiuserroles.user_id = '$current_user->id' ORDER BY NAME");
        while ($role = $db->fetchByAssoc($roles)) {
            if (!isset($retArray[$role['id']])) $retArray[$role['id']] = $role; # In case a custom and a global role have the same ID, don´t load the global role.
        }

        // When there are no to the user assigned roles ...
        if (count($retArray) === 0) {

            // ... load all the custom roles:
            $roles = $db->query('SELECT sysuicustomroles.*, 0 defaultrole FROM sysuicustomroles WHERE ' . ($current_user->portal_only ? 'portaldefault' : 'systemdefault') . ' = 1 ORDER BY NAME');
            while ($role = $db->fetchByAssoc($roles)) $retArray[] = $role;

            # ... or when there are no custom roles, load all the global roles:
            if (count($retArray) === 0) {
                $roles = $db->query('SELECT sysuiroles.*, 0 defaultrole FROM sysuiroles WHERE ' . ($current_user->portal_only ? 'portaldefault' : 'systemdefault') . ' = 1 ORDER BY NAME');
                while ($role = $db->fetchByAssoc($roles)) $retArray[] = $role;
            }

        }

        return array_values($retArray);
    }


    static function getSysRoleModules()
    {
        $current_user = AuthenticationController::getInstance()->getCurrentUser();
        $db = DBManagerFactory::getInstance();

        $retArray = [];
        $modules = [];
        if ($current_user->portal_only)
            $sysuiroles = $db->query("select * from (SELECT sysuiroles.*, sysuiuserroles.defaultrole FROM sysuiroles, sysuiuserroles WHERE sysuiroles.id = sysuiuserroles.sysuirole_id AND sysuiuserroles.user_id = '$current_user->id' UNION ALL SELECT sysuiroles.*, 0 defaultrole FROM sysuiroles WHERE sysuiroles.portaldefault = 1) roles order by name");
        else
            $sysuiroles = $db->query("select * from (SELECT sysuiroles.*, sysuiuserroles.defaultrole FROM sysuiroles, sysuiuserroles WHERE sysuiroles.id = sysuiuserroles.sysuirole_id AND sysuiuserroles.user_id = '$current_user->id' UNION ALL SELECT sysuiroles.*, 0 defaultrole FROM sysuiroles WHERE sysuiroles.systemdefault = 1) roles order by name");
        while ($sysuirole = $db->fetchByAssoc($sysuiroles)) {
            if (isset($retArray[$sysuirole['id']])) continue;
            $sysuirolemodules = $db->query("SELECT * FROM sysuirolemodules WHERE sysuirole_id in ('*', '" . $sysuirole['id'] . "') ORDER BY sequence");
            while ($sysuirolemodule = $db->fetchByAssoc($sysuirolemodules)) {
                $retArray[$sysuirole['id']][] = $sysuirolemodule;
            }

            // get potential custom modules added to the role
            $sysuirolemodules = $db->query("SELECT * FROM sysuicustomrolemodules WHERE sysuirole_id in ('*', '" . $sysuirole['id'] . "') ORDER BY sequence");
            while ($sysuirolemodule = $db->fetchByAssoc($sysuirolemodules)) {
                $retArray[$sysuirole['id']][] = $sysuirolemodule;
            }
        }

        // same for custom
        if ($current_user->portal_only)
            $sysuiroles = $db->query("select id from (SELECT sysuicustomroles.*, sysuiuserroles.defaultrole FROM sysuicustomroles, sysuiuserroles WHERE sysuicustomroles.id = sysuiuserroles.sysuirole_id AND sysuiuserroles.user_id = '$current_user->id' UNION ALL SELECT sysuicustomroles.*, 0 defaultrole FROM sysuicustomroles WHERE sysuicustomroles.portaldefault = 1) roles group by id,name order by name");
        else
            $sysuiroles = $db->query("select id from (SELECT sysuicustomroles.*, sysuiuserroles.defaultrole FROM sysuicustomroles, sysuiuserroles WHERE sysuicustomroles.id = sysuiuserroles.sysuirole_id AND sysuiuserroles.user_id = '$current_user->id' UNION ALL SELECT sysuicustomroles.*, 0 defaultrole FROM sysuicustomroles WHERE sysuicustomroles.systemdefault = 1) roles group by id,name order by name");
        while ($sysuirole = $db->fetchByAssoc($sysuiroles)) {
            // if (isset($retArray[$sysuirole['id']])) continue;
            $sysuirolemodules = $db->query("SELECT * FROM sysuicustomrolemodules WHERE sysuirole_id in ('*', '" . $sysuirole['id'] . "') ORDER BY sequence");
            while ($sysuirolemodule = $db->fetchByAssoc($sysuirolemodules)) {
                $retArray[$sysuirole['id']][] = $sysuirolemodule;
            }
        }

        // sort so we have the proper sequence
        foreach ($retArray as $sysuiroleid => &$sysuirolemodules) {
            usort($retArray[$sysuiroleid], function($a, $b) {
                return (int) $a['sequence'] > (int) $b['sequence'] ? 1 : -1;
            });
        }

        return $retArray;
    }


    function getSysCopyRules()
    {
        $db = DBManagerFactory::getInstance();

        $retArray = [];
        $sysuirules = $db->query("SELECT * FROM sysuicopyrules");
        while ($sysuirule = $db->fetchByAssoc($sysuirules)) {
            $retArray[$sysuirule['frommodule']][$sysuirule['tomodule']][] = [
                'fromfield' => $sysuirule['fromfield'],
                'tofield' => $sysuirule['tofield'],
                'fixedvalue' => $sysuirule['fixedvalue'],
                'calculatedvalue' => $sysuirule['calculatedvalue'],
                'params' => $sysuirule['params']
            ];
        }

        $sysuirules = $db->query("SELECT * FROM sysuicustomcopyrules");
        while ($sysuirule = $db->fetchByAssoc($sysuirules)) {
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
     * CR1000453
     * getReassignModules
     * retrieves a list of modules to consider in reassignment process
     * @param $req
     * @param $res
     * @param $args
     */
    public function getReassignModules($moduleids = [])
    {
        $modules = [];
        $addWhere = "";
        if (!empty($moduleids)) {
            $addWhere .= " AND id IN('" . implode("', '", $moduleids) . "')";
        }

        $q = "SELECT id, module, reassign_modulefilter_id  FROM sysmodules WHERE reassignable = 1 {$addWhere} UNION SELECT id, module, reassign_modulefilter_id FROM syscustommodules WHERE reassignable = 1 {$addWhere}";

        if ($results = DBManagerFactory::getInstance()->query($q)) {
            while ($row = DBManagerFactory::getInstance()->fetchByAssoc($results)) {
                $modules[$row['id']] = ['id' => $row['id'], 'module' => $row['module'], 'filterid' => $row['reassign_modulefilter_id']];
            }
        }

        return $modules;
    }

}
