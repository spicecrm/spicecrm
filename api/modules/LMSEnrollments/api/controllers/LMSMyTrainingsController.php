<?php
/***** SPICE-HEADER-SPACEHOLDER *****/

namespace SpiceCRM\modules\LMSEnrollments\api\controllers;

use Psr\Http\Message\ServerRequestInterface as Request;
use SpiceCRM\includes\ErrorHandlers\BadRequestException;
use SpiceCRM\includes\ErrorHandlers\Exception;
use SpiceCRM\includes\ErrorHandlers\ForbiddenException;
use SpiceCRM\includes\ErrorHandlers\NotFoundException;
use SpiceCRM\includes\SpiceSlim\SpiceResponse as Response;
use SpiceCRM\modules\LMSEnrollments\LMSMyTrainings;
use SpiceCRM\modules\LMSEnrollments\LMSSelfEnrollment;

/**
 * the learning of the current user for the dashlets and the participant view, and the enrollment of the user in a course by themself
 */
class LMSMyTrainingsController
{
    /**
     * the open enrollments of the current user with the next step of each, and the skills of the user
     * @param Request $req
     * @param Response $res
     * @param array $args
     * @return Response
     * @throws Exception when the skill levels cannot be read
     */
    public function getMine(Request $req, Response $res, array $args): Response
    {
        return $res->withJson(LMSMyTrainings::getMine());
    }

    /**
     * enrolls the current employee in a course by its enrollment type
     * @param Request $req
     * @param Response $res
     * @param array $args
     * @return Response
     * @throws NotFoundException when the course does not exist
     * @throws ForbiddenException when the user stands for no employee, the course is enforced or the employee is not invited
     * @throws BadRequestException when the course is not published or the employee has an open enrollment in it
     * @throws Exception when the enrollment cannot be saved
     */
    public function enroll(Request $req, Response $res, array $args): Response
    {
        return $res->withJson(LMSSelfEnrollment::enroll($args['id']));
    }
}
