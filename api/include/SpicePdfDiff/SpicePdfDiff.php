<?php
/***** SPICE-HEADER-SPACEHOLDER *****/

namespace SpiceCRM\includes\SpicePdfDiff;

use SpiceCRM\includes\DataStreams\StreamFactory;
use SpiceCRM\includes\ErrorHandlers\BadRequestException;
use SpiceCRM\includes\ErrorHandlers\Exception;
use SpiceCRM\includes\ErrorHandlers\NotFoundException;
use SpiceCRM\includes\ErrorHandlers\ServiceUnavailableException;
use SpiceCRM\includes\Logger\LoggerManager;
use SpiceCRM\includes\SpiceBeans\SpiceBean;
use SpiceCRM\includes\SpiceCurlWrapper\SpiceCurlWrapper;
use SpiceCRM\includes\SugarObjects\SpiceConfig;

/**
 * client of the pdf diff service (docker/Dockerfile.pdfdiff): compares the text of two pdf files word by word and returns a pdf with both side by side, removed words red and added words green
 *
 * the service url is the config value PdfDiff.serviceUrl (administration: Document Management > PDF Diff)
 */
class SpicePdfDiff
{
    /** config value holding the url of the pdf diff service */
    const CONFIG_SERVICE_URL = 'PdfDiff.serviceUrl';

    /**
     * whether the url of the service is configured
     * @return bool
     */
    public static function isConfigured(): bool
    {
        $url = SpiceConfig::getInstance()->get(self::CONFIG_SERVICE_URL);

        return is_string($url) && trim($url) !== '';
    }

    /**
     * the configured url of the service without a trailing slash
     * @return string
     * @throws Exception when no service url is configured
     */
    public static function getServiceUrl(): string
    {
        if (!self::isConfigured()) {
            throw new Exception('The pdf diff service is not configured (' . self::CONFIG_SERVICE_URL . ').');
        }

        return rtrim(trim(SpiceConfig::getInstance()->get(self::CONFIG_SERVICE_URL)), '/');
    }

    /**
     * compare the pdf file of one record with the pdf file of another record of the same module, e.g. a document revision with a previous one
     * @param SpiceBean $changed the record holding the newer file
     * @param SpiceBean $original the record holding the file it is compared against
     * @param string $fieldPrefix the file field holding the pdf, e.g. file_pdf
     * @param array{mode?: string, originalLabel?: string, changedLabel?: string, texts?: array<string, string>} $settings the layout (full or changes), the captions of both columns and the texts of the result, see diff()
     * @return array{file: string, file_name: string, file_mime_type: string, pages_total: int, pages_differ: int, words_removed: int, words_added: int, changes: array<int, array{type: string, originalPage: int|null, changedPage: int|null, originalText: string, changedText: string, outputPage: int}>} the result pdf base64 encoded, how much differs and the index of the changes
     * @throws BadRequestException when the module has no such file field or a file is no pdf
     * @throws NotFoundException when a record has no file in the field
     * @throws Exception when the service is not configured or rejects the files
     * @throws ServiceUnavailableException when the service cannot be reached or fails
     */
    public static function compareRecordFiles(SpiceBean $changed, SpiceBean $original, string $fieldPrefix, array $settings = []): array
    {
        if (!isset($changed->field_defs[$fieldPrefix . '_md5'])) {
            throw new BadRequestException("The module {$changed->_module} has no file field $fieldPrefix.");
        }

        $diff = self::diff(self::readRecordPdf($original, $fieldPrefix), self::readRecordPdf($changed, $fieldPrefix), $settings);
        $suffix = ($settings['mode'] ?? '') === 'changes' ? '_changes.pdf' : '_diff.pdf';

        return [
            'file'           => $diff['file'],
            'file_name'      => pathinfo((string) $changed->{$fieldPrefix . '_name'}, PATHINFO_FILENAME) . $suffix,
            'file_mime_type' => 'application/pdf',
            'pages_total'    => (int) $diff['pagesTotal'],
            'pages_differ'   => (int) $diff['pagesDiffer'],
            'words_removed'  => (int) $diff['wordsRemoved'],
            'words_added'    => (int) $diff['wordsAdded'],
            'changes'        => $diff['changes'],
        ];
    }

    /**
     * the comparison of the original and the changed pdf, compressed, every change a bookmark: either each page of both side by side (mode full) or only the changed sections (mode changes); words only in the original red, only in the changed pdf green, changed lines marked in the margin; rotated text such as a watermark is left out
     * @param string $original the raw original pdf
     * @param string $changed the raw changed pdf
     * @param array{mode?: string, originalLabel?: string, changedLabel?: string, texts?: array<string, string>} $settings mode full (default) or changes, the captions of both columns, and the texts page, removed, added and replaced of the result
     * @return array{file: string, pagesTotal: int, pagesDiffer: int, wordsRemoved: int, wordsAdded: int, changes: array<int, array{type: string, originalPage: int|null, changedPage: int|null, originalText: string, changedText: string, outputPage: int}>}
     * @throws Exception when the service is not configured or rejects the files
     * @throws ServiceUnavailableException when the service cannot be reached or fails
     */
    public static function diff(string $original, string $changed, array $settings = []): array
    {
        $url = self::getServiceUrl() . '/diff';

        # the request carries both pdfs and the answer the result, none of them belongs in the api log
        $response = SpiceCurlWrapper::postRequest($url)
            ->setContentType('application/json')
            ->setPostFields(array_filter([
                'original'      => base64_encode($original),
                'changed'       => base64_encode($changed),
                'output'        => 'json',
                'mode'          => $settings['mode'] ?? '',
                'originalLabel' => $settings['originalLabel'] ?? '',
                'changedLabel'  => $settings['changedLabel'] ?? '',
                'texts'         => (object) array_filter($settings['texts'] ?? []),
            ]))
            ->disableLogger()
            ->send();

        $httpCode = $response->getHttpCode();
        $result = json_decode((string) $response->getRawResponse(), true);
        $error = $result['error'] ?? '';

        if ($httpCode === 0 || $httpCode >= 500) {
            LoggerManager::getLogger()->error("pdfdiff: $url answered HTTP $httpCode: " . ($error ?: $response->getErrors()));
            throw (new ServiceUnavailableException('The pdf comparison service is not available. Contact Admin, see CRM log.'))->setFatal(false);
        }

        if ($httpCode !== 200 || !is_array($result)) {
            throw new Exception('The pdf files could not be compared: ' . ($error ?: "HTTP $httpCode"));
        }

        return $result;
    }

    /**
     * the raw pdf stored in a file field of the record
     * @param SpiceBean $bean
     * @param string $fieldPrefix
     * @return string
     * @throws NotFoundException when the record has no file in the field
     * @throws BadRequestException when the file is no pdf
     */
    private static function readRecordPdf(SpiceBean $bean, string $fieldPrefix): string
    {
        $md5 = (string) $bean->{$fieldPrefix . '_md5'};
        $content = $md5 === '' ? false : @file_get_contents(StreamFactory::getPathPrefix('upload') . $md5);

        if ($content === false || $content === '') {
            throw new NotFoundException("The record {$bean->id} has no file in $fieldPrefix.");
        }

        $mimeType = (string) $bean->{$fieldPrefix . '_mime_type'};
        if ($mimeType !== '' && $mimeType !== 'application/pdf') {
            throw new BadRequestException("The file of record {$bean->id} in $fieldPrefix is no pdf.");
        }

        return $content;
    }
}
