<?php
/***** SPICE-HEADER-SPACEHOLDER *****/

namespace SpiceCRM\modules\LMSEnrollments\api\controllers;

use Psr\Http\Message\ServerRequestInterface as Request;
use SpiceCRM\includes\ErrorHandlers\BadRequestException;
use SpiceCRM\includes\ErrorHandlers\DatabaseException;
use SpiceCRM\includes\ErrorHandlers\Exception;
use SpiceCRM\includes\ErrorHandlers\ForbiddenException;
use SpiceCRM\includes\ErrorHandlers\NotFoundException;
use SpiceCRM\includes\ErrorHandlers\ServiceUnavailableException;
use SpiceCRM\includes\ErrorHandlers\UnauthorizedException;
use SpiceCRM\includes\SpiceLTI\api\controllers\SpiceLTIController;
use SpiceCRM\includes\SpiceLTI\SpiceLTIPlatform;
use SpiceCRM\includes\SpiceSlim\SpiceResponse as Response;
use SpiceCRM\modules\LMSEnrollments\LMSUnitDeepLinkHandler;
use SpiceCRM\modules\LMSEnrollments\LMSUnitLTIHandler;
use SpiceCRM\modules\SpiceACL\SpiceACL;

/**
 * the LTI launch of an online unit of an enrollment, the assignment and grade service endpoints of the unit, and the selection of its content by Deep Linking
 */
class LMSUnitLTIController
{
    /**
     * completes the online unit of a unit progress by its participant
     * @param Request $req
     * @param Response $res
     * @param array $args
     * @return Response
     * @throws NotFoundException when the unit progress, its enrollment or its unit does not exist
     * @throws ForbiddenException when the current user is not the user of the participant
     * @throws BadRequestException when the unit is locked, is no online unit, or the tool has not loaded the content of the latest launch
     * @throws Exception when the unit progress cannot be saved
     */
    public function completeUnit(Request $req, Response $res, array $args): Response
    {
        return $res->withJson(LMSUnitLTIHandler::completeUnit($args['id']));
    }

    /**
     * starts the launch of the online unit of a unit progress for the user of the participant
     * @param Request $req
     * @param Response $res
     * @param array $args
     * @return Response
     * @throws ServiceUnavailableException when the platform is not configured
     * @throws NotFoundException when the unit progress, its enrollment or its unit does not exist
     * @throws ForbiddenException when the current user is not the user of the participant
     * @throws BadRequestException when the unit is locked or has no LTI content
     * @throws Exception when the unit progress cannot be saved
     */
    public function startLaunch(Request $req, Response $res, array $args): Response
    {
        SpiceLTIController::checkConfigured();

        return $res->withJson(['url' => LMSUnitLTIHandler::startLaunch($args['id'])]);
    }

    /**
     * the authentication request of a tool: answers with the page posting the signed launch or deep linking request to the tool
     * @param Request $req
     * @param Response $res
     * @param array $args
     * @return Response
     * @throws ServiceUnavailableException when the platform is not configured
     * @throws BadRequestException when the request does not match the tool registration or the login hint is unknown or expired
     * @throws NotFoundException when the enrollment, the unit or the user of the participant does not exist
     * @throws DatabaseException when the new key pair cannot be stored
     * @throws Exception when no key pair can be created or the unit progress cannot be saved
     */
    public function authorizeLaunch(Request $req, Response $res, array $args): Response
    {
        SpiceLTIController::checkConfigured();

        $request = array_merge($req->getQueryParams(), (array)$req->getParsedBody());
        $res->getBody()->write(LMSUnitLTIHandler::authorizeLaunch($request));

        return $res->withHeader('Content-Type', 'text/html; charset=utf-8');
    }

    /**
     * the line item of an online unit
     * @param Request $req
     * @param Response $res
     * @param array $args
     * @return Response
     * @throws ServiceUnavailableException when the platform is not configured
     * @throws UnauthorizedException when the access token does not grant reading line items
     * @throws NotFoundException when the unit does not exist
     */
    public function getLineItem(Request $req, Response $res, array $args): Response
    {
        SpiceLTIController::checkConfigured();
        SpiceLTIPlatform::checkAccessToken($req->getHeaderLine('Authorization'), ['https://purl.imsglobal.org/spec/lti-ags/scope/lineitem.readonly', 'https://purl.imsglobal.org/spec/lti-ags/scope/lineitem']);

        return $res->withJson(LMSUnitLTIHandler::getLineItem($args['id']))
            ->withHeader('Content-Type', 'application/vnd.ims.lis.v2.lineitem+json');
    }

    /**
     * takes the score the tool reports for a participant on an online unit
     * @param Request $req
     * @param Response $res
     * @param array $args
     * @return Response
     * @throws ServiceUnavailableException when the platform is not configured
     * @throws UnauthorizedException when the access token does not grant posting scores
     * @throws BadRequestException when the score names no user
     * @throws NotFoundException when the unit does not exist, or the user has no open enrollment with this unit
     * @throws Exception when the unit progress cannot be saved
     */
    public function postScore(Request $req, Response $res, array $args): Response
    {
        SpiceLTIController::checkConfigured();
        SpiceLTIPlatform::checkAccessToken($req->getHeaderLine('Authorization'), ['https://purl.imsglobal.org/spec/lti-ags/scope/score']);

        # the score comes as application/vnd.ims.lis.v1.score+json, which the body parser does not decode
        $score = json_decode((string)$req->getBody(), true);
        LMSUnitLTIHandler::applyScore($args['id'], is_array($score) ? $score : []);

        return $res->withStatus(204);
    }

    /**
     * starts the selection of the content of an online unit in the tool, for users who may edit course units
     * @param Request $req
     * @param Response $res
     * @param array $args
     * @return Response
     * @throws ServiceUnavailableException when the platform is not configured
     * @throws ForbiddenException when the user may not edit course units
     * @throws BadRequestException when the tool offers no content selection
     */
    public function startSelection(Request $req, Response $res, array $args): Response
    {
        if (!SpiceACL::getInstance()->checkAccess('LMSCourseUnits', 'edit')) {
            throw new ForbiddenException('no access to edit course units');
        }
        SpiceLTIController::checkConfigured();

        return $res->withJson(LMSUnitDeepLinkHandler::start(((array)$req->getParsedBody())['courseId'] ?? null));
    }

    /**
     * the state of a content selection of the current user, with the selected content once the tool returned it
     * @param Request $req
     * @param Response $res
     * @param array $args
     * @return Response
     * @throws ForbiddenException when the user may not edit course units
     * @throws NotFoundException when the selection is unknown, expired or started by another user
     */
    public function getSelection(Request $req, Response $res, array $args): Response
    {
        if (!SpiceACL::getInstance()->checkAccess('LMSCourseUnits', 'edit')) {
            throw new ForbiddenException('no access to edit course units');
        }

        return $res->withJson(LMSUnitDeepLinkHandler::getResult($args['selectionId']));
    }

    /**
     * the deep linking response the tool posts back in the window of the selection; answers with a page closing the window
     * @param Request $req
     * @param Response $res
     * @param array $args
     * @return Response
     * @throws ServiceUnavailableException when the platform is not configured
     * @throws BadRequestException when the response is invalid, not issued for this platform or names no open selection
     */
    public function completeSelection(Request $req, Response $res, array $args): Response
    {
        SpiceLTIController::checkConfigured();

        $res->getBody()->write(LMSUnitDeepLinkHandler::complete((string)(((array)$req->getParsedBody())['JWT'] ?? '')));

        return $res->withHeader('Content-Type', 'text/html; charset=utf-8');
    }
}
