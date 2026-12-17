<?php
/***** SPICE-HEADER-SPACEHOLDER *****/

namespace SpiceCRM\includes\GenerativeAI\agents;

use SpiceCRM\includes\GenerativeAI\agents\interfaces\AIProgressListener;
use Throwable;

/**
 * streams the progress of an agent run to the client as newline delimited JSON: one step line per event and one usage line per model call, then one result or error line
 */
class AIStreamWriter implements AIProgressListener
{
    /**
     * content type of the stream
     */
    private const CONTENT_TYPE = 'application/x-ndjson; charset=utf-8';

    /**
     * true once the headers are sent
     */
    private bool $started = false;

    /**
     * sends the headers and switches off every output buffer, so each line reaches the client immediately; must run before anything else is written
     * @return void
     */
    public function start(): void
    {
        while (ob_get_level() > 0) {
            ob_end_clean();
        }

        # Apache mod_deflate and nginx would otherwise buffer the response until it is complete
        if (function_exists('apache_setenv')) {
            apache_setenv('no-gzip', '1');
        }

        http_response_code(200);
        header('Content-Type: ' . self::CONTENT_TYPE);
        header('Cache-Control: no-cache, no-transform');
        header('X-Accel-Buffering: no');

        $this->started = true;
    }

    /**
     * {@inheritDoc}
     */
    public function onStep(string $agent, string $kind, string $text, bool $isError = false): void
    {
        $this->writeLine(['type' => 'step', 'agent' => $agent, 'kind' => $kind, 'text' => $text, 'isError' => $isError]);
    }

    /**
     * {@inheritDoc}
     */
    public function onUsage(array $usage): void
    {
        $this->writeLine(['type' => 'usage', 'usage' => $usage]);
    }

    /**
     * writes the final result line
     * @param array $data the response the non streaming route returns
     * @return void
     */
    public function finish(array $data): void
    {
        $this->writeLine(['type' => 'result', 'data' => $data]);
    }

    /**
     * writes an error line; the HTTP status was already sent with the first line, so errors travel in the stream
     * @param Throwable $error
     * @return void
     */
    public function fail(Throwable $error): void
    {
        $this->writeLine(['type' => 'error', 'message' => $error->getMessage()]);
    }

    /**
     * writes one JSON line and pushes it to the client
     * @param array $line
     * @return void
     */
    private function writeLine(array $line): void
    {
        if (!$this->started) return;

        echo json_encode($line, JSON_UNESCAPED_UNICODE) . "\n";
        flush();
    }
}
