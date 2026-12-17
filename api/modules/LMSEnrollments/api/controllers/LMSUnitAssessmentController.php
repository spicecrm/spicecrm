<?php
/***** SPICE-HEADER-SPACEHOLDER *****/

namespace SpiceCRM\modules\LMSEnrollments\api\controllers;

use Psr\Http\Message\ServerRequestInterface as Request;
use SpiceCRM\includes\ErrorHandlers\BadRequestException;
use SpiceCRM\includes\ErrorHandlers\Exception;
use SpiceCRM\includes\ErrorHandlers\ForbiddenException;
use SpiceCRM\includes\ErrorHandlers\NotFoundException;
use SpiceCRM\includes\ErrorHandlers\ServiceUnavailableException;
use SpiceCRM\includes\SpiceSlim\SpiceResponse as Response;
use SpiceCRM\modules\LMSEnrollments\LMSUnitAssessmentHandler;
use SpiceCRM\modules\SpiceACL\SpiceACL;

/**
 * the AI assessment of a unit: the agents that write its questions, the questions written on its source units, and their scoring
 */
class LMSUnitAssessmentController
{
    /**
     * lists the agents an assessment unit can use, for users who may edit course units
     * @param Request $req
     * @param Response $res
     * @param array $args
     * @return Response
     * @throws ForbiddenException when the user may not edit course units
     */
    public function getAgents(Request $req, Response $res, array $args): Response
    {
        if (!SpiceACL::getInstance()->checkAccess('LMSCourseUnits', 'edit')) {
            throw new ForbiddenException('no access to edit course units');
        }

        return $res->withJson(LMSUnitAssessmentHandler::getAgents());
    }

    /**
     * lists the units of a course an assessment can ask about with their readable content, for users who may edit course units
     * @param Request $req
     * @param Response $res
     * @param array $args
     * @return Response
     * @throws ForbiddenException when the user may not edit course units
     */
    public function getSources(Request $req, Response $res, array $args): Response
    {
        if (!SpiceACL::getInstance()->checkAccess('LMSCourseUnits', 'edit')) {
            throw new ForbiddenException('no access to edit course units');
        }

        return $res->withJson(LMSUnitAssessmentHandler::getSources($args['id']));
    }

    /**
     * starts an assessment of the unit of a unit progress with new questions, for the user of the participant
     * @param Request $req
     * @param Response $res
     * @param array $args
     * @return Response
     * @throws NotFoundException when the unit progress, its enrollment or its unit does not exist
     * @throws ForbiddenException when the current user is not the user of the participant
     * @throws BadRequestException when the unit is locked or completed
     * @throws ServiceUnavailableException when a source unit has a Moodle course and Moodle is not configured or does not answer
     * @throws Exception when Moodle refuses the call, the source units have no content, the agent answers no valid questions or the unit progress cannot be saved
     */
    public function startAssessment(Request $req, Response $res, array $args): Response
    {
        return $res->withJson(LMSUnitAssessmentHandler::startAssessment($args['id'], $req->getParsedBody()['language'] ?? null));
    }

    /**
     * scores the answers and completes the unit when enough are right
     * @param Request $req
     * @param Response $res
     * @param array $args
     * @return Response
     * @throws NotFoundException when the unit progress, its enrollment or its unit does not exist
     * @throws ForbiddenException when the current user is not the user of the participant
     * @throws BadRequestException when no assessment is open or the answers do not match its questions
     * @throws Exception when the unit progress cannot be saved
     */
    public function submitAnswers(Request $req, Response $res, array $args): Response
    {
        $answers = $req->getParsedBody()['answers'] ?? null;
        if (!is_array($answers)) {
            throw new BadRequestException('answers must be a list');
        }

        return $res->withJson(LMSUnitAssessmentHandler::submitAnswers($args['id'], $answers));
    }
}
