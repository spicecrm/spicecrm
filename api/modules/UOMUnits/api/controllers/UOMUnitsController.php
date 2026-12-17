<?php
/***** SPICE-HEADER-SPACEHOLDER *****/

namespace SpiceCRM\modules\UOMUnits\api\controllers;

use Exception;
use Psr\Http\Message\RequestInterface as Request;
use SpiceCRM\includes\SpiceSlim\SpiceResponse as Response;
use SpiceCRM\modules\UOMUnits\UOMLoader;
use SpiceCRM\modules\UOMUnits\UOMUnit;

class UOMUnitsController
{
    /**
     * returns all units of measure
     *
     * @param Request $req
     * @param Response $res
     * @param $args
     * @return Response
     * @throws Exception
     */
    public function getUnits(Request $req, Response $res, $args): Response
    {
        return $res->withJson((new UOMLoader())->loadUnitsOfMeasure());
    }

    /**
     * loads the most common units of measure into the uomunits table
     *
     * @param Request $req
     * @param Response $res
     * @param $args
     * @return Response
     * @throws Exception
     */
    public function loadDefaultUnits(Request $req, Response $res, $args): Response
    {
        return $res->withJson(UOMUnit::loadDefaultUnits());
    }
}
