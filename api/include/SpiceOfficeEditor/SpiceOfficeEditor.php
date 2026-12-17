<?php
/***** SPICE-HEADER-SPACEHOLDER *****/

namespace SpiceCRM\includes\SpiceOfficeEditor;

use SpiceCRM\includes\DataStreams\StreamFactory;
use SpiceCRM\includes\ErrorHandlers\BadRequestException;
use SpiceCRM\includes\ErrorHandlers\Exception;
use SpiceCRM\includes\ErrorHandlers\NotFoundException;
use SpiceCRM\includes\ErrorHandlers\ServiceUnavailableException;
use SpiceCRM\includes\ErrorHandlers\UnauthorizedException;
use SpiceCRM\includes\SpiceBeans\BeanFactory;
use SpiceCRM\includes\SpiceBeans\SpiceBean;
use SpiceCRM\includes\SpiceOfficeTemplate\SpiceOfficeTemplate;
use SpiceCRM\includes\SugarObjects\SpiceConfig;
use SpiceCRM\includes\authentication\AuthenticationController;
use SpiceCRM\modules\Users\User;

/**
 * browser editing of the office file in a file field with Collabora Online over WOPI
 *
 * Collabora never stores a file: it reads the original through the WOPI routes from the upload stream and every
 * save comes back through them, is stored under its md5 like any upload and gets a new pdf rendition. The WOPI
 * calls carry no session, they are authorized by a signed access token issued for one user, record and field.
 *
 * config (administration: Document Management > Collabora Editor):
 *         CollaboraEditor.serviceUrl - url of Collabora (or of the token gate in front of it) as the browser and this server reach it
 *         CollaboraEditor.wopiHostUrl - url of this api as Collabora reaches it, e.g. https://crm.example.com/api
 *         CollaboraEditor.accessSecret - secret shared with the token gate, which checks the access tokens signed with it
 */
class SpiceOfficeEditor
{
    /** config value holding the url of this api as Collabora reaches it */
    const CONFIG_WOPI_HOST = 'CollaboraEditor.wopiHostUrl';

    /** seconds an access token stays valid */
    const TOKEN_LIFETIME = 36000;

    /** the blank files in templates/ a new document can start from, with their mime types */
    const BLANK_FILE_MIME_TYPES = [
        'docx' => 'application/vnd.openxmlformats-officedocument.wordprocessingml.document',
        'xlsx' => 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet',
        'pptx' => 'application/vnd.openxmlformats-officedocument.presentationml.presentation',
    ];

    /**
     * open an editing session on the file field of the record for the current user
     * @param SpiceBean $bean the record, already checked for edit access
     * @param string $field the file field, e.g. file
     * @param string $origin the origin of the page embedding the editor, for its post messages
     * @param string $language the ui language, e.g. de_DE
     * @return array{actionUrl: string, accessToken: string, accessTokenTtl: int}
     * @throws BadRequestException when the field holds no office file
     * @throws Exception when Collabora or the wopi host is not configured
     * @throws ServiceUnavailableException when Collabora cannot be reached or does not edit this file type
     */
    public static function createSession(SpiceBean $bean, string $field, string $origin, string $language): array
    {
        $fileName = (string) $bean->{$field . '_name'};
        if (empty($bean->{$field . '_md5'}) || !SpiceOfficeTemplate::isOfficeFile($fileName)) {
            throw new BadRequestException('The record holds no office file to edit.');
        }

        $expires = time() + self::TOKEN_LIFETIME;
        $wopiHost = self::getConfigUrl(self::CONFIG_WOPI_HOST);
        $token = self::signToken([
            'u' => AuthenticationController::getInstance()->getCurrentUser()->id,
            'm' => $bean->_module,
            'i' => $bean->id,
            'f' => $field,
            'o' => $origin,
            'h' => $wopiHost,
            'e' => $expires,
        ]);

        $wopiSrc = $wopiHost . '/common/officeeditor/wopi/files/' . $bean->id;
        # the token is posted to the editor as WOPI requires, and repeated in the url for the token gate in front of it
        $actionUrl = SpiceOfficeEditorDiscovery::getEditUrl(strtolower(pathinfo($fileName, PATHINFO_EXTENSION)))
            . 'WOPISrc=' . rawurlencode($wopiSrc) . '&lang=' . rawurlencode(str_replace('_', '-', $language)) . '&closebutton=1'
            . '&access_token=' . rawurlencode($token);

        return ['actionUrl' => $actionUrl, 'accessToken' => $token, 'accessTokenTtl' => $expires * 1000];
    }

    /**
     * store a blank Word, Excel or PowerPoint file named after the record in its file field, with its pdf rendition
     * @param SpiceBean $bean the record, already checked for edit access
     * @param string $field the file field, e.g. file
     * @param string $type docx, xlsx or pptx
     * @return void
     * @throws BadRequestException when the type is unknown or the record has no such file fields
     * @throws Exception when the file cannot be converted or stored
     * @throws ServiceUnavailableException when the office template service cannot be reached
     */
    public static function createBlankFile(SpiceBean $bean, string $field, string $type): void
    {
        if (!isset(self::BLANK_FILE_MIME_TYPES[$type])) {
            throw new BadRequestException("Unknown blank file type $type.");
        }

        $content = file_get_contents(__DIR__ . "/templates/blank.$type");
        $fileName = trim(preg_replace('/[\\\\\/:*?"<>|]+/', '_', (string) $bean->get_summary_text())) ?: 'document';

        SpiceOfficeTemplate::storeFileWithPdf($bean, $field, $content, "$fileName.$type", self::BLANK_FILE_MIME_TYPES[$type]);
    }

    /**
     * the WOPI CheckFileInfo answer for the file the token grants
     * @param string $fileId the record id from the WOPI path
     * @param string $token
     * @return array<string, string|int|bool>
     * @throws UnauthorizedException when the token is invalid, expired or issued for another file
     * @throws NotFoundException when the record no longer exists
     */
    public static function getFileInfo(string $fileId, string $token): array
    {
        [$grant, $bean] = self::resolveToken($fileId, $token);
        $user = AuthenticationController::getInstance()->getCurrentUser();
        $md5 = (string) $bean->{$grant['f'] . '_md5'};

        return [
            'BaseFileName'            => (string) $bean->{$grant['f'] . '_name'},
            'Size'                    => (int) @filesize(StreamFactory::getPathPrefix('upload') . $md5),
            'Version'                 => $md5,
            'OwnerId'                 => (string) ($bean->assigned_user_id ?: $bean->created_by),
            'UserId'                  => $user->id,
            'UserFriendlyName'        => trim($user->first_name . ' ' . $user->last_name) ?: $user->user_name,
            'UserCanWrite'            => true,
            'UserCanNotWriteRelative' => true,
            'SupportsUpdate'          => true,
            'SupportsLocks'           => false,
            'PostMessageOrigin'       => $grant['o'],
            'LastModifiedTime'        => self::isoDate($bean->date_modified),
        ];
    }

    /**
     * the raw content of the file the token grants
     * @param string $fileId the record id from the WOPI path
     * @param string $token
     * @return string
     * @throws UnauthorizedException when the token is invalid, expired or issued for another file
     * @throws NotFoundException when the record or its file no longer exists
     */
    public static function getFileContent(string $fileId, string $token): string
    {
        [$grant, $bean] = self::resolveToken($fileId, $token);
        $content = @file_get_contents(StreamFactory::getPathPrefix('upload') . $bean->{$grant['f'] . '_md5'});
        if ($content === false) {
            throw new NotFoundException('The file is not in the storage.');
        }

        return $content;
    }

    /**
     * store the content Collabora saved as new original of the file the token grants, with a new pdf rendition
     * @param string $fileId the record id from the WOPI path
     * @param string $token
     * @param string $content
     * @return array{LastModifiedTime: string}
     * @throws UnauthorizedException when the token is invalid, expired or issued for another file
     * @throws NotFoundException when the record no longer exists
     * @throws BadRequestException when the stored file is no office file
     * @throws Exception when the file cannot be converted or stored
     * @throws ServiceUnavailableException when the office template service cannot be reached
     */
    public static function saveFileContent(string $fileId, string $token, string $content): array
    {
        [$grant, $bean] = self::resolveToken($fileId, $token);
        $field = $grant['f'];

        SpiceOfficeTemplate::storeFileWithPdf($bean, $field, $content, (string) $bean->{$field . '_name'}, (string) $bean->{$field . '_mime_type'});

        return ['LastModifiedTime' => self::isoDate($bean->date_modified)];
    }

    /**
     * verify the token for the file, make its user the current user and load the record
     * @param string $fileId
     * @param string $token
     * @return array{0: array{u: string, m: string, i: string, f: string, o: string, h: string, e: int}, 1: SpiceBean}
     * @throws UnauthorizedException when the token is invalid, expired, issued by another instance or for another file
     * @throws NotFoundException when the user or the record no longer exists
     */
    private static function resolveToken(string $fileId, string $token): array
    {
        $grant = self::verifyToken($token);
        if (!hash_equals($grant['i'], $fileId)) {
            throw new UnauthorizedException('The access token was issued for another file.');
        }

        /** @var User $user */
        $user = BeanFactory::getBean('Users', $grant['u']);
        if (!$user) {
            throw new NotFoundException('User not found');
        }
        AuthenticationController::getInstance()->setCurrentUser($user);

        $bean = BeanFactory::getBean($grant['m'], $grant['i']);
        if (!$bean) {
            throw new NotFoundException('Record not found');
        }

        return [$grant, $bean];
    }

    /**
     * the token for the payload: base64url json, a dot and its hmac
     * @param array $payload
     * @return string
     */
    private static function signToken(array $payload): string
    {
        $data = rtrim(strtr(base64_encode(json_encode($payload)), '+/', '-_'), '=');

        return $data . '.' . hash_hmac('sha256', $data, self::getTokenSecret());
    }

    /**
     * the payload of a valid, unexpired token
     * @param string $token
     * @return array{u: string, m: string, i: string, f: string, o: string, h: string, e: int}
     * @throws UnauthorizedException when the token is invalid, expired or issued by another instance
     */
    private static function verifyToken(string $token): array
    {
        [$data, $signature] = array_pad(explode('.', $token, 2), 2, '');
        if (!hash_equals(hash_hmac('sha256', $data, self::getTokenSecret()), $signature)) {
            throw new UnauthorizedException('Invalid access token.');
        }

        $payload = json_decode((string) base64_decode(strtr($data, '-_', '+/')), true);
        if (!is_array($payload) || ($payload['e'] ?? 0) < time()) {
            throw new UnauthorizedException('The access token has expired.');
        }

        # instances sharing the gate secret sign valid tokens for each other; only accept the ones this instance issued
        $wopiHost = rtrim(trim((string) SpiceConfig::getInstance()->get(self::CONFIG_WOPI_HOST)), '/');
        if (!is_string($payload['h'] ?? null) || !hash_equals($wopiHost, $payload['h'])) {
            throw new UnauthorizedException('The access token was issued by another instance.');
        }

        return $payload;
    }

    /**
     * the secret the access tokens are signed with: the one shared with the token gate, else one bound to this instance
     * @return string
     */
    private static function getTokenSecret(): string
    {
        return SpiceOfficeEditorDiscovery::getAccessSecret() ?: hash('sha256', SpiceConfig::getInstance()->get('unique_key') . '|officeeditor');
    }

    /**
     * whether the Collabora service and the url Collabora reaches this api under are configured
     * @return bool
     */
    public static function isConfigured(): bool
    {
        foreach ([SpiceOfficeEditorDiscovery::CONFIG_EDITOR_URL, self::CONFIG_WOPI_HOST] as $configName) {
            $url = SpiceConfig::getInstance()->get($configName);
            if (!is_string($url) || trim($url) === '') return false;
        }

        return true;
    }

    /**
     * the configured url without a trailing slash
     * @param string $configName
     * @return string
     * @throws Exception when the value is not configured
     */
    private static function getConfigUrl(string $configName): string
    {
        $url = SpiceConfig::getInstance()->get($configName);
        if (!is_string($url) || trim($url) === '') {
            throw new Exception("The office editor is not configured ($configName).");
        }

        return rtrim(trim($url), '/');
    }

    /**
     * a database date time as ISO 8601 in UTC, as WOPI expects it
     * @param string|null $dbDate
     * @return string
     */
    private static function isoDate(?string $dbDate): string
    {
        return gmdate('Y-m-d\TH:i:s\Z', strtotime(($dbDate ?: 'now') . ' UTC'));
    }
}
