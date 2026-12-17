<?php
/***** SPICE-HEADER-SPACEHOLDER *****/

namespace SpiceCRM\includes\SpiceCache;

use Redis;
use SpiceCRM\includes\SugarObjects\SpiceConfig;
use SpiceCRM\includes\TimeDate;
use SpiceCRM\includes\SpiceSession\SpiceSessionRedis;

/**
 * Redis SpiceCache backend, using the PHP Redis C library at http://github.com/nicolasff/phpredis
 */
class SpiceCacheRedis extends SpiceCacheAbstract
{
    /**
     * @var set to false if you don't want to use the local store, true by default.
     */
    public $useLocalStore = false;

    /**
     * @var Redis server name string
     */
    protected $_host = 'localhost';

    /**
     * @var Redis server port int
     */
    protected $_port = 6379;

    /**
     * @var Redis object
     */
    protected $_redis = null;

    /**
     * @see SpiceCacheAbstract::$_priority
     */
    protected $_priority = 920;

    /**
     * @see SpiceCacheAbstract::__construct()
     */
    public function __construct()
    {
        parent::__construct();
    }

    /**
     * Get the memcache object; initialize if needed
     */
    protected function _getRedisObject()
    {
        try {
            if (!($this->_redis instanceof Redis)) {
                $this->_redis = new Redis();
                $this->_host = SpiceConfig::getInstance()->config['cache']['redis_host'] ?: $this->_host;
                $this->_port = SpiceConfig::getInstance()->config['cache']['redis_port'] ?: $this->_port;
                if (!$this->_redis->connect($this->_host, $this->_port)) {
                    return false;
                }
            }
        } catch (RedisException $e) {
            return false;
        }

        return $this->_redis;
    }

    /**
     * @see SpiceCacheAbstract::_setExternal()
     */
    protected function _setExternal($key, $value)
    {
        $value = serialize($value);
        $key = $this->_fixKeyName($key);

        $this->_getRedisObject()->set($key, $value);
        $this->_getRedisObject()->expire($key, $this->_expireTimeout);
    }

    /**
     * @see SpiceCacheAbstract::_getExternal()
     */
    protected function _getExternal($key, $direct = false)
    {
        $key = $direct ? $key : $this->_fixKeyName($key);
        $returnValue = $this->_getRedisObject()->get($key);
        // return null if we don't get a cache hit
        if ($returnValue === false) {
            return null;
        }

        return is_string($returnValue) ?
            unserialize($returnValue) :
            $returnValue;
    }

    /**
     * @see SpiceCacheAbstract::_clearExternal()
     */
    protected function _clearExternal(
        $key
    )
    {
        $key = $this->_fixKeyName($key);
        $this->_getRedisObject()->delete($key);
    }

    public function __deleteKeyDirect($key): bool
    {
        if ($this->_getRedisObject()->get($key)) {
            $this->_redis->del($key);
            return true;
        }
        return false;
    }

    /**
     * Fixed the key naming used so we don't have any spaces
     *
     * @param string $key
     * @return string fixed key name
     */
    protected function _fixKeyName($key)
    {
        return str_replace(' ', '_', $key);
    }

    /**
     * @see SpiceCacheAbstract::_resetExternal()
     */
    protected function _resetExternal()
    {
        $keys = $this->getCacheKeys();
        if ($keys) {
            $this->_getRedisObject()->del($keys);
        }
    }

    /**
     * the keys of this cache in redis, without the sessions that share its key prefix when they are kept on the same redis server
     * @return string[]
     */
    private function getCacheKeys(): array
    {
        $sessionKeyPrefix = SpiceSessionRedis::getKeyPrefix();
        $keys = $this->_getRedisObject()->keys("{$this->_keyPrefix}*") ?: [];

        return array_values(array_filter($keys, fn(string $key): bool => !str_starts_with($key, $sessionKeyPrefix)));
    }

    /**
     * returns the keys
     *
     * @return array
     */
    public function __getKeys()
    {
        $stats = [];
        $redis = $this->_getRedisObject();
        $keys = $this->getCacheKeys();
        foreach ($keys as $key) {

            $stats[] = [
                'key' => $key,
                'size' => $redis->strlen($key)
            ];
        }
        return $stats;
    }
}
