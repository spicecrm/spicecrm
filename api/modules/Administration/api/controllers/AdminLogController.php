<?php

namespace SpiceCRM\modules\Administration\api\controllers;

use Psr\Http\Message\ServerRequestInterface as Request;
use SpiceCRM\includes\Logger\SpiceLogger;
use SpiceCRM\includes\SpiceSlim\SpiceResponse as Response;

class AdminLogController
{
    /**
     * identifier / query param value for the spicecrm application log
     */
    private const LOG_SPICECRM = 'spicecrm';

    /**
     * identifier / query param value for the php error log
     */
    private const LOG_PHP_ERROR = 'phperror';

    /**
     * how many bytes from the end of the log file to return on the initial poll (no offset given yet)
     */
    private const INITIAL_TAIL_BYTES = 20000;

    /**
     * how many bytes to read per chunk while streaming a log file download
     */
    private const DOWNLOAD_CHUNK_SIZE = 1048576;

    /**
     * resolves the path of the php error log, as configured in php.ini (error_log directive)
     *
     * @return string|null
     */
    private function phpErrorLogFile(): ?string {
        $errorLog = ini_get('error_log');
        return $errorLog ?: null;
    }

    /**
     * resolves the path of a log file by its identifier, defaulting to the spicecrm application log
     *
     * @param string|null $log
     * @return string|null
     */
    private function resolveLogFile(?string $log): ?string {
        if ($log === self::LOG_PHP_ERROR) {
            return $this->phpErrorLogFile();
        }

        return (new SpiceLogger())->getLogFileNameWithPath();
    }

    /**
     * returns which logs are available to read on this server, so the frontend can offer a selection
     *
     * @param Request $req
     * @param Response $res
     * @param array $args
     * @return Response
     */
    public function logInfo(Request $req, Response $res, array $args): Response {
        $spicecrmLog = (new SpiceLogger())->getLogFileNameWithPath();
        $phpErrorLog = $this->phpErrorLogFile();

        return $res->withJson([
            'success' => true,
            'logs' => [
                [
                    'key' => self::LOG_SPICECRM,
                    'label' => 'LBL_SPICECRM_LOG',
                    'available' => is_readable($spicecrmLog)
                ],
                [
                    'key' => self::LOG_PHP_ERROR,
                    'label' => 'LBL_PHP_ERROR_LOG',
                    'available' => $phpErrorLog !== null && is_readable($phpErrorLog)
                ],
            ]
        ]);
    }

    /**
     * returns the lines appended to the selected log file since the given byte offset, together with the
     * new offset to poll from next. without an offset (or if the file was rotated/truncated since the last
     * poll, i.e. the given offset no longer fits the file) it returns the last chunk of the file instead.
     * if a grep string is given, only lines containing it are returned
     *
     * @param Request $req
     * @param Response $res
     * @param array $args
     * @return Response
     */
    public function tailLog(Request $req, Response $res, array $args): Response {
        $params = $req->getQueryParams();
        $offset = isset($params['offset']) ? (int) $params['offset'] : null;
        $grep = !empty($params['grep']) ? $params['grep'] : null;

        $logFile = $this->resolveLogFile($params['log'] ?? null);

        if ($logFile === null || !is_readable($logFile)) {
            return $res->withJson(['success' => true, 'lines' => [], 'offset' => 0]);
        }

        $fileSize = filesize($logFile);

        if ($offset === null || $offset > $fileSize) {
            $offset = max(0, $fileSize - self::INITIAL_TAIL_BYTES);
        }

        $content = '';
        if ($offset < $fileSize) {
            $handle = fopen($logFile, 'r');
            fseek($handle, $offset);
            $content = stream_get_contents($handle);
            fclose($handle);
        }

        $lines = $content === '' ? [] : preg_split('/\r\n|\r|\n/', rtrim($content, "\r\n"));

        if ($grep !== null) {
            $lines = array_values(array_filter($lines, fn($line) => str_contains($line, $grep)));
        }

        return $res->withJson([
            'success' => true,
            'lines' => $lines,
            'offset' => $fileSize
        ]);
    }

    /**
     * downloads the full selected log file, streamed in chunks rather than loaded into memory at once,
     * since log files can grow very large
     *
     * @param Request $req
     * @param Response $res
     * @param array $args
     * @return Response
     */
    public function downloadLog(Request $req, Response $res, array $args): Response {
        $params = $req->getQueryParams();
        $log = $params['log'] ?? self::LOG_SPICECRM;
        $logFile = $this->resolveLogFile($log);

        if ($logFile === null || !is_readable($logFile)) {
            return $res->withStatus(404);
        }

        $filename = $log === self::LOG_PHP_ERROR ? 'php_error.log' : 'spicecrm.log';

        $fh = @fopen($logFile, 'rb');
        if ($fh === false) {
            return $res->withStatus(500);
        }

        try {
            while (!feof($fh)) {
                $res->getBody()->write(fread($fh, self::DOWNLOAD_CHUNK_SIZE));
            }
        } finally {
            fclose($fh);
        }

        return $res->withHeader('Content-Type', 'application/octet-stream')
            ->withHeader('Content-Disposition', 'attachment; filename="' . $filename . '"');
    }
}
