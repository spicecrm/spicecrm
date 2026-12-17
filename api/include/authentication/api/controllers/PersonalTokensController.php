<?php
/***** SPICE-HEADER-SPACEHOLDER *****/

namespace SpiceCRM\includes\authentication\api\controllers;

use Exception;
use Psr\Http\Message\ServerRequestInterface as Request;
use SpiceCRM\includes\authentication\AuthenticationController;
use SpiceCRM\includes\authentication\PersonalTokens\PersonalTokenHandler;
use SpiceCRM\includes\ErrorHandlers\BadRequestException;
use SpiceCRM\includes\ErrorHandlers\NotFoundException;
use SpiceCRM\includes\SpiceSlim\SpiceResponse as Response;
use SpiceCRM\includes\TimeDate;

class PersonalTokensController
{
    /**
     * maximum length of the name of a personal token
     */
    private const MAX_NAME_LENGTH = 100;

    /**
     * the personal tokens of the current user, the token values are not part of the list
     * @param Request $request
     * @param Response $response
     * @param array $args
     * @return Response
     * @throws Exception
     */
    public function getTokens(Request $request, Response $response, array $args): Response
    {
        $userId = AuthenticationController::getInstance()->getCurrentUser()->id;

        return $response->withJson(PersonalTokenHandler::getForUser($userId));
    }

    /**
     * create a personal token for the current user, the token value is only part of this response
     * @param Request $request
     * @param Response $response
     * @param array $args
     * @return Response
     * @throws BadRequestException when the name is too long or the expiry date lies in the past
     * @throws Exception
     */
    public function createToken(Request $request, Response $response, array $args): Response
    {
        $payload = $request->getParsedBody();
        $name = $payload['name'] ?? null;
        $expireOn = $payload['expire_on'] ?? null;

        if (!empty($name) && mb_strlen($name) > self::MAX_NAME_LENGTH) {
            throw new BadRequestException('The name of a personal token is limited to ' . self::MAX_NAME_LENGTH . ' characters.');
        }

        if (!empty($expireOn) && $expireOn <= TimeDate::getInstance()->nowDb()) {
            throw new BadRequestException('The expiry date of a personal token must lie in the future.');
        }

        $userId = AuthenticationController::getInstance()->getCurrentUser()->id;
        $token = PersonalTokenHandler::create($userId, $userId, $args['token_id'], $name, $expireOn);

        return $response->withJson($token);
    }

    /**
     * delete a personal token of the current user
     * @param Request $request
     * @param Response $response
     * @param array $args
     * @return Response
     * @throws NotFoundException when the current user has no such token
     * @throws Exception
     */
    public function deleteToken(Request $request, Response $response, array $args): Response
    {
        $userId = AuthenticationController::getInstance()->getCurrentUser()->id;

        PersonalTokenHandler::delete($args['token_id'], $userId);

        return $response->withStatus(204);
    }
}
