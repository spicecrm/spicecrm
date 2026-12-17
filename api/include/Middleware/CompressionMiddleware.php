<?php
/***** SPICE-HEADER-SPACEHOLDER *****/

namespace SpiceCRM\includes\Middleware;

use Psr\Http\Message\ResponseInterface;
use Psr\Http\Message\ServerRequestInterface as Request;
use Psr\Http\Server\RequestHandlerInterface as RequestHandler;
use Slim\Psr7\Stream;

/**
 * gzips the response body for clients that accept it, so the api does not depend on the web server being configured for it
 */
class CompressionMiddleware
{
    /**
     * responses below this many bytes are sent as they are, compressing them costs more than it saves
     */
    const MIN_LENGTH = 1024;

    /**
     * compression level, 5 keeps the cpu cost low while getting close to the ratio of the maximum level on json
     */
    const LEVEL = 5;

    /**
     * bodies above this many bytes are left alone, they are file downloads rather than api payloads
     */
    const MAX_LENGTH = 20971520;

    /**
     * content types worth compressing, matched against the start of the content type header
     */
    const COMPRESSIBLE_TYPES = [
        'text/',
        'application/json',
        'application/javascript',
        'application/xml',
        'application/xhtml+xml',
        'image/svg+xml',
    ];

    /**
     * compresses the response of the inner handler when the client asked for it and the payload is worth it
     *
     * @param Request $request
     * @param RequestHandler $handler
     * @return ResponseInterface
     */
    public function __invoke(Request $request, RequestHandler $handler): ResponseInterface
    {
        $response = $handler->handle($request);

        if (!$this->isCompressible($request, $response)) return $response;

        $compressed = gzencode((string) $response->getBody(), self::LEVEL);

        if ($compressed === false) return $response;

        $body = fopen('php://temp', 'r+');
        fwrite($body, $compressed);
        rewind($body);

        return $response->withBody(new Stream($body))
            ->withHeader('Content-Encoding', 'gzip')
            ->withHeader('Content-Length', (string) strlen($compressed))
            # without this a proxy could hand the gzipped body to a client that did not ask for it
            ->withAddedHeader('Vary', 'Accept-Encoding');
    }

    /**
     * tells whether the response may and should be gzipped
     *
     * @param Request $request
     * @param ResponseInterface $response
     * @return bool
     */
    private function isCompressible(Request $request, ResponseInterface $response): bool
    {
        if (!function_exists('gzencode') || ini_get('zlib.output_compression')) return false;

        if (!str_contains(strtolower($request->getHeaderLine('Accept-Encoding')), 'gzip')) return false;

        # anything that already carries an encoding, from a controller or an outer layer, is left untouched
        if ($response->hasHeader('Content-Encoding')) return false;

        $size = $response->getBody()->getSize();
        if ($size === null || $size < self::MIN_LENGTH || $size > self::MAX_LENGTH) return false;

        if (!$response->getBody()->isSeekable()) return false;

        $contentType = strtolower($response->getHeaderLine('Content-Type'));
        foreach (self::COMPRESSIBLE_TYPES as $compressibleType) {
            if (str_starts_with($contentType, $compressibleType)) return true;
        }

        return false;
    }
}
