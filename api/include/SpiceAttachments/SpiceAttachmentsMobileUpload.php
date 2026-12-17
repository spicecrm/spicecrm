<?php
/***** SPICE-HEADER-SPACEHOLDER *****/

namespace SpiceCRM\includes\SpiceAttachments;

use SpiceCRM\includes\authentication\AuthenticationController;
use SpiceCRM\includes\ErrorHandlers\BadRequestException;
use SpiceCRM\includes\ErrorHandlers\ForbiddenException;
use SpiceCRM\includes\ErrorHandlers\NotFoundException;
use SpiceCRM\includes\ErrorHandlers\ServiceUnavailableException;
use SpiceCRM\includes\SpiceBeans\BeanFactory;
use SpiceCRM\includes\SpiceCache\SpiceCache;
use SpiceCRM\includes\SpiceSocket\SpiceSocket;
use SpiceCRM\includes\SugarObjects\LanguageManager;
use SpiceCRM\includes\SugarObjects\SpiceConfig;

/**
 * a file taken or picked on another device for an attachment dialog open on the desktop: the dialog registers a one-time token shown as a QR code,
 * the device uploads the file through the landing page of the token, and the dialog is told over the socket to fetch it
 */
class SpiceAttachmentsMobileUpload
{
    /**
     * seconds a token stays open when the dialog is never closed properly
     */
    private const LIFETIME = 900;

    /**
     * the prefix of the cache key of a token
     */
    private const CACHE_PREFIX = 'spiceattachments_mobileupload_';

    /**
     * the prefix of the cache key holding the token currently registered for a record
     */
    private const RECORD_PREFIX = 'spiceattachments_mobileupload_record_';

    /**
     * the prefix of the cache key of a file uploaded with a token
     */
    private const FILE_PREFIX = 'spiceattachments_mobileupload_file_';

    /**
     * the most files a token takes when the attachments administration sets no limit
     */
    private const DEFAULT_MAX_FILES = 10;

    /**
     * whether the landing page and the socket a mobile upload needs are configured
     * @return bool
     */
    public static function isConfigured(): bool
    {
        $config = SpiceConfig::getInstance()->config;

        return !empty($config['site_url'])
            && !empty(self::getLandingPageId())
            && !empty($config['core']['socket_backend'])
            && !empty($config['core']['socket_id']);
    }

    /**
     * opens a token for the current user and the record the files are attached to, registers it as the token of the record, and returns it with the landing page url the QR code shows
     * @param string $beanModule the module of the record
     * @param string $beanId the id of the record
     * @param int $maxFiles how many files the token takes, 1 up to the limit of the attachments administration
     * @return array{token: string, url: string, expires: int, maxFiles: int}
     * @throws ServiceUnavailableException when the landing page or the socket is not configured
     * @throws ForbiddenException when the current user may not edit the record
     */
    public static function register(string $beanModule, string $beanId, int $maxFiles = 1): array
    {
        if (!self::isConfigured()) {
            throw new ServiceUnavailableException('the mobile upload is not configured', 'mobileUploadNotConfigured');
        }

        # the record does not exist yet while files are added to a new one, e.g. an email being written; the dialog attaches the files to it
        $bean = BeanFactory::getBean($beanModule, $beanId);
        if ($bean && !$bean->ACLAccess('edit')) {
            throw new ForbiddenException('no access to edit the record', 'noModuleEdit');
        }

        $token = self::createToken();
        $expires = time() + self::LIFETIME;
        $maxFiles = max(1, min(self::getMaxFiles(), $maxFiles));

        self::store($token, [
            'userId'     => AuthenticationController::getInstance()->getCurrentUser()->id,
            'beanModule' => $beanModule,
            'beanId'     => $beanId,
            'expires'    => $expires,
            'maxFiles'   => $maxFiles,
            'count'      => 0,
        ]);
        SpiceCache::set(self::getRecordKey($beanModule, $beanId), hash('sha256', $token), self::LIFETIME);

        return ['token' => $token, 'url' => self::buildUrl($beanId, $token), 'expires' => $expires, 'maxFiles' => $maxFiles];
    }

    /**
     * closes a token of the current user, whether or not files were uploaded with it
     * @param string $token
     * @return void
     */
    public static function cancel(string $token): void
    {
        $upload = self::load($token);
        if ($upload === null || $upload['userId'] !== AuthenticationController::getInstance()->getCurrentUser()->id) return;

        self::close($token, $upload);
    }

    /**
     * hands a file uploaded with a token of the current user to the dialog, once; the token stays open until the dialog closes it
     * @param string $token
     * @param string $fileId the id the upload announced over the socket
     * @return array{filename: string, filemimetype: string, file: string}
     * @throws NotFoundException when the token is unknown, expired or opened by another user, or the file is unknown or already fetched
     */
    public static function fetchFile(string $token, string $fileId): array
    {
        $upload = self::load($token);
        $file = SpiceCache::get(self::getFileKey($token, $fileId));
        if ($upload === null || $upload['userId'] !== AuthenticationController::getInstance()->getCurrentUser()->id || !is_array($file)) {
            throw new NotFoundException('no uploaded file for this token', 'mobileUploadNotFound');
        }

        SpiceCache::clear(self::getFileKey($token, $fileId));

        return $file;
    }

    /**
     * how many more files the token takes for the record, 0 when it takes none: the record has no registered token, the token is not it, or all its files are uploaded
     * @param string $token
     * @param string $beanId the record the landing page was called for
     * @return int
     */
    public static function getRemaining(string $token, string $beanId): int
    {
        $upload = self::load($token);
        if ($upload === null || $upload['beanId'] !== $beanId) return 0;

        if (SpiceCache::get(self::getRecordKey($upload['beanModule'], $beanId)) !== hash('sha256', $token)) return 0;

        return max(0, $upload['maxFiles'] - $upload['count']);
    }

    /**
     * whether a file can still be uploaded for the record with the token
     * @param string $token
     * @param string $beanId the record the landing page was called for
     * @return bool
     */
    public static function isOpen(string $token, string $beanId): bool
    {
        return self::getRemaining($token, $beanId) > 0;
    }

    /**
     * takes a file uploaded on the device for the record of the token and tells the waiting dialog over the socket, as many times as the token takes files
     * @param string $token
     * @param string $beanId the record the landing page was called for, which has to be the record of the token
     * @param array{file?: string, filename?: string, filemimetype?: string, isLast?: bool} $file the content base64 encoded, isLast set on the last file the device sends
     * @return void
     * @throws NotFoundException when the record has no registered token, or the token is not it or takes no more files
     * @throws BadRequestException when no file is sent or it exceeds the upload size
     */
    public static function storeFile(string $token, string $beanId, array $file): void
    {
        $upload = self::load($token);
        if (!self::isOpen($token, $beanId)) {
            throw new NotFoundException('the upload is closed', 'mobileUploadClosed');
        }

        $content = base64_decode((string)($file['file'] ?? ''), true);
        if (empty($content) || empty($file['filename'])) {
            throw new BadRequestException('no file sent', 'mobileUploadNoFile');
        }

        $maxSize = self::getMaxSize();
        if ($maxSize > 0 && strlen($content) > $maxSize) {
            throw new BadRequestException('the file exceeds the upload size', 'mobileUploadTooLarge');
        }

        $fileId = self::createToken();
        SpiceCache::set(self::getFileKey($token, $fileId), [
            'filename'     => basename((string)$file['filename']),
            'filemimetype' => (string)($file['filemimetype'] ?? '') ?: 'application/octet-stream',
            'file'         => $file['file'],
        ], max(1, $upload['expires'] - time()));

        $upload['count']++;
        self::store($token, $upload);

        SpiceSocket::getInstance()->emit('spiceattachments', 'mobileupload', $token, ['token' => $token, 'fileId' => $fileId, 'isLast' => !empty($file['isLast'])]);
    }

    /**
     * the largest file in bytes an upload takes, the upload size of the system; 0 for no limit
     * @return int
     */
    public static function getMaxSize(): int
    {
        return (int)(SpiceConfig::getInstance()->config['upload_maxsize'] ?? 0);
    }

    /**
     * the most files one token takes, set on the attachments administration
     * @return int
     */
    public static function getMaxFiles(): int
    {
        return max(1, (int)(SpiceConfig::getInstance()->get('spiceattachments.mobileupload_max_files') ?: self::DEFAULT_MAX_FILES));
    }

    /**
     * a random token in the form of a guid, as the landing page routes take the id of their record as one; also the id of an uploaded file
     * @return string
     */
    private static function createToken(): string
    {
        $hex = bin2hex(random_bytes(16));

        return implode('-', [substr($hex, 0, 8), substr($hex, 8, 4), substr($hex, 12, 4), substr($hex, 16, 4), substr($hex, 20)]);
    }

    /**
     * the id of the mobile upload landing page, set on the attachments administration; the record selection stores it as id::name
     * @return string
     */
    private static function getLandingPageId(): string
    {
        return explode('::', (string)SpiceConfig::getInstance()->get('spiceattachments.mobileupload_landingpage_id'))[0];
    }

    /**
     * the url of the landing page for the record in this installation: the site url without its api path, then the short landing page url /lp with the record, the token and the language of the current user
     * @param string $beanId
     * @param string $token
     * @return string
     */
    private static function buildUrl(string $beanId, string $token): string
    {
        $config = SpiceConfig::getInstance()->config;
        $siteUrl = preg_replace('#/api$#', '', rtrim($config['site_url'], '/'));
        $language = AuthenticationController::getInstance()->getCurrentUser()->getPreference('language') ?: LanguageManager::getDefaultLanguage();
        $query = http_build_query(['token' => $token, 'lang' => $language]);

        return "{$siteUrl}/lp#/" . self::getLandingPageId() . "/{$beanId}?{$query}";
    }

    /**
     * removes the token and, when it is still the registered token of its record, that registration
     * @param string $token
     * @param array{beanModule: string, beanId: string} $upload
     * @return void
     */
    private static function close(string $token, array $upload): void
    {
        SpiceCache::clear(self::getCacheKey($token));

        $recordKey = self::getRecordKey($upload['beanModule'], $upload['beanId']);
        if (SpiceCache::get($recordKey) === hash('sha256', $token)) SpiceCache::clear($recordKey);
    }

    /**
     * the cache key of a file uploaded with a token
     * @param string $token
     * @param string $fileId
     * @return string
     */
    private static function getFileKey(string $token, string $fileId): string
    {
        return self::FILE_PREFIX . hash('sha256', "{$token}:{$fileId}");
    }

    /**
     * the cache key of the token registered for a record
     * @param string $beanModule
     * @param string $beanId
     * @return string
     */
    private static function getRecordKey(string $beanModule, string $beanId): string
    {
        return self::RECORD_PREFIX . md5("{$beanModule}:{$beanId}");
    }

    /**
     * the cache key of a token
     * @param string $token
     * @return string
     */
    private static function getCacheKey(string $token): string
    {
        return self::CACHE_PREFIX . hash('sha256', $token);
    }

    /**
     * keeps a token in the cache
     * @param string $token
     * @param array $upload
     * @return void
     */
    private static function store(string $token, array $upload): void
    {
        SpiceCache::set(self::getCacheKey($token), $upload, max(1, $upload['expires'] - time()));
    }

    /**
     * a token from the cache, null when it is unknown or expired
     * @param string $token
     * @return array|null
     */
    private static function load(string $token): ?array
    {
        $upload = $token !== '' ? SpiceCache::get(self::getCacheKey($token)) : null;

        return is_array($upload) && ($upload['expires'] ?? 0) >= time() ? $upload : null;
    }
}
