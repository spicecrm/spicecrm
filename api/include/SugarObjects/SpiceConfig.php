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

namespace SpiceCRM\includes\SugarObjects;

use Exception;
use SpiceCRM\includes\ErrorHandlers\DatabaseException;
use SpiceCRM\includes\SpiceCache\SpiceCache;
use SpiceCRM\includes\SpiceDictionary\database\DBManagerFactory;
use SpiceCRM\includes\SpiceSession\SpiceSession;
use SpiceCRM\includes\utils\SecurityUtils;
use SpiceCRM\includes\utils\SpiceArray;

/**
 * Config manager
 * @api
 */
class SpiceConfig
{
    /**
     * marks a value of the config table that is stored encrypted, e.g. a password the config editor saves for an encrypted item
     */
    private const ENCRYPTED_VALUE_PREFIX = 'enc:';

    var $_cached_values = [];

    private static $instance = null;

    /**
     * holds the config
     *
     * @var array
     */
    public $config = [];

    /**
     * set to true in the installation process
     *
     * @var bool
     */
    public $installing = false;


    private function __construct() {}
    private function __clone() {}
    public function __wakeup() {}
    /**
     * @return SpiceConfig
     */
    static function getInstance()
    {
        if (self::$instance === null) {

            //set instance
            self::$instance = new self;
            self::$instance->loadConfigFiles();
            self::$instance->loadConfigFromDB();
            self::$instance->mappingBWC();
        }
        return self::$instance;
    }

    /**
     * gets a single record
     *
     * @param $key
     * @param $default
     * @return mixed|null
     */
    public function get($key, $default = null)
    {
        $value = SpiceArray::staticGet($this->config, $key, $default);
        return $value ? $value : $default;
    }


    /**
     * writes an entry to the db config and if exists updates it
     *
     * @param $category
     * @param $name
     * @param $value
     * @return true
     * @throws DatabaseException
     */
    public function set($category, $name, $value)
    {
        if(isset($this->config[$category][$name])){
            DBManagerFactory::getInstance()->query("UPDATE config SET value = '{$value}' WHERE category = '{$category}' AND name = '{$name}'");
        } else {
            DBManagerFactory::getInstance()->query("INSERT INTO config (category, name, value) VALUES ('{$category}','{$name}','{$value}')");
        }

        // reload and force rebuild
        $this->loadConfigFromDB(true);

        return true;
    }

    /**
     * deletes an entry from the config if the entry exists
     *
     * @param $category
     * @param $name
     * @param $value
     * @return bool
     * @throws DatabaseException
     */
    public function delete($category, $name, $value){
        if(isset($this->config[$category][$name])){
            DBManagerFactory::getInstance()->query("DELETE * FROM config WHERE category = '{$category}' AND name = '{$name}'");
            // reload and force rebuild
            $this->loadConfigFromDB(true);
            return true;
        }

        return false;
    }

    public function configExists()
    {
        return $this->config !== [];
    }

    /**
     * @return Array
     */
    protected function loadConfigFiles()
    {
        $spice_config = [];
        if (is_file('config.php')) {
            include('config.php'); // provides \SpiceCRM\includes\SugarObjects\SpiceConfig::getInstance()->config
        } else {
            return;
        }

        // load up the config_override.php file.  This is used to provide default user settings
        if (is_file('config_override.php')) {
            include('config_override.php');
        }

        // BWC with sugar_config
        if(isset($sugar_config) && is_array($sugar_config)){
            $spice_config = array_merge($spice_config, $sugar_config);
        }

        // set the config
        $this->config = $spice_config;

        // set the session Dir
        if (!empty($this->config['session_dir'])) {
            session_save_path($this->config['session_dir']);
        }

        // register a custom session handler if configured, e.g. a non-locking Redis backed
        // handler that lets concurrent requests against the same session id run in parallel
        // instead of queueing behind PHP's default file based session locking
        SpiceSession::register();

    }

    /**
     * @return bool
     * @throws Exception
     */
    private function loadConfigFromDB($forceReload = false)
    {
        // check that a config exists
        if (!$this->configExists()) return false;

        $dbconfig = SpiceCache::get('dbconfig');
        if($forceReload || !$dbconfig) {
            $dbconfig = [];
            // load the config
            $db = DBManagerFactory::getInstance();
            if ($db) {
                $result = $db->query("SELECT * FROM config");
                while ($configEntry = $db->fetchByAssoc($result)) {
                    $dbconfig[$configEntry['category']][$configEntry['name']] = $this->convertValue($configEntry['value']);
                }
            }

            SpiceCache::set('dbconfig', $dbconfig);
        }

        // merge the configs, an encrypted value is decrypted only here so the cache keeps the ciphertext
        foreach ( $dbconfig as $catName => $category )
            foreach ( $category as $varName => $var )
                $this->config[$catName][$varName] = $this->decryptValue($var);

        return true;
    }

    /**
     * the value as it is stored in the config table for an encrypted setting: encrypted with the system passphrase and marked as encrypted
     * @param string $value
     * @return string
     * @throws Exception when no passphrase is configured
     */
    public static function encryptValue(string $value): string
    {
        return self::ENCRYPTED_VALUE_PREFIX . SecurityUtils::encrypt($value);
    }

    /**
     * the plain value of a config table value, decrypting a value stored by encryptValue()
     * @param mixed $value
     * @return mixed
     * @throws Exception when no passphrase is configured
     */
    private function decryptValue(mixed $value): mixed
    {
        if (!is_string($value) || !str_starts_with($value, self::ENCRYPTED_VALUE_PREFIX)) return $value;

        return SecurityUtils::decrypt(substr($value, strlen(self::ENCRYPTED_VALUE_PREFIX)));
    }

    /**
     * returns the spicecrm version nummer stored in package.json located in the root folder of the instance
     * @return mixed|string
     */
    public static function getSystemVersion(){
        if($text = file_get_contents('../package.json')){
            if($package = json_decode($text)){
                return $package->version;
            }
        }
        return '';
    }

    /**
     * handle BWC for version property
     * new is system.version
     * @return void
     */
    public function getVersion(){
        if(empty($this->config['system']['version'] && !empty($this->config['version']))){
            $this->config['system']['version'] = $this->config['version'];
        }
        return $this->config['system']['version'];
    }


    /**
     * db values will all be strings....
     * make sure a "true" will be set as a boolean
     * make sure a "1" will be set as an integer
     * @return void
     */
    public function convertValue($value){
        switch($value){
            case 'true':
                $value = true;
                break;
            case 'false':
                $value = false;
                break;
            case '1':
                $value = 1;
                break;
            case '0':
                $value = 0;
                break;
        }
        return $value;
    }


    /**
     * reloads the complete config
     */
    function reloadConfig($force = false){
        $this->loadConfigFiles();
        $this->loadConfigFromDB($force);
        self::$instance->mappingBWC();
    }

    function mappingBWC() {
        if ( isset( $this->config['default_preferences']['datef'] )) $this->config['default_date_format'] = $this->config['default_preferences']['datef'];
        if ( isset( $this->config['default_preferences']['timef'] )) $this->config['default_time_format'] = $this->config['default_preferences']['timef'];
        if ( isset( $this->config['default_preferences']['export_charset'] )) $this->config['default_export_charset'] = $this->config['default_preferences']['export_charset'];
        if ( isset( $this->config['default_preferences']['locale_name_format'] )) $this->config['default_locale_name_format'] = $this->config['default_preferences']['locale_name_format'];
        if ( isset( $this->config['default_preferences']['dec_sep'] )) $this->config['default_decimal_seperator'] = $this->config['default_preferences']['dec_sep'];
        if ( isset( $this->config['default_preferences']['num_grp_sep'] )) $this->config['default_number_grouping_seperator'] = $this->config['default_preferences']['num_grp_sep'];
        if ( isset( $this->config['default_preferences']['currency_significant_digits'] )) $this->config['default_currency_significant_digits'] = $this->config['default_preferences']['currency_significant_digits'];
        if ( isset( $this->config['default_preferences']['currency'] )) $this->config['default_currency'] = $this->config['default_preferences']['currency'];
    }

}

