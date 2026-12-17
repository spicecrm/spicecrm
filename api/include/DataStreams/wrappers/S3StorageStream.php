<?php

namespace SpiceCRM\includes\DataStreams\wrappers;

use Generator;
use SimpleXMLElement;
use SpiceCRM\includes\DataStreams\interfaces\StreamWrapperRegisterI;
use SpiceCRM\includes\Logger\LoggerManager;

/**
 * generic S3 stream wrapper
 *
 * talks plain S3 REST (AWS signature version 4) over cURL, so it works with any
 * S3 compatible storage: AWS S3, MinIO, Ceph, Wasabi, DigitalOcean Spaces, Hetzner, ...
 * no vendor sdk is required.
 *
 * the class_config of the sysdatastreams record holds:
 *  endpoint      => e.g. https://s3.eu-central-1.amazonaws.com or http://minio:9000
 *                   (optional, defaults to https://s3.{region}.amazonaws.com)
 *  region        => e.g. eu-central-1 (defaults to us-east-1)
 *  accesskey     => access key id       (alias: key, access_key_id)
 *  secretkey     => secret access key   (alias: secret, secret_access_key)
 *  sessiontoken  => optional temporary session token
 *  bucket        => optional fixed bucket. if not set, the first segment of the
 *                   stream path is taken as bucket name (like the google storage stream)
 *  pathstyle     => true (default) sends {endpoint}/{bucket}/{key},
 *                   false sends {bucket}.{endpoint}/{key}
 *  acl           => optional canned acl sent on writes, e.g. private, public-read
 *  verifyssl     => false to skip peer verification (self signed dev endpoints)
 *  timeout       => request timeout in seconds (default 60)
 *
 * example for the config field of the sysdatastreams record, AWS S3:
 *  {
 *      "path": "",
 *      "class_config": {
 *          "endpoint": "https://s3.eu-central-1.amazonaws.com",
 *          "region": "eu-central-1",
 *          "accesskey": "AKIAIOSFODNN7EXAMPLE",
 *          "secretkey": "wJalrXUtnFEMI/K7MDENG+bPxRfiCYEXAMPLEKEY",
 *          "bucket": "my-spicecrm-bucket",
 *          "pathstyle": false,
 *          "acl": "private"
 *      }
 *  }
 *
 * example for the config field of the sysdatastreams record, MinIO (or any other
 * self hosted S3 compatible storage):
 *  {
 *      "path": "",
 *      "class_config": {
 *          "endpoint": "http://minio.internal:9000",
 *          "region": "us-east-1",
 *          "accesskey": "minioadmin",
 *          "secretkey": "minioadmin",
 *          "bucket": "spicecrm",
 *          "pathstyle": true,
 *          "verifyssl": false
 *      }
 *  }
 *
 * with the config above and the stream named ( s3 ), the resulting path prefix is
 * ( s3:// ), so a file is addressed as s3://{key}. if the bucket is left out of the
 * class_config, the bucket has to be the first segment of the path, either in the
 * path of the config ( "path": "spicecrm/" ) or in the file name itself.
 *
 * limitations: no multipart upload (single PUT, so objects are limited to 5GB) and
 * no advisory locking, since S3 has no such concept.
 */
class S3StorageStream extends StreamWrapperAbstract implements StreamWrapperRegisterI
{
    /**
     * redeclared to not share the static storage of the abstract with the other wrappers
     */
    protected static ?object $config = null;
    /**
     * holds the stream protocol name
     */
    protected static ?string $streamName = null;
    /**
     * caches url_stat results per {bucket}/{key} to avoid a HEAD request per call
     * @var array
     */
    private static array $statCache = [];
    /**
     * buffer holding the object content of the currently opened stream
     * @var resource|null
     */
    private $handle = null;
    /**
     * bucket of the currently opened stream
     */
    private ?string $bucket = null;
    /**
     * object key of the currently opened stream
     */
    private ?string $key = null;
    /**
     * true if the opened stream may be written
     */
    private bool $writable = false;
    /**
     * true if the buffer was changed and has to be pushed on flush / close
     */
    private bool $dirty = false;
    /**
     * last modified timestamp of the opened object
     */
    private int $mtime = 0;
    /**
     * entries collected by dir_opendir
     * @var array
     */
    private array $entries = [];
    /**
     * current position within the collected directory entries
     */
    private int $entryIndex = 0;

    /**
     * handle registering the stream wrapper
     * set the streamName from the $name param
     * @param string $name
     * @param object|null $config
     * @return bool
     */
    public static function register(string $name, ?object $config = null)
    {
        static::$streamName = $name;
        static::$config = $config;

        return stream_wrapper_register($name, static::class);
    }

    /**
     * returns the number and the total size of the objects found under the given path
     * @param string $name
     * @param object|null $config
     * @param $path
     * @return int[]
     */
    public function getStats(string $name, ?object $config = null, $path = '')
    {
        if ($config) {
            static::$config = $config;
            static::$streamName = $name;
        }

        $size = 0;
        $count = 0;

        $location = self::splitLocation((string) $path);

        if (!$location) return ['size' => $size, 'count' => $count];

        foreach (self::listObjects($location['bucket'], $location['key'], false) as $object) {
            $count++;
            $size += $object['size'];
        }

        return ['size' => $size, 'count' => $count];
    }

    /**
     * Close directory handle
     * @return bool
     */
    public function dir_closedir(): bool
    {
        $this->entries = [];
        $this->entryIndex = 0;

        return true;
    }

    /**
     * Open directory handle
     * collects the object names and the common prefixes below the given path
     * @param string $path
     * @param int $options
     * @return bool
     */
    public function dir_opendir(string $path, int $options): bool
    {
        $location = self::parsePath($path);

        if (!$location) return false;

        $prefix = $location['key'] === '' ? '' : rtrim($location['key'], '/') . '/';

        $this->entries = ['.', '..'];
        $this->entryIndex = 0;

        foreach (self::listObjects($location['bucket'], $prefix, true) as $object) {
            $name = substr($object['key'], strlen($prefix));
            // the placeholder object of the directory itself
            if ($name === '' || $name === '/') continue;
            $this->entries[] = rtrim($name, '/');
        }

        return true;
    }

    /**
     * Read entry from directory handle
     * @return string|false
     */
    public function dir_readdir()
    {
        if (!isset($this->entries[$this->entryIndex])) return false;

        return $this->entries[$this->entryIndex++];
    }

    /**
     * Rewind directory handle
     * @return bool
     */
    public function dir_rewinddir(): bool
    {
        $this->entryIndex = 0;

        return true;
    }

    /**
     * Create a directory
     * S3 has no directories, a zero byte placeholder object is written to make it visible
     * @param string $path
     * @param int $mode
     * @param int $options
     * @return bool
     */
    public function mkdir(string $path, int $mode, int $options): bool
    {
        $location = self::parsePath($path);

        if (!$location || $location['key'] === '') return false;

        $key = rtrim($location['key'], '/') . '/';

        $response = self::request('PUT', $location['bucket'], $key, [], self::writeHeaders(), '');

        self::forgetStat($location['bucket'], $key);

        return self::succeeded($response);
    }

    /**
     * Renames a file or directory
     * copies the object server side and removes the source afterwards
     * @param string $path_from
     * @param string $path_to
     * @return bool
     */
    public function rename(string $path_from, string $path_to): bool
    {
        $from = self::parsePath($path_from);
        $to = self::parsePath($path_to);

        if (!$from || !$to || $from['key'] === '' || $to['key'] === '') return false;

        $headers = self::writeHeaders();
        $headers['x-amz-copy-source'] = '/' . $from['bucket'] . '/' . self::encodeKey($from['key']);

        $response = self::request('PUT', $to['bucket'], $to['key'], [], $headers, '');

        if (!self::succeeded($response)) return false;

        self::forgetStat($to['bucket'], $to['key']);

        return $this->unlink($path_from);
    }

    /**
     * Removes a directory
     * only removes the placeholder object, a directory holding objects is not deleted
     * @param string $path
     * @param int $options
     * @return bool
     */
    public function rmdir(string $path, int $options): bool
    {
        $location = self::parsePath($path);

        if (!$location || $location['key'] === '') return false;

        $key = rtrim($location['key'], '/') . '/';

        foreach (self::listObjects($location['bucket'], $key, false) as $object) {
            if ($object['key'] !== $key) {
                LoggerManager::getLogger()->warn("S3StorageStream: directory $path is not empty");
                return false;
            }
        }

        $response = self::request('DELETE', $location['bucket'], $key);

        self::forgetStat($location['bucket'], $key);

        return self::succeeded($response);
    }

    /**
     * Retrieve the underlying resource
     * @param int $cast_as
     * @return false | resource
     */
    public function stream_cast(int $cast_as)
    {
        return $this->handle ?: false;
    }

    /**
     * Close a resource
     * pushes the buffer to the storage if it was written
     * @return void
     */
    public function stream_close(): void
    {
        $this->stream_flush();

        if (is_resource($this->handle)) {
            fclose($this->handle);
        }

        $this->handle = null;
    }

    /**
     * Tests for end-of-file on a file pointer
     * @return bool
     */
    public function stream_eof(): bool
    {
        return !is_resource($this->handle) || feof($this->handle);
    }

    /**
     * Flushes the output
     * writes the buffered content to the storage
     * @return bool
     */
    public function stream_flush(): bool
    {
        if (!$this->dirty || !is_resource($this->handle)) return true;

        $position = ftell($this->handle);

        rewind($this->handle);

        $headers = self::writeHeaders();
        $headers['content-type'] = self::detectMimeType($this->handle);

        $response = self::request('PUT', $this->bucket, $this->key, [], $headers, $this->handle);

        fseek($this->handle, $position);

        if (!self::succeeded($response)) {
            LoggerManager::getLogger()->error("S3StorageStream: could not write {$this->bucket}/{$this->key} ({$response['code']})");
            return false;
        }

        $this->dirty = false;
        $this->mtime = time();

        self::forgetStat($this->bucket, $this->key);

        return true;
    }

    /**
     * Advisory file locking
     * not supported by the S3 protocol
     * @param int $operation
     * @return bool
     */
    public function stream_lock(int $operation): bool
    {
        return false;
    }

    /**
     * Opens file or URL
     * the object is buffered in a temporary stream, writes are pushed on flush / close
     * @param string $path
     * @param string $mode
     * @param int $options
     * @param string|null $opened_path
     * @return bool
     */
    public function stream_open(string $path, string $mode, int $options, ?string &$opened_path): bool
    {
        $location = self::parsePath($path);

        if (!$location || $location['key'] === '') {
            return self::fail($options, "S3StorageStream: invalid path $path");
        }

        $this->bucket = $location['bucket'];
        $this->key = $location['key'];

        $mode = str_replace(['b', 't'], '', $mode);
        $plus = str_contains($mode, '+');
        $mode = rtrim($mode, '+');

        $this->handle = fopen('php://temp', 'w+b');
        $this->writable = $mode !== 'r' || $plus;
        $this->dirty = false;
        $this->mtime = 0;

        switch ($mode) {
            case 'r':
                if (!$this->download(true)) {
                    return self::fail($options, "S3StorageStream: {$this->bucket}/{$this->key} not found");
                }
                break;
            case 'x':
                if (self::headObject($this->bucket, $this->key)) {
                    return self::fail($options, "S3StorageStream: {$this->bucket}/{$this->key} already exists");
                }
                $this->dirty = true;
                break;
            case 'a':
            case 'c':
                $this->download(false);
                if ($mode === 'a') {
                    fseek($this->handle, 0, SEEK_END);
                }
                break;
            case 'w':
                $this->dirty = true;
                break;
            default:
                return self::fail($options, "S3StorageStream: unsupported mode $mode");
        }

        if ($options & STREAM_USE_PATH) {
            $opened_path = $path;
        }

        return true;
    }

    /**
     * Read from stream
     * @param int $count
     * @return string|false
     */
    public function stream_read(int $count)
    {
        if (!is_resource($this->handle)) return false;

        return fread($this->handle, $count);
    }

    /**
     * Seeks to specific location in a stream
     * @param int $offset
     * @param int $whence
     * @return bool
     */
    public function stream_seek(int $offset, int $whence = SEEK_SET): bool
    {
        return is_resource($this->handle) && fseek($this->handle, $offset, $whence) === 0;
    }

    /**
     * Retrieve information about a file resource
     * @return array|false
     */
    public function stream_stat()
    {
        if (!is_resource($this->handle)) return false;

        $stat = fstat($this->handle);

        return self::buildStat($stat['size'], $this->mtime, false);
    }

    /**
     * Retrieve the current position of a stream
     * @return int
     */
    public function stream_tell(): int
    {
        return is_resource($this->handle) ? ftell($this->handle) : 0;
    }

    /**
     * Truncate stream
     * @param int $new_size
     * @return bool
     */
    public function stream_truncate(int $new_size): bool
    {
        if (!$this->writable || !is_resource($this->handle) || !ftruncate($this->handle, $new_size)) return false;

        $this->dirty = true;

        return true;
    }

    /**
     * Write to stream
     * @param string $data
     * @return int
     */
    public function stream_write(string $data): int
    {
        if (!$this->writable || !is_resource($this->handle)) return 0;

        $written = fwrite($this->handle, $data);

        if ($written) {
            $this->dirty = true;
        }

        return (int) $written;
    }

    /**
     * Delete a file
     * @param string $path
     * @return bool
     */
    public function unlink(string $path): bool
    {
        $location = self::parsePath($path);

        if (!$location || $location['key'] === '') return false;

        $response = self::request('DELETE', $location['bucket'], $location['key']);

        self::forgetStat($location['bucket'], $location['key']);

        return self::succeeded($response);
    }

    /**
     * Retrieve information about a file
     * @param string $path
     * @param int $flags
     * @return array|false
     */
    public function url_stat(string $path, int $flags)
    {
        $location = self::parsePath($path);

        if (!$location) return false;

        // the bucket itself is reported as a directory
        if ($location['key'] === '') return self::buildStat(0, 0, true);

        $cacheKey = $location['bucket'] . '/' . $location['key'];

        if (isset(self::$statCache[$cacheKey])) return self::$statCache[$cacheKey];

        if (!str_ends_with($location['key'], '/') && $head = self::headObject($location['bucket'], $location['key'])) {
            return self::$statCache[$cacheKey] = self::buildStat($head['size'], $head['mtime'], false);
        }

        // no object found, check whether the key is used as a directory prefix
        $prefix = rtrim($location['key'], '/') . '/';

        foreach (self::listObjects($location['bucket'], $prefix, true, 1) as $object) {
            return self::$statCache[$cacheKey] = self::buildStat(0, 0, true);
        }

        return self::$statCache[$cacheKey] = false;
    }

    /**
     * loads the object into the buffer
     * @param bool $reportMissing
     * @return bool
     */
    private function download(bool $reportMissing): bool
    {
        $response = self::request('GET', $this->bucket, $this->key, [], [], '', $this->handle);

        if (!self::succeeded($response)) {
            if ($reportMissing && $response['code'] !== 404) {
                LoggerManager::getLogger()->error("S3StorageStream: could not read {$this->bucket}/{$this->key} ({$response['code']})");
            }
            ftruncate($this->handle, 0);
            rewind($this->handle);
            return false;
        }

        rewind($this->handle);

        $this->mtime = isset($response['headers']['last-modified']) ? (int) strtotime($response['headers']['last-modified']) : time();

        return true;
    }

    /**
     * reads the metadata of a single object
     * @param string $bucket
     * @param string $key
     * @return array|null
     */
    private static function headObject(string $bucket, string $key): ?array
    {
        $response = self::request('HEAD', $bucket, $key);

        if (!self::succeeded($response)) return null;

        return [
            'size' => (int) ($response['headers']['content-length'] ?? 0),
            'mtime' => isset($response['headers']['last-modified']) ? (int) strtotime($response['headers']['last-modified']) : 0
        ];
    }

    /**
     * lists the objects of a bucket below the given prefix
     * handles the pagination and yields ['key' => .., 'size' => .., 'mtime' => ..]
     * keys and prefixes are requested url encoded, which is query encoding, so a space
     * comes back as a plus and has to be decoded with urldecode, not with rawurldecode
     * common prefixes are yielded as keys with a trailing slash and size 0
     * @param string $bucket
     * @param string $prefix
     * @param bool $delimited only list the direct children of the prefix
     * @param int|null $limit
     * @return Generator
     */
    private static function listObjects(string $bucket, string $prefix, bool $delimited, ?int $limit = null): Generator
    {
        $token = null;
        $yielded = 0;

        do {
            $query = ['list-type' => '2', 'encoding-type' => 'url', 'max-keys' => (string) min($limit ?: 1000, 1000)];

            if ($prefix !== '') {
                $query['prefix'] = $prefix;
            }

            if ($delimited) {
                $query['delimiter'] = '/';
            }

            if ($token) {
                $query['continuation-token'] = $token;
            }

            $response = self::request('GET', $bucket, '', $query);

            if (!self::succeeded($response)) {
                LoggerManager::getLogger()->error("S3StorageStream: could not list $bucket/$prefix ({$response['code']})");
                return;
            }

            $xml = simplexml_load_string($response['body']);

            if (!$xml instanceof SimpleXMLElement) return;

            foreach ($xml->CommonPrefixes as $commonPrefix) {
                $yielded++;
                yield ['key' => urldecode((string) $commonPrefix->Prefix), 'size' => 0, 'mtime' => 0];
                if ($limit && $yielded >= $limit) return;
            }

            foreach ($xml->Contents as $content) {
                $yielded++;
                yield [
                    'key' => urldecode((string) $content->Key),
                    'size' => (int) $content->Size,
                    'mtime' => (int) strtotime((string) $content->LastModified)
                ];
                if ($limit && $yielded >= $limit) return;
            }

            $token = ((string) $xml->IsTruncated) === 'true' ? (string) $xml->NextContinuationToken : null;

        } while ($token);
    }

    /**
     * signs and executes a request against the configured endpoint
     * @param string $method
     * @param string $bucket
     * @param string $key
     * @param array $query
     * @param array $headers
     * @param string|resource $body
     * @param resource|null $writeTo stream the response body is written to
     * @return array ['code' => int, 'headers' => array, 'body' => string]
     */
    private static function request(string $method, string $bucket, string $key, array $query = [], array $headers = [], $body = '', $writeTo = null): array
    {
        if (!self::conf('accesskey', 'key', 'access_key_id') || !self::conf('secretkey', 'secret', 'secret_access_key')) {
            LoggerManager::getLogger()->error('S3StorageStream: no credentials configured');
            return ['code' => 0, 'headers' => [], 'body' => ''];
        }

        $endpoint = self::endpoint($bucket);
        $uri = $endpoint['prefix'] . ($key === '' ? '' : self::encodeKey($key));

        if ($uri === '') {
            $uri = '/';
        }

        $headers = self::sign($method, $endpoint['host'], $uri, $query, $headers, $body);
        $url = $endpoint['scheme'] . '://' . $endpoint['host'] . $uri . ($query ? '?' . self::buildQuery($query) : '');

        return self::execute($method, $url, $headers, $body, $writeTo);
    }

    /**
     * builds the AWS signature version 4 headers
     * @param string $method
     * @param string $host
     * @param string $uri
     * @param array $query
     * @param array $headers
     * @param string|resource $body
     * @return array the headers to send
     */
    private static function sign(string $method, string $host, string $uri, array $query, array $headers, $body): array
    {
        $region = self::conf('region') ?: 'us-east-1';
        $accessKey = self::conf('accesskey', 'key', 'access_key_id');
        $secret = self::conf('secretkey', 'secret', 'secret_access_key');
        $timestamp = static::now();
        $amzDate = gmdate('Ymd\THis\Z', $timestamp);
        $dateStamp = gmdate('Ymd', $timestamp);

        $headers['host'] = $host;
        $headers['x-amz-date'] = $amzDate;
        $headers['x-amz-content-sha256'] = self::payloadHash($body);

        if ($token = self::conf('sessiontoken', 'session_token')) {
            $headers['x-amz-security-token'] = $token;
        }

        $canonicalHeaders = [];

        foreach ($headers as $name => $value) {
            $canonicalHeaders[strtolower($name)] = trim(preg_replace('/\s+/', ' ', (string) $value));
        }

        ksort($canonicalHeaders, SORT_STRING);

        $canonicalHeaderString = '';

        foreach ($canonicalHeaders as $name => $value) {
            $canonicalHeaderString .= "$name:$value\n";
        }

        $signedHeaders = implode(';', array_keys($canonicalHeaders));

        $canonicalRequest = implode("\n", [
            $method,
            $uri,
            self::buildQuery($query),
            $canonicalHeaderString,
            $signedHeaders,
            $canonicalHeaders['x-amz-content-sha256']
        ]);

        $scope = "$dateStamp/$region/s3/aws4_request";
        $stringToSign = implode("\n", ['AWS4-HMAC-SHA256', $amzDate, $scope, hash('sha256', $canonicalRequest)]);

        $signingKey = hash_hmac('sha256', 'aws4_request',
            hash_hmac('sha256', 's3',
                hash_hmac('sha256', $region,
                    hash_hmac('sha256', $dateStamp, 'AWS4' . $secret, true), true), true), true);

        $canonicalHeaders['authorization'] = "AWS4-HMAC-SHA256 Credential=$accessKey/$scope, SignedHeaders=$signedHeaders, Signature=" . hash_hmac('sha256', $stringToSign, $signingKey);

        return $canonicalHeaders;
    }

    /**
     * current timestamp, own method to make the signature testable
     * @return int
     */
    protected static function now(): int
    {
        return time();
    }

    /**
     * executes the signed request
     * @param string $method
     * @param string $url
     * @param array $headers
     * @param string|resource $body
     * @param resource|null $writeTo
     * @return array
     */
    private static function execute(string $method, string $url, array $headers, $body, $writeTo = null): array
    {
        $responseHeaders = [];
        $curlHeaders = ['Expect:'];

        foreach ($headers as $name => $value) {
            $curlHeaders[] = "$name: $value";
        }

        $curl = curl_init($url);

        curl_setopt($curl, CURLOPT_CUSTOMREQUEST, $method);
        curl_setopt($curl, CURLOPT_HTTPHEADER, $curlHeaders);
        curl_setopt($curl, CURLOPT_CONNECTTIMEOUT, 10);
        curl_setopt($curl, CURLOPT_TIMEOUT, (int) (self::conf('timeout') ?: 60));
        curl_setopt($curl, CURLOPT_SSL_VERIFYPEER, self::conf('verifyssl') !== false);
        curl_setopt($curl, CURLOPT_SSL_VERIFYHOST, self::conf('verifyssl') !== false ? 2 : 0);
        curl_setopt($curl, CURLOPT_HEADERFUNCTION, function ($curl, $header) use (&$responseHeaders) {
            $parts = explode(':', $header, 2);
            if (count($parts) === 2) {
                $responseHeaders[strtolower(trim($parts[0]))] = trim($parts[1]);
            }
            return strlen($header);
        });

        if ($method === 'HEAD') {
            curl_setopt($curl, CURLOPT_NOBODY, true);
        }

        if (is_resource($body)) {
            $stats = fstat($body);
            curl_setopt($curl, CURLOPT_UPLOAD, true);
            curl_setopt($curl, CURLOPT_INFILE, $body);
            curl_setopt($curl, CURLOPT_INFILESIZE, $stats['size']);
        } else if ($body !== '') {
            curl_setopt($curl, CURLOPT_POSTFIELDS, $body);
        } else if (in_array($method, ['PUT', 'POST'])) {
            curl_setopt($curl, CURLOPT_POSTFIELDS, '');
        }

        if (is_resource($writeTo)) {
            curl_setopt($curl, CURLOPT_FILE, $writeTo);
        } else {
            curl_setopt($curl, CURLOPT_RETURNTRANSFER, true);
        }

        $responseBody = curl_exec($curl);
        $code = (int) curl_getinfo($curl, CURLINFO_HTTP_CODE);

        if ($responseBody === false && $code === 0) {
            LoggerManager::getLogger()->error('S3StorageStream: ' . curl_error($curl) . " ($url)");
        }

        curl_close($curl);

        return ['code' => $code, 'headers' => $responseHeaders, 'body' => is_string($responseBody) ? $responseBody : ''];
    }

    /**
     * sha256 of the request payload, string or stream
     * @param string|resource $body
     * @return string
     */
    private static function payloadHash($body): string
    {
        if (!is_resource($body)) return hash('sha256', (string) $body);

        $position = ftell($body);
        $context = hash_init('sha256');

        rewind($body);
        hash_update_stream($context, $body);
        fseek($body, $position);

        return hash_final($context);
    }

    /**
     * resolves scheme, host and uri prefix for the given bucket
     * @param string $bucket
     * @return array
     */
    private static function endpoint(string $bucket): array
    {
        $region = self::conf('region') ?: 'us-east-1';
        $endpoint = self::conf('endpoint', 'url') ?: "https://s3.$region.amazonaws.com";

        if (!str_contains($endpoint, '://')) {
            $endpoint = "https://$endpoint";
        }

        $parts = parse_url($endpoint);
        $host = $parts['host'] . (isset($parts['port']) ? ':' . $parts['port'] : '');
        $base = rtrim($parts['path'] ?? '', '/');

        if (self::conf('pathstyle') === false) {
            return ['scheme' => $parts['scheme'], 'host' => "$bucket.$host", 'prefix' => "$base/"];
        }

        return ['scheme' => $parts['scheme'], 'host' => $host, 'prefix' => "$base/$bucket/"];
    }

    /**
     * strips the stream protocol and splits the path into bucket and object key
     * @param string $path
     * @return array|null
     */
    private static function parsePath(string $path): ?array
    {
        $prefix = static::$streamName . '://';

        if (str_starts_with($path, $prefix)) {
            $path = substr($path, strlen($prefix));
        }

        return self::splitLocation($path);
    }

    /**
     * splits a path into bucket and object key, the bucket of the config wins
     * @param string $path
     * @return array|null
     */
    private static function splitLocation(string $path): ?array
    {
        $path = ltrim(str_replace('\\', '/', $path), '/');

        // no directory traversal
        if ($path === '..' || str_starts_with($path, '../') || str_ends_with($path, '/..') || str_contains($path, '/../')) {
            return null;
        }

        if ($bucket = self::conf('bucket')) {
            return ['bucket' => $bucket, 'key' => $path];
        }

        $parts = explode('/', $path, 2);

        if (empty($parts[0])) return null;

        return ['bucket' => $parts[0], 'key' => $parts[1] ?? ''];
    }

    /**
     * rawurlencodes an object key but keeps the slashes
     * @param string $key
     * @return string
     */
    private static function encodeKey(string $key): string
    {
        return implode('/', array_map('rawurlencode', explode('/', $key)));
    }

    /**
     * builds the canonical query string, sorted and rawurlencoded
     * @param array $query
     * @return string
     */
    private static function buildQuery(array $query): string
    {
        ksort($query, SORT_STRING);

        $parts = [];

        foreach ($query as $name => $value) {
            $parts[] = rawurlencode((string) $name) . '=' . rawurlencode((string) $value);
        }

        return implode('&', $parts);
    }

    /**
     * default headers sent on writing requests
     * @return array
     */
    private static function writeHeaders(): array
    {
        $headers = [];

        if ($acl = self::conf('acl')) {
            $headers['x-amz-acl'] = $acl;
        }

        if ($encryption = self::conf('encryption', 'sse')) {
            $headers['x-amz-server-side-encryption'] = $encryption;
        }

        return $headers;
    }

    /**
     * reads a config value, the first key holding a value wins
     * @param string ...$names
     * @return mixed
     */
    private static function conf(string ...$names)
    {
        foreach ($names as $name) {
            if (isset(static::$config->$name) && static::$config->$name !== '') return static::$config->$name;
        }

        return null;
    }

    /**
     * guesses the content type of the buffered content
     * @param resource $handle
     * @return string
     */
    private static function detectMimeType($handle): string
    {
        if (!function_exists('finfo_buffer')) return 'application/octet-stream';

        $position = ftell($handle);

        rewind($handle);
        $sample = (string) fread($handle, 4096);
        fseek($handle, $position);

        if ($sample === '') return 'application/octet-stream';

        return finfo_buffer(finfo_open(FILEINFO_MIME_TYPE), $sample) ?: 'application/octet-stream';
    }

    /**
     * builds a stat array as expected by the stream api
     * @param int $size
     * @param int $mtime
     * @param bool $isDir
     * @return array
     */
    private static function buildStat(int $size, int $mtime, bool $isDir): array
    {
        $stat = [
            'dev' => 0,
            'ino' => 0,
            'mode' => $isDir ? 040777 : 0100666,
            'nlink' => 0,
            'uid' => 0,
            'gid' => 0,
            'rdev' => 0,
            'size' => $size,
            'atime' => $mtime,
            'mtime' => $mtime,
            'ctime' => $mtime,
            'blksize' => -1,
            'blocks' => -1
        ];

        return array_merge(array_values($stat), $stat);
    }

    /**
     * true if the request was answered with a 2xx status
     * @param array $response
     * @return bool
     */
    private static function succeeded(array $response): bool
    {
        return $response['code'] >= 200 && $response['code'] < 300;
    }

    /**
     * drops a cached stat entry
     * @param string|null $bucket
     * @param string|null $key
     * @return void
     */
    private static function forgetStat(?string $bucket, ?string $key): void
    {
        unset(self::$statCache["$bucket/$key"]);
    }

    /**
     * logs and reports a failure of stream_open
     * @param int $options
     * @param string $message
     * @return bool
     */
    private static function fail(int $options, string $message): bool
    {
        LoggerManager::getLogger()->warn($message);

        if ($options & STREAM_REPORT_ERRORS) {
            trigger_error($message, E_USER_WARNING);
        }

        return false;
    }
}
