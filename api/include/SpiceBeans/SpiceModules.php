<?php

namespace SpiceCRM\includes\SpiceBeans;

use Exception;
use SpiceCRM\includes\SpiceCache\SpiceCache;
use SpiceCRM\includes\SpiceDictionary\database\DBManagerFactory;
use SpiceCRM\includes\SpiceDictionary\SpiceDictionaryDefinitions;
use SpiceCRM\includes\SpiceDictionary\SpiceDictionaryDomains;
use SpiceCRM\includes\SpiceDictionary\SpiceDictionaryItems;
use SpiceCRM\modules\SpiceACL\SpiceACL;

/**
 * Class SpiceModules
 *
 * enables the loading of modules from the Database
 *
 * @package SpiceCRM\includes\SugarObjects
 */
class SpiceModules
{

    /**
     * for the singleton implementation
     *
     * @var
     */
    private static $instance = null;

    /**
     * the retrieved modules
     *
     * @var
     */
    public $modules = [];
    /**
     * @var array modules by dictionary id
     */
    private array $modulesByDictionaryId = [];

    /**
     * the domain id resolved per dictionary and field name, so a template shared by many modules is resolved once per request
     */
    private array $fieldDomainIds = [];

    /**
     * an associative array mapping the module id to the module name
     *
     * @var array
     */
    public $moduleMap = [];

    private $moduleList = [];

    private $beanList = [];

    private $beanClasses = [];

    private function __construct() {
        $this->loadModules();
    }

    private function __clone() {}

    /**
     * @return SpiceModules
     */
    public static function getInstance(): SpiceModules {
        if (self::$instance === null) {
            //set instance
            self::$instance = new self;
        }
        return self::$instance;
    }

    /**
     * @param false $forceReload necessary in repair database logic
     * @throws Exception
     */
    public function loadModules($forceReload = false): void {

        $cached = SpiceCache::get('spiceModules');

        if (!$cached || $forceReload) {

            $this->modules = [];
            $columns = ['id', 'acl', 'module', 'singular', 'bean', 'track', 'beanfile', 'duplicatecheck', 'favorites', 'visible', 'tagging', 'sysdictionarydefinition_id', 'acl_multipleusers', 'socket_disabled', 'icon', 'module_label', 'singular_label'];
            $modules = DBManagerFactory::getInstance()->query("SELECT ".implode(', ', $columns).", 'g' scope FROM sysmodules UNION ALL SELECT ".implode(', ', $columns).", 'c' scope FROM syscustommodules");
            while ($module = DBManagerFactory::getInstance()->fetchByAssoc($modules)) {
                $this->moduleList[$module['module']] = $module['module'];

                // keep the module with its original sysmodules id when a custom entry is found (important for acl module actions)
                if(!empty($this->modules[$module['module']]) && !empty($this->modules[$module['module']]['id'])) {
                    // keep the original id from sysmodules (ACL module actions compatibility)
                    $module['id'] = $this->modules[$module['module']]['id'];
                }

                // put to the map
                $this->moduleMap[$module['id']] = $module['module'];

                $module['audited'] = false;

                if (!empty($module['sysdictionarydefinition_id'])) {

                    $this->modulesByDictionaryId[$module['sysdictionarydefinition_id']] = $module;

                    $definition = SpiceDictionaryDefinitions::getInstance()->getDefinitionById($module['sysdictionarydefinition_id']);
                    $module['audited'] = $definition &&  $definition['audited'] == 1;
                }

                // put the array
                $this->modules[$module['module']] = $module;

                // if we have a bean try to load the beanfile, build it from the name or use the generic sugarbean
                if ($module['bean']) {
                    $this->beanList[$module['module']] = $module['bean'];


                    if($module['beanfile']) {
                        $this->beanClasses[$module['module']] = $module['beanfile'];
                    } else if (file_exists("custom/modules/{$module['module']}/{$module['bean']}.php")) {
                        $this->beanClasses[$module['module']] = '\\SpiceCRM\\custom\\modules\\' . $module['module'] . '\\' . $module['bean'];
                    } else if (file_exists("extensions/modules/{$module['module']}/{$module['bean']}.php")) {
                        $this->beanClasses[$module['module']] = '\\SpiceCRM\\extensions\\modules\\' . $module['module'] . '\\' . $module['bean'];
                    } else if (file_exists("modules/{$module['module']}/{$module['bean']}.php")) {
                        $this->beanClasses[$module['module']] = '\\SpiceCRM\\modules\\' . $module['module'] . '\\' . $module['bean'];
                    }
                }
            }

            $this->setWorkflowFlags();

            $cached = [
                'moduleMap' => $this->moduleMap,
                'moduleDetails' => $this->modules,
                'moduleList'    => $this->moduleList,
                'beanList'      => $this->beanList,
                'beanClasses'   => $this->beanClasses,
                'modulesByDictionaryId' => $this->modulesByDictionaryId
            ];

            SpiceCache::set('spiceModules', $cached);

        } else {
            $this->moduleMap = $cached['moduleMap'];
            $this->modules     = $cached['moduleDetails'];
            $this->moduleList  = $cached['moduleList'];
            $this->beanList    = $cached['beanList'];
            $this->beanClasses = $cached['beanClasses'];
            $this->modulesByDictionaryId = $cached['modulesByDictionaryId'];
        }

        $this->setGlobals($cached);
    }

    /**
     * flag every module that has an active workflow definition, only saves of these modules start workflows
     * @return void
     */
    private function setWorkflowFlags(): void
    {
        $db = DBManagerFactory::getInstance();
        $workflowModules = [];

        if ($db->tableExists('workflowdefinitions')) {
            $result = $db->query("SELECT DISTINCT workflowdefinition_module FROM workflowdefinitions WHERE is_active = 1 AND deleted = 0");
            while ($row = $db->fetchByAssoc($result)) {
                $workflowModules[$row['workflowdefinition_module']] = true;
            }
        }

        foreach ($this->modules as $moduleName => $module) {
            $this->modules[$moduleName]['workflow'] = isset($workflowModules[$moduleName]);
        }

        foreach ($this->modulesByDictionaryId as $definitionId => $module) {
            $this->modulesByDictionaryId[$definitionId]['workflow'] = isset($workflowModules[$module['module']]);
        }
    }

    /**
     * returns the sysmodule id of the module by name
     *
     * @param $moduleName
     * @return mixed
     */
    public function getModuleId($moduleName){
        return $this->modules[$moduleName]['id'];
    }

    /**
     * A getter for the module list.
     *
     * @return array
     * @throws Exception
     */
    /**
     * the module list reduced to the modules the current user may see, null as long as it was not built
     *
     * @var array|null
     */
    private ?array $userModuleList = null;

    /**
     * returns the module list reduced to the modules the current user holds an access right on, built once per request
     *
     * @return array
     */
    public function getUserModuleList(): array {
        if ($this->userModuleList !== null) return $this->userModuleList;

        if (empty($this->modules)) {
            $this->loadModules();
        }

        $spiceACL = SpiceACL::getInstance();

        # built from the unfiltered module details rather than from moduleList, which filterModuleList prunes in place -
        # the reduced list has to be the same no matter what else already ran in the request
        $this->userModuleList = [];
        foreach (array_keys($this->modules) as $module) {
            if (!$spiceACL || $spiceACL->hasAnyModuleAccess($module)) $this->userModuleList[$module] = $module;
        }

        return $this->userModuleList;
    }

    public function getModuleList(): array {
        if (empty($this->moduleList)) {
            $this->loadModules();
        }

        return $this->moduleList;
    }

    /**
     * Returns the module name of a bean.
     *
     * @param string $beanName
     * @return string|null
     */
    public function getModuleName(string $beanName): ?string {
        $moduleNamesArray = array_flip($this->beanList);

        return $moduleNamesArray[$beanName] ?? null;
    }

    /**
     * gets the module name by the definition id
     *
     * @param $definitionId
     * @return ?string
     */
    public function getModuleByDictionaryDefinitionId($definitionId): ?string
    {
        return !$this->modulesByDictionaryId[$definitionId] ? null : $this->modulesByDictionaryId[$definitionId]['module'];
    }

    /**
     * get module details by dictionary definition id
     * @param string $definitionId
     * @return array|null
     */
    public function getModuleDetailsByDictionaryDefinitionId(string $definitionId): ?array
    {
        return $this->modulesByDictionaryId[$definitionId];

    }

    /**
     * Returns the module details
     *
     * @param string|null $modulename
     * @param string|null $moduleId
     * @return array|null
     */
    public function getModuleDetails(?string $modulename = null, ?string $moduleId = null): ?array
    {
        if($modulename) {
            return $this->modules[$modulename] ?: [];
        } else if ($moduleId){
            return $this->modules[$this->moduleMap[$moduleId]] ?: [];
        } else {
            return [];
        }
    }

    /**
     * check if a module exists
     *
     * @param string $modulename
     * @return bool|null
     */
    public function moduleExists(string $modulename): ?bool{
        return isset($this->modules[$modulename]);
    }

    /**
     * A getter for the bean list.
     *
     * @return array
     * @throws Exception
     */
    public function getBeanList(): array {
        if (empty($this->beanList)) {
            $this->loadModules();
        }

        return $this->beanList;
    }

    /**
     * Returns the bean name of a module.
     *
     * @param string $moduleName
     * @return string|null
     */
    public function getBeanName(?string $moduleName): ?string {
        return $this->beanList[$moduleName] ?? null;
    }

    /**
     * Setter for the bean list.
     *
     * @param array $beanList
     */
    public function setBeanList(array $beanList): void {
        $this->beanList = $beanList;
    }

    /**
     * A getter for the bean classes.
     *
     * @return array
     * @throws Exception
     */
    public function getBeanClasses(): array {
        if (empty($this->beanClasses)) {
            $this->loadModules();
        }

        return $this->beanClasses;
    }

    /**
     * Returns the bean class for a module.
     *
     * @param string $beanModule
     * @return string|null
     */
    public function getBeanClassForModule(?string $beanModule): ?string {
        return $this->beanClasses[$beanModule] ?? null;
    }

    /**
     * Returns the bean class for a bean name.
     *
     * @param string $beanName
     * @return string|null
     */
    public function getBeanClassForBeanName(string $beanName): ?string {
        return $this->getBeanClassForModule($this->getModuleName($beanName));
    }

    /**
     * Setter for a bean class.
     *
     * @param string $module
     * @param string $value
     */
    public function setBeanClass(string $module, string $value): void {
        $this->beanClasses[$module] = $value;
    }

    /**
     * returns if the tagging is active for a module, which it is when the field tags of its dictionary has the domain tags; the column sysmodules.tagging is deprecated and no longer read
     *
     * @param string $module
     * @return bool
     * @throws Exception when the dictionary items or domains cannot be loaded
     */
    public function taggingActive(string $module): bool
    {
        $definitionId = $this->modules[$module]['sysdictionarydefinition_id'] ?? null;
        $tagsDomain = SpiceDictionaryDomains::getInstance()->getDomainByName('tags');

        if (empty($definitionId) || !$tagsDomain) return false;

        return $this->getFieldDomainId($definitionId, 'tags') === $tagsDomain['id'];
    }

    /**
     * returns the domain id of the item that defines the named field of a dictionary in the end, following its templates the way the dictionary is built: global items in sequence, then custom ones
     *
     * @param string $dictionaryId
     * @param string $fieldName
     * @return string|null
     * @throws Exception when the dictionary items cannot be loaded
     */
    private function getFieldDomainId(string $dictionaryId, string $fieldName): ?string
    {
        if (array_key_exists($dictionaryId . '.' . $fieldName, $this->fieldDomainIds)) return $this->fieldDomainIds[$dictionaryId . '.' . $fieldName];

        $items = SpiceDictionaryItems::getInstance()->getItemsForDictionary($dictionaryId);
        $domainId = null;

        foreach (['g', 'c'] as $scope) {
            foreach (array_filter($items, fn(array $item): bool => ($item['scope'] ?? 'g') == $scope) as $item) {
                if (!empty($item['sysdictionary_ref_id'])) {
                    $domainId = $this->getFieldDomainId($item['sysdictionary_ref_id'], $fieldName) ?? $domainId;
                } elseif ($item['name'] == $fieldName) {
                    $domainId = $item['sysdomaindefinition_id'];
                }
            }
        }

        return $this->fieldDomainIds[$dictionaryId . '.' . $fieldName] = $domainId;
    }

    /**
     * Removes a module from the modules list.
     *
     * @param string $module
     */
    public function unsetModule(string $module): void {
        unset($this->moduleList[$module]);
    }

    /**
     * Sets the values for the global variables.
     * Left for backwards compatibility.
     */
    private function setGlobals($cached): void {
        global $moduleList, $beanList, $beanClasses;

        $moduleList  = $cached['moduleList'];
        $beanList    = $cached['beanList'];
        $beanClasses = $cached['beanClasses'];
    }

}
