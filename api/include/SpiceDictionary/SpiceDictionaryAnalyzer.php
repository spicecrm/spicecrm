<?php
/***** SPICE-HEADER-SPACEHOLDER *****/

namespace SpiceCRM\includes\SpiceDictionary;

use SpiceCRM\includes\ErrorHandlers\ConflictException;
use SpiceCRM\includes\ErrorHandlers\NotFoundException;
use SpiceCRM\includes\SpiceDictionary\database\DBManagerFactory;
use Throwable;

/**
 * compares what the database holds against what the dictionary defines: tables no definition builds, and
 * columns a table carries beyond the fields of the definition building it
 */
class SpiceDictionaryAnalyzer
{
    /**
     * the suffix the audit table of an audited definition carries
     */
    private const AUDIT_SUFFIX = '_audit';

    /**
     * the column types that can hold an empty string next to null
     */
    private const TEXT_COLUMN_TYPES = ['char', 'varchar', 'varchar2', 'nchar', 'nvarchar', 'tinytext', 'text', 'mediumtext', 'longtext', 'ntext', 'clob'];

    /**
     * the table is built by a sysdictionary definition
     */
    public const SOURCE_DICTIONARY = 'dictionary';

    /**
     * the table is built by a vardef definition
     */
    public const SOURCE_VARDEF = 'vardef';

    /**
     * the table is the audit table of an audited definition
     */
    public const SOURCE_AUDIT = 'audit';

    /**
     * nothing is wrong with the table itself
     */
    public const FINDING_NONE = '';

    /**
     * no definition of the dictionary builds the table
     */
    public const FINDING_TABLE_NOT_IN_DICTIONARY = 'tableNotInDictionary';

    /**
     * the audit table is there although its definition is not audited
     */
    public const FINDING_AUDIT_TABLE_NOT_AUDITED = 'auditTableNotAudited';

    /**
     * the definition is audited but its audit table does not exist
     */
    public const FINDING_AUDIT_TABLE_MISSING = 'auditTableMissing';

    /**
     * lower cased table name => the claim of the definition building it, built on first access
     * @var array<string, array{source: string, definitionName: string, definitionId: string}>|null
     */
    private ?array $claimedTables = null;

    /**
     * the fields every audit table is built from, built on first access
     */
    private ?array $auditFields = null;

    /**
     * analyzes every table of the database against the definition building it and reports the audit tables an audited definition is missing
     * @return array<int, array{table: string, exists: bool, inDictionary: bool, source: string, definitionName: string, definitionId: string, finding: string, records: int|null, orphanedColumns: array, error: string}>
     */
    public function analyze(): array
    {
        $claimedTables = $this->getClaimedTables();

        $tables = DBManagerFactory::getInstance()->getTablesArray() ?: [];
        sort($tables);

        $result = [];

        foreach ($tables as $table) {
            $result[] = $this->analyzeTable($table, $claimedTables[strtolower($table)] ?? null);
        }

        return array_merge($result, $this->getMissingAuditTables($tables));
    }

    /**
     * drops the given tables, refusing every table the dictionary builds
     * @param array<int, string> $tableNames
     * @return array{dropped: array<int, string>, failed: array<int, array{table: string, message: string}>}
     */
    public function dropTables(array $tableNames): array
    {
        $result = ['dropped' => [], 'failed' => []];

        foreach ($tableNames as $tableName) {
            try {
                $result['dropped'][] = $this->dropTable($tableName);
            } catch (Throwable $exception) {
                # one refused or failing table must not keep the others from going, the caller is told
                # per table what happened to it
                $result['failed'][] = ['table' => $tableName, 'message' => $exception->getMessage()];
            }
        }

        return $result;
    }

    /**
     * drops one table, refusing every table the dictionary builds
     * @param string $tableName
     * @return string the name of the dropped table as the database spelled it
     * @throws NotFoundException
     * @throws ConflictException
     */
    public function dropTable(string $tableName): string
    {
        # the name is taken from the database rather than from the request, so that nothing but a plain
        # table name of this database can reach the driver, which interpolates it into the statement
        $table = $this->findTable($tableName);

        if ($table === null) {
            throw (new NotFoundException('table not found'))->setLookedFor(['table' => $tableName]);
        }

        # the analysis the caller acted on may be minutes old and the dictionary may have gained the
        # definition since, so what may be dropped is decided here again and not by the caller
        $finding = $this->getTableFinding($table);

        if (!in_array($finding, [self::FINDING_TABLE_NOT_IN_DICTIONARY, self::FINDING_AUDIT_TABLE_NOT_AUDITED])) {
            throw new ConflictException("table $table is built by the dictionary and must not be dropped");
        }

        DBManagerFactory::getInstance()->dropTable($table);

        return $table;
    }

    /**
     * returns the table as the database spells it, null when the database does not have it
     * @param string $tableName
     */
    private function findTable(string $tableName): ?string
    {
        foreach (DBManagerFactory::getInstance()->getTablesArray() ?: [] as $table) {
            if (strtolower($table) == strtolower($tableName)) return $table;
        }

        return null;
    }

    /**
     * returns what is wrong with one table itself, without comparing its columns
     * @param string $table
     */
    private function getTableFinding(string $table): string
    {
        if (isset($this->getClaimedTables()[strtolower($table)])) return self::FINDING_NONE;

        return $this->describeUnclaimedTable($table)['finding'];
    }

    /**
     * analyzes one table against the claim of the definition building it
     * @param string $table
     * @param array{source: string, definitionName: string, definitionId: string}|null $claim
     * @return array{table: string, exists: bool, inDictionary: bool, source: string, definitionName: string, definitionId: string, finding: string, records: int|null, orphanedColumns: array, error: string}
     */
    private function analyzeTable(string $table, ?array $claim): array
    {
        $result = [
            'table' => $table,
            'exists' => true,
            'inDictionary' => $claim !== null,
            'source' => $claim['source'] ?? '',
            'definitionName' => $claim['definitionName'] ?? '',
            'definitionId' => $claim['definitionId'] ?? '',
            'finding' => self::FINDING_NONE,
            'records' => null,
            'orphanedColumns' => [],
            'error' => '',
        ];

        # a table no definition builds is reported as a whole, there is nothing to compare its columns
        # against. what it still holds decides whether it can be dropped, so it is counted
        if (!$claim) {
            return array_merge($result, $this->describeUnclaimedTable($table), ['records' => $this->countRecords($table)]);
        }

        # one definition that fails to build must not cost the analysis of all the other tables, so the
        # failure is reported on the row it belongs to instead of ending the whole run
        try {
            $result['orphanedColumns'] = $this->getOrphanedColumns($table, $claim);
        } catch (Throwable $exception) {
            $result['error'] = $exception->getMessage();
        }

        return $result;
    }

    /**
     * tells whether a table no definition builds is the leftover audit table of a definition that is not audited
     * @param string $table
     * @return array{source: string, definitionName: string, definitionId: string, finding: string}
     */
    private function describeUnclaimedTable(string $table): array
    {
        $auditedTable = $this->getAuditedTableName($table);

        $claim = $auditedTable === null ? null : ($this->getClaimedTables()[$auditedTable] ?? null);

        # only the audit table of a definition that exists but has its audited flag off is a finding of its
        # own, an audit table whose definition is gone altogether is just another table nothing builds
        if (!$claim || $claim['source'] == self::SOURCE_AUDIT) return ['finding' => self::FINDING_TABLE_NOT_IN_DICTIONARY];

        return [
            'source' => self::SOURCE_AUDIT,
            'definitionName' => $claim['definitionName'],
            'definitionId' => $claim['definitionId'],
            'finding' => self::FINDING_AUDIT_TABLE_NOT_AUDITED,
        ];
    }

    /**
     * returns the audit tables an audited definition expects but the database does not have
     * @param array<int, string> $tables
     * @return array<int, array{table: string, exists: bool, inDictionary: bool, source: string, definitionName: string, definitionId: string, finding: string, records: int|null, orphanedColumns: array, error: string}>
     */
    private function getMissingAuditTables(array $tables): array
    {
        $existingTables = array_flip(array_map('strtolower', $tables));

        $missing = [];

        foreach ($this->getClaimedTables() as $tableName => $claim) {

            if ($claim['source'] != self::SOURCE_AUDIT || isset($existingTables[$tableName])) continue;

            $missing[] = [
                'table' => $tableName,
                'exists' => false,
                'inDictionary' => true,
                'source' => self::SOURCE_AUDIT,
                'definitionName' => $claim['definitionName'],
                'definitionId' => $claim['definitionId'],
                'finding' => self::FINDING_AUDIT_TABLE_MISSING,
                'records' => null,
                'orphanedColumns' => [],
                'error' => '',
            ];
        }

        return $missing;
    }

    /**
     * returns the lower cased name of the table an audit table audits, null if the name is not one of an audit table
     * @param string $table
     */
    private function getAuditedTableName(string $table): ?string
    {
        $table = strtolower($table);

        if (!str_ends_with($table, self::AUDIT_SUFFIX)) return null;

        return substr($table, 0, -strlen(self::AUDIT_SUFFIX));
    }

    /**
     * returns the columns of one table that no field of the definition building it covers
     * @param string $table
     * @param array{source: string, definitionName: string, definitionId: string} $claim
     * @return array<int, array{name: string, type: string, len: string, records: int|null}>
     */
    private function getOrphanedColumns(string $table, array $claim): array
    {
        $definedColumns = $this->getDefinedColumns($claim);

        $orphanedColumns = [];

        foreach (DBManagerFactory::getInstance()->get_columns($table) as $dbColumn) {

            if (isset($definedColumns[strtolower($dbColumn['name'])])) continue;

            $orphanedColumns[] = [
                'name' => $dbColumn['name'],
                'type' => (string) ($dbColumn['type'] ?? ''),
                'len' => (string) ($dbColumn['len'] ?? ''),
                'records' => $this->countFilledRecords($table, $dbColumn),
            ];
        }

        return $orphanedColumns;
    }

    /**
     * counts the records of one table, null when the count failed
     * @param string $table
     */
    private function countRecords(string $table): ?int
    {
        try {
            return (int) DBManagerFactory::getInstance()->getOne("SELECT count(*) FROM $table");
        } catch (Throwable $exception) {
            return null;
        }
    }

    /**
     * counts the records of one table that hold a value in the given column, null when the count failed
     * @param string $table
     * @param array{name: string, type?: string} $dbColumn
     */
    private function countFilledRecords(string $table, array $dbColumn): ?int
    {
        $column = $dbColumn['name'];

        try {
            return (int) DBManagerFactory::getInstance()->getOne("SELECT count(*) FROM $table WHERE " . $this->buildFilledCondition($column, $dbColumn['type'] ?? ''));
        } catch (Throwable $exception) {
            return null;
        }
    }

    /**
     * builds the condition matching the records that hold a value in the given column
     * @param string $column
     * @param string $type
     */
    private function buildFilledCondition(string $column, string $type): string
    {
        $condition = "$column IS NOT NULL";

        # oracle stores an empty string as null, so the null check already covers it there and comparing
        # against '' would instead match nothing at all, because '' is null and null compares to unknown
        if (!in_array($type, self::TEXT_COLUMN_TYPES) || DBManagerFactory::getInstance()->dbType == 'oci8') {
            return $condition;
        }

        return "$condition AND $column != ''";
    }

    /**
     * returns the table claims of all definitions, keyed by the lower cased table name
     * @return array<string, array{source: string, definitionName: string, definitionId: string}>
     */
    private function getClaimedTables(): array
    {
        if ($this->claimedTables !== null) return $this->claimedTables;

        $this->claimedTables = [];

        $this->claimDictionaryDefinitionTables();
        $this->claimVardefDefinitionTables();

        return $this->claimedTables;
    }

    /**
     * claims the tables of all active sysdictionary definitions
     * @return void
     */
    private function claimDictionaryDefinitionTables(): void
    {
        foreach (SpiceDictionaryDefinitions::getInstance()->getDefinitions('a') as $definition) {

            # a template has no table of its own, it is merged into the definitions referencing it
            if ($definition['sysdictionary_type'] == 'template' || empty($definition['tablename'])) continue;

            $this->claim($definition['tablename'], self::SOURCE_DICTIONARY, $definition['name'], $definition['id']);

            if ($definition['audited'] == 1) {
                $this->claim($definition['tablename'] . self::AUDIT_SUFFIX, self::SOURCE_AUDIT, $definition['name'], $definition['id']);
            }
        }
    }

    /**
     * claims the tables of all vardef definitions
     * @return void
     */
    private function claimVardefDefinitionTables(): void
    {
        foreach (SpiceDictionaryHandler::getInstance()->dictionary as $vardefName => $vardefDefinition) {

            if (empty($vardefDefinition['table'])) continue;

            $this->claim($vardefDefinition['table'], self::SOURCE_VARDEF, $vardefName, '');

            if (!empty($vardefDefinition['audited'])) {
                $this->claim($vardefDefinition['table'] . self::AUDIT_SUFFIX, self::SOURCE_AUDIT, $vardefName, '');
            }
        }
    }

    /**
     * records one table as claimed, leaving an existing claim in place
     * @param string $tableName
     * @param string $source
     * @param string $definitionName
     * @param string $definitionId
     * @return void
     */
    private function claim(string $tableName, string $source, string $definitionName, string $definitionId): void
    {
        $key = strtolower($tableName);

        # the same table can be reached through a sysdictionary definition and a vardef of the same name,
        # the first claim wins so that the definition the repair actually builds the table from is reported
        if (isset($this->claimedTables[$key])) return;

        $this->claimedTables[$key] = ['source' => $source, 'definitionName' => $definitionName, 'definitionId' => $definitionId];
    }

    /**
     * returns the column names the claiming definition covers, keyed by the lower cased name
     *
     * the dictionary fields are built the way the repair builds them, so that a column counts as covered
     * exactly when the repair maintains it. building them the other way round would merge the link fields
     * of the relationships in last, where a link named after a real column - Account has a link "employees"
     * next to the "employees" column of the company template - replaces that column with a non-db field
     * and makes the column look like nothing defines it
     *
     * @param array{source: string, definitionName: string, definitionId: string} $claim
     * @return array<string, bool>
     */
    private function getDefinedColumns(array $claim): array
    {
        $fields = match ($claim['source']) {
            self::SOURCE_DICTIONARY => (new SpiceDictionaryDefinition($claim['definitionId']))->buildDictionaryFields(false, true)->fields,
            self::SOURCE_VARDEF => SpiceDictionaryHandler::getInstance()->dictionary[$claim['definitionName']]['fields'] ?? [],
            self::SOURCE_AUDIT => $this->getAuditFields(),
            default => [],
        };

        $columns = [];

        foreach ($fields as $field) {
            $field = (array) $field;

            if (empty($field['name']) || ($field['source'] ?? '') == 'non-db') continue;

            $columns[strtolower($field['name'])] = true;
        }

        return $columns;
    }

    /**
     * returns the fields of the audit definition, which every audit table is built from
     * @return array
     */
    private function getAuditFields(): array
    {
        if ($this->auditFields !== null) return $this->auditFields;

        $auditDefinitionId = SpiceDictionaryDefinitions::getInstance()->getIdByName('audit');

        $this->auditFields = !$auditDefinitionId ? [] : (new SpiceDictionaryDefinition($auditDefinitionId))->buildDictionaryFields(false)->fields;

        return $this->auditFields;
    }
}
