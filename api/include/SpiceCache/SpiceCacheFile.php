<?php
/***** SPICE-HEADER-SPACEHOLDER *****/

namespace SpiceCRM\includes\SpiceCache;

use Exception;
use SpiceCRM\includes\SugarObjects\SpiceConfig;
use SpiceCRM\includes\TimeDate;
use SpiceCRM\modules\SystemTenants\SystemTenant;

class SpiceCacheFile extends SpiceCacheAbstract
{

    protected $_cacheDirectory = 'cache';

    /**
     * @var bool true if the cache has changed and needs written to disk
     */
    protected $_cacheChanged = false;

    /**
     * @see SpiceCacheAbstract::$_priority
     */
    protected $_priority = 990;

    /**
     * @see SpiceCacheAbstract::__construct()
     *
     * For this backend, we'll read from the SpiceCacheFile::_cacheFileName file into
     * the SpiceCacheFile::$localCache array.
     */
    public function __construct()
    {
        parent::__construct();
        $this->_cacheDirectory = self::getCacheDirectory();

        // if the cache directory is not here create it
        if(str_starts_with($this->_cacheDirectory, 'cache') && !is_dir($this->_cacheDirectory)){
            mkdir($this->_cacheDirectory, 0777, true);
        }
    }

    /**
     * get cache directory
     * @return string
     */
    public static function getCacheDirectory(): string
    {
        $dir = 'cache';

        switch (SpiceConfig::getInstance()->get('cache.file_location')){
            case 'systemdir':
                $dir = sys_get_temp_dir();
        }

        if (!empty(SystemTenant::$currentTenantID)) {
            $dir .= DIRECTORY_SEPARATOR . 'tenant-' . SystemTenant::$currentTenantID;
        }

        return $dir;
    }

    private function getCachedFileName($key){
        if(!SpiceConfig::getInstance()->get('cache.file_transparentnames')) $key = md5($key);

        return $this->_cacheDirectory . DIRECTORY_SEPARATOR . "spicecrmcache_{$key}";
    }

    /**
	 * This is needed to prevent unserialize vulnerability
     */
    public function __wakeup()
    {
        // clean all properties
        foreach(get_object_vars($this) as $k => $v) {
            $this->$k = null;
        }
        throw new Exception("Not a serializable object");
    }

    /**
     * @see SpiceCacheAbstract::_setExternal()
     *
     * Does nothing; we write to cache on destroy
     */
    protected function _setExternal($key, $value){
        file_put_contents($this->getCachedFileName($key), serialize($value));
    }

    /**
     * @see SpiceCacheAbstract::_getExternal()
     */
    protected function _getExternal($key, $direct = false){
        // load up the external cache file
        $c = $direct ? $this->_cacheDirectory . DIRECTORY_SEPARATOR . $key : $this->getCachedFileName($key);
        if (file_exists($c)) {
            return unserialize(file_get_contents($c));
        }

        return null;
    }

    /**
     * @see SpiceCacheAbstract::_clearExternal()
     *
     * Does nothing; we write to cache on destroy
     */
    protected function _clearExternal($key){
        $c = $this->getCachedFileName($key);
        if (file_exists($c)) {
            unlink($c);
        }
    }

    /**
     * returns the keys
     *
     * @return array
     */
    public function __getKeys(){
        $stats = [];
        $pattern = $this->_cacheDirectory . DIRECTORY_SEPARATOR . 'spicecrmcache*';
        $cacheFiles = glob($pattern);
        foreach($cacheFiles as $cacheFile){
            $fileStats = stat($cacheFile);
            // clean $cacheFile path
            if(substr($cacheFile, 0, 1) == DIRECTORY_SEPARATOR) {
                $cacheFile = substr($cacheFile, 1);
            }
            $stats[] = [
                'key' => str_replace($this->_cacheDirectory. DIRECTORY_SEPARATOR, '', $cacheFile),
                'size' => $fileStats[7],
                'date' => date_create()->setTimestamp($fileStats[10])->format(TimeDate::DB_DATETIME_FORMAT)
            ];
        }
        return $stats;
    }

    public function __deleteKeyDirect($key): bool{
        if(file_exists($this->_cacheDirectory.$key)){
            unlink($this->_cacheDirectory.$key);
            return true;
        }
        return false;
    }


    /**
     * @see SpiceCacheAbstract::_resetExternal()
     *
     * Does nothing; we write to cache on destroy
     */
    protected function _resetExternal()
    {
        $pattern = $this->_cacheDirectory . DIRECTORY_SEPARATOR . 'spicecrmcache_*';
        $cacheFiles = glob($pattern);
        foreach($cacheFiles as $cacheFile){
            unlink($cacheFile);
        }
    }
}
