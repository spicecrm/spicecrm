<?php
/***** SPICE-HEADER-SPACEHOLDER *****/

namespace SpiceCRM\modules\SpiceACLObjects;

use SpiceCRM\includes\ErrorHandlers\BadRequestException;
use SpiceCRM\includes\ErrorHandlers\ConflictException;
use SpiceCRM\includes\ErrorHandlers\DatabaseException;
use SpiceCRM\includes\SpiceBeans\api\handlers\SpiceBeanHandler;
use SpiceCRM\includes\SpiceBeans\BeanFactory;
use SpiceCRM\includes\SpiceBeans\SpiceModules;
use SpiceCRM\includes\SpiceDictionary\database\DBManagerFactory;
use SpiceCRM\includes\utils\SpiceUtils;
use SpiceCRM\modules\SpiceACL\SpiceACLLinkedAccess;
use SpiceCRM\modules\SpiceACL\SpiceACLModuleReferences;
use SpiceCRM\modules\SpiceACLObjects\interfaces\SpiceACLObjectFieldHandlerI;
use stdClass;

class SpiceACLObjectsRESTHandler
{
    /**
     * get usage count of SpiceACLObjects for all modules
     * @return mixed
     */
    public function getAuthTypes(){
        $seed = BeanFactory::getBean('SpiceACLObjects');
        return $seed->generateTypes();
    }

    /**
     * the acl module with its fields, actions, linked access types and references
     * @param string $id sysmoduleid
     * @return array
     * @throws \Exception
     */
    public function getACLModule($id) {
        $db = DBManagerFactory::getInstance();
        $quotedId = $db->quoted((string) $id);

        $details = SpiceModules::getInstance()->getModuleDetails(moduleId: $id);

        $retArray = [
            'type' => [
                'id' => $details['id'],
                'module' => $details['module'],
                'scope' => $details['scope'],
            ], // $db->fetchByAssoc($db->query("SELECT sysmodules.id, sysmodules.module, 'g' scope FROM sysmodules WHERE id = '$id' UNION SELECT syscustommodules.id, syscustommodules.module, 'c' scope FROM syscustommodules WHERE id = '$id'")),
            'authtypefields' => [],
            'authtypeactions' => []
        ];

        // get field values
        $authTypeFields = $db->query("SELECT id, name, 'g' scope, (SELECT count(v.id) FROM spiceaclobjectvalues v INNER JOIN spiceaclobjects o ON o.id = v.spiceaclobject_id AND o.deleted = 0 WHERE v.spiceaclmodulefield_id = spiceaclmodulefields.id) usagecount FROM spiceaclmodulefields WHERE sysmodule_id = {$quotedId}");
        while ($authTypeField = $db->fetchByAssoc($authTypeFields)) {
            // get the dictionary info for the field
            $retArray['authtypefields'][] = $authTypeField;
        }

        // get custom field values
        $authTypeCustomFields = $db->query("SELECT id, name, 'c' scope, (SELECT count(v.id) FROM spiceaclobjectvalues v INNER JOIN spiceaclobjects o ON o.id = v.spiceaclobject_id AND o.deleted = 0 WHERE v.spiceaclmodulefield_id = spiceaclcustommodulefields.id) usagecount FROM spiceaclcustommodulefields WHERE sysmodule_id = {$quotedId}");
        while ($authTypeCustomField = $db->fetchByAssoc($authTypeCustomFields)) {
            $retArray['authtypefields'][] = $authTypeCustomField;
        }

        // get the linked access types and the links that qualify for one
        $retArray['authtypelinks'] = $this->getACLModuleLinkedAccessTypes($id);
        $retArray['eligiblelinks'] = SpiceACLLinkedAccess::getEligibleLinks($details['module']);

        // get the acl references and the links that qualify for one
        $retArray['authtypereferences'] = $this->getACLModuleReferences($id);
        $retArray['eligiblereferences'] = SpiceACLModuleReferences::getEligibleLinks($details['module']);

        // get action values
        $authTypeActions = $db->query("SELECT id, action, description,'g' scope, (SELECT count(oa.id) FROM spiceaclobjectactions oa INNER JOIN spiceaclobjects o ON o.id = oa.spiceaclobject_id AND o.deleted = 0 WHERE oa.spiceaclaction_id = spiceaclmoduleactions.id) usagecount FROM spiceaclmoduleactions WHERE sysmodule_id = {$quotedId}");
        while ($authTypeAction = $db->fetchByAssoc($authTypeActions)) {
            $retArray['authtypeactions'][] = $authTypeAction;
        }

        // get custom action values
        $authTypeCustomActions = $db->query("SELECT id, action, description,'c' scope, (SELECT count(oa.id) FROM spiceaclobjectactions oa INNER JOIN spiceaclobjects o ON o.id = oa.spiceaclobject_id AND o.deleted = 0 WHERE oa.spiceaclaction_id = spiceaclcustommoduleactions.id) usagecount FROM spiceaclcustommoduleactions WHERE sysmodule_id = {$quotedId}");
        while ($authTypeCustomAction = $db->fetchByAssoc($authTypeCustomActions)) {
            $retArray['authtypeactions'][] = $authTypeCustomAction;
        }

        return $retArray;
    }

    /**
     * @param $typeId
     * @param $field
     * @return array
     * @throws \Exception
     */
    public function addACLModuleField($field)
    {
        $tablename = $field['scope'] == 'c' ? 'spiceaclcustommodulefields' : 'spiceaclmodulefields';

        DBManagerFactory::getInstance()->insertQuery($tablename, $field);

        return true;
    }

    /**
     * delete record in table spiceaclmodulefields
     *
     * @param $id
     * @return bool[]
     * @throws ConflictException
     * @throws \Exception
     */
    public function deleteACLModuleField($id)
    {
        $this->assertUnused('spiceaclobjectvalues', 'spiceaclmodulefield_id', $id);

        $db = DBManagerFactory::getInstance();
        $quotedId = $db->quoted((string) $id);
        $db->query("DELETE FROM spiceaclmodulefields WHERE id = {$quotedId}");
        $db->query("DELETE FROM spiceaclcustommodulefields WHERE id = {$quotedId}");
        return ['success' => true];
    }

    /**
     * returns the linked access types configured for a module, global and custom ones
     * @param string $sysmoduleId
     * @return array<int, array{id: string, sysmodule_id: string, linkname: string, linkedaccesstype: string, rolefield: ?string, rolevalues: ?string, scope: string}>
     * @throws DatabaseException
     */
    public function getACLModuleLinkedAccessTypes(string $sysmoduleId): array
    {
        $module = SpiceModules::getInstance()->moduleMap[$sysmoduleId] ?? '';

        $linkedAccessTypes = [];
        foreach (SpiceACLLinkedAccess::getModuleLinks($module) as $linkId => $linkedAccessType) {
            $linkedAccessTypes[] = array_merge($linkedAccessType, ['usagecount' => $this->getUsageCount('spiceaclobjectlinkedaccesstypes', 'spiceaclmodulelink_id', $linkId)]);
        }

        return $linkedAccessTypes;
    }

    /**
     * returns the acl references of a module, each with the referenced module, the key field and in how many acl objects it is used
     * @param string $sysmoduleId
     * @return array<int, array{id: string, sysmodule_id: string, linkname: string, scope: string, module: string, sysmodule_reference_id: string, fieldname: string, usagecount: int}>
     * @throws DatabaseException
     */
    public function getACLModuleReferences(string $sysmoduleId): array
    {
        $module = SpiceModules::getInstance()->moduleMap[$sysmoduleId] ?? '';

        $references = [];
        foreach (SpiceACLModuleReferences::getModuleReferences($module) as $referenceId => $reference) {
            $references[] = array_merge($reference, ['usagecount' => $this->getReferenceUsageCount($referenceId)]);
        }

        return $references;
    }

    /**
     * returns in how many conditions of acl objects that are not deleted an acl reference is used: field values, user access links and owner flags
     * @param string $referenceId
     * @return int
     * @throws DatabaseException
     */
    private function getReferenceUsageCount(string $referenceId): int
    {
        return $this->getUsageCount('spiceaclobjectvalues', 'spiceaclmodulereference_id', $referenceId)
            + $this->getUsageCount('spiceaclobjectlinkedaccesstypes', 'spiceaclmodulereference_id', $referenceId)
            + $this->getUsageCount('spiceaclobjectreferences', 'spiceaclmodulereference_id', $referenceId);
    }

    /**
     * adds an acl reference to a module, the link has to qualify and must not be referenced yet
     * @param string $sysmoduleId
     * @param string $referenceId
     * @param array{scope: string, linkname: string, package?: string, version?: string} $referenceData
     * @return array the stored acl reference
     * @throws BadRequestException
     * @throws DatabaseException
     */
    public function addACLModuleReference(string $sysmoduleId, string $referenceId, array $referenceData): array
    {
        $module = SpiceModules::getInstance()->moduleMap[$sysmoduleId] ?? '';

        $eligibleLinks = array_column(SpiceACLModuleReferences::getEligibleLinks($module), null, 'linkname');
        $eligibleLink = $eligibleLinks[$referenceData['linkname'] ?? ''] ?? null;
        if (!$eligibleLink) {
            throw new BadRequestException('The link is not a many-to-one link to a module under acl that stores the id of the referenced record on the record itself.');
        }

        if (in_array($referenceData['linkname'], array_column(SpiceACLModuleReferences::getModuleReferences($module), 'linkname'))) {
            throw new BadRequestException('The module already references this link.');
        }

        $record = [
            'id' => $referenceId,
            'sysmodule_id' => $sysmoduleId,
            'linkname' => $referenceData['linkname'],
            'package' => ($referenceData['package'] ?? null) ?: null,
            'version' => ($referenceData['version'] ?? null) ?: null
        ];

        $table = $referenceData['scope'] == 'g' ? 'spiceaclmodulereferences' : 'spiceaclcustommodulereferences';
        DBManagerFactory::getInstance()->insertQuery($table, $record);

        SpiceACLModuleReferences::clearCache();

        return array_merge($record, $eligibleLink, ['scope' => $referenceData['scope'] == 'g' ? 'g' : 'c', 'usagecount' => 0]);
    }

    /**
     * deletes an acl reference of a module, refused while an acl object that is not deleted uses it; conditions left in deleted acl objects are removed with it
     * @param string $referenceId
     * @return array{success: bool}
     * @throws ConflictException
     * @throws DatabaseException
     */
    public function deleteACLModuleReference(string $referenceId): array
    {
        if ($this->getReferenceUsageCount($referenceId) > 0) {
            throw new ConflictException('It is still used in an ACL object and cannot be deleted.');
        }

        $db = DBManagerFactory::getInstance();
        $referenceId = $db->quote($referenceId);

        $db->query("DELETE FROM spiceaclmodulereferences WHERE id = '$referenceId'");
        $db->query("DELETE FROM spiceaclcustommodulereferences WHERE id = '$referenceId'");
        $db->query("DELETE FROM spiceaclobjectvalues WHERE spiceaclmodulereference_id = '$referenceId'");
        $db->query("DELETE FROM spiceaclobjectlinkedaccesstypes WHERE spiceaclmodulereference_id = '$referenceId'");
        $db->query("DELETE FROM spiceaclobjectreferences WHERE spiceaclmodulereference_id = '$referenceId'");

        SpiceACLModuleReferences::clearCache();

        return ['success' => true];
    }

    /**
     * returns in how many acl objects that are not deleted a field, action or user access link of an acl type is used
     * @param string $table the table holding the selection per acl object
     * @param string $column the column of that table referencing the field, action or user access link
     * @param string $id the id of the field, action or user access link
     * @return int
     * @throws DatabaseException
     */
    private function getUsageCount(string $table, string $column, string $id): int
    {
        $db = DBManagerFactory::getInstance();
        $row = $db->fetchByAssoc($db->query("SELECT count($table.id) usagecount FROM $table INNER JOIN spiceaclobjects o ON o.id = $table.spiceaclobject_id AND o.deleted = 0 WHERE $table.$column = '{$db->quote($id)}'"));

        return (int)($row['usagecount'] ?? 0);
    }

    /**
     * throws if a field, action or user access link of an acl type is still used in an acl object
     * @param string $table the table holding the selection per acl object
     * @param string $column the column of that table referencing the field, action or user access link
     * @param string $id the id of the field, action or user access link
     * @return void
     * @throws ConflictException
     * @throws DatabaseException
     */
    private function assertUnused(string $table, string $column, string $id): void
    {
        if ($this->getUsageCount($table, $column, $id) > 0) {
            throw new ConflictException('It is still used in an ACL object and cannot be deleted.');
        }
    }

    /**
     * adds a linked access type to a module, the link has to qualify and the name has to be unique within the module
     * @param string $sysmoduleId
     * @param string $linkId
     * @param array{scope: string, linkname: string, linkedaccesstype: string, rolefield?: string, rolevalues?: string, package?: string, version?: string} $linkData
     * @return array the stored linked access type
     * @throws BadRequestException
     * @throws DatabaseException
     */
    public function addACLModuleLinkedAccessType(string $sysmoduleId, string $linkId, array $linkData): array
    {
        $module = SpiceModules::getInstance()->moduleMap[$sysmoduleId] ?? '';
        $this->validateLinkedAccessType($module, $linkData);

        $record = [
            'id' => $linkId,
            'sysmodule_id' => $sysmoduleId,
            'linkname' => $linkData['linkname'],
            'linkedaccesstype' => $linkData['linkedaccesstype'],
            'rolefield' => ($linkData['rolefield'] ?? null) ?: null,
            'rolevalues' => ($linkData['rolevalues'] ?? null) ?: null,
            'package' => ($linkData['package'] ?? null) ?: null,
            'version' => ($linkData['version'] ?? null) ?: null
        ];

        $table = $linkData['scope'] == 'g' ? 'spiceaclmodulelinks' : 'spiceaclcustommodulelinks';
        DBManagerFactory::getInstance()->insertQuery($table, $record);

        SpiceACLLinkedAccess::clearCache();

        return array_merge($record, ['scope' => $linkData['scope'] == 'g' ? 'g' : 'c', 'usagecount' => 0]);
    }

    /**
     * checks that a linked access type points at a qualifying link, uses a role field of that link and has a unique, index safe name
     * @param string $module
     * @param array $linkData
     * @return void
     * @throws BadRequestException
     * @throws DatabaseException
     */
    private function validateLinkedAccessType(string $module, array $linkData): void
    {
        if (!preg_match('/^[a-z][a-z0-9_]*$/', $linkData['linkedaccesstype'] ?? '')) {
            throw new BadRequestException('The linked access type name may only contain lowercase letters, digits and underscores and has to start with a letter.');
        }

        if (in_array($linkData['linkedaccesstype'], SpiceACLLinkedAccess::getIndexFieldNames($module))) {
            throw new BadRequestException('A linked access type with this name already exists for the module.');
        }

        $eligibleLinks = array_column(SpiceACLLinkedAccess::getEligibleLinks($module), null, 'linkname');
        $eligibleLink = $eligibleLinks[$linkData['linkname'] ?? ''] ?? null;
        if (!$eligibleLink) {
            throw new BadRequestException('The link does not point at a module a user can be represented by.');
        }

        if (!empty($linkData['rolefield']) && !in_array($linkData['rolefield'], array_column($eligibleLink['rolefields'], 'name'))) {
            throw new BadRequestException('The role field is not a field of the link table.');
        }
    }

    /**
     * deletes a user access link of a module, refused while an acl object uses it; selections left in deleted acl objects are removed with it
     * @param string $linkId
     * @return array{success: bool}
     * @throws ConflictException
     * @throws DatabaseException
     */
    public function deleteACLModuleLinkedAccessType(string $linkId): array
    {
        $this->assertUnused('spiceaclobjectlinkedaccesstypes', 'spiceaclmodulelink_id', $linkId);

        $db = DBManagerFactory::getInstance();
        $linkId = $db->quote($linkId);

        $db->query("DELETE FROM spiceaclmodulelinks WHERE id = '$linkId'");
        $db->query("DELETE FROM spiceaclcustommodulelinks WHERE id = '$linkId'");
        $db->query("DELETE FROM spiceaclobjectlinkedaccesstypes WHERE spiceaclmodulelink_id = '$linkId'");

        SpiceACLLinkedAccess::clearCache();

        return ['success' => true];
    }

    /**
     * get actions defined for module
     *
     * @param $sysmoduleid
     * @return array
     * @throws \Exception
     */
    public function getACLModuleActions($sysmoduleid) {
        $db = DBManagerFactory::getInstance();
        $actions = [];
        $quotedModuleId = $db->quoted((string) $sysmoduleid);

        $actionsObj = $db->query("SELECT * FROM spiceaclmoduleactions WHERE sysmodule_id = {$quotedModuleId}");
        while($action = $db->fetchByassoc($actionsObj)){
            $actions[] = [
                'id' => $action['id'],
                'action' => $action['action'],
                'description' => $action['description']
            ];
        }

        $customActionsObj = $db->query("SELECT * FROM spiceaclcustommoduleactions WHERE sysmodule_id = {$quotedModuleId}");
        while($customAction = $db->fetchByassoc($customActionsObj)){
            $actions[] = [
                'id' => $customAction['id'],
                'action' => $customAction['action'],
                'description' => $customAction['description']
            ];
        }

        return $actions;
    }

    /**
     * @param $sysmoduleid
     * @param $action
     * @return array
     * @throws \Exception
     */
    public function addACLModuleAction($action)
    {
        $tablename = $action['scope'] == 'c' ? 'spiceaclcustommoduleactions' : 'spiceaclmoduleactions';

        DBManagerFactory::getInstance()->insertQuery($tablename, $action);

        return true;
    }

    /**
     * @param $id
     * @return bool[]
     * @throws ConflictException
     * @throws \Exception
     */
    public function deleteACLModuleAction($id)
    {
        $this->assertUnused('spiceaclobjectactions', 'spiceaclaction_id', $id);

        $db = DBManagerFactory::getInstance();
        $quotedId = $db->quoted((string) $id);
        $db->query("DELETE FROM spiceaclmoduleactions WHERE id = {$quotedId}");
        $db->query("DELETE FROM spiceaclcustommoduleactions WHERE id = {$quotedId}");
        return ['success' => true];
    }

    /**
     * get SpiceACLObjects all | by module | by search term, each with used_by_profile telling whether a profile uses it
     * @param array{moduleid?: string, searchterm?: string} $params
     * @return array
     * @throws \Exception when the acl objects cannot be read
     */
    public function getSpiceACLObjects($params)
    {
        $db = DBManagerFactory::getInstance();
        $addFilter = '';

        if (isset($params['moduleid'])){
            $addFilter= "spiceaclobjects.sysmodule_id = " . $db->quoted((string) $params['moduleid']);
        }

        if (isset($params['searchterm'])) {
            if($addFilter != '') $addFilter .= ' AND ';
            $addFilter .= "spiceaclobjects.name like " . $db->quoted('%' . $params['searchterm'] . '%');
        }

        $seed = BeanFactory::getBean('SpiceACLObjects');
        $list = $seed->get_full_list('name', $addFilter);

        $retArray = [];
        $resthandler = new SpiceBeanHandler();
        $usedObjectIds = SpiceACLObject::getObjectIdsUsedByProfiles();
        foreach($list as $aclObject){
            # the manager offers to delete an inactive object no profile uses
            $retArray[] = array_merge($resthandler->mapBeanToArray('SpiceACLObjects', $aclObject), ['used_by_profile' => in_array($aclObject->id, $usedObjectIds)]);
        }

        return $retArray;
    }

    /**
     * activate SpiceACLObject
     *
     * @param $id
     * @return mixed
     */
    public function activateObject($id)
    {
        $object = BeanFactory::getBean('SpiceACLObjects', $id);
        return $object->activate();
    }

    /**
     * deactivate SpiceACLObject
     *
     * @param $id
     * @return mixed
     */
    public function deactivateObject($id)
    {
        $object = BeanFactory::getBean('SpiceACLObjects', $id);
        return $object->deactivate();
    }

    /**
     * function to set default ACLObjects for module
     *
     * @param $app
     * @param $module_params
     * @return array|null
     * @throws \SpiceCRM\includes\ErrorHandlers\ConflictException
     * @throws \SpiceCRM\includes\ErrorHandlers\Exception
     * @throws \SpiceCRM\includes\ErrorHandlers\NotFoundException
     */
    public function createDefaultACLObjectsForModule($app, $module_params)
    {
        //get the module name
        //get all objects for the module
        $module = $module_params["moduleid"];
        $module_name = $module_params["modulename"];

        $objects = json_encode($this->getSpiceACLObjects($module));

        // check if the module has no objects and the module supports acl
        if(empty($objects)){
            return null;
        }

        //Actions
        $list = new stdClass();
        $list->spiceaclaction_id = "list";

        $listrelated = new stdClass();
        $listrelated->spiceaclaction_id = "listrelated";

        $view = new stdClass();
        $view->spiceaclaction_id = "view";

        $edit = new stdClass();
        $edit->spiceaclaction_id = "edit";

        $editrelated = new stdClass();
        $editrelated->spiceaclaction_id = "editrelated";

        $create = new stdClass();
        $create->spiceaclaction_id = "create";

        $deleterelated = new stdClass();
        $deleterelated->spiceaclaction_id = "deleterelated";

        $delete = new stdClass();
        $delete->spiceaclaction_id = "delete";

        $export = new stdClass();
        $export->spiceaclaction_id = "export";

        $import = new stdClass();
        $import->spiceaclaction_id = "import";



        // default objects
        $accounts_manage_own = new SpiceACLObject();
        $accounts_manage_own->name = $module_name . ' manage own';
        $accounts_manage_own->spiceaclowner = '1';
        $accounts_manage_own->objectactions = [$list, $listrelated, $view, $edit, $editrelated, $create, $deleterelated];

        $accounts_access_all = new SpiceACLObject();
        $accounts_access_all->name = $module_name . ' access all';
        $accounts_access_all->spiceaclowner = '0';
        $accounts_access_all->objectactions = [$list, $listrelated, $view];

        $accounts_manage_all = new SpiceACLObject();
        $accounts_manage_all->name = $module_name . ' manage all';
        $accounts_manage_all->spiceaclowner = '0';
        $accounts_manage_all->objectactions = [$list, $listrelated, $view, $edit, $editrelated, $create, $deleterelated];

        $accounts_import_all = new SpiceACLObject();
        $accounts_import_all->name = $module_name . ' import all';
        $accounts_import_all->spiceaclowner = '0';
        $accounts_import_all->objectactions = [$list, $listrelated, $view, $edit, $editrelated, $create, $import];

        $accounts_export_own = new SpiceACLObject();
        $accounts_export_own->name = $module_name . ' export own';
        $accounts_export_own->spiceaclowner = '1';
        $accounts_export_own->objectactions = [$list, $listrelated, $view, $export];

        $accounts_export_all = new SpiceACLObject();
        $accounts_export_all->name = $module_name . ' export all';
        $accounts_export_all->spiceaclowner = '0';
        $accounts_export_all->objectactions = [$list, $listrelated, $view, $export];

        $accounts_delete_own = new SpiceACLObject();
        $accounts_delete_own->name = $module_name . ' manage+delete own';
        $accounts_delete_own->spiceaclowner = '1';
        $accounts_delete_own->objectactions = [$list, $listrelated, $view, $edit, $editrelated, $create, $deleterelated, $delete];

        $accounts_delete_all = new SpiceACLObject();
        $accounts_delete_all->name = $module_name . ' manage+delete all';
        $accounts_delete_all->spiceaclowner = '0';
        $accounts_delete_all->objectactions = [$list, $listrelated, $view, $edit, $editrelated, $create, $deleterelated, $delete];

        $allObjects = [];
        array_push($allObjects, $accounts_manage_own);
        array_push($allObjects, $accounts_delete_own);
        array_push($allObjects, $accounts_import_all);
        array_push($allObjects, $accounts_delete_all);
        array_push($allObjects, $accounts_access_all);
        array_push($allObjects, $accounts_export_own);
        array_push($allObjects, $accounts_manage_all);
        array_push($allObjects, $accounts_export_all);

        $returnArray = [];
        // go through the objects and set the data, which are equal to all objects && save the objects
        foreach ($allObjects as $object) {

            $object->id = SpiceUtils::createGuid();
            $object->status = "d";
            $object->spiceaclobjecttype = "0";
            $object->sysmodule_id = $module;
            $object->spiceacltype_module = $module_name;

            //set description text
            if($object->spiceaclowner == '1') {
                $object->description = 'This object is limited to its own records! Following actions are allowed: ';
            } else {
                $object->description = 'Following actions are allowed for ALL entries: ';
            }

            // set object ids for actions && write actions to description
            foreach ($object->objectactions as $action) {
                $action->spiceaclobject_id = $object->id;
                $object->description .= $action->spiceaclaction_id . ", ";
            }

            $object->objectactions = json_encode($object->objectactions);
            $KRESTModuleHandler = new SpiceBeanHandler($app);
            // save the object
            array_push($returnArray, $KRESTModuleHandler->add_bean('SpiceACLObjects', $object->id, (array)$object));
        }
        return $returnArray;
    }

///////////////////////////////////////////////////////////////////////////////////////
//    public function deleteAuthType($id)
//    {
//        $db = DBManagerFactory::getInstance();
//
//        $db->query("DELETE FROM kauthtypes WHERE id = '$id'");
//
//        return true;
//    }
//
//    public function getAuthObject($id)
//    {
//        $db = DBManagerFactory::getInstance();
//
//        $retArray = [
//            'object' => $db->fetchByAssoc($db->query("SELECT * FROM kauthobjects WHERE id = '$id'"))
//        ];
//
//        $orgValues = $db->query("SELECT value, korgobjectelement_id FROM kauthobjectorgelementvalues WHERE kauthobject_id = '$id'");
//        while ($orgValue = $db->fetchByAssoc($orgValues)) {
//            $orgValue['displayvalue'] = implode(', ', json_decode(html_entity_decode($orgValue['value']), true));
//            $retArray['orgvalues'][] = $orgValue;
//        }
//
//        $fieldValues = $db->query("SELECT kauthtypefield_id, operator, value1, value2 FROM kauthobjectvalues WHERE kauthobject_id = '$id'");
//        while ($fieldValue = $db->fetchByAssoc($fieldValues))
//            $retArray['fieldvalues'][] = $fieldValue;
//
//        $fieldControls = $db->query("SELECT kauthobject_id, field, control FROM kauthobjectfields WHERE kauthobject_id = '$id'");
//        while ($fieldControl = $db->fetchByAssoc($fieldControls)) {
//            $retArray['fieldcontrols'][] = $fieldControl;
//        }
//
//        return $retArray;
//    }

//    public function addAuthObject($id, $params)
//    {
//        $db = DBManagerFactory::getInstance();
//
//        $db->query("INSERT INTO kauthobjects (id, kauthtype_id, kauthobjecttype, name, status, kauthorgassignment, kauthowner, allorgobjects, activity) values ('$id', '" . $params['kauthtype_id'] . "', '0', '" . $params['name'] . "', 'd', '0', '0', '0', '0' )");
//
//        return true;
//    }

//    public function setAuthObject($id, $params)
//    {
//        $db = DBManagerFactory::getInstance();
//
//        $setarray = [];
//        foreach ($params as $name => $value) {
//            if ($name != 'id')
//                $setarray[] = $name . "='" . $value . "'";
//        }
//
//        $db->query("UPDATE kauthobjects SET " . implode(',', $setarray) . " WHERE id = '$id'");
//
//        return true;
//    }
//
//
//    public function getAuthObjectOrgValues($id)
//    {
//        $db = DBManagerFactory::getInstance();
//
//        $retArray = [];
//
//        $records = $db->query("SELECT * FROM kauthobjects WHERE kauthtype_id = '" . $id . "'");
//        while ($record = $db->fetchByAssoc($records))
//            $retArray[] = $record;
//
//        return $retArray;
//    }
//
//    public function setAuthObjectOrgValues($id, $params)
//    {
//        $db = DBManagerFactory::getInstance();
//
//        // delete all current records;
//        $db->query("DELETE FROM kauthobjectorgelementvalues WHERE kauthobject_id = '$id'");
//
//        foreach ($params as $objectvalue) {
//            if ($objectvalue !== '') {
//                $valueArray = explode(',', $objectvalue['displayvalue']);
//                $db->query("INSERT INTO kauthobjectorgelementvalues (kauthobject_id, korgobjectelement_id, value) VALUES ('$id', '" . $objectvalue['id'] . "', '" . json_encode($valueArray) . "')");
//            }
//        }
//
//        return true;
//    }
//
//    public function addAuthObjectFieldControl($params)
//    {
//        $db = DBManagerFactory::getInstance();
//
//        $db->query("INSERT INTO kauthobjectfields (kauthobject_id, field, control) VALUES('" . $params['kauthobject_id'] . "', '" . $params['field'] . "', '" . $params['control'] . "')");
//
//        return true;
//    }
//
//    public function setAuthObjectFieldControl($params)
//    {
//        $db = DBManagerFactory::getInstance();
//
//        $db->query("UPDATE kauthobjectfields SET control = '" . $params['control'] . "' WHERE field = '" . $params['field'] . "' AND kauthobject_id = '" . $params['kauthobject_id'] . "'");
//
//        return true;
//    }
//
//    public function deleteAuthObjectFieldControl($params)
//    {
//        $db = DBManagerFactory::getInstance();
//
//        $db->query("DELETE FROM kauthobjectfields WHERE field = '" . $params['field'] . "' AND kauthobject_id = '" . $params['kauthobject_id'] . "'");
//
//        return true;
//    }
//
//    public function getAuthObjectFieldControlFields($params)
//    {
//        global $beanList;
//        $db = DBManagerFactory::getInstance();
//
//        $retArray = [];
//
//        // determine the object we are on
//        $object = $db->fetchByAssoc($db->query("SELECT kauthobjects.*, kauthtypes.bean FROM kauthobjects, kauthtypes WHERE kauthobjects.kauthtype_id = kauthtypes.id AND kauthobjects.id = '" . $params['authobjectid'] . "'"));
//
//        // get all modules for which definitons exist
//        $fArray = [];
//        $records = $db->query("SELECT field FROM kauthobjectfields WHERE kauthobject_id = '" . $params['authtypeid'] . "'");
//        while ($record = $db->fetchByAssoc($records)) {
//            $fArray[] = $record['name'];
//        }
//
//
//        $module = array_search($object['bean'], $beanList);
//        $seed = BeanFactory::getBean($module);
//        foreach ($seed->field_defs as $fieldname => $fielddata) {
//            if (array_search($fieldname, $fArray) === false)
//                $retArray[] = ['name' => $fieldname];
//        }
//
//        return $retArray;
//    }

//    public function getAuthProfiles($params)
//    {
//        $db = DBManagerFactory::getInstance();
//
//        $retArray = [];
//
//        $addFilter = '';
//        if ($params['searchterm'])
//            $addFilter .= " AND kauthprofiles.name like '%" . $params['searchterm'] . "%'";
//
//        if ($params['authuserid'])
//            $addFilter .= " AND NOT EXISTS (SELECT * FROM kauthprofiles_users WHERE user_id = '" . $params['authuserid'] . "' AND kauthprofile_id = kauthprofiles.id)";
//
//        $records = $db->limitQuery("SELECT * FROM kauthprofiles WHERE deleted = 0 $addFilter ORDER BY NAME", $params['start'], $params['limit']);
//        while ($record = $db->fetchByAssoc($records))
//            $retArray[] = $record;
//
//        $count = $db->fetchByAssoc($db->query("SELECT count(*) totalcount FROM kauthprofiles WHERE deleted = 0 $addFilter"));
//
//        return [
//            'records' => $retArray,
//            'totalcount' => $count['totalcount']
//        ];
//    }
//
//
//    public function addAuthProfile($id, $params)
//    {
//        $authProfile = BeanFactory::getBean('KAuthProfiles');
//        $authProfile->name = $params['name'];
//        $authProfile->id = $id;
//        $authProfile->status = $params['status'];
//        $authProfile->new_with_id = true;
//        $authProfile->save();
//        return true;
//    }
//
//    public function setAuthProfile($id, $params)
//    {
//        $authProfile = BeanFactory::getBean('KAuthProfiles', $id);
//        $authProfile->name = $params['name'];
//        $authProfile->save();
//        return true;
//    }
//
//    public function deleteAuthProfile($id)
//    {
//        $db = DBManagerFactory::getInstance();
//
//        $db->query("UPDATE kauthprofiles SET deleted = 1 WHERE id='$id'");
//        $db->query("DELETE FROM  kauthprofiles_kauthobjects WHERE kauthprofile_id='$id'");
//
//        return true;
//    }
//
//
//    public function getAuthProfileObjects($id)
//    {
//        $db = DBManagerFactory::getInstance();
//
//        $retArray = [];
//
//        $records = $db->query("SELECT kauthobjects.id, kauthobjects.name, kauthobjects.status, kauthtypes.bean  FROM kauthobjects, kauthprofiles_kauthobjects, kauthtypes WHERE kauthobjects.id = kauthprofiles_kauthobjects.kauthobject_id AND kauthtypes.id = kauthobjects.kauthtype_id AND kauthprofiles_kauthobjects.kauthprofile_id = '$id' ORDER BY kauthtypes.bean, kauthobjects.name");
//        while ($record = $db->fetchByAssoc($records))
//            $retArray[] = $record;
//
//        return $retArray;
//    }
//
//    public function addAuthProfileObject($id, $objectid)
//    {
//        $db = DBManagerFactory::getInstance();
//
//        $db->query("INSERT INTO kauthprofiles_kauthobjects (kauthprofile_id, kauthobject_id) VALUES('$id', '$objectid')");
//        return true;
//    }
//
//    public function deleteAuthProfileObject($id, $objectid)
//    {
//        $db = DBManagerFactory::getInstance();
//
//        $db->query("DELETE FROM  kauthprofiles_kauthobjects WHERE kauthprofile_id = '$id'AND kauthobject_id = '$objectid'");
//
//        return true;
//    }
//
//    public function activateAuthProfile($id)
//    {
//        $authProfile = BeanFactory::getBean('KAuthProfiles', $id);
//        $authProfile->activate();
//        $authProfile->save();
//        return true;
//    }
//
//    public function deactivateAuthProfile($id)
//    {
//        $authProfile = BeanFactory::getBean('KAuthProfiles', $id);
//        $authProfile->deactivate();
//        $authProfile->save();
//        return true;
//    }
//
//    public function getAuthUsers($params)
//    {
//        $db = DBManagerFactory::getInstance();
//
//        $retArray = [];
//
//        $addFilter = '';
//        if (isset($params['searchterm'])){
//            $addFilter = " AND (users.user_name like '%" . $params['searchterm'] . "%' OR users.last_name like '%" . $params['searchterm'] . "%' OR users.first_name like '%" . $params['searchterm'] . "%') ";
//        }
//
//        $records = $db->limitQuery("SELECT * FROM users WHERE deleted = 0 $addFilter ORDER BY user_name", $params['start'], $params['limit']);
//        while ($record = $db->fetchByAssoc($records))
//            $retArray[] = $record;
//
//        $count = $db->fetchByAssoc($db->query("SELECT count(*) totalcount FROM users WHERE deleted = 0 $addFilter"));
//
//        return [
//            'records' => $retArray,
//            'totalcount' => $count['totalcount']
//        ];
//    }
//
//    public function getAuthUserProfiles($id)
//    {
//        $db = DBManagerFactory::getInstance();
//
//        $retArray = [];
//
//        $records = $db->query("SELECT kauthprofiles.id, kauthprofiles.name, kauthprofiles.status FROM kauthprofiles,  kauthprofiles_users WHERE kauthprofiles_users.kauthprofile_id = kauthprofiles.id AND kauthprofiles_users.user_id = '$id' ORDER BY kauthprofiles.name");
//        while ($record = $db->fetchByAssoc($records))
//            $retArray[] = $record;
//
//
//        return $retArray;
//    }
//
//    public function addAuthUserProfile($id, $profileid)
//    {
//        $db = DBManagerFactory::getInstance();
//
//        $db->query("INSERT INTO kauthprofiles_users (user_id, kauthprofile_id, deleted) VALUES('$id', '$profileid', 0)");
//
//        return true;
//    }
//
//    public function deleteAuthUserProfile($id, $profileid)
//    {
//        $db = DBManagerFactory::getInstance();
//
//        $db->query("DELETE FROM kauthprofiles_users WHERE user_id = '$id' AND kauthprofile_id = '$profileid'");
//
//        return true;
//    }


    /**
     * returns the names of the system handler classes an acl object field value can use: every class in an ACLObjectFieldHandlers directory of a module that implements SpiceACLObjectFieldHandlerI
     * @return string[] the fully qualified class names, sorted
     */
    public function getFieldHandlerClasses(): array
    {
        $rootPaths = ['include', 'modules', 'extensions/include', 'extensions/modules', 'custom/modules', 'custom/extensions/modules', 'custom/include', 'custom/extensions/include'];
        foreach ($rootPaths as $rootPath) {
            foreach (glob("./$rootPath/*/ACLObjectFieldHandlers/*.php") ?: [] as $handlerFile) {
                require_once $handlerFile;
            }
        }

        $handlerClasses = array_values(array_filter(get_declared_classes(), function (string $className): bool {
            return is_subclass_of($className, SpiceACLObjectFieldHandlerI::class) && !(new \ReflectionClass($className))->isAbstract();
        }));
        sort($handlerClasses);

        return $handlerClasses;
    }
}
