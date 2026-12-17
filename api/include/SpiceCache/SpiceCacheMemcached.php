<?php
/***** SPICE-HEADER-SPACEHOLDER *****/

namespace SpiceCRM\includes\SpiceCache;

use Memcache;
use Memcached;
use SpiceCRM\includes\SugarObjects\SpiceConfig;

class SpiceCacheMemcached extends SpiceCacheAbstract
{
    /**
     * @var Memcache server name string
     */
    protected $_host = '127.0.0.1';

    /**
     * @var Memcache server port int
     */
    protected $_port = 11211;

    /**
     * @var Memcached object
     */
    protected $_memcached = '';

    /**
     * @see SpiceCacheAbstract::$_priority
     */
    protected $_priority = 900;

    /**
     * @see SpiceCacheAbstract::__construct()
     */
    public function __construct()
    {
        parent::__construct();
    }

    /**
     * Get the memcached object; initialize if needed
     */
    protected function _getMemcachedObject()
    {
        if (!($this->_memcached instanceof Memcached)) {
            $this->_memcached = new Memcached();
            $this->_host = SpiceConfig::getInstance()->config['cache']['memcached_host'] ?: $this->_host;
            $this->_port = SpiceConfig::getInstance()->config['cache']['memcached_port'] ?: $this->_port;
            if (!@$this->_memcached->addServer($this->_host, $this->_port)) {
                return false;
            }
        }

        return $this->_memcached;
    }

    /**
     * @see SpiceCacheAbstract::_setExternal()
     */
    protected function _setExternal(
        $key,
        $value
    )
    {
        $this->_getMemcachedObject()->set($key, $value, $this->_expireTimeout);
    }

    /**
     * @see SpiceCacheAbstract::_getExternal()
     */
    protected function _getExternal(
        $key,
        $direct = false
    )
    {
        $returnValue = $this->_getMemcachedObject()->get($key);
        if ($this->_getMemcachedObject()->getResultCode() != Memcached::RES_SUCCESS) {
            return null;
        }

        return $returnValue;
    }

    /**
     * @see SpiceCacheAbstract::_clearExternal()
     */
    protected function _clearExternal($key)
    {
        $this->_getMemcachedObject()->delete($key);
    }

    /**
     * returns the keys
     *
     * @return array
     */
    public function __getKeys()
    {
        $stats = [];
        $keys = $this->_getMemcachedObject()->getAllKeys();
        foreach ($keys as $key) {
            $stats[] = [
                'key' => $key,
                'size' => strlen($this->_getMemcachedObject()->get($key))
            ];
        }
        return $stats;
    }

    public function __deleteKeyDirect($key): bool
    {
        $this->_getMemcachedObject()->get($key);
        if ($this->_getMemcachedObject()->getResultCode() == Memcached::RES_SUCCESS) {
            $this->_getMemcachedObject()->delete($key);
            return true;
        }
        return false;
    }

    /**
     * @see SpiceCacheAbstract::_resetExternal()
     */
    protected function _resetExternal()
    {
        $allKeys = $this->_getMemcachedObject()->getAllKeys();
        $delKeys = [];
        foreach ($allKeys as $key) {
            if (strpos($key, $this->_keyPrefix) === 0) {
                $delKeys[] = $key;
            }
        }

        if (count($delKeys) > 0) $this->_getMemcachedObject()->deleteMulti($delKeys);
    }
}
