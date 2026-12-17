<?php

namespace SpiceCRM\modules\OrgUnits\api\controller;

use Psr\Http\Message\ServerRequestInterface as Request;
use SpiceCRM\includes\ErrorHandlers\ForbiddenException;
use SpiceCRM\includes\ErrorHandlers\NotFoundException;
use SpiceCRM\includes\SpiceBeans\api\handlers\SpiceBeanHandler;
use SpiceCRM\includes\SpiceBeans\BeanFactory;
use SpiceCRM\includes\SpiceSlim\SpiceResponse as Response;
use SpiceCRM\modules\OrgUnits\OrgUnit;
use SpiceCRM\modules\SpiceACL\SpiceACL;

class OrgUnitsController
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
    public function getEmployees(Request $req, Response $res, array $args): Response {

        $seed = BeanFactory::getBean('OrgUnits', $args['id']);

        if(!$seed){
            throw new NotFoundException('Org Unit with the given ID not found');
        }

        $employees = $seed->getAllEmployees();

        return $res->withJson(['count' => count($employees), 'list' => $employees]);
    }

    /**
     * returns the headcount, the FTE and the heads of an org unit
     * @param Request $req
     * @param Response $res
     * @param array{id: string} $args
     * @return Response
     * @throws ForbiddenException when the user may not view org units
     * @throws NotFoundException when the org unit does not exist
     * @throws \Exception when the positions or their employees cannot be loaded
     */
    public function getFigures(Request $req, Response $res, array $args): Response
    {
        if (!SpiceACL::getInstance()->checkAccess('OrgUnits', 'view')) {
            throw new ForbiddenException('No access to org units.');
        }

        /** @var OrgUnit $orgUnit */
        $orgUnit = BeanFactory::getBean('OrgUnits', $args['id']);
        if (!$orgUnit) {
            throw new NotFoundException('Org Unit with the given ID not found');
        }

        return $res->withJson($orgUnit->getFigures());
    }

    /**
     * returns the employees holding a position of an org unit today, each with its position
     * @param Request $req
     * @param Response $res
     * @param array{id: string} $args
     * @return Response
     * @throws ForbiddenException when the user may not view org units
     * @throws NotFoundException when the org unit does not exist
     * @throws \Exception when the positions or their employees cannot be loaded
     */
    public function getMembers(Request $req, Response $res, array $args): Response
    {
        if (!SpiceACL::getInstance()->checkAccess('OrgUnits', 'view')) {
            throw new ForbiddenException('No access to org units.');
        }

        /** @var OrgUnit $orgUnit */
        $orgUnit = BeanFactory::getBean('OrgUnits', $args['id']);
        if (!$orgUnit) {
            throw new NotFoundException('Org Unit with the given ID not found');
        }

        return $res->withJson($orgUnit->getMembers());
    }
}
