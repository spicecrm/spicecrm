<?php
/***** SPICE-HEADER-SPACEHOLDER *****/

namespace SpiceCRM\includes\SpiceDictionary\api\controllers;

use Psr\Http\Message\ServerRequestInterface as Request;
use SpiceCRM\includes\ErrorHandlers\BadRequestException;
use SpiceCRM\includes\ErrorHandlers\ServiceUnavailableException;
use SpiceCRM\includes\SpiceDictionary\SpiceDictionaryErmDocument;
use SpiceCRM\includes\SpiceSlim\SpiceResponse as Response;

/**
 * REST endpoints of the ERM viewer
 */
class SpiceDictionaryErmController
{
    /**
     * generates the PDF documentation of the definitions shown in the ERM viewer
     * @param Request $req
     * @param Response $res
     * @param array $args
     * @return Response
     * @throws BadRequestException when no definition is given or none of them exists
     * @throws ServiceUnavailableException when the configured PDF service does not render the document
     */
    public function getErmPdf(Request $req, Response $res, array $args): Response
    {
        $body = $req->getParsedBody();
        if (empty($body['definitionIds']) || !is_array($body['definitionIds'])) {
            throw new BadRequestException('no dictionary definitions given');
        }

        $pdf = (new SpiceDictionaryErmDocument())->generatePdf($body['definitionIds'], (string) ($body['svg'] ?? ''));
        $res->getBody()->write($pdf);
        return $res->withHeader('Content-Type', 'application/pdf');
    }
}
