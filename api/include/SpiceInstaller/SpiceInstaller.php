<?php
/***** SPICE-HEADER-SPACEHOLDER *****/

namespace SpiceCRM\includes\SpiceInstaller;

use CurlHandle;
use Exception;
use SpiceCRM\includes\ErrorHandlers\DatabaseException;
use SpiceCRM\includes\ErrorHandlers\ServiceUnavailableException;
use SpiceCRM\includes\SpiceBeans\BeanFactory;
use SpiceCRM\includes\SpiceCache\SpiceCache;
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
use SpiceCRM\includes\SpiceLanguages\SpiceLanguageLoader;
use SpiceCRM\includes\SugarObjects\SpiceConfig;
use SpiceCRM\includes\SystemStartupMode\SystemStartupMode;
use SpiceCRM\includes\utils\SpiceFileUtils;
use SpiceCRM\includes\utils\SpiceUtils;
use SpiceCRM\modules\SystemDeploymentPackages\SystemDeploymentPackageSource;
use SpiceCRM\modules\Users\User;
use Throwable;


/***** SPICE-SUGAR-HEADER-SPACEHOLDER *****/
class SpiceInstaller
{
    /**
     * @var string path to the system package file
     */
    private static string $systemPackageFilePath = './include/SpiceInstaller/SystemPackage/system-package.gz';
    /**
     * @var object|null the system package file content
     */
    private static ?object $systemPackageContent = null;
    /**
     * @var DBManagerFactory stores the db manager factory instance
     */
    private DBManagerFactory $dbManagerFactory;
    /**
     * @var false|CurlHandle curl instance
     */
    private false|CurlHandle $curl;

    public function __construct()
    {
        // init curl object
        $this->curl = curl_init();
        // init database object
        $this->dbManagerFactory = new DBManagerFactory();

        // set installing global to avoid crashing sugarbean hook logic on install, see include/utils/LogicHook.php
        SpiceConfig::getInstance()->installing = true;
    }

    /**
     * @return object the system package file content
     */
    private static function getSystemPackageContent(): object
    {
        return json_decode(gzdecode(file_get_contents(self::$systemPackageFilePath)));
    }

    /**
     * write the loaded system dump dictionaries to the cache to temporarily hold the system defined dictionaries.
     * This keeps the system alive until SpiceDictionaryVardefs::repairDictionaries action is taken
     * @return void
     * @throws Throwable
     */
    public static function reloadSystemPackage(): void
    {
        self::loadSystemPackage(DBManagerFactory::getInstance());
        SpiceCache::instance()->flush();
    }

    /**
     * reloads the system package file: loads its dictionary into the caches, repairs the tables, then writes its rows
     * @return void
     * @throws Throwable when a table repair or a database operation fails
     */
    public static function reloadSystemPackageFromFile(): void
    {
        self::$systemPackageContent = self::getSystemPackageContent();
        self::initializeDictionaryFromSystemPackage();
        self::createSystemTables();
        self::reloadSystemPackage();
    }

    /**
     * compare system package hashes to force repair system dictionaries if the hash
     * on the database differs from the hash of the package file
     * @return void
     * @throws Throwable
     */
    public static function checkForSystemPackageChanges(): void
    {
        # skip the comparison for the SpiceCRM public-config reference system
        if (SpiceConfig::getInstance()->get('systemvardefs.create_system_file_enabled') == 1) {
            return;
        }

        $db = DBManagerFactory::getInstance();
        $configHash = (string) $db->getOne("SELECT value FROM config WHERE category = 'dictionary' AND name = 'system_dump_hash'");

        if ($configHash === self::generateSystemPackageHash()) {
            return;
        }

        $dbEmpty = false;

        if (!$configHash && empty(DBManagerFactory::getInstance()->getTablesArray())) {
            $dbEmpty= true;
        }

        # create temp lock file to prevent race condition which triggers the system package reload multiple times
        $lockPath = sys_get_temp_dir() . DIRECTORY_SEPARATOR . 'spice_system_package.lock';
        $fp = fopen($lockPath, "c");

        # if system package reload is still processing, stop the request and throw an exception
        if (!flock($fp, LOCK_EX | LOCK_NB)) {
            fclose($fp);
            throw (new ServiceUnavailableException("System is not available. System package reload is still processing."))->setErrorCode('systemPackageLoading');
        }

        # the reload exceeds the default max_execution_time, a killed run never writes the hash and restarts on every request
        set_time_limit(0);

        # process the system package reload
        try {
            self::reloadSystemPackageFromFile();
            if ($dbEmpty) {
                SystemStartupMode::setInstallMode(true);
            }
        } finally {
            # This ensures the lock is released even if an error occurs inside the work
            flock($fp, LOCK_UN);
            fclose($fp);
        }
    }

    /**
     * write system cache hash to config
     * @param string $hash
     * @return void
     * @throws Exception
     */
    public static function writeSystemPackageFileHashToConfig(): void
    {
        $db = DBManagerFactory::getInstance();

        if (!$db->tableExists('config')) return;

        $hash = self::generateSystemPackageHash();

        $db->query("DELETE FROM config WHERE category='dictionary' AND name='system_dump_hash'");
        $db->query("INSERT INTO config (category, name, value) VALUES('dictionary', 'system_dump_hash', '{$hash}')");

        SpiceCache::deleteByKey('dbconfig');
        SpiceConfig::getInstance()->reloadConfig(true);
    }

    /**
     * performs a curl call and returns a decoded response
     * @param $curl
     * @param $url
     * @param bool $ssl
     * @param null $username
     * @param null $password
     * @return mixed
     */
    private function curlCall($curl, $url, $ssl = false, $username = null, $password = null)
    {
        curl_setopt($curl, CURLOPT_HTTPHEADER, ['Content-Type: application/json']);
        curl_setopt($curl, CURLOPT_URL, $url);
        curl_setopt($curl, CURLOPT_RETURNTRANSFER, true);

        // turn off ssl check
        curl_setopt($curl, CURLOPT_SSL_VERIFYPEER, $ssl);
        curl_setopt($curl, CURLOPT_SSL_VERIFYHOST, $ssl);
        curl_setopt($curl, CURLOPT_ENCODING, "UTF-8");


        if($username && $password) {
            curl_setopt($curl, CURLOPT_USERPWD, "{$username}:{$password}");
        }

        $response = curl_exec($curl);
        if (empty($response)) {
            $response = curl_error($curl);
        }
        return json_decode($response);
    }

    /**
     * check system requirements, writes config.php file and delivers array with boolean value for each requirement
     * @return array
     */

    public function checkSystem(): array
    {
        $requirements = [];
        // Checking if the necessary PHP extensions are loaded.
        $requirements = $this->checkExtensionsFromComposer();

        // Checking if the optional PHP extensions are loaded.
        $optionalRequirements = [];
        $optionalRequirements = $this->checkExtensionsFromComposer(optional: true);

        // check php version
        $requirements['php'] = version_compare(PHP_VERSION, '8.2', '>=');
        $requirements['gd']         = extension_loaded('gd') || extension_loaded('gd2');

        # check package pear
        include_once 'System.php';
        $requirements['pear'] = class_exists('System', false);

        // db check
        $drivers = $this->dbManagerFactory::getDbDrivers();

        if (empty($drivers)) {
            $requirements['db'] = false;
        } else {
            $requirements['db'] = true;
            $extensions = [];
            foreach ($drivers as $ext => $obj) {
                $extensions [] = ['extension' => $ext, 'name' => $obj->variant];
            }
            $requirements['dbdrivers'] = $extensions;
        }

        # a driver missing from dbdrivers above could be missing its php extension or not be deployed at all,
        # and the installer has to be able to tell the two apart
        $requirements['dbdriveravailability'] = $this->dbManagerFactory::getDriverAvailability();

        // check if module directory exists and is writable
        if (!is_dir('./modules') && !is_writable('./modules')) {
            $requirements['modules_dir'] = false;
        } else {
            $requirements['modules_dir'] = true;
        }

        // create the cache directory if it does not exist
        if (!file_exists('./cache')) {
            mkdir('./cache', 0775, true);
        }
        // check if cache directory exists and is writable
        if (!is_dir('./cache') && !is_writable('./cache')) {
            $requirements['cache_dir'] = false;
        } else {
            $requirements['cache_dir'] = true;
        }

        // create the custom directory if it does not exist
        if (!file_exists('./custom')) {
            mkdir('./custom', 0775, true);
        }
        // check if custom directory exists and is writable
        if (!is_dir('./custom') && !is_writable('./custom')) {
            $requirements['custom_dir'] = false;
        } else {
            $requirements['custom_dir'] = true;
        }

        // create the media directory if it does not exist
        if (!file_exists('./media')) {
            mkdir('./media', 0777, true);
        }
        // check if media directory exists and is writable
        if (!is_dir('./media') && !is_writable('./media')) {
            $requirements['media_files_dir'] = false;
        } else {
            $requirements['media_files_dir'] = true;
        }

        // create the upload directory if it does not exist
        if (!file_exists('./upload')) {
            mkdir('./upload', 0777, true);
        }
        // check if upload directory exists and is writable
        if (!is_dir('./upload') && !is_writable('./upload')) {
            $requirements['upload_dir'] = false;
        } else {
            $requirements['upload_dir'] = true;
        }

        return [
            'success'      => !in_array(false, $requirements), // check that we have true for all the requirements
            'requirements' => $requirements,
            'optional'     => $optionalRequirements,
        ];
    }

    /**
     * Reads the PHP extensions from composer.json and checks if they are loaded.
     * When the $optional flag is set to true it checks only the extensions from the suggest block.
     * Otherwise, it checks the extensions from the require block.
     *
     * @param bool $optional
     * @return array
     */
    private function checkExtensionsFromComposer(bool $optional = false): array
    {
        $requirements = [];
        $composer = json_decode(file_get_contents(__DIR__ . '/../../composer.json'), true);

        $category = $optional ? 'suggest' : 'require';

        foreach ($composer[$category] as $name => $version) {
            if (str_starts_with($name, 'ext-')) {
                $extension = substr($name, 4);
                $requirements[$extension] = extension_loaded($extension);
            }
        }

        return $requirements;
    }

    /**
     * gets fts credentials from the request body, connects to the server and checks the elastic search version
     * @param $body
     * @return array
     */

    public function checkFTS($body)
    {
        $errors = [];
        $postData = $body->getParsedBody();

        $protocol = $postData['https'] ? 'https' : 'http';

        $url = $protocol . "://" . $postData['server'] . ":" . $postData['port'] . "/";

        $response = $this->curlCall($this->curl, $url, $postData['sslverify'], $postData['username'], $postData['password']);

        if (!empty($response)) {
            if (version_compare($response->version->number, '7.5', '<') ) {
                $errors = ['version not supported'];
            } else {
                $ftsconfig = ['https' => $postData['https'], 'username' => $postData['username'], 'password' => $postData['password'], 'protocol' => $protocol, 'server' => $postData['server'], 'port' => $postData['port'], 'prefix' => $postData['prefix']];
            }
        } else {
            $errors = ['invalid url', $response];
        }

        if (!empty($errors)) {
            $outcome = false;
        } else {
            $outcome = true;
        }

        return ["success" => $outcome,
            "config" => $ftsconfig,
            "errors" => $errors];
    }

    /**
     * checks if a connection with the reference server is possible
     * @return array
     */
    public function checkReference()
    {
        $errors = [];
        $url = SystemDeploymentPackageSource::getPublicSource() . 'config';

        $response = $this->curlCall($this->curl, $url);

        if (!empty($response)) {
            $outcome = true;
        } else {
            $outcome = false;
            $errors = ['cannot connect to reference database'];
        }

        return ["success" => $outcome,
            "errors" => $errors];
    }

    /**
     * curl call to get the available languages
     * @return mixed
     */
    public function getLanguages()
    {
        $url = SystemDeploymentPackageSource::getPublicSource() . 'config';
        $response = $this->curlCall($this->curl, $url);
        return $response;
    }

    /**
     * @param $postData
     * @return array
     */
    private function generateSpiceConfig($postData)
    {
        return [
            'dbconfig' => $postData['database'],
            'dbconfigoption' => $postData['dboptions'],
            'fts' => $postData['fts'],
            'site_url' => $postData['backendconfig']['backendUrl'],
            'cache_dir' => 'cache/',
            'session_dir' => '',
            'tmp_dir' => 'cache/xml/',
            'media_files_dir' => 'media/',
            'upload_dir' => 'upload/',
            'upload_maxsize' => 30000000,
            'import_max_records_per_file' => 500,
            'unique_key' => md5(SpiceUtils::createGuid()),
            'verify_client_ip' => false,
            'system' => [
                'encryption_passphrase' => bin2hex(random_bytes(32)),
            ],
            'krest' => [
                'error_reporting' => 22517,
                'display_errors' => 0,
            ],
            'logger' => [
                'level' => 'fatal,error',
                'file' => [
                    'ext' => 'log',
                    'name' => 'spicecrm',
                    'dateFormat' => '%c',
                    'maxSize' => '10MB',
                    'maxLogs' => 10,
                    'suffix' => '',
                ]
            ],
            'frontend_url' => $postData['backendconfig']['frontendUrl']
        ];
    }


    /**
     * writes the contents of config.php, creates the config override and returns the sugarconfig array
     * @param $postData
     * @return boolean
     */
    private function writeConfig($spice_config)
    {
        SpiceFileUtils::spiceFilePutContents('config.php', '<?php' . PHP_EOL . ' // created: ' . date("Y-m-d h:i:s") . PHP_EOL . '$spice_config=');
        SpiceFileUtils::spiceWriteArrayToFile("spice_config", $spice_config, 'config.php');
        return true;
    }

    /**
     * validates the database name, then connects to the target database, creating it if it does not yet exist.
     * If it already exists it must be empty, otherwise installation is aborted - SpiceInstaller never drops a database.
     * Creates an additional database user if provided, and returns the database instance
     * @param $postData
     * @return DBManager
     * @throws DatabaseException
     * @throws Exception
     */
    private function createDatabase($postData): DBManager
    {
        $dbconfig = [
            'db_host_name' => $postData['database']['db_host_name'],
            'db_host_instance' => $postData['database']['db_host_instance'],
            'db_port' => $postData['database']['db_port'],
            'db_user_name' => $postData['database']['db_user_name'],
            'db_password' => $postData['database']['db_password'],
            'db_manager' => $postData['database']['db_manager'],
            'db_type' => $postData['database']['db_type']
            ];

        $db = $this->dbManagerFactory::getTypeInstance($postData['database']['db_type'], ['dbconfig' => ['db_manager' => $postData['database']['db_manager']]]);

        $db->setOptions($postData['dboptions']);

        if (!$db->isDatabaseNameValid($postData['database']['db_name'])) {
            throw (new DatabaseException('invalid database name'))->setHttpCode(400);
        }

        if ($dbconfig['db_type'] == 'oci8') {
            $dbconfig['db_schema'] = $postData['database']['db_schema'];
            $dbconfig['db_name'] = $postData['database']['db_name'];
        }

        try {
            $db->connect($dbconfig, true);
        } catch (Exception $e) {
            throw (new DatabaseException('could not connect to the database server'))
                ->setHttpCode(400)
                ->setDetails($e->getMessage());
        }

        $dbconfig['db_name'] = $postData['database']['db_name'];

        $databaseAlreadyExisted = $db->dbExists($dbconfig['db_name']);

        if (!$databaseAlreadyExisted) {
            switch ($db->dbType) {
                case 'pgsql':
                    $db->createDatabase($dbconfig['db_name'], $postData['database']['lc_collate'] ?? null, $postData['database']['lc_ctype'] ?? null);
                    break;
                default:
                    $db->createDatabase($dbconfig['db_name']);
            }
        }

        $this->dbManagerFactory::setDBConfigInstaller(['dbconfig' => $dbconfig, 'dbconfigoption'  => $postData['dboptions']]);

        $db = $this->dbManagerFactory->getInstance();

        if ($databaseAlreadyExisted && !empty($db->getTablesArray())) {
            throw (new DatabaseException('database already exists and is not empty'))->setHttpCode(409);
        }

        if (!empty($db) && isset($postData['databaseuser']) && in_array('db_user_name', $postData['databaseuser'])) {
            $db->createDBuser($dbconfig['db_name'], $dbconfig['db_host_name'], $postData['databaseuser']['db_user_name'], $postData['databaseuser']['db_password']);
        }
        return $db;
    }

    /**
     * creates the system tables from the loaded system package
     * @return void
     * @throws Exception|Throwable
     */
    public static function createSystemTables(): void
    {
        foreach (SpiceDictionaryDefinitions::getInstance()->getDefinitions() as $definition) {
            SpiceDictionaryDefinitions::getInstance()->repair($definition['id']);
        }
    }

    /**
     * initialize the dictionary definitions by loading the system package into the cache files to prepare for create tables
     * @return void
     */
    private static function initializeDictionaryFromSystemPackage(): void
    {
        SpiceDictionaryItems::initializeFromSystemPackage(
            self::$systemPackageContent->data->rows->{SpiceDictionaryItems::table}
        );

        SpiceDictionaryDefinitions::initializeFromSystemPackage(
            self::$systemPackageContent->data->rows->{SpiceDictionaryDefinitions::table}
        );

        SpiceDictionaryDomains::initializeFromSystemPackage(
            self::$systemPackageContent->data->rows->{SpiceDictionaryDomains::table}
        );

        SpiceDictionaryDomainFields::initializeFromSystemPackage(
            self::$systemPackageContent->data->rows->{SpiceDictionaryDomainFields::table}
        );

        SpiceDictionaryDomainValidations::initializeFromSystemPackage(
            self::$systemPackageContent->data->rows->{SpiceDictionaryDomainValidations::table},
            self::$systemPackageContent->data->rows->{SpiceDictionaryDomainValidations::valuesTable}
        );

        SpiceDictionaryIndexes::initializeFromSystemPackage(
            self::$systemPackageContent->data->rows->{SpiceDictionaryIndexes::table},
            self::$systemPackageContent->data->rows->{SpiceDictionaryIndexes::itemTable}
        );

        SpiceDictionaryRelationships::initializeFromSystemPackage(
            self::$systemPackageContent->data->rows->{SpiceDictionaryRelationships::typesTable},
            self::$systemPackageContent->data->rows->{SpiceDictionaryRelationships::table}
        );
    }

    /**
     * inserts defaults into the config table
     * @param $db
     * @param array $postData
     */
    public function insertDefaultConfigs($db, array $postData): void
    {
        $defaults = [
            ['system', 'name', $postData['systemname'] ?: 'SpiceCRM'],
            ['system', 'version', SpiceConfig::getSystemVersion()],
            ['system', 'startup_mode', 'install'],
            ['fts', 'object_based_acl', true]
        ];

        foreach ($defaults as [$category, $name, $value]) {
            $db->insertQuery('config', ['category' => $category, 'name' => $name, 'value' => $value]);
        }
    }

    /**
     * creates the current user and assigns the admin role; the last name is Administrator, name and email are maintained later in the user record
     * @param DBManager $db
     * @param array $postData
     * @throws Exception
     */
    public function createAdminUser(DBManager $db, array $postData): void
    {
        $user_instance = BeanFactory::getBean('Users');
        $username = $postData['credentials']['username'];
        $surname = !empty($postData['credentials']['surname']) ? $postData['credentials']['surname'] : 'Administrator';
        $password = $postData['credentials']['password'];
        $user_email = !empty($postData['credentials']['email']) ? $postData['credentials']['email'] : null;
        $user_instance->user_hash = User::getPasswordHash($password);
        $date = date("Y-m-d H:i:s");

        $db->insertQuery('users', [
            'id' => '1',
            'user_name' => $username,
            'user_hash' => $user_instance->user_hash,
            'user_email' => $user_email,
            'last_name' => $surname,
            'is_admin' => 1,
            'date_entered' => $date,
            'date_modified' => $date,
            'modified_user_id' => '1',
            'created_by' => '1',
            'status' => 'Active',
            'deleted' => 0,
        ]);
    }

    /**
     * loads the english language package from the default repository right after the administrator is created, so the first login already has labels
     * @return array{languageLoaded: bool, languageError?: string}
     */
    public function loadInitialLanguage(): array
    {
        try {
            $result = (new SpiceLanguageLoader(SystemDeploymentPackageSource::getPublicSource()))->loadLanguage('en_us');
        } catch (Throwable $e) {
            return ['languageLoaded' => false, 'languageError' => $e->getMessage()];
        }

        if (!empty($result['success'])) return ['languageLoaded' => true];

        return ['languageLoaded' => false, 'languageError' => implode(', ', (array) ($result['errors'] ?? [])) ?: 'the language package could not be loaded'];
    }

    /**
     * install the backend with the posted settings
     *
     * @param $body
     * @return array
     * @throws Exception|Throwable
     */
    public function install($body): array
    {
        set_time_limit(30000);

        $postData = $body->getParsedBody();

        # generate a new spice_config - collation and charset stay empty unless posted, every DBManager fills in the defaults of its own database
        $postData['dboptions']['collation'] = $postData['dboptions']['collation'] ?? '';
        $postData['dboptions']['charset'] = $postData['dboptions']['charset'] ?? '';

        $spice_config = $this->generateSpiceConfig($postData);

        # assign the config to spice config
        SpiceConfig::getInstance()->config = $spice_config;

        SpiceConfig::getInstance()->installing = true;

        $db = $this->createDatabase($postData);

        $this->initializeSystem($db);

        $this->insertDefaultConfigs($db, $postData);

        # write the config.php
        $this->writeConfig($spice_config);

        SpiceConfig::getInstance()->reloadConfig(true);

        // remove legacy cache/modules folder
        if(file_exists('api/cache/modules')){
            rmdir('api/cache/modules');
        }

        return ["success" => true];
    }

    /**
     * create system tables and load system package and the passed language
     * @param $db
     * @return void
     * @throws Throwable
     */
    public function initializeSystem($db): void
    {
        self::$systemPackageContent = self::getSystemPackageContent();

        $this->initializeDictionaryFromSystemPackage();

        $this->createSystemTables();

        $this->loadSystemPackage($db);
    }

    /**
     * load system package
     * @param $db
     * @throws Throwable
     */
    public static function loadSystemPackage($db): void
    {
        if (!self::$systemPackageContent) {
            self::$systemPackageContent = self::getSystemPackageContent();
        }

        foreach (self::$systemPackageContent->data->tables as $tableName) {

            $tablesFields = SpiceDictionary::getInstance()->buildFieldsByTable($tableName);

            if ( !$tablesFields) continue;

            // delete all system package entries
            $db->query("DELETE FROM {$tableName} WHERE package='system'");

            foreach (self::$systemPackageContent->data->rows->$tableName as $row) {
                $row = self::prepareSystemPackageRow($row, $tablesFields);
                $db->upsertQuery($tableName, ['id' => $row['id']] , $row);
            }
        }


        self::writeSystemPackageFileHashToConfig();
    }

    /**
     * generate system package hash
     * @return string
     */
    private static function generateSystemPackageHash(): string
    {
        return md5_file(self::$systemPackageFilePath) ?: '';
    }

    /**
     * prepare system package row data and keep only the defined dictionary fields
     * @param object $row
     * @param array $tablesFields
     * @return array
     */
    private static function prepareSystemPackageRow(object $row, array $tablesFields): array
    {
        return array_filter((array) $row, fn ($field) => $tablesFields[$field], ARRAY_FILTER_USE_KEY);
    }
}




