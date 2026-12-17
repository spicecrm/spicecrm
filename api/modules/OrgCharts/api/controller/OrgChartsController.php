<?php

namespace SpiceCRM\modules\OrgCharts\api\controller;

use Psr\Http\Message\ServerRequestInterface as Request;
use SpiceCRM\includes\ErrorHandlers\ForbiddenException;
use SpiceCRM\includes\ErrorHandlers\NotFoundException;
use SpiceCRM\includes\SpiceBeans\BeanFactory;
use SpiceCRM\includes\SpiceSlim\SpiceResponse as Response;
use SpiceCRM\modules\OrgCharts\OrgChart;
use SpiceCRM\modules\SpiceACL\SpiceACL;

class OrgChartsController
{

    /**
     * returns the org units
     *
     * @param Request $req
     * @param Response $res
     * @param array $args
     * @return Response
     * @throws NotFoundException
     */
    public function getOrgUnits(Request $req, Response $res, array $args): Response {

        /** @var OrgChart $seed */
        $seed = BeanFactory::getBean('OrgCharts', $args['id']);

        if(!$seed){
            throw new NotFoundException('Org Chart with the given ID not found');
        }

        return $res->withJson($seed->getUnits());
    }

    /**
     * returns the org units
     *
     * @param Request $req
     * @param Response $res
     * @param array $args
     * @return Response
     * @throws NotFoundException
     */
    public function addExistingOrgUnit(Request $req, Response $res, array $args): Response {

        /** @var OrgChart $seed */
        $seed = BeanFactory::getBean('OrgCharts', $args['id']);

        if(!$seed){
            throw new NotFoundException('Org Chart with the given ID not found');
        }

        $unit = BeanFactory::getBean('OrgUnits', $args['suborgunit']);
        $unit->parent_id = $args['orgunitid'];
        $unit->orgchart_id = $seed->id;
        $unit->save();

        return $res->withJson($seed->getUnits());
    }

    /**
     * renders the org chart into a png image
     * @param Request $req
     * @param Response $res
     * @param array{id: string} $args
     * @return Response
     * @throws ForbiddenException when the user may not export org charts
     * @throws NotFoundException when the org chart does not exist
     * @throws \Exception when the units cannot be loaded or chrome cannot render the chart
     */
    public function export(Request $req, Response $res, array $args): Response
    {
        if (!SpiceACL::getInstance()->checkAccess('OrgCharts', 'export')) {
            throw new ForbiddenException('No export access to org charts.');
        }

        /** @var OrgChart $seed */
        $seed = BeanFactory::getBean('OrgCharts', $args['id']);
        if (!$seed) {
            throw new NotFoundException('Org Chart with the given ID not found');
        }

        return $res->withJson($seed->exportPng());
    }
}
