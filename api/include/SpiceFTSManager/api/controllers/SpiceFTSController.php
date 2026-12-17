<?php
/***** SPICE-HEADER-SPACEHOLDER *****/

namespace SpiceCRM\includes\SpiceFTSManager\api\controllers;

use Psr\Http\Message\ServerRequestInterface as Request;
use SpiceCRM\includes\ErrorHandlers\ForbiddenException;
use SpiceCRM\includes\SpiceFTSManager\SpiceFTSHandler;
use SpiceCRM\includes\SpiceSlim\SpiceResponse as Response;
use SpiceCRM\modules\SystemTenants\SystemTenant;

class SpiceFTSController
{

    /**
     * retrieve some statistics from elasticsearch
     * @param $req
     * @param $res
     * @param $args
     * @return mixed
     */
    public function getStatus(Request $req, Response $res, array $args): Response
    {
        if (SystemTenant::isInTenantSystem()) {
            throw new ForbiddenException("The fts apis are only accessible for the master system");
        }

        return $res->withJson([
            'version' => SpiceFTSHandler::getInstance()->getStatus(),
            'stats' => SpiceFTSHandler::getInstance()->getStats(),
            'settings' => SpiceFTSHandler::getInstance()->getSettings(),
            'health' => SpiceFTSHandler::getInstance()->getHealth()
        ]);
    }

    /**
     * retrieve the stats on the elastic cluster
     * @param $req
     * @param $res
     * @param $args
     * @return mixed
     */
    public function getStats(Request $req, Response $res, array $args): Response
    {
        if (SystemTenant::isInTenantSystem()) {
            throw new ForbiddenException("The fts apis are only accessible for the master system");
        }

        return $res->withJson(SpiceFTSHandler::getInstance()->getStats());
    }

    /**
     * returns the settings for the index with the current prefix
     *
     * @param $req
     * @param $res
     * @param $args
     * @return mixed
     */
    public function unblock(Request $req, Response $res, array $args): Response
    {
        if (SystemTenant::isInTenantSystem()) {
            throw new ForbiddenException("The fts apis are only accessible for the master system");
        }

        return $res->withJson(SpiceFTSHandler::getInstance()->unblock());
    }
}
