<?php
namespace SpiceCRM\includes\SpiceRateLimiter\handlers;

use Redis;
use RedisException;
use SpiceCRM\includes\ErrorHandlers\TooManyRequestsException;
use SpiceCRM\includes\SugarObjects\SpiceConfig;

/**
 * Redis-based rate limit handler, for multi-server deployments where the
 * flock()-based SpiceRateLimiterHandlerFile can not provide atomicity.
 *
 * Algorithm: sliding-window log, same as SpiceRateLimiterHandlerFile - each
 * key is a Redis sorted set of request timestamps (score = timestamp), so
 * expired entries can be trimmed with ZREMRANGEBYSCORE. The trim-count-add
 * sequence runs as a single Lua script (EVAL), making it atomic across all
 * concurrent requests on all app servers sharing this Redis instance.
 *
 * Uses the same Redis connection config as SpiceCacheRedis
 * ($config['cache']['redis_host'] / ['redis_port']).
 */
class SpiceRateLimiterHandlerRedis extends SpiceRateLimiterHandler {

    private const CHECK_SCRIPT = <<<LUA
local key = KEYS[1]
local windowStart = ARGV[1]
local now = ARGV[2]
local limit = tonumber(ARGV[3])
local duration = ARGV[4]
local member = ARGV[5]

redis.call('ZREMRANGEBYSCORE', key, '-inf', windowStart)

if redis.call('ZCARD', key) < limit then
    redis.call('ZADD', key, now, member)
    redis.call('EXPIRE', key, duration)
    return 1
end

return 0
LUA;

    protected $_host = 'localhost';
    protected $_port = 6379;
    protected $_redis = null;

    public function check( string $key, int $duration, int $requestLimit ): bool {

        $now = microtime( true );
        $windowStart = $now - $duration;
        # A unique member per request - timestamps alone could collide at microtime() resolution under load.
        $member = $now.'-'.bin2hex( random_bytes( 4 ));

        $allowed = $this->_getRedisObject()->eval(
            self::CHECK_SCRIPT,
            [ $this->pathForKey( $key ), $windowStart, $now, $requestLimit, $duration, $member ],
            1
        );

        if ( $allowed === false ) {
            throw new TooManyRequestsException();
        }

        return (bool) $allowed;
    }

    public function reverse(): array {
        $prefix = $this->filePrefix();
        $keys = [];

        foreach ( $this->scanKeys( $prefix.'*' ) as $fullKey ) {
            $keys[] = substr( $fullKey, strlen( $prefix ));
        }

        return $keys;
    }

    public function isBlocked( string $key ): bool {
        return (bool) $this->_getRedisObject()->exists( $this->pathForBlockedKey( $key ));
    }

    public function block( string $key ): void {
        # Content is informational only - isBlocked() only checks for the key's existence.
        $this->_getRedisObject()->set( $this->pathForBlockedKey( $key ), (string) microtime( true ));
    }

    public function unblock( string $key ): void {
        $this->_getRedisObject()->del( $this->pathForBlockedKey( $key ));
    }

    public function reverseBlocked(): array {
        $prefix = $this->blockedFilePrefix();
        $entries = [];

        foreach ( $this->scanKeys( $prefix.'*' ) as $fullKey ) {
            $entries[] = [
                'key' => substr( $fullKey, strlen( $prefix )),
                'blockedat' => (float) $this->_getRedisObject()->get( $fullKey ),
            ];
        }

        return $entries;
    }

    /**
     * Get the Redis object; initialize/connect if needed.
     */
    protected function _getRedisObject() {
        try {
            if ( !($this->_redis instanceof Redis) ) {
                $this->_redis = new Redis();
                $this->_host = SpiceConfig::getInstance()->config['cache']['redis_host'] ?: $this->_host;
                $this->_port = SpiceConfig::getInstance()->config['cache']['redis_port'] ?: $this->_port;
                if ( !$this->_redis->connect( $this->_host, $this->_port )) {
                    throw new TooManyRequestsException();
                }
            }
        } catch ( RedisException $e ) {
            throw new TooManyRequestsException();
        }

        return $this->_redis;
    }

    /**
     * SCAN (rather than KEYS) for all keys matching $pattern, so a large keyspace doesn't block the server.
     */
    private function scanKeys( string $pattern ): array {
        $redis = $this->_getRedisObject();
        $redis->setOption( Redis::OPT_SCAN, Redis::SCAN_RETRY );

        $keys = [];
        $iterator = null;
        while ( true ) {
            $batch = $redis->scan( $iterator, $pattern );
            if ( $batch !== false ) {
                foreach ( $batch as $key ) $keys[] = $key;
            }
            if ( !$iterator ) break;
        }

        return $keys;
    }

    private function pathForKey( string $key ): string {
        return $this->filePrefix().$key;
    }

    private function pathForBlockedKey( string $key ): string {
        return $this->blockedFilePrefix().$key;
    }

    private function filePrefix(): string {
        return 'rali_'.SpiceConfig::getInstance()->config['unique_key'].'_';
    }

    private function blockedFilePrefix(): string {
        return 'raliblock_'.SpiceConfig::getInstance()->config['unique_key'].'_';
    }
}
