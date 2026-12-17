<?php

namespace SpiceCRM\includes\SpiceDictionary;

use SpiceCRM\includes\ErrorHandlers\DatabaseException;
use SpiceCRM\includes\ErrorHandlers\Exception;
use SpiceCRM\includes\SpiceBeans\BeanFactory;
use SpiceCRM\includes\SpiceBeans\SpiceModules;
use SpiceCRM\includes\SpiceDictionary\database\DBManager;
use SpiceCRM\includes\SpiceDictionary\database\DBManagerFactory;
use SpiceCRM\includes\Logger\LoggerManager;
use SpiceCRM\includes\SpiceUI\api\controllers\SpiceUIModulesController;
use SpiceCRM\includes\SugarObjects\SpiceConfig;
use SpiceCRM\includes\SugarObjects\VardefManager;
use SpiceCRM\includes\utils\SpiceUtils;
use Throwable;

class SpiceDictionaryDefinition
{
    public $id;

    protected $definition;

    public $name;
    public $tablename;
    public $type;

    public function __construct($id, $throwException = true)
    {
        $res = SpiceDictionaryDefinitions::getInstance()->getDefinitionById($id);

        if (!$res) {
            if ($throwException) throw new Exception("dictionary Definition with id {$id} not found");
            return null;
        }

        $this->id = $id;
        $this->definition = (object) $res;

        // set properties
        $this->name = $this->definition->name;
        $this->tablename = $this->definition->tablename;
        $this->type = $this->definition->sysdictionary_type;
    }

    /**
     * returns all items for a defintion including items from templates
     *
     * @return array
     * @throws \Exception
     */
    public function getItems(){
        $retItems = array();
        $items = SpiceDictionaryItems::getInstance()->getItemsForDictionary($this->id);
        foreach ($items as $item){
            if($item['sysdictionary_ref_id']){
                $refItems = SpiceDictionaryItems::getInstance()->getItemsForDictionary($item['sysdictionary_ref_id']);
                $retItems = array_merge($retItems,$refItems);
            } else {
                $retItems[] = $item;
            }
        }
        return $retItems;
    }

    /**
     * repairs the dictionary Definition
     * @param bool $execute
     * @return string|null
     * @throws Exception
     * @throws Throwable
     */
    public function repair(bool $execute = true): ?string
    {
        # no repair for dictionaries from type 'template'
        if ($this->type == 'template') return '';

        $buildFields = $this->buildDictionaryFields(false, true);

        $fields = array_filter($buildFields->fields, fn($f) => $f['source'] != 'non-db');

        try {
            $sql = DBManagerFactory::getInstance()->repairTableParams($this->tablename, $fields, $buildFields->indexes, $execute);
        } catch (Throwable $exception) {

            $mismatch = self::getDBColumnsMismatch($this->name, $fields, $this->tablename);

            if ($mismatch) {
                $exception = new Exception($exception->getMessage());
                $exception->setDetails([$this->name => $mismatch])->setErrorCode("columnsMismatch");
            }

            throw $exception;
        }

        // check for Audit table
        if($this->definition->audited == 1){
            $sql .= $this->repairAuditTable();
        }

        // do the reshuffle, only drivers that can reposition a column in place implement it
        if ($execute && method_exists(DBManagerFactory::getInstance(), 'reshuffleFields')) {
            $this->reshuffle();
        }

        // return the sql
        return $sql;
    }

    /**
     * build dictionary fields
     * @param bool $includeFieldsWithoutId
     * @param bool $includeIndexes
     * @return object
     * @throws \Exception
     */
    public function buildDictionaryFields(bool $includeFieldsWithoutId = true, bool $includeIndexes = false): object
    {
        $items = SpiceDictionaryItems::getInstance()->getItemsForDictionary($this->id);

        usort($items, function($a, $b){ return (int) $a['sequence'] <=> (int) $b['sequence'];});

        [$definitions, $indexes] = $this->getItemsDefinitionsAndIndexes($items);
        $fields = [];
        $fieldsById = [];

        if ($includeFieldsWithoutId || $includeIndexes) {
            try {
                $vardefDetails = $this->loadVardefs();
            } catch (Throwable $e) {
                $vardefDetails = null;
            }

            foreach ($vardefDetails['fields'] as $varDefField) {

                if(!$varDefField['name'] || !$varDefField['type']) continue;

                $fields[$varDefField['name']] = $varDefField;
            }
        }

        # the dictionary order has to be captured here: assigning to an existing key in $fields
        # overwrites the value but keeps the key at its original position, so $fields ends up in
        # vardef order and cannot be used to tell what the dictionary order is
        $fieldOrder = [];

        foreach ($definitions as $definition) {
            $fields[$definition->name] = (array) $definition;
            $fieldsById[$definition->sysdictionaryitem_id] = $definition;

            # a field can be defined twice, once by a template and once by an item of its own. the later
            # definition overrides the earlier one, so it also decides the position. unset first, because
            # re-adding an existing key would otherwise leave it at the position of the template
            unset($fieldOrder[$definition->name]);
            $fieldOrder[$definition->name] = true;
        }

        # get relationships for this dictionary and generate the link fields
        if ($includeFieldsWithoutId) {
            $relationships = SpiceDictionaryRelationships::getInstance()->getDictionaryRelationships($this);

            foreach ($relationships as $relationship){
                $linkFields = (new SpiceDictionaryRelationship($relationship['original_id'] ?? $relationship['id']))->buildLinkFields($this->id);
                $fields = array_replace($fields, $linkFields);
            }
        }

        if ($includeIndexes) {

            $indexes = array_merge($indexes, SpiceDictionaryIndexes::getInstance()->getDictionaryIndexes($this->id));

            $repairIndexes = [];
            foreach ($indexes as $index) {
                $repairIndexes[] = (new SpiceDictionaryIndex($index['id']))->getIndexDefinition($this->tablename);
            }

            $indexes = SpiceDictionaryIndexes::getInstance()->mergeIndexes($repairIndexes, $vardefDetails['indices'] ?: []);

        }
        return (object) ['fields' => $fields, 'fieldsById' => $fieldsById, 'indexes' => $indexes, 'fieldOrder' => array_keys($fieldOrder)];
    }

    /**
     * repair audit table sql
     * @return string
     * @throws Exception
     * @throws \Exception
     */
    private function repairAuditTable(): string
    {
        $auditDefId = SpiceDictionaryDefinitions::getInstance()->getIdByName('audit');
        $auditDefinition = new SpiceDictionaryDefinition($auditDefId);

        $items = SpiceDictionaryItems::getInstance()->getItemsForDictionary($auditDefId);

        [$fields, $indexes] = $auditDefinition->getItemsDefinitionsAndIndexes($items);

        $fields = array_map(fn($f) => ((array) $f), $fields);

        $indexDefs = SpiceDictionaryIndexes::getInstance()->getDictionaryIndexes($auditDefId);

        foreach ($indexDefs as $index) {
            $indexes[] = (new SpiceDictionaryIndex($index['id']))->getIndexDefinition($this->tablename);
        }

        // do the table repair
        $retVal = DBManagerFactory::getInstance()->repairTableParams("{$this->tablename}_audit", $fields, $indexes);

        // do the reshuffle if the DB supports it
        if (method_exists(DBManagerFactory::getInstance(), 'reshuffleFields')) {
            DBManagerFactory::getInstance()->reshuffleFields("{$this->tablename}_audit", array_map(function ($f){return $f['name'];}, $fields));
        }

        return $retVal;
    }

    /**
     * get db columns mismatch
     * @param string $dictionaryName
     * @param array $fields
     * @param string|null $tableName
     * @return object|null
     */
    public static function getDBColumnsMismatch(string $dictionaryName, array $fields, ?string $tableName = null): ?object
    {
        try {
            # a caller that already holds the table passes it in - resolving the name a second time is what
            # lets the reported table drift away from the one the failing statement actually used, since a
            # dictionary name and its table name are allowed to differ
            $table = $tableName ?: (SpiceDictionary::getInstance()->getDefs($dictionaryName)['table'] ?? null);
            $db = DBManagerFactory::getInstance();
        } catch (Throwable $ex) {
            return null;
        }

        if (empty($table)) return null;

        # this runs while an exception is in flight, so it must not raise one of its own and replace it.
        # there is also nothing to compare against before the table exists - probing anyway fires one
        # doomed query per required field, which is what a fresh install would do for every table
        try {
            if (!$db->tableExists($table)) return null;

            $dbColumns = $db->get_columns($table);
        } catch (Throwable $ex) {
            return null;
        }

        $result = (object) ['requiredColumnsWithNullRows' => [], 'columnsWithTruncateRows' => []];

        foreach ($fields as $field) {

            if (($field['source'] ?? '') == 'non-db') continue;

            # a field that has no column yet cannot have offending rows, and both checks below read $dbColumns[name]
            if (empty($field['name']) || !isset($dbColumns[$field['name']])) continue;

            self::appendRequiredColumnWithNullValues($db, $table, $field, $dbColumns, $result);

            self::appendColumnWithTruncateRows($db, $table, $field, $dbColumns, $result);
        }

        return !empty($result->requiredColumnsWithNullRows) || !empty($result->columnsWithTruncateRows) ? $result : null;
    }

    /**
     * append db column with truncate rows
     * @param DBManager $db
     * @param string $table
     * @param array $field
     * @param array $dbColumns
     * @param object $result
     * @return void
     */
    private static function appendColumnWithTruncateRows(DBManager $db, string $table, array $field, array $dbColumns, object $result): void
    {
        if (empty($field['len']) || $field['len'] >= $dbColumns[$field['name']]['len']) {
            return;
        }

        $lengthSql = $db->convert($field['name'], 'length');

        try {
            $count = $db->getOne("SELECT COUNT(0) FROM $table WHERE $lengthSql > {$field['len']}");
        } catch (Throwable $e) {
            $count = 0;
        }

        if ($count > 0) {
            $result->columnsWithTruncateRows[] = ['name' => $field['name'], 'length' => $field['len'], 'count' => $count, 'dbDefinition' => $dbColumns[$field['name']]];
        }
    }

    /**
     * append required column with null values
     * @param DBManager $db
     * @param string $table
     * @param array $field
     * @param array $dbColumns
     * @param object $result
     * @return void
     */
    private static function appendRequiredColumnWithNullValues(DBManager $db, string $table, array $field, array $dbColumns, object $result): void
    {
        $required = $field['required'] ?? null;
        $isnull = $field['isnull'] ?? null;

        if (!empty($field['default']) || ($required != 1 && $required !== true && $required !== 'true' && $isnull !== false && $isnull !== 'false')) {
            return;
        }

        try {
            $count = $db->getOne("SELECT COUNT(0) FROM $table WHERE {$field['name']} IS NULL");
        } catch (Throwable $e) {
            $count = 0;
        }

        if ($count > 0) {
            $result->requiredColumnsWithNullRows[] = ['name' => $field['name'], 'count' => $count, 'dbDefinition' => $dbColumns[$field['name']]];
        }
    }


    /**
     * get items definitions and indexes
     * override global by custom fields and prevent field duplicates
     * @param array $items
     * @return array
     * @throws Exception
     */
    private function getItemsDefinitionsAndIndexes(array $items): array
    {
        $definitions = [];
        $indexes = [];

        # load global definitions
        foreach (array_filter($items, fn($e) => $e['scope'] == 'g') as $item) {
            # get the definitions and also potential indexes if coming from a template
            $res = (new SpiceDictionaryItem($item['id']))->activate(false);
            $definitions = array_merge($definitions, $res['definitions']);
            $indexes = array_merge($indexes, $res['indexes']);
        }

        # load custom definitions
        foreach (array_filter($items, fn($e) => $e['scope'] == 'c') as $item) {
            # get the definitions and also potential indexes if coming from a template
            $res = (new SpiceDictionaryItem($item['id']))->activate(false);

            # check if the field exits in global and override
            foreach ($res['definitions'] as $resDef) {

                $exists = false;

                foreach ($definitions as $i => $definition) {
                    if ($resDef->name != $definition->name) continue;
                    $definitions[$i] = $resDef;
                    $exists = true;
                }

                if (!$exists) {
                    $definitions[] = $resDef;
                }
            }

            $indexes = array_merge($indexes, $res['indexes']);
        }

        return [$definitions, $indexes];
    }


    /**
     * repairs the dictionary Definition
     * @param bool $relationships
     * @return string|null
     * @throws Exception
     */
    /**
     * what the reshuffle confirmation needs to know: how many rows are at stake and whether the driver
     * can reposition the columns in place instead of rebuilding the table
     */
    public function getReshuffleInfo(): array
    {
        $db = DBManagerFactory::getInstance();
        $tableExists = $db->tableExists($this->tablename);

        return [
            'tablename' => $this->tablename,
            'tableExists' => $tableExists,
            'supportsDirectReshuffle' => method_exists($db, 'reshuffleFields'),
            'recordCount' => $tableExists ? (int) $db->getOne("SELECT count(*) FROM {$this->tablename}") : 0,
            'reshuffleNeeded' => $tableExists ? $this->columnOrderDiffersFromDictionary() : false,
        ];
    }

    /**
     * whether the physical column order of the table differs from the dictionary order.
     * only the columns both sides know about are compared, the position of a column the dictionary
     * does not define cannot be influenced by a reshuffle anyway
     */
    private function columnOrderDiffersFromDictionary(): bool
    {
        $db = DBManagerFactory::getInstance();

        $buildFields = $this->buildDictionaryFields(false, true);

        $dictionaryColumns = [];

        foreach ($buildFields->fieldOrder as $name) {
            $field = $buildFields->fields[$name] ?? null;
            if (!$field || ($field['source'] ?? 'db') == 'non-db') continue;
            $dictionaryColumns[] = strtolower($name);
        }

        $physicalColumns = array_keys($db->get_columns($this->tablename));

        # array_intersect keeps the order of its first argument, so each side stays in its own order
        $inDictionaryOrder = array_values(array_intersect($dictionaryColumns, $physicalColumns));
        $inPhysicalOrder = array_values(array_intersect($physicalColumns, $dictionaryColumns));

        return $inDictionaryOrder !== $inPhysicalOrder;
    }

    /**
     * rebuild the table so its columns follow the dictionary order, for backends that cannot reposition a column
     * the table is renamed aside, recreated from the dictionary, the rows are copied over and the copy is dropped.
     * the copy is only dropped once every row arrived, and the whole thing runs in one transaction
     */
    public function rebuildInDictionaryOrder(): bool
    {
        $db = DBManagerFactory::getInstance();

        if (!$db->tableExists($this->tablename)) return false;

        $backupTable = $db->getValidDBName($this->tablename . '_reshuffle', false, 'table', true);

        $buildFields = $this->buildDictionaryFields(false, true);
        $fields = $this->orderFieldsByDictionary($buildFields);

        if (empty($fields)) return false;

        $db->transactionStart();

        try {
            # a copy left behind by an interrupted run would block the rename
            if ($db->tableExists($backupTable)) $db->dropTable($backupTable);

            # index names are unique per schema on postgres and oracle, so they have to be freed
            # before the table is recreated, otherwise the new indexes collide or get a suffixed name
            $db->dropIndexes($this->tablename, $db->get_indices($this->tablename));

            if (!$db->renameTable($this->tablename, $backupTable)) {
                throw new Exception("could not rename {$this->tablename}");
            }

            # recreated from the dictionary, which is what puts the columns in the wanted order
            $db->repairTableParams($this->tablename, $fields, $buildFields->indexes);

            if (!$db->tableExists($this->tablename)) {
                throw new Exception("{$this->tablename} was not recreated");
            }

            $this->copyTableData($backupTable, $this->tablename);

            # never drop the original unless every row made it across
            $originalRows = (int) $db->getOne("SELECT count(*) FROM {$backupTable}");
            $copiedRows = (int) $db->getOne("SELECT count(*) FROM {$this->tablename}");

            if ($originalRows != $copiedRows) {
                throw new Exception("copied {$copiedRows} of {$originalRows} rows of {$this->tablename}");
            }

            $db->dropTable($backupTable);
        } catch (Throwable $e) {
            $db->transactionRollback();
            LoggerManager::getLogger()->error('reshuffle failed: ' . $e->getMessage());
            return false;
        }

        $db->transactionCommit();

        return true;
    }

    /**
     * put the db fields into dictionary order, the dictionary is the only thing that defines an order
     * @param object $buildFields result of buildDictionaryFields()
     */
    private function orderFieldsByDictionary(object $buildFields): array
    {
        $ordered = [];

        foreach ($buildFields->fieldOrder as $name) {
            if (isset($buildFields->fields[$name])) $ordered[$name] = $buildFields->fields[$name];
        }

        # anything the dictionary does not define still has to be part of the recreated table or its
        # column would be lost, its position carries no meaning so it simply follows
        foreach ($buildFields->fields as $name => $field) {
            if (!isset($ordered[$name])) $ordered[$name] = $field;
        }

        return array_filter($ordered, fn($f) => ($f['source'] ?? 'db') != 'non-db');
    }

    /**
     * copy the rows of every column the two tables have in common
     * @param string $fromTable
     * @param string $toTable
     */
    private function copyTableData(string $fromTable, string $toTable): void
    {
        $db = DBManagerFactory::getInstance();

        $commonColumns = array_intersect(
            array_keys($db->get_columns($toTable)),
            array_keys($db->get_columns($fromTable))
        );

        if (empty($commonColumns)) return;

        $columnList = implode(', ', $commonColumns);

        $db->query("INSERT INTO {$toTable} ({$columnList}) SELECT {$columnList} FROM {$fromTable}");
    }

    public function reshuffle($fields = []): bool
    {
        $db = DBManagerFactory::getInstance();

        // only a driver that can reposition a column in place implements this
        if (!method_exists($db, 'reshuffleFields')) return false;

        // get the fields
        $fields = array_map(function ($f){return $f['name'];}, $this->buildDictionaryFields(false, true)->fields);

        return $db->reshuffleFields($this->tablename, $fields);
    }

    /**
     * load the vardefs additionally
     * @return array
     * @throws Exception
     */
    public function loadVardefs(): array
    {
        $beanName = $this->name;

        if ($this->type == 'module' && !SpiceConfig::getInstance()->installing) {

            $moduleDetails = SpiceModules::getInstance()->getModuleDetailsByDictionaryDefinitionId($this->id);

            if (!$moduleDetails) {
                throw new Exception("Could not load vardefs for module dictionary ($this->name). Check if sysmodules/syscustommodules entry exists and for sysdictionarydefinition_id to match $this->id.");
            } else {
                $beanName = $moduleDetails['bean'];
            }
        }

        return [
            'fields' => SpiceDictionaryHandler::getInstance()->dictionary[$beanName]['fields'],
            'indices' => SpiceDictionaryHandler::getInstance()->dictionary[$beanName]['indices'],
            'relationships' => SpiceDictionaryHandler::getInstance()->dictionary[$beanName]['relationships']
        ];

    }

    /**
     * not legacy
     * special treatment for territories
     * @param $module
     * @return array
     * @throws \Exception
     */
    static public function addACLTerritoryFields($module): array
    {
        $vardefs = [];

        $db = DBManagerFactory::getInstance();
        if ($db->tableExists('spiceaclterritories_modules')) {
            $row = $db->fetchOne("SELECT * FROM spiceaclterritories_modules WHERE module = '$module'");

            if ($row && !empty($row['module'])) {
                $bean = SpiceModules::getInstance()->getBeanName($row['module']);
                $vardefs = VardefManager::getTemplateForDictionary($bean->_module, $bean->_objectname, 'spiceaclterritories');
            }
        }

        return $vardefs;
    }

    /**
     * not legacy
     *
     * add acl fields to the loaded dictionary items
     * @return array
     */
    public static function addACLFields($moduleName): array
    {
        $vardefs = [];

        $loader = new SpiceUIModulesController();
        $modules = $loader->geUnfilteredModules();

        if($modules[$moduleName] && $modules[$moduleName]['acl_multipleusers'] == 1) {
            $vardefs = VardefManager::getTemplateForDictionary($moduleName, $modules[$moduleName]['bean'], 'spiceaclusers');
        }

        return $vardefs;
    }

    /**
     * returns the definition
     *
     * @return object
     */
    public function getDefinition()
    {
        return $this->definition;
    }

    /**
     * returns the module name for the definition
     *
     * @return false|int|string
     */
    public function getModuleName()
    {
        return SpiceModules::getInstance()->getModuleByDictionaryDefinitionId($this->id);
    }

    /**
     * drops the table for the definition
     *
     * @return bool|resource|void
     * @throws \Exception
     */
    public function dropTable()
    {
        // check if the drop prevention is set .. then no drop can be done by the system
        if (SpiceConfig::getInstance()->get('systemvardefs.preventdrop')) return;
        if (DBManagerFactory::getInstance()->tableExists($this->tablename)) DBManagerFactory::getInstance()->dropTable($this->tablename);
        return true;
    }

    /**
     * sets the status on the defimition
     *
     * @param $status
     * @return void
     * @throws \Exception
     */
    private function setStatus($status)
    {
        // set the status
        SpiceDictionaryDefinitions::getInstance()->setStatus($this->id, $status);
    }

    /**
     * activates a definition
     *
     * @return void
     * @throws Exception
     */
    public function activate()
    {
        // get all items and activate them without repair
        $definitions = [];
        $indexes = [];
        $items = SpiceDictionaryItems::getInstance()->getItemsForDictionary($this->id, ['i', 'd']);
        foreach ($items as $item) {
            // get the definitions and also potential indexes if coming from a template
            $res = (new SpiceDictionaryItem($item['id']))->activate(false);
            $definitions = array_merge($definitions, $res['definitions']);
            $indexes = array_merge($indexes, $res['indexes']);
        }

        // repair this item
        $repairDefinitions = [];
        foreach ($definitions as $definition) {
            if ($definition->source != 'non-db') $repairDefinitions[] = (array)$definition;
        }
        DBManagerFactory::getInstance()->repairTableParams($this->tablename, $repairDefinitions, [], true);

        // get all indexes and create them
        $indexes = array_merge($indexes, SpiceDictionaryIndexes::getInstance()->getDictionaryIndexes($this->id, ['i', 'd']));
        foreach ($indexes as $index) {
            (new SpiceDictionaryIndex($index['id']))->activate(true, $this);
        }

        $relationships = SpiceDictionaryRelationships::getInstance()->getDictionaryRelationships($this);

        foreach ($relationships as $relationship){
            # exclude template relationships
            if ($relationship['original_id']) continue;

            (new SpiceDictionaryRelationship($relationship['id']))->activate();
        }

        $this->setStatus('a');
    }

    /**
     * deactivate a definition
     * @return void
     */
    public function deactivate()
    {
        // get all indexes and deactivate them
        $indexes = SpiceDictionaryIndexes::getInstance()->getDictionaryIndexes($this->id);
        foreach ($indexes as $index) {
            (new SpiceDictionaryIndex($index['id']))->deactivate(false);
        }

        $relationships = SpiceDictionaryRelationships::getInstance()->getDictionaryRelationships($this);

        foreach ($relationships as $relationship){
            # exclude template relationships
            if ($relationship['original_id']) continue;

            (new SpiceDictionaryRelationship($relationship['id']))->deactivate();
        }

        // get all active items and deactivate them
        $items = SpiceDictionaryItems::getInstance()->getItemsForDictionary($this->id);
        foreach ($items as $item) {
            (new SpiceDictionaryItem($item['id']))->deactivate();
        }

        $this->setStatus('i');
    }

    /**
     * deletes the definition and optoinally drops the table
     *
     * @param $dropTable
     * @return true
     * @throws \Exception
     */
    public function delete($dropTable = false)
    {
        // delete the indexes
        $indexes = SpiceDictionaryIndexes::getInstance()->getDictionaryIndexes($this->id, []);
        foreach ($indexes as $index) {
            (new SpiceDictionaryIndex($index['id']))->delete();
        }

        // delete the items
        $items = SpiceDictionaryItems::getInstance()->getItemsForDictionary($this->id);
        foreach ($items as $item) {
            (new SpiceDictionaryItem($item['id']))->delete(false);
        }

        // drop the table if set by the user
        if ($dropTable) $this->dropTable();

        // remoces teh records form teh definitions store
        SpiceDictionaryDefinitions::getInstance()->deleteDefinition($this->id);

        $this->unlinkSysModule();

        return true;
    }

    /**
     * unlink sys module entry
     * @return void
     * @throws \Exception
     */
    private function unlinkSysModule()
    {
        $db = DBManagerFactory::getInstance();
        $moduleId = $db->getOne("SELECT id FROM sysmodules WHERE sysdictionarydefinition_id = '$this->id'");
        $table = 'sysmodules';

        if (!$moduleId) {
            $moduleId = $db->getOne("SELECT id FROM syscustommodules WHERE sysdictionarydefinition_id = '$this->id'");
            $table = 'syscustommodules';
        }

        $db->updateQuery($table, ['id' => $moduleId], ['id' => $moduleId, 'sysdictionarydefinition_id' => '']);

        SpiceModules::getInstance()->loadModules(true);
    }

    /**
     * repair related dictionaries for a template dictionary
     * @return string
     * @throws DatabaseException|Exception
     */
    public function repairRelatedDictionaries(): string
    {
        if ($this->type != 'template') {
            throw new Exception('Dictionary is not from type template');
        }

        $table = SpiceDictionaryItems::table;
        $customTable = SpiceDictionaryItems::customTable;

        $db = DBManagerFactory::getInstance();
        $query = $db->query("SELECT sysdictionarydefinition_id as id FROM $table UNION SELECT sysdictionarydefinition_id from $customTable WHERE sysdictionary_ref_id = '$this->id' AND status ='a'");
        $sql = '';

        while ($dic = $db->fetchByAssoc($query)) {

            $dic = new SpiceDictionaryDefinition($dic['id']);

            if ($dic->definition->status != 'a') continue;

            $sql .= $dic->repair();
        }

        return $sql;
    }

    /**
     * export fields as object
     * @return object
     * @throws \Exception
     */
    public function exportFields(): object
    {
        $fields = (object) [];

        $defs = SpiceDictionary::getInstance()->getDefs($this->name);
        $enumOptions = SpiceUtils::returnAppListStringsLanguage();

        foreach ($defs['fields'] as $field) {
            if (in_array($field['type'], ['linked', 'linkeduser'])) continue;
            $fields->{$field['name']} = $this->generateExportFieldProperties($field, $enumOptions);
        }

        return $fields;
    }

    /**
     * generate export field properties
     * @param array $fieldDef
     * @param array $enumOptions
     * @return object
     */
    private function generateExportFieldProperties(array $fieldDef, array $enumOptions): object
    {
        $properties = (object)[];

        if ($fieldDef['required'] == 1) {
            $properties->required = true;
        }

        if ($fieldDef['default']) {
            $properties->default = $fieldDef['default'];
        }

        if ($fieldDef['required']) {
            $properties->required = true;
        }

        $comment = $this->resolveFieldComment($fieldDef);
        if ($comment) {
            $properties->comment = $comment;
        }

        $this->setExportFieldLength($fieldDef, $properties);

        switch ($fieldDef['type']) {
            case 'id':
                $properties->type = 'string';
                $properties->format = 'uuid';
                $properties->example = '2DC68DAA-E480-40B0-BBFD-836EA36ECB92';
                break;
            case 'enum':
                $properties->type = 'string';
                if ($enumOptions[$fieldDef['options']]) {
                    $properties->enum = array_keys(array_filter($enumOptions[$fieldDef['options']], fn($k) => $k != ' ', ARRAY_FILTER_USE_KEY));
                    $properties->example = $properties->enum[0];
                    $properties->description = "options description: " . join(', ', array_map(fn($k, $v) => "'$k' = '$v'", array_keys($enumOptions[$fieldDef['options']]), array_values($enumOptions[$fieldDef['options']])));
                }
           break;
            case 'datetime':
                $properties->type = 'string';
                $properties->example = '2025-02-28 23:10:60';
                $properties->description = 'Format YYYY-MM-DD HH:mm:ss';
                break;
            case 'date':
                $properties->type = 'date';
                $properties->example = '2025-02-28';
                $properties->description = 'Format YYYY-MM-DD';
                break;
            case 'bool':
                $properties->type = 'boolean';
                $properties->example = true;
                break;
            case 'int':
            case 'double':
                $properties->type = 'number';
                $properties->example = 20;
                break;
            case 'link':
                $module = SpiceModules::getInstance()->getModuleByDictionaryDefinitionId($this->id);
                $bean = BeanFactory::getBean($module);
                $relatedModule = !$bean->load_relationship($fieldDef['name']) ? null : $bean->{$fieldDef['name']}->getRelatedModuleName();
                $properties->type = 'object';
                $beanName = BeanFactory::getBean($relatedModule)->_objectname;

                $properties->properties = (object)[
                    'beans' => [
                        'type' => 'object',
                        'format' => 'dictionary' . ($beanName ? "::$beanName" : ''),
                        'example' => '{id: "12051498-a813-cd2b-9307-67508a9210b5", name: "SpiceCRM"}'
                    ],
                    'beans_relations_to_delete' => [
                        'type' => 'object',
                        'format' => 'dictionary' . ($beanName ? "::$beanName" : ''),
                        'example' => '{id: "12051498-a813-cd2b-9307-67508a9210b5", name: "SpiceCRM"}'
                    ],
                ];
                break;
            default:
                $properties->type = 'string';
        }

        return $properties;
    }

    /**
     * resolves a human-readable usage note for a field, checked in order: the field's own
     * static vardef 'comment' (legacy PHP vardef fields only), the domain field template's own
     * description (e.g. a country domain field commented "iso2 country code"), and finally the
     * parent domain's own description - so consumers of the export (such as the CRM Specialist
     * AI assistant) learn format/encoding conventions that are documented only once at the
     * domain level rather than repeated on every field built from it
     */
    private function resolveFieldComment(array $fieldDef): ?string
    {
        if (!empty($fieldDef['comment'])) {
            return $fieldDef['comment'];
        }

        if (!empty($fieldDef['sysdictionarydomainfield_id'])) {
            try {
                $domainField = new SpiceDictionaryDomainField($fieldDef['sysdictionarydomainfield_id']);
                if (!empty($domainField->domainField->description)) {
                    return $domainField->domainField->description;
                }
            } catch (Exception $e) {
                // stale/removed domain field reference - ignore
            }
        }

        if (!empty($fieldDef['sysdomaindefinition_id'])) {
            try {
                $domain = new SpiceDictionaryDomain($fieldDef['sysdomaindefinition_id']);
                if (!empty($domain->getDefinition()->description)) {
                    return $domain->getDefinition()->description;
                }
            } catch (Exception $e) {
                // stale/removed domain reference - ignore
            }
        }

        return null;
    }

    /**
     * get export field length
     * @param array $fieldDef
     * @param object $properties
     */
    private function setExportFieldLength(array $fieldDef, object $properties): void
    {
        if ($fieldDef['len']) {
            $properties->maxLength = (int) $fieldDef['len'];
        } else {
            switch ($fieldDef['dbType'] ?? $fieldDef['dbtype']) {
                case 'varchar':
                case 'char':
                    $properties->maxLength = 255;
                    break;
                case 'text':
                    $properties->maxLength = 65535;
                    break;
                case 'tinyint':
                    $properties->maxLength = 3;
                    break;
                case 'int':
                case 'date':
                    $properties->maxLength = 10;
                    break;
                case 'datetime':
                    $properties->maxLength = 19;
                    break;
            }
        }
    }
}