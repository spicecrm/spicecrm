<?php
namespace SpiceCRM\includes\SpiceRateLimiter\handlers;

/**
 * Storage backend for SpiceRateLimiter. Implementations are responsible for
 * atomically checking and recording requests against a sliding-window limit
 * for a given key (e.g. on the filesystem or in a shared cache).
 */
abstract class SpiceRateLimiterHandler {

    /**
     * Check the sliding-window limit for $key and, if within limit, record
     * this request.
     *
     * @param string $key          Unique identifier for the rate limit bucket.
     * @param int    $duration     Window length in seconds.
     * @param int    $requestLimit Max requests allowed within the window.
     *
     * @return bool true if the request is within the limit (and has been recorded), false if it must be blocked.
     */
    abstract public function check( string $key, int $duration, int $requestLimit ): bool;

    /**
     * Reverse-lookup: return the keys for which rate-limit data currently exists in storage.
     *
     * @return string[]
     */
    abstract public function reverse(): array;

    /**
     * Whether $key has been permanently blocked (via block()).
     */
    abstract public function isBlocked( string $key ): bool;

    /**
     * Permanently block $key. Once blocked, isBlocked() must return true for
     * it indefinitely, regardless of any sliding window - this is a
     * separate, permanent flag, not a rate-limit bucket.
     */
    abstract public function block( string $key ): void;

    /**
     * Lift a permanent block placed on $key by block(). A no-op if $key isn't blocked.
     */
    abstract public function unblock( string $key ): void;

    /**
     * Reverse-lookup: return all currently blocked keys, together with the unix timestamp they were blocked at.
     *
     * @return array<int, array{key: string, blockedat: float}>
     */
    abstract public function reverseBlocked(): array;
}
