<?php

namespace SpiceCRM\includes\SpiceDictionary;

use Exception;
use SpiceCRM\modules\SystemDeploymentCRs\SystemDeploymentCR ;
use SpiceCRM\includes\ErrorHandlers\DatabaseException;
use SpiceCRM\includes\SpiceBeans\SpiceModules;
use SpiceCRM\includes\SpiceCache\SpiceCache;
use SpiceCRM\includes\SpiceDictionary\database\DBManagerFactory;
use SpiceCRM\includes\utils\SpiceUtils;
use ReflectionClass;
use ReflectionMethod;

class SpiceDictionaryRelationships
{
    /**
     * the main table name
     */
    const table = 'sysdictionaryrelationships';

    /**
     * the custom table name
     */
    const customTable = 'syscustomdictionaryrelationships';

    /**
     * the relationship types table name
     */
    const typesTable = 'sysdictionaryrelationshiptypes';

    /**
     * the instance for the singelton
     *
     * @var SpiceDictionaryRelationships|null
     */
    private static ?SpiceDictionaryRelationships $instance = null;

    /**
     * @var array<string, array> loaded relationships with the id as the key, the only array that holds the relationship data
     */
    protected array $relationships = [];

    /**
     * @var array<string, string> relationship id with the relationship name as the key
     */
    protected array $relationshipsByName = [];
    /**
     * @var array<string, array<string, string>> relationship ids (as key and value) with the left dictionary id as the key
     */
    protected array $relationshipsByLeftId = [];
    /**
     * @var array<string, array<string, string>> relationship ids (as key and value) with the right dictionary id as the key
     */
    protected array $relationshipsByRightId = [];
    /**
     * @var array<string, array<string, string>> polymorph ids (as key and value) with the left dictionary id as the key
     */
    protected array $polymorphRelationshipsByLeftId = [];
    /**
     * @var array<string, array> loaded polymorph relationships with the id as the key, the only array that holds the polymorph data
     */
    protected array $polymorphRelationships = [];
    /**
     * @var array<string, array<string, string>> polymorph ids (as key and value) with the relationship id as the key
     */
    protected array $polymorphRelationshipsByRelationId = [];
    /**
     * @var array<string, string> polymorph id with the polymorph relationship name as the key
     */
    protected array $polymorphRelationshipsByName = [];
    /**
     * @var array<string, array> loaded relationship fields with the id as the key, the only array that holds the field data
     */
    protected array $relationshipFields = [];
    /**
     * @var array<string, string[]> relationship field ids with "<relationship id>::<dictionary id>" as the key
     */
    protected array $relationshipFieldsByRelationAndDefinitionId = [];

    /**
     * @var array loaded relationship types with the name as the key
     */
    protected array $relationshipTypes = [];

    /**
     * the cache object name
     */
    const cacheName = 'dictionaryRelationships';

    private function __clone()
    {
    }

    private function __wakeup()
    {
    }

    /**
     * @return SpiceDictionaryRelationships
     */
    static function getInstance(): SpiceDictionaryRelationships
    {
        if (self::$instance === null) {
            //set instance
            self::$instance = new self;
        }
        return self::$instance;
    }

    /**
     * load the relationships from the cache or the database
     * @param bool $load false creates an empty instance without loading anything
     * @throws Exception
     */
    public function __construct(bool $load = true)
    {
        if (!$load) return;

        # retrieve the relationship types
        $cached = SpiceCache::get(self::cacheName);

        if ($cached) {
            $this->relationshipTypes = $cached['relationshipTypes'];
            $this->relationships = $cached['relationships'];
            $this->polymorphRelationships = $cached['polymorphRelationships'];
            $this->relationshipFields = $cached['relationshipFields'];
            $this->buildLookups();
        } else {
            $this->reloadItems();
        }
    }

    /**
     * write the relationships, polymorphs, fields and types to the cache, the lookups are rebuilt from them when the cache is read
     * @return void
     */
    private function writeCache(): void
    {
        SpiceCache::set(self::cacheName, [
            'relationships' => $this->relationships,
            'relationshipTypes' => $this->relationshipTypes,
            'polymorphRelationships' => $this->polymorphRelationships,
            'relationshipFields' => $this->relationshipFields,
        ]);
    }

    /**
     * rebuild all id lookups from the relationships, polymorphs and fields
     * @return void
     */
    private function buildLookups(): void
    {
        $this->relationshipsByName = [];
        $this->relationshipsByLeftId = [];
        $this->relationshipsByRightId = [];
        $this->polymorphRelationshipsByLeftId = [];
        $this->polymorphRelationshipsByRelationId = [];
        $this->polymorphRelationshipsByName = [];
        $this->relationshipFieldsByRelationAndDefinitionId = [];

        foreach ($this->relationships as $relationship) {
            $this->addRelationshipToLookups($relationship);
        }

        foreach ($this->polymorphRelationships as $polymorphRelationship) {
            $this->addPolymorphToLookups($polymorphRelationship);
        }

        foreach ($this->relationshipFields as $field) {
            $this->addRelationshipFieldToLookups($field);
        }
    }

    /**
     * map the name and the left and right dictionary of a relationship to its id
     * @param array $relationship
     * @return void
     */
    private function addRelationshipToLookups(array $relationship): void
    {
        $this->relationshipsByName[$relationship['relationship_name']] = $relationship['id'];

        if (!empty($relationship['lhs_sysdictionarydefinition_id'])) {
            $this->relationshipsByLeftId[$relationship['lhs_sysdictionarydefinition_id']][$relationship['id']] = $relationship['id'];
        }

        if (!empty($relationship['rhs_sysdictionarydefinition_id'])) {
            $this->relationshipsByRightId[$relationship['rhs_sysdictionarydefinition_id']][$relationship['id']] = $relationship['id'];
        }
    }

    /**
     * remove a relationship from the name and dictionary lookups
     * @param array $relationship
     * @return void
     */
    private function removeRelationshipFromLookups(array $relationship): void
    {
        if (($this->relationshipsByName[$relationship['relationship_name']] ?? null) === $relationship['id']) {
            unset($this->relationshipsByName[$relationship['relationship_name']]);
        }

        unset($this->relationshipsByLeftId[$relationship['lhs_sysdictionarydefinition_id'] ?? ''][$relationship['id']]);
        unset($this->relationshipsByRightId[$relationship['rhs_sysdictionarydefinition_id'] ?? ''][$relationship['id']]);
    }

    /**
     * map the left dictionary, the relationship and the name of a polymorph to its id
     * @param array $polymorphRelationship
     * @return void
     */
    private function addPolymorphToLookups(array $polymorphRelationship): void
    {
        $this->polymorphRelationshipsByLeftId[$polymorphRelationship['lhs_sysdictionarydefinition_id']][$polymorphRelationship['id']] = $polymorphRelationship['id'];
        $this->polymorphRelationshipsByRelationId[$polymorphRelationship['relationship_id']][$polymorphRelationship['id']] = $polymorphRelationship['id'];
        $this->polymorphRelationshipsByName[$polymorphRelationship['relationship_name']] = $polymorphRelationship['id'];
    }

    /**
     * remove a polymorph from the list and from all its lookups
     * @param string $polymorphId
     * @return void
     */
    private function removePolymorphFromList(string $polymorphId): void
    {
        $polymorphRelationship = $this->polymorphRelationships[$polymorphId] ?? null;

        if (!$polymorphRelationship) return;

        unset($this->polymorphRelationships[$polymorphId]);
        unset($this->polymorphRelationshipsByLeftId[$polymorphRelationship['lhs_sysdictionarydefinition_id']][$polymorphId]);
        unset($this->polymorphRelationshipsByRelationId[$polymorphRelationship['relationship_id']][$polymorphId]);

        if (($this->polymorphRelationshipsByName[$polymorphRelationship['relationship_name']] ?? null) === $polymorphId) {
            unset($this->polymorphRelationshipsByName[$polymorphRelationship['relationship_name']]);
        }
    }

    /**
     * a polymorph with the status of its main relationship and the polymorph relationship type
     * @param array $polymorphRelationship
     * @return array
     */
    private function withPolymorphDetails(array $polymorphRelationship): array
    {
        $mainType = $this->relationships[$polymorphRelationship['relationship_id']]['relationship_type'] ?? '';

        return [
            ...$polymorphRelationship,
            'status' => $this->relationships[$polymorphRelationship['relationship_id']]['status'] ?? 'i',
            # a polymorph of a many to many polymorph relationship is one itself, any other polymorph a one to many polymorph
            'relationship_type' => $mainType == 'many-to-many-polymorph' ? $mainType : 'one-to-many-polymorph'
        ];
    }

    /**
     * map a relationship field to the key of its relationship and dictionary
     * @param array $field
     * @return void
     */
    private function addRelationshipFieldToLookups(array $field): void
    {
        $key = "{$field['sysdictionaryrelationship_id']}::{$field['sysdictionarydefinition_id']}";

        if (!in_array($field['id'], $this->relationshipFieldsByRelationAndDefinitionId[$key] ?? [], true)) {
            $this->relationshipFieldsByRelationAndDefinitionId[$key][] = $field['id'];
        }
    }

    /**
     * push/update a relationship field and map it to its relationship and dictionary
     * @param array $field
     * @return void
     */
    private function pushRelationshipFieldInList(array $field): void
    {
        $this->relationshipFields[$field['id']] = $field;
        $this->addRelationshipFieldToLookups($field);
    }

    /**
     * returns the relationships of the given ids, skipping ids that are not loaded
     * @param string[] $relationshipIds
     * @return array[] with the relationship id as the key
     */
    private function resolveRelationshipIds(array $relationshipIds): array
    {
        $relationships = [];

        foreach ($relationshipIds as $relationshipId) {
            if (isset($this->relationships[$relationshipId])) $relationships[$relationshipId] = $this->relationships[$relationshipId];
        }

        return $relationships;
    }

    /**
     * get relationship by id
     * @param string $id
     * @return array|null
     */
    public function getRelationshipById(string $id): ?array
    {
        return $this->relationships[$id] ?? null;
    }

    /**
     * get relationship by id
     * @param string $name
     * @return array|null
     */
    public function getRelationshipByName(string $name): ?array
    {
        if (isset($this->relationshipsByName[$name])) {
            return $this->getRelationshipById($this->relationshipsByName[$name]);
        }

        $polymorphRelationship = $this->polymorphRelationships[$this->polymorphRelationshipsByName[$name] ?? ''] ?? null;

        return $polymorphRelationship ? $this->withPolymorphDetails($polymorphRelationship) : null;
    }

    /**
     * get relationship type definition by name
     * @param string $name
     * @return mixed
     */
    public function getRelationshipTypeDefinition(string $name)
    {
        return $this->relationshipTypes[$name];
    }

    /**
     * retrieve relationship types
     * @return array
     * @throws DatabaseException
     */
    public function retrieveRelationshipTypes(): array
    {
        $this->relationshipTypes = [];
        $db = DBManagerFactory::getInstance();
        $types = $db->query("SELECT * FROM " . self::typesTable);
        while($type = $db->fetchByAssoc($types)){
            $this->relationshipTypes[$type['name']] = $type;
        }

        return $this->relationshipTypes;
    }

    /**
     * reload the items from the database and reset the cache
     * then reset the items from the cache
     * @return void
     * @throws Exception
     */
    public function reloadItems(): void
    {
        $this->retrieveRelationshipTypes();
        $this->retrieveRelationships();
        $this->retrievePolymorphRelationships();
        $this->retrieveRelationshipFields();
        $this->writeCache();
    }

    /**
     * load relationships from cache or db and return array
     * @return array
     * @throws DatabaseException
     * @throws Exception
     */
    public function retrieveRelationships(): array
    {
        $this->relationships = [];
        $this->relationshipsByName = [];
        $this->relationshipsByLeftId = [];
        $this->relationshipsByRightId = [];

        $db = DBManagerFactory::getInstance();

        $scopeTables = ['g' => self::table, 'c' => self::customTable];

        foreach ($scopeTables as $scope => $table) {

            $query = $db->query("SELECT {$table}.*, '$scope' scope FROM $table");

            while($relationship = $db->fetchByAssoc($query)){
                $this->pushRelationshipWithAddRelationships($relationship);
            }
        }

        return $this->relationships;
    }

    /**
     * push the relationship in the list together with the additional relationships its type class adds
     * @param array $relationship
     * @return void
     * @throws \ReflectionException when the class of the relationship type does not exist
     */
    private function pushRelationshipWithAddRelationships(array $relationship): void
    {
        $this->pushRelationshipInList($relationship);

        // check if we have a typoe definiton and that type has a static method to add additonal rtelationships
        $typeDefinition = $this->getRelationshipTypeDefinition($relationship['relationship_type']);
        if($typeDefinition) {
            $reflection = new ReflectionClass($typeDefinition['class']);
            if ($reflection->hasMethod('loadAddRelationships') && (new ReflectionMethod($typeDefinition['class'], 'loadAddRelationships'))->isStatic()) {
                $addRelationships = $typeDefinition['class']::loadAddRelationships($relationship);
                foreach ($addRelationships as $addRelationship) {
                    $this->pushRelationshipInList($addRelationship);
                }
            }
        }
    }

    /**
     * push/update a relationship and map its name and dictionaries to it, dropping the mappings of a previous name or dictionary
     * @param array $relationship
     * @return void
     */
    private function pushRelationshipInList(array $relationship): void
    {
        if (isset($this->relationships[$relationship['id']])) {
            $this->removeRelationshipFromLookups($this->relationships[$relationship['id']]);
        }

        $this->relationships[$relationship['id']] = $relationship;
        $this->addRelationshipToLookups($relationship);
    }

    /**
     * retrieve the relationship fields from the database
     * @return array
     * @throws DatabaseException
     */
    public function retrieveRelationshipFields(): array
    {
        $this->relationshipFields = [];
        $this->relationshipFieldsByRelationAndDefinitionId = [];

        $db = DBManagerFactory::getInstance();

        $fields = $db->query("SELECT sysdictionaryrelationshipfields.*, 'g' scope FROM sysdictionaryrelationshipfields WHERE deleted = 0");

        while($field = $db->fetchByAssoc($fields)){

            $this->pushRelationshipFieldInList($field);
        }

        $fields = $db->query("SELECT syscustomdictionaryrelationshipfields.*, 'c' scope FROM syscustomdictionaryrelationshipfields WHERE deleted = 0");

        while($field = $db->fetchByAssoc($fields)){

            $this->pushRelationshipFieldInList($field);
        }

        return $this->relationshipFields;
    }

    /**
     * retrieve polymorph relationships
     * @return array
     * @throws DatabaseException
     */
    public function retrievePolymorphRelationships(): array
    {
        $this->polymorphRelationshipsByLeftId = [];
        $this->polymorphRelationships = [];
        $this->polymorphRelationshipsByName = [];
        $this->polymorphRelationshipsByRelationId = [];

        $db = DBManagerFactory::getInstance();
        $tables = ['g' => 'sysdictionaryrelationshippolymorphs', 'c' => 'syscustomdictionaryrelationshippolymorphs'];

        foreach ($tables as $scope => $table) {

            $relationships = $db->query("SELECT {$table}.*, '$scope' scope FROM $table");

            while($polymorphRelationship = $db->fetchByAssoc($relationships)){

                $this->pushPolymorphInList($polymorphRelationship['relationship_id'], $polymorphRelationship);
            }
        }

        return $this->polymorphRelationships;
    }

    /**
     * get dictionary relationships
     * @param SpiceDictionaryDefinition $dictionaryDefinition
     * @param bool $activeOnly
     * @return array
     * @throws \SpiceCRM\includes\ErrorHandlers\Exception
     */
    public function getDictionaryRelationships(SpiceDictionaryDefinition $dictionaryDefinition, bool $activeOnly = true): array
    {
        $relationshipsArray = [];
        $combinedRelationships = [
            $this->resolveRelationshipIds($this->relationshipsByLeftId[$dictionaryDefinition->id] ?? []),
            $this->resolveRelationshipIds($this->relationshipsByRightId[$dictionaryDefinition->id] ?? []),
            $this->getPolymorphRelationshipsForParentDictionary($dictionaryDefinition->id) ?? []
        ];

        foreach ($combinedRelationships as $relationships) {
            foreach ($relationships as $relationship) {
                if ($activeOnly && $relationship['status'] != 'a') continue;
                $relationshipsArray[$relationship['id']] = $relationship;
            }
        }

        $items  = SpiceDictionaryItems::getInstance()->getItemsForTemplateDictionary($dictionaryDefinition->id);

        foreach($items as $item){

            $definition = new SpiceDictionaryDefinition($item['sysdictionary_ref_id']);
            $relationships = $this->getDictionaryRelationships($definition);

            foreach ($relationships as $relationship){

                # replace the name
                $relationship['name'] = str_replace('{tablename}', $dictionaryDefinition->tablename, $relationship['name']);
                $relationship['relationship_name'] = str_replace('{tablename}', $dictionaryDefinition->tablename, $relationship['relationship_name']);
                $relationship['lhs_linkname'] = str_replace('{tablename}', $dictionaryDefinition->tablename, $relationship['lhs_linkname']);
                $relationship['rhs_linkname'] = str_replace('{tablename}', $dictionaryDefinition->tablename, $relationship['rhs_linkname']);

                # build a new ID and keep the related ids
                $relationship['original_id'] = $relationship['id'];
                $relationship['template_sysdictionarydefinition_id'] = $item['sysdictionary_ref_id'];
                $relationship['referencing_sysdictionarydefinition_id'] = $dictionaryDefinition->id;
                $relationship['id'] = SpiceUtils::generateMD5GUID("{$item['id']}{$dictionaryDefinition->id}{$relationship['original_id']}");

                $relationshipsArray[] = $relationship;
            }
        }

        return $relationshipsArray;
    }

    /**
     * get all relationships with full details for a given module, enriched with the resolved module names
     * for the lhs/rhs side
     * @param string $module
     * @param bool $activeOnly
     * @return array
     * @throws \SpiceCRM\includes\ErrorHandlers\Exception
     */
    public function getRelationshipsForModule(string $module, bool $activeOnly = true): array
    {
        $moduleDetails = SpiceModules::getInstance()->getModuleDetails($module);

        if (empty($moduleDetails['sysdictionarydefinition_id'])) {
            return [];
        }

        return $this->getRelationshipsForDictionaryDefinition($moduleDetails['sysdictionarydefinition_id'], $activeOnly);
    }

    /**
     * get all relationships with full details for a given dictionary definition, enriched with the resolved module
     * names for the lhs/rhs side
     * @param string $definitionId
     * @param bool $activeOnly
     * @return array
     * @throws \SpiceCRM\includes\ErrorHandlers\Exception
     */
    public function getRelationshipsForDictionaryDefinition(string $definitionId, bool $activeOnly = true): array
    {
        $dictionaryDefinition = new SpiceDictionaryDefinition($definitionId);

        $relationships = $this->getDictionaryRelationships($dictionaryDefinition, $activeOnly);

        foreach ($relationships as &$relationship) {
            $relationship['lhs_module'] = !empty($relationship['lhs_sysdictionarydefinition_id']) ? SpiceModules::getInstance()->getModuleByDictionaryDefinitionId($relationship['lhs_sysdictionarydefinition_id']) : null;
            $relationship['rhs_module'] = !empty($relationship['rhs_sysdictionarydefinition_id']) ? SpiceModules::getInstance()->getModuleByDictionaryDefinitionId($relationship['rhs_sysdictionarydefinition_id']) : null;
            $relationship['join_module'] = !empty($relationship['join_sysdictionarydefinition_id']) ? SpiceModules::getInstance()->getModuleByDictionaryDefinitionId($relationship['join_sysdictionarydefinition_id']) : null;
        }
        unset($relationship);

        return array_values($relationships);
    }

    /**
     * get polymorph relationships for dictionary as a parent
     * @param string $definitionId
     * @return array
     */
    public function getPolymorphRelationshipsForParentDictionary(string $definitionId): array
    {
        $polymorphIds = $this->polymorphRelationshipsByLeftId[$definitionId] ?? [];

        if (!$polymorphIds) return [];

        $relationships = [];

        foreach($polymorphIds as $polymorphId){
            $relationships[] = $this->relationships[$this->polymorphRelationships[$polymorphId]['relationship_id']] ?? null;
        }

        return $relationships;
    }

    /**
     * get polymorph parent module list for relationship
     * @param string $relationshipId
     * @return array
     */
    public function getPolymorphParentModulesForRelationship(string $relationshipId): array
    {
        $relationships = $this->getPolymorphListForRelationship($relationshipId);

        $modules = [];
        
        foreach($relationships as $relationship){
            $module = SpiceModules::getInstance()->getModuleByDictionaryDefinitionId($relationship['lhs_sysdictionarydefinition_id']);
            if (!$module) continue;
            $modules[] = $module;
        }
        
        return $modules;
    }

    /**
     * get polymorph relationships for the given relationship id
     * @param string $relationshipId
     * @return array
     */
    public function getPolymorphListForRelationship(string $relationshipId): array
    {
        $polymorphRelationships = [];

        foreach ($this->polymorphRelationshipsByRelationId[$relationshipId] ?? [] as $polymorphId) {
            $polymorphRelationships[$polymorphId] = $this->withPolymorphDetails($this->polymorphRelationships[$polymorphId]);
        }

        return $polymorphRelationships;
    }

    /**
     * get polymorph relationships for the given relationship id
     * @param string $relationshipId
     * @param string $dictionaryId
     * @return object|null
     */
    public function getPolymorphRelationshipForParent(string $relationshipId, string $dictionaryId): ?object
    {
        $polymorphRelationships = $this->getPolymorphListForRelationship($relationshipId);

        foreach ($polymorphRelationships as $polymorphRelationship) {
            if ($polymorphRelationship['lhs_sysdictionarydefinition_id'] == $dictionaryId) {
                return (object) $polymorphRelationship;
            }
        }

        return null;
    }

    /**
     * adds/saves a relationship
     * @param array $relationship
     * @param array $relationshipPolymorphs
     * @param array $fields
     * @return void
     * @throws Exception
     */
    public function add(array $relationship, array $relationshipPolymorphs = [], array $fields = []): void
    {
        //get the table and do an upsert
        $table = $relationship['scope'] == 'c' ? 'syscustomdictionaryrelationships' : 'sysdictionaryrelationships';

        $isNew = !DBManagerFactory::getInstance()->getOne("SELECT id FROM $table WHERE id='{$relationship['id']}'");

        $this->pushRelationshipInList($relationship);

        unset($relationship['scope']);

        SystemDeploymentCR::writeDBEntry($table, $relationship['id'], $relationship, $relationship['name']);

        $this->handlePolymorphAdd($relationship, $relationshipPolymorphs ?? [], $isNew);
        $this->setDictionaryRelationshipFields($fields);

        $this->writeCache();
    }

    /**
     * writes the relationship changes to the database
     * @param $fields
     * @throws Exception
     */
    public function setDictionaryRelationshipFields($fields){

        if (empty($fields)) return;

        foreach($fields as $field){

            $this->pushRelationshipFieldInList($field);

            switch($field['scope']){
                case 'c':
                    unset($field['scope']);
                    SystemDeploymentCR::writeDBEntry("syscustomdictionaryrelationshipfields", $field['id'], $field, $field['sysdictionaryitem_id']);
                    break;
                default:
                    unset($field['scope']);
                    SystemDeploymentCR::writeDBEntry("sysdictionaryrelationshipfields", $field['id'], $field, $field['sysdictionaryitem_id']);
                    break;
            }
        }
    }

    /**
     * set the status of the relationship
     * @param string $id
     * @param string $status
     * @return void
     * @throws Exception
     */
    public function setStatus(string $id, string $status)
    {
        $relationship = $this->relationships[$id];

        $table = $relationship['scope'] == 'c' ? 'syscustomdictionaryrelationships' : 'sysdictionaryrelationships';

        SystemDeploymentCR::writeDBEntry($table, $id, ['status' => $status], $relationship['name']);

        $relationship['status'] = $status;
        $this->pushRelationshipInList($relationship);

        $this->writeCache();
    }

    /**
     * delete relationship
     * @param string $relationshipId
     * @return void
     * @throws Exception
     */
    public function deleteRelationship(string $relationshipId): void
    {
        $relationship = $this->relationships[$relationshipId];

        $table = $relationship['scope'] == 'c' ? 'syscustomdictionaryrelationships' : 'sysdictionaryrelationships';

        SystemDeploymentCR::deleteDBEntry($table, $relationship['id'], $relationship['name']);

        $this->deleteRelationshipFields($relationshipId);

        $this->removeRelationshipFromLookups($relationship);
        unset($this->relationships[$relationship['id']]);

        $this->writeCache();
    }

    /**
     * delete the relationship field from the list
     * @param string $relationshipId
     * @return void
     * @throws Exception
     */
    public function deleteRelationshipFields(string $relationshipId): void
    {
        $relationship = $this->relationships[$relationshipId];
        $table = $relationship['scope'] == 'c' ? 'syscustomdictionaryrelationshipfields' : 'sysdictionaryrelationshipfields';

        foreach ($this->relationshipFields as $fieldId => $field) {

            if ($field['sysdictionaryrelationship_id'] !== $relationshipId) continue;

            SystemDeploymentCR::deleteDBEntry($table, $fieldId, $relationship['name'] . "/{$field['map_to_fieldname']}");

            unset($this->relationshipFields[$fieldId]);
            unset($this->relationshipFieldsByRelationAndDefinitionId["{$field['sysdictionaryrelationship_id']}::{$field['sysdictionarydefinition_id']}"]);
        }
    }

    /**
     * handle updating a related polymorph list
     * @param array $relationship
     * @param array $relationshipPolymorphList
     * @param bool $isNew
     * @return void
     * @throws Exception
     */
    private function handlePolymorphAdd(array $relationship, array $relationshipPolymorphList, bool $isNew): void
    {
        if (!in_array($relationship['relationship_type'], ['one-to-many-polymorph', 'many-to-many-polymorph']) || empty($relationshipPolymorphList)) return;

        $existingRelatedPolymorph = $isNew ? [] : $this->getPolymorphListForRelationship($relationship['id']);
        $newPolymorphList = [];

        // handle the polymorph entries
        foreach($relationshipPolymorphList as $relationshipPolymorph){
            $table = $relationshipPolymorph['scope'] == 'c' ? 'syscustomdictionaryrelationshippolymorphs' : 'sysdictionaryrelationshippolymorphs';

            $this->pushPolymorphInList($relationship['id'], $relationshipPolymorph);

            unset($relationshipPolymorph['scope']);

            SystemDeploymentCR::writeDBEntry($table, $relationshipPolymorph['id'], $relationshipPolymorph, $relationshipPolymorph['relationship_name']);

            $newPolymorphList[$relationshipPolymorph['id']] = true;
        }

        foreach ($existingRelatedPolymorph as $existing) {
            if ($newPolymorphList[$existing['id']]) continue;
            $table = $existing['scope'] == 'c' ? 'syscustomdictionaryrelationshippolymorphs' : 'sysdictionaryrelationshippolymorphs';
            SystemDeploymentCR::deleteDBEntry($table, $existing['id'], "polymorph::{$existing['id']}");

            $this->removePolymorphFromList($existing['id']);
        }
    }

    /**
     * push/update a polymorph relationship of the given relationship and map it to its left dictionary, relationship and name
     * @param string $relationshipId
     * @param array $polymorphRelationship
     * @return void
     */
    private function pushPolymorphInList(string $relationshipId, array $polymorphRelationship): void
    {
        if (empty($polymorphRelationship['relationship_id'])) $polymorphRelationship['relationship_id'] = $relationshipId;

        $this->removePolymorphFromList($polymorphRelationship['id']);

        $this->polymorphRelationships[$polymorphRelationship['id']] = $polymorphRelationship;
        $this->addPolymorphToLookups($polymorphRelationship);
    }

    /**
     * get the relationship fields for join table
     * @param string $dictionaryId
     * @param string $relationshipId
     * @return array
     */
    public function getRelationshipFieldsForJoinTable(string $dictionaryId, string $relationshipId): array
    {
        $fields = [];

        foreach ($this->relationshipFieldsByRelationAndDefinitionId["$relationshipId::$dictionaryId"] ?? [] as $fieldId) {
            if (isset($this->relationshipFields[$fieldId])) $fields[] = $this->relationshipFields[$fieldId];
        }

        return $fields;
    }

    /**
     * initialize and set relationship types and relationships from the system package for installer, replacing the cached ones
     * @param array $types
     * @param array $relationships
     * @return void
     * @throws \ReflectionException when the class of a relationship type does not exist
     */
    public static function initializeFromSystemPackage(array $types, array $relationships): void
    {
        self::$instance = new self(false);

        foreach ($types as $type) {
            self::$instance->relationshipTypes[$type->name] = (array) $type;
        }

        foreach ($relationships as $relationship) {
            $relationship->scope = 'g';
            self::$instance->pushRelationshipWithAddRelationships((array) $relationship);
        }

        self::$instance->writeCache();
    }
}