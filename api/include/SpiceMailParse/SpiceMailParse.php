<?php
/***** SPICE-HEADER-SPACEHOLDER *****/

namespace SpiceCRM\includes\SpiceMailParse;

use DateTime;
use DateTimeZone;
use SpiceCRM\includes\DataStreams\StreamFactory;
use SpiceCRM\includes\ErrorHandlers\Exception;
use SpiceCRM\includes\SugarObjects\SpiceConfig;
use Throwable;

/**
 * parses an email file - rfc822 (.eml) or outlook (.msg) - into a SpiceMailParseResult holding the
 * addresses, the subject, both bodies and the attachments
 *
 * where the parsing happens is decided by one config value: as soon as spiceservices.mailparse
 * holds the url of a mailparse service (docker/Dockerfile.mailparse), every file is parsed there.
 * without it the parsing runs in this process, on the php mailparse extension for .eml and on
 * hfig/mapi for .msg - which is what every instance did before the service existed
 *
 *   $result = SpiceMailParse::parseFile($path);
 *   $result->subject; $result->from; $result->getBody(); $result->attachments;
 *
 * the two parsers return the same result, so nothing but performance and the mailparse extension
 * not being needed any more changes when the service is switched on
 */
class SpiceMailParse
{
    /** config value holding the url of the mailparse service - empty means "parse locally" */
    const CONFIG_SERVICE_URL = 'spiceservices.mailparse';

    const FORMAT_EML = 'eml';
    const FORMAT_MSG = 'msg';

    /** every .msg is an ole2 compound file and starts with this signature */
    const OLE_SIGNATURE = "\xD0\xCF\x11\xE0\xA1\xB1\x1A\xE1";

    /** the headers the result returns on their own, hence not repeated in ->headers */
    const INDIVIDUAL_HEADERS = ['subject', 'from', 'to', 'cc', 'bcc', 'reply-to', 'date', 'message-id'];

    /**
     * the configured url of the mailparse service, null when none is configured
     */
    public static function getServiceUrl(): ?string
    {
        $url = SpiceConfig::getInstance()->get(self::CONFIG_SERVICE_URL);

        if (!is_string($url) || trim($url) === '') return null;

        return rtrim(trim($url), '/');
    }

    /**
     * true when the parsing is handed over to the mailparse service rather than done in this process
     */
    public static function usesService(): bool
    {
        return self::getServiceUrl() !== null;
    }

    /**
     * true when the given format can be parsed on this instance at all
     *
     * without a configured service an .eml needs the mailparse extension, so this is what a caller
     * asks before offering the import of a mail file
     *
     * @param string|null $format one of the FORMAT_ constants, null asks for both of them
     */
    public static function isAvailable(?string $format = null): bool
    {
        if (self::usesService()) return true;

        if ($format === null) {
            return SpiceMailParseLocal::canParse(self::FORMAT_EML) && SpiceMailParseLocal::canParse(self::FORMAT_MSG);
        }

        return SpiceMailParseLocal::canParse($format);
    }

    /**
     * whether the given file is an .eml or an .msg
     *
     * decided on the content, since a mail dropped into the crm carries whatever name and mime type
     * the browser reported - the name is only the fallback when the content says nothing
     *
     * @param string $content the file, or at least its first 8 bytes
     */
    public static function detectFormat(string $content, ?string $filename = null): string
    {
        if (str_starts_with($content, self::OLE_SIGNATURE)) return self::FORMAT_MSG;

        if ($filename !== null && strtolower(pathinfo($filename, PATHINFO_EXTENSION)) === 'msg') return self::FORMAT_MSG;

        return self::FORMAT_EML;
    }

    /**
     * parses the email file at the given path
     *
     * @param string $path
     * @param string|null $filename the name the file had when it was uploaded, used as a fallback
     *                              hint on the format when the path carries none
     * @param bool $withAttachments false leaves the attachment contents out - the name, mime type
     *                              and size of every attachment are still returned
     * @throws Exception
     */
    public static function parseFile(string $path, ?string $filename = null, bool $withAttachments = true): SpiceMailParseResult
    {
        if (!is_file($path) || !is_readable($path)) {
            throw new Exception('The email file to parse does not exist or cannot be read.');
        }

        $format = self::detectFormat((string) file_get_contents($path, false, null, 0, 8), $filename ?? $path);

        if (self::usesService()) {
            return SpiceMailParseService::parse((string) file_get_contents($path), $filename ?? basename($path), $withAttachments);
        }

        return SpiceMailParseLocal::parseFile($path, $format, $withAttachments);
    }

    /**
     * parses an email file that is already in memory
     *
     * both local parsers read from a file, so without a service the content is staged in the temp
     * directory for the time of the call
     *
     * @throws Exception
     */
    public static function parseContent(string $content, ?string $filename = null, bool $withAttachments = true): SpiceMailParseResult
    {
        if (trim($content) === '') throw new Exception('The email file to parse is empty.');

        if (self::usesService()) {
            return SpiceMailParseService::parse($content, $filename, $withAttachments);
        }

        $format = self::detectFormat($content, $filename);
        $path   = tempnam(sys_get_temp_dir(), 'spicemailparse_');

        if ($path === false) throw new Exception('The email file could not be staged for parsing.');

        try {
            file_put_contents($path, $content);
            return SpiceMailParseLocal::parseFile($path, $format, $withAttachments);
        } finally {
            @unlink($path);
        }
    }

    /**
     * parses an email file that sits in the upload store, i.e. a SpiceAttachment
     *
     * @param string $fileId md5 of the file, as SpiceAttachments stores it
     * @throws Exception
     */
    public static function parseUploadedFile(string $fileId, ?string $filename = null, bool $withAttachments = true): SpiceMailParseResult
    {
        return self::parseFile(StreamFactory::getPathPrefix('upload') . $fileId, $filename, $withAttachments);
    }

    /**
     * brings a date of whatever notation the file carried into the db format, in utc
     *
     * @return string|null null when there is no date, or none that can be read
     */
    public static function normalizeDate(?string $date): ?string
    {
        if ($date === null || trim($date) === '') return null;

        try {
            return (new DateTime($date))->setTimezone(new DateTimeZone('UTC'))->format('Y-m-d H:i:s');
        } catch (Throwable $e) {
            return null;
        }
    }

    /**
     * splits an address string the way it stands in a mail header or in an .msg sender property
     * ("Name <address>", "a@b.com, c@d.com") into the address array the result uses
     *
     * @return array<int, array{name: ?string, email: ?string}>
     */
    public static function splitAddressString(?string $value): array
    {
        $value = trim((string) $value);
        if ($value === '') return [];

        # only split on the comma when there is an address to separate at all - splitting a bare
        # display name would tear "Doe, Jane" in half
        $entries = str_contains($value, '@')
            ? preg_split('/,(?=(?:[^"]*"[^"]*")*[^"]*$)/', $value)
            : [$value];

        $addresses = [];

        foreach ($entries as $entry) {
            $entry = trim($entry);
            if ($entry === '') continue;

            $name = '';

            if (preg_match('/^(.*)<([^>]*)>\s*$/', $entry, $match)) {
                $name  = trim(trim($match[1]), '"\'');
                $email = trim($match[2]);
            } else {
                $email = $entry;
            }

            # an outlook sender that never left the exchange organisation carries an x.400 style
            # address ("EX:/o=.../cn=...") rather than an email one - that is no address, so it is
            # dropped and what is left of the entry is the name
            if (!str_contains($email, '@')) {
                $name  = $name !== '' ? $name : $email;
                $email = '';
            }

            # a mail written without a display name repeats the address as one
            if ($name !== '' && $email !== '' && strcasecmp($name, $email) === 0) $name = '';

            if ($name === '' && $email === '') continue;

            $addresses[] = ['name' => $name !== '' ? $name : null, 'email' => $email !== '' ? $email : null];
        }

        return $addresses;
    }
}
