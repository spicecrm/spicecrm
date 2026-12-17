<?php
/***** SPICE-HEADER-SPACEHOLDER *****/

namespace SpiceCRM\modules\LMSEnrollments\api\controllers;

use Psr\Http\Message\ServerRequestInterface as Request;
use SpiceCRM\includes\ErrorHandlers\BadRequestException;
use SpiceCRM\includes\ErrorHandlers\Exception;
use SpiceCRM\includes\ErrorHandlers\ForbiddenException;
use SpiceCRM\includes\ErrorHandlers\NotFoundException;
use SpiceCRM\includes\SpiceSlim\SpiceResponse as Response;
use SpiceCRM\modules\LMSEnrollments\LMSSelfStudyHandler;

/**
 * the documents of a self-study unit and the progress of the unit from their confirmation by the participant
 */
class LMSSelfStudyController
{
    /**
     * the documents of the unit of a progress with their revision and confirmation
     * @param Request $req
     * @param Response $res
     * @param array $args
     * @return Response
     * @throws NotFoundException when the unit progress or its enrollment does not exist
     * @throws ForbiddenException when the current user may not see the unit progress
     */
    public function getDocuments(Request $req, Response $res, array $args): Response
    {
        return $res->withJson(LMSSelfStudyHandler::getDocuments($args['id']));
    }

    /**
     * updates the unit from the confirmations of the participant in Document Management
     * @param Request $req
     * @param Response $res
     * @param array $args
     * @return Response
     * @throws NotFoundException when the unit progress or its enrollment does not exist
     * @throws ForbiddenException when the current user is not the participant, or the participant cannot confirm documents
     * @throws BadRequestException when the unit is locked
     * @throws Exception when the unit progress cannot be saved
     */
    public function evaluateDocuments(Request $req, Response $res, array $args): Response
    {
        return $res->withJson(LMSSelfStudyHandler::evaluateDocuments($args['id']));
    }
}
