<?php
namespace SpiceCRM\includes\SpiceRateLimiter;

use Exception;
use SpiceCRM\includes\ErrorHandlers\TooManyRequestsException;
use SpiceCRM\includes\ErrorHandlers\UnauthorizedException;
use SpiceCRM\includes\SpiceDictionary\database\DBManagerFactory;
use SpiceCRM\includes\SpiceCache\SpiceCache;
use SpiceCRM\includes\SpiceRateLimiter\handlers\SpiceRateLimiterHandler;
use SpiceCRM\includes\SpiceRateLimiter\handlers\SpiceRateLimiterHandlerFile;
use SpiceCRM\includes\SugarObjects\SpiceConfig;

class SpiceRateLimiter {

    const RULES_CACHE_KEY = 'restratelimitrules';

    protected static $rateLimiterInstance = null;

    private SpiceRateLimiterHandler $handler;
    private $applicableRules; # Those rules which are to be applied to the request (affected by the allocation and the http method).

    /**
     * The Singleton's constructor should always be private to prevent direct
     * construction calls with the `new` operator.
     */
    protected function __construct(){
        $this->handler = self::_initHandler();
    }

    /**
     * determines the handler to use, based on the configured cache backend - mirrors SpiceCache::_init():
     * the cache class' backend name (e.g. 'Redis' from 'SpiceCacheRedis') is used to look up a
     * matching SpiceRateLimiterHandler{backend} class, so the limiter shares whatever storage the cache
     * is already configured for. Falls back to the file-based handler if no such class exists (or none
     * is configured), rather than hard-coding a fixed set of supported backends.
     */
    private static function _initHandler(): SpiceRateLimiterHandler {
        $cacheClass = SpiceConfig::getInstance()->config['cache']['class'] ?? null;

        if ( $cacheClass && str_starts_with( $cacheClass, 'SpiceCache' )) {
            $backend = substr( $cacheClass, strlen( 'SpiceCache' ));
            $handlerClass = __NAMESPACE__.'\\handlers\\SpiceRateLimiterHandler'.$backend;

            if ( is_subclass_of( $handlerClass, SpiceRateLimiterHandler::class )) {
                return new $handlerClass();
            }
        }

        return new SpiceRateLimiterHandlerFile();
    }

    /**
     * get a single tone instance
     * @return SpiceRateLimiter
     */
    public static function getInstance(): ?SpiceRateLimiter
    {
        if (empty(self::$rateLimiterInstance)) {
            self::$rateLimiterInstance = new static();
        }
        return self::$rateLimiterInstance;
    }

    public function __wakeup()
    {
        throw new Exception("Cannot unserialize a singleton.");
    }

    # Swap out the storage/handler implementation (e.g. for a shared-cache backed one).
    public function setHandler( SpiceRateLimiterHandler $handler ) {
        $this->handler = $handler;
    }

    # Load the rate limit rules (joined with their definitions) from the DB, via SpiceCache so the DB is not hit on every request.
    public function loadRules() {

        $rules = SpiceCache::get( self::RULES_CACHE_KEY );
        if ( is_array( $rules )) return $rules;

        $db = DBManagerFactory::getInstance();
        $result = $db->query(
            "SELECT r.id, r.allocationtype, r.allocationidentifier, r.requestmethod, d.duration, d.requestlimit,
                    bd.duration AS blockingduration, bd.requestlimit AS blockingrequestlimit
             FROM sysratelimitrules r
             INNER JOIN sysratelimitdefinitions d ON d.id = r.sysratelimitdefinition_id
             LEFT JOIN sysratelimitdefinitions bd ON bd.id = r.blocking_sysratelimitdefinition_id"
        );

        $rules = [];
        while ( $row = $db->fetchByAssoc( $result )) {
            $rules[] = [
                'id' => $row['id'],
                'allocationtype' => $row['allocationtype'],
                'allocationidentifier' => $row['allocationidentifier'],
                'requestmethod' => $row['requestmethod'],
                'duration' => (int)$row['duration'],
                'limit' => (int)$row['requestlimit'],
                'blockingduration' => $row['blockingduration'] !== null ? (int)$row['blockingduration'] : null,
                'blockinglimit' => $row['blockingrequestlimit'] !== null ? (int)$row['blockingrequestlimit'] : null,
            ];
        }

        SpiceCache::set( self::RULES_CACHE_KEY, $rules );

        return $rules;
    }

    # Whether there are any rate limit rules defined at all.
    public function hasRules() {
        return !empty( $this->loadRules() );
    }

    # Determine which of the cached rules apply to this allocation (type + identifier) and this http method.
    public function determineApplicableRules( $allocationType, $allocationIdentifier, $httpMethod ) {

        $this->applicableRules = [];

        foreach ( $this->loadRules() as $rule ) {

            # A rule applies if it is global, if it applies to every identifier of this allocation type
            # (allocationidentifier === '*'), or if it is addressed to this specific allocation:
            if ( $rule['allocationtype'] !== 'global' && ( $rule['allocationtype'] !== $allocationType  || !in_array( $rule['allocationidentifier'], [ '*', $allocationIdentifier ], true ))) continue;

            # A rule applies if it is defined for any http method (empty), or for the current one:
            if ( !empty( $rule['requestmethod'] ) && $rule['requestmethod'] !== $httpMethod ) continue;

            $this->applicableRules[$rule['requestmethod']][$rule['id']] = $rule;
        }
    }

    # Do the main thing:
    # Check, if rate limiting should happen, if the request has to be blocked - and do it:
    public function check( $httpMethod, $allocationType, $allocationIdentifier ) {

        if ( $allocationIdentifier === null ) return; # Nothing to check against.

        # The permanent block is keyed by allocation only - independent of rule or http method.
        $blockedKey = self::encodeKey( $allocationType.':'.$allocationIdentifier );

        # A permanently blocked allocation is blocked outright - any and every request from then on:
        if ( $this->handler->isBlocked( $blockedKey )) {
            throw ( new UnauthorizedException('blocked due to too many requests', 15));
        }

        # Get the rules which are to be applied:
        $this->determineApplicableRules( $allocationType, $allocationIdentifier, $httpMethod );

        if ( empty( $this->applicableRules )) return; # No rules apply to this allocation/method - nothing to do.

        $doBlock = false; # Indicates if the request has to be blocked.

        # Iterate through the rules, grouped by http method.
        foreach ( $this->applicableRules as $applicableRules ) {

            # There can be defined more than one rule. Iterate:
            foreach ( $applicableRules as $ruleId => $rule ) {

                # Only scope the bucket by http method if the rule itself is specific to one -
                # a rule applying to every method (empty) shares a single bucket across all methods.
                $methodKeyPart = !empty( $rule['requestmethod'] ) ? ':'.$rule['requestmethod'] : '';

                # The bucket is unique per allocation and rule (and http method, if the rule is method-specific).
                $key = self::encodeKey( $allocationType.':'.$allocationIdentifier.':'.$ruleId.$methodKeyPart );

                if ( !$this->handler->check( $key, $rule['duration'], $rule['limit'] )) {
                    $doBlock = true;
                }

                # If the rule defines a blocking threshold, breaching it permanently blocks the allocation
                # (not just this rule's bucket) - any and every future request will be blocked, forever.
                if ( $rule['blockingduration'] !== null && $rule['blockinglimit'] !== null ) {
                    $blockingKey = self::encodeKey( $allocationType.':'.$allocationIdentifier.':'.$ruleId.':blocking'.$methodKeyPart );

                    if ( !$this->handler->check( $blockingKey, $rule['blockingduration'], $rule['blockinglimit'] )) {
                        $this->handler->block( $blockedKey );
                        $doBlock = true;
                    }
                }
            }
        }

        # The blocking:
        if ( $doBlock ) throw ( new TooManyRequestsException());
    }

    # Return the currently (permanently) blocked allocations, with their type, identifier and the date they were blocked.
    public function getBlocked(): array {

        $blocked = [];

        foreach ( $this->handler->reverseBlocked() as $entry ) {
            [ $allocationType, $allocationIdentifier ] = explode( ':', self::decodeKey( $entry['key'] ), 2 );

            $blocked[] = (object) [
                'key' => $entry['key'],
                'allocationtype' => $allocationType,
                'allocationidentifier' => $allocationIdentifier,
                'blockeddate' => date( 'Y-m-d H:i:s', (int) $entry['blockedat'] ),
            ];
        }

        return $blocked;
    }

    # Lift a permanent block placed on a key (as returned by getBlocked()).
    public function unblock( string $key ) {
        $this->handler->unblock( $key );
    }

    # Base64url-encode the key into a safe, fixed-charset string for the handler to use as storage key/filename -
    # reversible via decodeKey(), unlike a one-way hash.
    public static function encodeKey( string $key ): string {
        return rtrim( strtr( base64_encode( $key ), '+/', '-_' ), '=' );
    }

    # Recover the original key from a value produced by encodeKey().
    public static function decodeKey( string $encoded ): string {
        return base64_decode( strtr( $encoded, '-_', '+/' ) );
    }
}
