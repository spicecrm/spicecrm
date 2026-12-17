<?php
namespace SpiceCRM\includes\Middleware;

use Psr\Http\Message\ServerRequestInterface as Request;
use Psr\Http\Server\RequestHandlerInterface as RequestHandler;
use Slim\Psr7\Response;
use SpiceCRM\includes\utils\SpiceUtils;

/**
 * sets the developer mode
 */
class DeveloperMiddleware
{
    public function __invoke(Request $request, RequestHandler $handler): Response {
        # gated on the authenticated caller, not just the raw config: otherwise PHP would print raw
        # fatal errors (with absolute file paths) straight into the response body for anonymous callers too
        if (SpiceUtils::getResponseStackTraceLevel()) {
            ini_set('display_errors', 1);
        }

        // invoke the request
        return $handler->handle($request);
    }
}
