<?php
/***** SPICE-HEADER-SPACEHOLDER *****/

namespace SpiceCRM\includes\SpiceCharts\handlers;

use SpiceCRM\includes\ErrorHandlers\ServiceUnavailableException;
use SpiceCRM\includes\SpiceCharts\interfaces\SpiceChartsRenderHandlerInterface;
use SpiceCRM\includes\SugarObjects\SpiceConfig;

/**
 * renders spice charts on the server itself with a locally installed node, running the bundle of the spice charts library
 * (renderer/spicecharts.js) through its command line script; only svg can be rendered locally
 */
class SpiceChartsLocalHandler implements SpiceChartsRenderHandlerInterface
{
    /**
     * renders the chart with node, the description is handed over on stdin and the svg is read from stdout
     * @param array $chart the chart with its data, settings, size and number format
     * @param string $format svg, png needs the html-to-pdf service
     * @return string the svg markup
     * @throws ServiceUnavailableException
     */
    public function render(array $chart, string $format): string
    {
        if ($format != 'svg') {
            throw new ServiceUnavailableException('Only svg charts can be rendered locally, a png needs the html-to-pdf service.');
        }

        $nodeBinary = SpiceConfig::getInstance()->get('spicecharts.node_binary') ?: 'node';
        $script = __DIR__ . '/../renderer/spicechartscli.js';
        $process = proc_open([$nodeBinary, $script], [0 => ['pipe', 'r'], 1 => ['pipe', 'w'], 2 => ['pipe', 'w']], $pipes);
        if (!is_resource($process)) {
            throw new ServiceUnavailableException('The local chart renderer could not be started, check spicecharts.node_binary.');
        }

        fwrite($pipes[0], json_encode($chart));
        fclose($pipes[0]);
        $svg = stream_get_contents($pipes[1]);
        $errors = stream_get_contents($pipes[2]);
        fclose($pipes[1]);
        fclose($pipes[2]);

        if (proc_close($process) != 0 || empty($svg)) {
            throw new ServiceUnavailableException('The local chart renderer failed: ' . trim($errors));
        }

        return $svg;
    }
}
