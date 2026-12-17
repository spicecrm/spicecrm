<?php
/***** SPICE-KREPORTER-HEADER-SPACEHOLDER *****/

namespace SpiceCRM\modules\KReports\api\controllers;

use Psr\Http\Message\ServerRequestInterface as Request;
use SpiceCRM\includes\SpiceSlim\SpiceResponse as Response;
use SpiceCRM\includes\ErrorHandlers\ForbiddenException;
use SpiceCRM\includes\ErrorHandlers\NotFoundException;
use SpiceCRM\modules\SpiceACL\SpiceACL;

require_once('modules/KReports/KReportRESTHandler.php');


class KReportsCoreController
{
    public function getAllWhereOperators(Request $req, Response $res, array $args): Response{
        $restHandler = new \KReporterRESTHandler();
        return $res->withJson($restHandler->getAllWhereOperators());
    }

    public function getWhereFunctions(Request $req, Response $res, array $args): Response{
        $restHandler = new \KReporterRESTHandler();
        return $res->withJson($restHandler->getWhereFunctions());
    }

    public function getEnumOptions(Request $req, Response $res, array $args): Response{
        $restHandler = new \KReporterRESTHandler();
        $getParams = $req->getQueryParams();
        return $res->withJson($restHandler->getEnumOptions($getParams['path'], $getParams['grouping'], json_decode(html_entity_decode($getParams['operators']), true)));
    }

    public function getVizColors(Request $req, Response $res, array $args): Response{
        $restHandler = new \KReporterRESTHandler();
        return $res->withJson($restHandler->getVizColors());
    }





    public function getPresentation(Request $req, Response $res, array $args): Response{
        $restHandler = new \KReporterRESTHandler();
        return $res->withJson($restHandler->getPresentation($args['id'], $req->getQueryParams()));
    }

    public function getPresentationWithDynamicoptions(Request $req, Response $res, array $args): Response{
        $requestParams = $req->getQueryParams();
        $postBody = $req->getParsedBody();
        if(!is_array($requestParams))
            $requestParams = [];
        if(is_array($postBody))
            $requestParams = array_merge($requestParams, $postBody);
        $restHandler = new \KReporterRESTHandler();
        return $res->withJson($restHandler->getPresentation($args['id'], $requestParams));
    }


    public function getVisualization(Request $req, Response $res, array $args): Response{
        $restHandler = new \KReporterRESTHandler();
        return $res->withJson($restHandler->getVisualization($args['id'], $req->getQueryParams()));
    }

    /**
     * the items of the visualization of a report with their position and size, and the settings of the charts rendered as placeholder while the data is loading
     * @param Request $req
     * @param Response $res
     * @param array $args
     * @return Response
     * @throws ForbiddenException when the user may not view reports or the report
     * @throws NotFoundException when the report does not exist
     */
    public function getVisualizationLayout(Request $req, Response $res, array $args): Response
    {
        if (!SpiceACL::getInstance()->checkAccess('KReports', 'view')) {
            throw new ForbiddenException('not allowed to view reports');
        }

        $restHandler = new \KReporterRESTHandler();
        return $res->withJson($restHandler->getVisualizationLayout($args['id']));
    }

        public function getVisualizationWithDynamicoptions(Request $req, Response $res, array $args): Response{
        $requestParams = $req->getQueryParams();
        $postBody = $req->getParsedBody();
        if(!is_array($requestParams))
            $requestParams = [];
        if(is_array($postBody))
            $requestParams = array_merge($requestParams, $postBody);
        $restHandler = new \KReporterRESTHandler();
        return $res->withJson($restHandler->getVisualization($args['id'], $requestParams));
    }







}
