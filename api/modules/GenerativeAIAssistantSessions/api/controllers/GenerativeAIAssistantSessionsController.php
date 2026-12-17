<?php
/***** SPICE-HEADER-SPACEHOLDER *****/

namespace SpiceCRM\modules\GenerativeAIAssistantSessions\api\controllers;

use Exception;
use Psr\Http\Message\ServerRequestInterface as Request;
use SpiceCRM\includes\GenerativeAI\agents\AIOrchestrator;
use SpiceCRM\includes\GenerativeAI\agents\AIPromptRepository;
use SpiceCRM\includes\GenerativeAI\agents\AIStreamWriter;
use SpiceCRM\modules\GenerativeAIAssistantSessions\GenerativeAIAssistantSession;
use SpiceCRM\includes\authentication\AuthenticationController;
use SpiceCRM\includes\ErrorHandlers\BadRequestException;
use SpiceCRM\includes\ErrorHandlers\ForbiddenException;
use SpiceCRM\includes\ErrorHandlers\NotFoundException;
use SpiceCRM\includes\SpiceBeans\api\handlers\SpiceBeanHandler;
use SpiceCRM\includes\SpiceBeans\BeanFactory;
use SpiceCRM\includes\Logger\LoggerManager;
use SpiceCRM\includes\SpiceSlim\SpiceResponse as Response;
use SpiceCRM\modules\SpiceACL\SpiceACL;
use Throwable;

/**
 * REST endpoints of the AI assistant sessions: send a message to the agent of a session, execute its plan, list the sessions of the user and resume one
 */
class GenerativeAIAssistantSessionsController
{
    /**
     * module of the assistant session records
     */
    private const SESSION_MODULE = 'GenerativeAIAssistantSessions';

    /**
     * seconds an agent run may take, a turn with several model calls and tool calls easily exceeds the default of 30 seconds
     */
    protected const AGENT_RUN_TIME_LIMIT = 900;

    /**
     * sends a user message to the agent of the session and returns its answer, question or proposed plan
     * @param Request $req
     * @param Response $res
     * @param array $args
     * @return Response
     * @throws BadRequestException|ForbiddenException|NotFoundException|Exception
     */
    public function analyze(Request $req, Response $res, array $args): Response
    {
        $this->checkModuleAccess('edit');
        $body = $req->getParsedBody();
        $message = trim((string)($body['message'] ?? ''));
        $prompt = $this->getAgentPrompt((string)($body['promptName'] ?? ''));
        $contextModule = (string)($body['contextBeanModule'] ?? '');
        $contextId = (string)($body['contextBeanId'] ?? '');
        $this->checkContextAccess($contextModule, $contextId);

        $session = GenerativeAIAssistantSession::loadOrCreate($args['id'], $prompt['id'], $contextModule, $contextId);
        $this->checkOwnership($session);
        $this->releaseSessionLock();
        set_time_limit(self::AGENT_RUN_TIME_LIMIT);

        if ($message === '' && empty($session->getAttachments()) && empty($session->context_bean_id)) {
            throw new BadRequestException('Please describe what you would like to do.');
        }

        $messageId = (string)($body['messageId'] ?? '');

        if (!empty($body['stream'])) {
            return $this->stream($res, fn(AIStreamWriter $writer): array => (new AIOrchestrator($session, $req, $writer))->handleMessage($messageId, $message));
        }

        return $res->withJson((new AIOrchestrator($session, $req))->handleMessage($messageId, $message));
    }

    /**
     * executes the selected changes of the pending plan of a session, an empty selection discards the plan
     * @param Request $req
     * @param Response $res
     * @param array $args
     * @return Response
     * @throws BadRequestException|ForbiddenException|Exception
     */
    public function execute(Request $req, Response $res, array $args): Response
    {
        $this->checkModuleAccess('edit');
        $body = $req->getParsedBody();
        $actionIds = $body['actionIds'] ?? null;

        if (!is_array($actionIds)) {
            throw new BadRequestException('actionIds must be a list of planned change ids.');
        }

        /** @var GenerativeAIAssistantSession|false $session */
        $session = BeanFactory::getBean('GenerativeAIAssistantSessions', (string)($body['sessionId'] ?? ''));

        if ($session === false || $session->status !== GenerativeAIAssistantSession::STATUS_AWAITING_APPROVAL) {
            throw new BadRequestException('The session has no plan waiting for approval.');
        }

        $this->checkOwnership($session);
        $this->releaseSessionLock();
        set_time_limit(self::AGENT_RUN_TIME_LIMIT);

        $actionIds = array_values(array_map('strval', $actionIds));

        if (!empty($body['stream'])) {
            return $this->stream($res, fn(AIStreamWriter $writer): array => (new AIOrchestrator($session, $req, $writer))->executePlan($actionIds));
        }

        return $res->withJson((new AIOrchestrator($session, $req))->executePlan($actionIds));
    }

    /**
     * stops the agents working on a message: the running request ends before its next model turn without saving, and the conversation records the message with a stopped note
     * @param Request $req
     * @param Response $res
     * @param array $args
     * @return Response
     * @throws ForbiddenException|NotFoundException|Exception
     */
    public function stop(Request $req, Response $res, array $args): Response
    {
        $this->checkModuleAccess('edit');

        /** @var GenerativeAIAssistantSession|false $session */
        $body = $req->getParsedBody();
        $session = BeanFactory::getBean(self::SESSION_MODULE, (string)($body['sessionId'] ?? ''));
        if ($session === false) {
            throw new NotFoundException('The assistant session does not exist.');
        }
        $this->checkOwnership($session);

        (new AIOrchestrator($session, $req))->stopTurnOf((string)$body['messageId'], trim((string)($body['message'] ?? '')));

        return $res->withStatus(204);
    }

    /**
     * lists the sessions of the current user for an assistant prompt, latest first
     * @param Request $req
     * @param Response $res
     * @param array $args
     * @return Response
     * @throws BadRequestException|ForbiddenException|NotFoundException|Exception
     */
    public function getMySessions(Request $req, Response $res, array $args): Response
    {
        $this->checkModuleAccess('list');
        $prompt = $this->getAgentPrompt((string)($req->getQueryParams()['promptName'] ?? ''));

        return $res->withJson(GenerativeAIAssistantSession::listForCurrentUser($prompt['id']));
    }

    /**
     * returns a session of the current user including the actions of a plan waiting for approval
     * @param Request $req
     * @param Response $res
     * @param array $args
     * @return Response
     * @throws ForbiddenException|NotFoundException|Exception
     */
    public function getMySession(Request $req, Response $res, array $args): Response
    {
        $this->checkModuleAccess('view');
        /** @var GenerativeAIAssistantSession|false $session */
        $session = BeanFactory::getBean('GenerativeAIAssistantSessions', $args['id']);
        if ($session === false) {
            throw new NotFoundException('The assistant session does not exist.');
        }
        $this->checkOwnership($session);

        $sessionData = (new SpiceBeanHandler())->mapBean($session);
        $sessionData['planActions'] = $session->status === GenerativeAIAssistantSession::STATUS_AWAITING_APPROVAL
            ? (new AIOrchestrator($session, $req))->getPlanActions()
            : [];

        return $res->withJson($sessionData);
    }

    /**
     * loads the entry agent prompt of an assistant by its name
     * @param string $promptName
     * @return array
     * @throws BadRequestException|NotFoundException
     */
    private function getAgentPrompt(string $promptName): array
    {
        if ($promptName === '') {
            throw new BadRequestException('promptName is required.');
        }

        $prompt = AIPromptRepository::get($promptName);
        if ($prompt['type'] !== AIPromptRepository::TYPE_AGENT) {
            throw new BadRequestException("The prompt '$promptName' is not an agent.");
        }

        return $prompt;
    }

    /**
     * runs the agents while streaming their steps as newline delimited JSON, ending with a result or an error line; the response is written directly, the returned response stays empty
     * @param Response $res
     * @param callable(AIStreamWriter): array $run runs the agents and returns the result
     * @return Response
     */
    protected function stream(Response $res, callable $run): Response
    {
        $writer = new AIStreamWriter();
        $writer->start();

        try {
            $writer->finish($run($writer));
        } catch (Throwable $e) {
            LoggerManager::getLogger()->fatal($e);
            $writer->fail($e);
        }

        return $res;
    }

    /**
     * releases the PHP session lock, so other requests of the user are not blocked while the agents run for minutes; the session stays readable, e.g. the active change request
     * @return void
     */
    protected function releaseSessionLock(): void
    {
        if (session_status() === PHP_SESSION_ACTIVE) {
            session_write_close();
        }
    }

    /**
     * ensures the current user has the given permission for the assistant sessions
     * @param string $action ACL action, e.g. edit, list or view
     * @return void
     * @throws ForbiddenException
     */
    private function checkModuleAccess(string $action): void
    {
        if (!SpiceACL::getInstance()->checkAccess(self::SESSION_MODULE, $action, true)) {
            throw new ForbiddenException("You have no $action permission for the AI assistant sessions.");
        }
    }

    /**
     * ensures the current user may view the record the assistant is opened on, if one is passed
     * @param string $module
     * @param string $id
     * @return void
     * @throws BadRequestException if only one of module and id is passed
     * @throws ForbiddenException if the record does not exist or the user may not view it
     */
    private function checkContextAccess(string $module, string $id): void
    {
        if ($module === '' && $id === '') return;
        if ($module === '' || $id === '') {
            throw new BadRequestException('contextBeanModule and contextBeanId are only accepted together.');
        }

        $bean = BeanFactory::getBean($module, $id);
        if (!$bean || !$bean->ACLAccess('view')) {
            throw new ForbiddenException("You may not view the record $module/$id the assistant is opened on.");
        }
    }

    /**
     * ensures the session belongs to the current user
     * @param GenerativeAIAssistantSession $session
     * @return void
     * @throws ForbiddenException
     */
    private function checkOwnership(GenerativeAIAssistantSession $session): void
    {
        if ($session->assigned_user_id !== AuthenticationController::getInstance()->getCurrentUser()->id) {
            throw new ForbiddenException('The assistant session belongs to another user.');
        }
    }
}
