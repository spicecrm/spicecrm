<?php
namespace SpiceCRM\includes\Middleware;

use Psr\Http\Message\ServerRequestInterface as Request;
use Psr\Http\Server\RequestHandlerInterface as RequestHandler;
use SpiceCRM\includes\ErrorHandlers\ForbiddenException;

/**
 * Refuses a route an api user's scopes do not cover.
 *
 * Only reached while system.disclose_protected_routes is set: without it the route is never
 * registered for that caller, and the answer is the 404 of a route that does not exist.
 */
class ApiUserScopeMiddleware
{
    /**
     * @param Request $request
     * @param RequestHandler $handler
     * @return \Psr\Http\Message\ResponseInterface
     * @throws ForbiddenException
     */
    public function __invoke(Request $request, RequestHandler $handler) {
        throw new ForbiddenException('The scope of the api key does not cover this route.');
    }
}
