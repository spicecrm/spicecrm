<?php
/*********************************************************************************
 * SugarCRM Community Edition is a customer relationship management program developed by
 * SugarCRM, Inc. Copyright (C) 2004-2013 SugarCRM Inc.
 *
 * This program is free software; you can redistribute it and/or modify it under
 * the terms of the GNU Affero General Public License version 3 as published by the
 * Free Software Foundation with the addition of the following permission added
 * to Section 15 as permitted in Section 7(a): FOR ANY PART OF THE COVERED WORK
 * IN WHICH THE COPYRIGHT IS OWNED BY SUGARCRM, SUGARCRM DISCLAIMS THE WARRANTY
 * OF NON INFRINGEMENT OF THIRD PARTY RIGHTS.
 *
 * This program is distributed in the hope that it will be useful, but WITHOUT
 * ANY WARRANTY; without even the implied warranty of MERCHANTABILITY or FITNESS
 * FOR A PARTICULAR PURPOSE.  See the GNU Affero General Public License for more
 * details.
 *
 * You should have received a copy of the GNU Affero General Public License along with
 * this program; if not, see http://www.gnu.org/licenses or write to the Free
 * Software Foundation, Inc., 51 Franklin Street, Fifth Floor, Boston, MA
 * 02110-1301 USA.
 *
 * You can contact SugarCRM, Inc. headquarters at 10050 North Wolfe Road,
 * SW2-130, Cupertino, CA 95014, USA. or at email address contact@sugarcrm.com.
 *
 * The interactive user interfaces in modified source and object code versions
 * of this program must display Appropriate Legal Notices, as required under
 * Section 5 of the GNU Affero General Public License version 3.
 *
 * In accordance with Section 7(b) of the GNU Affero General Public License version 3,
 * these Appropriate Legal Notices must retain the display of the "Powered by
 * SugarCRM" logo. If the display of the logo is not reasonably feasible for
 * technical reasons, the Appropriate Legal Notices must display the words
 * "Powered by SugarCRM".
 ********************************************************************************/

namespace SpiceCRM\includes\SpiceDictionary\database;

use Exception;
use SpiceCRM\includes\authentication\AuthenticationController;
use SpiceCRM\includes\ErrorHandlers\DatabaseException;
use SpiceCRM\includes\Logger\LoggerManager;
use SpiceCRM\includes\resource\ResourceManager;
use SpiceCRM\includes\SpiceBeans\SpiceBean;
use SpiceCRM\includes\SpiceDictionary\SpiceDictionary;
use SpiceCRM\includes\SpiceDictionary\SpiceDictionaryIndexes;
use SpiceCRM\includes\SugarObjects\SpiceConfig;
use SpiceCRM\includes\TimeDate;
use SpiceCRM\includes\utils\SpiceUtils;

/*********************************************************************************
 * Description: This file handles the Data base functionality for the application.
 * It acts as the DB abstraction layer for the application. It depends on helper classes
 * which generate the necessary SQL. This sql is then passed to PEAR DB classes.
 * The helper class is chosen in DBManagerFactory, which is driven by 'db_type' in 'dbconfig' under config.php.
 *
 * All the functions in this class will work with any bean which implements the meta interface.
 * The passed bean is passed to helper class which uses these functions to generate correct sql.
 *
 * The meta interface has the following functions:
 * getTableName()                Returns table name of the object.
 * getFieldDefinitions()            Returns a collection of field definitions in order.
 * getFieldDefintion(name)        Return field definition for the field.
 * getFieldValue(name)            Returns the value of the field identified by name.
 *                            If the field is not set, the function will return boolean FALSE.
 * getPrimaryFieldDefinition()    Returns the field definition for primary key
 *
 * The field definition is an array with the following keys:
 *
 * name        This represents name of the field. This is a required field.
 * type        This represents type of the field. This is a required field and valid values are:
 *           �   int
 *           �   long
 *           �   varchar
 *           �   text
 *           �   date
 *           �   datetime
 *           �   double
 *           �   float
 *           �   uint
 *           �   ulong
 *           �   time
 *           �   short
 *           �   enum
 * length    This is used only when the type is varchar and denotes the length of the string.
 *           The max value is 255.
 * enumvals  This is a list of valid values for an enum separated by "|".
 *           It is used only if the type is �enum�;
 * required  This field dictates whether it is a required value.
 *           The default value is �FALSE�.
 * isPrimary This field identifies the primary key of the table.
 *           If none of the fields have this flag set to �TRUE�,
 *           the first field definition is assume to be the primary key.
 *           Default value for this field is �FALSE�.
 * default   This field sets the default value for the field definition.
 *
 *
 * Portions created by SugarCRM are Copyright (C) SugarCRM, Inc.
 * All Rights Reserved.
 * Contributor(s): ______________________________________..
 ********************************************************************************/

/**
 * Base database driver implementation
 * @api
 */
abstract class DBManager
{
    /**
     * Name of database
     * @var resource
     */
    public $database = null;

    /**
     * Indicates whether we should die when we get an error from the DB
     */
    protected $dieOnError = false;

    /**
     * Indicates whether we should html encode the results from a query by default
     */
    protected $encode = true;

    /**
     * Records the execution time of the last query
     */
    protected $query_time = 0;

    /**
     * Last error message from the DB backend
     */
    protected $last_error = false;

    /**
     * Registry of available result sets
     */
    protected $lastResult;

    /**
     * Current query count
     */
    private static $queryCount = 0;

    /**
     * Query threshold limit
     */
    private static $queryLimit = 0;

    /**
     * Array of prepared statements and their correspoding parsed tokens
     */
    protected $preparedTokens = [];


    /**
     * Table descriptions
     * @var array
     */
    protected static $table_descriptions = [];

    /**
     * Index descriptions
     * @var array
     */
    protected static $index_descriptions = [];

    /**
     * Maximum length of identifiers
     * @abstract
     * @var array
     */
    protected $maxNameLengths = [
        'table' => 64,
        'column' => 64,
        'index' => 64,
        'alias' => 64
    ];

    /**
     * DB driver priority
     * Higher priority drivers override lower priority ones
     * @var int
     */
    public $priority = 0;

    /**
     * Driver name label, for install
     * @absrtact
     * @var string
     */
    public $label = '';

    /**
     * Type names map
     * @abstract
     * @var array
     */
    protected $type_map = [];

    /**
     * Type classification into:
     * - int
     * - bool
     * - float
     * - date
     * @abstract
     * @var array
     */
    protected $type_class = [
        'int' => 'int',
        'double' => 'float',
        'float' => 'float',
        'uint' => 'int',
        'ulong' => 'bigint',
        'long' => 'bigint',
        'short' => 'int',
        'date' => 'date',
        'datetime' => 'date',
        'datetimecombo' => 'date',
        'time' => 'time',
        'bool' => 'bool',
        'tinyint' => 'int',
        'currency' => 'float',
        'decimal' => 'float',
        'decimal2' => 'float',
        'enum' => 'enum'
    ];

    /**
     * Capabilities this DB supports. Supported list:
     * affected_rows    Can report query affected rows for UPDATE/DELETE
     *                    implement getAffectedRowCount()
     * select_rows        Can report row count for SELECT
     *                    implement getRowCount()
     * case_sensitive    Supports case-sensitive text columns
     * fulltext            Supports fulltext search indexes
     * inline_keys        Supports defining keys together with the table
     * auto_increment_sequence Autoincrement support implemented as sequence
     * limit_subquery   Supports LIMIT clauses in subqueries
     * create_user        Can create users for Sugar
     * create_db        Can create databases
     * collation        Supports setting collations
     * disable_keys     Supports temporarily disabling keys (for upgrades, etc.)
     *
     * @abstract
     * Special cases:
     * fix:expandDatabase - needs expandDatabase fix, see expandDatabase.php
     * TODO: verify if we need these cases
     */
    protected $capabilities = [];

    /**
     * Database options
     * @var array
     */
    protected $options = [];

    /**
     * a handler to the logger
     * @var
     */
    public $log;

    /**
     * set to false to disable logging of queries
     * in case of syslog this might lead to recurisve statements
     *
     * @var bool
     */
    public $enablelog = true;

    /**
     * holds the current db config
     * @var array
     */
    public $dbConfig = [];

    /**
     * holds the latest sql error
     * @var
     */
    public $lastsql;

    /**
     * holds the count of references
     * @var int
     */
    public $references = 0;

    /**
     * holds the index of the instance
     * @var 
     */
    public $count_id;

    /**
     * holds the connectOptions of the database connection
     * @var
     */
    public $connectOptions = [];

    /**
     * holds a DBManager instance of itself
     * Not sure waht it is vor. Might a relic from the past
     * @var
     */
    public $helper;

    /**
     * default collation of the manager - overridden by the concrete managers of databases that do not use MySQL collations
     */
    public const DEFAULT_COLLATION = "utf8mb4_unicode_ci";

    /**
     * default character set of the manager - overridden by the concrete managers of databases that do not use MySQL charset names
     */
    public const DEFAULT_CHARSET = "utf8mb4";


    /**
     * Create DB Driver
     */
    public function __construct(array $config)
    {

        $this->helper = $this; // compatibility
        $this->log = LoggerManager::getLogger();
        $this->dbConfig = $config;
    }

    /**
     * Wrapper for those trying to access the private and protected class members directly
     * @param string $p var name
     * @return mixed
     */
    public function __get($p)
    {
        LoggerManager::getLogger()->deprecated('Call to DBManager::$' . $p . ' is deprecated');
        return $this->$p;
    }

    /**
     * Returns the current database handle
     * @return resource
     */
    public function getDatabase()
    {
        $this->checkConnection();
        return $this->database;
    }

    /**
     * Returns this instance's DBHelper
     * Actually now returns $this
     * @return DBManager
     * @deprecated
     */
    public function getHelper()
    {
        return $this;
    }

    /**
     * returns database stats
     * to be if supported implemented in the DB driver
     *
     * @return array
     */
    public function getStats()
    {
        $dbSize = 0;
        $dbCount = 0;
        $statsArray = [];

        return ['size' => $dbSize, 'count' => $dbCount, 'tables' => $statsArray];
    }

    /**
     * returns key facts about the database server the manager is connected to
     * to be if supported implemented in the DB driver
     *
     * @return array{engine: string, version: string, name: string, host: string, charset: string}
     */
    public function getDetails(): array
    {
        return [
            'engine' => $this->dbName ?? '',
            'version' => '',
            'name' => $this->connectOptions['db_name'] ?? '',
            'host' => $this->connectOptions['db_host_name'] ?? '',
            'charset' => ''
        ];
    }

    /**
     * Checks for error happening in the database
     *
     * @param string $msg message to prepend to the error message
     * @param bool $dieOnError true if we want to die immediately on error
     * @return bool True if there was an error
     */
    public function checkError($msg = '', $dieOnError = false)
    {

        if (empty($this->database)) {
            $this->registerError($msg, "Database Is Not Connected", $dieOnError);
            return true;
        }

        $dberror = $this->lastDbError();
        if ($dberror === false) {
            $this->last_error = false;
            return false;
        }
        $this->registerError($msg, $dberror, $dieOnError);
        return true;
    }

    /**
     * Register database error
     * If die-on-error flag is set, logs the message and dies,
     * otherwise sets last_error to the message
     * @param string $userMessage Message from function user
     * @param string $message Message from SQL driver
     * @param bool $dieOnError
     * @throws DatabaseException
     */
    protected function registerError($userMessage, $message, $dieOnError = false)
    {
        if (!empty($message)) {
            if (!empty($userMessage)) {
                $message = "$userMessage: $message";
            }
            if (empty($message)) {
                $message = "Database error";
            }

            # log before the throw - a thrown error would otherwise never reach the log at all
            LoggerManager::getLogger()->fatal('sqlerror',$message);

            if ($dieOnError || $this->dieOnError) {
                throw new DatabaseException($message);
            } else {
                $this->last_error = $message;
            }
        }
    }

    /**
     * Return DB error message for the last query executed
     * @return string Last error message
     */
    public function lastError()
    {
        return $this->last_error;
    }

    /**
     * This method is called by every method that runs a query.
     * If slow query dumping is turned on and the query time is beyond
     * the time limit, we will log the query. This function may do
     * additional reporting or log in a different area in the future.
     *
     * @param string $query query to log
     * @return boolean true if the query was logged, false otherwise
     */
    protected function dump_slow_queries($query)
    {

        $slow_query_time_msec = isset(SpiceConfig::getInstance()->config['slow_query_time_msec']) ? SpiceConfig::getInstance()->config['slow_query_time_msec'] : 5000;


        if ($slow_query_time_msec < ($this->query_time * 1000)) {
            // Then log both the query and the query time
            LoggerManager::getLogger()->slowsql('', ['Query Execution Time' => $this->query_time, "Query" => $query]);
            return true;
        }

        return false;
    }

    /**
     * Returns the time the last query took to execute
     *
     * @return int
     */
    public function getQueryTime()
    {
        return $this->query_time;
    }

    /**
     * Checks the current connection; if it is not connected then reconnect
     */
    public function checkConnection()
    {
        $this->last_error = '';
        if (!isset($this->database))
            $this->connect();
    }

    /**
     * Sets the dieOnError value
     *
     * @param bool $value
     */
    public function setDieOnError($value)
    {
        $this->dieOnError = $value;
    }

    /**
     * Implements a generic insert for any bean.
     *
     * @param SpiceBean $bean SpiceBean instance
     * @return bool query result
     *
     */
    public function insert(SpiceBean $bean)
    {
        $sql = $this->insertSQL($bean);
        $tablename = $bean->getTableName();
        $msg = "Error inserting into table: $tablename:";
        return $this->query($sql, true, $msg);
    }

    /**
     * custom function, to generically insert records into db, no warranty
     * it uses insertParams
     *
     * @param string $table the table name
     * @param array $data key/value pairs
     * @param bool $execute boolean execute the query on true, return the query on false
     * @return mixed query result | false
     * @throws Exception
     */
    public function insertQuery($table, array $data, $execute = true)
    {
        $def = SpiceDictionary::getInstance()->getDefsByTableName($table);

        if (!$def) {
            $this->last_error = "Dictionary was not found for table $table";
            return false;
        }

        return $this->insertParams($table, $def['fields'], $data, null, $execute);
    }

    /**
     * custom function, to update an existing record in db, no warranty
     *
     * @param string $table the table name
     * @param array $pks key/value pairs of primary/unique keys
     * @param array $data key/values of fields to update
     * @return bool query result
     * @throws Exception
     */
    /**
     * quote a column or table name so a reserved word can be used safely
     * @param string $name
     */
    public function quoteIdentifier(string $name): string
    {
        # ansi double quotes, mysql overrides this with backticks
        return '"' . str_replace('"', '""', $name) . '"';
    }

    public function updateQuery($table, array $pks, array $data, $execute = true)
    {
        $def = SpiceDictionary::getInstance()->getDefsByTableName($table);

        if (!$def) {
            $this->last_error = "Dictionary was not found for table $table";
            return false;
        }

        $data = $this->prepareData($data, $def['fields']);

        foreach ($data as $key => $val) {
            if(isset($pks[$key])) continue;
            $sets[] = $this->quoteIdentifier($key) . " = $val";
        }

        foreach ($pks as $key => $val) {
            $wheres[] = $this->quoteIdentifier($key) . " = '{$this->quote($val)}'";
        }

        $query = "UPDATE $table SET " . implode(',', $sets) . " WHERE " . implode(' AND ', $wheres);

        return $execute ? $this->query($query) : $query;
    }

    /**
     * custom function, a combination of insert or update query...
     *
     * @param string $table the table name
     * @param array $pks key/value pairs of primary/unique keys
     * @param array $data key/values of fields to update
     * @return mixed query result, could be an id (if inserted) or boolean (if updated)
     */
    /**
     * @see DBManager::upsertQuery()
     */
    public function upsertQuery($table, array $pks, array $data, bool $execute = true)
    {
        if(count($pks) == 0) throw new Exception('attempting upsert without keys');

        $keyWhereClauses = [];

        foreach ($pks as $pkField => $pkValue) {
            $keyWhereClauses[] = "{$pkField} = '{$pkValue}'";
        }

        $keyWhereClause = implode(" AND ", $keyWhereClauses);

        if ($this->fetchOne("SELECT id FROM {$table} WHERE $keyWhereClause", false )) {
            return $this->updateQuery($table, $pks, $data);
        } else {
            return $this->insertQuery($table, $data, $execute);
        }
    }

    /**
     * custom function, to generically hard delete records from db according to a where close
     * @param string $table the table name
     * @param array $where key/value pairs for where clause
     * @param bool $execute
     * @return mixed bool|string
     */
    public function deleteQuery($table, $where, $execute = true)
    {
        $result = $this->deleteParams($table, $where, $execute);
        return $result;
    }

    /**
     * deletes all records from a table
     * @param $table
     * @param bool $execute
     * @return bool query result | false
     */
    public function deleteAll($table, $execute = true)
    {
        if ($execute) {
            return $this->query("DELETE FROM " . $table);
        } else {
            return false;
        }
    }


    /**
     * Insert data into table by parameter definition
     * @param string $table Table name
     * @param array $field_defs Definitions in vardef-like format
     * @param array $data Key/value to insert
     * @param array $field_map Fields map from SpiceBean
     * @param bool $execute Execute or return query?
     * @return bool query result
     */
    public function insertParams($table, $field_defs, $data, $field_map = null, $execute = true)
    {
        $values = $this->prepareData($data, $field_defs, true);

        if (empty($values)) return $execute ? true : ''; // no columns set

        // get the entire sql
        $query = "INSERT INTO $table (" . implode(",", array_keys($values)) . ") VALUES (" . implode(",", $values) . ")";
        return $execute ? $this->query($query, true) : $query;
    }

    /**
     * prepare the data array to insert or update query
     * @param array $data
     * @param array $field_defs
     * @param bool $withDefaults
     * @return array
     */
    private function prepareData(array $data, array $field_defs, bool $withDefaults = false): array
    {
        $values = [];

        foreach ($field_defs as $fieldDef) {

            $field = $fieldDef['name'];

            # temporarily make sure to set the deleted flag to 0 if it does not have a default value.
            if ($withDefaults && $field == 'deleted' && !isset($fieldDef['default']) && $data[$field] != 1) {
                $values['deleted'] = 0;
                continue;
            }

            if ((!isset($data[$field]) && (!$withDefaults || !isset($fieldDef['default']))) || (isset($fieldDef['source']) && $fieldDef['source'] != 'db')) continue;

            $values[$field] = $this->massageValue($data[$field], $fieldDef);
        }

        return $values;
    }

    /**
     * build delete query
     * where clause is required
     * @param string $table
     * @param array|string $where
     * @param bool $execute
     * @return bool|resource|string
     */
    public function deleteParams($table, $where, $execute = true)
    {
        if (empty($where))
            return false;

        // get the entire sql
        if (is_array($where)) {
            foreach ($where as $key => $val) {
                $pks[] = "$key = '{$this->quote($val)}'";
            }
            $where = implode(' AND ', $pks);
        }
        $query = "DELETE FROM $table WHERE " . $where;

        return $execute ? $this->query($query) : $query;
    }

    /**
     * Implements a generic update for any bean
     *
     * @param SpiceBean $bean Sugarbean instance
     * @param array $where values with the keys as names of fields.
     * If we want to pass multiple values for a name, pass it as an array
     * If where is not passed, it defaults to id of table
     * @return bool query result
     *
     */
    public function update(SpiceBean $bean, array $where = [])
    {
        $sql = $this->updateSQL($bean, $where);
        $tablename = $bean->getTableName();
        $msg = "Error updating table: $tablename:";
        return $this->query($sql, true, $msg);
    }

    /**
     * Implements a generic delete for any bean identified by id
     *
     * @param SpiceBean $bean Sugarbean instance
     * @param array $where values with the keys as names of fields.
     * If we want to pass multiple values for a name, pass it as an array
     * If where is not passed, it defaults to id of table
     * @return bool query result
     */
    public function delete(SpiceBean $bean, array $where = [])
    {
        $sql = $this->deleteSQL($bean, $where);
        $tableName = $bean->getTableName();
        $msg = "Error deleting from table: " . $tableName . ":";
        return $this->query($sql, true, $msg);
    }

    /**
     * Implements a generic retrieve for any bean identified by id
     *
     * If we want to pass multiple values for a name, pass it as an array
     * If where is not passed, it defaults to id of table
     *
     * @param SpiceBean $bean Sugarbean instance
     * @param array $where values with the keys as names of fields.
     * @return resource result from the query
     */
    public function retrieve(SpiceBean $bean, array $where = [])
    {
        $sql = $this->retrieveSQL($bean, $where);
        $tableName = $bean->getTableName();
        $msg = "Error retriving values from table:" . $tableName . ":";
        return $this->query($sql, true, $msg);
    }

    /**
     * Implements a generic retrieve for a collection of beans.
     *
     * These beans will be joined in the sql by the key attribute of field defs.
     * Currently, this function does support outer joins.
     *
     * @param array $beans Sugarbean instance(s)
     * @param array $cols columns to be returned with the keys as names of bean as identified by
     * get_class of bean. Values of this array is the array of fieldDefs to be returned for a bean.
     * If an empty array is passed, all columns are selected.
     * @param array $where values with the keys as names of bean as identified by get_class of bean
     * Each value at the first level is an array of values for that bean identified by name of fields.
     * If we want to pass multiple values for a name, pass it as an array
     * If where is not passed, all the rows will be returned.
     * @return resource
     */
    public function retrieveView(array $beans, array $cols = [], array $where = [])
    {
        $sql = $this->retrieveViewSQL($beans, $cols, $where);
        $msg = "Error retriving values from View Collection:";
        return $this->query($sql, true, $msg);
    }


    /**
     * Implements creation of a db table for a bean.
     *
     * NOTE: does not handle out-of-table constraints, use createConstraintSQL for that
     * @param SpiceBean $bean Sugarbean instance
     */
    public function createTable(SpiceBean $bean)
    {
        $sql = $this->createTableSQL($bean);
        $tablename = $bean->getTableName();
        $msg = "Error creating table: $tablename:";
        $this->query($sql, true, $msg);
        if (!$this->supports("inline_keys")) {
            // handle constraints and indices
            $indicesArr = $this->createConstraintSql($bean);
            if (count($indicesArr) > 0)
                foreach ($indicesArr as $indexSql)
                    $this->query($indexSql, true, $msg);
        }
    }

    /**
     * returns SQL to create constraints or indices
     *
     * @param SpiceBean $bean SpiceBean instance
     * @return array list of SQL statements
     */
    protected function createConstraintSql(SpiceBean $bean)
    {
        return $this->getConstraintSql($bean->getIndices(), $bean->getTableName());
    }

    /**
     * Implements creation of a db table
     *
     * @param string $tablename
     * @param array $fieldDefs Field definitions, in vardef format
     * @param array $indices Index definitions, in vardef format
     * @param string $engine Engine parameter, used for MySQL engine so far
     * @return bool success value
     * @todo: refactor engine param to be more generic
     */
    public function createTableParams($tablename, $fieldDefs, $indices, $engine = null)
    {
        if (!empty($fieldDefs)) {
            $sql = $this->createTableSQLParams($tablename, $fieldDefs, $indices, $engine);
            $res = true;
            if ($sql) {
                $msg = "Error creating table: $tablename";
                $res = ($res and $this->query($sql, true, $msg));
            }
            if (!$this->supports("inline_keys")) {
                // handle constraints and indices
                $indicesArr = $this->getConstraintSql($indices, $tablename);
                if (count($indicesArr) > 0)
                    foreach ($indicesArr as $indexSql)
                        $res = ($res and $this->query($indexSql, true, "Error creating indexes"));
            }
            return $res;
        }
        return false;
    }

    /**
     * prepares field definitions for creating a table the same way repairTableParams prepares them for altering one, so a required field is created NOT NULL
     * @param string $tablename
     * @param array $fielddefs
     * @return array
     */
    protected function normalizeFieldDefsForCreate(string $tablename, array $fielddefs): array
    {
        foreach ($fielddefs as $key => $fielddef) {
            if (!is_array($fielddef) || empty($fielddef['name']) || empty($fielddef['type'])) continue;
            if (isset($fielddef['source']) && $fielddef['source'] != 'db') continue;

            $this->massageFieldDef($fielddef, $tablename);

            if ($this->isNullable($fielddef)) {
                $fielddef['required'] = 'false';
            }

            $fielddefs[$key] = $fielddef;
        }

        return $fielddefs;
    }

    /**
     * Implements repair of a db table for a bean.
     *
     * @param SpiceBean $bean SpiceBean instance
     * @param bool $execute true if we want the action to take place, false if we just want the sql returned
     * @return string SQL statement or empty string, depending upon $execute
     */
    public function repairTable(SpiceBean $bean, $execute = true)
    {
        $indices = $bean->getIndices();
        $fielddefs = $bean->getFieldDefinitions();
        $tablename = $bean->getTableName();

        //Clean the indexes to prevent duplicate definitions
        $new_index = [];
        foreach ($indices as $ind_def) {
            $new_index[$ind_def['name']] = $ind_def;
        }
        //jc: added this for beans that do not actually have a table, namely
        //ForecastOpportunities
        if ($tablename == 'does_not_exist' || $tablename == '')
            return '';

        return $this->repairTableParams($tablename, $fielddefs, $new_index, $execute);
    }

    /**
     * Implements repair of a db audit table for a bean.
     * CR1000085 Repair Audit Fields.Introduced in SpiceCRM 2018.11.001
     * @param SpiceBean $bean SpiceBean instance
     * @param bool $execute true if we want the action to take place, false if we just want the sql returned
     * @return string SQL statement or empty string, depending upon $execute
     */
    public function repairAuditTable($tablename, $fielddefs, $indices, $execute)
    {
        //Clean the indexes to prevent duplicate definitions
        $new_index = [];
        foreach ($indices as $ind_def) {
            $new_index[$ind_def['name']] = $ind_def;
        }
        //jc: added this for beans that do not actually have a table, namely
        //ForecastOpportunities
        if ($tablename == 'does_not_exist' || $tablename == '')
            return '';

        return $this->repairTableParams($tablename, $fielddefs, $new_index, $execute);
    }

    /**
     * Can this field be null?
     * Auto-increment and ID fields can not be null
     * @param array $vardef
     * @return bool
     */
    protected function isNullable($vardef)
    {

        if (isset($vardef['isnull']) && (strtolower($vardef['isnull']) == 'false' || $vardef['isnull'] === false)
            || $vardef['required'] === 'true') {
            /* required + is_null=false => not null */
            return false;
        }
        if (empty($vardef['auto_increment']) && (empty($vardef['type']) || $vardef['type'] != 'id')
            && (empty($vardef['dbType']) || $vardef['dbType'] != 'id')
            && (empty($vardef['name']) || ($vardef['name'] != 'id' && $vardef['name'] != 'deleted'))
        ) {
            return true;
        }
        return false;
    }


    /**
     * Builds the SQL commands that repair a table structure
     *
     * @param string $tablename
     * @param array $fielddefs Field definitions, in vardef format
     * @param array $indices Index definitions, in vardef format
     * @param bool $execute optional, true if we want the queries executed instead of returned
     * @param string $engine optional, MySQL engine
     * @return string
     * @todo: refactor engine param to be more generic
     */
    public function repairTableParams($tablename, $fielddefs, $indices, $execute = true, $engine = null, $commented = false)
    {
        //jc: had a bug when running the repair if the tablename is blank the repair will
        //fail when it tries to create a repair table
        if ($tablename == '' || empty($fielddefs) || $tablename == 'audit' || $tablename == 'audit_template')
            return '';

        //if the table does not exist create it and we are done
        if($commented) $sql = "/* Table : $tablename */\n";
        if (!$this->tableExists($tablename)) {
            $fielddefs = $this->normalizeFieldDefsForCreate($tablename, $fielddefs);
            $createtablesql = $this->createTableSQLParams($tablename, $fielddefs, $indices, $engine);
            if ($execute && $createtablesql) {
                $this->createTableParams($tablename, $fielddefs, $indices, $engine);
            }

            if($commented) $sql .= "/* MISSING TABLE: {$tablename} */\n";
            $sql .= $createtablesql . ";\n";
            return $sql;
        }

        $compareFieldDefs = $this->get_columns($tablename);
        $compareIndices = $this->get_indices($tablename);

        $take_action = false;

        // do column comparisons
        if($commented) $sql .= "/*COLUMNS*/\n";
        foreach ($fielddefs as $name => $value) {
            if (isset($value['source']) && $value['source'] != 'db')
                continue;

            // Bug #42406. Skipping breaked vardef without type or name
            if (isset($value['name']) == false || $value['name'] == false) {
                if($commented) $sql .= "/* NAME IS MISSING IN VARDEF $tablename::$name */\n";
                continue;
            } else if (isset($value['type']) == false || $value['type'] == false) {
                if($commented) $sql .= "/* TYPE IS MISSING IN VARDEF $tablename::$name */\n";
                continue;
            }

            $name = strtolower($value['name']);
            // add or fix the field defs per what the DB is expected to give us back
            $this->massageFieldDef($value, $tablename);

            $ignorerequired = false;

            //Do not track requiredness in the DB, auto_increment, ID,
            // and deleted fields are always required in the DB, so don't force those
            if ($this->isNullable($value)) {
                $value['required'] = 'false';
            }
            //Should match the conditions in DBManager::oneColumnSQLRep for DB required fields, type='id' fields will sometimes

            //come into this function as 'type' = 'char', 'dbType' = 'id' without required set in $value. Assume they are correct and leave them alone.
            else if (($name == 'id' || $value['type'] == 'id' || (isset($value['dbType']) && $value['dbType'] == 'id'))
                && (!isset($value['required']) && isset($compareFieldDefs[$name]['required']))) {
                $value['required'] = $compareFieldDefs[$name]['required'];
            }

            if (!isset($compareFieldDefs[$name])) {
                // ok we need this field lets create it
                if($commented) $sql .= "/*MISSING IN DATABASE - $name -  ROW*/\n";
                $sql .= $this->addColumnSQL($tablename, $value) . ";\n";
                if ($execute)
                    $this->addColumn($tablename, $value);
                $take_action = true;
            } elseif (!$this->compareVarDefs($compareFieldDefs[$name], $value)) {
                //fields are different lets alter it
                if($commented) {
                    $sql .= "/*MISMATCH WITH DATABASE - $name -  ROW ";
                    foreach ($compareFieldDefs[$name] as $rKey => $rValue) {
                        $sql .= "[$rKey] => '$rValue'  ";
                    }
                    $sql .= "*/\n";
                    $sql .= "/* VARDEF - $name -  ROW";
                    foreach ($value as $rKey => $rValue) {
                        $sql .= "[$rKey] => '$rValue'  ";
                    }
                    $sql .= "*/\n";
                }
                //jc: oracle will complain if you try to execute a statement that sets a column to (not) null
                //when it is already (not) null
                if (isset($value['isnull']) && isset($compareFieldDefs[$name]['isnull']) &&
                    $value['isnull'] === $compareFieldDefs[$name]['isnull']) {
                    unset($value['required']);
                    $ignorerequired = true;
                }

                //dwheeler: Once a column has been defined as null, we cannot try to force it back to !null
                if ((isset($value['required']) && ($value['required'] === true || $value['required'] == 'true' || $value['required'] === 1))
                    && (empty($compareFieldDefs[$name]['required']) || $compareFieldDefs[$name]['required'] != 'true')) {
                    $ignorerequired = true;
                }

                $altersql = $this->alterColumnSQL($tablename, $value, $ignorerequired);
                if (is_array($altersql)) {
                    $altersql = join("\n", $altersql);
                }
                $sql .= $altersql . ";\n";
                if ($execute) {
                    $this->alterColumn($tablename, $value, $ignorerequired);
                }
                $take_action = true;
            }
        }

        // do index comparisons
        if($commented) $sql .= "/* INDEXES */\n";
        $correctedIndexs = [];

        $compareIndices_case_insensitive = [];

        // do indices comparisons case-insensitive
        foreach ($compareIndices as $k => $value) {
            $value['name'] = strtolower($value['name']);
            $compareIndices_case_insensitive[strtolower($k)] = $value;
        }
        $compareIndices = $compareIndices_case_insensitive;
        unset($compareIndices_case_insensitive);

        foreach ($indices as $value) {
            if (isset($value['source']) && $value['source'] != 'db')
                continue;

            // ensure the index has fields
            if(count($value['fields']) == 0) continue;

            $validDBName = $this->getValidDBName($value['name'], false, 'index', true);
            if (isset($compareIndices[$validDBName])) {
                $value['name'] = $validDBName;
            }
            $name = strtolower($value['name']);

            //Don't attempt to fix the same index twice in one pass;
            if (isset($correctedIndexs[$name]))
                continue;

            //database helpers do not know how to handle full text indices
            if ($value['type'] == 'fulltext')
                continue;

            if (in_array($value['type'], ['alternate_key']))
                $value['type'] = 'index';

            if (!in_array($name, array_keys($compareIndices))) {

                # if a primary key with different name is already defined, do nothing
                if (isset($value['type']) && $value['type'] == 'primary' && array_filter($compareIndices, fn($i) => $i['type'] == 'primary'))
                    continue;

                if($commented) $sql .= "/*MISSING INDEX IN DATABASE - $name -{$value['type']}  ROW */\n";
                $sql .= $this->addIndexes($tablename, [$value], $execute) . "\n";

                $take_action = true;
                $correctedIndexs[$name] = true;

            } elseif (!$this->compareVarDefs($compareIndices[$name], $value)) {

                //don't bother checking primary nothing we can do about them
                if (isset($value['type']) && $value['type'] == 'primary')
                    continue;

                // fields are different lets alter it
                if($commented) {
                    $sql .= "/*INDEX MISMATCH WITH DATABASE - $name -  ROW ";
                    foreach ($compareIndices[$name] as $n1 => $t1) {
                        $sql .= "<$n1>";
                        if ($n1 == 'fields')
                            foreach ($t1 as $rKey => $rValue)
                                $sql .= "[$rKey] => '$rValue'  ";
                        else
                            $sql .= " $t1 ";
                    }
                    $sql .= "*/\n";
                    $sql .= "/* VARDEF - $name -  ROW";
                    foreach ($value as $n1 => $t1) {
                        $sql .= "<$n1>";
                        if ($n1 == 'fields')
                            foreach ($t1 as $rKey => $rValue)
                                $sql .= "[$rKey] => '$rValue'  ";
                        else
                            $sql .= " $t1 ";
                    }
                    $sql .= "*/\n";
                }
                $sql .= $this->modifyIndexes($tablename, [$value], $execute) . ";\n";
                $take_action = true;
                $correctedIndexs[$name] = true;
            }
        }

        return ($take_action === true) ? $sql : '';
    }

    /**
     * Compares two vardefs
     *
     * @param array $fielddef1 This is from the database
     * @param array $fielddef2 This is from the vardef
     * @param bool $ignoreName Ignore name-only differences?
     * @return bool   true if they match, false if they don't
     */
    public function compareVarDefs($fielddef1, $fielddef2, $ignoreName = false)
    {
        # todo refactor

        # if the db field has no default value but the field dictionary definition consider the comparison unequal
        if (isset($fielddef2['default']) && !isset($fielddef1['default'])) {
            return false;
        }

        foreach ($fielddef1 as $key => $value) {
            if ($key == 'comment') continue;

            if ($key == 'name' && $ignoreName)
                continue;

            # if columns property is identical continue to the next property
            if (isset($fielddef2[$key])) {
                if (!is_array($fielddef1[$key]) && !is_array($fielddef2[$key])) {
                    if (strtolower($fielddef1[$key]) == strtolower($fielddef2[$key])) {
                        continue;
                    }
                } else {
                    if (array_map('strtolower', $fielddef1[$key]) == array_map('strtolower', $fielddef2[$key])) {
                        continue;
                    }
                }
            }

            # column property is not identical continue checking

            # ignore comparing index types since it is not allowed to change index type, and it's complicated to compare foreign key with index
            if ($key == 'type' && $fielddef1['type'] == 'index') return true;

            if ($key == 'required') return !isset($fielddef2['required']);

            if ($key == 'len') {

                if (empty($fielddef2['len'])) continue;

                if (!str_contains($fielddef2['type'], 'int')) {
                    return false;
                }
            }

            // check if vardef definition might be a little different but correct
            // example: dbType = 'text' and len=4294967295 which is a longtext in mysql
            return $this->checkOnVarDefinition($fielddef1, $fielddef2);
        }

        return true;
    }

    /**
     * introduced in spicecrm 201903001
     * @param $fielddef1
     * @param $fielddef2
     * @return bool
     */
    public function checkOnVarDefinition($fielddef1, $fielddef2)
    {
        $dbtype = $fielddef1['type'];
        $fieldtype = $this->getFieldType($fielddef2);

        return ($dbtype == $fieldtype);
    }

    /**
     * Compare a field in two tables
     * @param string $name field name
     * @param string $table1
     * @param string $table2
     * @return array  array with keys 'msg','table1','table2'
     * @deprecated
     */
    public function compareFieldInTables($name, $table1, $table2)
    {
        $row1 = $this->describeField($name, $table1);
        $row2 = $this->describeField($name, $table2);
        $returnArray = [
            'table1' => $row1,
            'table2' => $row2,
            'msg' => 'error',
        ];

        $ignore_filter = ['Key' => 1];
        if ($row1) {
            if (!$row2) {
                // Exists on table1 but not table2
                $returnArray['msg'] = 'not_exists_table2';
            } else {
                if (sizeof($row1) != sizeof($row2)) {
                    $returnArray['msg'] = 'no_match';
                } else {
                    $returnArray['msg'] = 'match';
                    foreach ($row1 as $key => $value) {
                        //ignore keys when checking we will check them when we do the index check
                        if (!isset($ignore_filter[$key]) && (!isset($row2[$key]) || $row1[$key] !== $row2[$key])) {
                            $returnArray['msg'] = 'no_match';
                        }
                    }
                }
            }
        } else {
            $returnArray['msg'] = 'not_exists_table1';
        }

        return $returnArray;
    }
//
//    /**
//     * Compare an index in two different tables
//     * @deprecated
//     * @param  string $name   index name
//     * @param  string $table1
//     * @param  string $table2
//     * @return array  array with keys 'msg','table1','table2'
//     */
//    public function compareIndexInTables($name, $table1, $table2)
//    {
//        $row1 = $this->describeIndex($name, $table1);
//        $row2 = $this->describeIndex($name, $table2);
//        $returnArray = [
//            'table1' => $row1,
//            'table2' => $row2,
//            'msg'    => 'error',
//            );
//        $ignore_filter = ['Table'=>1, 'Seq_in_index'=>1,'Cardinality'=>1, 'Sub_part'=>1, 'Packed'=>1, 'Comment'=>1);
//
//        if ($row1) {
//            if (!$row2) {
//                //Exists on table1 but not table2
//                $returnArray['msg'] = 'not_exists_table2';
//            }
//            else {
//                if (sizeof($row1) != sizeof($row2)) {
//                    $returnArray['msg'] = 'no_match';
//                }
//                else {
//                    $returnArray['msg'] = 'match';
//                    foreach ($row1 as $fname => $fvalue) {
//                        if (!isset($row2[$fname])) {
//                            $returnArray['msg'] = 'no_match';
//                        }
//                        if(!isset($ignore_filter[$fname]) && $row1[$fname] != $row2[$fname]){
//                            $returnArray['msg'] = 'no_match';
//                        }
//                    }
//                }
//            }
//        } else {
//            $returnArray['msg'] = 'not_exists_table1';
//        }
//
//        return $returnArray;
//    }


    /**
     * Creates an index identified by name on the given fields.
     *
     * @param SpiceBean $bean SpiceBean instance
     * @param array $fieldDefs Field definitions, in vardef format
     * @param string $name index name
     * @param bool $unique optional, true if we want to create an unique index
     * @return bool query result
     */
    public function createIndex(SpiceBean $bean, $fieldDefs, $name, $unique = true)
    {
        $sql = $this->createIndexSQL($bean, $fieldDefs, $name, $unique);
        $tablename = $bean->getTableName();
        $msg = "Error creating index $name on table: $tablename:";
        return $this->query($sql, true, $msg);
    }

    /**
     * returns a SQL query that creates the indices as defined in metadata
     * @param array $indices Assoc array with index definitions from vardefs
     * @param string $table Focus table
     * @return array  Array of SQL queries to generate indices
     */
    public function getConstraintSql($indices, $table)
    {
        if (!$this->isFieldArray($indices))
            $indices = [$indices];

        $columns = [];

        foreach ($indices as $index) {
            if (!empty($index['db']) && $index['db'] != $this->dbType)
                continue;
            if (isset($index['source']) && $index['source'] != 'db')
                continue;

            $sql = $this->add_drop_constraint($table, $index);

            if (!empty($sql)) {
                $columns[] = $sql;
            }
        }

        return $columns;
    }

    /**
     * Adds a new indexes
     *
     * @param string $tablename
     * @param array $indexes indexes to add
     * @param bool $execute true if we want to execute the returned sql statement
     * @return string SQL statement
     */
    public function addIndexes($tablename, $indexes, $execute = true)
    {
        $alters = $this->getConstraintSql($indexes, $tablename);
        if ($execute) {
            foreach ($alters as $sql) {
                $this->query($sql, true, "Error adding index: ");
            }
        }
        if (!empty($alters)) {
            $sql = join(";\n", $alters) . ";\n";
        } else {
            $sql = '';
        }
        return $sql;
    }

    /**
     * Drops indexes
     *
     * @param string $tablename
     * @param array $indexes indexes to drop
     * @param bool $execute true if we want to execute the returned sql statement
     * @return string SQL statement
     */
    public function dropIndexes($tablename, $indexes, $execute = true)
    {
        $sqls = [];
        foreach ($indexes as $index) {
            $name = $index['name'];
            $sqls[$name] = $this->add_drop_constraint($tablename, $index, true);
        }
        if (!empty($sqls) && $execute) {
            foreach ($sqls as $name => $sql) {
                unset(self::$index_descriptions[$tablename][$name]);
                $this->query($sql);
            }
        }
        if (!empty($sqls)) {
            return join(";\n", $sqls) . ";";
        } else {
            return '';
        }
    }

    /**
     * Modifies indexes
     *
     * @param string $tablename
     * @param array $indexes indexes to modify
     * @param bool $execute true if we want to execute the returned sql statement
     * @return string SQL statement
     */
    public function modifyIndexes($tablename, $indexes, $execute = true)
    {
        return $this->dropIndexes($tablename, $indexes, $execute) . "\n" .
            $this->addIndexes($tablename, $indexes, $execute);
    }

    /**
     * Adds a column to table identified by field def.
     *
     * @param string $tablename
     * @param array $fieldDefs
     * @return bool query result
     */
    public function addColumn($tablename, $fieldDefs)
    {
        $sql = $this->addColumnSQL($tablename, $fieldDefs);
        if ($this->isFieldArray($fieldDefs)) {
            $columns = [];
            foreach ($fieldDefs as $fieldDef)
                $columns[] = $fieldDef['name'];
            $columns = implode(",", $columns);
        } else {
            $columns = $fieldDefs['name'];
        }
        $msg = "Error adding column(s) $columns on table: $tablename:";
        return $this->query($sql, true, $msg);
    }

    /**
     * Alters old column identified by oldFieldDef to new fieldDef.
     *
     * @param string $tablename
     * @param array $newFieldDef
     * @param bool $ignoreRequired optional, true if we are ignoring this being a required field
     * @return bool query result
     */
    public function alterColumn($tablename, $newFieldDef, $ignoreRequired = false)
    {
        $sql = $this->alterColumnSQL($tablename, $newFieldDef, $ignoreRequired);
        if ($this->isFieldArray($newFieldDef)) {
            $columns = [];
            foreach ($newFieldDef as $fieldDef) {
                $columns[] = $fieldDef['name'];
            }
            $columns = implode(",", $columns);
        } else {
            $columns = $newFieldDef['name'];
        }

        $msg = "Error altering column(s) $columns on table: $tablename:";
        $res = $this->query($sql, true, $msg);
        if ($res) {
            $this->getTableDescription($tablename, true); // reload table description after altering
        }
        return $res;
    }

    /**
     * Drops the table by name
     *
     * @param string $name Table name
     * @return bool query result
     */
    public function dropTable($name)
    {
        $sql = $this->dropTableNameSQL($name);
        return $this->query($sql, true, "Error dropping table $name:");
    }

    /**
     * generates the sql to rename a table
     * @param string $oldName
     * @param string $newName
     */
    public function renameTableSQL(string $oldName, string $newName): string
    {
        # mssql needs sp_rename and has to override this
        return "ALTER TABLE {$oldName} RENAME TO {$newName}";
    }

    /**
     * renames a table
     * @param string $oldName
     * @param string $newName
     */
    public function renameTable(string $oldName, string $newName)
    {
        return $this->query($this->renameTableSQL($oldName, $newName), false, "Error renaming table {$oldName} to {$newName}:");
    }

    /**
     * Deletes a column identified by fieldDef.
     *
     * @param SpiceBean $bean SpiceBean containing the field
     * @param array $fieldDefs Vardef definition of the field
     * @return bool query result
     */
    public function deleteColumn(SpiceBean $bean, $fieldDefs)
    {
        $tablename = $bean->getTableName();
        $sql = $this->dropColumnSQL($tablename, $fieldDefs);
        $msg = "Error deleting column(s) on table: $tablename:";
        return $this->query($sql, true, $msg);
    }

    /**
     * @deprecated
     * Disconnects all instances
     */
    public function disconnectAll()
    {
        DBManagerFactory::disconnectAll();
    }

    /**
     * This function sets the query threshold limit
     *
     * @param int $limit value of query threshold limit
     */
    public static function setQueryLimit($limit)
    {
        //reset the queryCount
        self::$queryCount = 0;
        self::$queryLimit = $limit;
    }

    /**
     * Returns the static queryCount value
     *
     * @return int value of the queryCount static variable
     */
    public static function getQueryCount()
    {
        return self::$queryCount;
    }


    /**
     * Resets the queryCount value to 0
     *
     */
    public static function resetQueryCount()
    {
        self::$queryCount = 0;
    }

    /**
     * This function increments the global $sql_queries variable
     */
    public function countQuery()
    {
        if (self::$queryLimit != 0 && ++self::$queryCount > self::$queryLimit
            && (empty(AuthenticationController::getInstance()->getCurrentUser()) || !SpiceUtils::isAdmin(AuthenticationController::getInstance()->getCurrentUser()))) {
            $resourceManager = ResourceManager::getInstance();
            $resourceManager->notifyObservers('ERR_QUERY_LIMIT');
        }
    }

    /**
     * Pre-process string for quoting
     * @param string $string
     * @return string
     * @internal
     */
	protected function quoteInternal($string): string
	{
        if (!is_string($string)) {

            if(is_null($string)) return '';

            if(is_object($string) || is_array($string)) $string = json_encode($string);
        }

		return $string;
	}

    /**
     * Return string properly quoted with ''
     * @param string $string
     * @return string
     */
    public function quoted($string)
    {
        return "'" . $this->quote($string) . "'";
    }

    /**
     * Quote value according to type
     * Numerics aren't quoted
     * Dates are converted and quoted
     * Rest is just quoted
     * @param string $type
     * @param string $value
     * @return string Quoted value
     */
    public function quoteType($type, $value)
    {
        if ($type == 'date') {
            return $this->convert($this->quoted($value), "date");
        }
        if ($type == 'time') {
            return $this->convert($this->quoted($value), "time");
        }
        if (isset($this->type_class[$type]) && $this->type_class[$type] == "date") {
            return $this->convert($this->quoted($value), "datetime");
        }
        if ($this->isNumericType($type)) {
            return 0 + $value; // ensure it's numeric
        }

        return $this->quoted($value);
    }

    /**
     * Quote the strings of the passed in array
     *
     * The array must only contain strings
     *
     * @param array $array
     * @return array Quoted strings
     */
    public function arrayQuote(array &$array)
    {
        foreach ($array as &$val) {
            $val = $this->quote($val);
        }
        return $array;
    }

    /**
     * Frees out previous results
     *
     * @param resource|bool $result optional, pass if you want to free a single result instead of all results
     */
    protected function freeResult($result = false)
    {
        if ($result) {
            $this->freeDbResult($result);
        }
        if ($this->lastResult) {
            $this->freeDbResult($this->lastResult);
            $this->lastResult = null;
        }
    }

    /**
     * @abstract
     * Check if query has LIMIT clause
     * Relevant for now only for Mysql
     * @param string $sql
     * @return bool
     */
    protected function hasLimit($sql)
    {
        return false;
    }

    /**
     * Runs a query and returns a single row containing single value
     *
     * @param string $sql SQL Statement to execute
     * @param bool $dieOnError True if we want to call die if the query returns errors
     * @param string $msg Message to log if error occurs
     * @return array    single value from the query
     */
    public function getOne($sql, $dieOnError = false, $msg = '')
    {
        if (!$this->hasLimit($sql)) {
            $queryresult = $this->limitQuery($sql, 0, 1, $dieOnError, $msg);
        } else {
            // support old code that passes LIMIT to sql
            // works only for mysql, so do not rely on this
            $queryresult = $this->query($sql, $dieOnError, $msg);
        }
        $this->checkError($msg . ' Get One Failed:' . $sql, $dieOnError);
        if (!$queryresult) return false;
        $row = $this->fetchByAssoc($queryresult);
        if (!empty($row)) {
            return array_shift($row);
        }
        return false;
    }

    /**
     * Runs a query and returns a single row
     *
     * @param string $sql SQL Statement to execute
     * @param bool $dieOnError True if we want to call die if the query returns errors
     * @param string $msg Message to log if error occurs
     * @param bool $suppress Message to log if error occurs
     * @return array    single row from the query
     */
    public function fetchOne($sql, $dieOnError = false, $msg = '', $suppress = false)
    {
        $this->checkConnection();
        $queryresult = $this->limitQuery($sql, 0, 1, $dieOnError, $msg);
        $this->checkError($msg . ' Fetch One Failed:' . $sql, $dieOnError);

        if (!$queryresult) return false;

        $row = $this->fetchByAssoc($queryresult);
        if (!$row) return false;

        $this->freeResult($queryresult);
        return $row;
    }

    /**
     * Runs a query and returns all Rows
     *
     * @param string $sql SQL Statement to execute
     * @param bool $dieOnError True if we want to call die if the query returns errors
     * @param string $msg Message to log if error occurs
     * @param bool $suppress Message to log if error occurs
     * @param bool $idAsKey
     * @return array | false    single row from the query
     */
    public function fetchAll(string $sql, bool $dieOnError = false, string $msg = '', bool $suppress = false, bool $idAsKey = false)
    {
        $this->checkConnection();
        $queryresult = $this->query($sql, $dieOnError, $msg);
        $this->checkError($msg . ' Fetch One Failed:' . $sql, $dieOnError);

        if (!$queryresult) return false;

        // get the rows
        while($row = $this->fetchByAssoc($queryresult)){
            if ($idAsKey) {
                $rows[$row['id']] = $row;
            } else {
                $rows[] = $row;
            }
        }

        if (!$rows) return false;

        $this->freeResult($queryresult);
        return $rows;
    }

    /**
     * Runs a query and returns the limited rows as an array
     *
     * @param string $sql SQL Statement to execute
     * @param bool $dieOnError True if we want to call die if the query returns errors
     * @param string $msg Message to log if error occurs
     * @param bool $suppress Message to log if error occurs
     * @param bool $idAsKey
     * @return array | false    single row from the query
     */
    public function fetchLimit(string $sql, int $start, int $count, bool $dieOnError = false, string $msg = '', bool $suppress = false, bool $idAsKey = false)
    {
        $this->checkConnection();
        $queryresult = $this->limitQuery($sql, $start, $count, $dieOnError, $msg);
        $this->checkError($msg . ' Fetch One Failed:' . $sql, $dieOnError);

        if (!$queryresult) return false;

        // get the rows
        while($row = $this->fetchByAssoc($queryresult)){
            if ($idAsKey) {
                $rows[$row['id']] = $row;
            } else {
                $rows[] = $row;
            }
        }

        if (!$rows) return false;

        $this->freeResult($queryresult);
        return $rows;
    }

    /**
     * Returns the number of rows affected by the last query
     * @abstract
     * See also affected_rows capability, will return 0 unless the DB supports it
     * @param resource $result query result resource
     * @return int
     */
    public function getAffectedRowCount($result)
    {
        return 0;
    }

    /**
     * Returns the number of rows returned by the result
     *
     * This function can't be reliably implemented on most DB, do not use it.
     * @abstract
     * @param resource $result
     * @return int
     */
    public function getRowCount($result)
    {
        return 0;
    }

    /**
     * Get table description
     * @param string $tablename
     * @param bool $reload true means load from DB, false allows using cache
     * @return array Vardef-format table description
     *
     */
    public function getTableDescription($tablename, $reload = false)
    {
        if ($reload || empty(self::$table_descriptions[$tablename])) {
            self::$table_descriptions[$tablename] = $this->get_columns($tablename);
        }
        return self::$table_descriptions[$tablename];
    }

    /**
     * Returns the field description for a given field in table
     *
     * @param string $name
     * @param string $tablename
     * @return array
     */
    protected function describeField($name, $tablename)
    {
        $table = $this->getTableDescription($tablename);
        if (!empty($table) && isset($table[$name]))
            return $table[$name];

        $table = $this->getTableDescription($tablename, true);

        if (isset($table[$name]))
            return $table[$name];

        return [];
    }

    /**
     * Returns the index description for a given index in table
     *
     * @param string $name
     * @param string $tablename
     * @return array
     */
    protected function describeIndex($name, $tablename)
    {
        if (isset(self::$index_descriptions[$tablename]) && isset(self::$index_descriptions[$tablename]) && isset(self::$index_descriptions[$tablename][$name])) {
            return self::$index_descriptions[$tablename][$name];
        }

        self::$index_descriptions[$tablename] = $this->get_indices($tablename);

        if (isset(self::$index_descriptions[$tablename][$name])) {
            return self::$index_descriptions[$tablename][$name];
        }

        return [];
    }

    /**
     * Truncates a string to a given length
     *
     * @param string $string
     * @param int $len length to trim to
     * @return string
     *
     */
    public function truncate($string, $len)
    {
        if (is_numeric($len) && $len > 0) {
            $string = mb_substr($string, 0, (int)$len, "UTF-8");
        }
        return $string;
    }

    /**
     * Returns the database string needed for concatinating multiple database strings together
     *
     * @param string $table table name of the database fields to concat
     * @param array $fields fields in the table to concat together
     * @param string $space Separator between strings, default is single space
     * @return string
     */
    public function concat($table, array $fields, $space = ' ')
    {
        if (empty($fields)) return '';
        $elems = [];
        $space = $this->quoted($space);
        foreach ($fields as $field) {
            if (!empty($elems)) $elems[] = $space;
            $elems[] = $this->convert("$table.$field", 'IFNULL', ["''"]);
        }
        $first = array_shift($elems);
        return "LTRIM(RTRIM(" . $this->convert($first, 'CONCAT', $elems) . "))";
    }

    /**
     * Given a sql stmt attempt to parse it into the sql and the tokens. Then return the index of this prepared statement
     * Tokens can come in the following forms:
     * ? - a scalar which will be quoted
     * ! - a literal which will not be quoted
     * & - binary data to read from a file
     *
     * @param string $sql The sql to parse
     * @return int index of the prepared statement to be used with execute
     */
    public function prepareQuery($sql)
    {
        //parse out the tokens
        $tokens = preg_split('/((?<!\\\)[&?!])/', $sql, -1, PREG_SPLIT_DELIM_CAPTURE);

        //maintain a count of the actual tokens for quick reference in execute
        $count = 0;

        $sqlStr = '';
        foreach ($tokens as $key => $val) {
            switch ($val) {
                case '?' :
                case '!' :
                case '&' :
                    $count++;
                    $sqlStr .= '?';
                    break;

                default :
                    //escape any special characters
                    $tokens[$key] = preg_replace('/\\\([&?!])/', "\\1", $val);
                    $sqlStr .= $tokens[$key];
                    break;
            } // switch
        } // foreach

        $this->preparedTokens[] = ['tokens' => $tokens, 'tokenCount' => $count, 'sqlString' => $sqlStr];
        end($this->preparedTokens);
        return key($this->preparedTokens);
    }

    /**
     * Takes a prepared stmt index and the data to replace and creates the query and runs it.
     *
     * @param int $stmt The index of the prepared statement from preparedTokens
     * @param array $data The array of data to replace the tokens with.
     * @return resource result set or false on error
     */
    public function executePreparedQuery($stmt, $data = [])
    {
        if (!empty($this->preparedTokens[$stmt])) {
            if (!is_array($data)) {
                $data = [$data];
            }

            $pTokens = $this->preparedTokens[$stmt];

            //ensure that the number of data elements matches the number of replacement tokens
            //we found in prepare().
            if (count($data) != $pTokens['tokenCount']) {
                //error the data count did not match the token count
                return false;
            }

            $query = '';
            $dataIndex = 0;
            $tokens = $pTokens['tokens'];
            foreach ($tokens as $val) {
                switch ($val) {
                    case '?':
                        $query .= $this->quote($data[$dataIndex++]);
                        break;
                    case '&':
                        $filename = $data[$dataIndex++];
                        $query .= file_get_contents($filename);
                        break;
                    case '!':
                        $query .= $data[$dataIndex++];
                        break;
                    default:
                        $query .= $val;
                        break;
                }//switch
            }//foreach
            return $this->query($query);
        } else {
            return false;
        }
    }

    /**
     * Run both prepare and execute without the client having to run both individually.
     *
     * @param string $sql The sql to parse
     * @param array $data The array of data to replace the tokens with.
     * @return resource result set or false on error
     */
    public function pQuery($sql, $data = [])
    {
        $stmt = $this->prepareQuery($sql);
        return $this->executePreparedQuery($stmt, $data);
    }

    /********************** SQL FUNCTIONS ****************************/
    /**
     * Generates sql for create table statement for a bean.
     *
     * NOTE: does not handle out-of-table constraints, use createConstraintSQL for that
     * @param SpiceBean $bean SpiceBean instance
     * @return string SQL Create Table statement
     */
    public function createTableSQL(SpiceBean $bean)
    {
        $tablename = $bean->getTableName();
        $fieldDefs = $bean->getFieldDefinitions();
        $indices = $bean->getIndices();
        return $this->createTableSQLParams($tablename, $fieldDefs, $indices);
    }

    /**
     * reshuffles the fields in a table according to the sequence provided in the array of fields
     * all fields that are not in the array are ignopred and appended in the current sequence at the end of the table
     * fields that are in the array but not in the table are ignored
     *
     *
     * @param $tablename the name of the database table
     * @param $fields an array of strings with field names
     * @return true or false
     */
    # reshuffleFields() is deliberately not declared here: only a driver that can reposition a column
    # in place implements it, so callers can test for it with method_exists()

    /**
     * Generates SQL for insert statement.
     *
     * @param SpiceBean $bean SpiceBean instance
     * @return string SQL Create Table statement
     */
    public function insertSQL(SpiceBean $bean)
    {
        // get column names and values
        $sql = $this->insertParams(
            $bean->getTableName(),
            $bean->getFieldDefinitions(),
            get_object_vars($bean),
            isset($bean->field_defs) ? $bean->field_defs : null,
            false);
        return $sql;
    }

    /**
     * Generates SQL for update statement.
     *
     * @param SpiceBean $bean SpiceBean instance
     * @param array $where Optional, where conditions in an array
     * @return string SQL Create Table statement
     */
    public function updateSQL(SpiceBean $bean, array $where = [])
    {
        $columns = [];
        $fields = $bean->getFieldDefinitions();

        foreach ($this->updateColumnDecisions($bean) as $decision) {
            $columns[] = match ($decision['mode']) {
                'null' => "{$decision['column']}=NULL",
                'empty' => "{$decision['column']}=" . $this->emptyValue($decision['fieldDef']['type']),
                default => "{$decision['column']}=" . $this->massageValue($decision['value'], $decision['fieldDef']),
            };
        }

        if (sizeof($columns) == 0)
            return ""; // no columns set

        // build where clause
        $where = $this->getWhereClause($bean, $this->updateWhereArray($bean, $where));
        if (isset($fields['deleted'])) {
            $where .= " AND deleted=0";
        }

        return "UPDATE " . $bean->getTableName() . " SET " . implode(",", $columns) . "	$where";
    }

    /**
     * decides which columns an update writes and with which value, without rendering any sql
     *
     * mode says how the value has to be written: 'value' through massageValue(), 'null' as a literal NULL,
     * 'empty' through emptyValue(). a driver that binds parameters needs the decision rather than the literal
     * @param SpiceBean $bean
     * @return array entries of ['column', 'value', 'fieldDef', 'mode']
     */
    protected function updateColumnDecisions(SpiceBean $bean): array
    {
        $primaryField = $bean->getPrimaryFieldDefinition();
        $decisions = [];
        $fields = $bean->getFieldDefinitions();

        // get column names and values
        foreach ($fields as $field => $fieldDef) {
            if (isset($fieldDef['source']) && $fieldDef['source'] != 'db') continue;
            // Do not write out the id field on the update statement.
            // We are not allowed to change ids.
            if ($fieldDef['name'] == $primaryField['name']) continue;

            // If the field is an auto_increment field, then we shouldn't be setting it.  This was added
            // specially for Bugs and Cases which have a number associated with them.
            if (!empty($bean->field_defs[$field]['auto_increment'])) continue;

            //custom fields handle their save separately
            if (isset($bean->field_defs) && !empty($bean->field_defs[$field]['custom_type'])) continue;

            // no need to clear deleted since we only update not deleted records anyway
            if ($fieldDef['name'] == 'deleted' && empty($bean->deleted)) continue;

            # isset() is false for null, so assigning null to a bean field leaves that column untouched
            if(isset($bean->$field)) {
                $val = $bean->$field;
            } else {
                continue;
            }

            if (!empty($fieldDef['type']) && $fieldDef['type'] == 'bool') {
                $val = $bean->getFieldValue($field);
            }

            if (strlen($val) == 0) {
                if (isset($fieldDef['default']) && strlen($fieldDef['default']) > 0) {
                    $val = $fieldDef['default'];
                } else {
                    $val = null;
                }
            }

            if (!empty($val) && !empty($fieldDef['len']) && strlen($val) > $fieldDef['len']) {
                $val = $this->truncate($val, $fieldDef['len']);
            }

            if (!is_null($val) || !empty($fieldDef['required'])) {
                $mode = 'value';
            } elseif ($this->isNullable($fieldDef)) {
                $mode = 'null';
            } else {
                $mode = 'empty';
            }

            $decisions[] = ['column' => $fieldDef['name'], 'value' => $val, 'fieldDef' => $fieldDef, 'mode' => $mode];
        }

        return $decisions;
    }

    /**
     * This method returns a where array so that it has id entry if
     * where is not an array or is empty
     *
     * @param SpiceBean $bean SpiceBean instance
     * @param array $where Optional, where conditions in an array
     * @return array
     */
    protected function updateWhereArray(SpiceBean $bean, array $where = [])
    {
        if (count($where) == 0) {
            $fieldDef = $bean->getPrimaryFieldDefinition();
            $primaryColumn = $fieldDef['name'];

            $val = $bean->getFieldValue($fieldDef['name']);
            if ($val != FALSE) {
                $where[$primaryColumn] = $val;
            }
        }

        return $where;
    }

    /**
     * Returns a where clause without the 'where' key word
     *
     * The clause returned does not have an 'and' at the beginning and the columns
     * are joined by 'and'.
     *
     * @param string $table table name
     * @param array $whereArray Optional, where conditions in an array
     * @return string
     */
    protected function getColumnWhereClause($table, array $whereArray = [])
    {
        $where = [];
        foreach ($whereArray as $name => $val) {
            $op = "=";
            if (is_array($val)) {
                $op = "IN";
                $temp = [];
                foreach ($val as $tval) {
                    $temp[] = $this->quoted($tval);
                }
                $val = implode(",", $temp);
                $val = "($val)";
            } else {
                $val = $this->quoted($val);
            }

            $where[] = " $table.$name $op $val";
        }

        if (!empty($where))
            return implode(" AND ", $where);

        return '';
    }

    /**
     * This method returns a complete where clause built from the
     * where values specified.
     *
     * @param SpiceBean $bean SpiceBean that describes the table
     * @param array $whereArray Optional, where conditions in an array
     * @return string
     */
    protected function getWhereClause(SpiceBean $bean, array $whereArray = [])
    {
        return " WHERE " . $this->getColumnWhereClause($bean->getTableName(), $whereArray);
    }

    /**
     * Outputs a correct string for the sql statement according to value
     *
     * @param mixed $val
     * @param array $fieldDef field definition
     * @return mixed
     */
    public function massageValue($val, $fieldDef)
    {
        $type = $this->getFieldType($fieldDef);

        if (isset($this->type_class[$type])) {
            // handle some known types
            switch ($this->type_class[$type]) {
                case 'bool':
                case 'int':
                    if (!empty($fieldDef['required']) && $val == '') {
                        if (isset($fieldDef['default'])) {
                            return $fieldDef['default'];
                        }
                        return 0;
                    }
                    return intval($val);
                case 'bigint' :
                    $val = (float)$val;
                    if (!empty($fieldDef['required']) && $val == false) {
                        if (isset($fieldDef['default'])) {
                            return $fieldDef['default'];
                        }
                        return 0;
                    }
                    return $val;
                case 'float':
                    if (!empty($fieldDef['required']) && $val == '') {
                        if (isset($fieldDef['default'])) {
                            return $fieldDef['default'];
                        }
                        return 0;
                    }
                    return floatval($val);
                case 'time':
                case 'date':
                case 'datetime':
                case 'datetimecombo':
                    // empty date can't be '', so convert it to either NULL or empty date value
                    if ($val == '') {
                        if (!empty($fieldDef['required'])) {
                            if (isset($fieldDef['default'])) {
                                return $fieldDef['default'];
                            }
                            return $this->emptyValue($type);
                        }
                        return "NULL";
                    }
                    break;
            }
        }

        if (is_null($val)) {
            if (!empty($fieldDef['required'])) {
                if (isset($fieldDef['default'])) {
                    return $fieldDef['default'];
                }
                return $this->emptyValue($type);
            } else {
                return "NULL";
            }
        }
        if ($type == "datetimecombo") {
            $type = "datetime";
        }
        return $this->convert($this->quoted($val), $type);
    }

    /**
     * Massages the field defintions to fill in anything else the DB backend may add
     *
     * @param array $fieldDef
     * @param string $tablename
     * @return array
     */
    public function massageFieldDef(&$fieldDef, $tablename)
    {
        if (!isset($fieldDef['dbType'])) {
            if (isset($fieldDef['dbtype']))
                $fieldDef['dbType'] = $fieldDef['dbtype'];
            else
                $fieldDef['dbType'] = $this->getColumnType($fieldDef['type']);
        }

        # override dbType for json type, because json type is not implemented yet
        if (in_array('json', [$fieldDef['dbType'], $fieldDef['type']])) {
            $fieldDef['dbType'] = $this->getColumnType('json');
        }

        # override dbType for id set to varchar with length 36 to handle legacy varchar definitions
        if ($fieldDef['dbType'] == 'id') {
            $fieldDef['dbType'] = $this->getColumnType('id');
            $fieldDef['len'] = 36;
        }

        $type = $this->getColumnType($fieldDef['dbType']);
        $matches = [];
        // len can be a number or a string like 'max', for example, nvarchar(max)
        preg_match_all('/(\w+)(?:\(([0-9]+,?[0-9]*|\w+)\)|)/i', $type, $matches);
        if (isset($matches[1][0]))
            $fieldDef['type'] = $matches[1][0];
        if (isset($matches[2][0]) && empty($fieldDef['len']))
            $fieldDef['len'] = $matches[2][0];
        if (!empty($fieldDef['precision']) && is_numeric($fieldDef['precision']) && !strstr($fieldDef['len'], ','))
            $fieldDef['len'] .= ",{$fieldDef['precision']}";
        if (isset($fieldDef['required']) || ($fieldDef['name'] == 'id' && !isset($fieldDef['required']))) {
            $fieldDef['required'] = $fieldDef['name'] == 'id' || $fieldDef['required'] ? 'true' : 'false';
        }
    }

    /**
     * Take an SQL statement and produce a list of fields used in that select
     * @param string $selectStatement
     * @return array
     */
    public function getSelectFieldsFromQuery($selectStatement)
    {
        $selectStatement = trim($selectStatement);
        if (strtoupper(substr($selectStatement, 0, 6)) == "SELECT")
            $selectStatement = trim(substr($selectStatement, 6));

        //Due to sql functions existing in many selects, we can't use php explode
        $fields = [];
        $level = 0;
        $selectField = "";
        $strLen = strlen($selectStatement);
        for ($i = 0; $i < $strLen; $i++) {
            $char = $selectStatement[$i];

            if ($char == "," && $level == 0) {
                $field = $this->getFieldNameFromSelect(trim($selectField));
                $fields[$field] = $selectField;
                $selectField = "";
            } else if ($char == "(") {
                $level++;
                $selectField .= $char;
            } else if ($char == ")") {
                $level--;
                $selectField .= $char;


            } else {
                $selectField .= $char;
            }

        }
        $fields[$this->getFieldNameFromSelect($selectField)] = $selectField;
        return $fields;
    }

    /**
     * returns the field name used in a select
     * @param string $string SELECT query
     * @return string
     */
    protected function getFieldNameFromSelect($string)
    {
        if (strncasecmp($string, "DISTINCT ", 9) == 0) {
            $string = substr($string, 9);
        }
        if (stripos($string, " as ") !== false)
            //"as" used for an alias
            return trim(substr($string, strripos($string, " as ") + 4));
        else if (strrpos($string, " ") != 0)
            //Space used as a delimiter for an alias
            return trim(substr($string, strrpos($string, " ")));
        else if (strpos($string, ".") !== false)
            //No alias, but a table.field format was used
            return substr($string, strpos($string, ".") + 1);
        else
            //Give up and assume the whole thing is the field name
            return $string;
    }

    /**
     * Generates SQL for delete statement identified by id.
     *
     * @param SpiceBean $bean SpiceBean instance
     * @param array $where where conditions in an array
     * @return string SQL Update Statement
     */
    public function deleteSQL(SpiceBean $bean, array $where)
    {
        $where = $this->getWhereClause($bean, $this->updateWhereArray($bean, $where));
        return "UPDATE " . $bean->getTableName() . " SET deleted=1 $where";
    }

    /**
     * Generates SQL for select statement for any bean identified by id.
     *
     * @param SpiceBean $bean SpiceBean instance
     * @param array $where where conditions in an array
     * @return string SQL Select Statement
     */
    public function retrieveSQL(SpiceBean $bean, array $where)
    {
        $where = $this->getWhereClause($bean, $this->updateWhereArray($bean, $where));
        return "SELECT * FROM " . $bean->getTableName() . " $where AND deleted=0";
    }

    /**
     * This method implements a generic sql for a collection of beans.
     *
     * Currently, this function does not support outer joins.
     *
     * @param array $beans Array of values returned by get_class method as the keys and a bean as
     *      the value for that key. These beans will be joined in the sql by the key
     *      attribute of field defs.
     * @param array $cols Optional, columns to be returned with the keys as names of bean
     *      as identified by get_class of bean. Values of this array is the array of fieldDefs
     *      to be returned for a bean. If an empty array is passed, all columns are selected.
     * @param array $whereClause Optional, values with the keys as names of bean as identified
     *      by get_class of bean. Each value at the first level is an array of values for that
     *      bean identified by name of fields. If we want to pass multiple values for a name,
     *      pass it as an array. If where is not passed, all the rows will be returned.
     *
     * @return string SQL Select Statement
     */
    public function retrieveViewSQL(array $beans, array $cols = [], array $whereClause = [])
    {
        $relations = []; // stores relations between tables as they are discovered
        $where = $select = [];
        foreach ($beans as $beanID => $bean) {
            $tableName = $bean->getTableName();
            $beanTables[$beanID] = $tableName;

            $table = $beanID;
            $tables[$table] = $tableName;
            $aliases[$tableName][] = $table;

            // build part of select for this table
            if (is_array($cols[$beanID]))
                foreach ($cols[$beanID] as $def) $select[] = $table . "." . $def['name'];

            // build part of where clause
            if (is_array($whereClause[$beanID])) {
                $where[] = $this->getColumnWhereClause($table, $whereClause[$beanID]);
            }
            // initialize so that it can be used properly in form clause generation
            $table_used_in_from[$table] = false;

            $indices = $bean->getIndices();
            foreach ($indices as $index) {
                if ($index['type'] == 'foreign') {
                    $relationship[$table][] = ['foreignTable' => $index['foreignTable']
                        , 'foreignColumn' => $index['foreignField']
                        , 'localColumn' => $index['fields']
                    ];
                }
            }
            $where[] = " $table.deleted = 0";
        }

        // join these clauses
        $select = !empty($select) ? implode(",", $select) : "*";
        $where = implode(" AND ", $where);

        // generate the from clause. Use relations array to generate outer joins
        // all the rest of the tables will be used as a simple from
        // relations table define relations between table1 and table2 through column on table 1
        // table2 is assumed to joining through primary key called id
        $separator = "";
        $from = '';
        $table_used_in_from = [];
        foreach ($relations as $table1 => $rightsidearray) {
            if ($table_used_in_from[$table1]) continue; // table has been joined

            $from .= $separator . " " . $table1;
            $table_used_in_from[$table1] = true;
            foreach ($rightsidearray as $tablearray) {
                $table2 = $tablearray['foreignTable']; // get foreign table
                $tableAlias = $aliases[$table2]; // get a list of aliases for this table
                foreach ($tableAlias as $table2) {
                    //choose first alias that does not match
                    // we are doing this because of self joins.
                    // in case of self joins, the same table will have many aliases.
                    if ($table2 != $table1) break;
                }

                $col = $tablearray['foreingColumn'];
                $name = $tablearray['localColumn'];
                $from .= " LEFT JOIN $table on ($table1.$name = $table2.$col)";
                $table_used_in_from[$table2] = true;
            }
            $separator = ",";
        }

        return "SELECT $select FROM $from WHERE $where";
    }

    /**
     * Generates SQL for create index statement for a bean.
     *
     * @param SpiceBean $bean SpiceBean instance
     * @param array $fields fields used in the index
     * @param string $name index name
     * @param bool $unique Optional, set to true if this is an unique index
     * @return string SQL Select Statement
     */
    public function createIndexSQL(SpiceBean $bean, array $fields, $name, $unique = true)
    {
        $unique = ($unique) ? "unique" : "";
        $tablename = $bean->getTableName();
        $columns = [];
        // get column names
        foreach ($fields as $fieldDef)
            $columns[] = $fieldDef['name'];

        if (empty($columns))
            return "";

        $columns = implode(",", $columns);

        return "CREATE $unique INDEX $name ON $tablename ($columns)";
    }

    /**
     * Returns the type of the variable in the field
     *
     * @param array $fieldDef Vardef-format field def
     * @return string
     */
    public function getFieldType($fieldDef)
    {
        // get the type for db type. if that is not set,
        // get it from type. This is done so that
        // we do not have change a lot of existing code
        // and add dbtype where type is being used for some special
        // purposes like referring to foreign table etc.
        if (!empty($fieldDef['dbType']))
            # get only the field type and omit the length for later type comparison
            return preg_replace('/\(.+\)/', '', $fieldDef['dbType']);
        if (!empty($fieldDef['dbtype']))
            # get only the field type and omit the length for later type comparison
            return preg_replace('/\(.+\)/', '', $fieldDef['dbtype']);
        if (!empty($fieldDef['type']))
            return $fieldDef['type'];
        if (!empty($fieldDef['Type']))
            return $fieldDef['Type'];
        if (!empty($fieldDef['data_type']))
            return $fieldDef['data_type'];

        return null;
    }

    /**
     * retrieves the different components from the passed column type as it is used in the type mapping and vardefs
     * type format: <baseType>[(<len>[,<scale>])]
     * @param string $type Column type
     * @return array|bool array containing the different components of the passed in type or false in case the type contains illegal characters
     */
    public function getTypeParts($type)
    {
        if (preg_match("#(?P<type>\w+)\s*(?P<arg>\((?P<len>\w+)\s*(,\s*(?P<scale>\d+))*\))*#", $type, $matches)) {
            $return = [];  // Not returning matches array as such as we don't want to expose the regex make up on the interface
            $return['baseType'] = $matches['type'];
            if (isset($matches['arg'])) {
                $return['arg'] = $matches['arg'];
            }
            if (isset($matches['len'])) {
                $return['len'] = $matches['len'];
            }
            if (isset($matches['scale'])) {
                $return['scale'] = $matches['scale'];
            }
            return $return;
        } else {
            return false;
        }
    }

    /**
     * Returns the defintion for a single column
     *
     * @param array $fieldDef Vardef-format field def
     * @param bool $ignoreRequired Optional, true if we should ignore this being a required field
     * @param string $table Optional, table name
     * @param bool $return_as_array Optional, true if we should return the result as an array instead of sql
     * @return string or array if $return_as_array is true
     */
    protected function oneColumnSQLRep($fieldDef, $ignoreRequired = false, $table = '', $return_as_array = false)
    {
        $name = $fieldDef['name'];
        $type = $this->getFieldType($fieldDef);
        $colType = $this->getColumnType($type);

        if ($parts = $this->getTypeParts($colType)) {
            $colBaseType = $parts['baseType'];
            $defLen = isset($parts['len']) ? $parts['len'] : '255'; // Use the mappings length (precision) as default if it exists
        }

        if (!empty($fieldDef['len'])) {
            if (in_array($colBaseType, ['nvarchar', 'nchar', 'varchar', 'varchar2', 'char',
                'clob', 'blob', 'text'])) {
                $colType = "$colBaseType(${fieldDef['len']})";
            } elseif (($colBaseType == 'decimal' || $colBaseType == 'float')) {
                if (!empty($fieldDef['precision']) && is_numeric($fieldDef['precision']))
                    if (strpos($fieldDef['len'], ',') === false) {
                        $colType = $colBaseType . "(" . $fieldDef['len'] . "," . $fieldDef['precision'] . ")";
                    } else {
                        $colType = $colBaseType . "(" . $fieldDef['len'] . ")";
                    }
                else
                    $colType = $colBaseType . "(" . $fieldDef['len'] . ")";
            }
        } else {
            if (in_array($colBaseType, ['nvarchar', 'nchar', 'varchar', 'varchar2', 'char'])) {
                $colType = "$colBaseType($defLen)";
            }
        }

        $default = '';

        // Bug #52610 We should have ability don't add DEFAULT part to query for boolean fields
        if (!empty($fieldDef['no_default'])) {
            // nothing to do
        } elseif (isset($fieldDef['default']) && strlen($fieldDef['default']) > 0) {
            $default = " DEFAULT " . $this->quoted($fieldDef['default']);
        } elseif (!isset($default) && $type == 'bool') {
            $default = " DEFAULT 0 ";
        }

        $auto_increment = '';
        if (!empty($fieldDef['auto_increment']) && $fieldDef['auto_increment'])
            $auto_increment = $this->setAutoIncrement($table, $fieldDef['name']);

        $required = 'NULL';  // MySQL defaults to NULL, SQL Server defaults to NOT NULL -- must specify
        //Starting in 6.0, only ID and auto_increment fields will be NOT NULL in the DB.

        if ((empty($fieldDef['isnull']) || strtolower($fieldDef['isnull']) == 'false') &&
            (!empty($auto_increment) || ($fieldDef['type'] == 'id' && !empty($fieldDef['required'])))) {
            $required = "NOT NULL";
        }
        // If the field is marked both required & isnull=>false - alwqys make it not null
        // Use this to ensure primary key fields never defined as null
        if (isset($fieldDef['isnull']) && (strtolower($fieldDef['isnull']) == 'false' || $fieldDef['isnull'] === false)
            && !empty($fieldDef['required'])) {
            $required = "NOT NULL";
        }

        if ($fieldDef['required'] === 'true') {
            $required = "NOT NULL";
        }

        if ($ignoreRequired)
            $required = "";

        if ($return_as_array) {
            return [
                'name' => $name,
                'colType' => $colType,
                'colBaseType' => $colBaseType,  // Adding base type for easier processing in derived classes
                'default' => $default,
                'required' => $required,
                'auto_increment' => $auto_increment,
                'full' => "$name $colType $default $required $auto_increment",
            ];
        } else {
            return "$name $colType $default $required $auto_increment";
        }
    }

    /**
     * Returns SQL defintions for all columns in a table
     *
     * @param array $fieldDefs Vardef-format field def
     * @param bool $ignoreRequired Optional, true if we should ignor this being a required field
     * @param string $tablename Optional, table name
     * @return string SQL column definitions
     */
    protected function columnSQLRep($fieldDefs, $ignoreRequired = false, $tablename)
    {
        $columns = [];

        if ($this->isFieldArray($fieldDefs)) {
            foreach ($fieldDefs as $fieldDef) {
                if (!isset($fieldDef['source']) || $fieldDef['source'] == 'db') {
                    $columns[] = $this->oneColumnSQLRep($fieldDef, false, $tablename);
                }
            }
            $columns = implode(",", $columns);
        } else {
            $columns = $this->oneColumnSQLRep($fieldDefs, $ignoreRequired, $tablename);
        }

        return $columns;
    }

    /**
     * Returns the next value for an auto increment
     * @abstract
     * @param string $table Table name
     * @param string $field_name Field name
     * @return string
     */
    public function getAutoIncrement($table, $field_name)
    {
        return "";
    }

    /**
     * Returns the sql for the next value in a sequence
     * @abstract
     * @param string $table Table name
     * @param string $field_name Field name
     * @return string
     */
    public function getAutoIncrementSQL($table, $field_name)
    {
        return "";
    }

    /**
     * Either creates an auto increment through queries or returns sql for auto increment
     * that can be appended to the end of column defination (mysql)
     * @abstract
     * @param string $table Table name
     * @param string $field_name Field name
     * @return string
     */
    protected function setAutoIncrement($table, $field_name)
    {
        $this->deleteAutoIncrement($table, $field_name);
        return "";
    }

    /**
     * Sets the next auto-increment value of a column to a specific value.
     * @abstract
     * @param string $table Table name
     * @param string $field_name Field name
     * @param int $start_value Starting autoincrement value
     * @return string
     *
     */
    public function setAutoIncrementStart($table, $field_name, $start_value)
    {
        return "";
    }

    /**
     * Deletes an auto increment
     * @abstract
     * @param string $table tablename
     * @param string $field_name
     */
    public function deleteAutoIncrement($table, $field_name)
    {
        return;
    }

    /**
     * This method generates sql for adding a column to table identified by field def.
     *
     * @param string $tablename
     * @param array $fieldDefs
     * @return string SQL statement
     */
    public function addColumnSQL($tablename, $fieldDefs)
    {
        return $this->changeColumnSQL($tablename, $fieldDefs, 'add');
    }

    /**
     * This method genrates sql for altering old column identified by oldFieldDef to new fieldDef.
     *
     * @param string $tablename
     * @param array $newFieldDefs
     * @param bool $ignorerequired Optional, true if we should ignor this being a required field
     * @return string|array SQL statement(s)
     */
    public function alterColumnSQL($tablename, $newFieldDefs, $ignorerequired = false)
    {
        return $this->changeColumnSQL($tablename, $newFieldDefs, 'modify', $ignorerequired);
    }

    /**
     * Generates SQL for dropping a table.
     *
     * @param string $name table name
     * @return string SQL statement
     */
    public function dropTableNameSQL($name)
    {
        return "DROP TABLE " . $name;
    }

    /**
     * Generates SQL for truncating a table.
     * @param string $name table name
     * @return string
     */
    public function truncateTableSQL($name)
    {
        return "TRUNCATE $name";
    }

    /**
     * @param $tablename
     * @param bool $execute
     * @return string
     */
    public function truncateQuery($tablename, $execute = true)
    {
        $query = $this->truncateTableSQL($tablename);
        return $execute ? $this->query($query, true) : $query;
    }

    /**
     * This method generates sql that deletes a column identified by fieldDef.
     *
     * @param SpiceBean $bean Sugarbean instance
     * @param array $fieldDefs
     * @return string SQL statement
     */
    public function deleteColumnSQL(SpiceBean $bean, $fieldDefs)
    {
        return $this->dropColumnSQL($bean->getTableName(), $fieldDefs);
    }

    /**
     * This method generates sql that drops a column identified by fieldDef.
     * Designed to work like the other addColumnSQL() and alterColumnSQL() functions
     *
     * @param string $tablename
     * @param array $fieldDefs
     * @return string SQL statement
     */
    public function dropColumnSQL($tablename, $fieldDefs)
    {
        return $this->changeColumnSQL($tablename, $fieldDefs, 'drop');
    }

    /**
     * Return a version of $proposed that can be used as a column name in any of our supported databases
     * Practically this means no longer than 25 characters as the smallest identifier length for our supported DBs is 30 chars for Oracle plus we add on at least four characters in some places (for indicies for example)
     * @param string|array $name Proposed name for the column
     * @param bool|string $ensureUnique Ensure the name is unique
     * @param string $type Name type (table, column)
     * @param bool $force Force new name
     * @return string|array Valid column name trimmed to right length and with invalid characters removed
     */
    public function getValidDBName($name, $ensureUnique = false, $type = 'column', $force = false)
    {
        if (is_array($name)) {
            $result = [];
            foreach ($name as $field) {
                $result[] = $this->getValidDBName($field, $ensureUnique, $type);
            }
            return $result;
        } else {
            if (strchr($name, ".")) {
                // this is a compound name with dots, handle separately
                $parts = explode(".", $name);
                if (count($parts) > 2) {
                    // some weird name, cut to table.name
                    array_splice($parts, 0, count($parts) - 2);
                }
                $parts = $this->getValidDBName($parts, $ensureUnique, $type, $force);
                return join(".", $parts);
            }
            // first strip any invalid characters - all but word chars (which is alphanumeric and _)
            $result = preg_replace('/[^\w]+/i', '', $name);
//			$len = strlen( $name ) ;
//			$maxLen = empty($this->maxNameLengths[$type]) ? $this->maxNameLengths[$type]['column'] : $this->maxNameLengths[$type];
//			if ($len <= $maxLen && !$force) {
//				return strtolower($name);
//			}
//			if ($ensureUnique) {
//				$md5str = md5($name);
//				$tail = substr ( $name, -11) ;
//				$temp = substr($md5str , strlen($md5str)-4 );
//				$result = substr( $name, 0, 10) . $temp . $tail ;
//			} else {
//				$result = substr( $name, 0, 11) . substr( $name, 11 - $maxLen);
//			}

            return strtolower($result);
        }
    }

    /**
     * Returns the valid type for a column given the type in fieldDef
     *
     * @param string $type field type
     * @return string valid type for the given field
     */
    public function getColumnType($type)
    {
        return isset($this->type_map[$type]) ? $this->type_map[$type] : $type;
    }

    /**
     * Checks to see if passed array is truely an array of defitions
     *
     * Such an array may have type as a key but it will point to an array
     * for a true array of definitions an to a col type for a definition only
     *
     * @param mixed $defArray
     * @return bool
     */
    public function isFieldArray($defArray)
    {
        if (!is_array($defArray))
            return false;

        if (isset($defArray['type'])) {
            // type key exists. May be an array of defs or a simple definition
            return is_array($defArray['type']); // type is not an array => definition else array
        }

        // type does not exist. Must be array of definitions
        return true;
    }

    /**
     * returns true if the type can be mapped to a valid column type
     *
     * @param string $type
     * @return bool
     */
    protected function validColumnType($type)
    {
        $type = $this->getColumnType($type);
        return !empty($type);
    }

    /**
     * Generate query for audit table
     * @param SpiceBean $bean SpiceBean that was changed
     * @param array $changes List of changes, contains 'before' and 'after'
     * @return string  Audit table INSERT query
     */
    protected function auditSQL(SpiceBean $bean, $changes)
    {
        $current_user = AuthenticationController::getInstance()->getCurrentUser();
        $sql = "INSERT INTO " . $bean->get_audit_table_name();
        //get field defs for the audit table.
        // require('metadata/audit_templateMetaData.php');
        $fieldDefs = SpiceDictionary::getInstance()->buildFieldsByDictionaryName('audit');

        $values = [];
        $values['id'] = $this->massageValue(SpiceUtils::createGuid(), $fieldDefs['id']);
        // $values['transactionid']= LoggerManager::getLogger()->getTransactionId();
        $values['parent_id'] = $this->massageValue($bean->id, $fieldDefs['parent_id']);
        $values['transaction_id'] = $this->massageValue(LoggerManager::getLogger()->getTransactionId(), $fieldDefs['transaction_id']);
        $values['field_name'] = $this->massageValue($changes['field_name'], $fieldDefs['field_name']);
        $values['data_type'] = $this->massageValue($changes['data_type'], $fieldDefs['data_type']);
        # a value changed from or to empty comes in as null, strlen() no longer takes null
        if (in_array($changes['data_type'], ['text', 'longtext', 'json']) or strlen((string) $changes['before']) > 255 ) {
            $values['before_value_text'] = $this->massageValue($changes['before'], $fieldDefs['before_value_text']);
        } else {
            $values['before_value_string'] = $this->massageValue($changes['before'], $fieldDefs['before_value_string']);
        }
        if (in_array($changes['data_type'], ['text', 'longtext', 'json']) or strlen((string) $changes['after']) > 255 ) {
            $values['after_value_text'] = $this->massageValue($changes['after'], $fieldDefs['after_value_text']);
        } else {
            $values['after_value_string'] = $this->massageValue($changes['after'], $fieldDefs['after_value_string']);
        }
        $values['date_created'] = $this->massageValue(TimeDate::getInstance()->nowDb(), $fieldDefs['date_created']);
        $values['created_by'] = $this->massageValue($current_user->id, $fieldDefs['created_by']);

        $sql .= "(" . implode(",", array_keys($values)) . ") ";
        $sql .= "VALUES(" . implode(",", $values) . ")";
        return $sql;
    }

    /**
     * Saves changes to module's audit table
     *
     * @param SpiceBean $bean Sugarbean instance that was changed
     * @param array $changes List of changes, contains 'before' and 'after'
     * @return bool query result
     *
     */
    public function save_audit_records(SpiceBean $bean, $changes)
    {
        return $this->query($this->auditSQL($bean, $changes));
    }

    /**
     * Finds fields whose value has changed.
     * The before and after values are stored in the bean.
     * Uses $bean->fetched_row && $bean->fetched_rel_row to compare
     *
     * @param SpiceBean $bean SpiceBean instance that was changed
     * @param array|null $field_filter Array of filter names to be inspected (NULL means all fields)
     * @return array
     */
    public function getDataChanges(SpiceBean &$bean, ?array $field_filter = null): array
    {
        $changed_values = [];

        $fetched_row = [];
        if (is_array($bean->fetched_row)) {
            $fetched_row = array_merge($bean->fetched_row, $bean->fetched_rel_row);
        }

        if ($fetched_row) {

            $field_defs = $bean->field_defs;

            if (is_array($field_filter)) {
                $field_defs = array_intersect_key($field_defs, array_flip($field_filter));
            }

            // remove fields which do not present in fetched row
            $field_defs = array_intersect_key($field_defs, $fetched_row);

            // remove fields which do not exist as bean property
            $field_defs = array_intersect_key($field_defs, (array)$bean);

            foreach ($field_defs as $field => $properties) {
                $before_value = $fetched_row[$field];
                $after_value = $bean->$field;

                if (isset($properties['dbType'])) {
                    $field_type = $properties['dbType'];

                } else if (isset($properties['dbtype'])) {
                    $field_type = $properties['dbtype'];

                } else {
                    $field_type = $properties['type'];
                }

                //Because of bug #25078(sqlserver haven't 'date' type, trim extra "00:00:00" when insert into *_cstm table).
                // so when we read the audit datetime field from sqlserver, we have to replace the extra "00:00:00" again.
                if (!empty($field_type) && $field_type == 'date') {
                    $before_value = $this->fromConvert($before_value, $field_type);
                }
                //if the type and values match, do nothing.
                if (!($this->_emptyValue($before_value, $field_type) && $this->_emptyValue($after_value, $field_type))) {
                    $change = false;
                    # an empty column comes in as null, trim() no longer takes null
                    if (trim((string) $before_value) !== trim((string) $after_value)) {
                        // Bug #42475: Don't directly compare numeric values, instead do the subtract and see if the comparison comes out to be "close enough", it is necessary for floating point numbers.
                        // Manual merge of fix 95727f2eed44852f1b6bce9a9eccbe065fe6249f from DBHelper
                        // This fix also fixes Bug #44624 in a more generic way and therefore eliminates the need for fix 0a55125b281c4bee87eb347709af462715f33d2d in DBHelper
                        if ($this->isNumericType($field_type)) {

                            $after_value = intval($after_value);
                            $before_value = intval($before_value);

                            $numerator = abs(2 * ($before_value - $after_value));
                            $denominator = abs($before_value + $after_value);
                            // detect whether to use absolute or relative error. use absolute if denominator is zero to avoid division by zero
                            $error = ($denominator == 0) ? $numerator : $numerator / $denominator;
                            if ($error >= 0.0000000001) {    // Smaller than 10E-10
                                $change = true;
                            }
                        } else if ($this->isBooleanType($field_type)) {
                            if ($this->_getBooleanValue($before_value) != $this->_getBooleanValue($after_value)) {
                                $change = true;
                            }
                        } else {
                            $change = true;
                        }
                        if ($change) {
                            $changed_values[$field] = ['field_name' => $field,
                                'data_type' => $field_type,
                                'before' => $before_value,
                                'after' => $after_value];
                        }
                    }
                }
            }
        }
        return $changed_values;
    }

    /**
     * introduced 2019-06-19
     * get data first value set on create to log to audit table
     * same logic as for getDataChanges but checking firstlog property on bean
     * and using fieldDefs since no fetched_row available on create
     * This function is called in SpiceBean::save()
     * @param SpiceBean $bean
     * @return array
     */
    public function getDataAuditedFirstLog(SpiceBean &$bean)
    {
        $changed_values = [];
        $audit_fields = $bean->getAuditedFirstLogEnabledFieldDefinitions();

        $fieldDefs = $bean->getFieldDefinitions();

        if ($fieldDefs && is_array($audit_fields) and count($audit_fields) > 0) {
            foreach ($audit_fields as $field => $properties) {
                if (array_key_exists($field, $fieldDefs)) {
                    //$before_value = $fieldDefs[$field]['default'];
                    $before_value = null;
                    $after_value = $bean->$field;

                    if (isset($properties['dbType'])) {
                        $field_type = $properties['dbType'];

                    } else if (isset($properties['dbtype'])) {
                        $field_type = $properties['dbtype'];

                    } else {
                        $field_type = $properties['type'];
                    }

                    //Because of bug #25078(sqlserver haven't 'date' type, trim extra "00:00:00" when insert into *_cstm table).
                    // so when we read the audit datetime field from sqlserver, we have to replace the extra "00:00:00" again.
                    if (!empty($field_type) && $field_type == 'date') {
                        $before_value = $this->fromConvert($before_value, $field_type);
                    }
                    //if the type and values match, do nothing.
                    if (!($this->_emptyValue($before_value, $field_type) && $this->_emptyValue($after_value, $field_type))) {
                        # an empty column comes in as null, trim() no longer takes null
                        if (trim((string) $before_value) !== trim((string) $after_value)) {
                            // Bug #42475: Don't directly compare numeric values, instead do the subtract and see if the comparison comes out to be "close enough", it is necessary for floating point numbers.
                            // Manual merge of fix 95727f2eed44852f1b6bce9a9eccbe065fe6249f from DBHelper
                            // This fix also fixes Bug #44624 in a more generic way and therefore eliminates the need for fix 0a55125b281c4bee87eb347709af462715f33d2d in DBHelper
                            if (!($this->isNumericType($field_type) &&
                                abs(
                                    2 * ((trim($before_value) + 0) - (trim($after_value) + 0)) / ((trim($before_value) + 0) + (trim($after_value) + 0)) // Using relative difference so that it also works for other numerical types besides currencies
                                ) < 0.0000000001)) {    // Smaller than 10E-10
                                if (!($this->isBooleanType($field_type) && ($this->_getBooleanValue($before_value) == $this->_getBooleanValue($after_value)))) {
                                    $changed_values[$field] = ['field_name' => $field,
                                        'data_type' => $field_type,
                                        'before' => $before_value,
                                        'after' => $after_value];
                                }
                            }
                        }
                    }
                }
            }
        }
        return $changed_values;
    }

    /**
     * Uses the audit enabled fields array to find fields whose value has changed.
     * The before and after values are stored in the bean.
     * Uses $bean->fetched_row && $bean->fetched_rel_row to compare
     *
     * @param SpiceBean $bean Sugarbean instance that was changed
     * @return array
     */
    public function getAuditDataChanges(SpiceBean $bean)
    {
        $audit_fields = $bean->getAuditEnabledFieldDefinitions();
        return $this->getDataChanges($bean, array_keys($audit_fields));
    }

    /**
     * Setup FT indexing
     * @abstract
     */
    public function full_text_indexing_setup()
    {
        // Most DBs have nothing to setup, so provide default empty function
    }

    /**
     * Quotes a string for storing in the database
     * @param string $string
     * @return string
     * @deprecated
     * Return value will be not surrounded by quotes
     *
     */
    public function escape_quote($string)
    {
        return $this->quote($string);
    }

    /**
     * Quotes a string for storing in the database
     * @param string $string
     * @return string
     * @deprecated
     * Return value will be not surrounded by quotes
     *
     */
    public function quoteFormEmail($string)
    {
        return $this->quote($string);
    }

    /**
     * Renames an index using fields definition
     *
     * @param array $old_definition
     * @param array $new_definition
     * @param string $table_name
     * @return string SQL statement
     */
    public function renameIndexDefs($old_definition, $new_definition, $table_name)
    {
        return [$this->add_drop_constraint($table_name, $old_definition, true),
            $this->add_drop_constraint($table_name, $new_definition), false];
    }

    /**
     * Check if type is boolean
     * @param string $type
     * @return bool
     */
    public function isBooleanType($type)
    {
        return 'bool' == $type;
    }

    /**
     * Get truth value for boolean type
     * Allows 'off' to mean false, along with all 'empty' values
     * @param mixed $val
     * @return bool
     */
    protected function _getBooleanValue($val)
    {
        //need to put the === sign here otherwise true == 'non empty string'
        if (empty($val) or $val === 'off')
            return false;

        return true;
    }

    /**
     * Check if type is a number
     * @param string $type
     * @return bool
     */
    public function isNumericType($type)
    {
        if (isset($this->type_class[$type]) && ($this->type_class[$type] == 'int' || $this->type_class[$type] == 'float')) {
            return true;
        }
        return false;
    }

    /**
     * Check if the value is empty value for this type
     * @param mixed $val Value
     * @param string $type Type (one of vardef types)
     * @return bool true if the value if empty
     */
    protected function _emptyValue($val, $type)
    {
        if (empty($val))
            return true;

        if ($this->emptyValue($type) == $val) {
            return true;
        }
        switch ($type) {
            case 'decimal':
            case 'decimal2':
            case 'int':
            case 'double':
            case 'float':
            case 'uint':
            case 'ulong':
            case 'long':
            case 'short':
                return ($val == 0);
            case 'date':
                if ($val == '0000-00-00')
                    return true;
                if ($val == 'NULL')
                    return true;
                return false;
        }

        return false;
    }

    /**
     * @abstract
     * Does this type represent text (i.e., non-varchar) value?
     * @param string $type
     * @return bool
     */
    public function isTextType($type)
    {
        return false;
    }

    /**
     * Check if this DB supports certain capability
     * See $this->capabilities for the list
     * @param string $cap
     * @return bool
     */
    public function supports($cap)
    {
        return !empty($this->capabilities[$cap]);
    }

    /**
     * Create ORDER BY clause for ENUM type field
     * @param string $order_by Field name
     * @param array $values Possible enum value
     * @param string $order_dir Order direction, ASC or DESC
     * @return string
     */
    public function orderByEnum($order_by, $values, $order_dir)
    {
        $i = 0;
        $order_by_arr = [];
        foreach ($values as $key => $value) {
            if ($key == '') {
                $order_by_arr[] = "WHEN ($order_by='' OR $order_by IS NULL) THEN $i";
            } else {
                $order_by_arr[] = "WHEN $order_by=" . $this->quoted($key) . " THEN $i";
            }
            $i++;
        }
        return "CASE " . implode("\n", $order_by_arr) . " ELSE $i END $order_dir\n";
    }

    /**
     * Return representation of an empty value depending on type
     * The value is fully quoted, converted, etc.
     * @param string $type
     * @return mixed Empty value
     */
    public function emptyValue($type)
    {
        if (isset($this->type_class[$type]) && ($this->type_class[$type] == 'bool' || $this->type_class[$type] == 'int' || $this->type_class[$type] == 'float')) {
            return 0;
        }
        if (isset($this->type_class[$type]) && ($this->type_class[$type] == 'date' || $this->type_class[$type] == 'datetime' || $this->type_class[$type] == 'datetimecombo')) {
            return "NULL";
        }
        return "''";
    }

    /**
     * List of available collation settings
     * @abstract
     * @return string
     */
    public function getDefaultCollation()
    {
        return null;
    }

    /**
     * List of available collation settings
     * @abstract
     * @return array
     */
    public function getCollationList()
    {
        return null;
    }

    /**
     * Returns the number of columns in a table
     *
     * @param string $table_name
     * @return int
     */
    public function number_of_columns($table_name)
    {
        $table = $this->getTableDescription($table_name);
        return count($table);
    }

    /**
     * Return limit query based on given query
     * @param string $sql
     * @param int $start
     * @param int $count
     * @param bool $dieOnError
     * @param string $msg
     * @return resource|bool query result
     * @see DBManager::limitQuery()
     */
    public function limitQuerySql($sql, $start, $count, $dieOnError = false, $msg = '')
    {
        return $this->limitQuery($sql, $start, $count, $dieOnError, $msg, false);
    }

    /**
     * relax the strict GROUP BY mode so a statement may select columns it does not group by
     */
    public function relaxGroupByMode(): void
    {
        # no-op by default: only MySQL exposes this as a session setting. PostgreSQL always enforces full
        # GROUP BY, though it does allow selecting columns functionally dependent on a grouped primary key
    }

    /**
     * Return current time in format fit for insertion into DB (with quotes)
     * @return string
     */
    public function now()
    {
        return $this->convert($this->quoted(TimeDate::getInstance()->nowDb()), "datetime");
    }

    /**
     * Check if connecting user has certain privilege
     * @param string $privilege
     * @return bool Privilege allowed?
     */
    public function checkPrivilege($privilege)
    {
        switch ($privilege) {
            case "CREATE TABLE":
                $this->query("CREATE TABLE temp (id varchar(36))");
                break;
            case "DROP TABLE":
                $sql = $this->dropTableNameSQL("temp");
                $this->query($sql);
                break;
            case "INSERT":
                $this->query("INSERT INTO temp (id) VALUES ('abcdef0123456789abcdef0123456789abcd')");
                break;
            case "UPDATE":
                $this->query("UPDATE temp SET id = '100000000000000000000000000000000000' WHERE id = 'abcdef0123456789abcdef0123456789abcd'");
                break;
            case 'SELECT':
                return $this->getOne('SELECT id FROM temp WHERE id=\'100000000000000000000000000000000000\'', false);
            case 'DELETE':
                $this->query("DELETE FROM temp WHERE id = '100000000000000000000000000000000000'");
                break;
            case "ADD COLUMN":
                $test = ["test" => ["name" => "test", "type" => "varchar", "len" => 50]];
                $sql = $this->changeColumnSQL("temp", $test, "add");
                $this->query($sql);
                break;
            case "CHANGE COLUMN":
                $test = ["test" => ["name" => "test", "type" => "varchar", "len" => 100]];
                $sql = $this->changeColumnSQL("temp", $test, "modify");
                $this->query($sql);
                break;
            case "DROP COLUMN":
                $test = ["test" => ["name" => "test", "type" => "varchar", "len" => 100]];
                $sql = $this->changeColumnSQL("temp", $test, "drop");
                $this->query($sql);
                break;
            default:
                return false;
        }
        if ($this->checkError("Checking privileges")) {
            return false;
        }
        return true;
    }

    /**
     * Check if the query is a select query
     * @param string $query
     * @return bool  Is query SELECT?
     */
    protected function isSelect($query)
    {
        $query = trim($query);
        $select_check = strpos(strtolower($query), strtolower("SELECT"));
        //Checks to see if there is union select which is valid
        $select_check2 = strpos(strtolower($query), strtolower("(SELECT"));
        if ($select_check == 0 || $select_check2 == 0) {
            //Returning false means query is ok!
            return true;
        }
        return false;
    }

    /**
     * Parse fulltext search query with mysql syntax:
     *  terms quoted by ""
     *  + means the term must be included
     *  - means the term must be excluded
     *  * or % at the end means wildcard
     * @param string $query
     * @return array of 3 elements - query terms, mandatory terms and excluded terms
     */
    public function parseFulltextQuery($query)
    {
        /* split on space or comma, double quotes with \ for escape */
        if (strpbrk($query, " ,")) {
            // ("([^"]*?)"|[^" ,]+)((, )+)?
            // '/([^" ,]+|".*?[^\\\\]")(,|\s)\s*/'
            if (!preg_match_all('/("([^"]*?)"|[^"\s,]+)((,\s)+)?/', $query, $m)) {
                return false;
            }
            $qterms = $m[1];
        } else {
            $qterms = [$query];
        }
        $terms = $must_terms = $not_terms = [];
        foreach ($qterms as $item) {
            if ($item[0] == '"') {
                $item = trim($item, '"');
            }
            if ($item[0] == '+') {
                if (strlen($item) > 1) {
                    $must_terms[] = substr($item, 1);
                }
                continue;
            }
            if ($item[0] == '-') {
                if (strlen($item) > 1) {
                    $not_terms[] = substr($item, 1);
                }
                continue;
            }
            $terms[] = $item;
        }
        return [$terms, $must_terms, $not_terms];
    }

    // Methods to check respective queries
    protected $standardQueries = [
        'ALTER TABLE' => 'verifyAlterTable',
        'DROP TABLE' => 'verifyDropTable',
        'CREATE TABLE' => 'verifyCreateTable',
        'INSERT INTO' => 'verifyInsertInto',
        'UPDATE' => 'verifyUpdate',
        'DELETE FROM' => 'verifyDeleteFrom',
    ];


    /**
     * Extract table name from a query
     * @param string $query SQL query
     * @return string
     */
    protected function extractTableName($query)
    {
        $query = preg_replace('/[^A-Za-z0-9_\s]/', "", $query);
        $query = trim(str_replace(array_keys($this->standardQueries), '', $query));

        $firstSpc = strpos($query, " ");
        $end = ($firstSpc > 0) ? $firstSpc : strlen($query);
        $table = substr($query, 0, $end);

        return $table;
    }

    /**
     * Verify SQl statement using per-DB verification function
     * provided the function exists
     * @param string $query Query to verify
     * @param array $skipTables List of blacklisted tables that aren't checked
     * @return string
     */
    public function verifySQLStatement($query, $skipTables)
    {
        $query = trim($query);
        foreach ($this->standardQueries as $qstart => $check) {
            if (strncasecmp($qstart, $query, strlen($qstart)) == 0) {
                if (is_callable([$this, $check])) {
                    $table = $this->extractTableName($query);
                    if (!in_array($table, $skipTables)) {
                        return call_user_func([$this, $check], $table, $query);
                    } else {
                        LoggerManager::getLogger()->debug('sql', "Skipping table $table as blacklisted");
                    }
                } else {
                    LoggerManager::getLogger()->debug('sql', "No verification for $qstart on {$this->dbType}");
                }
                break;
            }
        }
        return "";
    }

    /**
     * Tests an CREATE TABLE query
     * @param string $table The table name to get DDL
     * @param string $query The query to test.
     * @return string Non-empty if error found
     */
    protected function verifyCreateTable($table, $query)
    {
        LoggerManager::getLogger()->debug('sql', 'verifying CREATE statement...');

        // rewrite DDL with _temp name
        LoggerManager::getLogger()->debug('sql', 'testing query: [' . $query . ']');
        $tempname = $table . "__uw_temp";
        $tempTableQuery = str_replace("CREATE TABLE {$table}", "CREATE TABLE $tempname", $query);

        if (strpos($tempTableQuery, '__uw_temp') === false) {
            return 'Could not use a temp table to test query!';
        }

        $this->query($tempTableQuery, false, "Preflight Failed for: {$query}");

        $error = $this->lastError(); // empty on no-errors
        if (!empty($error)) {
            return $error;
        }

        // check if table exists
        LoggerManager::getLogger()->debug('sql', 'testing for table: ' . $table);
        if (!$this->tableExists($tempname)) {
            return "Failed to create temp table!";
        }

        $this->dropTable($tempname);
        return '';
    }

    /**
     * Execute multiple queries one after another
     * @param array $sqls Queries
     * @param bool $dieOnError Die on error, passed to query()
     * @param string $msg Error message, passed to query()
     * @param bool $suppress Supress errors, passed to query()
     * @return resource|bool result set or success/failure bool
     */
    public function queryArray(array $sqls, $dieOnError = false, $msg = '', $suppress = false)
    {
        $last = true;
        foreach ($sqls as $sql) {
            if (!($last = $this->query($sql, $dieOnError, $msg, $suppress))) {
                break;
            }
        }
        return $last;
    }

    /**
     * Fetches the next row in the query result into an associative array
     *
     * @param resource $result
     * @return array|false
     */
    public function fetchByAssoc($result)
    {
        if (empty($result)) return false;

        return $this->fetchRow($result);
    }

    /**
     * Get DB driver name used for install/upgrade scripts
     * @return string
     */
    public function getScriptName()
    {
        // Usually the same name as dbType
        return $this->dbType;
    }

    /**
     * Set database options
     * Options are usually db-dependant and derive from $config['dbconfigoption']
     * @param array $options
     * @return DBManager
     */
    public function setOptions($options)
    {
        $this->options = $options;
        return $this;
    }

    /**
     * Get DB options
     * @return array
     */
    public function getOptions()
    {
        return $this->options;
    }

    /**
     * Get DB option by name, falling back to the collation and charset defaults of the concrete manager
     * @param string $option Option name
     * @return mixed Option value or null if doesn't exist
     */
    public function getOption(string $option): mixed {
        # an empty collation or charset counts as not set - the installer and the docker entrypoint both ship the keys with an empty value
        return match ($option) {
            'collation' => !empty($this->options['collation']) ? $this->options['collation'] : static::DEFAULT_COLLATION,
            'charset'   => !empty($this->options['charset']) ? $this->options['charset'] : static::DEFAULT_CHARSET,
            default     => $this->options[$option] ?? null,
        };
    }

    /**
     * Commits pending changes to the database when the driver is setup to support transactions.
     * Note that the default implementation is applicable for transaction-less or auto commit scenarios.
     * @abstract
     * @return bool true if commit succeeded, false if it failed
     */
    public function commit()
    {
        LoggerManager::getLogger()->debug('sql', "DBManager.commit() stub");
        return true;
    }

    /**
     * Rollsback pending changes to the database when the driver is setup to support transactions.
     * Note that the default implementation is applicable for transaction-less or auto commit scenarios.
     * Since rollbacks cannot be done, this implementation always returns false.
     * @abstract
     * @return bool true if rollback succeeded, false if it failed
     */
    public function rollback()
    {
        LoggerManager::getLogger()->debug('sql', "DBManager.rollback() stub");
        return false;
    }

    /**
     * Check if this DB name is valid
     *
     * @param string $name
     * @return bool
     */
    public function isDatabaseNameValid($name)
    {
        // Generic case - no slashes, no dots
        return preg_match('#[/.\\\\]#', $name) == 0;
    }

    /**
     * Check special requirements for DB installation.
     * @abstract
     * If everything is OK, return true.
     * If something's wrong, return array of error code and parameters
     * @return mixed
     */
    public function canInstall()
    {
        return true;
    }

    /**
     * @abstract
     * Code run on new database before installing
     */
    public function preInstall()
    {
    }

    /**
     * @abstract
     * Code run on new database after installing
     */
    public function postInstall()
    {
    }

    /**
     * Disable keys on the table
     * @abstract
     * @param string $tableName
     */
    public function disableKeys($tableName)
    {
    }

    /**
     * Re-enable keys on the table
     * @abstract
     * @param string $tableName
     */
    public function enableKeys($tableName)
    {
    }

    /**
     * Quote string in DB-specific manner
     * @param string $string
     * @return string
     */
    abstract public function quote($string);

    /**
     * Use when you need to convert a database string to a different value; this function does it in a
     * database-backend aware way
     * Supported conversions:
     *      today        return current date
     *      left        Take substring from the left
     *      date_format    Format date as string, supports %Y-%m-%d, %Y-%m, %Y
     *      time_format Format time as string
     *      date        Convert date string to datetime value
     *      time        Convert time string to datetime value
     *      datetime    Convert datetime string to datetime value
     *      ifnull        If var is null, use default value
     *      concat        Concatenate strings
     *      quarter        Quarter number of the date
     *      length        Length of string
     *      month        Month number of the date
     *      add_date    Add specified interval to a date
     *      add_time    Add time interval to a date
     *      text2char   Convert text field to varchar
     *
     * @param string $string database string to convert
     * @param string $type type of conversion to do
     * @param array $additional_parameters optional, additional parameters to pass to the db function
     * @return string
     */
    abstract public function convert($string, $type, array $additional_parameters = []);

    /**
     * Converts from Database data to app data
     *
     * Supported types
     * - date
     * - time
     * - datetime
     * - datetimecombo
     * - timestamp
     *
     * @param string|null $string database string to convert, null (an empty column) is returned as null
     * @param string $type type of conversion to do
     * @return string|null
     */
    abstract public function fromConvert($string, $type);

    /**
     * Parses and runs queries
     *
     * @param string $sql SQL Statement to execute
     * @param bool $dieOnError True if we want to call die if the query returns errors
     * @param string $msg Message to log if error occurs
     * @param bool $suppress Flag to suppress all error output unless in debug logging mode.
     * @param bool $keepResult Keep query result in the object?
     * @return resource|bool result set or success/failure bool
     */
    abstract public function query($sql, $dieOnError = false, $msg = '', $suppress = false, $keepResult = false);

    /**
     * just execute query
     * introduced 2018-06-06
     * @param string $sql SQL Statement to execute
     * @param bool $suppress Flag to suppress all error output unless in debug logging mode.
     */
    public function queryOnly($sql, $suppress = true)
    {
        # drivers that can skip the logging and error handling of query() override this.
        # the fallback still has to execute the statement, a driver without its own
        # implementation must not silently do nothing
        return $this->query($sql, false, '', $suppress);
    }


    /**
     * Runs a limit query: one where we specify where to start getting records and how many to get
     *
     * @param string $sql SELECT query
     * @param int $start Starting row
     * @param int $count How many rows
     * @param boolean $dieOnError True if we want to call die if the query returns errors
     * @param string $msg Message to log if error occurs
     * @param bool $execute Execute or return SQL?
     * @return resource query result
     */
    abstract function limitQuery($sql, $start, $count, $dieOnError = false, $msg = '', $execute = true);


    /**
     * Free Database result
     * @param resource $dbResult
     */
    abstract protected function freeDbResult($dbResult);

    /**
     * Rename column in the DB
     * @param string $tablename
     * @param string $column
     * @param string $newname
     */
    abstract function renameColumnSQL($tablename, $column, $newname);

    /**
     * Returns definitions of all indies for passed table.
     *
     * return will is a multi-dimensional array that
     * categorizes the index definition by types, unique, primary and index.
     * <code>
     * <?php
     * array(                                                              O
     *       'index1'=> array (
     *           'name'   => 'index1',
     *           'type'   => 'primary',
     *           'fields' => array('field1','field2')
     *           )
     *       )
     * ?>
     * </code>
     * This format is similar to how indicies are defined in vardef file.
     *
     * @param string $tablename
     * @return array
     */
    abstract public function get_indices($tablename);

    /**
     * Returns definitions of all indies for passed table.
     *
     * return will is a multi-dimensional array that
     * categorizes the index definition by types, unique, primary and index.
     * <code>
     * <?php
     * array(
     *       'field1'=> array (
     *           'name'   => 'field1',
     *           'type'   => 'varchar',
     *           'len' => '200'
     *           )
     *       )
     * ?>
     * </code>
     * This format is similar to how indicies are defined in vardef file.
     *
     * @param string $tablename
     * @return array
     * todo refactor
     */
    abstract public function get_columns($tablename);

    /**
     * drops columns from a table
     *
     * @param $tablename
     * @param array $columns
     * @return mixed
     */
    abstract public function delete_columns($tablename, array $columns = []);

    /**
     * Returns columns list for passed table.
     *
     * return will is a comma separeted list
     * id,name,description...
     *
     * @param string $tablename
     * @param string $delimiter optional Delimiter for lits item
     * @param string $fallback optional. Field list properly delimited in case something goes wrong during columns manipulation
     * @return array
     */
    abstract public function get_columns_list($tablename, $delimiter = ', ', $fallback = '*');


    /**
     * Generates alter constraint statement given a table name and vardef definition.
     *
     * Supports both adding and droping a constraint.
     *
     * @param string $table tablename
     * @param array $definition field definition
     * @param bool $drop true if we are dropping the constraint, false if we are adding it
     * @return string SQL statement
     */
    abstract public function add_drop_constraint($table, $definition, $drop = false);

    /**
     * Returns the description of fields based on the result
     *
     * @param resource $result
     * @param boolean $make_lower_case
     * @return array field array
     */
    abstract public function getFieldsArray($result, $make_lower_case = false);

    /**
     * Returns an array of tables for this database
     *
     * @return    array|false    an array of with table names, false if no tables found
     */
    abstract public function getTablesArray();

    /**
     * Return's the version of the database
     *
     * @return string
     */
    abstract public function version();

    /**
     * Checks if a table with the name $tableName exists
     * and returns true if it does or false otherwise
     *
     * @param string $tableName
     * @return bool
     */
    abstract public function tableExists($tableName);

    /**
     * Fetches the next row in the query result into an associative array
     *
     * @param resource $result
     * @return array    returns false if there are no more rows available to fetch
     */
    abstract public function fetchRow($result);

    /**
     * Connects to the database backend
     *
     * Takes in the database settings and opens a database connection based on those
     * will open either a persistent or non-persistent connection.
     * If a persistent connection is desired but not available it will defualt to non-persistent
     *
     * configOptions must include
     * db_host_name - server ip
     * db_user_name - database user name
     * db_password - database password
     *
     * @param array|null $configOptions
     * @param boolean $dieOnError
     */
    abstract public function connect(?array $configOptions = null, bool $dieOnError = false);

    /**
     * Generates sql for create table statement for a bean.
     *
     * @param string $tablename
     * @param array $fieldDefs
     * @param array $indices
     * @return string SQL Create Table statement
     */
    abstract public function createTableSQLParams($tablename, $fieldDefs, $indices);

    /**
     * Generates the SQL for changing columns
     *
     * @param string $tablename
     * @param array $fieldDefs
     * @param string $action
     * @param bool $ignoreRequired Optional, true if we should ignor this being a required field
     * @return string|array
     */
    abstract protected function changeColumnSQL($tablename, $fieldDefs, $action, $ignoreRequired = false);

    /**
     * Disconnects from the database
     *
     * Also handles any cleanup needed
     */
    abstract public function disconnect();

    /**
     * Get last database error
     * This function should return last error as reported by DB driver
     * and should return false if no error condition happened
     * @return string|false Error message or false if no error happened
     */
    abstract public function lastDbError();

    /**
     * Check if this query is valid
     * Validates only SELECT queries
     * @param string $query
     * @return bool
     */
    abstract public function validateQuery($query);

    /**
     * Check if this driver can be used
     * @return bool
     */
    abstract public function valid();

    /**
     * Check if certain database exists
     * @param string $dbname
     */
    abstract public function dbExists($dbname);

    /**
     * Get tables like expression
     * @param string $like Expression describing tables
     * @return array
     */
    abstract public function tablesLike($like);

    /**
     * Create a database
     * @param string $dbname
     */
    abstract public function createDatabase(string $dbname): void;

    /**
     * Drop a database
     * @param string $dbname
     */
    abstract public function dropDatabase($dbname);

    /**
     * Get database configuration information (DB-dependent)
     * @return array|null
     */
    abstract public function getDbInfo();

    /**
     * Check if certain DB user exists
     * @param string $username
     */
    abstract public function userExists($username);

    /**
     * Create DB user
     * @param string $database_name
     * @param string $host_name
     * @param string $user
     * @param string $password
     */
    abstract public function createDbUser($database_name, $host_name, $user, $password);

    /**
     * Check if the database supports fulltext indexing
     * Note that database driver can be capable of supporting FT (see supports('fulltext))
     * but particular instance can still have it disabled
     * @return bool
     */
    abstract public function full_text_indexing_installed();

    /**
     * Generate fulltext query from set of terms
     * @param string $field Field to search against
     * @param array $terms Search terms that may be or not be in the result
     * @param array $must_terms Search terms that have to be in the result
     * @param array $exclude_terms Search terms that have to be not in the result
     */
    abstract public function getFulltextQuery($field, $terms, $must_terms = [], $exclude_terms = []);

    /**
     * Get install configuration for this DB
     * @return array
     */
    abstract public function installConfig();

    /**
     * Returns a DB specific FROM clause which can be used to select against functions.
     * Note that depending on the database that this may also be an empty string.
     * @abstract
     * @return string
     */
    abstract public function getFromDummyTable();

    /**
     * Returns a DB specific piece of SQL which will generate GUID (UUID)
     * This string can be used in dynamic SQL to do multiple inserts with a single query.
     * I.e. generate a unique Sugar id in a sub select of an insert statement.
     * @abstract
     * @return string
     */
    abstract public function getGuidSQL();

    /**
     * @return string
     * @deprecated
     * Returns a DB specific piece of SQL which will generate a datetiem repesenting now
     * @abstract
     */
    abstract public function getNowSQL();

    /**
     * Converts the database to a different charset and collation.
     *
     * @param string $charset
     * @param string $collation
     * @return bool
     */
    abstract public function convertDBCharset(string $charset, string $collation): bool;

    /**
     * Converts a table to a different charset and collation.
     *
     * @param $tableName
     * @param $charset
     * @param $collation
     * @return bool
     */
    abstract public function convertTableCharset(string $tableName, string $charset, string $collation): bool;

    /**
     * Returns the charset and collation info for the database and its tables.
     *
     * @return array
     */
    abstract public function getDatabaseCharsetInfo(): array;
}
