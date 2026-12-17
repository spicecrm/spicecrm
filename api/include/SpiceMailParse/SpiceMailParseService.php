<?php
/***** SPICE-HEADER-SPACEHOLDER *****/

namespace SpiceCRM\includes\SpiceMailParse;

use SpiceCRM\includes\ErrorHandlers\Exception;
use SpiceCRM\includes\ErrorHandlers\ServiceUnavailableException;
use SpiceCRM\includes\Logger\APILogEntryHandler;
use SpiceCRM\includes\Logger\LoggerManager;

/**
 * hands an email file over to the mailparse service (docker/Dockerfile.mailparse) and turns its
 * answer into a SpiceMailParseResult
 *
 * the file travels as the raw request body rather than base64 encoded in a json envelope, which
 * keeps a 20 MB mail from growing by a third on the way, and the service reads the file's own
 * signature to tell an .eml from an .msg - the file name is only sent along as a hint
 */
class SpiceMailParseService
{
    /** seconds to wait for the service before giving up */
    const TIMEOUT = 60;

    /** route the call is logged under in sysapilog */
    const LOG_ROUTE = '/spicemailparse/parse';

    /** what the mail itself and the attachment contents are replaced by in the api log */
    const LOG_PLACEHOLDER = '<filecontent>';

    /** an answer that is not the json we expect is cut off at this length in the api log */
    const LOG_MAX_LENGTH = 4096;

    /**
     * @param string $content the raw file
     * @param string|null $filename only used by the service as a fallback hint on the format
     * @param bool $withAttachments false leaves the attachment contents out of the answer
     * @throws Exception|ServiceUnavailableException
     */
    public static function parse(string $content, ?string $filename = null, bool $withAttachments = true): SpiceMailParseResult
    {
        $url = self::buildUrl($withAttachments);

        $headers = ['Content-Type: application/octet-stream', 'Content-Length: ' . strlen($content)];
        if ($filename !== null && $filename !== '') {
            # header values are latin-1 by definition, an umlaut in the name would break the request
            $headers[] = 'X-Filename: ' . preg_replace('/[^\x20-\x7E]/', '_', $filename);
        }

        $curlOptions = [
            CURLOPT_URL            => $url,
            CURLOPT_CUSTOMREQUEST  => 'POST',
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_POSTFIELDS     => $content,
            CURLOPT_HTTPHEADER     => $headers,
            CURLOPT_HEADER         => false,
            CURLOPT_TIMEOUT        => self::TIMEOUT,
        ];

        $curl = curl_init();
        curl_setopt_array($curl, $curlOptions);

        $logEntryHandler = new APILogEntryHandler();
        $logEntryHandler->generateOutgoingLogEntry(self::cleanseRequestForLog($curlOptions), self::LOG_ROUTE);
        $logEntryHandler->writeOutogingLogEntry();

        $response = curl_exec($curl);

        # decoded once, here, and handed to the log cleanser as well - the answer holds every
        # attachment of the mail, and parsing that twice is nothing to do for a log entry
        $decoded = $response === false ? null : json_decode((string) $response, true);

        $logEntryHandler->updateOutgoingLogEntry($curl, self::cleanseResponseForLog((string) $response, $decoded));

        $error    = curl_error($curl);
        $httpCode = (int) curl_getinfo($curl, CURLINFO_HTTP_CODE);
        curl_close($curl);

        if ($response === false || $httpCode === 0) {
            LoggerManager::getLogger()->error("spicemailparse: the mailparse service at $url could not be reached: $error");
            throw (new ServiceUnavailableException('The mailparse service could not be reached. Contact Admin, see CRM log.'))->setFatal(false);
        }

        $message = is_array($decoded) ? ($decoded['error'] ?? '') : '';

        if ($httpCode >= 500) {
            LoggerManager::getLogger()->error("spicemailparse: the mailparse service answered HTTP $httpCode: " . ($message ?: $response));
            throw (new ServiceUnavailableException('The mailparse service is not available. Contact Admin, see CRM log.'))->setFatal(false);
        }

        # 4xx is about the file that was sent, not about the service being down
        if ($httpCode !== 200) {
            throw new Exception('The email file could not be parsed: ' . ($message ?: "the mailparse service answered HTTP $httpCode"));
        }

        if (!is_array($decoded)) {
            throw new Exception('The mailparse service returned an answer that could not be read.');
        }

        return self::toResult($decoded);
    }

    /**
     * the request as it goes into the api log
     *
     * what is posted is the mail file itself - up to MAX_CONTENT_LENGTH_MB of binary, and every
     * byte of it either already in the crm or of no use in a log. it is replaced by a placeholder
     * so what stays is what a log is read for: url, method, headers, status and runtime
     *
     * @param array $curlOptions
     * @return array
     */
    private static function cleanseRequestForLog(array $curlOptions): array
    {
        $curlOptions[CURLOPT_POSTFIELDS] = self::LOG_PLACEHOLDER;

        return $curlOptions;
    }

    /**
     * the answer as it goes into the api log
     *
     * same reasoning the other way round: the parsed mail is worth reading, the base64 content of
     * its attachments is not - every attachment keeps its name, mime type and size and loses only
     * its content
     *
     * @param string $response the answer as it came in
     * @param array|null $decoded the same answer, already json decoded, or null when it is no json
     * @return string
     */
    private static function cleanseResponseForLog(string $response, ?array $decoded): string
    {
        # an answer that is not the json of the service (an error page of a proxy in front of it,
        # for instance) is logged as it came, but not in full length
        if (!is_array($decoded)) {
            return strlen($response) > self::LOG_MAX_LENGTH
                ? substr($response, 0, self::LOG_MAX_LENGTH) . ' ...'
                : $response;
        }

        foreach ($decoded['attachments'] ?? [] as $index => $attachment) {
            if (!isset($attachment['content'])) continue;
            $decoded['attachments'][$index]['content'] = self::LOG_PLACEHOLDER;
        }

        return (string) json_encode($decoded, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
    }

    /**
     * the endpoint to post to - the configured url may already point at /parse or just at the
     * service itself
     */
    private static function buildUrl(bool $withAttachments): string
    {
        $url = (string) SpiceMailParse::getServiceUrl();

        if (!str_ends_with($url, '/parse')) $url .= '/parse';

        return $withAttachments ? $url : $url . '?attachments=false';
    }

    /**
     * maps the json answer of the service onto the result object
     */
    private static function toResult(array $response): SpiceMailParseResult
    {
        $attachments = [];

        foreach ($response['attachments'] ?? [] as $attachment) {
            $attachments[] = new SpiceMailParseAttachment(
                name:      $attachment['name'] ?? null,
                mimeType:  $attachment['mimeType'] ?? 'application/octet-stream',
                size:      (int) ($attachment['size'] ?? 0),
                contentId: $attachment['contentId'] ?? null,
                inline:    (bool) ($attachment['inline'] ?? false),
                content:   $attachment['content'] ?? null,
                error:     $attachment['error'] ?? null
            );
        }

        return new SpiceMailParseResult(
            format:       ($response['format'] ?? '') === SpiceMailParse::FORMAT_MSG ? SpiceMailParse::FORMAT_MSG : SpiceMailParse::FORMAT_EML,
            subject:      (string) ($response['subject'] ?? ''),
            from:         self::addresses($response['from'] ?? []),
            to:           self::addresses($response['to'] ?? []),
            cc:           self::addresses($response['cc'] ?? []),
            bcc:          self::addresses($response['bcc'] ?? []),
            replyTo:      self::addresses($response['replyTo'] ?? []),
            bodyText:     $response['bodyText'] ?? null,
            bodyHtml:     $response['bodyHtml'] ?? null,
            attachments:  $attachments,
            dateSent:     SpiceMailParse::normalizeDate((string) ($response['date'] ?? $response['dateRaw'] ?? '')),
            dateRaw:      $response['dateRaw'] ?? null,
            messageId:    $response['messageId'] ?? null,
            messageClass: $response['messageClass'] ?? null,
            headers:      is_array($response['headers'] ?? null) ? $response['headers'] : []
        );
    }

    /**
     * the service already returns [{name, email}, ...] - this only makes sure nothing but that
     * shape ever leaves the class
     */
    private static function addresses(array $addresses): array
    {
        $result = [];

        foreach ($addresses as $address) {
            if (!is_array($address)) continue;

            $name  = trim((string) ($address['name'] ?? ''));
            $email = trim((string) ($address['email'] ?? ''));
            if ($name === '' && $email === '') continue;

            $result[] = ['name' => $name !== '' ? $name : null, 'email' => $email !== '' ? $email : null];
        }

        return $result;
    }
}
