<?php
/***** SPICE-HEADER-SPACEHOLDER *****/

namespace SpiceCRM\modules\LMSEnrollments\api\controllers;

use Psr\Http\Message\ServerRequestInterface as Request;
use SpiceCRM\includes\ErrorHandlers\Exception;
use SpiceCRM\includes\ErrorHandlers\ForbiddenException;
use SpiceCRM\includes\ErrorHandlers\NotFoundException;
use SpiceCRM\includes\SpiceSlim\SpiceResponse as Response;
use SpiceCRM\modules\LMSEnrollments\LMSSkillGrant;

/**
 * the skills the course of an enrollment grants to its participant
 */
class LMSSkillGrantController
{
    /**
     * what the completion of the enrollment does to the skills of the participant
     * @param Request $req
     * @param Response $res
     * @param array $args
     * @return Response
     * @throws NotFoundException when the enrollment does not exist
     * @throws ForbiddenException when the current user may not see the enrollment
     * @throws Exception when the skill levels cannot be read
     */
    public function getPreview(Request $req, Response $res, array $args): Response
    {
        return $res->withJson(LMSSkillGrant::getPreview($args['id']));
    }
}
