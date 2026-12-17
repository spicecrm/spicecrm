<?php
/***** SPICE-HEADER-SPACEHOLDER *****/

namespace SpiceCRM\modules\LMSEnrollments\api\controllers;

use Psr\Http\Message\ServerRequestInterface as Request;
use SpiceCRM\includes\ErrorHandlers\BadRequestException;
use SpiceCRM\includes\ErrorHandlers\Exception;
use SpiceCRM\includes\ErrorHandlers\ForbiddenException;
use SpiceCRM\includes\ErrorHandlers\NotFoundException;
use SpiceCRM\includes\SpiceSlim\SpiceResponse as Response;
use SpiceCRM\modules\LMSEnrollments\LMSSkillAssessmentHandler;
use SpiceCRM\modules\SpiceACL\SpiceACL;

/**
 * the skill assessments of the assessment steps of a course: the questionnaire attempts of a participant and the results of the steps
 */
class LMSSkillAssessmentController
{
    /**
     * starts a questionnaire attempt at the unit of a unit progress for the user of the participant
     * @param Request $req
     * @param Response $res
     * @param array $args
     * @return Response
     * @throws NotFoundException when the unit progress, its enrollment or its unit does not exist
     * @throws ForbiddenException when the current user is not the user of the participant
     * @throws BadRequestException when the unit is locked or completed, or is no questionnaire unit with a questionnaire
     * @throws Exception when the attempt or the unit progress cannot be saved
     */
    public function startQuestionnaire(Request $req, Response $res, array $args): Response
    {
        return $res->withJson(LMSSkillAssessmentHandler::startQuestionnaire($args['id']));
    }

    /**
     * evaluates a questionnaire attempt of the current user once its questionnaire is completed
     * @param Request $req
     * @param Response $res
     * @param array $args
     * @return Response
     * @throws NotFoundException when the attempt, its unit progress or its enrollment does not exist
     * @throws ForbiddenException when the current user is not the user of the participant
     * @throws BadRequestException when the attempt is no open questionnaire attempt or its questionnaire is not completed
     * @throws Exception when the attempt or the unit progress cannot be saved
     */
    public function completeQuestionnaire(Request $req, Response $res, array $args): Response
    {
        return $res->withJson(LMSSkillAssessmentHandler::completeQuestionnaire($args['id']));
    }

    /**
     * the results of the assessment steps of a course, for users who may see the course
     * @param Request $req
     * @param Response $res
     * @param array $args
     * @return Response
     * @throws ForbiddenException when the user may not see courses
     */
    public function getCourseResults(Request $req, Response $res, array $args): Response
    {
        if (!SpiceACL::getInstance()->checkAccess('LMSCourses', 'view')) {
            throw new ForbiddenException('no access to the course');
        }

        return $res->withJson(LMSSkillAssessmentHandler::getCourseResults($args['id']));
    }
}
