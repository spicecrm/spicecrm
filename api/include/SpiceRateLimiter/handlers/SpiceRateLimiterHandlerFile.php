<?php
namespace SpiceCRM\includes\SpiceRateLimiter\handlers;

use SpiceCRM\includes\ErrorHandlers\TooManyRequestsException;
use SpiceCRM\includes\SugarObjects\SpiceConfig;

/**
 * File-based rate limit handler, for single-server deployments where a
 * shared cache (Redis, Memcached, ...) isn't available.
 *
 * Algorithm: sliding-window log. Each key gets its own file holding the
 * timestamps of recent requests. The key is expected to already be a safe
 * filename component (see SpiceRateLimiter::encodeKey()). flock() provides
 * atomicity across concurrent PHP-FPM/CLI workers on the SAME machine -
 * this is NOT safe for multi-server setups unless the storage directory is
 * on a filesystem with fully POSIX-compliant flock() semantics (NFS in
 * particular is not).
 */
class SpiceRateLimiterHandlerFile extends SpiceRateLimiterHandler {

    private string $storageDir;

    public function __construct( ?string $storageDir = null ) {
        $this->storageDir = rtrim( $storageDir ?? session_save_path(), '/' );
    }

    public function check( string $key, int $duration, int $requestLimit ): bool {

        $path = $this->pathForKey( $key );

        # 'c+' creates the file if missing, without truncating an existing one.
        $fp = fopen( $path, 'c+' );
        if ( $fp === false ) {
            throw new TooManyRequestsException();
        }

        try {
            # Exclusive lock, blocking until acquired. This serializes access
            # to this key's file across all workers/processes on this machine.
            if ( !flock( $fp, LOCK_EX )) {
                throw new TooManyRequestsException();
            }

            $now = microtime( true );
            $windowStart = $now - $duration;

            $contents = stream_get_contents( $fp );
            $timestamps = ( $contents !== false && $contents !== '' ) ? json_decode( $contents, true ) : [];
            if ( !is_array( $timestamps )) $timestamps = [];

            # Drop timestamps that have aged out of the window.
            $timestamps = array_values( array_filter(
                $timestamps,
                static fn( $ts ): bool => is_numeric( $ts ) && (float)$ts > $windowStart
            ));

            $allowed = count( $timestamps ) < $requestLimit;
            if ( $allowed ) $timestamps[] = $now;

            # Persist state back to the file.
            ftruncate( $fp, 0 );
            rewind( $fp );
            fwrite( $fp, json_encode( $timestamps ));
            fflush( $fp );

            return $allowed;
        } finally {
            flock( $fp, LOCK_UN );
            fclose( $fp );
        }
    }

    public function reverse(): array {
        $prefix = $this->filePrefix();
        $keys = [];

        foreach ( glob( $this->storageDir.'/'.$prefix.'*' ) ?: [] as $file ) {
            $keys[] = substr( basename( $file ), strlen( $prefix ));
        }

        return $keys;
    }

    public function isBlocked( string $key ): bool {
        return file_exists( $this->pathForBlockedKey( $key ));
    }

    public function block( string $key ): void {
        $path = $this->pathForBlockedKey( $key );

        $fp = fopen( $path, 'c' );
        if ( $fp === false ) {
            throw new TooManyRequestsException();
        }

        # Content is informational only - isBlocked() only checks for the file's existence.
        fwrite( $fp, (string) microtime( true ));
        fclose( $fp );
    }

    public function unblock( string $key ): void {
        $path = $this->pathForBlockedKey( $key );

        if ( file_exists( $path )) {
            unlink( $path );
        }
    }

    public function reverseBlocked(): array {
        $prefix = $this->blockedFilePrefix();
        $entries = [];

        foreach ( glob( $this->storageDir.'/'.$prefix.'*' ) ?: [] as $file ) {
            $entries[] = [
                'key' => substr( basename( $file ), strlen( $prefix )),
                'blockedat' => (float) file_get_contents( $file ),
            ];
        }

        return $entries;
    }

    private function pathForKey( string $key ): string {
        return $this->storageDir.'/'.$this->filePrefix().$key;
    }

    private function pathForBlockedKey( string $key ): string {
        return $this->storageDir.'/'.$this->blockedFilePrefix().$key;
    }

    private function filePrefix(): string {
        return 'rali_'.SpiceConfig::getInstance()->config['unique_key'].'_';
    }

    private function blockedFilePrefix(): string {
        return 'raliblock_'.SpiceConfig::getInstance()->config['unique_key'].'_';
    }
}
