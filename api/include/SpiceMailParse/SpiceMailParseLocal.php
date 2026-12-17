<?php
/***** SPICE-HEADER-SPACEHOLDER *****/

namespace SpiceCRM\includes\SpiceMailParse;

use DateTimeZone;
use Hfig\MAPI;
use Hfig\MAPI\Message\Message as MapiMessage;
use Hfig\MAPI\OLE\Pear;
use SpiceCRM\includes\ErrorHandlers\Exception;
use SpiceCRM\includes\Logger\LoggerManager;
use Throwable;

/**
 * parses an email file inside the php process: .eml on the mailparse extension, .msg on hfig/mapi
 *
 * this is what SpiceMailParse falls back to as long as no mailparse service is configured. do not
 * call it directly unless the local parser is explicitly wanted - SpiceMailParse picks the parser
 * and both of them return the same SpiceMailParseResult
 */
class SpiceMailParseLocal
{
    /**
     * a mail is written by a machine, so the parts of a forwarded mail sit below the part that
     * carries it - those prefixes mark them, and they are collected during the walk over the
     * structure, which mailparse reports depth first
     */
    private array $nestedPrefixes = [];

    /**
     * parses the file at the given path
     *
     * @param string $path
     * @param string $format SpiceMailParse::FORMAT_EML or SpiceMailParse::FORMAT_MSG
     * @param bool $withAttachments false leaves the (potentially large) attachment contents out
     * @return SpiceMailParseResult
     * @throws Exception
     */
    public static function parseFile(string $path, string $format, bool $withAttachments = true): SpiceMailParseResult
    {
        return $format === SpiceMailParse::FORMAT_MSG
            ? self::parseMsg($path, $withAttachments)
            : (new self())->parseEml($path, $withAttachments);
    }

    /**
     * true when this instance can parse the given format on its own
     */
    public static function canParse(string $format): bool
    {
        return $format === SpiceMailParse::FORMAT_MSG
            ? class_exists(MAPI\MapiMessageFactory::class)
            : function_exists('mailparse_msg_parse_file');
    }

    # ---------------------------------------------------------------- eml (mailparse extension)

    /**
     * parses an rfc822 mail with the mailparse extension
     *
     * @throws Exception
     */
    public function parseEml(string $path, bool $withAttachments = true): SpiceMailParseResult
    {
        if (!self::canParse(SpiceMailParse::FORMAT_EML)) {
            throw new Exception(
                'Reading .eml files requires the PHP mailparse extension, which is not installed on this instance. '
                . 'Configure ' . SpiceMailParse::CONFIG_SERVICE_URL . ' to have them parsed by the mailparse service instead.'
            );
        }

        $mime = @mailparse_msg_parse_file($path);
        if (!$mime) throw new Exception('The .eml file could not be parsed.');

        $this->nestedPrefixes = [];

        try {
            $structure = mailparse_msg_get_structure($mime);
            $rootData  = mailparse_msg_get_part_data(mailparse_msg_get_part($mime, '1'));
            $headers   = $rootData['headers'] ?? [];

            # the body of the mail itself and, kept apart from it, the body of a mail it carries:
            # the latter may not replace the former, but a pure forward has nothing else to show
            $bodies       = [];
            $nestedBodies = [];
            $attachments  = [];

            foreach ($structure as $partName) {
                $part     = mailparse_msg_get_part($mime, $partName);
                $partData = mailparse_msg_get_part_data($part);

                $contentTypeRaw = (string) ($partData['content-type'] ?? '');
                $contentType    = strtolower(trim(explode(';', $contentTypeRaw)[0]));

                # a multipart part is the container of the parts below it, not content of its own
                if (str_starts_with($contentType, 'multipart/')) continue;

                $isNested = $this->isNested($partName);

                # a carried mail is one single attachment - the parts below it belong to it and are
                # not attachments of the mail that is being parsed
                if ($contentType === 'message/rfc822') {
                    $this->nestedPrefixes[] = $partName . '.';
                    if (!$isNested) {
                        $attachments[] = $this->emlAttachment($part, $path, $partData, $contentType, $withAttachments);
                    }
                    continue;
                }

                $disposition = strtolower((string) ($partData['content-disposition'] ?? ''));
                $filename    = (string) ($partData['disposition-filename'] ?? $partData['content-name'] ?? '');
                $isText      = $contentType === 'text/plain' || $contentType === 'text/html';

                if (!$isText || str_contains($disposition, 'attachment') || $filename !== '') {
                    if (!$isNested) {
                        $attachments[] = $this->emlAttachment($part, $path, $partData, $contentType, $withAttachments);
                    }
                    continue;
                }

                $decoded = self::extractPart($part, $path);

                # a part announced as text but carrying binary only travels on as garbage. it has to
                # be recognised here, on the raw bytes: the charset fallback below maps every byte it
                # is given onto a valid latin-1 code point, which turns binary into perfectly well
                # formed utf-8 and hides it from every check made afterwards
                if (self::looksBinary($decoded)) {
                    LoggerManager::getLogger()->warn(
                        "spicemailparse: skipped part $partName, it is announced as $contentType but carries binary content"
                    );
                    continue;
                }

                $decoded = trim(self::toUtf8($decoded, $partData, $contentTypeRaw));
                if ($decoded === '') continue;

                $key = $contentType === 'text/html' ? 'html' : 'text';

                # the body is the first non empty part of its type; a later one is a signature, a
                # tracking wrapper or the content of something embedded, none of which may replace it
                if ($isNested) {
                    $nestedBodies[$key] ??= $decoded;
                } else {
                    $bodies[$key] ??= $decoded;
                }
            }

            if (empty($bodies)) $bodies = $nestedBodies;

            $dateRaw = self::headerValue($headers, 'date');

            return new SpiceMailParseResult(
                format:       SpiceMailParse::FORMAT_EML,
                subject:      self::decodeHeader(self::headerValue($headers, 'subject')),
                from:         self::emlAddresses($headers, 'from'),
                to:           self::emlAddresses($headers, 'to'),
                cc:           self::emlAddresses($headers, 'cc'),
                bcc:          self::emlAddresses($headers, 'bcc'),
                replyTo:      self::emlAddresses($headers, 'reply-to'),
                bodyText:     $bodies['text'] ?? null,
                bodyHtml:     $bodies['html'] ?? null,
                attachments:  $attachments,
                dateSent:     SpiceMailParse::normalizeDate($dateRaw),
                dateRaw:      $dateRaw !== '' ? $dateRaw : null,
                messageId:    self::headerValue($headers, 'message-id') ?: null,
                messageClass: null,
                headers:      self::remainingHeaders($headers)
            );
        } finally {
            mailparse_msg_free($mime);
        }
    }

    /**
     * true when the part sits inside a mail carried by the one that is being parsed
     */
    private function isNested(string $partName): bool
    {
        foreach ($this->nestedPrefixes as $prefix) {
            if (str_starts_with($partName, $prefix)) return true;
        }

        return false;
    }

    /**
     * builds one attachment out of a mime part
     *
     * @param resource $part
     */
    private function emlAttachment($part, string $path, array $partData, string $contentType, bool $withContent): SpiceMailParseAttachment
    {
        $name = trim((string) ($partData['disposition-filename'] ?? $partData['content-name'] ?? ''));
        $name = $name !== '' ? self::decodeHeader($name) : null;

        $contentId   = trim((string) ($partData['content-id'] ?? ''), " \t<>");
        $disposition = strtolower((string) ($partData['content-disposition'] ?? ''));

        $attachment = new SpiceMailParseAttachment(
            name:      $name,
            mimeType:  $contentType !== '' ? $contentType : 'application/octet-stream',
            size:      0,
            contentId: $contentId !== '' ? $contentId : null,
            inline:    str_contains($disposition, 'inline') || ($disposition === '' && $contentId !== ''),
            content:   null
        );

        try {
            $content = self::extractPart($part, $path);
            $attachment->size = strlen($content);
            if ($withContent) $attachment->content = base64_encode($content);

            # a carried mail is announced by nothing but its content type, so it is named after the
            # subject it carries itself rather than after nothing at all
            if ($attachment->name === null && $contentType === 'message/rfc822') {
                $attachment->name = self::nameOfCarriedMail($content);
            }
        } catch (Throwable $e) {
            $attachment->error = 'Could not decode attachment: ' . $e->getMessage();
        }

        if ($attachment->name === null && $contentType === 'message/rfc822') $attachment->name = 'attached-message.eml';

        return $attachment;
    }

    /**
     * the file name a carried mail gets: its own subject, or null when it has none
     */
    private static function nameOfCarriedMail(string $content): ?string
    {
        if (!preg_match('/^subject:[ \t]*(.*)$/mi', substr($content, 0, 8192), $match)) return null;

        $subject = trim(self::decodeHeader(trim($match[1])));
        if ($subject === '') return null;

        # the name ends up as a file name, so everything a file name may not carry has to go
        $subject = trim(preg_replace('#[/\\\\:*?"<>|\x00-\x1F]+#', ' ', $subject));

        return $subject === '' ? null : mb_substr($subject, 0, 120) . '.eml';
    }

    /**
     * the decoded content of one mime part
     *
     * mailparse_msg_extract_part_file() already resolves the transfer encoding (base64 /
     * quoted-printable) and echoes the decoded content, so decoding it a second time would turn
     * the part into binary garbage
     *
     * @param resource $part
     */
    private static function extractPart($part, string $path): string
    {
        ob_start();
        mailparse_msg_extract_part_file($part, $path);

        return (string) ob_get_clean();
    }

    /**
     * the addresses of one header, as [['name' => ..., 'email' => ...], ...]
     */
    private static function emlAddresses(array $headers, string $name): array
    {
        $raw = self::headerValue($headers, $name);
        if (trim($raw) === '') return [];

        $addresses = [];

        foreach (mailparse_rfc822_parse_addresses($raw) as $entry) {
            $address = trim((string) ($entry['address'] ?? ''));
            $display = trim((string) ($entry['display'] ?? ''));

            # mailparse repeats the address as the display name when the header carries no name;
            # a "display name" without an @ in the address is all an internal outlook sender has
            if (strcasecmp($display, $address) === 0) $display = '';
            if (!str_contains($address, '@')) {
                $display = trim($display . ' ' . $address);
                $address = '';
            }

            if ($address === '' && $display === '') continue;

            $addresses[] = [
                'name'  => $display !== '' ? self::decodeHeader($display) : null,
                'email' => $address !== '' ? $address : null,
            ];
        }

        return $addresses;
    }

    /**
     * one header as a string - mailparse hands a header back as an array when the mail carries it
     * more than once, of which only the first occurrence is the one that was meant
     */
    private static function headerValue(array $headers, string $name): string
    {
        $value = $headers[$name] ?? '';
        if (is_array($value)) $value = reset($value) ?: '';

        return (string) $value;
    }

    /**
     * every header except the ones the result returns individually
     */
    private static function remainingHeaders(array $headers): array
    {
        $remaining = [];

        foreach ($headers as $name => $value) {
            if (in_array(strtolower((string) $name), SpiceMailParse::INDIVIDUAL_HEADERS, true)) continue;
            $remaining[$name] = is_array($value) ? implode(', ', $value) : (string) $value;
        }

        return $remaining;
    }

    /**
     * decodes the rfc 2047 encoded words ("=?utf-8?B?...?=") a header carries anything but us-ascii in
     *
     * iconv rather than mb_decode_mimeheader: a long subject is split into several encoded words, and
     * rfc 2047 has the whitespace between two adjacent ones dropped when they are joined -
     * mb_decode_mimeheader keeps it and tears a word in half ("Kreisl aufwirtschaft").
     * CONTINUE_ON_ERROR hands back what it could read instead of failing on an unknown charset
     */
    private static function decodeHeader(string $value): string
    {
        if ($value === '') return '';

        $decoded = iconv_mime_decode($value, ICONV_MIME_DECODE_CONTINUE_ON_ERROR, 'UTF-8');

        return $decoded === false ? $value : $decoded;
    }

    /**
     * converts the content of a text part to utf-8, using whatever the mail declares - and, when it
     * declares nothing, the charsets that actually occur in mail
     */
    private static function toUtf8(string $content, array $partData, string $contentTypeRaw): string
    {
        $charset = strtoupper(trim((string) ($partData['charset'] ?? '')));

        if ($charset === '' && preg_match('/charset=["\']?([^"\';\s]+)/i', $contentTypeRaw, $match)) {
            $charset = strtoupper($match[1]);
        }

        # html parts frequently declare their charset only in a meta tag, while the mime header
        # carries none - without this the western european charsets below never win
        if ($charset === '' && preg_match('/<meta[^>]+charset=["\']?([a-z0-9_\-]+)/i', $content, $match)) {
            $charset = strtoupper($match[1]);
        }

        if ($charset !== '' && $charset !== 'UTF-8') {
            return (string) mb_convert_encoding($content, 'UTF-8', $charset);
        }

        if ($charset === '' && !mb_check_encoding($content, 'UTF-8')) {
            # mb_convert_encoding's 'auto' list holds no western european charset, so it replaces
            # every umlaut and accent of a latin-1 mail with a literal '?'
            return (string) mb_convert_encoding($content, 'UTF-8', 'UTF-8, ISO-8859-15, ISO-8859-1, Windows-1252');
        }

        return $content;
    }

    /**
     * true when a mail part announced as text is in fact binary
     *
     * text never carries a nul byte, and outside of tab, carriage return and line feed it carries
     * next to no control characters at all - in any charset - while binary is full of them
     */
    private static function looksBinary(string $content): bool
    {
        if ($content === '') return false;
        if (str_contains($content, "\0")) return true;

        # count on a sample rather than the whole part: a newsletter body runs into hundreds of
        # kilobytes and the first few are already decisive
        $sample = substr($content, 0, 4096);

        # strip everything that is not a control character, so what is left is exactly the ones that
        # are - tab, carriage return and line feed are not in the class, they belong to text
        $controls = strlen(preg_replace('/[^\x01-\x08\x0B\x0C\x0E-\x1F\x7F]/', '', $sample));

        return $controls / strlen($sample) > 0.05;
    }

    # ------------------------------------------------------------------------- msg (hfig/mapi)

    /**
     * parses an outlook .msg file with hfig/mapi
     *
     * @throws Exception
     */
    public static function parseMsg(string $path, bool $withAttachments = true): SpiceMailParseResult
    {
        try {
            $messageFactory  = new MAPI\MapiMessageFactory();
            $documentFactory = new Pear\DocumentFactory();
            $msg             = $messageFactory->parseMessage($documentFactory->createFromFile($path));
        } catch (Throwable $e) {
            throw new Exception('The .msg file could not be parsed: ' . $e->getMessage());
        }

        $properties = $msg->properties();

        $recipients = ['to' => [], 'cc' => [], 'bcc' => [], 'from' => []];

        foreach ($msg->getRecipients() as $recipient) {
            $type = strtolower((string) $recipient->getType());
            if (!isset($recipients[$type])) continue;

            $name  = trim((string) $recipient->getName());
            $email = trim((string) $recipient->getEmail());
            if ($name === '' && $email === '') continue;

            # an internal exchange recipient carries an x.400 style address rather than an email one
            if (!str_contains($email, '@')) {
                $name  = $name !== '' ? $name : $email;
                $email = '';
            }

            $recipients[$type][] = ['name' => $name !== '' ? $name : null, 'email' => $email !== '' ? $email : null];
        }

        # the sender is a property of the message rather than a recipient, and reads "Name <address>"
        $from = self::msgSender($msg, $recipients['from']);

        $bodyHtml = null;
        $bodyText = null;

        try {
            $bodyHtml = $msg->getBodyHTML() ?: null;

            if ($bodyHtml !== null) {
                $bodyHtml = self::convertMsgHtmlBodyToUtf8($bodyHtml, $msg);
            }
        } catch (Throwable $e) {
            LoggerManager::getLogger()->warn('spicemailparse: could not read the html body of the .msg: ' . $e->getMessage());
        }

        try {
            $bodyText = $msg->getBody() ?: null;
        } catch (Throwable $e) {
            # an .msg holding nothing but an rtf body has neither of the two
            LoggerManager::getLogger()->warn('spicemailparse: could not read the text body of the .msg: ' . $e->getMessage());
        }

        $sendTime = $msg->getSendTime();

        return new SpiceMailParseResult(
            format:       SpiceMailParse::FORMAT_MSG,
            subject:      (string) ($properties['subject'] ?? ''),
            from:         $from,
            to:           $recipients['to'],
            cc:           $recipients['cc'],
            bcc:          $recipients['bcc'],
            replyTo:      [],
            bodyText:     $bodyText,
            bodyHtml:     $bodyHtml,
            attachments:  self::msgAttachments($msg, $withAttachments),
            dateSent:     $sendTime ? $sendTime->setTimezone(new DateTimeZone('UTC'))->format('Y-m-d H:i:s') : null,
            dateRaw:      $sendTime ? $sendTime->format(DATE_RFC2822) : null,
            messageId:    $msg->getInternetMessageId() ?: null,
            messageClass: trim((string) ($properties['message_class'] ?? '')) ?: null,
            headers:      self::msgHeaders((string) ($properties['transport_message_headers'] ?? ''))
        );
    }

    /**
     * the attachments of an .msg, with the same fallback for the ones that do not hand their content
     * over as a string that Email::convertMessageToBean() uses
     *
     * @return SpiceMailParseAttachment[]
     */
    private static function msgAttachments($msg, bool $withContent): array
    {
        $attachments = [];

        foreach ($msg->getAttachments() as $attachment) {
            $name      = trim((string) $attachment->getFilename());
            $mimeType  = trim((string) $attachment->getMimeType());
            $contentId = trim(
                (string) $attachment->getContentId(),
                "<> \t\n\r\0\x0B"
            );

            $contentId = preg_replace(
                '/^cid:/i',
                '',
                $contentId
            );

            $entry = new SpiceMailParseAttachment(
                name:      $name !== '' ? $name : null,
                mimeType:  $mimeType !== '' ? $mimeType : 'application/octet-stream',
                size:      0,
                contentId: $contentId !== '' ? $contentId : null,
                inline:    $contentId !== '',
                content:   null
            );

            try {
                $content = self::msgAttachmentContent($attachment);
                $entry->size = strlen($content);
                if ($withContent) $entry->content = base64_encode($content);
                if ($content === '') $entry->error = 'The attachment carries no readable content.';
            } catch (Throwable $e) {
                $entry->error = 'Could not extract attachment: ' . $e->getMessage();
            }

            $attachments[] = $entry;
        }

        return $attachments;
    }

    /**
     * the raw content of one .msg attachment
     *
     * getData() hands an embedded object back as an object rather than as a string - those have to
     * be written through the stream the library offers
     */
    private static function msgAttachmentContent($attachment): string
    {
        $data = $attachment->getData();
        if (is_string($data)) return $data;

        if (!is_callable([$attachment, 'copyToStream'])) return '';

        $stream = tmpfile();

        try {
            $attachment->copyToStream($stream);
            return (string) file_get_contents(stream_get_meta_data($stream)['uri']);
        } finally {
            fclose($stream);
        }
    }

    /**
     * the transport header block of an .msg as a name => value map, folded lines joined
     */
    private static function msgHeaders(string $raw): array
    {
        if (trim($raw) === '') return [];

        $headers = [];
        $current = null;

        foreach (preg_split('/\r\n|\r|\n/', $raw) as $line) {
            if ($line === '') continue;

            if (($line[0] === ' ' || $line[0] === "\t") && $current !== null) {
                $headers[$current] .= ' ' . trim($line);
                continue;
            }

            if (!str_contains($line, ':')) continue;

            [$name, $value] = explode(':', $line, 2);
            $name = trim($name);
            if ($name === '' || in_array(strtolower($name), SpiceMailParse::INDIVIDUAL_HEADERS, true)) {
                $current = null;
                continue;
            }

            # a header the mail carries more than once (Received, ...) keeps its first occurrence
            if (isset($headers[$name])) {
                $current = null;
                continue;
            }

            $current = $name;
            $headers[$current] = self::decodeHeader(trim($value));
        }

        return $headers;
    }

    /**
     * Extracts the sender of an .msg, falling back to the send-account properties
     * when outlook only provides a legacy exchange address.
     *
     * @param MapiMessage $msg
     * @param array $recipientFrom
     * @return array|array[]
     */
    private static function msgSender(MapiMessage $msg, array $recipientFrom): array
    {
        $from = SpiceMailParse::splitAddressString((string) $msg->getSender());

        if (!empty($from[0]['email'])
            && filter_var($from[0]['email'], FILTER_VALIDATE_EMAIL)) {
            return $from;
        }

        foreach ([0x0E28, 0x0E29] as $propertyId) {
            $value = $msg->properties()->get($propertyId);

            if (!is_string($value) || trim($value, "\0") === '') {
                continue;
            }

            $parts = explode("\x01", trim($value, "\0"));

            foreach (array_reverse($parts) as $part) {
                $part = trim($part, "\0 \t\r\n");

                if (!filter_var($part, FILTER_VALIDATE_EMAIL)) {
                    continue;
                }

                if (!empty($from)) {
                    $from[0]['email'] = $part;
                    return $from;
                }

                return [[
                    'name'  => null,
                    'email' => $part,
                ]];
            }
        }

        if (!empty($recipientFrom)) {
            return $recipientFrom;
        }

        return $from;
    }

    /**
     * Converts an MSG HTML body to UTF-8 using its internet code page.
     *
     * If the code page is missing, already represents UTF-8, or is not supported,
     * the body is returned unchanged.
     */
    private static function convertMsgHtmlBodyToUtf8(string $body, MapiMessage $message): string
    {
        $internetCpid = $message->properties()->get('internet_cpid');

        # 65001 is already UTF-8
        if (!is_int($internetCpid) || $internetCpid === 65001) {
            return $body;
        }

        $sourceEncoding = self::getEncodingForMsgCodePage($internetCpid);

        if ($sourceEncoding === null) {
            return $body;
        }

        $body = mb_convert_encoding($body, 'UTF-8', $sourceEncoding);

        # the bytes are UTF-8 now, so do not leave an old Windows/ISO charset declaration behind
        $pattern = '#<\s*meta\b[^>]*charset\s*=\s*["\']?[^"\'>\s;]+[^>]*>#is';

        if (preg_match($pattern, $body) === 1) {
            $body = preg_replace(
                $pattern,
                '<meta charset="UTF-8">',
                $body,
                1
            );
        }

        return $body;
    }

    /**
     * Maps a Windows code page identifier to an mbstring encoding name.
     */
    private static function getEncodingForMsgCodePage(int $codePage): ?string
    {
        return match ($codePage) {
            20127 => 'ASCII',

            28591 => 'ISO-8859-1',
            28592 => 'ISO-8859-2',
            28593 => 'ISO-8859-3',
            28594 => 'ISO-8859-4',
            28595 => 'ISO-8859-5',
            28596 => 'ISO-8859-6',
            28597 => 'ISO-8859-7',
            28598 => 'ISO-8859-8',
            28599 => 'ISO-8859-9',

            932 => 'CP932',
            936 => 'CP936',
            949 => 'UHC',
            950 => 'CP950',

            1200 => 'UTF-16LE',
            1201 => 'UTF-16BE',
            65001 => 'UTF-8',

            1251 => 'Windows-1251',
            1252 => 'Windows-1252',

            default => null,
        };
    }
}
