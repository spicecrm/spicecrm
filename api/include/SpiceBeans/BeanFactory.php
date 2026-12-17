<?php
/***** SPICE-SUGAR-HEADER-SPACEHOLDER *****/
namespace SpiceCRM\includes\SpiceBeans;

use SpiceCRM\includes\Logger\LoggerManager;
use SpiceCRM\includes\SpiceDictionary\SpiceDictionary;
use SpiceCRM\includes\SpiceDictionary\SpiceDictionaryDefinition;
use SpiceCRM\includes\SpiceDictionary\SpiceDictionaryDefinitions;
use SpiceCRM\includes\SugarObjects\SpiceConfig;

/**
 * Factory to create SpiceBeans
 * @api
 */
class BeanFactory
{
    protected static $loadedBeans = [];
    protected static $maxLoaded = 100;
    protected static $total = 0;
    protected static $loadOrder = [];
    protected static $touched = [];
    public static $hits = 0;

    /**
     * define systemmodules that can be loaded before all other modules are loaded from teh database
     *
     * @var string[][]
     */
    protected static $systemModules = [
        'EmailAddresses' => ['beanname' => 'EmailAddress'],
        'SchedulersJobs' => ['beanname' => 'SchedulerJob'],
        'SpiceACLObjects' => ['beanname' => 'SpiceACLObject'],
        'SpiceACLTerritories' => ['beanname' => 'SpiceACLTerritory'],
        'Trackers' => ['beanname' => 'Tracker'],
        'Users' => ['beanname' => 'User'],
        'Emails' => ['beanname' => 'Email'],
        'Mailboxes' => ['beanname' => 'Mailbox'],
        'TextMessages' => ['beanname' => 'TextMessage'],
        'UserPreferences' => ['beanname' => 'UserPreference'],
        'UserAbsences' => ['beanname' => 'UserAbsence'],
        'UserAccessLogs' => ['beanname' => 'UserAccessLog'],
        'CompanyCodes' => ['beanname' => 'CompanyCode'],
        'OrgUnits' => ['beanname' => 'OrgUnit'],
        'SystemTenants' => ['beanname' => 'SystemTenant'],
        'Currencies' => ['beanname' => 'Currency'],
        'UserAliases' => ['beanname' => 'UserAlias'],
    ];

    /**
     * Initializes the class names of the system modules.
     */
    private static function initSystemModules(): void
    {
        if (self::$systemModules['Users']['beanclass']) return;

        foreach (self::$systemModules as $moduleName => $beanInfo) {
            if(!SpiceDictionaryDefinitions::getInstance()->getDefinitionByName($beanInfo['beanname'])){
                unset(self::$systemModules[$moduleClass]);
                continue;
            }
            $customClass = "\\SpiceCRM\\custom\\modules\\{$moduleName}\\{$beanInfo['beanname']}";
            $extensionClass = "\\SpiceCRM\\extensions\\modules\\{$moduleName}\\{$beanInfo['beanname']}";
            $moduleClass = "\\SpiceCRM\\modules\\{$moduleName}\\{$beanInfo['beanname']}";
            if (class_exists($customClass)) {
                self::$systemModules[$moduleName]['beanclass'] = $customClass;
            } elseif (class_exists($extensionClass)) {
                self::$systemModules[$moduleName]['beanclass'] = $extensionClass;
            } elseif (class_exists($moduleClass)) {
                self::$systemModules[$moduleName]['beanclass'] = $moduleClass;
            } else {
                unset(self::$systemModules[$moduleClass]);
            }
        }
    }

    /**
     * allows setting the max loaded dynamically
     *
     * @param $max
     * @return void
     */
    public static function setMaxLoaded($max){
        self::$maxLoaded = $max;
    }

    /**
     * Returns a SpiceBean object by id. The Last 10 loaded beans are cached in memory to prevent multiple retrieves per request.
     * If no id is passed, a new bean is created.
     * @static
     * @param string $module
     * @param string $id
     * @param array $params A name/value array of parameters. Names: encode, deleted,
     *        If $params is boolean we revert to the old arguments (encode, deleted), and use $params as $encode.
     *        This will be changed to using only $params in later versions.
     * @param boolean $deleted @see SpiceBean::retrieve
     * @return SpiceBean
     */
    public static function getBean($module, $id = null, $params = [], $deleted = true)
    {
        // log when this function is called without
        if (is_array($params) && !key_exists('encode', $params) && !empty($id)) {
            LoggerManager::getLogger()->developer(['class' => __CLASS__ . "::" . __FUNCTION__ . "() was called for retrieve with id $id without encode value", 'backtrace' => debug_backtrace(DEBUG_BACKTRACE_IGNORE_ARGS)]);
        }

        // Check if params is an array, if not use old arguments
        if (isset($params) && !is_array($params)) {
            $params = ['encode' => $params];
        }

        // Pull values from $params array
        $encode = isset($params['encode']) ? $params['encode'] : false;
        $deleted = isset($params['deleted']) ? $params['deleted'] : $deleted;
        $relationships = isset($params['relationships']) ? $params['relationships'] : true;
        $forceRetrieve = isset($params['forceRetrieve']) ? $params['forceRetrieve'] : false;

        if (!isset(self::$loadedBeans[$module])) {
            self::$loadedBeans[$module] = [];
            self::$touched[$module] = [];
        }

        $beanClass = self::getBeanClass($module);
        $beanName = self::getBeanName($module);

        // if not found use the ones defined here as systemmodules
        self::initSystemModules();
        if (empty($beanName) && isset(self::$systemModules[$module])) {
            $beanClass = self::$systemModules[$module]['beanclass'];
            $beanName = self::$systemModules[$module]['beanname'];
        };

        // check that we have a bean name .. otherwise the module is unknown
        if (empty($beanName)) {
            LoggerManager::getLogger()->debug("Unable to instantiate bean of unknown module \"{$module}\".");
            return false;
        }

        // get the bean
        $bean = $beanClass && class_exists($beanClass) ? new $beanClass() : new SpiceBean();

        // get the module details and the definition id
        $moduleDetails = SpiceModules::getInstance()->getModuleDetails($module);
        if($moduleDetails['sysdictionarydefinition_id'] && $dict = new SpiceDictionaryDefinition($moduleDetails['sysdictionarydefinition_id'], false)) {
            $bean->_sysdictionarydefinition_id = $moduleDetails['sysdictionarydefinition_id'];
            $bean->_sysdictionarydefinition_name = $dict->name;
            $bean->_tablename = $dict->tablename;
        }

        // set the base params if not et in the implementation of the Bean
        if(!$bean->module_dir) $bean->module_dir = $module;
        if(!$bean->object_name) $bean->object_name = $beanName;

        // set the bean module
        $bean->_module = $module;
        $bean->_objectname = $beanName;
        // initialize the bean. Will load the vardefs
        $bean->initialize_bean();

        // set the table name (vardefs need to be loaded first as done in initialize_bean())
        if(!$bean->_tablename) $bean->_tablename = SpiceDictionary::getInstance()->getDefs($beanName)['table'] ?: strtolower($module);

        if (!empty($id)) {
            if ($forceRetrieve || empty(self::$loadedBeans[$module][$id])) {

                $result = $bean->retrieve($id, $encode, $deleted, $relationships);
                if ($result == null)
                    return FALSE;
                else
                    self::registerBean($module, $bean, $id);
            } else {
                self::$hits++;
                self::$touched[$module][$id]++;
                $bean = self::$loadedBeans[$module][$id];
            }
        }

        return $bean;
    }

    public static function moduleExists($moduleName)
    {
        return (($beanClass = self::getBeanName($moduleName)) !== false); //and class_exists( $beanClass );
    }

    public static function newBean($module)
    {
        return self::getBean($module);
    }

    public static function getBeanName(?string $module): string {
        return SpiceModules::getInstance()->getBeanName($module) ?? false;
    }

    /**
     * returns the object name a bean of the module would be built with, empty when the module has no bean at all
     *
     * @param string|null $module
     * @return string
     */
    public static function resolveBeanName(?string $module): string {
        $beanName = self::getBeanName($module);

        if (!empty($beanName)) return $beanName;

        // if not found use the ones defined here as systemmodules
        self::initSystemModules();

        return self::$systemModules[$module]['beanname'] ?? '';
    }

    public static function getBeanClass(?string $module): string {
        return SpiceModules::getInstance()->getBeanClassForModule($module) ?? false;
    }

    /**
     * Returns the object name / dictionary key for a given module. This should normally
     * be the same as the bean name, but may not for special case modules (ex. Case vs aCase)
     * @static
     * @param string $module
     * @return bool
     */
    public static function getObjectName($module)
    {
        return SpiceModules::getInstance()->getBeanName($module);
    }


    /**
     * @static
     * This function registers a bean with the bean factory so that it can be access from accross the code without doing
     * multiple retrieves. Beans should be registered as soon as they have an id.
     * @param string $module
     * @param SpiceBean $bean
     * @param bool|string $id
     * @return bool true if the bean registered successfully.
     */
    public static function registerBean($module, $bean, $id = false)
    {
        $config = SpiceConfig::getInstance()->config;
        $cacheEnabled = true; // ($config['system']['module_cache_enabled'] ?? false) == 1;

        if (!$cacheEnabled || empty(SpiceModules::getInstance()->getBeanName($module))) {
            return false;
        }

        if (!isset(self::$loadedBeans[$module]))
            self::$loadedBeans[$module] = [];

        //Do not double register a bean
        if (!empty($id) && isset(self::$loadedBeans[$module][$id]))
            return true;

        $index = "i" . (self::$total % self::$maxLoaded);
        //We should only hold a limited number of beans in memory at a time.
        //Once we have the max, unload the oldest bean.
        if (count(self::$loadOrder) >= self::$maxLoaded - 1) {
            for ($i = 0; $i < self::$maxLoaded; $i++) {
                if (isset(self::$loadOrder[$index])) {
                    $info = self::$loadOrder[$index];
                    //If a bean isn't in the database yet, we need to hold onto it.
                    if (!empty(self::$loadedBeans[$info['module']][$info['id']]->in_save)) {
                        self::$total++;
                    } //Beans that have been used recently should be held in memory if possible
                    else if (!empty(self::$touched[$info['module']][$info['id']]) && self::$touched[$info['module']][$info['id']] > 0) {
                        self::$touched[$info['module']][$info['id']]--;
                        self::$total++;
                    } else
                        break;
                } else {
                    break;
                }
                $index = "i" . (self::$total % self::$maxLoaded);
            }
            if (isset(self::$loadOrder[$index])) {
                unset(self::$loadedBeans[$info['module']][$info['id']]);
                unset(self::$touched[$info['module']][$info['id']]);
                unset(self::$loadOrder[$index]);
            }
        }

        if (!empty($bean->id))
            $id = $bean->id;

        if ($id) {
            self::$loadedBeans[$module][$id] = $bean;
            self::$total++;
            self::$loadOrder[$index] = ["module" => $module, "id" => $id];
            self::$touched[$module][$id] = 0;
        } else {
            return false;
        }
        return true;
    }

    /**
     * clear loaded beans
     */
    public static function clearLoadedBeans() {
        self::$loadedBeans = [];
    }
}
