<?php
/***** SPICE-HEADER-SPACEHOLDER *****/

namespace SpiceCRM\includes\GenerativeAI\agents;

use SpiceCRM\includes\SpiceCache\SpiceCache;

/**
 * lets the user stop the agents while they work on a message: the stop request of another request is stored in the cache per turn, and the running agents check it before every model turn and before they save the turn
 */
class AIRunControl
{
    /**
     * prefix of the cache key holding the stop request of a turn
     */
    private const CACHE_KEY_PREFIX = 'generativeai_stop_';

    /**
     * seconds a stop request stays valid, longer than any single model turn
     */
    private const STOP_REQUEST_TTL = 900;

    /**
     * seconds between two reads of the stop request while a model call runs
     */
    private const CHECK_INTERVAL = 0.5;

    /**
     * time of the last read of the stop request
     */
    private static float $lastCheck = 0.0;

    /**
     * the stop request found by the last read
     */
    private static bool $isStopRequested = false;

    /**
     * id of the turn the agents work on in this request, null while no stoppable run is active
     */
    private static ?string $turnId = null;

    /**
     * marks the turn as running in this request
     * @param string $turnId id of the assistant message the turn answers with
     * @return void
     */
    public static function watch(string $turnId): void
    {
        self::$turnId = $turnId;
        self::$isStopRequested = false;
        self::$lastCheck = 0.0;
    }

    /**
     * ends watching, e.g. once the run finished
     * @return void
     */
    public static function unwatch(): void
    {
        self::$turnId = null;
    }

    /**
     * asks the agents working on a turn to stop before their next model turn and not to save the turn
     * @param string $turnId
     * @return void
     */
    public static function requestStop(string $turnId): void
    {
        SpiceCache::set(self::CACHE_KEY_PREFIX . $turnId, true, self::STOP_REQUEST_TTL);
    }

    /**
     * true if the user asked to stop the watched turn; reads the stop request at most every half second, so it can be polled while a model call runs
     * @return bool
     */
    public static function isStopRequested(): bool
    {
        if (self::$turnId === null) return false;
        if (self::$isStopRequested || microtime(true) - self::$lastCheck < self::CHECK_INTERVAL) {
            return self::$isStopRequested;
        }

        self::$lastCheck = microtime(true);

        return self::$isStopRequested = (bool)SpiceCache::get(self::CACHE_KEY_PREFIX . self::$turnId);
    }

    /**
     * stops the watched turn if the user asked for it
     * @return void
     * @throws AIRunStoppedException
     */
    public static function throwIfStopRequested(): void
    {
        self::$lastCheck = 0.0;
        if (!self::isStopRequested()) return;

        SpiceCache::clear(self::CACHE_KEY_PREFIX . self::$turnId);
        throw new AIRunStoppedException('The user stopped the agents.');
    }
}
