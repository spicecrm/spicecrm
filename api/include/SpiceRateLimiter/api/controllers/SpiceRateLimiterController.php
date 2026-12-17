<?php

namespace SpiceCRM\includes\SpiceRateLimiter\api\controllers;

use Psr\Http\Message\ServerRequestInterface as Request;
use SpiceCRM\includes\SpiceRateLimiter\SpiceRateLimiter;
use SpiceCRM\includes\SpiceSlim\SpiceResponse as Response;

class SpiceRateLimiterController
{
    static function getBlocked(Request $req, Response $res, $args): Response
    {
        return $res->withJson(SpiceRateLimiter::getInstance()->getBlocked());
    }

    static function deleteBlocked(Request $req, Response $res, $args): Response
    {
        SpiceRateLimiter::getInstance()->unblock($args['key']);
        return $res->withJson(['success' => true]);
    }
}
