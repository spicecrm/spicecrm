<?php
/***** SPICE-HEADER-SPACEHOLDER *****/

namespace SpiceCRM\modules\SpiceACL;

use SpiceCRM\includes\authentication\AuthenticationController;
use SpiceCRM\includes\ErrorHandlers\DatabaseException;
use SpiceCRM\includes\SpiceBeans\BeanFactory;
use SpiceCRM\includes\SpiceBeans\SpiceBean;
use SpiceCRM\includes\SpiceBeans\SpiceModules;
use SpiceCRM\includes\SpiceCache\SpiceCache;
use SpiceCRM\includes\SpiceDictionary\database\DBManagerFactory;
use SpiceCRM\includes\SpiceDictionary\SpiceDictionaryRelationships;
use SpiceCRM\includes\SpiceDictionary\SpiceDictionaryLink;
use SpiceCRM\includes\SpiceFTSManager\SpiceFTSACLHandler;
use SpiceCRM\includes\SugarObjects\SpiceConfig;

/**
 * linked access types: access to a record through a link to a record the current user is represented by
 * (the user itself, or the employee or contact the user is the parent of), e.g. as participant or team member
 */
class SpiceACLLinkedAccess
{
    /**
     * the module a user record lives in
     */
    const USERS_MODULE = 'Users';

    /**
     * the polymorph relationship that names the modules a user can have as its parent
     */
    const USER_PARENT_RELATIONSHIP = 'user_parent';

    /**
     * the relationship type of the assigned, creating and modifying user links of a record
     */
    const USER_RELATIONSHIP_TYPE = 'user';

    /**
     * the cache key holding the linked access types of all modules
     */
    const CACHE_KEY = 'spiceaclmodulelinks';

    /**
     * the value used in an elastic filter when the current user is not represented in the target module, so the filter matches nothing
     */
    const NO_MATCH_VALUE = 'nolinkedaccess';

    /**
     * the linked access types per module, kept for the duration of the request
     * @var array<string, array<string, array>>
     */
    private static array $moduleLinks = [];

    /**
     * the key the user access links selected per acl object are kept under in the acl area of the session
     */
    const SESSION_KEY = 'aclobjectlinks';

    /**
     * returns the linked access types configured for a module, keyed by their id
     * used for configuration and access determination: user access links of an acl type (SpiceACLObjectsRESTHandler, SpiceACLObject::saveLinkedAccessTypes) and the base of getObjectLinks, addFTSData and getIndexFieldNames
     * @param string $module
     * @return array<string, array{id: string, sysmodule_id: string, linkname: string, linkedaccesstype: string, rolefield: ?string, rolevalues: ?string, scope: string}>
     * @throws DatabaseException
     */
    public static function getModuleLinks(string $module): array
    {
        if (empty(self::$moduleLinks)) {
            $cached = SpiceCache::get(self::CACHE_KEY);
            self::$moduleLinks = is_array($cached) ? $cached : self::buildModuleLinksCache();
        }

        return self::$moduleLinks[$module] ?? [];
    }

    /**
     * reads the linked access types of all modules from the global and custom table and writes them to the cache
     * used for configuration and access determination: fills the cache read by getModuleLinks
     * @return array<string, array<string, array>>
     * @throws DatabaseException
     */
    private static function buildModuleLinksCache(): array
    {
        $db = DBManagerFactory::getInstance();
        $moduleMap = SpiceModules::getInstance()->moduleMap;

        $moduleLinks = [];
        $rows = $db->query("SELECT id, sysmodule_id, linkname, linkedaccesstype, rolefield, rolevalues, 'g' scope FROM spiceaclmodulelinks UNION SELECT id, sysmodule_id, linkname, linkedaccesstype, rolefield, rolevalues, 'c' scope FROM spiceaclcustommodulelinks");
        while ($row = $db->fetchByAssoc($rows)) {
            $module = $moduleMap[$row['sysmodule_id']] ?? null;

            # skip configuration left behind for a module that no longer exists
            if (empty($module)) continue;

            $moduleLinks[$module][$row['id']] = $row;
        }

        SpiceCache::set(self::CACHE_KEY, $moduleLinks);

        return $moduleLinks;
    }

    /**
     * drops the cached linked access types and the acl fields of the fts index that are derived from them
     * used for configuration: called by SpiceACLObjectsRESTHandler after a user access link is added or deleted
     * @return void
     */
    public static function clearCache(): void
    {
        self::$moduleLinks = [];
        self::clearObjectLinks();
        SpiceCache::clear(self::CACHE_KEY);
        SpiceFTSACLHandler::clearModuleAclFieldsCache();
    }

    /**
     * returns the linked access types selected in an acl object for the record itself, kept in the acl area of the session unless acl.disable_cache is set
     * used for access determination: SpiceACLObject::getUserACLObjects (session acl data), getListObjectQuery (sql lists) and getFTSObjectQuery (fts queries)
     * @param string $aclObjectId
     * @param string $module the module of the acl object
     * @return array<string, array>
     * @throws DatabaseException
     */
    public static function getObjectLinks(string $aclObjectId, string $module): array
    {
        $isCached = !SpiceConfig::getInstance()->config['acl']['disable_cache'];
        if ($isCached && isset($_SESSION['spiceaclaccess'][self::SESSION_KEY][$aclObjectId])) {
            return $_SESSION['spiceaclaccess'][self::SESSION_KEY][$aclObjectId];
        }

        $db = DBManagerFactory::getInstance();
        $moduleLinks = self::getModuleLinks($module);

        $objectLinks = [];
        # links selected for a reference belong to the referenced module and are read by SpiceACLModuleReferences::getObjectReferences
        $rows = $db->query("SELECT spiceaclmodulelink_id FROM spiceaclobjectlinkedaccesstypes WHERE spiceaclobject_id = '{$db->quote($aclObjectId)}' AND (spiceaclmodulereference_id IS NULL OR spiceaclmodulereference_id = '')");
        while ($row = $db->fetchByAssoc($rows)) {
            if (isset($moduleLinks[$row['spiceaclmodulelink_id']])) {
                $objectLinks[$row['spiceaclmodulelink_id']] = $moduleLinks[$row['spiceaclmodulelink_id']];
            }
        }

        if ($isCached) $_SESSION['spiceaclaccess'][self::SESSION_KEY][$aclObjectId] = $objectLinks;

        return $objectLinks;
    }

    /**
     * drops the user access links kept in the session for one acl object, or for all of them when no id is given
     * used for configuration: SpiceACLObject::saveLinkedAccessTypes after the selection of an object changed, and clearCache after the links of an acl type changed
     * @param string|null $aclObjectId
     * @return void
     */
    public static function clearObjectLinks(?string $aclObjectId = null): void
    {
        if ($aclObjectId === null) {
            unset($_SESSION['spiceaclaccess'][self::SESSION_KEY]);
            return;
        }

        unset($_SESSION['spiceaclaccess'][self::SESSION_KEY][$aclObjectId]);
    }

    /**
     * returns the modules a link may point at to qualify as linked access type: users and every module a user can have as parent
     * used for configuration: getEligibleLinks
     * @return string[]
     */
    public static function getUserRepresentingModules(): array
    {
        $relationships = SpiceDictionaryRelationships::getInstance();
        $userParent = $relationships->getRelationshipByName(self::USER_PARENT_RELATIONSHIP);

        $parentModules = $userParent ? $relationships->getPolymorphParentModulesForRelationship($userParent['id']) : [];

        return array_values(array_unique(array_merge([self::USERS_MODULE], $parentModules)));
    }

    /**
     * returns the id the current user is represented by in a module, null if the user is not represented there
     * used for access determination: getWhereClause, isLinked and getFTSClause
     * @param string $targetModule
     * @return string|null
     */
    public static function getCurrentUserTargetId(string $targetModule): ?string
    {
        $currentUser = AuthenticationController::getInstance()->getCurrentUser();
        if (!$currentUser) return null;

        if ($targetModule == self::USERS_MODULE) return $currentUser->id;

        if ($currentUser->parent_type == $targetModule && !empty($currentUser->parent_id)) return $currentUser->parent_id;

        return null;
    }

    /**
     * returns the links of a module that qualify as linked access type, with the join table fields usable as role field
     * used for configuration: links offered in the ACL type manager and validated on save (SpiceACLObjectsRESTHandler)
     * @param string $module
     * @return array<int, array{linkname: string, module: string, rolefields: array}>
     */
    public static function getEligibleLinks(string $module): array
    {
        $seed = BeanFactory::newBean($module);
        if (!$seed instanceof SpiceBean) return [];

        $targetModules = self::getUserRepresentingModules();

        $eligibleLinks = [];
        foreach ($seed->getFieldDefinitions() as $fieldName => $fieldDef) {
            if (($fieldDef['type'] ?? '') != 'link') continue;

            $definition = self::getLinkDefinition($seed, $fieldName);
            if (!$definition || !in_array($definition['targetModule'], $targetModules)) continue;

            # the assigned, creating and modifying user links are covered by the owner and creator criteria of the acl object
            if ($seed->$fieldName->getRelationshipObject()->def['relationship_type'] == self::USER_RELATIONSHIP_TYPE) continue;

            $eligibleLinks[] = [
                'linkname' => $fieldName,
                'module' => $definition['targetModule'],
                'rolefields' => $definition['isJoinTable'] ? self::getRoleFields($seed, $fieldName) : []
            ];
        }

        return $eligibleLinks;
    }

    /**
     * returns the fields the relationship maps onto the link (rel_fields) as role fields, with the options of an enum field
     * used for configuration: getEligibleLinks
     * @param SpiceBean $bean a bean of the module the link belongs to
     * @param string $linkName
     * @return array<int, array{name: string, type: string, options: ?string}>
     */
    private static function getRoleFields(SpiceBean $bean, string $linkName): array
    {
        $mappedFields = $bean->field_defs[$linkName]['rel_fields'] ?? [];
        if (empty($mappedFields) || !$bean->load_relationship($linkName)) return [];

        $joinFields = $bean->$linkName->getRelationshipObject()->def['fields'] ?? [];

        $roleFields = [];
        foreach (array_keys($mappedFields) as $fieldName) {
            # a mapping to a column the join table does not have cannot filter anything
            if (!isset($joinFields[$fieldName])) continue;

            $roleFields[] = [
                'name' => $fieldName,
                'type' => $joinFields[$fieldName]['type'] ?? '',
                'options' => $joinFields[$fieldName]['options'] ?? null
            ];
        }

        return $roleFields;
    }

    /**
     * resolves a link of a bean through its relationship into the table holding the link, the column pointing at the bean and the column
     * used for configuration: getEligibleLinks
     * pointing at the linked record, null for a link whose relationship cannot be resolved that way or that cannot be loaded
     * @param SpiceBean $bean
     * @param string $linkName
     * @return array{targetModule: string, table: string, beanKey: string, targetKey: string, roleColumn: ?string, roleValue: ?string, isJoinTable: bool}|null
     */
    public static function getLinkDefinition(SpiceBean $bean, string $linkName): ?array
    {
        $link = self::loadLink($bean, $linkName);
        $storage = $link?->getRelationshipObject()->getLinkStorage((string)$link->getSide());
        if (!$storage) return null;

        return array_merge(['targetModule' => $link->getRelatedModuleName()], $storage);
    }

    /**
     * loads a link of a bean, null if it cannot be loaded or has no relationship
     * used for configuration and access determination: getLinkDefinition, getWhereClause, isLinked, getLinkedIds and getFTSClause
     * @param SpiceBean $bean
     * @param string $linkName
     * @return SpiceDictionaryLink|null
     */
    private static function loadLink(SpiceBean $bean, string $linkName): ?SpiceDictionaryLink
    {
        if (!$bean->load_relationship($linkName) || !$bean->$linkName->getRelationshipObject()) return null;

        return $bean->$linkName;
    }

    /**
     * returns the role field values of a linked access type as a field filter of the link table
     * used for access determination: getWhereClause and getLinkedIds
     * @param array $moduleLink the linked access type
     * @return array<string, string[]>
     */
    private static function getFieldFilter(array $moduleLink): array
    {
        if (empty($moduleLink['rolefield']) || empty($moduleLink['rolevalues'])) return [];

        return [$moduleLink['rolefield'] => explode(',', $moduleLink['rolevalues'])];
    }

    /**
     * returns the sql condition restricting a module table to the records linked to the current user through the linked access type
     * used for access determination: sql list queries via SpiceACLObject::getListObjectQuery
     * @param string $tableName the table or alias the condition addresses
     * @param SpiceBean $bean a bean of the module
     * @param array $moduleLink the linked access type
     * @return string
     * @throws \Exception
     */
    public static function getWhereClause(string $tableName, SpiceBean $bean, array $moduleLink): string
    {
        $link = self::loadLink($bean, $moduleLink['linkname']);
        $targetId = $link ? self::getCurrentUserTargetId($link->getRelatedModuleName()) : null;
        if (!$targetId) return '1 = 0';

        return $link->getLinkedRecordsCondition($tableName, $targetId, self::getFieldFilter($moduleLink)) ?? '1 = 0';
    }

    /**
     * true if the bean is linked to the current user through the linked access type, a bean not yet saved counts as linked
     * used for access determination: record checks via SpiceACLObject::checkBeanOwnership (record access and the record acl sent to the frontend)
     * @param SpiceBean $bean
     * @param array $moduleLink the linked access type
     * @return bool
     * @throws \Exception
     */
    public static function isLinked(SpiceBean $bean, array $moduleLink): bool
    {
        # a record that is being created cannot be linked yet
        if (empty($bean->id)) return true;

        $link = self::loadLink($bean, $moduleLink['linkname']);
        $targetId = $link ? self::getCurrentUserTargetId($link->getRelatedModuleName()) : null;
        if (!$targetId) return false;

        return in_array($targetId, self::getLinkedIds($bean, $moduleLink));
    }

    /**
     * returns the ids of the records the bean is linked to through the linked access type
     * used for access determination: isLinked and addFTSData (fts index)
     * @param SpiceBean $bean
     * @param array $moduleLink the linked access type
     * @return string[]
     * @throws \Exception
     */
    public static function getLinkedIds(SpiceBean $bean, array $moduleLink): array
    {
        $link = self::loadLink($bean, $moduleLink['linkname']);
        if (!$link) return [];

        # access is granted by every link, whether or not the current user may see the linked record
        $ignoreACL = $link->ignoreACL;
        $link->ignoreACL = true;
        $linkedIds = $link->getLinkedIds(self::getFieldFilter($moduleLink));
        $link->ignoreACL = $ignoreACL;

        return $linkedIds;
    }

    /**
     * returns the ids of the linked records per linked access type of the bean module, to be stored in the acl object of the fts index
     * used for access determination: fts indexing via SpiceACL::addFTSData, written to the _acl object of the document
     * @param SpiceBean $bean
     * @return array<string, string[]>
     * @throws DatabaseException
     */
    public static function addFTSData(SpiceBean $bean): array
    {
        $ftsData = [];
        foreach (self::getModuleLinks($bean->_module) as $moduleLink) {
            $ftsData[$moduleLink['linkedaccesstype']] = self::getLinkedIds($bean, $moduleLink);
        }

        return $ftsData;
    }

    /**
     * returns the names the linked access types of a module are indexed under
     * used for configuration and access determination: name check on save (SpiceACLObjectsRESTHandler) and the acl fields of the fts index (SpiceFTSACLHandler)
     * @param string $module
     * @return string[]
     * @throws DatabaseException
     */
    public static function getIndexFieldNames(string $module): array
    {
        return array_values(array_unique(array_column(self::getModuleLinks($module), 'linkedaccesstype')));
    }

    /**
     * returns the elastic clause matching the records linked to the current user through the linked access type
     * used for access determination: fts queries via SpiceACLObject::getFTSObjectQuery
     * @param SpiceBean $bean a bean of the module
     * @param array $moduleLink the linked access type
     * @param bool $forReference true for the entry of an acl reference, whose fields are routed by SpiceFTSACLHandler::getReferenceClause
     * @return array
     */
    public static function getFTSClause(SpiceBean $bean, array $moduleLink, bool $forReference = false): array
    {
        $link = self::loadLink($bean, $moduleLink['linkname']);
        $targetId = $link ? self::getCurrentUserTargetId($link->getRelatedModuleName()) : null;

        # a legacy index leaves the filters unrouted, so the acl object has to be addressed explicitly
        $fieldName = SpiceFTSACLHandler::useLegacyAclFields() && !$forReference
            ? SpiceFTSACLHandler::ACL_INDEX_OBJECT . '.' . $moduleLink['linkedaccesstype']
            : $moduleLink['linkedaccesstype'];

        return [
            'terms' => [
                $fieldName => [$targetId ?: self::NO_MATCH_VALUE]
            ]
        ];
    }
}
