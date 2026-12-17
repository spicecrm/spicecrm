<?php
/***** SPICE-HEADER-SPACEHOLDER *****/

namespace SpiceCRM\modules\LMSEnrollments\api\controllers;

use Psr\Http\Message\ServerRequestInterface as Request;
use SpiceCRM\includes\ErrorHandlers\BadRequestException;
use SpiceCRM\includes\ErrorHandlers\ConflictException;
use SpiceCRM\includes\ErrorHandlers\Exception;
use SpiceCRM\includes\ErrorHandlers\ForbiddenException;
use SpiceCRM\includes\ErrorHandlers\NotFoundException;
use SpiceCRM\includes\SpiceSlim\SpiceResponse as Response;
use SpiceCRM\modules\LMSEnrollments\LMSSessionBookingHandler;

/**
 * the booking of classroom sessions and the check-in of their participants
 */
class LMSCourseSessionController
{
    /**
     * books a seat of the session for an enrollment
     * @param Request $req
     * @param Response $res
     * @param array $args
     * @return Response
     * @throws NotFoundException when the session or the enrollment does not exist
     * @throws ForbiddenException when the current user is neither the participant nor allowed to create attendances
     * @throws BadRequestException when the session or the enrollment cannot be booked
     * @throws ConflictException when the session is full
     * @throws Exception when the attendance cannot be saved
     */
    public function book(Request $req, Response $res, array $args): Response
    {
        return $res->withJson(LMSSessionBookingHandler::book($args['id'], (string)$req->getParsedBody()['enrollmentId']));
    }

    /**
     * checks the current user in for the session
     * @param Request $req
     * @param Response $res
     * @param array $args
     * @return Response
     * @throws NotFoundException when the session or its unit does not exist
     * @throws ForbiddenException when the token is wrong or only the trainer checks in
     * @throws BadRequestException when the check-in is not open or the current user has no booking
     * @throws Exception when the attendance cannot be saved
     */
    public function checkIn(Request $req, Response $res, array $args): Response
    {
        return $res->withJson(LMSSessionBookingHandler::checkIn($args['id'], $req->getParsedBody()['token'] ?? null));
    }
}
