<?php
namespace SpiceCRM\includes\google\api\controllers;

use Psr\Http\Message\ServerRequestInterface as Request;
use SpiceCRM\includes\google\GoogleAPIRestHandler;
use SpiceCRM\includes\SpiceSlim\SpiceResponse as Response;
use Exception;

class GoogleApiController
{
    /**
     * start a search
     *
     * @param Request $req
     * @param Response $res
     * @param array $args
     * @return Response
     */
    public function search(Request $req, Response $res, array $args): Response {
        $googleAPIRestHandler = new GoogleAPIRestHandler();
        return $res->withJson(
            $googleAPIRestHandler->search(
                urldecode($args['term']),
                urldecode($args['locationBias'])
            )
        );
    }

    /**
     * resolves a pair of coordinates into the address it lies at
     *
     * @param Request $req
     * @param Response $res
     * @param array $args
     * @return Response
     * @throws Exception
     */
    public function reverseGeocode(Request $req, Response $res, array $args): Response {
        $params = $req->getQueryParams();

        $googleAPIRestHandler = new GoogleAPIRestHandler();

        return $res->withJson([
            'address' => $googleAPIRestHandler->reverseGeocode((float) $params['latitude'], (float) $params['longitude'])
        ]);
    }

    /**
     * the distance a vehicle covers between two points, as google routes it
     *
     * @param Request $req
     * @param Response $res
     * @param array $args
     * @return Response
     * @throws Exception
     */
    public function routeDistance(Request $req, Response $res, array $args): Response {
        $params = $req->getQueryParams();

        $googleAPIRestHandler = new GoogleAPIRestHandler();

        return $res->withJson([
            'distance' => $googleAPIRestHandler->routeDistance(
                (float) $params['from_latitude'], (float) $params['from_longitude'],
                (float) $params['to_latitude'], (float) $params['to_longitude']
            )
        ]);
    }

    /**
     * get the autocompletion
     *
     * @param Request $req
     * @param Response $res
     * @param array $args
     * @return Response
     */
    public function autocomplete(Request $req, Response $res, array $args): Response
    {
        $googleAPIRestHandler = new GoogleAPIRestHandler();
        return $res->withJson(
            $googleAPIRestHandler->autocomplete(
                urldecode($args['term'])
            )
        );
    }

    /**
     * get the details of a place
     *
     * @param Request $req
     * @param Response $res
     * @param array $args
     * @return Response
     */
    public function getPlaceDetails(Request $req, Response $res, array $args): Response {
        $googleAPIRestHandler = new GoogleAPIRestHandler();
        return $res->withJson($googleAPIRestHandler->getplacedetails($args['placeId']));
    }
}