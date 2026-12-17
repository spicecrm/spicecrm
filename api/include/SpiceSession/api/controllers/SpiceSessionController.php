<?php

namespace SpiceCRM\includes\SpiceSession\api\controllers;

use Psr\Http\Message\ServerRequestInterface as Request;
use SpiceCRM\includes\ErrorHandlers\Exception;
use SpiceCRM\includes\SpiceSession\SpiceSession;
use SpiceCRM\includes\SpiceSlim\SpiceResponse as Response;

class SpiceSessionController
{
    static function getSessions(Request $req, Response $res, $args): Response
    {
        self::assertSessionHandlerConfigured();

        return $res->withJson(SpiceSession::getActiveSessions());
    }

    static function getSession(Request $req, Response $res, $args): Response
    {
        self::assertSessionHandlerConfigured();

        return $res->withJson(['content' => SpiceSession::getSessionContent($args['id'])]);
    }

    static function deleteSession(Request $req, Response $res, $args): Response
    {
        self::assertSessionHandlerConfigured();

        return $res->withJson(['success' => SpiceSession::deleteSessionByHash($args['id'])]);
    }

    /**
     * these endpoints only work when a custom session handler (SpiceSessionRedis/SpiceSessionFile)
     * is configured; PHP's default "files" handler is not managed by any of our classes, so there
     * is nothing to list or delete from.
     *
     * thrown as a SpiceCRM Exception (rather than a plain error json body) so it is caught by
     * ExceptionMiddleware and reaches the frontend in the usual {"error": {"message": ...}} shape
     *
     * @throws Exception if no custom session handler is configured
     */
    private static function assertSessionHandlerConfigured(): void
    {
        if (SpiceSession::getConfiguredClass()) return;

        throw (new Exception('No custom session handler is configured. Set $spice_config[\'session\'][\'class\'] to enable session management.'))
            ->setHttpCode(501)
            ->setFatal(false);
    }
}
