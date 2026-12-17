<?php
/***** SPICE-HEADER-SPACEHOLDER *****/

namespace SpiceCRM\includes\SpiceCharts\interfaces;

/**
 * a way of rendering a spice chart without a frontend: locally with node or through the html-to-pdf service
 */
interface SpiceChartsRenderHandlerInterface
{
    /**
     * renders a chart from its description (SpiceChartSpecI of src/include/spicecharts) and returns the image
     * @param array $chart the chart with its data, settings, size and number format
     * @param string $format svg or png
     * @return string the svg markup or the png file content
     * @throws \Exception
     */
    public function render(array $chart, string $format): string;
}
