<?php
/***** SPICE-HEADER-SPACEHOLDER *****/

namespace SpiceCRM\includes\Middleware;

use Psr\Http\Message\ResponseInterface;
use Psr\Http\Message\ServerRequestInterface as Request;
use Psr\Http\Server\RequestHandlerInterface as RequestHandler;
use SpiceCRM\includes\authentication\AuthenticationController;
use SpiceCRM\includes\ErrorHandlers\ForbiddenException;

/**
 * refuses impersonated requests on routes with the option denyImpersonation, e.g. routes creating or changing credentials
 */
class DenyImpersonationMiddleware
{
    /**
     * error code of a refused impersonated request
     */
    public const ERROR_IMPERSONATION_DENIED = 'impersonationDenied';

    /**
     * @param Request $request
     * @param RequestHandler $handler
     * @return ResponseInterface
     * @throws ForbiddenException
     */
    public function __invoke(Request $request, RequestHandler $handler): ResponseInterface
    {
        if (AuthenticationController::getInstance()->isImpersonated()) {
            throw new ForbiddenException('Not allowed while impersonating a user', self::ERROR_IMPERSONATION_DENIED);
        }

        return $handler->handle($request);
    }
}
