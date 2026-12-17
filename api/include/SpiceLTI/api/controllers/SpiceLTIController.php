<?php
/***** SPICE-HEADER-SPACEHOLDER *****/

namespace SpiceCRM\includes\SpiceLTI\api\controllers;

use Psr\Http\Message\ServerRequestInterface as Request;
use SpiceCRM\includes\ErrorHandlers\BadRequestException;
use SpiceCRM\includes\ErrorHandlers\DatabaseException;
use SpiceCRM\includes\ErrorHandlers\Exception;
use SpiceCRM\includes\ErrorHandlers\ServiceUnavailableException;
use SpiceCRM\includes\SpiceLTI\SpiceLTIPlatform;
use SpiceCRM\includes\SpiceSlim\SpiceResponse as Response;

/**
 * the public endpoints of the LTI 1.3 platform the tool calls: the key set and the token endpoint
 */
class SpiceLTIController
{
    /**
     * the public key set of the platform
     * @param Request $req
     * @param Response $res
     * @param array $args
     * @return Response
     * @throws ServiceUnavailableException when the platform is not configured
     * @throws DatabaseException when the new key pair cannot be stored
     * @throws Exception when no key pair can be created
     */
    public function getKeySet(Request $req, Response $res, array $args): Response
    {
        self::checkConfigured();

        return $res->withJson(SpiceLTIPlatform::getKeySet());
    }

    /**
     * issues an access token for the assignment and grade services to the registered tool
     * @param Request $req
     * @param Response $res
     * @param array $args
     * @return Response
     * @throws ServiceUnavailableException when the platform is not configured
     * @throws BadRequestException when the grant, the assertion or the scope is invalid
     * @throws DatabaseException when the new key pair cannot be stored
     * @throws Exception when no key pair can be created
     */
    public function issueAccessToken(Request $req, Response $res, array $args): Response
    {
        self::checkConfigured();

        return $res->withJson(SpiceLTIPlatform::issueAccessToken((array)$req->getParsedBody()));
    }

    /**
     * refuses the call while the platform or the tool registration is not configured
     * @return void
     * @throws ServiceUnavailableException
     */
    public static function checkConfigured(): void
    {
        if (!SpiceLTIPlatform::isConfigured()) {
            throw new ServiceUnavailableException('the LTI platform is not configured');
        }
    }
}
