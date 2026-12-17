<?php
/***** SPICE-HEADER-SPACEHOLDER *****/

namespace SpiceCRM\includes\SpiceSession;

use SessionHandlerInterface;
use SpiceCRM\includes\SugarObjects\SpiceConfig;
use SpiceCRM\includes\TimeDate;

/**
 * File backed PHP session handler.
 *
 * Stores sessions as plain files, like PHP's built in "files" save handler, but without its
 * flock() based locking. PHP's default handler takes an exclusive lock on the session file for the
 * whole request, so concurrent requests against the same session id (used in SpiceCRM as the bearer
 * token) queue up behind each other. This handler never locks: write() creates a temp file and
 * rename()s it into place, which is atomic on POSIX filesystems, so a concurrent read() never sees a
 * half written file and never has to wait on one either. The tradeoff is the usual "last write wins"
 * behaviour if two requests modify $_SESSION for the same session at the same time.
 *
 * To activate, add to config_override.php:
 *
 *   $spice_config['session']['class'] = 'SpiceSessionFile';
 *   $spice_config['session_dir'] = ''; // optional, defaults to sys_get_temp_dir()
 */
class SpiceSessionFile implements SessionHandlerInterface
{
    /**
     * @var string directory the session files are stored in
     */
    protected $_sessionDirectory;

    /**
     * @var string prefix used for all session files, so sessions don't collide with other files
     */
    protected $_filePrefix = 'spicecrmsess_';

    /**
     * @var int seconds a session file is considered valid since its last touch, used to derive
     *          getActiveSessions()'s expiration from a file's mtime
     */
    protected $_maxLifetime = 1440;

    public function __construct()
    {
        $this->_maxLifetime = (int)(SpiceConfig::getInstance()->config['session']['gc_maxlifetime'] ?: ini_get('session.gc_maxlifetime')) ?: $this->_maxLifetime;

        $this->_sessionDirectory = SpiceConfig::getInstance()->config['session_dir'] ?: sys_get_temp_dir();

        // namespace session files by the system's unique key, so multiple SpiceCRM instances
        // sharing the same session directory don't collide on session ids
        if (!empty(SpiceConfig::getInstance()->config['unique_key'])) {
            $this->_filePrefix = SpiceConfig::getInstance()->config['unique_key'] . '_' . $this->_filePrefix;
        }

        if (!is_dir($this->_sessionDirectory)) {
            mkdir($this->_sessionDirectory, 0777, true);
        }
    }

    protected function _getSessionFileName($id): string
    {
        return $this->_sessionDirectory . DIRECTORY_SEPARATOR . $this->_filePrefix . $id;
    }

    public function open($path, $name): bool
    {
        return true;
    }

    public function close(): bool
    {
        return true;
    }

    public function read($id): string|false
    {
        $file = $this->_getSessionFileName($id);
        if (!file_exists($file)) return '';

        // refresh the mtime on every open, so a session that is actively being read stays "alive"
        // rather than expiring _maxLifetime seconds after its last write; getActiveSessions()
        // derives the expiration from this mtime
        touch($file);

        $data = file_get_contents($file);
        return $data === false ? '' : $data;
    }

    public function write($id, $data): bool
    {
        $file = $this->_getSessionFileName($id);
        $tmpFile = $file . '.' . uniqid('', true) . '.tmp';

        if (file_put_contents($tmpFile, $data) === false) {
            return false;
        }

        // atomic swap, no lock needed on the target file
        return rename($tmpFile, $file);
    }

    public function destroy($id): bool
    {
        $file = $this->_getSessionFileName($id);
        if (file_exists($file)) {
            unlink($file);
        }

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
        $id = $this->_findSessionIdByHash($hash);
        if ($id === null) return null;

        $data = file_get_contents($this->_getSessionFileName($id));
        return $data !== false ? SpiceSession::decodeSessionData($data) : null;
    }

    public function gc($max_lifetime): int|false
    {
        $count = 0;
        $pattern = $this->_sessionDirectory . DIRECTORY_SEPARATOR . $this->_filePrefix . '*';

        foreach (glob($pattern) as $file) {
            // skip in-flight temp files from a write() that hasn't been renamed yet
            if (str_ends_with($file, '.tmp')) continue;

            if (is_file($file) && (filemtime($file) + $max_lifetime) < time()) {
                unlink($file);
                $count++;
            }
        }

        return $count;
    }

    /**
     * returns all session files currently stored, regardless of whether they have expired
     *
     * @return array list of ['id' => md5 hash of the session id, 'lastActivity' => formatted date,
     *                         'userId' => string|null, 'userName' => string|null, 'size' => int,
     *                         'isCurrent' => bool true if this is the session the current request is running under,
     *                         'expiration' => formatted date the session is considered expired, derived from the
     *                             file's mtime (last write or read()-refreshed touch) plus _maxLifetime]
     */
    public function getActiveSessions(): array
    {
        $sessions = [];
        $pattern = $this->_sessionDirectory . DIRECTORY_SEPARATOR . $this->_filePrefix . '*';
        $currentId = session_id();

        foreach (glob($pattern) as $file) {
            // skip in-flight temp files from a write() that hasn't been renamed yet
            if (str_ends_with($file, '.tmp')) continue;

            $id = substr(basename($file), strlen($this->_filePrefix));
            $data = file_get_contents($file);
            $user = SpiceSession::extractSessionUser($data !== false ? $data : '');
            $mtime = filemtime($file);

            $sessions[] = [
                // hashed rather than the raw session id, since the session id is also the bearer token
                'id' => md5($id),
                'lastActivity' => date_create()->setTimestamp($mtime)->format(TimeDate::DB_DATETIME_FORMAT),
                'userId' => $user['userId'],
                'userName' => $user['userName'],
                'size' => $data !== false ? strlen($data) : 0,
                'isCurrent' => $currentId !== '' && $id === $currentId,
                // no per-file ttl is tracked, so approximated from the mtime plus the configured max lifetime
                'expiration' => date_create()->setTimestamp($mtime + $this->_maxLifetime)->format(TimeDate::DB_DATETIME_FORMAT),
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
        $pattern = $this->_sessionDirectory . DIRECTORY_SEPARATOR . $this->_filePrefix . '*';

        foreach (glob($pattern) as $file) {
            if (str_ends_with($file, '.tmp')) continue;

            $id = substr(basename($file), strlen($this->_filePrefix));
            if (md5($id) === $hash) {
                return $id;
            }
        }

        return null;
    }
}
