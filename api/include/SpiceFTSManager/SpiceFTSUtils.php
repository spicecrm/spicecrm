<?php
/***** SPICE-HEADER-SPACEHOLDER *****/
namespace SpiceCRM\includes\SpiceFTSManager;

use SpiceCRM\includes\Logger\LoggerManager;
use SpiceCRM\includes\SpiceBeans\BeanFactory;
use SpiceCRM\includes\SpiceBeans\SpiceModules;
use SpiceCRM\includes\SpiceCache\SpiceCache;
use SpiceCRM\includes\SpiceDictionary\database\DBManagerFactory;
use SpiceCRM\includes\SugarObjects\SpiceConfig;
use SpiceCRM\includes\utils\SpiceUtils;

class SpiceFTSUtils
{
    static $standardFields = [
        'id' => [
            'type' => 'keyword',
            'index' => true
        ],
        'summary_text' => [
            'type' => 'text'
        ],
        'related_ids' => [
            'type' => 'keyword',
            'index' => true
        ],
        /**
         * for the parent ids .. especiallly used for the ativities but can be used for other related searches as well
         */
        'parent_ids' => [
            'type' => 'keyword',
            'index' => true
        ],
        'assigned_user_name' => [
            'type' => 'text'
        ],
        'assigned_user_id' => [
            'type' => 'keyword',
            'index' => true
        ],
        'assigned_orgunit_name' => [
            'type' => 'text'
        ],
        'assigned_orgunit_id' => [
            'type' => 'keyword',
            'index' => true
        ],
        'modified_by_name' => [
            'type' => 'text'
        ],
        'modified_user_id' => [
            'type' => 'keyword',
            'index' => true
        ],
        'created_by_name' => [
            'type' => 'text'
        ],
        'created_by' => [
            'type' => 'keyword',
            'index' => true
        ],
        'is_inactive' => [
            'type' => 'keyword',
            'index' => true
        ],
        'date_entered' => [
            'type' => 'date',
            'index' => false,
            'format' => 'yyyy-MM-dd HH:mm:ss||yyyy-MM-dd||epoch_millis'
        ],
        'date_modified' => [
            'type' => 'date',
            'index' => false,
            'format' => 'yyyy-MM-dd HH:mm:ss||yyyy-MM-dd||epoch_millis'
        ],
        'tags' => [
            'type' => 'text',
            'index' => true,
            'aggregate' => true,
            'suggest' => true,
            'search'=> true,
            'analyzer' => 'spice_ngram'
        ],
        '_location' => [
            'type' => 'geo_point'
        ],
        /** for the territorymanagement */
        'spiceacl_primary_territory' => [
            'type' => 'keyword',
            'index' => true
        ],
        'spiceacl_territories_hash' => [
            'type' => 'keyword',
            'index' => true
        ],
        '_systemtenant_id' => [
            'type' => 'keyword',
            'index' => true
        ],
    ];

    /**
     * in request copy of the ftsBeanIndexProperties cache entry, null until it has been read
     */
    private static ?array $indexProperties = null;

    /**
     * in request copy of the ftsBeanIndexSettings cache entry, null until it has been read
     */
    private static ?array $indexSettings = null;

    static function checkElastic(){
        $handler = new ElasticHandler();
        return $handler->query('GET', '')->getJsonResponseWithoutHeader(false);
    }

    /**
     * drops the in request copies of the fts caches, to be called whenever the underlying cache entries are cleared
     */
    public static function resetRuntimeCaches(): void
    {
        self::$indexProperties = null;
        self::$indexSettings = null;
    }

    /**
     * retrievs and returns the index properties
     *
     * @param $module
     * @param bool $overrideCache
     * @return array|bool|mixed
     */
    static function getBeanIndexProperties($module, $overrideCache = false)
    {
        //catch installation process and abort. table sysfts will not exist at the point during installation
        if (SpiceConfig::getInstance()->installing) return false;

        # the cache entry holds every module, so it is read and unserialized once per request instead of once per lookup
        if (self::$indexProperties === null) {
            self::$indexProperties = SpiceCache::get('ftsBeanIndexProperties') ?: [];
        }
        if (!$overrideCache && isset(self::$indexProperties[$module])) {
            return self::$indexProperties[$module];
        } else {

            $moduleProperties = SpiceFTSHandler::getInstance()->modules[$module];
            if ($moduleProperties) {
                # an empty or malformed ftsfields column decodes to null, so normalize before appending or iterating
                $modulePropertiesarray = json_decode(html_entity_decode($moduleProperties['ftsfields']), true) ?: [];
                $seed = BeanFactory::getBean($module);

                // ensure the is_inactive field is properly set in the index parameters
                if ($seed && isset($seed->field_defs['is_inactive'])) {
                    $id =  SpiceUtils::createGuid();
                    $modulePropertiesarray[] = [
                        'id' => $id,
                        'fieldid' => $id,
                        'fieldname' => 'is_inactive',
                        'indexfieldname' => 'is_inactive',
                        'indextype' => 'keyword',
                        'search' => false,
                        'index' => true,
                        'enablesort' => true,
                        'path' => "root:$module::field:is_inactive" // build the path to get metadata
                    ];
                }

                foreach ($modulePropertiesarray as $modulePropertyIndex => $moduleProperty) {
                    $modulePropertiesarray[$modulePropertyIndex]['indexfieldname'] = isset($moduleProperty['indexedname']) ? $moduleProperty['indexedname'] : SpiceFTSUtils::getFieldIndexName($seed, $moduleProperty['path']);
                    $modulePropertiesarray[$modulePropertyIndex]['metadata'] = SpiceFTSUtils::getFieldIndexParams($seed, $moduleProperty['path']);
                }

                $seed = BeanFactory::getBean($module);
                if ($seed && method_exists($seed, 'add_fts_metadata')) {
                    $addFields = $seed->add_fts_metadata();
                    foreach ($addFields as $addFieldName => $addField) {
                        $modulePropertiesarray[] = [
                            'fieldid' => SpiceUtils::createGuid(),
                            'fieldname' => $addFieldName,
                            'indexfieldname' => $addFieldName,
                            'search' => $addField['search'],
                            'indextype' => $addField['type'] == 'string' ? 'text' : $addField['type'],
                            'aggregate' => $addField['aggregate'],
                            'aggregatesize' => $addField['aggregatesize']
                        ];
                    }
                }

                // cache the values
                self::$indexProperties[$module] = $modulePropertiesarray;
                SpiceCache::set('ftsBeanIndexProperties', self::$indexProperties);

                return $modulePropertiesarray;
            } else {
                self::$indexProperties[$module] = false;
                SpiceCache::set('ftsBeanIndexProperties', self::$indexProperties);
            }
        }

        return false;
    }

    /**
     * returns the index properties
     *
     * @param $module
     * @return bool|mixed
     */
    static function getBeanIndexSettings($module)
    {
        //BEGIN CR1000190
        if( SpiceConfig::getInstance()->installing) return false;


        # the cache entry holds every module, so it is read and unserialized once per request instead of once per lookup
        if (self::$indexSettings === null) {
            self::$indexSettings = SpiceCache::get('ftsBeanIndexSettings') ?: [];
        }

        if (isset(self::$indexSettings[$module]['settings'])) {
            return self::$indexSettings[$module]['settings'];
        } else {
            $moduleProperties = SpiceFTSHandler::getInstance()->modules[$module];
            if ($moduleProperties) {
                // add to cache
                self::$indexSettings[$module]['settings'] = json_decode(html_entity_decode($moduleProperties['settings']), true);
                SpiceCache::set('ftsBeanIndexSettings', self::$indexSettings);
                return self::$indexSettings[$module]['settings'];
            } else {
                self::$indexSettings[$module]['settings'] = false;
                SpiceCache::set('ftsBeanIndexSettings', self::$indexSettings);
            }
        }

        return false;
    }

    static function getFieldIndexName($bean, $path)
    {
        $pathRecords = explode('::', $path);
        $valueBean = null;
        $fieldName = '';
        foreach ($pathRecords as $pathRecord) {
            $pathRecordDetails = explode(':', $pathRecord);
            switch ($pathRecordDetails[0]) {
                case 'root':
                    $valueBean = $bean;
                    break;
                case 'link':
                    $fieldName = !empty($fieldName) ? $fieldName . '->' . $pathRecordDetails[2] : $pathRecordDetails[2];
                    if ($valueBean) {
                        if($valueBean->load_relationship($pathRecordDetails[2])){
                            $valueBean = BeanFactory::getBean($valueBean->{$pathRecordDetails[2]}->getRelatedModuleName());
                        } else {
                            LoggerManager::getLogger()->fatal(__CLASS__. '::'.__FUNCTION__.'() Could not load '.$pathRecordDetails[2]. ' for '.get_class($valueBean));
                        }
                    }
                    break;
                case 'field':
                    $fieldName = !empty($fieldName) ? $fieldName . '->' . $pathRecordDetails[1] : $pathRecordDetails[1];
                    break;
            }
        }
        return $fieldName;
    }

    static function getFieldIndexParams($bean, $path)
    {
        $pathRecords = explode('::', $path);
        $valueBean = null;
        $fieldData = [];
        foreach ($pathRecords as $pathRecord) {
            $pathRecordDetails = explode(':', $pathRecord);
            switch ($pathRecordDetails[0]) {
                case 'root':
                    if (!$bean)
                        $valueBean = BeanFactory::getBean($pathRecordDetails[1]);
                    else
                        $valueBean = $bean;
                    break;
                case 'link':
                    if($valueBean && $valueBean->load_relationship($pathRecordDetails[2])){
                        $valueBean = BeanFactory::getBean($valueBean->{$pathRecordDetails[2]}->getRelatedModuleName());
                    }
                    else {
                        LoggerManager::getLogger()->fatal(__CLASS__. '::'.__FUNCTION__.'() Could not load '.$pathRecordDetails[2]. " for {$valueBean->_module}::{$valueBean->id}");
                    }
                    break;
                case 'field':
                    $fieldData = $valueBean->field_defs[$pathRecordDetails[1]];
                    break;
            }
        }
        return $fieldData;
    }

    static function getActivityModules($scope = 'Activities')
    {
        // check if we have cached values with Activities scope
        $cached = SpiceCache::get('ftsActivityModules'.$scope);
        if($cached) return $cached;

        $modules = [];

        foreach (SpiceFTSHandler::getInstance()->modules as $moduleProperty) {
            $moduleSettings = json_decode(html_entity_decode($moduleProperty['settings']), true);
            if ($moduleSettings[strtolower($scope) . 'search']) {
                // check if module is loaded (because of core/more edition)
                if(in_array($moduleProperty['module'], SpiceModules::getInstance()->getModuleList())) {
                    $modules[$moduleProperty['module']] = [
                        'settings' => $moduleSettings,
                        'ftsfields' => json_decode(html_entity_decode($moduleProperty['ftsfields']), true),
                    ];
                }
            }
        }

        // set the cache with Activities scope
        SpiceCache::set('ftsActivityModules'.$scope, $modules);

        return $modules;
    }

    static function getTimelineModules()
    {
        // check if we have cached values
        $cached = SpiceCache::get('ftsTimelineModules');
        if($cached) return $cached;

        $modules = [];

        foreach (SpiceFTSHandler::getInstance()->modules as $moduleProperty) {
            $moduleSettings = json_decode(html_entity_decode($moduleProperty['settings']), true);
            if ($moduleSettings['timelinesearch']) {
                // check if module is loaded (because of core/more edition)
                if(in_array($moduleProperty['module'], SpiceModules::getInstance()->getModuleList())) {
                    $modules[$moduleProperty['module']] = [
                        'settings' => $moduleSettings,
                        'ftsfields' => json_decode(html_entity_decode($moduleProperty['ftsfields']), true),
                    ];
                }
            }
        }

        // set the cache
        SpiceCache::set('ftsTimelineModules',$modules);

        return $modules;
    }

    static function getCalendarModules()
    {
        // check if we have cached values
        $cached = SpiceCache::get('ftsCalendarModules');
        if($cached) return $cached;

        $db = DBManagerFactory::getInstance();
        $modules = [];

        foreach (SpiceFTSHandler::getInstance()->modules as $moduleProperty) {
            $moduleSettings = json_decode(html_entity_decode($moduleProperty['settings']), true);
            if ($moduleSettings['calendarsearch'] && SpiceFTSHandler::getInstance()->indexInitialized($moduleProperty['module'])) {
                $modules[$moduleProperty['module']] = [
                    'settings' => $moduleSettings,
                    'ftsfields' => json_decode(html_entity_decode($moduleProperty['ftsfields']), true),
                ];
            }
        }


        // set the cache
        SpiceCache::set('ftsCalendarModules',$modules);

        return $modules;
    }

    static function getIndexNameForModule($module)
    {
        $handler = new ElasticHandler();
        $indexPrefix = $handler->indexPrefix;
        return $indexPrefix . strtolower($module);
    }

    /**
     *
     * fts internally uses a setign that stores how fields are addresses. this can be a string value like "root:Contacts::link:Contacts:accounts::field:industry" that indicates how the field is found.
     *
     * This helper function resolves this by exploding the structure and returning the module and the fieldname for the given path
     *
     * @param $path the path to the field
     */
    static function getDetailsForField($path)
    {
        $pathRecords = explode('::', $path);
        if (count($pathRecords) > 2)
            $pathRecords = array_slice($pathRecords, count($pathRecords) - 2, 2);

        $module = '';
        $field = '';
        foreach ($pathRecords as $pathRecord) {
            $pathRecordDetails = explode(':', $pathRecord);
            switch ($pathRecordDetails[0]) {
                case 'root':
                    $module = $pathRecordDetails[1];
                    break;
                case 'link':
                    $seed = BeanFactory::getBean($pathRecordDetails[1]);
                    if($seed && $seed->load_relationship($pathRecordDetails[2])){
                        $module = $seed->{$pathRecordDetails[2]}->getRelatedModuleName();
                    }
                    break;
                case 'field':
                    $field = $pathRecordDetails[1];
                    break;

            }
        }

        return ['module' => $module, 'field' => $field];
    }
}
