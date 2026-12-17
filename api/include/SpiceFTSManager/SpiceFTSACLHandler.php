<?php
/***** SPICE-HEADER-SPACEHOLDER *****/

namespace SpiceCRM\includes\SpiceFTSManager;

use SpiceCRM\includes\authentication\AuthenticationController;
use SpiceCRM\includes\SpiceBeans\BeanFactory;
use SpiceCRM\includes\SpiceBeans\SpiceBean;
use SpiceCRM\includes\SpiceBeans\SpiceModules;
use SpiceCRM\includes\SpiceCache\SpiceCache;
use SpiceCRM\includes\SpiceDictionary\database\DBManagerFactory;
use SpiceCRM\includes\SugarObjects\SpiceConfig;
use SpiceCRM\modules\SpiceACL\SpiceACL;
use SpiceCRM\modules\SpiceACL\SpiceACLLinkedAccess;
use SpiceCRM\modules\SpiceACL\SpiceACLModuleReferences;

/**
 * central place for all access control applied to the fts index and the fts queries
 */
class SpiceFTSACLHandler
{

    static $aclFields = [
        'assigned_user_id' => [
            'type' => 'keyword',
            'index' => true
        ],
        'assigned_orgunit_id' => [
            'type' => 'keyword',
            'index' => true
        ],
        'modified_user_id' => [
            'type' => 'keyword',
            'index' => true
        ],
        'created_by' => [
            'type' => 'keyword',
            'index' => true
        ],
        /** for the territorymanagement */
        'spiceacl_primary_territory' => [
            'type' => 'keyword',
            'index' => true
        ],
        'spiceacl_territories_hash' => [
            'type' => 'keyword',
            'index' => true
        ]
    ];

    /**
     * acl fields that are not on the bean but computed by the acl implementation, so they are taken from
     * addFTSData rather than from the dictionary definition of the module
     */
    static $derivedAclFields = [
        'assigned_user_ids' => [
            'type' => 'keyword',
            'index' => true
        ]
    ];

    /**
     * the name of the object the acl fields are indexed in
     */
    const ACL_INDEX_OBJECT = '_acl';

    /**
     * the nested list inside the acl object holding one entry per acl reference with the acl data of the referenced record
     */
    const ACL_REFERENCES = '_references';

    /**
     * the property of a reference entry naming the acl reference it was built for
     */
    const ACL_REFERENCE_ID = '_spiceaclmodulereference_id';

    /**
     * the elastic bool occurrence types an acl filter can contribute to
     */
    private const FILTER_OCCURRENCES = ['should', 'must', 'must_not'];

    /**
     * the elastic leaf query types that address a field and can therefore be routed to the acl object
     */
    private const LEAF_QUERY_TYPES = ['term', 'terms', 'match', 'match_phrase', 'wildcard', 'prefix', 'regexp', 'range', 'fuzzy'];

    /**
     * the cache key holding the acl fields of all modules, keyed by module name
     */
    private const MODULE_FIELDS_CACHE_KEY = 'ftsAclModuleFields';

    /**
     * the per module acl fields, keyed by module name, kept for the duration of the request
     */
    private static array $moduleAclFields = [];

    /**
     * true if the acl implementation in use provides the given method
     * @param string $method
     */
    private static function aclProvides(string $method): bool
    {
        return SpiceACL::getInstance() && method_exists(SpiceACL::getInstance(), $method);
    }

    /**
     * true if the current user bypasses record level access control
     */
    private static function currentUserIsAdmin(): bool
    {
        return (bool)AuthenticationController::getInstance()->getCurrentUser()->is_admin;
    }

    /**
     * true while the filters have to address the acl fields on the document itself instead of the acl object
     *
     * indexing writes the acl object either way, so an index built while this is on can be switched over by
     * turning it off once the affected modules have been mapped and rebuilt
     */
    public static function useLegacyAclFields(): bool
    {
        return !(bool)SpiceConfig::getInstance()->get('fts.object_based_acl', false);
    }

    /**
     * returns the acl filter clauses for a module as a fragment ready to be merged into an elastic bool node,
     * empty when the current user is an admin or the acl implementation contributes nothing
     *
     * the returned keys are elastic bool occurrences plus minimum_should_match, so a caller merges them with
     *   foreach (SpiceFTSACLHandler::getQueryFilters($module, $seed) as $occurrence => $clauses) {
     *       $query['bool']['filter']['bool'][$occurrence] = $clauses;
     *   }
     *
     * @param string $module
     * @param SpiceBean|null $seed an optional bean used to enrich the filters, retrieved from the module when omitted
     */
    public static function getQueryFilters(string $module, ?SpiceBean $seed = null): array
    {
        # on a legacy index the acl fields are still on the document itself, so the clauses are left as they are
        return self::buildQueryFilters($module, $seed, !self::useLegacyAclFields());
    }

    /**
     * returns the acl filter clauses for a module with every acl field reference addressed inside the acl object at
     * the given path, for an index that carries the acl object nested in another object instead of on the document
     * itself, as the attachments index does
     *
     * @param string $module
     * @param string $path the path the acl object sits under, without a trailing dot
     * @param SpiceBean|null $seed an optional bean used to enrich the filters, retrieved from the module when omitted
     */
    public static function getNestedQueryFilters(string $module, string $path, ?SpiceBean $seed = null): array
    {
        return self::buildQueryFilters($module, $seed, true, $path . '.');
    }

    /**
     * builds the acl filter fragment of a module
     *
     * @param string $module
     * @param SpiceBean|null $seed
     * @param bool $useAclObject whether the acl fields are addressed inside the acl object instead of on the document
     * @param string $pathPrefix the path the acl object sits under, including a trailing dot
     */
    private static function buildQueryFilters(string $module, ?SpiceBean $seed, bool $useAclObject, string $pathPrefix = ''): array
    {
        if (self::currentUserIsAdmin() || !self::aclProvides('getFTSQuery')) {
            return [];
        }

        $aclFilters = SpiceACL::getInstance()->getFTSQuery($module);

        # let the bean contribute its own access logic on top of the generic module filters
        $seed = $seed ?: BeanFactory::newBean($module);
        if ($seed instanceof SpiceBean && method_exists($seed, 'ACLAccessFTSQuery')) {
            $seed->ACLAccessFTSQuery($aclFilters);
        }

        if (!is_array($aclFilters) || count($aclFilters) == 0) {
            return [];
        }

        $aclFields = $useAclObject ? self::getAclFields($module) : [];

        $fragment = [];
        foreach (self::FILTER_OCCURRENCES as $occurrence) {
            # do not write empty entries
            if (isset($aclFilters[$occurrence]) && count($aclFilters[$occurrence]) >= 1) {
                $fragment[$occurrence] = $useAclObject
                    ? self::routeClausesToAclObject($aclFilters[$occurrence], $aclFields, $pathPrefix)
                    : $aclFilters[$occurrence];
            }
        }

        if (isset($fragment['should'])) {
            $fragment['minimum_should_match'] = 1;
        }

        return $fragment;
    }

    /**
     * rewrites every clause of a list so that acl field references address the acl object
     * @param array $clauses
     * @param array $aclFields the fields held in the acl object of the module
     * @param string $pathPrefix the path the acl object sits under, including a trailing dot
     * @param string $objectPath the object the fields are routed into, the acl object or its list of reference entries
     */
    private static function routeClausesToAclObject(array $clauses, array $aclFields, string $pathPrefix = '', string $objectPath = self::ACL_INDEX_OBJECT): array
    {
        foreach ($clauses as $index => $clause) {
            if (is_array($clause)) {
                $clauses[$index] = self::routeClauseToAclObject($clause, $aclFields, $pathPrefix, $objectPath);
            }
        }

        return $clauses;
    }

    /**
     * rewrites a clause tree so that references to acl fields address the acl object
     *
     * the acl object is a plain object rather than a nested one, so its fields are addressed as _acl.<field>
     * and need no nested query - a clause may freely mix acl fields with fields of the main document
     *
     * @param array $clause
     * @param array $aclFields the fields held in the acl object of the module
     * @param string $pathPrefix the path the acl object sits under, including a trailing dot
     * @param string $objectPath the object the fields are routed into, the acl object or its list of reference entries
     */
    private static function routeClauseToAclObject(array $clause, array $aclFields, string $pathPrefix = '', string $objectPath = self::ACL_INDEX_OBJECT): array
    {
        # a bool container only holds further clauses, so descend into its occurrence lists
        if (isset($clause['bool']) && is_array($clause['bool'])) {
            foreach (array_merge(self::FILTER_OCCURRENCES, ['filter']) as $occurrence) {
                if (!isset($clause['bool'][$occurrence]) || !is_array($clause['bool'][$occurrence])) {
                    continue;
                }

                $clause['bool'][$occurrence] = array_is_list($clause['bool'][$occurrence])
                    ? self::routeClausesToAclObject($clause['bool'][$occurrence], $aclFields, $pathPrefix, $objectPath)
                    : self::routeClauseToAclObject($clause['bool'][$occurrence], $aclFields, $pathPrefix, $objectPath);
            }

            return $clause;
        }

        # exists carries the field name in a sub key instead of as the key
        if (isset($clause['exists']['field'])) {
            $aclField = self::resolveAclField((string)$clause['exists']['field'], $aclFields);
            if ($aclField !== null) {
                $clause['exists']['field'] = $pathPrefix . $objectPath . '.' . $aclField;
            }

            return $clause;
        }

        foreach (self::LEAF_QUERY_TYPES as $queryType) {
            if (!isset($clause[$queryType]) || !is_array($clause[$queryType])) {
                continue;
            }

            $rewritten = [];
            foreach ($clause[$queryType] as $fieldReference => $value) {
                $aclField = self::resolveAclField((string)$fieldReference, $aclFields);
                $rewritten[$aclField === null ? $fieldReference : $pathPrefix . $objectPath . '.' . $aclField] = $value;
            }
            $clause[$queryType] = $rewritten;

            return $clause;
        }

        return $clause;
    }

    /**
     * returns the acl object field a clause field reference points at, or null when it is not an acl field
     *
     * the acl fields are mapped as keyword directly, so a .raw sub field reference is resolved to the field itself
     *
     * @param string $fieldReference
     * @param array $aclFields
     */
    private static function resolveAclField(string $fieldReference, array $aclFields): ?string
    {
        $field = str_ends_with($fieldReference, '.raw')
            ? substr($fieldReference, 0, -strlen('.raw'))
            : $fieldReference;

        return isset($aclFields[$field]) ? $field : null;
    }

    /**
     * returns the field level access control map for a bean, empty for an admin
     * @param SpiceBean $bean
     */
    public static function getFieldAccess(SpiceBean $bean): array
    {
        $aclArray = [];

        if (self::currentUserIsAdmin() || !self::aclProvides('getFieldAccess')) {
            return $aclArray;
        }

        $controlArray = [];
        foreach (['display', 'edit'] as $action) {
            foreach (SpiceACL::getInstance()->getFieldAccess($bean, $action, false) as $field => $fieldcontrol) {
                if (!isset($controlArray[$field]) || $fieldcontrol > $controlArray[$field]) {
                    $aclArray[$field] = $fieldcontrol;
                }
            }
        }

        return $aclArray;
    }

    /**
     * adds the acl actions and the field control to a search hit and strips the fields the user must not see
     * @param array $hit the elastic hit, modified in place
     * @param SpiceBean $seed the bean the hit was resolved to
     */
    public static function applyToHit(array &$hit, SpiceBean $seed): void
    {
        $hit['acl'] = $seed->getACLActions();
        $hit['acl_fieldcontrol'] = self::getFieldAccess($seed);

        // unset hidden fields
        foreach ($hit['acl_fieldcontrol'] as $field => $control) {
            if ($control == 1 && isset($hit['_source'][$field])) {
                unset($hit['_source'][$field]);
            }
        }
    }

    /**
     * returns the additional acl data the acl implementation wants stored in the index for a bean
     * @param SpiceBean $bean
     */
    public static function getIndexData(SpiceBean $bean): array
    {
        if (!self::aclProvides('addFTSData')) {
            return [];
        }

        return SpiceACL::getInstance()->addFTSData($bean) ?: [];
    }

    /**
     * returns the acl relevant fields of a module as elastic keyword properties, reading them from the cache
     * and building it for all modules at once when it is not there yet
     * @param string $module
     */
    public static function getAclFields(string $module): array
    {
        # the memo spares a cache round trip per indexed bean during a bulk run
        if (empty(self::$moduleAclFields)) {
            $cached = SpiceCache::get(self::MODULE_FIELDS_CACHE_KEY);
            self::$moduleAclFields = is_array($cached) ? $cached : self::buildModuleAclFieldsCache();
        }

        return self::$moduleAclFields[$module] ?? [];
    }

    /**
     * resolves the acl relevant fields of every module, writes them to the cache and returns them
     *
     * per module this is the subset of the default acl fields the module actually has in its dictionary
     * definition, plus the fields configured for it in the acl module field tables
     */
    public static function buildModuleAclFieldsCache(): array
    {
        $configuredFields = self::loadConfiguredFields();

        $moduleAclFields = [];
        foreach (SpiceModules::getInstance()->getModuleList() as $module) {
            $fields = array_merge(
                self::getExistingDefaultFields($module),
                self::$derivedAclFields,
                $configuredFields[$module] ?? [],
                self::getLinkedAccessFields($module)
            );

            if (!empty($fields)) {
                $moduleAclFields[$module] = $fields;
            }
        }

        SpiceCache::set(self::MODULE_FIELDS_CACHE_KEY, $moduleAclFields);

        return $moduleAclFields;
    }

    /**
     * returns the default acl fields that exist in the dictionary definition of the module
     * @param string $module
     */
    private static function getExistingDefaultFields(string $module): array
    {
        $seed = BeanFactory::newBean($module);
        if (!$seed instanceof SpiceBean) {
            return [];
        }

        $existingFields = [];
        foreach (self::$aclFields as $fieldName => $fieldParams) {
            if (isset($seed->field_defs[$fieldName])) {
                $existingFields[$fieldName] = $fieldParams;
            }
        }

        return $existingFields;
    }

    /**
     * reads the acl field configuration of all modules in one query, keyed by module name
     */
    private static function loadConfiguredFields(): array
    {
        $db = DBManagerFactory::getInstance();
        $moduleMap = SpiceModules::getInstance()->moduleMap;

        $configuredFields = [];

        # UNION rather than UNION ALL so a field configured in both tables is only listed once
        $rows = $db->query(
            "SELECT sysmodule_id, name FROM spiceaclmodulefields"
            . " UNION SELECT sysmodule_id, name FROM spiceaclcustommodulefields"
        );
        while ($row = $db->fetchByAssoc($rows)) {
            $module = $moduleMap[$row['sysmodule_id']] ?? null;

            # skip configuration left behind for a module that no longer exists
            if (empty($module) || empty($row['name'])) {
                continue;
            }

            $configuredFields[$module][$row['name']] = [
                'type' => 'keyword',
                'index' => true
            ];
        }

        return $configuredFields;
    }

    /**
     * returns the linked access types of a module as acl fields, each holding the ids of the records a bean is linked to
     * @param string $module
     */
    private static function getLinkedAccessFields(string $module): array
    {
        $linkedAccessFields = [];
        foreach (SpiceACLLinkedAccess::getIndexFieldNames($module) as $fieldName) {
            $linkedAccessFields[$fieldName] = [
                'type' => 'keyword',
                'index' => true
            ];
        }

        return $linkedAccessFields;
    }

    /**
     * drops the cached acl fields of all modules, to be called after any change to the acl field configuration
     */
    public static function clearModuleAclFieldsCache(): void
    {
        self::$moduleAclFields = [];
        SpiceCache::clear(self::MODULE_FIELDS_CACHE_KEY);
    }

    /**
     * returns everything access control contributes to the indexed document of a bean
     *
     * that is the acl object built from the bean values and from the data the acl implementation derives,
     * plus any derived data whose field is not part of the acl object, which stays on the document itself
     *
     * @param SpiceBean $bean
     * @param bool $withReferences false for a referenced record, whose own references are not followed
     */
    public static function getIndexFields(SpiceBean $bean, bool $withReferences = true): array
    {
        $aclFields = self::getAclFields($bean->_module);

        $aclObject = [];
        foreach ($aclFields as $fieldName => $fieldParams) {
            if (isset($bean->$fieldName) && $bean->$fieldName !== '') {
                $aclObject[$fieldName] = $bean->$fieldName;
            }
        }

        $indexFields = [];

        # the derived data is computed by the acl implementation instead of being read from the bean
        foreach (self::getIndexData($bean) as $fieldName => $fieldValue) {
            if (isset($aclFields[$fieldName])) {
                $aclObject[$fieldName] = $fieldValue;
                continue;
            }

            # an acl field the module does not know about is left on the document, where a query still finds it
            $indexFields[$fieldName] = $fieldValue;
        }

        if ($withReferences) {
            $referenceEntries = self::getReferenceEntries($bean);
            if (!empty($referenceEntries)) $aclObject[self::ACL_REFERENCES] = $referenceEntries;
        }

        if (!empty($aclObject)) {
            $indexFields[self::ACL_INDEX_OBJECT] = $aclObject;
        }

        return $indexFields;
    }

    /**
     * returns one entry per acl reference of the bean module that names a referenced record: the acl data of the referenced record, tagged with the reference id
     * @param SpiceBean $bean
     * @return array<int, array>
     */
    private static function getReferenceEntries(SpiceBean $bean): array
    {
        $referenceEntries = [];
        foreach (SpiceACLModuleReferences::getReferencedBeans($bean, false) as $referenceId => $referencedBean) {
            # the references of the referenced record are not followed, a reference reaches exactly one level
            $referenceEntry = self::getIndexFields($referencedBean, false)[self::ACL_INDEX_OBJECT] ?? [];
            $referenceEntry[self::ACL_REFERENCE_ID] = $referenceId;
            $referenceEntries[] = $referenceEntry;
        }

        return $referenceEntries;
    }

    /**
     * returns the ids of the records the acl references of the bean point at, so the bean is reindexed when one of them changes
     * @param SpiceBean $bean
     * @return string[]
     */
    public static function getRelatedIds(SpiceBean $bean): array
    {
        return array_values(array_map(fn(SpiceBean $referencedBean): string => $referencedBean->id, SpiceACLModuleReferences::getReferencedBeans($bean, false)));
    }

    /**
     * returns the elastic clause matching the documents whose entry for an acl reference meets the conditions of a bool node built on the referenced module's acl fields
     * @param string $referenceId
     * @param string $referencedModule
     * @param array $bool the occurrences of the bool node, with field names as on the referenced record
     * @return array
     */
    public static function getReferenceClause(string $referenceId, string $referencedModule, array $bool): array
    {
        $aclFields = self::getAclFields($referencedModule);
        $referencesPath = self::ACL_INDEX_OBJECT . '.' . self::ACL_REFERENCES;

        foreach ($bool as $occurrence => $clauses) {
            if (!in_array($occurrence, self::FILTER_OCCURRENCES) || !is_array($clauses)) continue;
            $bool[$occurrence] = self::routeClausesToAclObject($clauses, $aclFields, '', $referencesPath);
        }

        $bool['filter'][] = ['term' => [$referencesPath . '.' . self::ACL_REFERENCE_ID => $referenceId]];

        return [
            'nested' => [
                'path' => $referencesPath,
                'query' => ['bool' => $bool]
            ]
        ];
    }

    /**
     * returns the mapping properties for the acl object, to be merged into a module mapping
     * @param string $module
     */
    public static function getMappingProperties(): array
    {
        return [
            self::ACL_INDEX_OBJECT => [
                'type' => 'object',
                'properties' => [
                    # nested, so the conditions of an acl object on a reference are met within one entry
                    self::ACL_REFERENCES => [
                        'type' => 'nested'
                    ]
                ]
            ]
        ];
    }

    /**
     * returns the dynamic templates that type the fields elastic creates inside the acl object
     *
     * the acl object is mapped without properties, so its fields appear when a document is indexed. without a
     * template a string would become text and an exact term query on an id would no longer match, so strings
     * are pinned to keyword here - numbers and dates keep their natural type so range operators stay correct
     */
    public static function getMappingDynamicTemplates(): array
    {
        return [
            [
                'acl_object_strings' => [
                    'path_match' => self::ACL_INDEX_OBJECT . '.*',
                    'match_mapping_type' => 'string',
                    'mapping' => [
                        'type' => 'keyword',
                        'index' => true
                    ]
                ]
            ],
            [
                # the same for an acl object that sits inside another object, as in the attachments index
                'acl_nested_object_strings' => [
                    'path_match' => '*.' . self::ACL_INDEX_OBJECT . '.*',
                    'match_mapping_type' => 'string',
                    'mapping' => [
                        'type' => 'keyword',
                        'index' => true
                    ]
                ]
            ]
        ];
    }
}
