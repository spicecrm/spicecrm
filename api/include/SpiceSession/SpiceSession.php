<?php
/***** SPICE-HEADER-SPACEHOLDER *****/

namespace SpiceCRM\includes\SpiceSession;

use SpiceCRM\includes\SugarObjects\SpiceConfig;

/**
 * Factory/facade for the currently configured custom session handler. Only meaningful when $spice_config['session']['class'] is set, since
 * PHP's built in "files" handler (used when no class is configured) is not managed by any of our classes.
 */
class SpiceSession
{
    private function __construct()
    {
    }

    /**
     * returns the fully qualified class name of the configured session handler, or null if
     * PHP's default "files" handler is in use
     *
     * @return string|null
     */
    public static function getConfiguredClass(): ?string
    {
        $class = SpiceConfig::getInstance()->config['session']['class'] ?? null;
        return $class ? "SpiceCRM\\includes\\SpiceSession\\{$class}" : null;
    }

    /**
     * returns a fresh instance of the configured session handler, or null if none is configured
     *
     * @return SpiceSessionRedis|SpiceSessionFile|null
     */
    public static function instance()
    {
        $class = self::getConfiguredClass();
        return $class ? new $class() : null;
    }

    /**
     * registers the configured handler with PHP's session engine; must run before session_start()
     */
    public static function register(): void
    {
        $instance = self::instance();
        if ($instance) {
            session_set_save_handler($instance);
        }
    }

    /**
     * returns a list of all sessions currently held by the configured handler
     *
     * @return array
     */
    public static function getActiveSessions(): array
    {
        return self::instance()?->getActiveSessions() ?? [];
    }

    /**
     * deletes a specific session by id, e.g. to force a user to log out
     *
     * @param string $id
     * @return bool
     */
    public static function deleteSession(string $id): bool
    {
        return self::instance()?->deleteSession($id) ?? false;
    }

    /**
     * deletes a session identified by the md5 hash returned by getActiveSessions(), so the real
     * session id (which is also the bearer token) never has to be sent to the frontend
     *
     * refuses to delete the session the current request is running under, since that would pull
     * the rug out from under the request that is asking for the deletion
     *
     * @param string $hash
     * @return bool
     */
    public static function deleteSessionByHash(string $hash): bool
    {
        $currentId = session_id();
        if ($currentId !== '' && $hash === md5($currentId)) {
            return false;
        }

        return self::instance()?->deleteSessionByHash($hash) ?? false;
    }

    /**
     * returns the fully deserialized $_SESSION content of a session identified by the md5 hash
     * returned by getActiveSessions(), or null if not found
     *
     * @param string $hash
     * @return array|null
     */
    public static function getSessionContent(string $hash): ?array
    {
        return self::instance()?->getSessionContentByHash($hash);
    }

    /**
     * decodes a raw, still-serialized session data string into an array, using PHP's own session
     * (de)serializer so this works regardless of the configured session.serialize_handler.
     *
     * decoding merges into the current $_SESSION superglobal, so the current session is backed up
     * and restored around the decode to avoid leaking a foreign session's data into the request
     * that is currently running (e.g. an admin browsing the session list).
     *
     * @param string $data raw session data, as returned by the session handler's storage
     * @return array
     */
    public static function decodeSessionData(string $data): array
    {
        if ($data === '' || session_status() !== PHP_SESSION_ACTIVE) {
            return [];
        }

        $backup = $_SESSION;
        session_decode($data);
        $decoded = $_SESSION;
        $_SESSION = $backup;

        return $decoded;
    }

    /**
     * extracts the authenticated user's id and name from a raw, still-serialized session data string
     *
     * @param string $data raw session data, as returned by the session handler's storage
     * @return array ['userId' => string|null, 'userName' => string|null]
     */
    public static function extractSessionUser(string $data): array
    {
        $decoded = self::decodeSessionData($data);

        return [
            'userId' => $decoded['authenticated_user_id'] ?? null,
            'userName' => $decoded['authenticated_user_name'] ?? null,
        ];
    }
}
