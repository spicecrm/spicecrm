<?php
/***** SPICE-HEADER-SPACEHOLDER *****/

namespace SpiceCRM\modules\SpiceACLObjects;

use Exception;
use SpiceCRM\extensions\modules\SpiceACLTerritories\SpiceACLTerritory;
use SpiceCRM\includes\authentication\AuthenticationController;
use SpiceCRM\includes\ErrorHandlers\ForbiddenException;
use SpiceCRM\includes\SpiceBeans\BeanFactory;
use SpiceCRM\includes\SpiceBeans\SpiceBean;
use SpiceCRM\includes\SpiceBeans\SpiceModules;
use SpiceCRM\includes\SpiceDictionary\database\DBManagerFactory;
use SpiceCRM\includes\SpiceDictionary\SpiceDictionary;
use SpiceCRM\includes\SpiceFTSManager\SpiceFTSACLHandler;
use SpiceCRM\includes\SugarObjects\SpiceConfig;
use SpiceCRM\includes\utils\SpiceUtils;
use SpiceCRM\modules\SpiceACL\SpiceACL;
use SpiceCRM\modules\SpiceACL\SpiceACLLinkedAccess;
use SpiceCRM\modules\SpiceACL\SpiceACLModuleReferences;
use SpiceCRM\modules\SpiceACL\SpiceACLUsers;
use SpiceCRM\modules\SpiceACLObjects\interfaces\SpiceACLObjectFieldHandlerI;
use SpiceCRM\modules\UserAbsences\UserAbsence;

/**
 * @property array authObjects
 * @property  relationShip
 */
class SpiceACLObject extends SpiceBean
{
    private array $aclobjects = [];
    /**
     * auth objects
     * @var array
     */
    private array $authObjects = [];
    /*
    public function __construct($id = '')
    {
        $db = \SpiceCRM\includes\SpiceDictionary\database\DBManagerFactory::getInstance();

        if ($id != '') {
            $this->id = $id;

            if (!isset($_SESSION['korgmanagement']['objDetail'][$id])) {
                $this->objDetail = $db->fetchByAssoc($db->query("SELECT * FROM kauthobjects WHERE id='$id'"));
                $_SESSION['korgmanagement']['objDetail'][$id] = $this->objDetail;
            } else
                $this->objDetail = $_SESSION['korgmanagement']['objDetail'][$id];

            $this->getKauthObjectRelationship();
        }
    }
    */


    public function get_summary_text()
    {
        return $this->name;
    }

    /**
     * get usage count of SpiceACLObjects for all modules
     * @return array
     */
    public function generateTypes()
    {
        $current_user = AuthenticationController::getInstance()->getCurrentUser();
        $typeRecords = [];
        if (SpiceUtils::isAdmin($current_user)) {
            $typeRecords = $this->db->fetchAll("SELECT sysmodules.id, sysmodules.module, 'g' scope, (SELECT count(id) FROM spiceaclobjects WHERE sysmodule_id = sysmodules.id AND deleted = 0) usagecount FROM sysmodules WHERE acl = 1 UNION SELECT syscustommodules.id, syscustommodules.module, 'c' scope, (SELECT count(id) FROM spiceaclobjects WHERE sysmodule_id = syscustommodules.id AND deleted = 0) usagecount FROM syscustommodules WHERE acl = 1");
        }
        return $typeRecords;
    }

    public function retrieve($id = -1, $encode = false, $deleted = true, $relationships = true)
    {
        $db = DBManagerFactory::getInstance();
        // $this->id = $id;
        $result = parent::retrieve($id, $encode, $deleted, $relationships);

        // ToDo: not sure what this is for ??
        // $this->getKauthObjectRelationship();

        // get the module
        $moduleRecord = $this->db->fetchByAssoc($this->db->query("SELECT module FROM sysmodules WHERE id = '$this->sysmodule_id'  UNION SELECT module FROM syscustommodules WHERE id = '$this->sysmodule_id'"));
        $this->spiceacltype_module = $moduleRecord['module'];

        // get the fieldvalues
        $this->fieldvalues = [];
        $fieldvalues = $this->db->query("SELECT * FROM spiceaclobjectvalues WHERE spiceaclobject_id='$this->id'");
        while ($fieldvalue = $this->db->fetchByAssoc($fieldvalues)) {
            $this->fieldvalues[] = $fieldvalue;
        }
        $this->fieldvalues = json_encode($this->fieldvalues);

        // get the fieldvalues
        $this->fieldcontrols = [];
        $fieldcontrols = $this->db->query("SELECT * FROM spiceaclobjectfields WHERE spiceaclobject_id='$this->id'");
        while ($fieldcontrol = $this->db->fetchByAssoc($fieldcontrols)) {
            $this->fieldcontrols[] = $fieldcontrol;
        }
        $this->fieldcontrols = json_encode($this->fieldcontrols);

        // get the actions
        $this->objectactions = [];
        $objectactions = $this->db->query("SELECT * FROM spiceaclobjectactions WHERE spiceaclobject_id='$this->id'");
        while ($objectaction = $this->db->fetchByAssoc($objectactions)) {
            $this->objectactions[] = $objectaction;
        }
        $this->objectactions = json_encode($this->objectactions);

        // get the selected linked access types
        $this->objectlinkedaccesstypes = $this->db->fetchAll("SELECT * FROM spiceaclobjectlinkedaccesstypes WHERE spiceaclobject_id='$this->id'");
        $this->objectlinkedaccesstypes = json_encode($this->objectlinkedaccesstypes);

        // get the owner / creator / reportees / orgunit flags per reference
        $this->objectreferences = json_encode($this->db->fetchAll("SELECT * FROM spiceaclobjectreferences WHERE spiceaclobject_id='$this->id'") ?: []);

        // check for territory values
        $this->territoryelementvalues = [];

        $territoryDictionaryExist = (bool) SpiceDictionary::getInstance()->getDefs('spiceaclobjectsterritoryelementvalues');

        if ($territoryDictionaryExist) {
            $territoryelementvalues = $this->db->query("SELECT * FROM spiceaclobjectsterritoryelementvalues WHERE spiceaclobject_id='$this->id'");
            while ($territoryelementvalue = $this->db->fetchByAssoc($territoryelementvalues)) {
                $this->territoryelementvalues[] = $territoryelementvalue;
            }
        }
        $this->territoryelementvalues = json_encode($this->territoryelementvalues);

        return $result;
    }

    public function save($check_notify = FALSE, $fts_index_bean = TRUE)
    {
        $retValue = parent::save($check_notify, $fts_index_bean);

        $fieldValues = json_decode($this->fieldvalues);
        $moduleReferences = $this->getObjectModuleReferences();
        $this->db->query("DELETE FROM spiceaclobjectvalues WHERE spiceaclobject_id = '$this->id'");
        foreach ($fieldValues as $fieldValue) {
            // check that the id matches
            if ($fieldValue->spiceaclobject_id == $this->id) {
                $fieldValue->value1 = $fieldValue->operator == 'SYSHANDLER' ? addslashes($fieldValue->value1) : $fieldValue->value1;
                # a condition on a reference the acl type no longer has falls back to nothing rather than to the record itself
                $referenceId = (string)($fieldValue->spiceaclmodulereference_id ?? '');
                if ($referenceId !== '' && !isset($moduleReferences[$referenceId])) continue;

                $this->db->query("INSERT INTO spiceaclobjectvalues (id, spiceaclobject_id, spiceaclmodulefield_id, operator, value1, value2, spiceaclmodulereference_id) VALUES('".SpiceUtils::createGuid()."', '$fieldValue->spiceaclobject_id', '$fieldValue->spiceaclmodulefield_id', '$fieldValue->operator', '$fieldValue->value1', '$fieldValue->value2', " . ($referenceId === '' ? 'NULL' : "'{$this->db->quote($referenceId)}'") . ")");
            }
        }

        $fieldControls = json_decode($this->fieldcontrols);
        $this->db->query("DELETE FROM spiceaclobjectfields WHERE spiceaclobject_id = '$this->id'");
        foreach ($fieldControls as $fieldControl) {
            // check that the id matches
            if ($fieldControl->spiceaclobject_id == $this->id) {
                $this->db->query("INSERT INTO spiceaclobjectfields (id, spiceaclobject_id, field, control) VALUES('".SpiceUtils::createGuid()."', '$fieldControl->spiceaclobject_id', '$fieldControl->field', '$fieldControl->control')");
            }
        }

        $objectactions = json_decode($this->objectactions);
        $this->db->query("DELETE FROM spiceaclobjectactions WHERE spiceaclobject_id = '$this->id'");
        foreach ($objectactions as $objectaction) {
            // check that the id matches
            if ($objectaction->spiceaclobject_id == $this->id) {
                $this->db->query("INSERT INTO spiceaclobjectactions (id, spiceaclobject_id, spiceaclaction_id) VALUES('".SpiceUtils::createGuid()."', '$objectaction->spiceaclobject_id', '$objectaction->spiceaclaction_id')");
            }
        }

        $this->saveLinkedAccessTypes();
        $this->saveReferences();
        SpiceACLModuleReferences::clearObjectReferences($this->id);

        if ($this->status != 'r') {
            $territoryelementvalues = json_decode($this->territoryelementvalues);
            $this->db->query("DELETE FROM spiceaclobjectsterritoryelementvalues WHERE spiceaclobject_id = '$this->id'");
            foreach ($territoryelementvalues as $territoryelementvalue) {
                // check that the id matches
                if ($territoryelementvalue->spiceaclobject_id == $this->id) {
                    $this->db->query("INSERT INTO spiceaclobjectsterritoryelementvalues (spiceaclobject_id, spiceaclterritoryelement_id, value) VALUES('$territoryelementvalue->spiceaclobject_id', '$territoryelementvalue->spiceaclterritoryelement_id', '$territoryelementvalue->value')");
                }
            }
        }

        return $retValue;
    }

    public function getObjectTypeId()
    {
        $db = DBManagerFactory::getInstance();
        $thisObj = $db->fetchByAssoc($db->query("SELECT ktm.korgobjecttype_id FROM korgobjecttypes_modules ktm INNER JOIN kauthtypes kat ON kat.bean = ktm.module WHERE kat.id='" . $this->objDetail['kauthtype_id'] . "'"));
        return $thisObj['korgobjecttype_id'];
    }

    /**
     * get all orgunits IDs allocated to the employee record of the user
     * @return array
     * @throws Exception
     */
    public function getUserParentOrgUnitIds($parentId = null, $parentType = null){
        if(empty($parentId)){
            $current_user = AuthenticationController::getInstance()->getCurrentUser();
            $parentId = $current_user->parent_id;
            $parentType = $current_user->parent_type;
        }
        $parentOrgUnitIds = [];
        if($current_user->parent_type == '{$beanType}' && !empty($current_user->parent_id)){
            $parentBean = BeanFactory::getBean($parentType, $parentId);
            $orgunits = $parentBean->get_linked_beans('orgunits');
            foreach($orgunits as $orgunit ){
                $parentOrgUnitIds[] = $orgunit->id;
            }
        }
        return $parentOrgUnitIds;
    }

    /*
    * get all auth objects for the current user
    * checked and needed
    */
    public function getUserACLObjects($module = null)
    {
        $current_user = AuthenticationController::getInstance()->getCurrentUser();
        $db = DBManagerFactory::getInstance();
        $aclUnionQueries = [];

        # isset, not empty: a user without any acl object is cached as well, otherwise every check reloads them
        if (SpiceConfig::getInstance()->config['acl']['disable_cache'] || !isset($_SESSION['spiceaclaccess']['aclobjects'])) {
            $this->aclobjects = [];

            /** @var UserAbsence $absences */
            $absences = BeanFactory::getBean('UserAbsences');
            $substituteIds = $absences instanceof UserAbsence ? $absences->getSubstituteIDs() : [];
            $userIDs = array_merge([$current_user->id], $substituteIds);
            $userIDs = "'" . join("','", $userIDs) . "'";

            // legacy coreModuleUserQuery
            // caution: before removing legacy, consider that the query goes on spiceaclprofiles_users.user_id='*'
            $aclUnionQueries[] = "SELECT so.id, so.spiceaclobjecttype, st.module, so.spiceaclowner, so.spiceaclreportees, so.spiceaclcreator, so.spiceaclorgunit FROM spiceaclobjects so
				INNER JOIN spiceaclprofiles_spiceaclobjects spso ON spso.spiceaclobject_id = so.id AND spso.deleted = 0
				INNER JOIN spiceaclprofiles sp ON sp.id = spso.spiceaclprofile_id
				INNER JOIN spiceaclprofiles_users spu ON sp.id = spu.spiceaclprofile_id AND spu.deleted = 0
				INNER JOIN sysmodules st ON st.id = so.sysmodule_id
				WHERE so.status='r' AND sp.status='r' and (spu.user_id in ($userIDs) or spu.user_id='*')";
            $aclUnionQueries[] = "SELECT so.id, so.spiceaclobjecttype, st.module, so.spiceaclowner, so.spiceaclreportees, so.spiceaclcreator, so.spiceaclorgunit FROM spiceaclobjects so
				INNER JOIN spiceaclprofiles_spiceaclobjects spso ON spso.spiceaclobject_id = so.id AND spso.deleted = 0
				INNER JOIN spiceaclprofiles sp ON sp.id = spso.spiceaclprofile_id
				INNER JOIN spiceaclprofiles_users spu ON sp.id = spu.spiceaclprofile_id AND spu.deleted = 0
				INNER JOIN syscustommodules st ON st.id = so.sysmodule_id
				WHERE so.status='r' AND sp.status='r' and (spu.user_id in ($userIDs) or spu.user_id='*')";

            // orgunits from user's parent_type
            if($current_user->parent_id && $current_user->parent_type){
                $parent = BeanFactory::getBean($current_user->parent_type, $current_user->parent_id, ['relationships' => false]);
                if($parent && $parent->load_relationship('orgunits')){
                    $joinTable = $parent->orgunits->relationship->def['join_table'];
                    $joinParentIdColName = $parent->orgunits->relationship->def['join_key_rhs'];
                    if( $parent->orgunits->relationship->def['join_lhs_module'] == $parent->_module){
                        $joinParentIdColName = $parent->orgunits->relationship->def['join_key_lhs'];
                    }

                    $aclUnionQueries[] = "SELECT so.id, so.spiceaclobjecttype, st.module, so.spiceaclowner, so.spiceaclreportees, so.spiceaclcreator, so.spiceaclorgunit FROM spiceaclobjects so
                    INNER JOIN spiceaclprofiles_spiceaclobjects spso ON spso.spiceaclobject_id = so.id AND spso.deleted = 0
                    INNER JOIN spiceaclprofiles sp ON sp.id = spso.spiceaclprofile_id
                    INNER JOIN spiceaclprofiles_orgunits spo ON spo.spiceaclprofile_id = sp.id AND spo.deleted=0
                    INNER JOIN {$joinTable} orgunitsparent ON orgunitsparent.orgunit_id = spo.orgunit_id AND orgunitsparent.deleted = 0
                    INNER JOIN users u ON u.parent_id = orgunitsparent.{$joinParentIdColName} AND u.deleted = 0
                    INNER JOIN (select id, module from sysmodules UNION select id, module from syscustommodules) st ON st.id = so.sysmodule_id
                    WHERE so.status='r' AND sp.status='r' and (u.id in ($userIDs))";
                }
            }


            // get subsitute IDs and see if the current user has an orgunit id
            $substituteOrgunitIds = $absences instanceof UserAbsence ? $absences->getSubstituteEmployeeOrgUnitIDs() : [];

            // get orgunits allocated to the user if we have a user
            $userOrgUnits = $current_user ? $current_user->getOrgUnits(true) : [];

            // get substitute employee record
            if($current_user->orgunit_id || count($substituteOrgunitIds) > 0 || count($userOrgUnits) > 0) {
                $orgunitIds = $current_user->orgunit_id ? array_merge([$current_user->orgunit_id], $substituteOrgunitIds, $userOrgUnits) : $substituteOrgunitIds;
                $orgunitIds = array_unique($orgunitIds);
                $orgunitIds = "'" . join("','", $orgunitIds) . "'";

                $aclUnionQueries[] = "SELECT so.id, so.spiceaclobjecttype, st.module, so.spiceaclowner, so.spiceaclreportees, so.spiceaclcreator, so.spiceaclorgunit FROM spiceaclobjects so
				INNER JOIN spiceaclprofiles_spiceaclobjects spso ON spso.spiceaclobject_id = so.id AND spso.deleted = 0
				INNER JOIN spiceaclprofiles sp ON sp.id = spso.spiceaclprofile_id
				INNER JOIN spiceaclprofiles_orgunits spo ON sp.id = spo.spiceaclprofile_id AND spo.deleted = 0
				INNER JOIN sysmodules st ON st.id = so.sysmodule_id
				WHERE so.status='r' AND sp.status='r' and spo.orgunit_id in ($orgunitIds)";

                $aclUnionQueries[] = "SELECT so.id, so.spiceaclobjecttype, st.module, so.spiceaclowner, so.spiceaclreportees, so.spiceaclcreator, so.spiceaclorgunit FROM spiceaclobjects so
				INNER JOIN spiceaclprofiles_spiceaclobjects spso ON spso.spiceaclobject_id = so.id AND spso.deleted = 0
				INNER JOIN spiceaclprofiles sp ON sp.id = spso.spiceaclprofile_id
				INNER JOIN spiceaclprofiles_orgunits spo ON sp.id = spo.spiceaclprofile_id AND spo.deleted = 0
				INNER JOIN syscustommodules st ON st.id = so.sysmodule_id
				WHERE so.status='r' AND sp.status='r' and spo.orgunit_id in ($orgunitIds)";
            }
//            file_put_contents('acl.log',  implode(' UNION ', $aclUnionQueries)."\n");

            $aclobjects = $db->query(implode(' UNION ', $aclUnionQueries));

            // get a territory object if it exists
            $territory = BeanFactory::getBean('SpiceACLTerritories');

            while ($aclobject = $db->fetchByAssoc($aclobjects)) {
                $this->authObjects[$aclobject['id']] = $aclobject;

                // read the org values - check on method_exists because of SpiceCRM core edition
                if ($territory && $territory instanceof SpiceACLTerritory && method_exists($territory, 'getAclObjectTerritoryValues')) {
                    $this->authObjects[$aclobject['id']]['objectterritoryvalues'] = $territory->getAclObjectTerritoryValues($aclobject['id']);
                }

                // get the actions
                $objectActions = $db->query("SELECT spiceaclaction_id FROM spiceaclobjectactions WHERE spiceaclobject_id='{$aclobject['id']}'");
                $this->authObjects[$aclobject['id']]['objectactions'] = [];
                while ($objectAction = $db->fetchByAssoc($objectActions))
                    $this->authObjects[$aclobject['id']]['objectactions'][] = $objectAction['spiceaclaction_id'];

                // get the linked access types
                $this->authObjects[$aclobject['id']]['objectlinkedaccesstypes'] = array_values(SpiceACLLinkedAccess::getObjectLinks($aclobject['id'], $aclobject['module']));

                // get the conditions on referenced records
                $this->authObjects[$aclobject['id']]['objectreferences'] = SpiceACLModuleReferences::getObjectReferences($aclobject['id'], $aclobject['module']);

                // get the standard values
                $objectValues = self::getOwnFieldValues(SpiceACL::getInstance()->getACLObjectValues($aclobject['id']));
                foreach ($objectValues as $thisObjectValue) {
                    $this->authObjects[$aclobject['id']]['objectelementvalues'][$thisObjectValue['name']] = [
                        'operator' => $thisObjectValue['operator'],
                        'value1' => $thisObjectValue['value1'],
                        'value2' => $thisObjectValue['value2']];
                }

                // get the field control
                $objectFieldControls = $db->query("SELECT field, control FROM spiceaclobjectfields WHERE spiceaclobject_id='{$aclobject['id']}'");
                while ($objectFieldControl = $db->fetchByAssoc($objectFieldControls)) {
                    $this->authObjects[$aclobject['id']]['objectfieldcontrols'][$objectFieldControl['field']] = $objectFieldControl['control'];
                }

            }
            $_SESSION['spiceaclaccess']['aclobjects'] = $this->authObjects;
        }

        if ($module) {
            $retObjects = [];
            foreach ($_SESSION['spiceaclaccess']['aclobjects'] as $objectId => $objectData) {
                if ($objectData['module'] == $module)
                    $retObjects[$objectId] = $objectData;
            }
            return $retObjects;
        } else {
            return $_SESSION['spiceaclaccess']['aclobjects'];
        }
    }


    /**
     * checks if an acl object matches a bean: activity, field values, ownership and, unless switched off, the territory
     * @param SpiceBean $bean
     * @param string $activity
     * @param array $objectData the acl object data as loaded for the current user
     * @param bool $checkTerritory false for a record that is not saved yet, its territory hash is only built on save
     * @return bool
     * @throws Exception
     */
    public function matchBean2Object($bean, $activity = '', $objectData = [], bool $checkTerritory = true)
    {
        $current_user = AuthenticationController::getInstance()->getCurrentUser();

        $territory = BeanFactory::getBean('SpiceACLTerritories');

        // check the activity .. if it is noit found .. cointinue
        if (!empty($activity) && $this->matchObject2Activity($activity, $objectData) === false)
            return false;

        // check the obejctfield values if this profile qualifies
        if (!$this->checkBeanObjectFieldAccess($bean, $objectData['objectelementvalues']))
            return false;

        // check the field values on the referenced records
        if (!$this->checkBeanReferenceFieldAccess($bean, $objectData))
            return false;

        // workaround for module Users (table has no assigned_user_id field)
        // simulate assigned_user_id by allocating id
        if ($bean->_module == 'Users') {
            $bean->assigned_user_id = $bean->id;
        }

        // check assigned user OR creator OR in orgunit OR linked
        if (!$this->checkBeanOwnership($bean, $objectData)) {
            return false;
        }

        // check that the territory matches
        if ($checkTerritory && $territory && $territory instanceof SpiceACLTerritory && !$objectData['allorgobjects'] && !$territory->checkBeanAccessforACLObject($bean, $objectData['id'])) {
            return false;
        }

        return true;
    }

    /*
     * get all objects for a Bean if the access requirements are matched
     */
    public function getObjectActivities($bean, $objectData)
    {
        $current_user = AuthenticationController::getInstance()->getCurrentUser();

        $territory = BeanFactory::getBean('SpiceACLTerritories');

        // check the obejctfield values if this profile qualifies
        if (!$this->checkBeanObjectFieldAccess($bean, $objectData['objectelementvalues']))
            return false;

        // check the field values on the referenced records
        if (!$this->checkBeanReferenceFieldAccess($bean, $objectData))
            return false;

        // workaround for module Users (table has no assigned_user_id field)
        // simulate assigned_user_id by allocating id
        if ($bean->_module == 'Users') {
            $bean->assigned_user_id = $bean->id;
        }

        // check assigned user or creator or orgunit or linked
        if (!$this->checkBeanOwnership($bean, $objectData)) {
            return false;
        }


        // check that the territory matches
        if ($territory && $territory instanceof SpiceACLTerritory && !$objectData['allorgobjects'] && !$territory->checkBeanAccessforACLObject($bean, $objectData['id'])) {
            return false;
        }

        return $objectData['objectactions'];
    }

    /**
     * checks the ownership criteria of an acl object against a bean and its referenced records: assigned user, reportees, creator, orgunit and the linked access types, any one of them qualifies
     * @param SpiceBean $bean
     * @param array $objectData the acl object data as loaded for the current user
     * @return bool true if the object sets no ownership criteria or one of them is met
     * @throws Exception
     */
    private function checkBeanOwnership($bean, array $objectData): bool
    {
        $objectReferences = array_filter($objectData['objectreferences'] ?? [], [SpiceACLModuleReferences::class, 'hasOwnershipCriteria']);

        $hasCriteria = self::hasOwnOwnershipCriteria($objectData) || count($objectReferences) > 0;
        if (!$hasCriteria) return true;

        if (self::matchOwnership($bean, $objectData)) return true;

        foreach ($objectReferences as $objectReference) {
            $referencedBean = SpiceACLModuleReferences::getReferencedBean($bean, $objectReference['reference']);
            if ($referencedBean && self::matchOwnership($referencedBean, $objectReference)) return true;
        }

        return false;
    }

    /**
     * true if the acl object data sets an owner, reportees, creator, orgunit or user access link criterion on the record itself
     * @param array $objectData
     * @return bool
     */
    private static function hasOwnOwnershipCriteria(array $objectData): bool
    {
        return $objectData['spiceaclowner'] || $objectData['spiceaclreportees'] || $objectData['spiceaclcreator'] || $objectData['spiceaclorgunit'] || count($objectData['objectlinkedaccesstypes'] ?? []) > 0;
    }

    /**
     * true if one of the ownership criteria is met on the bean
     * @param SpiceBean $bean the record or a referenced record
     * @param array $criteria the owner / reportees / creator / orgunit flags and the objectlinkedaccesstypes
     * @return bool
     * @throws Exception
     */
    private static function matchOwnership(SpiceBean $bean, array $criteria): bool
    {
        if ($criteria['spiceaclowner'] && SpiceACLUsers::checkCurrentUserIsOwner($bean)) return true;
        if ($criteria['spiceaclreportees'] && SpiceACLUsers::checkCurrentUserIsManager($bean)) return true;
        if ($criteria['spiceaclcreator'] && SpiceACLUsers::checkCurrentUserIsCreator($bean)) return true;
        if ($criteria['spiceaclorgunit'] && SpiceACLUsers::checkCurrentUserIsInOrgUnit($bean)) return true;

        foreach ($criteria['objectlinkedaccesstypes'] ?? [] as $linkedAccessType) {
            if (SpiceACLLinkedAccess::isLinked($bean, $linkedAccessType)) return true;
        }

        return false;
    }

    /**
     * checks the field values an acl object sets on referenced records; a record not naming a referenced record does not match, unless it is not saved yet
     * @param SpiceBean $bean
     * @param array $objectData the acl object data as loaded for the current user
     * @return bool
     * @throws Exception
     */
    private function checkBeanReferenceFieldAccess($bean, array $objectData): bool
    {
        foreach ($objectData['objectreferences'] ?? [] as $objectReference) {
            if (empty($objectReference['objectelementvalues'])) continue;

            $referencedBean = SpiceACLModuleReferences::getReferencedBean($bean, $objectReference['reference']);
            if (!$referencedBean) {
                # a record that is being created may not name its referenced record yet, like its own field values it is not checked then
                if (empty($bean->id)) continue;
                return false;
            }

            if (!$this->checkBeanObjectFieldAccess($referencedBean, $objectReference['objectelementvalues'])) return false;
        }

        return true;
    }

    /**
     * returns the field values of an acl object that apply to the record itself, leaving out those on a referenced record
     * @param array $fieldValues as returned by SpiceACL::getACLObjectValues
     * @return array
     */
    private static function getOwnFieldValues(array $fieldValues): array
    {
        return array_values(array_filter($fieldValues, fn(array $fieldValue): bool => empty($fieldValue['spiceaclmodulereference_id'])));
    }

    /**
     * writes the linked access types selected in the object, dropping any that does not belong to the module of the object or, for a reference, to the referenced module
     * @return void
     * @throws Exception
     */
    private function saveLinkedAccessTypes(): void
    {
        $linkedAccessTypes = json_decode(html_entity_decode((string)$this->objectlinkedaccesstypes)) ?: [];
        $typeModule = $this->spiceacltype_module ?: $this->getTypeModule();
        $moduleReferences = $this->getObjectModuleReferences();

        $this->db->query("DELETE FROM spiceaclobjectlinkedaccesstypes WHERE spiceaclobject_id = '$this->id'");
        SpiceACLLinkedAccess::clearObjectLinks($this->id);
        foreach ($linkedAccessTypes as $linkedAccessType) {
            $referenceId = (string)($linkedAccessType->spiceaclmodulereference_id ?? '');
            $reference = $referenceId === '' ? null : ($moduleReferences[$referenceId] ?? null);
            if ($referenceId !== '' && !$reference) continue;

            $moduleLinks = SpiceACLLinkedAccess::getModuleLinks($reference ? $reference['module'] : $typeModule);
            if (!isset($moduleLinks[$linkedAccessType->spiceaclmodulelink_id])) continue;

            $row = [
                'id' => SpiceUtils::createGuid(),
                'spiceaclobject_id' => $this->id,
                'spiceaclmodulelink_id' => $linkedAccessType->spiceaclmodulelink_id
            ];
            if ($reference) $row['spiceaclmodulereference_id'] = $referenceId;

            $this->db->insertQuery('spiceaclobjectlinkedaccesstypes', $row);
        }
    }

    /**
     * writes the owner / creator / reportees / orgunit flags per reference, dropping references the acl type does not have and references without any flag set
     * @return void
     * @throws Exception
     */
    private function saveReferences(): void
    {
        $objectReferences = json_decode(html_entity_decode((string)$this->objectreferences)) ?: [];
        $moduleReferences = $this->getObjectModuleReferences();

        $this->db->query("DELETE FROM spiceaclobjectreferences WHERE spiceaclobject_id = '$this->id'");
        foreach ($objectReferences as $objectReference) {
            if (!isset($moduleReferences[$objectReference->spiceaclmodulereference_id ?? ''])) continue;

            $flags = [];
            foreach (['spiceaclowner', 'spiceaclcreator', 'spiceaclreportees', 'spiceaclorgunit'] as $flag) {
                $flags[$flag] = !empty($objectReference->$flag) ? 1 : 0;
            }
            if (array_sum($flags) == 0) continue;

            $this->db->insertQuery('spiceaclobjectreferences', array_merge([
                'id' => SpiceUtils::createGuid(),
                'spiceaclobject_id' => $this->id,
                'spiceaclmodulereference_id' => $objectReference->spiceaclmodulereference_id
            ], $flags));
        }
    }

    /**
     * returns the reference the object is set up for, keyed by its id, empty for an object on the record itself only; conditions on any other reference are not stored
     * @return array<string, array>
     * @throws Exception
     */
    private function getObjectModuleReferences(): array
    {
        $reference = empty($this->spiceaclmodulereference_id) ? null : SpiceACLModuleReferences::getModuleReference($this->spiceacltype_module ?: $this->getTypeModule(), $this->spiceaclmodulereference_id);

        return $reference ? [$reference['id'] => $reference] : [];
    }

    /**
     * returns the module of the acl type the object belongs to
     * @return string
     * @throws Exception
     */
    private function getTypeModule(): string
    {
        return SpiceModules::getInstance()->moduleMap[$this->sysmodule_id] ?? '';
    }

    public function matchObject2Activity($activity, $objectData)
    {
        // check the activity .. if it is not found .. continue
        return  !(array_search($activity, $objectData['objectactions']) === false);
    }

    /**
     * returns the elastic bool filter of the object: the ownership criteria of the record and its references (any one qualifies),
     * the field values of the record and its references, and the territories of the record
     * @return array
     * @throws Exception
     */
    public function getFTSObjectQuery()
    {
        $filters = [];
        $typeModule = $this->spiceacltype_module ?: $this->getTypeModule();
        $objectReferences = SpiceACLModuleReferences::getObjectReferences($this->id, $typeModule);

        // owner Query
        $ownermatches = self::getFTSOwnerMatches([
            'spiceaclowner' => $this->spiceaclowner,
            'spiceaclcreator' => $this->spiceaclcreator,
            'spiceaclreportees' => $this->spiceaclreportees,
            'spiceaclorgunit' => $this->spiceaclorgunit,
            'objectlinkedaccesstypes' => SpiceACLLinkedAccess::getObjectLinks($this->id, $typeModule)
        ], $typeModule);
        foreach ($objectReferences as $referenceId => $objectReference) {
            if (!SpiceACLModuleReferences::hasOwnershipCriteria($objectReference)) continue;

            $referencedModule = $objectReference['reference']['module'];
            $ownermatches[] = SpiceFTSACLHandler::getReferenceClause($referenceId, $referencedModule, [
                'should' => self::getFTSOwnerMatches($objectReference, $referencedModule, true) ?: [['term' => ['_noaccess' => 'noaccess']]],
                'minimum_should_match' => '1'
            ]);
        }

        // if we have an ownermatch add it to the fts query
        if(count($ownermatches) > 0){
            $filters['must'][] = [
                'bool' => [
                    'should' => $ownermatches,
                    'minimum_should_match' => '1'
                ]
            ];
        }

        // add Values
        foreach (self::getFTSFieldFilters(self::getOwnFieldValues(SpiceACL::getInstance()->getACLObjectValues($this->id))) as $occurrence => $clauses) {
            $filters[$occurrence] = array_merge($filters[$occurrence] ?? [], $clauses);
        }
        foreach ($objectReferences as $referenceId => $objectReference) {
            if (count($objectReference['fieldvalues']) == 0) continue;

            $filters['must'][] = SpiceFTSACLHandler::getReferenceClause($referenceId, $objectReference['reference']['module'], self::getFTSFieldFilters($objectReference['fieldvalues']));
        }

        // territories
        if (!$this->allorgobjects) {
            $territory = BeanFactory::getBean('SpiceACLTerritories');
            if ($territory && $territory instanceof SpiceACLTerritory && $territory instanceof('SpiceACLTerritory')) {
                $hashes = $territory->getTerritoryHashesForObject($this->id, $this->sysmodule_id);
                if ($hashes !== false) {
                    if (count($hashes) > 0) {
                        $filters['must'][] = [
                            'terms' => [
                                'spiceacl_territories_hash' => $hashes
                            ]
                        ];
                    } else {
                        $filters['must'][] = [
                            'term' => [
                                'spiceacl_territories_hash' => 'nohashfound'
                            ]
                        ];
                    }
                }
            }
        }

        //only one filter
        $retFilters = [];
        if (count($filters) > 0) {
            $retFilters = [
                'bool' => $filters
            ];
        }

        return $retFilters;

    }

    /**
     * returns the elastic clauses of the ownership criteria, each one qualifying on its own
     * @param array $criteria the owner / creator / reportees / orgunit flags and the objectlinkedaccesstypes
     * @param string $module the module the criteria are evaluated on
     * @param bool $forReference true for the criteria on a referenced record
     * @return array
     * @throws Exception
     */
    private static function getFTSOwnerMatches(array $criteria, string $module, bool $forReference = false): array
    {
        $current_user = AuthenticationController::getInstance()->getCurrentUser();

        $ownermatches = [];
        /** @var UserAbsence $absences */
        $absences = BeanFactory::getBean('UserAbsences');
        if ($criteria['spiceaclowner'] || $criteria['spiceaclcreator']) {
            // check absence substitutes
            $substituteIds = $absences->getSubstituteIDs();

            $userIds = array_merge([$current_user->id], $substituteIds);

            // matches for the owner or coOwner
            if ($criteria['spiceaclowner']) {
                $ownermatches[] = [
                    'terms' => [
                        'assigned_user_id' => $userIds
                    ]
                ];
                $ownermatches[] = [
                    'terms' => [
                        'assigned_user_ids' => $userIds
                    ]
                ];
            }
            // matches for the creator
            if ($criteria['spiceaclcreator']) {
                $ownermatches[] = [
                    'terms' => [
                        'created_by' => $userIds
                    ]
                ];
            }
        }

        // matches for the reportees
        if ($criteria['spiceaclreportees']) {
            $reporteeIDs = $current_user->getReporteesList();

            $ownermatches[] = [
                'terms' => [
                    'assigned_user_id' => $reporteeIDs
                ]
            ];
            $ownermatches[] = [
                'terms' => [
                    'assigned_user_ids' => $reporteeIDs
                ]
            ];
        }

        // get the orgunits of the user and all he is substituting for
        if ($criteria['spiceaclorgunit']) {
            $substituteOrgUnitIds = $absences->getSubstituteOrgUnitIDs();
            $userOrgUnits = $current_user->getOrgUnits(true);
            $orgunitIds =  $current_user->orgunit_id ? array_merge([$current_user->orgunit_id], $substituteOrgUnitIds, $userOrgUnits) : $substituteOrgUnitIds;
            if(count($orgunitIds) > 0){
                $ownermatches[] = [
                    'terms' => [
                        'assigned_orgunit_id' => $orgunitIds
                    ]
                ];
            }
        }

        // matches for the linked access types
        $linkedAccessTypes = $criteria['objectlinkedaccesstypes'] ?? [];
        if (count($linkedAccessTypes) > 0) {
            $seed = BeanFactory::newBean($module);
            foreach ($linkedAccessTypes as $linkedAccessType) {
                $ownermatches[] = SpiceACLLinkedAccess::getFTSClause($seed, $linkedAccessType, $forReference);
            }
        }

        return $ownermatches;
    }

    /**
     * returns the elastic clauses of field values, keyed by the bool occurrence they belong to
     * @param array $fieldvalues as returned by SpiceACL::getACLObjectValues
     * @return array<string, array>
     */
    private static function getFTSFieldFilters(array $fieldvalues): array
    {
        $current_user = AuthenticationController::getInstance()->getCurrentUser();

        $filters = [];
        foreach ($fieldvalues as $fieldvalue) {
            switch ($fieldvalue['operator']) {
                // equal =
                case 'EQ':
                    $filters['must'][] = [
                        'term' => [
                            $fieldvalue['name'] . '.raw' => $fieldvalue['value1']
                        ]
                    ];
                    break;
                    // is not empty
                case 'ISNEMPTY':
                    $filters['must'][] = [
                        'exists' => [
                            'field' => $fieldvalue['name']
                        ]
                    ];
                    break;
                // is empty
                case 'ISEMPTY':
                    $filters['must_not'][] = [
                        'exists' => [
                            'field' => $fieldvalue['name']
                        ]
                    ];
                    break;
                    // current user field
                case 'CU':
                    if (!empty($fieldvalue['value1'])) {
                        # value2 NE compares not equal, anything else equal
                        $filters[$fieldvalue['value2'] == 'NE' ? 'must_not' : 'must'][] = [
                            'term' => [
                                $fieldvalue['name'] . '.raw' => $current_user->{$fieldvalue['value1']}
                            ]
                        ];
                    }
                    break;
                    // not equal
                case 'NE':
                    $filters['must_not'][] = [
                        'term' => [
                            $fieldvalue['name'] . '.raw' => $fieldvalue['value1']
                        ]
                    ];
                    break;
                    // like
                case 'LK':
                    $filters['must'][] = [
                        'wildcard' => [
                            $fieldvalue['name'] => '*' . $fieldvalue['value1'] . '*'
                        ]
                    ];
                    break;
                    // starts with
                case 'SW':
                    $filters['must'][] = [
                        'wildcard' => [
                            $fieldvalue['name'] . '.raw' => $fieldvalue['value1'] . '*'
                        ]
                    ];
                    break;
                // starts not with
                case 'SN':
                    $filters['must_not'][] = [
                        'wildcard' => [
                            $fieldvalue['name'] . '.raw' => $fieldvalue['value1'] . '*'
                        ]
                    ];
                    break;
                    // greater
                case 'GT':
                    // greater equal
                case 'GTE':
                    // less
                case 'LT':
                    // less equal
                case 'LTE':
                    $filters['must'][] = [
                        'range' => [
                            $fieldvalue['name'] => [
                                strtolower($fieldvalue['operator']) => $fieldvalue['value1']
                            ]
                        ]
                    ];
                    break;
                    // in
                case 'IN':
                    $valArray = explode(',', $fieldvalue['value1']);
                    foreach ($valArray as $valIndex => $valValue)
                        $valArray[$valIndex] = trim($valValue);
                    $filters['must'][] = [
                        'terms' => [
                            $fieldvalue['name'] . '.raw' => $valArray
                        ]
                    ];
                    break;
                    // not in
                case 'NI':
                    $valArray = explode(',', $fieldvalue['value1']);
                    foreach ($valArray as $valIndex => $valValue)
                        $valArray[$valIndex] = trim($valValue);
                    $filters['must_not'][] = [
                        'terms' => [
                            $fieldvalue['name'] . '.raw' => $valArray
                        ]
                    ];
                    break;
                case 'SYSHANDLER':
                    if (self::isFieldHandlerClass($fieldvalue['value1'])) {
                        /** @var SpiceACLObjectFieldHandlerI $classInstance */
                        $classInstance = new $fieldvalue['value1']();
                        $condition = $classInstance->getFTSCondition($fieldvalue['name']);
                        if ($condition) {
                            $filters[$condition->key][] = $condition->value;
                        }
                    }
                    break;
            }
        }

        return $filters;
    }

    /**
     * returns the sql condition of the object for a module table: the ownership criteria of the record and its references (any one qualifies),
     * the field values of the record and its references, and the territories of the record
     * @param string $table_name the table or alias the condition addresses
     * @param SpiceBean $bean a bean of the module
     * @return string
     * @throws Exception
     */
    public function getListObjectQuery($table_name, $bean)
    {
        $whereClauses = [];
        $objectReferences = SpiceACLModuleReferences::getObjectReferences($this->id, $bean->_module);

        // owner Query
        $ownerWhereClauses = self::getOwnershipWhereClauses($table_name, $bean, [
            'spiceaclowner' => $this->spiceaclowner,
            'spiceaclcreator' => $this->spiceaclcreator,
            'spiceaclreportees' => $this->spiceaclreportees,
            'spiceaclorgunit' => $this->spiceaclorgunit,
            'objectlinkedaccesstypes' => SpiceACLLinkedAccess::getObjectLinks($this->id, $bean->_module)
        ]);
        foreach ($objectReferences as $objectReference) {
            if (!SpiceACLModuleReferences::hasOwnershipCriteria($objectReference)) continue;

            $ownerWhereClauses[] = self::getReferenceWhereClause($table_name, $objectReference['reference'], function (string $alias, SpiceBean $referencedSeed) use ($objectReference): string {
                return implode(' OR ', self::getOwnershipWhereClauses($alias, $referencedSeed, $objectReference)) ?: '1 = 0';
            });
        }
        if(count($ownerWhereClauses) > 0){
            $whereClauses[] = '(' . implode(' OR ', $ownerWhereClauses) . ')';
        }

        // add Values
        $whereClauses = array_merge($whereClauses, self::getFieldValueWhereClauses($table_name, self::getOwnFieldValues(SpiceACL::getInstance()->getACLObjectValues($this->id))));
        foreach ($objectReferences as $objectReference) {
            if (count($objectReference['fieldvalues']) == 0) continue;

            $whereClauses[] = self::getReferenceWhereClause($table_name, $objectReference['reference'], function (string $alias) use ($objectReference): string {
                return implode(' AND ', self::getFieldValueWhereClauses($alias, $objectReference['fieldvalues'])) ?: '1 = 1';
            });
        }

        // territories
        $territory = BeanFactory::getBean('SpiceACLTerritories');
        if ($territory && $territory instanceof SpiceACLTerritory && $this->allorgobjects != 1) {
            $hashes = $territory->getTerritoryHashesForObject($this->id, $this->sysmodule_id);
            if ($hashes !== false) {
                if (count($hashes) > 0) {
                    $whereClauses[] = "$table_name.spiceacl_territories_hash IN ('" . implode("','", $hashes) . "')";
                } else {
                    // if we have no hash found .. we need to make sure this query does not return anything
                    $whereClauses[] = "$table_name.spiceacl_territories_hash = 'nohashfound'";
                }
            }
        }

        return implode(' AND ', $whereClauses) ?: '1=1';
    }

    /**
     * returns the sql conditions of the ownership criteria on a table, each one qualifying on its own
     * @param string $tableName the table or alias the conditions address
     * @param SpiceBean $bean a bean of the module the table belongs to
     * @param array $criteria the owner / creator / reportees / orgunit flags and the objectlinkedaccesstypes
     * @return string[]
     * @throws Exception
     */
    private static function getOwnershipWhereClauses(string $tableName, SpiceBean $bean, array $criteria): array
    {
        $ownerWhereClauses = [];
        if ($criteria['spiceaclowner']) $ownerWhereClauses[] = '(' . SpiceACLUsers::generateCurrentUserWhereClause($tableName, $bean) . ')';
        if ($criteria['spiceaclcreator']) $ownerWhereClauses[] = '(' . SpiceACLUsers::generateCreatedByWhereClause($tableName, $bean) . ')';
        if ($criteria['spiceaclreportees'] && $reporteesWhere = SpiceACLUsers::generateReporteesWhereClause($tableName, $bean)) {
            $ownerWhereClauses[] = '(' . $reporteesWhere . ')';
        }
        if ($criteria['spiceaclorgunit']) {
            $orgUnitWhere = SpiceACLUsers::generateOrgUnitWhereClause($tableName, $bean);
            if ($orgUnitWhere !== false) $ownerWhereClauses[] = "($orgUnitWhere)";
        }
        foreach ($criteria['objectlinkedaccesstypes'] ?? [] as $linkedAccessType) {
            $ownerWhereClauses[] = '(' . SpiceACLLinkedAccess::getWhereClause($tableName, $bean, $linkedAccessType) . ')';
        }

        return $ownerWhereClauses;
    }

    /**
     * returns the sql condition restricting a table to the records whose referenced record meets a condition
     * @param string $tableName the table or alias of the records
     * @param array $reference the reference
     * @param callable $buildCondition receives the alias of the referenced table and a bean of the referenced module, returns the condition on the referenced record
     * @return string
     * @throws Exception
     */
    private static function getReferenceWhereClause(string $tableName, array $reference, callable $buildCondition): string
    {
        $referencedSeed = BeanFactory::newBean($reference['module']);
        $referencedTable = $referencedSeed->_tablename;

        # the referenced table keeps its own name as alias, which the user conditions rely on for the users table, unless it would clash with the outer table
        $alias = $referencedTable == $tableName ? 'aclreference' : $referencedTable;

        return "$tableName.{$reference['fieldname']} IN (SELECT $alias.id FROM $referencedTable $alias WHERE $alias.deleted = 0 AND (" . $buildCondition($alias, $referencedSeed) . "))";
    }

    /**
     * returns the sql conditions of field values on a table, all of them to be met
     * @param string $tableName the table or alias the conditions address
     * @param array $fieldvalues as returned by SpiceACL::getACLObjectValues
     * @return string[]
     */
    private static function getFieldValueWhereClauses(string $tableName, array $fieldvalues): array
    {
        $db = DBManagerFactory::getInstance();
        $current_user = AuthenticationController::getInstance()->getCurrentUser();

        $whereClauses = [];
        foreach ($fieldvalues as $fieldvalue) {
            $column = "$tableName.{$fieldvalue['name']}";
            $value = $db->quote((string)$fieldvalue['value1']);
            $valueList = fn(): string => "'" . implode("','", array_map(fn($valValue) => $db->quote(trim($valValue)), explode(',', (string)$fieldvalue['value1']))) . "'";

            switch ($fieldvalue['operator']) {
                case 'EQ':
                    $whereClauses[] = "$column = '$value'";
                    break;
                case 'ISEMPTY':
                    $whereClauses[] = "($column = '' OR $column IS NULL)";
                    break;
                case 'ISNEMPTY':
                    $whereClauses[] = "($column != '' AND $column IS NOT NULL)";
                    break;
                case 'CU':
                    if (!empty($fieldvalue['value1'])) {
                        $userValue = $db->quote((string)$current_user->{$fieldvalue['value1']});
                        # value2 NE compares not equal (an empty field counts as not equal), anything else equal
                        $whereClauses[] = $fieldvalue['value2'] == 'NE'
                            ? "($column <> '$userValue' OR $column IS NULL)"
                            : "$column = '$userValue'";
                    }
                    break;
                case 'NE':
                    $whereClauses[] = "$column <> '$value'";
                    break;
                case 'LK':
                    $whereClauses[] = "$column LIKE '%$value%'";
                    break;
                case 'SW':
                    $whereClauses[] = "$column LIKE '$value%'";
                    break;
                case 'SN':
                    $whereClauses[] = "$column NOT LIKE '$value%'";
                    break;
                case 'GT':
                    $whereClauses[] = "$column > '$value'";
                    break;
                case 'GTE':
                    $whereClauses[] = "$column >= '$value'";
                    break;
                case 'LT':
                    $whereClauses[] = "$column < '$value'";
                    break;
                case 'LTE':
                    $whereClauses[] = "$column <= '$value'";
                    break;
                case 'IN':
                    $whereClauses[] = "$column IN (" . $valueList() . ")";
                    break;
                case 'NI':
                    $whereClauses[] = "$column NOT IN (" . $valueList() . ")";
                    break;
                case 'SYSHANDLER':
                    if (self::isFieldHandlerClass($fieldvalue['value1'])) {
                        /** @var SpiceACLObjectFieldHandlerI $classInstance */
                        $classInstance = new $fieldvalue['value1']();
                        $whereClauses[] = $classInstance->getDBCondition($tableName, $fieldvalue['name']);
                    }
                    break;
            }
        }

        return $whereClauses;
    }

    /**
     * check if the class is a field handler class that implements SpiceACLObjectFieldHandlerI
     * @param string $class
     * @return bool
     */
    private static function isFieldHandlerClass(string $class): bool
    {
        return class_exists($class) && is_subclass_of($class, SpiceACLObjectFieldHandlerI::class);
    }

    /*
     * checks a bean against objectfields
     */
    public function checkBeanObjectFieldAccess($bean, $objectelementvalues)
    {
        $current_user = AuthenticationController::getInstance()->getCurrentUser();

        //Coming from list view, bean is empty  and no territory_hash
        //therefore return true
        if (empty($bean->id))
            return true;

        // if we have none ... return true
        if (empty($objectelementvalues)) {
            return true;
        }

        // go through all creiteria and see if they match
        foreach ($objectelementvalues as $fieldname => $fieldvalues) {
            $authObjectAccess = false;

            switch ($fieldvalues['operator']) {
                case 'EQ':
                    if ($bean->{$fieldname} == $fieldvalues['value1']) {
                        $authObjectAccess = true;
                    }
                    break;
                case 'ISEMPTY':
                    if (empty($bean->{$fieldname})) {
                        $authObjectAccess = true;
                    }
                    break;
                case 'ISNEMPTY':
                    if (!empty($bean->{$fieldname})) {
                        $authObjectAccess = true;
                    }
                    break;
                case 'CU':
                    if (!empty($fieldvalues['value1'])) {
                        # value2 NE compares not equal, anything else equal
                        $isEqual = $bean->{$fieldname} == $current_user->{$fieldvalues['value1']};
                        $authObjectAccess = $fieldvalues['value2'] == 'NE' ? !$isEqual : $isEqual;
                    }
                    break;
                case 'NE':
                    if ($bean->{$fieldname} != $fieldvalues['value1']) {
                        $authObjectAccess = true;
                    }
                    break;
                case 'IN':
                    $valArray = explode(',', $fieldvalues['value1']);
                    foreach ($valArray as $valIndex => $valValue)
                        $valArray[$valIndex] = trim($valValue);
                    if (array_search($bean->{$fieldname}, $valArray) !== false) {
                        $authObjectAccess = true;
                    }
                    break;
                case 'NI':
                    $valArray = explode(',', $fieldvalues['value1']);
                    foreach ($valArray as $valIndex => $valValue)
                        $valArray[$valIndex] = trim($valValue);
                    if (array_search($bean->{$fieldname}, $valArray) === false) {
                        $authObjectAccess = true;
                    }
                    break;
                case 'GT':
                    if ($bean->{$fieldname} > $fieldvalues['value1']) {
                        $authObjectAccess = true;
                    }
                    break;
                case 'GTE':
                    if ($bean->{$fieldname} >= $fieldvalues['value1']) {
                        $authObjectAccess = true;
                    }
                    break;
                case 'LT':
                    if ($bean->{$fieldname} < $fieldvalues['value1']) {
                        $authObjectAccess = true;
                    }
                    break;
                case 'LTE':
                    if ($bean->{$fieldname} <= $fieldvalues['value1']) {
                        $authObjectAccess = true;
                    }
                    break;
                case 'LK':
                    if (strpos($bean->{$fieldname}, $fieldvalues['value1']) !== false) {
                        $authObjectAccess = true;
                    }
                    break;
                case 'SW':
                    if (preg_match('/^' . $fieldvalues['value1'] . '/', $bean->{$fieldname}) !== false) {
                        $authObjectAccess = true;
                    }
                    break;
                case 'SN':
                    if (preg_match('/^' . $fieldvalues['value1'] . '/', $bean->{$fieldname}) !== true) {
                        $authObjectAccess = true;
                    }
                    break;
                case 'ig':
                case 'ignore': //BWC
                case '':
                    $authObjectAccess = true;
                    break;
                case 'SYSHANDLER':
                    if (self::isFieldHandlerClass($fieldvalues['value1'])) {
                        /** @var SpiceACLObjectFieldHandlerI $classInstance */
                        $classInstance = new $fieldvalues['value1']();
                        if ($classInstance->checkFieldAccess($bean->{$fieldname})) {
                            $authObjectAccess = true;
                        }
                    }
                    break;
            }

            // if we did not get a match .. return false -> no access
            if (!$authObjectAccess)
                return false;
        }

        return true;
    }

    /**
     * the IDs of the ACL objects an existing profile uses
     * @return string[]
     * @throws Exception when the profile links cannot be read
     */
    public static function getObjectIdsUsedByProfiles(): array
    {
        $rows = DBManagerFactory::getInstance()->fetchAll("SELECT DISTINCT po.spiceaclobject_id FROM spiceaclprofiles_spiceaclobjects po INNER JOIN spiceaclprofiles p ON p.id = po.spiceaclprofile_id AND p.deleted = 0 WHERE po.deleted = 0");

        return array_column($rows, 'spiceaclobject_id');
    }

    /**
     * whether the object may be deleted: it is not active and no profile uses it
     * @return bool
     * @throws Exception when the profile links cannot be read
     */
    public function isDeletable(): bool
    {
        return $this->status != 'r' && !in_array($this->id, self::getObjectIdsUsedByProfiles());
    }

    /**
     * deletes the object, refused while it is active or a profile uses it
     * @param string $id
     * @return void
     * @throws ForbiddenException when the object is active or used by a profile
     * @throws Exception when deleting fails
     */
    public function mark_deleted($id)
    {
        if (!$this->isDeletable()) {
            throw (new ForbiddenException('Only an inactive ACL object no profile uses can be deleted.'))->setErrorCode('aclObjectInUse');
        }

        parent::mark_deleted($id);
    }

    /*
     * write the hashes for a Object to the DB ... including Profile Information
     */
    public function activate()
    {
        $db = DBManagerFactory::getInstance();

        $territory = BeanFactory::getBean('SpiceACLTerritories');
        $this->allorgobjects = 1;

        if ($territory instanceof SpiceACLTerritory) {
            # check if we have a profile that has no specific org objects assigned
            $objectValuesArray = [];
            $objectValues = $db->query("SELECT * FROM spiceaclobjectsterritoryelementvalues WHERE spiceaclobject_id ='$this->id'");

            while ($objectValue = $db->fetchByAssoc($objectValues)) {

                $values = json_decode(html_entity_decode($objectValue['value']));

                if (array_search('*', $values) === false) {
                    $this->allorgobjects = 0;
                }

                $objectValuesArray[$objectValue['spiceaclterritoryelement_id']] = $values;
            }

            if ($this->allorgobjects == 0) {
                $territory->activateACLObject($this->spiceacltype_module, $this->id, $objectValuesArray);
            }
        }

        $this->status = 'r';
        $this->save();

        return ['status' => 'success'];
    }

    /**
     * deactiovates the Object anbd also if territorry management is active cleans out all hashes
     *
     * @return string[]
     */
    public function deactivate()
    {
        $territory = BeanFactory::getBean('SpiceACLTerritories');
        if ($territory && $territory instanceof SpiceACLTerritory ) {
            $territory->deactivateACLObject($this->id);
        }

        // set the status
        $this->status = 'd';
        $this->save();

        return ['status' => 'success'];
    }

}
