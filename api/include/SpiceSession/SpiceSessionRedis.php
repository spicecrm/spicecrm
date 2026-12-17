<?php
/***** SPICE-HEADER-SPACEHOLDER *****/

namespace SpiceCRM\includes\SpiceSession;

use Redis;
use RedisException;
use SessionHandlerInterface;
use SpiceCRM\includes\SugarObjects\SpiceConfig;
use SpiceCRM\includes\TimeDate;

/**
 * Redis backed PHP session handler.
 *
 * The session id doubles as the bearer token in SpiceCRM, so several independent requests routinely
 * call session_id($token); session_start() against the same session at the same time. PHP's default
 * (file based) handler serializes those requests with flock(), so the second and later requests queue
 * up behind the first until it calls session_write_close() or finishes. This handler does no locking
 * at all - read()/write() are plain Redis GET/SET calls - so concurrent requests against the same
 * session run in parallel instead of blocking each other. The tradeoff is the usual "last write wins"
 * behaviour if two requests modify $_SESSION at the same time.
 *
 * To activate, add to config_override.php:
 *
 *   $spice_config['session']['class'] = 'SpiceSessionRedis';
 *   $spice_config['session']['redis_host'] = 'localhost';
 *   $spice_config['session']['redis_port'] = 6380;
 *   $spice_config['session']['gc_maxlifetime'] = 1440; // optional, defaults to ini session.gc_maxlifetime
 */
class SpiceSessionRedis implements SessionHandlerInterface
{
    /**
     * @var string Redis server name
     */
    protected $_host = 'localhost';

    /**
     * @var int Redis server port
     */
    protected $_port = 6379;

    /**
     * @var Redis|null
     */
    protected $_redis = null;

    /**
     * @var string prefix used for all session keys, so sessions don't collide with other redis usages
     */
    protected $_keyPrefix = 'spicesession_';

    /**
     * @var int ttl in seconds applied to session keys
     */
    protected $_ttl = 1440;

    public function __construct()
    {
        $this->_ttl = (int)(SpiceConfig::getInstance()->config['session']['gc_maxlifetime'] ?: ini_get('session.gc_maxlifetime')) ?: $this->_ttl;

        $this->_keyPrefix = self::getKeyPrefix();
    }

    /**
     * the prefix of all session keys, namespaced by the unique key of the system so several SpiceCRM instances sharing a redis server don't collide on session ids
     * @return string
     */
    public static function getKeyPrefix(): string
    {
        $uniqueKey = SpiceConfig::getInstance()->config['unique_key'] ?? '';

        return (!empty($uniqueKey) ? $uniqueKey . '_' : '') . 'spicesession_';
    }

    /**
     * Get the redis object; initialize if needed
     */
    protected function _getRedisObject()
    {
        try {
            if (!($this->_redis instanceof Redis)) {
                $this->_redis = new Redis();
                $this->_host = SpiceConfig::getInstance()->config['session']['redis_host'] ?: $this->_host;
                $this->_port = SpiceConfig::getInstance()->config['session']['redis_port'] ?: $this->_port;
                if (!$this->_redis->connect($this->_host, $this->_port)) {
                    return false;
                }
            }
        } catch (RedisException $e) {
            return false;
        }

        return $this->_redis;
    }

    public function open($path, $name): bool
    {
        return (bool)$this->_getRedisObject();
    }

    public function close(): bool
    {
        return true;
    }

    public function read($id): string|false
    {
        $redis = $this->_getRedisObject();
        if (!$redis) return '';

        $key = $this->_keyPrefix . $id;
        $data = $redis->get($key);
        if ($data === false) return '';

        // refresh the ttl on every open, so a session that is actively being read stays
        // alive rather than expiring _ttl seconds after its last write
        $redis->expire($key, $this->_ttl);

        return $data;
    }

    public function write($id, $data): bool
    {
        $redis = $this->_getRedisObject();
        if (!$redis) return false;

        return (bool)$redis->set($this->_keyPrefix . $id, $data, $this->_ttl);
    }

    public function destroy($id): bool
    {
        $redis = $this->_getRedisObject();
        if (!$redis) return false;

        $redis->del($this->_keyPrefix . $id);
        return true;
    }

    /**
     * deletes a specific session by id, e.g. to force a user to log out
     *
     * @param string $id
     * @return bool
     */
    public function deleteSession(string $id): bool
    {
        return $this->destroy($id);
    }

    /**
     * deletes a session identified by the md5 hash returned by getActiveSessions(), so the real
     * session id (which is also the bearer token) never has to be sent to the frontend
     *
     * @param string $hash
     * @return bool
     */
    public function deleteSessionByHash(string $hash): bool
    {
        $id = $this->_findSessionIdByHash($hash);
        return $id !== null && $this->deleteSession($id);
    }

    /**
     * returns the deserialized $_SESSION content of a session identified by the md5 hash returned
     * by getActiveSessions(), or null if not found
     *
     * @param string $hash
     * @return array|null
     */
    public function getSessionContentByHash(string $hash): ?array
    {
        $redis = $this->_getRedisObject();
        if (!$redis) return null;

        $id = $this->_findSessionIdByHash($hash);
        if ($id === null) return null;

        $data = $redis->get($this->_keyPrefix . $id);
        return $data !== false ? SpiceSession::decodeSessionData($data) : null;
    }

    public function gc($max_lifetime): int|false
    {
        // session keys carry their own TTL in redis, so there is nothing to sweep here
        return 0;
    }

    /**
     * returns all sessions currently stored in redis that have not yet expired
     *
     * @return array list of ['id' => md5 hash of the session id, 'lastActivity' => formatted date,
     *                         'userId' => string|null, 'userName' => string|null, 'size' => int,
     *                         'isCurrent' => bool true if this is the session the current request is running under,
     *                         'expiration' => formatted date the session key expires in redis, or null if it carries no ttl]
     */
    public function getActiveSessions(): array
    {
        $redis = $this->_getRedisObject();
        if (!$redis) return [];

        $currentId = session_id();
        $sessions = [];
        foreach ($redis->keys("{$this->_keyPrefix}*") as $key) {
            $id = substr($key, strlen($this->_keyPrefix));
            $ttl = $redis->ttl($key);
            $data = $redis->get($key);
            $user = SpiceSession::extractSessionUser($data !== false ? $data : '');

            $sessions[] = [
                // hashed rather than the raw session id, since the session id is also the bearer token
                'id' => md5($id),
                // approximated from the remaining ttl, since redis does not track a key's last write/access time by default
                'lastActivity' => $ttl > 0 ? date_create()->setTimestamp(time() - ($this->_ttl - $ttl))->format(TimeDate::DB_DATETIME_FORMAT) : null,
                'userId' => $user['userId'],
                'userName' => $user['userName'],
                'size' => $data !== false ? strlen($data) : 0,
                'isCurrent' => $currentId !== '' && $id === $currentId,
                // redis tracks a ttl per key natively, so the expiration is exact rather than approximated
                'expiration' => $ttl > 0 ? date_create()->setTimestamp(time() + $ttl)->format(TimeDate::DB_DATETIME_FORMAT) : null,
            ];
        }

        return $sessions;
    }

    /**
     * scans stored session ids for one whose md5 hash matches
     *
     * @param string $hash
     * @return string|null
     */
    protected function _findSessionIdByHash(string $hash): ?string
    {
        $redis = $this->_getRedisObject();
        if (!$redis) return null;

        foreach ($redis->keys("{$this->_keyPrefix}*") as $key) {
            $id = substr($key, strlen($this->_keyPrefix));
            if (md5($id) === $hash) {
                return $id;
            }
        }

        return null;
    }
}
