<?php
/***** SPICE-HEADER-SPACEHOLDER *****/

namespace SpiceCRM\includes\Middleware;

use Psr\Http\Message\ResponseInterface;
use Psr\Http\Message\ServerRequestInterface as Request;
use Psr\Http\Server\RequestHandlerInterface as RequestHandler;
use SpiceCRM\includes\authentication\AuthenticationController;
use SpiceCRM\includes\ErrorHandlers\ForbiddenException;
use SpiceCRM\includes\ErrorHandlers\UnauthorizedException;
use SpiceCRM\includes\RESTManager;

/**
 * re-authenticates the user of the request with the credentials passed in the spice-reauth-* headers
 * against the issuer the session was authenticated with, added for routes with the option requireReAuth
 */
class RequireReAuthenticationMiddleware
{
    /**
     * issuer used when the session has no issuer stored
     */
    private const DEFAULT_ISSUER = 'SpiceCRM';

    /**
     * @param Request $request
     * @param RequestHandler $handler
     * @return ResponseInterface
     * @throws ForbiddenException | UnauthorizedException | \Exception
     */
    public function __invoke(Request $request, RequestHandler $handler): ResponseInterface
    {
        $authController = AuthenticationController::getInstance();
        $reAuthData = RESTManager::getInstance()->getAuthParams()->reAuthData;

        $authController->reAuthenticate([
            'username' => $authController->getCurrentUser()?->user_name,
            'issuer' => $_SESSION['issuer'] ?? self::DEFAULT_ISSUER,
            'password' => $reAuthData->password,
            'token' => $reAuthData->token,
            'code2fa' => $reAuthData->code2fa,
        ]);

        return $handler->handle($request);
    }
}
