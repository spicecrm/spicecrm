<?php
/***** SPICE-HEADER-SPACEHOLDER *****/

namespace SpiceCRM\modules\SpiceTexts\api\controllers;

use Exception;
use Psr\Http\Message\ServerRequestInterface as Request;
use SpiceCRM\includes\SpiceDictionary\database\DBManagerFactory;
use SpiceCRM\includes\SpiceSlim\SpiceResponse as Response;

class SpiceTextController
{

    /**
     * the texts attached to records of the given parent type
     * @param Request $req
     * @param Response $res
     * @param array $args
     * @return Response
     * @throws Exception
     */
    public function getSpiceTexts(Request $req, Response $res, array $args): Response {
        $db = DBManagerFactory::getInstance();

        $spiceTexts = [];

        $query = $db->query("select id, name, parent_id, parent_type, text_id, text_language, deleted, description from spicetexts t where t.parent_type = {$db->quoted($args['parentType'])} and deleted != 1");

        while ($row = $db->fetchByAssoc($query)) {
            $spiceTexts[] = $row;
        }

        return $res->withJson($spiceTexts);
    }
}
