<?php
/***** SPICE-HEADER-SPACEHOLDER *****/

namespace SpiceCRM\includes\SpiceImageConvert;

use SpiceCRM\includes\ErrorHandlers\Exception;
use SpiceCRM\includes\ErrorHandlers\ServiceUnavailableException;
use SpiceCRM\includes\Logger\LoggerManager;
use SpiceCRM\includes\SpiceCurlWrapper\SpiceCurlWrapper;
use SpiceCRM\includes\SugarObjects\SpiceConfig;

/**
 * client of the image convert service (docker/Dockerfile.imageconvert): reads the pictures embedded in a pdf
 *
 * the service url is the config value system.imageconverturl
 */
class SpiceImageConvert
{
    /** config value holding the url of the image convert service */
    const CONFIG_SERVICE_URL = 'system.imageconverturl';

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
            throw new Exception('The image convert service is not configured (' . self::CONFIG_SERVICE_URL . ').');
        }

        return rtrim(trim(SpiceConfig::getInstance()->get(self::CONFIG_SERVICE_URL)), '/');
    }

    /**
     * the pictures embedded in a pdf: through the service when it is configured and answers, otherwise the jpeg streams of the pdf itself
     * @param string $pdf the raw pdf
     * @param string $fileName the name of the file, for the log
     * @return string[] the binary pictures
     */
    public static function extractPdfImages(string $pdf, string $fileName): array
    {
        if (self::isConfigured()) {
            try {
                return self::getPdfImages($pdf);
            } catch (\Exception $e) {
                LoggerManager::getLogger()->error("imageconvert: the pictures of $fileName could not be read: " . $e->getMessage());
            }
        }

        preg_match_all('/\/DCTDecode[^>]*>>\s*stream\r?\n/s', $pdf, $matches, PREG_OFFSET_CAPTURE);
        $images = [];
        foreach ($matches[0] as [$header, $offset]) {
            $start = $offset + strlen($header);
            $end = strpos($pdf, 'endstream', $start);
            if ($end !== false) $images[] = substr($pdf, $start, $end - $start);
        }
        return $images;
    }

    /**
     * the pictures embedded in the pages of a pdf, whatever their encoding, as jpeg, largest first
     * @param string $pdf the raw pdf
     * @param int $minSize pictures smaller than this on either side, e.g. icons, are left out
     * @return string[] the jpegs
     * @throws Exception when the service is not configured or rejects the file
     * @throws ServiceUnavailableException when the service cannot be reached or fails
     */
    public static function getPdfImages(string $pdf, int $minSize = 80): array
    {
        $url = self::getServiceUrl() . '/images';

        # the request carries the whole file and the answer the pictures, neither belongs in the api log
        $response = SpiceCurlWrapper::postRequest($url)
            ->setContentType('application/json')
            ->setPostFields(['file' => base64_encode($pdf), 'minSize' => $minSize])
            ->disableLogger()
            ->send();

        $httpCode = $response->getHttpCode();
        $result = json_decode((string) $response->getRawResponse(), true) ?: [];

        if ($httpCode === 0 || $httpCode >= 500) {
            LoggerManager::getLogger()->error("imageconvert: $url answered HTTP $httpCode: " . ($result['error'] ?? $response->getErrors()));
            throw (new ServiceUnavailableException('The image convert service is not available. Contact Admin, see CRM log.'))->setFatal(false);
        }

        if ($httpCode !== 200) {
            throw new Exception('The pictures of the pdf could not be read: ' . ($result['error'] ?? "HTTP $httpCode"));
        }

        return array_map(fn(array $image): string => base64_decode($image['data']), $result['images'] ?? []);
    }
}
