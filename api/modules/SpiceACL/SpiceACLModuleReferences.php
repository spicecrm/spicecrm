<?php
/***** SPICE-HEADER-SPACEHOLDER *****/

namespace SpiceCRM\modules\SpiceACL;

use SpiceCRM\includes\ErrorHandlers\DatabaseException;
use SpiceCRM\includes\SpiceBeans\BeanFactory;
use SpiceCRM\includes\SpiceBeans\SpiceBean;
use SpiceCRM\includes\SpiceBeans\SpiceModules;
use SpiceCRM\includes\SpiceCache\SpiceCache;
use SpiceCRM\includes\SpiceDictionary\database\DBManagerFactory;
use SpiceCRM\includes\SpiceFTSManager\SpiceFTSACLHandler;
use SpiceCRM\includes\SugarObjects\SpiceConfig;

/**
 * acl references: conditions of an acl object evaluated on a record the record refers to through a many-to-one link,
 * e.g. the project of a project wbs element
 */
class SpiceACLModuleReferences
{
    /**
     * the cache key holding the references of all modules
     */
    const CACHE_KEY = 'spiceaclmodulereferences';

    /**
     * the key the reference conditions of the acl objects are kept under in the acl area of the session
     */
    const SESSION_KEY = 'aclobjectreferences';

    /**
     * the references per module, kept for the duration of the request
     * @var array<string, array<string, array>>
     */
    private static array $moduleReferences = [];

    /**
     * the referenced records loaded during the request, keyed by module and id
     * @var array<string, array<string, SpiceBean|false>>
     */
    private static array $referencedBeans = [];

    /**
     * returns the references configured for a module, keyed by their id, each resolved to the referenced module and the key field on the record
     * used for configuration and access determination: acl type manager, acl object save and every evaluation of reference conditions
     * @param string $module
     * @return array<string, array{id: string, sysmodule_id: string, linkname: string, scope: string, module: string, sysmodule_reference_id: string, fieldname: string}>
     * @throws DatabaseException
     */
    public static function getModuleReferences(string $module): array
    {
        if (empty(self::$moduleReferences)) {
            $cached = SpiceCache::get(self::CACHE_KEY);
            self::$moduleReferences = is_array($cached) ? $cached : self::buildModuleReferencesCache();
        }

        return self::$moduleReferences[$module] ?? [];
    }

    /**
     * returns one reference of a module, null if the module has no reference with that id
     * @param string $module
     * @param string $referenceId
     * @return array|null
     * @throws DatabaseException
     */
    public static function getModuleReference(string $module, string $referenceId): ?array
    {
        return self::getModuleReferences($module)[$referenceId] ?? null;
    }

    /**
     * reads the references of all modules from the global and custom table, resolves their links and writes them to the cache
     * @return array<string, array<string, array>>
     * @throws DatabaseException
     */
    private static function buildModuleReferencesCache(): array
    {
        $db = DBManagerFactory::getInstance();
        $moduleMap = SpiceModules::getInstance()->moduleMap;

        $moduleReferences = [];
        $rows = $db->query("SELECT id, sysmodule_id, linkname, 'g' scope FROM spiceaclmodulereferences UNION SELECT id, sysmodule_id, linkname, 'c' scope FROM spiceaclcustommodulereferences");
        while ($row = $db->fetchByAssoc($rows)) {
            $module = $moduleMap[$row['sysmodule_id']] ?? null;

            # skip configuration left behind for a module that no longer exists
            if (empty($module)) continue;

            $seed = BeanFactory::newBean($module);
            $definition = $seed instanceof SpiceBean ? self::getReferenceDefinition($seed, $row['linkname']) : null;

            # a link that no longer resolves to a many-to-one reference cannot be evaluated
            if (!$definition) continue;

            $moduleReferences[$module][$row['id']] = array_merge($row, $definition);
        }

        SpiceCache::set(self::CACHE_KEY, $moduleReferences);

        return $moduleReferences;
    }

    /**
     * drops the cached references, the reference conditions kept in the session and the acl fields of the fts index derived from them
     * used for configuration: called by SpiceACLObjectsRESTHandler after a reference is added or deleted
     * @return void
     */
    public static function clearCache(): void
    {
        self::$moduleReferences = [];
        self::clearObjectReferences();
        SpiceCache::clear(self::CACHE_KEY);
        SpiceFTSACLHandler::clearModuleAclFieldsCache();
    }

    /**
     * resolves a link of a bean into the referenced module and the field on the record holding the id of the referenced record,
     * null unless the link is a many-to-one link storing that id on the record itself and the referenced module is an acl type
     * @param SpiceBean $bean
     * @param string $linkName
     * @return array{module: string, sysmodule_reference_id: string, fieldname: string}|null
     */
    public static function getReferenceDefinition(SpiceBean $bean, string $linkName): ?array
    {
        $definition = SpiceACLLinkedAccess::getLinkDefinition($bean, $linkName);

        # only a key on the record itself names exactly one referenced record
        if (!$definition || $definition['isJoinTable'] || $definition['beanKey'] != 'id' || $definition['table'] != $bean->_tablename || !empty($definition['roleColumn'])) {
            return null;
        }

        $moduleDetails = SpiceModules::getInstance()->getModuleDetails($definition['targetModule']);
        if (empty($moduleDetails['acl'])) return null;

        return [
            'module' => $definition['targetModule'],
            'sysmodule_reference_id' => $moduleDetails['id'],
            'fieldname' => $definition['targetKey']
        ];
    }

    /**
     * returns the links of a module that qualify as acl reference, with the referenced module
     * used for configuration: links offered in the ACL type manager and validated on save (SpiceACLObjectsRESTHandler)
     * @param string $module
     * @return array<int, array{linkname: string, module: string, sysmodule_reference_id: string, fieldname: string}>
     */
    public static function getEligibleLinks(string $module): array
    {
        $seed = BeanFactory::newBean($module);
        if (!$seed instanceof SpiceBean) return [];

        $eligibleLinks = [];
        foreach ($seed->getFieldDefinitions() as $fieldName => $fieldDef) {
            if (($fieldDef['type'] ?? '') != 'link') continue;

            $definition = self::getReferenceDefinition($seed, $fieldName);
            if (!$definition) continue;

            # the assigned, creating and modifying user links are covered by the owner and creator criteria of the acl object
            if ($seed->$fieldName->getRelationshipObject()->def['relationship_type'] == SpiceACLLinkedAccess::USER_RELATIONSHIP_TYPE) continue;

            $eligibleLinks[] = array_merge(['linkname' => $fieldName], $definition);
        }

        return $eligibleLinks;
    }

    /**
     * returns the record a bean refers to through a reference, loaded once per request, null if the bean names none or it does not exist
     * @param SpiceBean $bean
     * @param array $reference
     * @return SpiceBean|null
     */
    public static function getReferencedBean(SpiceBean $bean, array $reference): ?SpiceBean
    {
        $referencedId = $bean->{$reference['fieldname']} ?? null;
        if (empty($referencedId)) return null;

        if (!isset(self::$referencedBeans[$reference['module']][$referencedId])) {
            # loading the record can check access on a record that refers back to it, e.g. the activity types a project
            # carries in a field; that inner check sees no referenced record instead of loading it again without end
            self::$referencedBeans[$reference['module']][$referencedId] = false;
            $referencedBean = BeanFactory::getBean($reference['module'], $referencedId, ['relationships' => false]);
            self::$referencedBeans[$reference['module']][$referencedId] = $referencedBean instanceof SpiceBean ? $referencedBean : false;
        }

        return self::$referencedBeans[$reference['module']][$referencedId] ?: null;
    }

    /**
     * drops a referenced record loaded during the request, so a later check sees its current values
     * @param string $module
     * @param string $id
     * @return void
     */
    public static function forgetReferencedBean(string $module, string $id): void
    {
        unset(self::$referencedBeans[$module][$id]);
    }

    /**
     * returns the reference conditions of an acl object, keyed by reference: the owner / creator / reportees / orgunit flags, the field values and the user access links;
     * kept in the acl area of the session unless acl.disable_cache is set
     * used for access determination: SpiceACLObject record checks, sql lists and fts queries
     * @param string $aclObjectId
     * @param string $module the module of the acl object
     * @return array<string, array{reference: array, spiceaclowner: bool, spiceaclcreator: bool, spiceaclreportees: bool, spiceaclorgunit: bool, objectelementvalues: array, fieldvalues: array, objectlinkedaccesstypes: array}>
     * @throws DatabaseException
     */
    public static function getObjectReferences(string $aclObjectId, string $module): array
    {
        $isCached = !SpiceConfig::getInstance()->config['acl']['disable_cache'];
        if ($isCached && isset($_SESSION['spiceaclaccess'][self::SESSION_KEY][$aclObjectId])) {
            return $_SESSION['spiceaclaccess'][self::SESSION_KEY][$aclObjectId];
        }

        $db = DBManagerFactory::getInstance();
        $objectId = $db->quote($aclObjectId);
        $moduleReferences = self::getModuleReferences($module);

        $objectReferences = [];

        $rows = $db->query("SELECT * FROM spiceaclobjectreferences WHERE spiceaclobject_id = '$objectId'");
        while ($row = $db->fetchByAssoc($rows)) {
            $reference = $moduleReferences[$row['spiceaclmodulereference_id']] ?? null;
            if (!$reference) continue;

            $objectReferences[$reference['id']] = self::initObjectReference($reference);
            foreach (['spiceaclowner', 'spiceaclcreator', 'spiceaclreportees', 'spiceaclorgunit'] as $flag) {
                $objectReferences[$reference['id']][$flag] = (bool)$row[$flag];
            }
        }

        foreach (SpiceACL::getInstance()->getACLObjectValues($aclObjectId) as $fieldValue) {
            $reference = $moduleReferences[$fieldValue['spiceaclmodulereference_id'] ?? ''] ?? null;
            if (!$reference) continue;

            $objectReferences[$reference['id']] ??= self::initObjectReference($reference);
            $objectReferences[$reference['id']]['fieldvalues'][] = $fieldValue;
            $objectReferences[$reference['id']]['objectelementvalues'][$fieldValue['name']] = [
                'operator' => $fieldValue['operator'],
                'value1' => $fieldValue['value1'],
                'value2' => $fieldValue['value2']
            ];
        }

        $rows = $db->query("SELECT spiceaclmodulelink_id, spiceaclmodulereference_id FROM spiceaclobjectlinkedaccesstypes WHERE spiceaclobject_id = '$objectId' AND spiceaclmodulereference_id IS NOT NULL AND spiceaclmodulereference_id <> ''");
        while ($row = $db->fetchByAssoc($rows)) {
            $reference = $moduleReferences[$row['spiceaclmodulereference_id']] ?? null;
            $moduleLink = $reference ? (SpiceACLLinkedAccess::getModuleLinks($reference['module'])[$row['spiceaclmodulelink_id']] ?? null) : null;
            if (!$moduleLink) continue;

            $objectReferences[$reference['id']] ??= self::initObjectReference($reference);
            $objectReferences[$reference['id']]['objectlinkedaccesstypes'][$moduleLink['id']] = $moduleLink;
        }

        if ($isCached) $_SESSION['spiceaclaccess'][self::SESSION_KEY][$aclObjectId] = $objectReferences;

        return $objectReferences;
    }

    /**
     * returns the empty reference conditions of a reference
     * @param array $reference
     * @return array
     */
    private static function initObjectReference(array $reference): array
    {
        return [
            'reference' => $reference,
            'spiceaclowner' => false,
            'spiceaclcreator' => false,
            'spiceaclreportees' => false,
            'spiceaclorgunit' => false,
            'objectelementvalues' => [],
            'fieldvalues' => [],
            'objectlinkedaccesstypes' => []
        ];
    }

    /**
     * true if the reference conditions contain an owner, creator, reportees, orgunit or user access link criterion
     * @param array $objectReference
     * @return bool
     */
    public static function hasOwnershipCriteria(array $objectReference): bool
    {
        return $objectReference['spiceaclowner'] || $objectReference['spiceaclcreator'] || $objectReference['spiceaclreportees'] || $objectReference['spiceaclorgunit'] || count($objectReference['objectlinkedaccesstypes']) > 0;
    }

    /**
     * drops the reference conditions kept in the session for one acl object, or for all of them when no id is given
     * @param string|null $aclObjectId
     * @return void
     */
    public static function clearObjectReferences(?string $aclObjectId = null): void
    {
        if ($aclObjectId === null) {
            unset($_SESSION['spiceaclaccess'][self::SESSION_KEY]);
            return;
        }

        unset($_SESSION['spiceaclaccess'][self::SESSION_KEY][$aclObjectId]);
    }

    /**
     * returns the ids the references of a bean module point at, keyed by reference id
     * used for fts indexing: the referenced records written to _acl._references and the dependents to reindex
     * @param SpiceBean $bean
     * @param bool $useCache false to read the referenced records fresh, as indexing does since a referenced record may have changed earlier in the request
     * @return array<string, SpiceBean>
     * @throws DatabaseException
     */
    public static function getReferencedBeans(SpiceBean $bean, bool $useCache = true): array
    {
        $referencedBeans = [];
        foreach (self::getModuleReferences($bean->_module) as $referenceId => $reference) {
            if (!$useCache && !empty($bean->{$reference['fieldname']})) self::forgetReferencedBean($reference['module'], $bean->{$reference['fieldname']});
            $referencedBean = self::getReferencedBean($bean, $reference);
            if ($referencedBean) $referencedBeans[$referenceId] = $referencedBean;
        }

        return $referencedBeans;
    }
}
