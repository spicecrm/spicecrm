<?php
/***** SPICE-HEADER-SPACEHOLDER *****/

namespace SpiceCRM\includes\SpiceCharts\handlers;

use SpiceCRM\includes\ErrorHandlers\ServiceUnavailableException;
use SpiceCRM\includes\Logger\LoggerManager;
use SpiceCRM\includes\SpiceCharts\interfaces\SpiceChartsRenderHandlerInterface;
use SpiceCRM\includes\SpiceCurlWrapper\SpiceCurlWrapper;
use SpiceCRM\includes\SugarObjects\SpiceConfig;

/**
 * renders spice charts through the html-to-pdf service (docker/html-to-pdf), which runs the same bundle of the spice charts
 * library and can rasterize a chart to png
 */
class SpiceChartsServiceHandler implements SpiceChartsRenderHandlerInterface
{
    /**
     * posts the chart to the chart endpoint of the service and returns the image it answers with
     * @param array $chart the chart with its data, settings, size and number format
     * @param string $format svg or png
     * @return string the svg markup or the png file content
     * @throws ServiceUnavailableException
     * @throws \Exception
     */
    public function render(array $chart, string $format): string
    {
        $request = SpiceCurlWrapper::postRequest(self::getEndpoint())
            ->setRouteAlias('spicecharts_render')
            ->setPostFields(['chart' => $chart, 'format' => $format]);

        $apiKey = SpiceConfig::getInstance()->get('spicecharts.service_api_key');
        if (!empty($apiKey)) $request->setHeaderOption('x-api-key', $apiKey);

        $response = $request->send();
        if ($response->getHttpCode() != 200) {
            LoggerManager::getLogger()->error('Spice chart service failed with HTTP ' . $response->getHttpCode() . ': ' . $response->getRawResponse());
            throw (new ServiceUnavailableException('The chart service is not available or failed, see the CRM log.'))->setFatal(false);
        }

        return (string)$response->getRawResponse();
    }

    /**
     * returns the chart endpoint: spicecharts.service_endpoint, otherwise the /chart path of the configured pdf service, empty when neither is set
     * @return string
     */
    public static function getEndpoint(): string
    {
        $config = SpiceConfig::getInstance();
        $endpoint = $config->get('spicecharts.service_endpoint');
        if (!empty($endpoint)) return $endpoint;

        $pdfEndpoint = $config->get('outputtemplates.spice_pdf_service_endpoint');
        if (empty($pdfEndpoint)) return '';

        # the pdf service is configured with its root or its /pdf path, the charts are served next to it
        return preg_replace('#/(pdf)?/?$#', '', $pdfEndpoint) . '/chart';
    }
}
