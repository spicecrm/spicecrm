<?php
namespace SpiceCRM\includes\Middleware;

use Psr\Http\Message\ServerRequestInterface as Request;
use Psr\Http\Server\RequestHandlerInterface as RequestHandler;
use SpiceCRM\includes\authentication\AuthenticationController;
use SpiceCRM\includes\ErrorHandlers\UnauthorizedException;

/**
 * Refuses a request that carries no valid credentials, on a route that exists and needs them.
 *
 * Only reached while system.disclose_protected_routes is set: without it the route is never
 * registered for an unauthenticated caller, and the answer is the 404 of a route that does not exist.
 */
class RequireAuthenticationMiddleware
{
    /**
     * The challenge a 401 carries. Bearer rather than Basic on purpose: a Basic challenge makes a
     * browser open its own login dialog on every unauthenticated XHR of the web client.
     */
    private const CHALLENGE = 'Bearer realm="SpiceCRM"';

    /**
     * @param Request $request
     * @param RequestHandler $handler
     * @return \Psr\Http\Message\ResponseInterface
     * @throws UnauthorizedException
     */
    public function __invoke(Request $request, RequestHandler $handler) {
        if (AuthenticationController::getInstance()->isAuthenticated() == false) {
            $exception = new UnauthorizedException('Authentication is required for this route.');
            $exception->setHttpHeader('WWW-Authenticate', self::CHALLENGE);

            throw $exception;
        }

        return $handler->handle($request);
    }
}
