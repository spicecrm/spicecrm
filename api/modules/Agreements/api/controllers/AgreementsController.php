<?php
/***** SPICE-HEADER-SPACEHOLDER *****/

namespace SpiceCRM\modules\Agreements\api\controllers;

use Psr\Http\Message\ServerRequestInterface as Request;
use SpiceCRM\includes\ErrorHandlers\BadRequestException;
use SpiceCRM\includes\ErrorHandlers\Exception;
use SpiceCRM\includes\ErrorHandlers\ForbiddenException;
use SpiceCRM\includes\ErrorHandlers\NotFoundException;
use SpiceCRM\includes\SpiceSlim\SpiceResponse as Response;
use SpiceCRM\modules\Agreements\api\handlers\AgreementDocumentHandler;
use SpiceCRM\modules\SpiceACL\SpiceACL;

/**
 * REST endpoints of the Agreements module
 */
class AgreementsController
{
    /**
     * renders a Document template personalized with the parent record of the agreement and attaches it as PDF to the agreement
     *
     * @param Request $req
     * @param Response $res
     * @param array{id: string, documentId: string} $args
     * @return Response
     * @throws ForbiddenException
     * @throws NotFoundException
     * @throws BadRequestException
     * @throws Exception
     */
    public function createPdfFromTemplate(Request $req, Response $res, array $args): Response
    {
        if (!SpiceACL::getInstance()->checkAccess('Agreements', 'edit', true)) {
            throw (new ForbiddenException('Forbidden to edit in module Agreements.'))->setErrorCode('noModuleEdit');
        }

        if (!SpiceACL::getInstance()->checkAccess('Documents', 'view', true)) {
            throw (new ForbiddenException('Forbidden to view in module Documents.'))->setErrorCode('noModuleView');
        }

        $attachment = (new AgreementDocumentHandler())->createPdfFromTemplate($args['id'], $args['documentId']);

        return $res->withJson($attachment);
    }
}
