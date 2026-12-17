<?php

namespace SpiceCRM\includes\DataStreams;

use Exception;
use Throwable;
use SpiceCRM\includes\DataStreams\wrappers\MediaStream;
use SpiceCRM\includes\DataStreams\wrappers\UploadStream;
use SpiceCRM\includes\Logger\LoggerManager;
use SpiceCRM\includes\SpiceDictionary\database\DBManagerFactory;
use SpiceCRM\includes\SpiceSingleton;
use SpiceCRM\includes\utils\SpiceUtils;

class StreamFactory extends SpiceSingleton
{
    /**
     * the stream is registered and a probe file could be written, read and deleted again
     */
    const STREAM_HEALTH_GREEN = 'green';

    /**
     * the stream can be written to and read from, but the probe file could not be cleaned up again
     */
    const STREAM_HEALTH_YELLOW = 'yellow';

    /**
     * the stream is not configured or the probe file could not be written or read back
     */
    const STREAM_HEALTH_RED = 'red';

    /**
     * holds the streams data
     * @var array
     */
    private static array $streams = [
        'upload' => [
            'name' => 'upload',
            'class_namespace' => UploadStream::class,
            'config' => null
        ],
        'media' => [
            'name' => 'media',
            'class_namespace' => MediaStream::class,
            'config' => null
        ]
    ];

    /**
     * load the streams data from the database
     * @throws Exception
     */
    public static function initialize(): void
    {
        $db = DBManagerFactory::getInstance();

        if($db->tableExists('sysdatastreams') && $query = $db->query("SELECT * FROM sysdatastreams")){
            while ($stream = $db->fetchByAssoc($query)) {
                if (empty($stream['name']) || empty($stream['class_namespace'])) continue;
                $stream['config'] = json_decode($stream['config']);
                self::$streams[$stream['name']] = $stream;
            }
        }

        if (empty(self::$streams['upload'])) {
            UploadStream::register('upload');
        }
    }

    /**
     * call the register method on the wrapper class if it was not registered
     * get the path prefix by the given stream alias
     * @param string $name
     * @return string
     */
    public static function getPathPrefix(string $name): ?string
    {
        if (!self::$streams[$name]) {
            LoggerManager::getLogger()->warn("StreamFactory: No configuration found for $name");
            return null;
        }

        self::register($name);

        return self::$streams[$name]['name'] . "://" . self::$streams[$name]['config']->path;
    }

    /**
     * handle registering the stream wrapper
     * @param string $name
     * @return void
     */
    private static function register(string $name): void
    {
        if (in_array(self::$streams[$name]['name'], stream_get_wrappers())) return;

        $className = self::$streams[$name]['class_namespace'];

        $classInstance = new $className();

        if (!method_exists($classInstance, 'register')) {
            LoggerManager::getLogger()->error("Class: $className must have ( register ) method. Checkout StreamWrapperI for more details.");
            return;
        }

        $classInstance->register($name, self::$streams[$name]['config']->class_config);
    }

    /**
     * returns stats for the stream based on specific implementations for the streamhandler
     *
     * @param string $name
     * @return int[]|void
     */
    public static function getStats(string $name){
        $className = self::$streams[$name]['class_namespace'];

        $classInstance = new $className();

        if (!method_exists($classInstance, 'register')) {
            LoggerManager::getLogger()->error("Class: $className must have ( register ) method. Checkout StreamWrapperI for more details.");
            return;
        }

        return method_exists($classInstance, 'getStats') ? $classInstance->getStats($name, self::$streams[$name]['config']->class_config, self::$streams[$name]['config']->path) : ['size' => 0, 'count' => 0];
    }

    /**
     * checks the stream is operational by writing a probe file under a generated guid, reading it back and deleting it again
     *
     * @param string $name
     * @return array{status: string, errors: string[], warnings: string[]}
     */
    private static function checkHealth(string $name): array
    {
        $errors = [];
        $warnings = [];

        $guid = SpiceUtils::createGuid();
        $content = "spicecrm stream health check $guid";
        $file = self::getPathPrefix($name) . "healthcheck_$guid.tmp";

        try {
            if (@file_put_contents($file, $content) !== strlen($content)) {
                $errors[] = "the stream did not accept the health check file $file";
            } else if (@file_get_contents($file) !== $content) {
                $errors[] = "the stream did not store the health check file $file - it did not read back with the content it was written with";
            }

            # the upload wrapper answers unlink() with true whatever happened, so only the file itself tells if it is gone
            if (@file_exists($file)) {
                @unlink($file);
                # the wrapper stats the file behind the stream, and that stat is served from the cache until it is dropped
                clearstatcache();
                if (@file_exists($file)) $warnings[] = "the health check file $file could not be deleted from the stream";
            }
        } catch (Throwable $e) {
            # the wrapper behind a stream can be anything, so a broken one must not take the whole stats call down
            $errors[] = $e->getMessage();
        }

        if (!empty($errors)) LoggerManager::getLogger()->error("StreamFactory: health check failed for $name: " . implode(', ', $errors));

        return [
            'status' => !empty($errors) ? self::STREAM_HEALTH_RED : (!empty($warnings) ? self::STREAM_HEALTH_YELLOW : self::STREAM_HEALTH_GREEN),
            'errors' => $errors,
            'warnings' => $warnings
        ];
    }

    /**
     * returns key facts about the configured stream: its alias, the wrapper class handling it and the path it resolves to, optionally with the health of the stream
     *
     * @param string $name
     * @param bool $checkHealth adds the health under the health key, which writes, reads and deletes a probe file on the stream
     * @return array{name: string, class: string, path: string}
     */
    public static function getDetails(string $name, bool $checkHealth = false): array
    {
        if (empty(self::$streams[$name])) {
            LoggerManager::getLogger()->warn("StreamFactory: No configuration found for $name");

            $details = ['name' => $name, 'class' => '', 'path' => ''];

            if ($checkHealth) {
                $details['health'] = [
                    'status' => self::STREAM_HEALTH_RED,
                    'errors' => ["StreamFactory: No configuration found for $name"],
                    'warnings' => []
                ];
            }

            return $details;
        }

        $className = self::$streams[$name]['class_namespace'];
        $path = self::$streams[$name]['config']->path ?? '';

        # without a sysdatastreams row the stream carries no config, the wrapper class then resolves its own directory
        if (empty($path) && method_exists($className, 'getDir')) {
            $path = (string) $className::getDir();
        }

        $details = [
            'name' => self::$streams[$name]['name'],
            'class' => $className,
            'path' => $path
        ];

        if ($checkHealth) $details['health'] = self::checkHealth($name);

        return $details;
    }

}