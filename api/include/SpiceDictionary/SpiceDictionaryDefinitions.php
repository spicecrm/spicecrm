<?php

namespace SpiceCRM\includes\SpiceDictionary;

use SpiceCRM\modules\SystemDeploymentCRs\SystemDeploymentCR ;
use SpiceCRM\includes\ErrorHandlers\DatabaseException;
use SpiceCRM\includes\ErrorHandlers\Exception;
use SpiceCRM\includes\SpiceCache\SpiceCache;
use SpiceCRM\includes\SpiceDictionary\database\DBManagerFactory;
use Throwable;

class SpiceDictionaryDefinitions
{
    /**
     * the main table name
     */
    const table = 'sysdictionarydefinitions';

    /**
     * the custom table name
     */
    const customTable = 'syscustomdictionarydefinitions';

    /**
     * the cache object name
     */
    const cacheName = 'dictionarydefinitions';

    /**
     * the instance for the singelton
     *
     * @var SpiceDictionaryDefinitions|null
     */
    private static ?SpiceDictionaryDefinitions $instance = null;
    /**
     * @var array<string, array> dictionary definitions with id as the key, the only array that holds the definition data
     */
    protected array $dictionaryDefinitions = [];
    /**
     * @var array<string, string> definition id with the table name as the key
     */
    protected array $dictionaryDefinitionsByTable = [];
    /**
     * @var array<string, string> definition id with the definition name as the key
     */
    protected array $dictionaryDefinitionsByName = [];

    private function __clone()
    {
    }

    private function __wakeup()
    {
    }

    /**
     * @return SpiceDictionaryDefinitions
     */
    public static function getInstance(): SpiceDictionaryDefinitions
    {
        if (self::$instance === null) {
            //set instance
            self::$instance = new self;
        }
        return self::$instance;
    }

    private function __construct(bool $load = true)
    {
        if (!$load) return;

        $cached = SpiceCache::get(self::cacheName);

        if ($cached) {
            $this->dictionaryDefinitions = $cached['dictionaryDefinitions'];
            $this->buildLookups();
        } else {
            $this->reloadItems();
        }
    }

    /**
     * retrieve the definitions from the database
     * @return array
     * @throws DatabaseException
     */
    public function retrieveDefinitions(): array
    {
        $this->dictionaryDefinitions = [];
        $this->dictionaryDefinitionsByTable = [];
        $this->dictionaryDefinitionsByName = [];

        $defTables = [ 'g' => self::table, 'c' => self::customTable];

        $db = DBManagerFactory::getInstance();

        foreach ($defTables as $scope => $defTable) {
            $dictionarydefinitions = $db->query("SELECT {$defTable}.*, '$scope' as scope FROM $defTable");
            while ($def = $db->fetchByAssoc($dictionarydefinitions)) {
                $this->pushDefinitionInList($def);
            }
        }

        return $this->dictionaryDefinitions;
    }

    /**
     * write the definitions to the cache, the lookups are rebuilt from them when the cache is read
     * @return void
     */
    private function writeCache(): void
    {
        SpiceCache::set(self::cacheName, [
            'dictionaryDefinitions' => $this->dictionaryDefinitions,
        ]);
    }

    /**
     * rebuild the name and table lookups from the definitions
     * @return void
     */
    private function buildLookups(): void
    {
        $this->dictionaryDefinitionsByName = [];
        $this->dictionaryDefinitionsByTable = [];

        foreach ($this->dictionaryDefinitions as $definition) {
            $this->addToLookups($definition);
        }
    }

    /**
     * map the name and the table of a definition to its id
     * @param array $definition
     * @return void
     */
    private function addToLookups(array $definition): void
    {
        $this->dictionaryDefinitionsByName[$definition['name']] = $definition['id'];
        $this->dictionaryDefinitionsByTable[$definition['tablename']] = $definition['id'];
    }

    /**
     * remove the name and the table of a definition from the lookups as long as they still point to it
     * @param array $definition
     * @return void
     */
    private function removeFromLookups(array $definition): void
    {
        if (($this->dictionaryDefinitionsByName[$definition['name']] ?? null) === $definition['id']) {
            unset($this->dictionaryDefinitionsByName[$definition['name']]);
        }

        if (($this->dictionaryDefinitionsByTable[$definition['tablename']] ?? null) === $definition['id']) {
            unset($this->dictionaryDefinitionsByTable[$definition['tablename']]);
        }
    }

    /**
     * reload the items from the database and reset the cache
     * then reset the items from the cache
     * @return void
     * @throws DatabaseException
     */
    public function reloadItems()
    {
        $this->retrieveDefinitions();
        $this->writeCache();
    }

    /**
     * get definition table
     * @param array $def
     * @return string
     */
    private function getDefinitionTable(array $def): string
    {
        return $def['scope'] == 'c' ? self::customTable : self::table;
    }

    /**
     * get definition by id
     * @param $id
     * @return array|null
     */
    public function getDefinitionById($id): ?array
    {
        return $this->dictionaryDefinitions[$id] ?? null;
    }

    /**
     * get definition by name
     * @param $name
     * @return array|null
     */
    public function getDefinitionByName($name): ?array
    {
        return $this->getDefinitionById($this->dictionaryDefinitionsByName[$name] ?? null);
    }

    /**
     * get definition by table
     * @param string $tableName
     * @return array|null
     */
    public function getDefinitionByTable(string $tableName): ?array
    {
        return $this->getDefinitionById($this->dictionaryDefinitionsByTable[$tableName] ?? null);
    }

    /**
     * get all definitions
     * @return array
     */
    public function getAllDefinitions(): array
    {
        return $this->dictionaryDefinitions;
    }

    /**
     * sets the status for a given ID
     *
     * @param string $id
     * @param string $status
     * @return void
     * @throws \Exception
     */
    public function setStatus(string $id, string $status): void
    {
        $def = $this->dictionaryDefinitions[$id];

        $def['status'] = $status;

        $this->pushDefinitionInList($def);

        SystemDeploymentCR::writeDBEntry($this->getDefinitionTable($def), $id, ['status' => $status], $def['name']);

        $this->writeCache();
    }

    /**
     * push/update a definition and map its name and table to it, dropping the mappings of a previous name or table
     * @param array $definition
     * @return void
     */
    private function pushDefinitionInList(array $definition): void
    {
        if (isset($this->dictionaryDefinitions[$definition['id']])) {
            $this->removeFromLookups($this->dictionaryDefinitions[$definition['id']]);
        }

        $this->dictionaryDefinitions[$definition['id']] = $definition;
        $this->addToLookups($definition);
    }

    /**
     * delete definition
     * @param array $definition
     * @return void
     */
    private function deleteDefinitionFromList(array $definition): void
    {
        $this->removeFromLookups($definition);
        unset($this->dictionaryDefinitions[$definition['id']]);

        $this->writeCache();
    }

    /**
     * does a generic repair or for a specific id if given
     * @param $id
     * @param bool $keep
     * @param bool $execute
     * @return string|null
     * @throws DatabaseException
     * @throws Exception
     * @throws Throwable
     */
    public function repair($id, $keep = false, bool $execute = true): ?string
    {
        $sql = (new SpiceDictionaryDefinition($id))->repair($execute);

        if ($keep) {
            $_SESSION['sysdictionary']['sqls'][md5($sql)] = $sql;
        }
        return $sql;
    }

    /**
     * does a generic repair or for a specific id if given
     * @param $name
     * @param bool $keep
     * @return string|null
     * @throws \Exception
     */
    public function repairVardefDefinition($name, bool $keep = false): ?string
    {
        $dic = SpiceDictionaryHandler::getInstance()->dictionary[$name];

        if (!$dic) return null;

        $repairFields = $dic['fields'] ? array_filter($dic['fields'], fn($d) => $d['source'] != 'non-db') : [];

        // do the repair
        $sql = DBManagerFactory::getInstance()->repairTableParams($dic['table'], $repairFields, $dic['indices'], false);

        if ($keep) {
            $_SESSION['sysdictionary']['sqls'][md5($sql)] = $sql;
        }

        return $sql;
    }

    /**
     * @param string|null $status
     * @return array
     */
    public function getDefinitions(?string $status = null): array
    {
        if ($status) {
            return array_filter($this->dictionaryDefinitions, fn($d) => $d['status'] == $status);
        } else {
            return $this->dictionaryDefinitions;
        }
    }


    /**
     * returns the id of the first definition with the given name
     *
     * @param $name
     * @return string|null
     */
    public function getIdByName($name): ?string
    {
        foreach ($this->dictionaryDefinitions as $dictionaryDefinition) {
            if ($dictionaryDefinition['name'] == $name) return $dictionaryDefinition['id'];
        }
        return null;
    }

    /**
     * adds a definition
     *
     * @param array $definition
     * @return void
     * @throws \Exception
     */
    public function addDefinition(array $definition)
    {
        //get teh table
        $table = $definition['scope'] == 'c' ? self::customTable : self::table;

        $this->pushDefinitionInList($definition);

        unset($definition['scope']);

        DBManagerFactory::getInstance()->upsertQuery($table, ['id' => $definition['id']], $definition);

        $this->writeCache();
    }

    /**
     * removes the definition
     *
     * @param $id
     * @return void
     * @throws \Exception
     */
    public function deleteDefinition($id)
    {
        // get the def
        $def = $this->dictionaryDefinitions[$id];
        // write the record
        SystemDeploymentCR::deleteDBEntry($this->getDefinitionTable($def), $id, $def['name']);

        $this->deleteDefinitionFromList($def);
    }

    /**
     * initialize and set definitions from the system package for installer
     * @param array $definitions
     * @return void
     */
    public static function initializeFromSystemPackage(array $definitions)
    {
        self::$instance = new self(false);

        self::$instance->dictionaryDefinitions = [];
        self::$instance->dictionaryDefinitionsByTable = [];
        self::$instance->dictionaryDefinitionsByName = [];

        foreach ($definitions as $definition) {
            $definition->scope = 'g';
            self::$instance->pushDefinitionInList((array) $definition);
        }

        self::$instance->writeCache();
    }
}