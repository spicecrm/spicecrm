<?php
/***** SPICE-HEADER-SPACEHOLDER *****/

namespace SpiceCRM\modules\GenerativeAIAssistantSessions\api\controllers;

use Psr\Http\Message\ServerRequestInterface as Request;
use SpiceCRM\includes\GenerativeAI\agents\AIStreamWriter;
use SpiceCRM\modules\GenerativeAIAssistantSessions\GenerativeAIPublicAssistant;
use SpiceCRM\includes\ErrorHandlers\BadRequestException;
use SpiceCRM\includes\ErrorHandlers\Exception;
use SpiceCRM\includes\ErrorHandlers\ForbiddenException;
use SpiceCRM\includes\ErrorHandlers\NotFoundException;
use SpiceCRM\includes\ErrorHandlers\TooManyRequestsException;
use SpiceCRM\includes\SpiceSlim\SpiceResponse as Response;

/**
 * REST endpoints of the public assistants for anonymous visitors: the bot verification and the chat with a public agent, run as the public user in read only mode
 */
class GenerativeAIAssistantPublicController extends GenerativeAIAssistantSessionsController
{
    /**
     * maximum characters of a message of a visitor
     */
    private const MAX_MESSAGE_LENGTH = 2000;

    /**
     * returns a proof of work challenge for the visitor verification
     * @param Request $req
     * @param Response $res
     * @param array $args
     * @return Response
     * @throws ForbiddenException when the public assistant is not active or the request comes from another website
     * @throws TooManyRequestsException when the network of the visitor is blocked or requested too many challenges this hour
     * @throws \Random\RandomException when no random salt can be generated
     * @throws Exception when the system has no valid encryption passphrase
     */
    public function getChallenge(Request $req, Response $res, array $args): Response
    {
        $this->checkActive($req);

        return $res->withJson(GenerativeAIPublicAssistant::createChallenge());
    }

    /**
     * returns a visitor token for a solved challenge
     * @param Request $req
     * @param Response $res
     * @param array $args
     * @return Response
     * @throws ForbiddenException when the public assistant is not active, the request comes from another website or the challenge is not solved
     * @throws TooManyRequestsException when the network of the visitor is blocked or requested too many verifications this hour
     * @throws Exception when the system has no valid encryption passphrase
     */
    public function verifyVisitor(Request $req, Response $res, array $args): Response
    {
        $this->checkActive($req);
        $body = $req->getParsedBody();

        return $res->withJson(GenerativeAIPublicAssistant::issueVisitorToken((array)($body['challenge'] ?? []), (string)($body['nonce'] ?? '')));
    }

    /**
     * returns the latest session of the visitor with a public assistant and its conversation, e.g. to show it again after the page was reloaded
     * @param Request $req
     * @param Response $res
     * @param array $args
     * @return Response
     * @throws ForbiddenException when the public assistant is not active, the request comes from another website, the assistant is not public or the visitor token is invalid
     * @throws BadRequestException when the prompt is no agent
     * @throws NotFoundException when the prompt does not exist
     * @throws TooManyRequestsException when the network of the visitor is blocked
     * @throws Exception when the system has no valid encryption passphrase
     * @throws \Exception when the store can not be read
     */
    public function loadPublic(Request $req, Response $res, array $args): Response
    {
        $this->checkActive($req);
        $body = $req->getParsedBody();
        $prompt = GenerativeAIPublicAssistant::getPublicPrompt((string)($body['promptName'] ?? ''));
        $visitorId = GenerativeAIPublicAssistant::getVisitorId((string)($body['visitorToken'] ?? ''));

        return $res->withJson(GenerativeAIPublicAssistant::getLatestSession($visitorId, $prompt['id']));
    }

    /**
     * sends a message of a visitor to a public agent and returns its answer or question, nothing of the run is saved to the database
     * @param Request $req
     * @param Response $res
     * @param array $args
     * @return Response
     * @throws BadRequestException when the message is empty or too long, or the session belongs to another assistant
     * @throws ForbiddenException when the assistant is not public, the request comes from another website, the visitor token is invalid or the public user is not configured correctly
     * @throws NotFoundException when the prompt does not exist
     * @throws TooManyRequestsException when the network of the visitor is blocked, the visitor, its network or all visitors reached an hourly limit, or too many runs are in progress
     * @throws Exception when the agent run fails, with a general message, or the system has no valid encryption passphrase
     * @throws \Exception when the translations can not be read to resolve the language of the visitor
     */
    public function analyzePublic(Request $req, Response $res, array $args): Response
    {
        $this->checkActive($req);
        $body = $req->getParsedBody();
        $prompt = GenerativeAIPublicAssistant::getPublicPrompt((string)($body['promptName'] ?? ''));
        $visitorId = GenerativeAIPublicAssistant::getVisitorId((string)($body['visitorToken'] ?? ''));
        $message = $this->readMessage($body);

        if ($message === '') {
            throw new BadRequestException('Please describe what you would like to know.');
        }

        GenerativeAIPublicAssistant::startRun(self::AGENT_RUN_TIME_LIMIT);
        GenerativeAIPublicAssistant::countMessage($visitorId);
        $this->releaseSessionLock();
        set_time_limit(self::AGENT_RUN_TIME_LIMIT);
        GenerativeAIPublicAssistant::startPublicRequest((string)($body['language'] ?? ''));

        $turn = ['visitorId' => $visitorId, 'sessionId' => (string)$args['id'], 'promptId' => $prompt['id'], 'messageId' => (string)($body['messageId'] ?? ''), 'message' => $message];

        if (!empty($body['stream'])) {
            return $this->stream($res, fn(AIStreamWriter $writer): array => GenerativeAIPublicAssistant::answerMessage($turn, $req, $writer));
        }

        return $res->withJson(GenerativeAIPublicAssistant::answerMessage($turn, $req, null));
    }

    /**
     * stops the agents working on a message of a visitor
     * @param Request $req
     * @param Response $res
     * @param array $args
     * @return Response
     * @throws BadRequestException when the message is too long
     * @throws ForbiddenException when the public assistant is not active, the request comes from another website, the visitor token is invalid or the public user is not configured correctly
     * @throws NotFoundException when the visitor has no such session
     * @throws TooManyRequestsException when the network of the visitor is blocked, or the visitor, its network or all visitors reached an hourly limit
     * @throws Exception when the stop fails, with a general message, or the system has no valid encryption passphrase
     * @throws \Exception when the translations can not be read to resolve the language of the visitor
     */
    public function stopPublic(Request $req, Response $res, array $args): Response
    {
        $this->checkActive($req);
        $body = $req->getParsedBody();
        $visitorId = GenerativeAIPublicAssistant::getVisitorId((string)($body['visitorToken'] ?? ''));
        $message = $this->readMessage($body);

        GenerativeAIPublicAssistant::countMessage($visitorId);
        GenerativeAIPublicAssistant::startPublicRequest((string)($body['language'] ?? ''));
        GenerativeAIPublicAssistant::stopTurn(['visitorId' => $visitorId, 'sessionId' => (string)($body['sessionId'] ?? ''), 'messageId' => (string)($body['messageId'] ?? ''), 'message' => $message], $req);

        return $res->withStatus(204);
    }

    /**
     * the trimmed message of the request body
     * @param array|null $body
     * @return string
     * @throws BadRequestException when the message is longer than a visitor may send
     */
    private function readMessage(?array $body): string
    {
        $message = trim((string)($body['message'] ?? ''));

        if (mb_strlen($message) > self::MAX_MESSAGE_LENGTH) {
            throw new BadRequestException('Please ask a shorter question, at most ' . self::MAX_MESSAGE_LENGTH . ' characters.');
        }

        return $message;
    }

    /**
     * ensures anonymous visitors can use the public assistant, the request comes from an allowed website and the network of the visitor is not blocked
     * @param Request $req
     * @return void
     * @throws ForbiddenException when the public assistant is not configured or the request comes from another website
     * @throws TooManyRequestsException when the network of the visitor is blocked
     */
    private function checkActive(Request $req): void
    {
        if (!GenerativeAIPublicAssistant::isActive()) {
            throw new ForbiddenException('The public assistant is not available.');
        }

        GenerativeAIPublicAssistant::checkOrigin($req);
        GenerativeAIPublicAssistant::checkNotBlocked();
    }
}
