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
use SpiceCRM\includes\Logger\LoggerManager;
use SpiceCRM\includes\SugarObjects\SpiceConfig;
use SpiceCRM\includes\utils\SpiceUtils;

/*********************************************************************************
 * Description: This file generates the appropriate manager for the database
 *
 * Portions created by SugarCRM are Copyright (C) SugarCRM, Inc.
 * All Rights Reserved.
 * Contributor(s): ______________________________________..
 ********************************************************************************/


/**
 * Database driver factory
 * @api
 * Instantiates and configures appropriate DB drivers
 */
class DBManagerFactory
{
    static $config = ['dbconfig' => [], 'dbconfigoption' => []];
    /**
     * hold the instances
     * @var array
     */
    static $instances = [];

    /**
     * set the db config called in index.php
     * @return void
     */
    public static function setDBConfig()
    {
        self::$config = [
            'dbconfig' => SpiceConfig::getInstance()->config['dbconfig'],
            'dbconfigoption' => SpiceConfig::getInstance()->config['dbconfigoption']
        ];
    }

    /**
     * set the db config in Installer
     * @return void
     */
    public static function setDBConfigInstaller(array $dbconfig): void
    {
        foreach($dbconfig as $conf => $value){
            self::$config[$conf] = $value;
        }
    }

    /**
     * change
     * @param $dbName
     * @return void
     */
    public static function changeDBName($dbName)
    {
        self::$config['dbconfig']['db_name'] = $dbName;
    }

    /**
     * Returns a reference to the DB object of specific type
     *
     * @param string $type DB type
     * @param array $config DB configuration
     * @return object DBManager instance
     * @throws Exception
     */
    public static function getTypeInstance($type, $config = [])
    {
        if (empty($config['dbconfig']['db_manager'])===false) {
            // standard types
            switch ($type) {
                case "mysql":
                case "mysqli":
                    $my_db_manager = MysqliManager::class;
                    break;
                case "mssql":
                    $my_db_manager = SqlsrvManager::class;
                    break;
                default:
                    $my_db_manager = self::getManagerByType($type, false);
                    if (empty($my_db_manager)) {
                        LoggerManager::getLogger()->fatal("unable to load DB manager for: $type");
                        SpiceUtils::sugarDie("Cannot load DB manager");
                    }
            }
        } else {
            $my_db_manager = '\\SpiceCRM\\includes\\database\\' . $config['dbconfig']['db_manager'];
        }


        if (class_exists($my_db_manager)) {
            return new $my_db_manager($config);
        } else {
            return null;
        }
    }

    /**
     * Returns a reference to the DB object for instance $instanceName, or the default
     * instance if one is not specified
     *
     * @param string $instanceName optional, name of the instance
     * @return object DBManager instance
     * @throws Exception
     */
    public static function getInstance(string $instanceName = 'initial')
    {
        if (empty(self::$config['dbconfig'])) return null;

        static $count = 0, $old_count = 0;

        if (!isset(self::$instances[$instanceName])) {

            $count++;
            self::$instances[$instanceName] = self::getTypeInstance(self::$config['dbconfig']['db_type'], self::$config);
            if (!empty(self::$config['dbconfigoption'])) {
                self::$instances[$instanceName]->setOptions(self::$config['dbconfigoption']);
            }

            // set the current db name to determine if we are connected to the tenant db or to the

            self::$instances[$instanceName]->connect(self::$config['dbconfig'], true);
            self::$instances[$instanceName]->count_id = $count;
            self::$instances[$instanceName]->references = 0;
            self::$instances[$instanceName]->resetQueryCount();
        } else {
            $old_count++;
            self::$instances[$instanceName]->references = $old_count;
        }
        return self::$instances[$instanceName];
    }

    /**
     * disconnects the db instance with the given name, the other instances stay connected
     *
     * @param string $instanceName
     * @return false|void false when no instance of that name is connected
     */
    public static function disconnectInstance(string $instanceName)
    {
        if (!isset(self::$instances[$instanceName])) {
            return false;
        }
        self::$instances[$instanceName]->disconnect();
        unset(self::$instances[$instanceName]);
    }

    /**
     * Disconnect all DB connections in the system
     */
    public static function disconnectAll()
    {
        foreach (self::$instances as $instance) {
            $instance->disconnect();
        }
        self::$instances = [];
    }

    // TODO add hasInstance: boolean function

    /**
     * Get DB manager class name by type name
     *
     * For use in install
     * @param string $type
     * @param bool $validate Return only valid drivers or any?
     * @return string
     */
    public static function getManagerByType($type, $validate = true)
    {
        $drivers = self::getDbDrivers($validate);
        if (!empty($drivers[$type])) {
            return get_class($drivers[$type]);
        }
        return false;
    }

    /**
     * directories a db driver may live in, each mapped to the namespace psr-4 gives that directory
     *
     * the namespace used to be hardcoded to the include/ one for every directory scanned, so a driver placed
     * anywhere else could never be resolved - the custom/ entry below was affected by that too
     */
    private const DRIVER_DIRS = [
        'include/SpiceDictionary/database' => 'SpiceCRM\\includes\\SpiceDictionary\\database',
        'extensions/include/SpiceDictionary/database' => 'SpiceCRM\\extensions\\includes\\SpiceDictionary\\database',
        'custom/include/SpiceDictionary/database' => 'SpiceCRM\\custom\\includes\\SpiceDictionary\\database',
    ];

    /**
     * db types whose driver ships outside include/, mapped to the php extension each one needs
     *
     * the extensions directory is not part of every deployment, so "the extension is loaded" and "the driver
     * is present" are two independent conditions and have to be reported apart from one another
     */
    private const OPTIONAL_DRIVERS = [
        'pgsql' => 'pgsql',
        'oci8' => 'oci8',
    ];

    /**
     * reports, per optional db type, whether its php extension is loaded and whether its driver is deployed
     * @return array type => ['extension' => bool, 'driver' => bool]
     */
    public static function getDriverAvailability(): array
    {
        # validate false lists every driver whose file is present and whose class loads, regardless of extension
        $deployed = self::getDbDrivers(false);

        $availability = [];

        foreach (self::OPTIONAL_DRIVERS as $type => $extension) {
            $availability[$type] = [
                'extension' => extension_loaded($extension),
                'driver' => isset($deployed[$type]),
            ];
        }

        return $availability;
    }

    /**
     * Scan directory for valid DB drivers
     * @param string $dir
     * @param string $namespace namespace psr-4 maps that directory to
     * @param array $drivers
     * @param bool $validate Return only valid drivers or all of them?
     */
    protected static function scanDriverDir($dir, $namespace, &$drivers, $validate = true)
    {
        if (!is_dir($dir)) return;
        $scandir = opendir($dir);
        if ($scandir === false) return;
        while (($name = readdir($scandir)) !== false) {
            if (substr($name, -11) != "Manager.php") continue;
            if ($name == "DBManager.php") continue;
            // require_once("$dir/$name");
            $classname = '\\' . $namespace . '\\' . substr($name, 0, -4);
            if (!class_exists($classname)) continue;
            $driver = new $classname([]);
            if (!$validate || $driver->valid()) {
                if (empty($drivers[$driver->dbType])) {
                    $drivers[$driver->dbType] = [];
                }
                $drivers[$driver->dbType][] = $driver;
            }
        }

    }

    /**
     * Compares two drivers by priority
     * @param object $a
     * @param object $b
     * @return int
     * @internal
     */
    public static function _compareDrivers($a, $b)
    {
        return $b->priority - $a->priority;
    }

    /**
     * Get list of all available DB drivers
     * @param bool $validate Return only valid drivers or all of them?
     * @return array List of Db drivers, key - variant (mysql, mysqli), value - driver type (mysql, mssql)
     */
    public static function getDbDrivers($validate = true)
    {
        $drivers = [];

        foreach (self::DRIVER_DIRS as $dir => $namespace) {
            self::scanDriverDir($dir, $namespace, $drivers, $validate);
        }

        $result = [];
        foreach ($drivers as $type => $tdrivers) {
            if (empty($tdrivers)) continue;
            if (count($tdrivers) > 1) {
                usort($tdrivers, [__CLASS__, "_compareDrivers"]);
            }
            $result[$type] = $tdrivers[0];
        }
        return $result;
    }

    /**
     * Check if we have freeTDS driver installed
     * Invoked when connected to mssql. checks if we have freetds version of mssql library.
     * the response is put into a global variable.
     * @return bool
     */
    public static function isFreeTDS()
    {
        static $is_freetds = null;

        if ($is_freetds === null) {
            ob_start();
            phpinfo(INFO_MODULES);
            $info = ob_get_contents();
            ob_end_clean();

            $is_freetds = (strpos($info, 'FreeTDS') !== false);
        }

        return $is_freetds;
    }

}
