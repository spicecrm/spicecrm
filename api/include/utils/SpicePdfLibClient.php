<?php

namespace SpiceCRM\includes\utils;

use SpiceCRM\includes\ErrorHandlers\Exception;
use SpiceCRM\includes\SugarObjects\SpiceConfig;

/**
 * calls the docker/pdflib REST service (see docker/Dockerfile.pdflib and docker/readme.md)
 * instead of shelling out to the local node scripts it wraps
 *
 * used by any postprocessor/handler that would otherwise exec() one of the repo's
 * pdf-lib based node scripts (embedXmlToPdf.js, addWatermarkToPdf.js, extractEmbeddedXml.js)
 */
class SpicePdfLibClient
{
    # what a page of a pdf is rasterized as by default, png keeps text on a scan sharp
    const IMAGE_FORMAT = 'png';

    # the pixel box a rasterized page is scaled into by default, enough to stay readable when
    # embedded into a report without carrying a print resolution through the request body
    const IMAGE_MAX_WIDTH = 1200;
    const IMAGE_MAX_HEIGHT = 1600;

    /**
     * returns the configured pdflibserver base url, or null if not configured
     *
     * @return string|null
     */
    public static function getServerUrl(): ?string
    {
        return trim((string) SpiceConfig::getInstance()->get('system.pdflibserver')) ?: null;
    }

    /**
     * true if a pdflibserver url is configured - callers should exec() the local node
     * script themselves when this is false
     *
     * @return bool
     */
    public static function isConfigured(): bool
    {
        return !empty(self::getServerUrl());
    }

    /**
     * posts a JSON body to the given endpoint on the configured pdflibserver and returns
     * the raw response body (raw PDF bytes for the embed/watermark endpoints, a JSON
     * string for the extract endpoint - callers decode as appropriate for the endpoint
     * they called)
     *
     * @param string $endpoint e.g. 'embed-xml-to-pdf', 'add-watermark-to-pdf', 'extract-embedded-xml'
     * @param array $body
     * @return string
     * @throws Exception
     */
    public static function call(string $endpoint, array $body): string
    {
        $url = rtrim(self::getServerUrl(), '/') . '/' . ltrim($endpoint, '/');

        $curl = curl_init();
        curl_setopt_array($curl, [
            CURLOPT_URL => $url,
            CURLOPT_POST => true,
            CURLOPT_POSTFIELDS => json_encode($body),
            CURLOPT_HTTPHEADER => ['Content-Type: application/json'],
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_SSL_VERIFYPEER => false,
        ]);

        $response = curl_exec($curl);
        $httpCode = curl_getinfo($curl, CURLINFO_HTTP_CODE);
        $curlError = curl_error($curl);
        curl_close($curl);

        if ($response === false) {
            throw new Exception("pdflibserver request to $url failed: $curlError");
        }

        if ($httpCode >= 400) {
            throw new Exception("pdflibserver request to $url failed with HTTP $httpCode: $response");
        }

        return $response;
    }

    /**
     * extracts the pages of a pdf as images, one per page, rendered by the pdflibserver
     *
     * there is no local node script behind this one - the service rasterizes with poppler, which
     * pdf-lib cannot do - so an unconfigured pdflibserver is an error rather than a fallback
     *
     * @param string $pdf the raw pdf content, this method base64 encodes it
     * @param int $maxWidth the pixel width a page is scaled into at most
     * @param int $maxHeight the pixel height a page is scaled into at most
     * @param string $format the image format to render as, 'png' or 'jpeg'
     * @return array{pageCount: int, pages: array<int, array{page: int, width: int, height: int, mimeType: string, data: string}>} the rendered pages in order, each carrying its image base64 encoded in `data`, next to how many pages the pdf has: the service renders only the first of them (see its maxPages)
     * @throws Exception when no pdflibserver is configured, or it did not answer with pages
     */
    public static function extractImages(string $pdf, int $maxWidth = self::IMAGE_MAX_WIDTH, int $maxHeight = self::IMAGE_MAX_HEIGHT, string $format = self::IMAGE_FORMAT): array
    {
        if (!self::isConfigured()) {
            throw new Exception('extracting the pages of a pdf as images needs a configured pdflibserver');
        }

        $response = json_decode(self::call('pdf-to-images', [
            'pdf' => base64_encode($pdf),
            'maxWidth' => $maxWidth,
            'maxHeight' => $maxHeight,
            'format' => $format,
        ]), true);

        if (!isset($response['pages']) || !is_array($response['pages'])) {
            throw new Exception('pdflibserver answered pdf-to-images without a list of pages');
        }

        # the service renders at most its maxPages, pageCount tells how long the pdf really is
        return [
            'pageCount' => (int) ($response['pageCount'] ?? count($response['pages'])),
            'pages' => $response['pages'],
        ];
    }
}
