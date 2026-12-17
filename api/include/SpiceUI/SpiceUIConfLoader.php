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

/**
 * Class SpiceUIConfLoader
 * load UI reference config
 */

namespace SpiceCRM\includes\SpiceUI;

use SpiceCRM\includes\authentication\AuthenticationController;
use SpiceCRM\includes\ErrorHandlers\DatabaseException;
use SpiceCRM\includes\ErrorHandlers\Exception;
use SpiceCRM\includes\Logger\LoggerManager;
use SpiceCRM\includes\SpiceBeans\SpiceModules;
use SpiceCRM\includes\SpiceDictionary\database\DBManager;
use SpiceCRM\includes\SpiceDictionary\database\DBManagerFactory;
use SpiceCRM\includes\SpiceDictionary\SpiceDictionary;
use SpiceCRM\includes\SpiceDictionary\SpiceDictionaryDefinitions;
use SpiceCRM\includes\SpiceDictionary\SpiceDictionaryDomainFields;
use SpiceCRM\includes\SpiceDictionary\SpiceDictionaryDomains;
use SpiceCRM\includes\SpiceDictionary\SpiceDictionaryDomainValidations;
use SpiceCRM\includes\SpiceDictionary\SpiceDictionaryIndexes;
use SpiceCRM\includes\SpiceDictionary\SpiceDictionaryItems;
use SpiceCRM\includes\SpiceDictionary\SpiceDictionaryRelationships;
use SpiceCRM\includes\utils\SpiceUtils;
use SpiceCRM\modules\SpiceACLProfiles\SpiceACLInitialProfile;
use Throwable;

class SpiceUIConfLoader
{
    public $loader;
    public $routebase = 'config'; // the common part in endpoint after domain url itself

    private $conftables = [
        'syshooks',
        'sysmodules',
        'sysmodulefilters',
        'systemdeploymentrpdbentrys',
        'sysuiactionsetitems',
        'sysuiactionsets',
        'sysuiadmincomponents',
        'sysuiadmingroups',
        'sysuicomponentdefaultconf',
        'sysuicomponentmoduleconf',
        'sysuicomponentsets',
        'sysuicomponentsetscomponents',
        'sysuicopyrules',
        'sysuidashboarddashlets',
        'sysuifieldsets',
        'sysuifieldsetsitems',
        'sysuifieldtypemapping',
        'sysuilibs',
        'sysuiloadtaskitems',
        'sysuiloadtasks',
        'sysuifieldtypemapping',
        'sysuimodulerepository',
        'sysuiobjectrepository',
        'sysuirolemodules',
        'sysuiroles',
        'sysuiroutes',
        'sysexchangemappingsegments',
        'sysexchangemappingsegmentitems',
        'sysexchangemappingmodules',
        'sysmsgraphmappingsegments',
        'sysmsgraphmappingsegmentitems',
        'sysmsgraphmappingmodules',
        'spiceaclmoduleactions',
        'spiceaclmodulefields',
        'spiceaclmodulelinks',
        'spiceaclmodulereferences',
        'sysaiprompts',
        'sysaiprompts_links',
        'sysaipromptinputmethods',
        'sysaipromptmetatools',
        'sysjsonschemas',
        'sysprocessmgmtsystemclausetemplates',
        'sysprocessmgmtsystemscopetemplates',
        'syshazardousmaterialimages',
        'spicebeanguides',
        'spicebeanguidestages'
    ];

    /**
     * specific records from tables without package column shall be inserted, NOT updated, NOT deleted
     * @var string[]
     */
    private $insertOnlyTables = [
        'nodata',
        'sysfts',
        'sysnumberranges',
        'sysnumberrangeallocation',
        'syssalesdocnumberranges',
        'syssalesdoctypes',
        'syssalesdoctypesflow',
        'syssalesdoctypesitemtypes',
        'syscategorytrees',
        'syscategorytreelinks',
        'schedulerjobtasks',
        'schedulerjobs',
        'sysuihtmlstylesheets',
        'sysuihtmlformats'
    ];
    /**
     * @var array holds the errors from load package
     */
    private array $loadErrors = [];
    /**
     * @var array holds the loaded tables entries count
     */
    private array $loadedTablesEntries = [];
    /**
     * @var int loaded entries count
     */
    private int $loadedEntriesCount = 0;
    /**
     * @var string[] ids of the sysuiroles rows this load inserted, the roles that did not exist before the load
     */
    private array $newRoleIds = [];

    /**
     * SpiceUIConfLoader constructor.
     * @param null $endpoint introduced with CR1000133
     */
    public function __construct($endpoint = null)
    {
        $this->loader = new SpiceUILoader($endpoint);
    }

    /**
     * @deprecated
     * @return void
     */
    public static function getDefaultRoutes(){
        return ;
    }

    /**
     * retrieve table column names
     * @param string $tableName
     * @return array|null
     * @throws \Exception
     */
    public function getTableColumns(string $tableName): ?array
    {
        $dic = SpiceDictionary::getInstance()->getDefsByTableName($tableName);

        return !$dic ? null : array_column(
            array_filter($dic['fields'], fn($f) => $f['source'] != 'non-db'),
            'name'
        );
    }

    /**
     * explains why no columns are known for a table: no dictionary definition, an inactive one, or one without database fields
     * @param string $tableName
     * @return string
     */
    private function getMissingColumnsReason(string $tableName): string
    {
        $definition = SpiceDictionaryDefinitions::getInstance()->getDefinitionByTable($tableName);

        if (!$definition) {
            return "No dictionary definition for table $tableName. Load the package that defines it first; if it is loaded, reset the cache and load this package again.";
        }

        if ($definition['status'] != 'a') {
            return "The dictionary definition {$definition['name']} for table $tableName is not active (status {$definition['status']}).";
        }

        return "The dictionary definition {$definition['name']} for table $tableName has no database fields: its dictionary items are missing or the dictionary is not up to date yet. Run a dictionary repair, reset the cache and load this package again.";
    }

    /**
     * called bei SpiceInstaller
     * @param $package
     * @param string $version
     * @return mixed|string[]
     * @throws Exception
     */
    public function loadPackageForInstall($package, $version = '*')
    {
        $endpoint = implode("/", [$this->routebase, $package, $version]);
        return $this->loadInstallConf($endpoint);
    }

    /**
     * called by loadPackageForInstall
     * @param $routeparams
     * @return mixed|string[]
     * @throws Exception
     */
    public function loadInstallConf($routeparams)
    {
        //get data
        if (!$response = $this->loader->callMethod("GET", $routeparams)) {
            $errormsg = "REST Call error somewhere... Action aborted";
            throw new Exception($errormsg);
        }
        return $response;
    }

    /**
     * load table entries for a given package
     * @param $package
     * @param string $version
     * @return array
     * @throws Exception
     */
    public function loadPackage($package, $version = '*')
    {
        $endpoint = implode("/", [$this->routebase, $package, $version]);
        return $this->loadDefaultConf($endpoint, ['route' => $this->routebase, 'packages' => [$package], 'version' => $version], false);
    }

    /**
     * delete table entries for a given package
     * @param $package
     */
    public function deletePackage($package, $version = '*')
    {
        $db = DBManagerFactory::getInstance();
        // get the package and grab table names in use for thi spackage
        $route = implode("/", [$this->routebase, $package, $version]);

        if (!$response = $this->loadPackageData($route)) {
            $errormsg = "ERROR deleting... Action aborted";
            throw new Exception($errormsg);
        }

        // gather tables and all the record IDs
        $tables = [];
        foreach ($response as $conftable => $conf){
            foreach($conf as $recordId => $recordData){
                $tables[$conftable][] = $recordId;
            }
        }

        foreach ($tables as $conftable => $recordIds){
            if(in_array($conftable, $this->insertOnlyTables)){
                continue;
            }
            try {
                $delWhere = ['package' => $package];
                $db->deleteQuery($conftable, $delWhere);
            } catch (Exception $e){
                // just go on -  the table just has no package column
            }

            foreach($recordIds as $recordId){
                $delWhere = ['id' => $recordId];
                if (!$db->deleteQuery($conftable, $delWhere)) {
                    LoggerManager::getLogger()->fatal('error deleting package {$package}  ' . $db->lastError());
                }
            }
        }
    }

    /**
     * get the data
     * @param $routeparams
     * @return mixed|string[]
     */
    public function loadPackageData($routeparams){
        return $this->loader->callMethod("GET", $routeparams);
    }

    /**
     * load system ui config from reference database
     * @param $routeParams
     * @param array $params
     * @param bool $checkOpenChangeRequest
     * @return array
     * @throws Exception
     */
    public function loadDefaultConf($routeParams,array $params, bool $checkOpenChangeRequest = true): array
    {
        if ($checkOpenChangeRequest && $this->loader->hasOpenChangeRequest()) {
            throw new Exception("Open Change Requests found! They would be erased...");
        }

        $response = $this->loadPackageData($routeParams);

        # everything below this line deletes the existing package rows before it writes the new ones, so the
        # response has to be proven to be a config payload first. an error body or an empty answer used to get
        # this far and wipe the local config for the package without ever loading a replacement
        $this->assertValidConfResponse($response, $routeParams);

        $this->resetCounters();

        $this->loadPackageModules($response, $params['packages']);
        $this->processNewDictionaries($response, $params['packages']);

        foreach ($response as $tableName => $records) {
            $this->loadTableRecords($tableName, $records, $params['packages']);
        }

        # a fresh system has no ui roles assigned and no acl profile, so it looks empty after the first package load
        $this->assignNewRolesToCurrentUser();
        if (in_array('core', (array) ($params['packages'] ?? []))) {
            $this->createInitialAclProfile();
        }

        if(is_array($this->loadErrors) && count($this->loadErrors) > 0){
            $packages = implode(', ', $params['packages']);
            throw (new Exception("Failed to load packages $packages", 'packageLoadFailed'))->setDetails($this->loadErrors);
        }

        return ["success" => true, "queries" => $this->loadedEntriesCount, "errors" => array_unique($this->loadErrors), "tables" => $this->loadedTablesEntries];
    }

    /**
     * abort the load unless the response is a config payload carrying data, so that nothing is deleted for an error or an empty answer
     * @param mixed $response
     * @param string $routeParams
     * @throws Exception
     */
    private function assertValidConfResponse($response, string $routeParams): void
    {
        if (!is_array($response) || !$response) {
            throw (new Exception("No configuration returned by the reference repository. Action aborted", 'packageLoadFailed'))
                ->setDetails([['scope' => 'reference', 'name' => $routeParams, 'message' => "Empty response - nothing was loaded and nothing was deleted"]]);
        }

        # callMethod turns an empty repository answer into this key. it carries no tables, so loading it would
        # only run the package cleanup and leave the system without the configuration it just deleted
        if (array_key_exists('nodata', $response)) {
            $message = is_string($response['nodata']) && !empty($response['nodata'])
                ? $response['nodata']
                : "The reference repository holds no configuration for this request";

            throw (new Exception("$message. Action aborted", 'packageLoadFailed'))
                ->setDetails([['scope' => 'reference', 'name' => $routeParams, 'message' => "Empty response - nothing was loaded and nothing was deleted"]]);
        }

        $invalidKeys = $this->getNonTableKeys($response);

        if ($invalidKeys) {
            throw (new Exception("Unexpected response from the reference repository. Action aborted", 'packageLoadFailed'))
                ->setDetails(array_map(fn($key) => ['scope' => 'reference', 'name' => $key, 'message' => "\"$key\" is not a configuration table - nothing was loaded and nothing was deleted"], $invalidKeys));
        }
    }

    /**
     * the top level keys of the response that do not look like a table of base64 encoded records
     * @param array $response
     */
    private function getNonTableKeys(array $response): array
    {
        $invalidKeys = [];

        foreach ($response as $tableName => $records) {
            # the repository answers its failures under this key, never a table of that name
            if ($tableName === 'error') {
                $invalidKeys[] = $tableName;
                continue;
            }

            # a table holds base64 encoded records keyed by record id, or nothing at all. an error envelope
            # nests arrays instead, which is what tells the two apart before the table even has to exist
            if (is_null($records) || (is_array($records) && !array_filter($records, fn($record) => !is_string($record)))) {
                continue;
            }

            $invalidKeys[] = $tableName;
        }

        return $invalidKeys;
    }

    /**
     * reset the counters properties
     * @return void
     */
    private function resetCounters()
    {
        $this->loadErrors = [];
        $this->loadedTablesEntries = [];
        $this->loadedEntriesCount = 0;
        $this->newRoleIds = [];
    }

    /**
     * load package table records
     * @param string $tableName
     * @param array|null $records
     * @param array $packages
     * @throws Exception | \Exception
     */
    private function loadTableRecords(string $tableName, ?array $records, array $packages)
    {
        $db = DBManagerFactory::getInstance();

        $tableCols = $this->getTableColumns($tableName);

        if (!$tableCols) {
            $this->loadErrors[] = ['scope' => 'table', 'name' => $tableName, 'message' => $this->getMissingColumnsReason($tableName)];
            return;
        }

        if (!$db->tableExists($tableName)) {
            $this->loadErrors[] = [
                'scope'   => 'table',
                'name'    => $tableName,
                'message' => "Table $tableName does not exist in the database although its dictionary definition does. Run a dictionary repair and load the package again."
            ];
            return;
        }

        $hasPackageField = in_array('package', $tableCols);

        # the cleanup below deletes the rows of the package before they are written again, so whether a role is new
        # for the system can only be told from the ids present before the cleanup
        $idsBeforeLoad = $tableName == 'sysuiroles' ? $this->getExistingIds($tableName) : [];

        if ($hasPackageField) {
            $this->cleanupPackageBeforeLoad($tableName, $packages);
        }

        # if no records do nothing
        if (!$records) return;

        if (!isset($this->loadedTablesEntries[$tableName])) {
            $this->loadedTablesEntries[$tableName] = 0;
        }

        # one snapshot of the ids in the table replaces two lookups per record: upsertQuery() runs its own
        # existence select, and the insert only tables ran a second one. taken after the package cleanup
        # above, so whatever is left belongs to another package and has to be updated rather than inserted
        $existingIds = $this->getExistingIds($tableName);

        foreach ($records as $record) {

            $record = json_decode(base64_decode($record), true);

            # if the table content data could not be decoded skip the table load
            if (!$record) {
                $this->loadErrors[] = ['scope' => 'global' ,'name' => $tableName, 'message' => ("Error decoding data: " . json_last_error_msg() . " Reference table = $tableName Action aborted")];

                continue;
            }

            # skip loading existing records from the insert only tables
            if (in_array($tableName, $this->insertOnlyTables) && isset($existingIds[$record['id']])) {
                continue;
            }

            $record = $this->prepareRecordData($record, $tableCols);

            if (isset($existingIds[$record['id']])) {
                $db->updateQuery($tableName, ['id' => $record['id']], $record);
            } else {
                $db->insertQuery($tableName, $record);
                # a later record of the same package may carry the id that was just inserted
                $existingIds[$record['id']] = true;
            }

            if(empty($db->lastError())){
                $this->loadedTablesEntries[$tableName]++;
                if ($tableName == 'sysuiroles' && !isset($idsBeforeLoad[$record['id']])) {
                    $this->newRoleIds[] = $record['id'];
                }
            } else{
                $this->loadErrors[] = ['scope' => 'records' ,'name' => $tableName, 'message' => $db->lastError()];
            }
        }

        $this->loadedEntriesCount += $this->loadedTablesEntries[$tableName];
    }

    /**
     * assigns the ui roles this load inserted to the user who loads the package, unless the user has them already, and makes the first of them
     * the default role when the user has no default role yet. roles that existed before are left alone, so a role an administrator removed
     * from the user is not assigned again by a reload
     * @return void
     */
    private function assignNewRolesToCurrentUser(): void
    {
        if (empty($this->newRoleIds)) return;

        $userId = AuthenticationController::getInstance()->getCurrentUser()?->id;
        if (empty($userId)) return;

        try {
            $db = DBManagerFactory::getInstance();
            $quotedUserId = $db->quote($userId);

            $assignedRoleIds = [];
            $hasDefaultRole = false;
            foreach ($db->fetchAll("SELECT sysuirole_id, defaultrole FROM sysuiuserroles WHERE user_id = '$quotedUserId'") ?: [] as $userRole) {
                $assignedRoleIds[$userRole['sysuirole_id']] = true;
                if (!empty($userRole['defaultrole'])) $hasDefaultRole = true;
            }

            foreach (array_unique($this->newRoleIds) as $roleId) {
                if (isset($assignedRoleIds[$roleId])) continue;

                $db->insertQuery('sysuiuserroles', [
                    'id' => SpiceUtils::createGuid(),
                    'user_id' => $userId,
                    'sysuirole_id' => $roleId,
                    'defaultrole' => $hasDefaultRole ? 0 : 1
                ]);
                $assignedRoleIds[$roleId] = true;
                $hasDefaultRole = true;
            }
        } catch (Throwable $e) {
            # the package itself is loaded at this point, a failed role assignment must not turn the load into an error
            LoggerManager::getLogger()->fatal('SpiceUIConfLoader: assigning the new roles to user ' . $userId . ' failed: ' . $e->getMessage());
        }
    }

    /**
     * creates the initial acl profile on a fresh system, see SpiceACLInitialProfile
     * @return void
     */
    private function createInitialAclProfile(): void
    {
        try {
            SpiceACLInitialProfile::createIfNoneExists();
        } catch (Throwable $e) {
            # the package itself is loaded at this point, a failed acl setup must not turn the load into an error
            LoggerManager::getLogger()->fatal('SpiceUIConfLoader: creating the initial acl profile failed: ' . $e->getMessage());
        }
    }

    /**
     * the ids currently present in a table, keyed by id so a lookup costs nothing
     * @param string $tableName
     */
    private function getExistingIds(string $tableName): array
    {
        $db = DBManagerFactory::getInstance();
        $ids = [];

        $result = $db->query("SELECT id FROM $tableName");

        while ($row = $db->fetchByAssoc($result)) {
            $ids[$row['id']] = true;
        }

        return $ids;
    }

    /**
     * filter out the unknown columns and return the record
     * @param array $record
     * @param $colDefs
     * @return array
     */
    private function prepareRecordData(array $record, $colDefs): array
    {
        $res = [];

        foreach ($colDefs as $col) {
            $res[$col] = is_null($record[$col]) || $record[$col] === "" ? NULL : $record[$col];
        }

        return $res;
    }

    /**
     * cleanup package entries before loading the package data
     * @param string $table
     * @param array $cols
     * @param $packages
     * @return void
     * @throws Exception
     */
    private function cleanupPackageBeforeLoad(string $table,array $packages)
    {
        if (in_array($table, ['sysfts', 'syslangs'])) return;

        /** @var DBManager $db */
        $db = DBManagerFactory::getInstance();

        //$deleteWhere = "package IN('" . implode("','", $packages) . "') OR package IS NULL OR package=''";
        $deleteWhere = "package IN('" . implode("','", $packages) . "')";
        $deleted = $db->deleteQuery($table, $deleteWhere);

        if (!$deleted) {
            LoggerManager::getLogger()->fatal('error deleting packages ' . $db->lastError());
        }
    }

    /**
     * insert package system modules
     * @param array|null $response
     * @throws Exception | \Exception
     */
    private function loadPackageModules(array &$response, array $packages)
    {
        $this->loadTableRecords('sysmodules', $response['sysmodules'], $packages);

        unset($response['sysmodules']);

        SpiceModules::getInstance()->loadModules(true);
    }

    /**
     * check the package dictionaries if loaded and repair the dictionaries
     * @param array $response
     * @param array $packages
     * @return void
     * @throws Exception
     * @throws DatabaseException | \Exception
     */
    private function processNewDictionaries(array &$response, array $packages): void
    {
        $dictionaryTables = [
            'sysdictionarydefinitions',
            'sysdictionaryindexitems',
            'sysdictionaryindexes' ,
            'sysdictionaryitems',
            'sysdictionaryrelationshipfields',
            'sysdictionaryrelationshippolymorphs',
            'sysdictionaryrelationships',
            'sysdomaindefinitions',
            'sysdomainfields',
            'sysdomainfieldvalidations',
            'sysdomainfieldvalidationvalues',
        ];

        $definitions = SpiceDictionaryDefinitions::getInstance();

        foreach ($dictionaryTables as $table) {
            $this->loadTableRecords($table, $response[$table], $packages);
        }
        SpiceDictionary::getInstance()->clearSessionCache();
        SpiceDictionaryDomainValidations::getInstance()->reloadItems();
        SpiceDictionaryDomainFields::getInstance()->reloadItems();
        SpiceDictionaryDomains::getInstance()->reloadItems();
        SpiceDictionaryDefinitions::getInstance()->reloadItems();
        SpiceDictionaryItems::getInstance()->reloadItems();
        SpiceDictionaryIndexes::getInstance()->reloadItems();
        SpiceDictionaryRelationships::getInstance()->reloadItems();

        # repair only active definitions
        $activeDefinitions = $definitions->getDefinitions('a');
        foreach ($this->getAffectedDefinitionIds($response) as $definitionId) {
            $dictionaryDef = $activeDefinitions[$definitionId] ?? null;
            if (!$dictionaryDef) continue;

            try {
                $definitions->repair($definitionId);
            } catch (Throwable|Exception $exception) {
                unset($response[$dictionaryDef['tablename']]);

                $this->loadErrors[] = ['scope' => 'dictionary', 'name' => $dictionaryDef['name'], 'mismatch' => is_callable([$exception, 'getDetails']) ? $exception->getDetails() : null, 'message' => $exception->getMessage()];
            }
        }

        foreach ($dictionaryTables as $table) {
            unset($response[$table]);
        }
    }

    /**
     * returns the ids of the dictionary definitions a package load changes: the definitions of the package and the definitions it adds items or indexes to, e.g. new fields of a table that belongs to another package
     * @param array $response the package records per table, each record base64 encoded JSON
     * @return string[]
     */
    private function getAffectedDefinitionIds(array $response): array
    {
        $definitionIds = [];

        foreach (['sysdictionarydefinitions' => 'id', 'sysdictionaryitems' => 'sysdictionarydefinition_id', 'sysdictionaryindexes' => 'sysdictionarydefinition_id'] as $table => $column) {
            foreach (is_array($response[$table] ?? null) ? $response[$table] : [] as $record) {
                $record = json_decode(base64_decode($record), true);
                if (!empty($record[$column])) $definitionIds[$record[$column]] = true;
            }
        }

        return array_keys($definitionIds);
    }

    /**
     * Remove sysmodules entries for modules that are not present in backend files
     * @return bool
     */
    public function cleanDefaultConf()
    {
        // load moduleList
        $current_user = AuthenticationController::getInstance()->getCurrentUser();
        $db = DBManagerFactory::getInstance();

        $sysmodules = [];
        if ($current_user->is_admin) {
            $sysmodulesres = $db->query("SELECT * FROM sysmodules");
            while ($sysmodule = $db->fetchByAssoc($sysmodulesres)) {
                $sysmodules[] = $sysmodule['module'];
            }
        }

        // process
        foreach ($sysmodules as $sysmodule) {
            if (!in_array($sysmodule, SpiceModules::getInstance()->getModuleList())) {
                $delPks = ['module' => $sysmodule];
                if(!$db->deleteQuery('sysmodules', $delPks)){
                    LoggerManager::getLogger()->fatal('error deleting packages '.$db->lastError());
                }
            }
        }
        return true;
    }

    /**
     * Get main information about current config loaded in client
     * package, version and the number of versioned config rows per package
     * @return array{packages: string[], versions: string[], packagecounts: array<string, int>}
     * @throws Exception
     */
    public function getCurrentConf()
    {
        $db = DBManagerFactory::getInstance();

        $excludePackageCheck = ['systemdeploymentrpdbentrys'];

        $packages = [];
        $versions = [];
        $packageCounts = [];

        foreach($this->conftables as $conftable) {
            if (!in_array($conftable, $excludePackageCheck) && $db->tableExists($conftable)) {
                $res = $db->query("SELECT package, version FROM $conftable WHERE version is not null AND version <> ''");
                while ($row = $db->fetchByAssoc($res)) {
                    // skip system package
                    if ($row['package'] == 'system') continue;

                    if (!empty($row['package'])) $packageCounts[$row['package']] = ($packageCounts[$row['package']] ?? 0) + 1;

                    // check if it is loaded
                    if (!empty($row['package']) && !in_array($row['package'], $packages)) {
                        $packages[] = $row['package'];
                    } elseif (!in_array('core', $packages) && !in_array($row['package'], $packages)) {
                        $packages[] = 'core';
                    }
                    if (!empty($row['version']) && !in_array($row['version'], $versions))
                        $versions[] = $row['version'];
                }
            }
        }
        return ['packages' => $packages, 'versions' => $versions, 'packagecounts' => $packageCounts];
    }

    /**
     * get packages, versions and languages from all repository sources (i.e. reference, release)
     * returns array with packages and versions
     * @return array[]
     * @throws Exception
     */
    public function getRepositoryInfo(): array
    {

        $repositoriesMetadata = ['packages' => [], 'versions' => []];

        $db = DBManagerFactory::getInstance();
        $repositoryObjects = $db->query("SELECT * FROM sysuipackagerepositories");

        while($repository = $db->fetchByAssoc($repositoryObjects)){

            // prepare url
            $repositoryUrl = $repository['url'].'/';

            $curl = curl_init();
            curl_setopt($curl, CURLOPT_HTTPHEADER, ['Content-Type: application/json']);
            curl_setopt($curl, CURLOPT_URL, $repositoryUrl .'config');
            curl_setopt($curl, CURLOPT_RETURNTRANSFER, true);
            curl_setopt($curl, CURLOPT_SSL_VERIFYPEER, false);
            curl_setopt($curl, CURLOPT_SSL_VERIFYHOST, false);
            curl_setopt($curl, CURLOPT_ENCODING, "UTF-8");
            $getJSONcontent = curl_exec($curl);

            // decode content as array
            $content = json_decode($getJSONcontent, true);

            // loop through content and push the versions to repositoriesMetadata array
            foreach ($content['versions'] as $version) {

                // check if the version exists in array
                if(!in_array(['name' => $version['version']], $repositoriesMetadata['versions'])) {
                    $repositoriesMetadata['versions'][] = ['name' => $version['version']];
                }
            }

            // loop through content and push the packages to repositoriesMetadata array
            foreach ($content['packages'] as $package) {

                // check if the package exists in array
                if(!in_array(['package' => $package['package']], $repositoriesMetadata['packages'])) {
                    $repositoriesMetadata['packages'][] = ['package' => $package['package']];
                }
            }
        }

        // sort arrays
        rsort($repositoriesMetadata['versions']);
        sort($repositoriesMetadata['packages']);

        return $repositoriesMetadata;
    }
}
