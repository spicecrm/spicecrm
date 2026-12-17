<?php
/***** SPICE-HEADER-SPACEHOLDER *****/

namespace SpiceCRM\includes\GenerativeAI\api\controllers;

use Psr\Http\Message\ServerRequestInterface as Request;
use SpiceCRM\includes\GenerativeAI\AIRequestLogViewer;
use SpiceCRM\includes\SpiceSlim\SpiceResponse as Response;

/**
 * REST endpoints of the AI request log viewer
 */
class AIRequestLogController
{
    /**
     * the latest entries of the AI request log matching the query filters
     * @param Request $req
     * @param Response $res
     * @param array $args
     * @return Response
     * @throws \Exception when the query fails
     */
    public function getEntries(Request $req, Response $res, array $args): Response
    {
        $params = $req->getQueryParams();

        return $res->withJson((new AIRequestLogViewer())->getEntries([
            'limit' => (int)($params['limit'] ?? 100),
            'agent' => $params['agent'] ?? null,
            'user_id' => $params['user_id'] ?? null,
            'status' => $params['status'] ?? null,
            'date_start' => $params['date_start'] ?? null,
            'date_end' => $params['date_end'] ?? null,
        ]));
    }

    /**
     * the number of calls and tokens of the AI request log between two dates, totalled and per day and per agent
     * @param Request $req
     * @param Response $res
     * @param array $args
     * @return Response
     * @throws \Exception when the query fails
     */
    public function getSummary(Request $req, Response $res, array $args): Response
    {
        $params = $req->getQueryParams();

        return $res->withJson((new AIRequestLogViewer())->getSummary($params['date_start'] ?? null, $params['date_end'] ?? null));
    }
}
