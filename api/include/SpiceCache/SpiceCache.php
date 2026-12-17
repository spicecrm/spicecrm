<?php
/***** SPICE-HEADER-SPACEHOLDER *****/

namespace SpiceCRM\includes\SpiceCache;

use SpiceCRM\includes\SugarObjects\SpiceConfig;

/**
 * Sugar Cache manager
 * @api
 */
class SpiceCache
{
    const EXTERNAL_CACHE_NULL_VALUE = "SPICE_CACHE_NULL";

    /**
     * the default cache instance
     *
     * @var
     */
    protected static $_cacheInstance;

    /**
     * the temporary memory cache instance
     *
     * @var
     */
    protected static $_memoryCacheInstance;

    /**
     * @var true if the cache has been reset during this request, so we no longer return values from
     *      cache until the next reset
     */
    public static $isCacheReset = false;

    private function __construct()
    {
    }

    /**
     * initializes the cache in question
     *
     * either pulls the cache class to be used from the config or by default instantiates a memory cache
     */
    protected static function _init()
    {
        $spice_config = SpiceConfig::getInstance()->config;
        if (isset($spice_config['cache']) &&  isset($spice_config['cache']['class'])) {
            $cacheClassFileName = "SpiceCRM\includes\SpiceCache\\{$spice_config['cache']['class']}" ;
            self::$_cacheInstance = new $cacheClassFileName();
        } else {
            self::$_cacheInstance = new SpiceCacheFile();
        }

    }

    /**
     * to be used when the cache dir has changed
     * @return void
     */
    public static function reinitialize(): void
    {
        self::_init();
    }

    /**
     * Returns the instance of the SpiceCacheAbstract object, cooresponding to the external
     * cache being used.
     */
    public static function instance()
    {
        if (!is_subclass_of(self::$_cacheInstance, 'SpiceCRM\includes\SpiceCache\SpiceCacheAbstract')) {
            self::_init();
        }

        return self::$_cacheInstance;
    }

    /**
     * Returns the instance of the SpiceCacheAbstract object, cooresponding to the external
     * cache being used.
     */
    public static function memoryInstance()
    {
        if (!self::$_memoryCacheInstance) {
            self::$_memoryCacheInstance = new SpiceCacheMemory();
        }

        return self::$_memoryCacheInstance;
    }

    /**
     * set values to the cache
     *
     * @param $key
     * @param $value
     * @param $ttl
     * @return void
     */
    public static function set($key, $value, $ttl = null)
    {
        // check if we shoudl write the cache at all
        if(SpiceConfig::getInstance()->get('cache.external_cache_disabled')) return;

        // returen the item
        SpiceCache::instance()->set($key, $value, $ttl);
    }

    /**
     * get values from the cache
     *
     * @param $key
     * @return mixed
     */
    public static function get($key)
    {
        return SpiceConfig::getInstance()->get('cache.external_cache_disabled') ? false : SpiceCache::instance()->$key;
    }

    /**
     * returns all currently held keys in the cache
     *
     * @return mixed
     */
    public static function getKeys(){
        return SpiceCache::instance()->__getKeys();
    }

    /**
     * deletes one key by the given name
     *
     * @return mixed
     */
    public static function getByKey($key){
        return SpiceCache::instance()->__deleteKeyDirect($key);
    }


    /**
     * deletes one key by the given name
     *
     * @return mixed
     */
    public static function deleteByKey($key){
        return SpiceCache::instance()->__deleteKeyDirect($key);
    }

    /**
     * separate call to create a memory instance and cache some values there in a memory cahce instance
     *
     * @param $key
     * @param $value
     * @param $ttl
     * @return void
     */
    public static function setMemory($key, $value, $ttl = null)
    {
        SpiceCache::memoryInstance()->set($key, $value, $ttl);
    }

    /**
     * get function for the memory instance
     *
     * @param $key
     * @return mixed|null
     */
    public static function getMemory($key)
    {
        return SpiceCache::memoryInstance()->$key;
    }

    /**
     * moved into the class as static function
     * ToDo: check if this is still needed int his form
     *
     * @param $key
     */
    public static function clear($key)
    {
        unset(self::instance()->$key);
    }
}
