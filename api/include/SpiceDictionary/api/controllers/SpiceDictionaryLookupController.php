<?php
/***** SPICE-HEADER-SPACEHOLDER *****/

namespace SpiceCRM\includes\SpiceDictionary\api\controllers;

use Psr\Http\Message\ServerRequestInterface as Request;
use SpiceCRM\includes\ErrorHandlers\NotFoundException;
use SpiceCRM\includes\SpiceDictionary\SpiceDictionaryLookup;
use SpiceCRM\includes\SpiceSlim\SpiceResponse as Response;

/**
 * REST endpoints for compact, targeted reads of the data model metadata
 */
class SpiceDictionaryLookupController
{
    /**
     * finds dictionary definitions by a part of their name or table name
     * @param Request $req
     * @param Response $res
     * @param array $args
     * @return Response
     */
    public function findDefinitions(Request $req, Response $res, array $args): Response
    {
        return $res->withJson((new SpiceDictionaryLookup())->findDefinitions((string)($req->getQueryParams()['search'] ?? '')));
    }

    /**
     * reads one dictionary definition with its fields, indexes and relationships
     * @param Request $req
     * @param Response $res
     * @param array $args
     * @return Response
     * @throws NotFoundException
     */
    public function getDefinition(Request $req, Response $res, array $args): Response
    {
        $definition = (new SpiceDictionaryLookup())->getDefinition($args['nameOrId']);

        if (!$definition) {
            throw new NotFoundException("No dictionary definition {$args['nameOrId']}");
        }

        return $res->withJson($definition);
    }

    /**
     * finds domains by a part of their name, with their fields, validation and enum values
     * @param Request $req
     * @param Response $res
     * @param array $args
     * @return Response
     */
    public function findDomains(Request $req, Response $res, array $args): Response
    {
        return $res->withJson((new SpiceDictionaryLookup())->findDomains((string)($req->getQueryParams()['search'] ?? '')));
    }
}
