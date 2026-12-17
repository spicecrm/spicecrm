<?php
/***** SPICE-HEADER-SPACEHOLDER *****/

namespace SpiceCRM\includes\GenerativeAI\agents;

use SpiceCRM\includes\GenerativeAI\agents\interfaces\AIMetaToolHandler;
use SpiceCRM\includes\GenerativeAI\agents\interfaces\AIProgressListener;
use Psr\Http\Message\ServerRequestInterface as Request;
use SpiceCRM\modules\GenerativeAIAssistantSessions\GenerativeAIAssistantSession;
use SpiceCRM\includes\authentication\AuthenticationController;
use SpiceCRM\includes\Logger\LoggerManager;
use SpiceCRM\includes\SpiceBeans\BeanFactory;
use SpiceCRM\includes\SpiceBeans\SpiceBean;
use SpiceCRM\includes\ErrorHandlers\Exception;
use SpiceCRM\includes\SpiceLanguages\SpiceLanguageManager;
use SpiceCRM\includes\SugarObjects\LanguageManager;
use SpiceCRM\includes\utils\SpiceUtils;

/**
 * runs the agent of an assistant session: starts or resumes the entry agent, delegates to its subagents and skills and collects their planned changes into the session plan
 */
class AIOrchestrator implements AIMetaToolHandler, AIProgressListener
{

    /**
     * label of the assistant message after the user stopped the agents
     */
    private const STOPPED_LABEL = 'LBL_AI_ASSISTANT_STOPPED';

    /**
     * the entry agent prompt of the session
     */
    private array $mainPrompt;

    /**
     * the runner of the entry agent
     */
    private AIAgentRunner $mainRunner;

    /**
     * true if write calls are recorded into a plan for approval instead of executed
     */
    private bool $planMode;

    /**
     * the persisted state: main runner, paused subagent runners and sent attachment ids
     */
    private array $state;

    /**
     * the session plan: planned changes grouped by agent
     */
    private array $plan;

    /**
     * name of the agent whose question the run waits for
     */
    private ?string $questionAgent = null;

    /**
     * the meta tools of the session by class name, null for a class that could not be loaded
     * @var array<string, AIMetaTool|null>
     */
    private array $metaTools = [];

    /**
     * the meta tools each prompt of the session declares, by prompt id and tool name
     * @var array<string, array<string, AIMetaTool>>
     */
    private array $promptMetaTools = [];

    /**
     * the stored token usage of the session when the request started
     * @var array{input: int, output: int, cacheRead: int, conversation: int}
     */
    private array $sessionUsage;

    /**
     * the audit log of this request, shared by all agents
     */
    private AIToolLog $toolLog;

    /**
     * id of the assistant chat message of the current turn
     */
    private string $turnId = '';

    /**
     * the steps reported in this request, stored with the answer in the conversation
     */
    private array $steps = [];

    /**
     * linked child prompts per parent prompt id
     * @var array<string, array[]>
     */
    private array $children = [];

    /**
     * @param GenerativeAIAssistantSession $session
     * @param Request $request the request the agents run in
     * @param AIProgressListener|null $progress receives the steps of the run, e.g. to stream them to the client
     * @throws \Exception
     */
    public function __construct(private readonly GenerativeAIAssistantSession $session, private readonly Request $request, private readonly ?AIProgressListener $progress = null)
    {
        $this->toolLog = new AIToolLog(fn() => $this->onUsage($this->getUsage()));
        $this->sessionUsage = $this->getSessionUsage();
        $this->mainPrompt = AIPromptRepository::get($session->prompt_id);
        $this->planMode = !empty($this->mainPrompt['requires_approval']);
        $this->state = json_decode((string)$session->agent_state, true) ?: [];
        $this->plan = json_decode((string)$session->plan, true) ?: ['sections' => []];

        # the agents write in the language of the session, set from the user when it was created or by a meta tool
        if (!empty($session->language)) AILabels::setRequestLanguage((string)$session->language);
        $this->loadMetaTools($this->mainPrompt);
        $this->mainRunner = $this->createRunner($this->mainPrompt);

        if (!empty($this->state['main'])) {
            $this->mainRunner->restoreState($this->state['main']);
        }
    }

    /**
     * handles a user message: an answer to a pending question, feedback to a pending plan or a new request; a turn the user stopped is not saved, the stop request records it
     * @param string $messageId id of the assistant chat message the response belongs to
     * @param string $message
     * @return array{message: string, questions: array, status: string, needsConfirmation: bool, actions: array, agentName: ?string, changeRequest: ?string, usage?: array, labelKey?: string}
     * @throws Exception
     */
    public function handleMessage(string $messageId, string $message): array
    {
        AIRunControl::watch($messageId);

        try {
            return $this->runTurn($messageId, $message);
        } catch (AIRunStoppedException) {
            return $this->stopTurn();
        } finally {
            AIRunControl::unwatch();
        }
    }

    /**
     * runs the agents for a user message and stores the outcome
     * @param string $messageId
     * @param string $message
     * @return array
     * @throws Exception|AIRunStoppedException
     */
    private function runTurn(string $messageId, string $message): array
    {
        $this->appendUserMessage($message);
        $this->turnId = $messageId;
        $this->mainRunner->setTurnId($messageId);

        if ($this->session->status === GenerativeAIAssistantSession::STATUS_AWAITING_INPUT) {
            $this->mainRunner->resume($message);
        } else {
            $isPlanFeedback = $this->session->status === GenerativeAIAssistantSession::STATUS_AWAITING_APPROVAL && $this->hasPlannedCalls();
            if (!$isPlanFeedback) {
                $this->plan = ['sections' => []];
                unset($this->state['finished']);
            }

            $text = $isPlanFeedback ? "The user's reply to the proposed plan, which is not executed yet:\n$message" : $message;
            $attachmentBlocks = $this->getNewAttachmentBlocks($this->mainPrompt);

            # providers reject an empty text block: an agent started without a message works from its prompt, the files and the record it is opened on
            if ($text === '' && empty($attachmentBlocks)) $text = 'Start your task.';
            $textBlocks = $text === '' ? [] : [['type' => 'text', 'text' => $text]];

            $this->mainRunner->start(array_merge($textBlocks, $attachmentBlocks));
        }

        $this->plan['messageId'] = $messageId;
        $this->collectSection('main', $this->mainPrompt, $this->mainRunner, false);
        $this->updateStatus();
        $this->addTurnUsage();

        $response = $this->buildResponse();
        $this->appendAssistantMessage($messageId, $response);

        # a stop that came in while the last model turn ran still discards the turn
        AIRunControl::throwIfStopRequested();
        $this->save();

        return $response;
    }

    /**
     * the response of a turn the user stopped; nothing of the turn is saved, the run state, the status and the plan stay as before
     * @return array
     * @throws Exception|\Exception
     */
    private function stopTurn(): array
    {
        return [
            'message' => '',
            'labelKey' => self::STOPPED_LABEL,
            'questions' => [],
            'status' => $this->session->status,
            'needsConfirmation' => false,
            'actions' => [],
            'agentName' => null,
        ] + $this->describeMetaToolResponse();
    }

    /**
     * stops the agents working on a turn and records the turn in the conversation: the user message and a stopped note
     * @param string $messageId id of the assistant message of the stopped turn
     * @param string $message the user message of the stopped turn
     * @return void
     * @throws Exception|\Exception
     */
    public function stopTurnOf(string $messageId, string $message): void
    {
        AIRunControl::requestStop($messageId);

        $this->appendUserMessage($message);
        $this->appendConversationMessage(['id' => $messageId, 'role' => 'assistant', 'text' => '', 'labelKey' => self::STOPPED_LABEL]);
        $this->session->save();
    }

    /**
     * executes the selected planned changes, or discards the plan when no change is selected, and reports the results to the agent; after a failure the changes not applied stay pending for a retry
     * @param string[] $actionIds
     * @return array{results: array[], actions: array[]} the execution result per planned change and the changes still pending
     * @throws Exception
     */
    public function executePlan(array $actionIds): array
    {
        if (empty($actionIds)) {
            $this->mainRunner->addNote('The user discarded the proposed plan, nothing was executed.');
            $results = [];
            $this->appendConversationMessage(['id' => SpiceUtils::createGuid(), 'role' => 'assistant', 'text' => '', 'labelKey' => 'LBL_AI_ASSISTANT_CANCELLED']);
            $this->plan = ['sections' => []];
        } else {
            $executor = new AIPlanExecutor($this->request, $this, $this->getSessionMetaTools());
            $results = $executor->execute($this->plan, $actionIds);
            $this->updateConversationMessage((string)($this->plan['messageId'] ?? ''), ['results' => $results]);
            $this->keepPendingCalls($executor->getPendingIds());
            $this->mainRunner->addNote((
                $executor->hasFailed() ?
                    'The execution of the plan failed, the changes not applied stay in the plan for a retry. '
                    : '') . 'Result of the executed plan: ' . json_encode($results)
            );
        }

        if ($this->hasPlannedCalls()) {
            $this->session->status = GenerativeAIAssistantSession::STATUS_AWAITING_APPROVAL;
        } else {
            $this->session->status = GenerativeAIAssistantSession::STATUS_DONE;
            unset($this->state['finished']);
        }
        $this->save();

        return ['results' => $results, 'actions' => $this->getPlanActions()];
    }

    /**
     * keeps only the given planned changes in the plan, e.g. the ones not applied by a failed execution
     * @param string[] $callIds
     * @return void
     */
    private function keepPendingCalls(array $callIds): void
    {
        foreach ($this->plan['sections'] as &$section) {
            $section['calls'] = array_values(array_filter($section['calls'], fn(array $call): bool => in_array($call['id'], $callIds, true)));
        }
        unset($section);

        $this->plan['sections'] = array_values(array_filter($this->plan['sections'], fn(array $section): bool => !empty($section['calls'])));
    }

    /**
     * the planned changes of the session as actions for the client
     * @return array[]
     */
    public function getPlanActions(): array
    {
        $actions = [];

        foreach ($this->plan['sections'] as $section) {
            foreach ($section['calls'] as $call) {
                $actions[] = $this->toAction($section, $call);
            }
        }

        return $actions;
    }

    /**
     * {@inheritDoc}
     */
    public function onUsage(array $usage): void
    {
        $this->progress?->onUsage($usage);
    }

    /**
     * {@inheritDoc}
     */
    public function onStep(string $agent, string $kind, string $text, bool $isError = false): void
    {
        # the steps are shown under the readable name of the agent
        $agentLabel = AILabels::translateName('LBL_AI_AGENT_NAME_', $agent);
        $this->steps[] = ['agent' => $agentLabel, 'kind' => $kind, 'text' => $text, 'isError' => $isError];
        $this->progress?->onStep($agentLabel, $kind, $text, $isError);
    }

    /**
     * {@inheritDoc}
     */
    public function getMetaToolDefinitions(array $prompt): array
    {
        $definitions = array_map(fn(AIMetaTool $metaTool): AIToolDefinition => $metaTool->getDefinition(), array_values($this->promptMetaTools[$prompt['id']] ?? []));

        $subagents = $this->getChildrenOfType($prompt['id'], AIPromptRepository::TYPE_SUBAGENT);
        if (!empty($subagents)) {
            $definitions[] = new AIToolDefinition(self::RUN_AGENT_TOOL, 'delegates a task to a specialist agent and returns its result and the changes it planned. Brief it with everything it needs: the user request, decisions already made and results of earlier specialists.', [
                'type' => 'object',
                'properties' => [
                    'agent' => ['type' => 'string', 'enum' => array_column($subagents, 'name'), 'description' => 'name of the specialist'],
                    'brief' => ['type' => 'string', 'description' => 'the complete task description for the specialist'],
                ],
                'required' => ['agent', 'brief'],
            ]);
        }

        $skills = $this->getChildrenOfType($prompt['id'], AIPromptRepository::TYPE_SKILL);
        if (!empty($skills)) {
            $definitions[] = new AIToolDefinition(self::LOAD_SKILL_TOOL, 'loads the instructions of a skill into your context, load a skill before working on a task it covers', [
                'type' => 'object',
                'properties' => ['skill' => ['type' => 'string', 'enum' => array_column($skills, 'name')]],
                'required' => ['skill'],
            ]);
        }

        return $definitions;
    }

    /**
     * {@inheritDoc}
     */
    public function handlesMetaTool(string $toolName): bool
    {
        if (in_array($toolName, [self::RUN_AGENT_TOOL, self::LOAD_SKILL_TOOL], true)) return true;

        foreach ($this->promptMetaTools as $metaTools) {
            if (isset($metaTools[$toolName])) return true;
        }

        return false;
    }

    /**
     * {@inheritDoc}
     */
    public function handleMetaTool(AIAgentRunner $runner, AIToolCall $call): array
    {
        return match ($call->name) {
            self::RUN_AGENT_TOOL => $this->runSubagent($runner, $call),
            self::LOAD_SKILL_TOOL => $this->loadSkill($runner, $call),
            default => $this->runMetaTool($runner, $call),
        };
    }

    /**
     * runs a meta tool, refused if the prompt of the calling agent does not declare it
     * @param AIAgentRunner $runner
     * @param AIToolCall $call
     * @return array{content: string, isError: bool, paused: bool, questions: array}
     * @throws \Exception
     */
    private function runMetaTool(AIAgentRunner $runner, AIToolCall $call): array
    {
        $metaTool = $this->promptMetaTools[$runner->getPrompt()['id']][$call->name] ?? null;
        if (!$metaTool) {
            return $this->outcome("The tool {$call->name} is not available", true);
        }

        $result = $metaTool->handle($runner->getPrompt(), $call);

        return $this->outcome($result['content'], $result['isError']);
    }

    /**
     * {@inheritDoc}
     */
    public function describeMetaToolStep(AIAgentRunner $runner, AIToolCall $call, array $outcome): ?string
    {
        $metaTool = $this->promptMetaTools[$runner->getPrompt()['id']][$call->name] ?? null;

        return $metaTool?->describeStep($call, $outcome);
    }

    /**
     * loads the meta tools a prompt and its linked subagents declare, each class once for the whole session
     * @param array $prompt
     * @return void
     * @throws \Exception
     */
    private function loadMetaTools(array $prompt): void
    {
        if (isset($this->promptMetaTools[$prompt['id']])) return;

        $this->promptMetaTools[$prompt['id']] = [];
        foreach (AIPromptRepository::getMetaToolClasses($prompt['id']) as $className) {
            $metaTool = $this->getMetaTool($className);
            $name = $metaTool?->getName();
            if ($name !== null) $this->promptMetaTools[$prompt['id']][$name] ??= $metaTool;
        }

        foreach ($this->getChildrenOfType($prompt['id'], AIPromptRepository::TYPE_SUBAGENT) as $subagent) {
            $this->loadMetaTools($subagent);
        }
    }

    /**
     * returns the meta tool of a class, created once per session with its part of the session state; null and logged if the class does not exist or does not extend AIMetaTool
     * @param string $className
     * @return AIMetaTool|null
     */
    private function getMetaTool(string $className): ?AIMetaTool
    {
        if (array_key_exists($className, $this->metaTools)) return $this->metaTools[$className];

        if (!class_exists($className) || !is_subclass_of($className, AIMetaTool::class)) {
            LoggerManager::getLogger()->fatal("AI meta tool $className does not exist or does not extend " . AIMetaTool::class);
            return $this->metaTools[$className] = null;
        }

        $this->state['metaTools'][$className] ??= [];

        return $this->metaTools[$className] = new $className($this->state['metaTools'][$className], $this->session);
    }

    /**
     * returns the meta tools of the session in loading order
     * @return AIMetaTool[]
     */
    private function getSessionMetaTools(): array
    {
        return array_values(array_filter($this->metaTools));
    }

    /**
     * {@inheritDoc}
     */
    public function resumeMetaTool(AIAgentRunner $runner, AIToolCall $call, string $answer): array
    {
        $name = (string)($call->arguments['agent'] ?? '');
        $subagent = $this->findChild($runner->getPrompt()['id'], AIPromptRepository::TYPE_SUBAGENT, $name);

        if (!$subagent || empty($this->state['subagents'][$name])) {
            return $this->outcome("The specialist '$name' is not waiting for an answer.", true);
        }

        $subagentRunner = $this->createRunner($subagent);
        $subagentRunner->restoreState($this->state['subagents'][$name]);
        $subagentRunner->resume($answer);

        return $this->finishSubagentRun($subagent, $subagentRunner);
    }

    /**
     * starts a subagent with the brief of the calling agent
     * @param AIAgentRunner $runner
     * @param AIToolCall $call
     * @return array{content: string, isError: bool, paused: bool, questions: array}
     * @throws Exception
     */
    private function runSubagent(AIAgentRunner $runner, AIToolCall $call): array
    {
        $name = (string)($call->arguments['agent'] ?? '');
        $subagent = $this->findChild($runner->getPrompt()['id'], AIPromptRepository::TYPE_SUBAGENT, $name);

        if (!$subagent) {
            return $this->outcome("Unknown specialist: $name", true);
        }

        $this->onStep($subagent['name'], self::KIND_AGENT, $this->translateLabel('LBL_AI_AGENT_' . strtoupper(preg_replace('/[^A-Za-z0-9]+/', '_', $subagent['name'])), (string)($subagent['description'] ?? $subagent['name'])));
        $subagentRunner = $this->createRunner($subagent);
        $brief = (string)($call->arguments['brief'] ?? '');

        # while its plan is pending a specialist continues its own work, so a change request only changes what it asks for
        if (!empty($this->state['finished'][$subagent['name']])) {
            $subagentRunner->restoreState($this->state['finished'][$subagent['name']]);
            $subagentRunner->start([['type' => 'text', 'text' => "Change request for your pending plan: $brief\nChange only what is asked: call the affected tools again for the same rows (same ids) - this replaces the planned change - or remove a change with remove_planned_change. Keep everything else. Then answer with what you changed."]]);
        } else {
            $subagentRunner->start(array_merge([['type' => 'text', 'text' => $brief]], $this->getAttachmentBlocks($subagent)));
        }

        return $this->finishSubagentRun($subagent, $subagentRunner);
    }

    /**
     * stores a paused subagent or moves the changes it planned into the plan, and returns its outcome to the calling agent
     * @param array $subagent
     * @param AIAgentRunner $subagentRunner
     * @return array{content: string, isError: bool, paused: bool, questions: array}
     */
    private function finishSubagentRun(array $subagent, AIAgentRunner $subagentRunner): array
    {
        if ($subagentRunner->getStatus() === AIAgentRunner::STATUS_AWAITING_INPUT) {
            $this->state['subagents'][$subagent['name']] = $subagentRunner->toState();
            $this->questionAgent = $subagent['name'];

            return ['content' => '', 'isError' => false, 'paused' => true, 'questions' => $subagentRunner->getQuestions()];
        }

        unset($this->state['subagents'][$subagent['name']]);
        $this->state['finished'][$subagent['name']] = $subagentRunner->toState();
        $this->onStep($subagent['name'], self::KIND_AGENT, $this->translateLabel('LBL_COMPLETED', 'finished'), $subagentRunner->getStatus() === AIAgentRunner::STATUS_FAILED);
        $planned = array_map(fn(array $plannedCall): array => ['description' => $plannedCall['description'], 'generatedIds' => $plannedCall['generatedIds']], $subagentRunner->getPlannedCalls());
        $this->collectSection($subagent['name'], $subagent, $subagentRunner, true);

        return $this->outcome(json_encode(['result' => $subagentRunner->getText(), 'plannedChanges' => $planned]), $subagentRunner->getStatus() === AIAgentRunner::STATUS_FAILED);
    }

    /**
     * returns the instructions of a skill linked to the calling agent
     * @param AIAgentRunner $runner
     * @param AIToolCall $call
     * @return array{content: string, isError: bool, paused: bool, questions: array}
     */
    private function loadSkill(AIAgentRunner $runner, AIToolCall $call): array
    {
        $name = (string)($call->arguments['skill'] ?? '');
        $skill = $this->findChild($runner->getPrompt()['id'], AIPromptRepository::TYPE_SKILL, $name);

        return $skill ? $this->outcome($skill['prompt_text']) : $this->outcome("Unknown skill: $name", true);
    }

    /**
     * appends the user message to the conversation and closes the questions of earlier messages
     * @param string $message
     * @return void
     */
    private function appendUserMessage(string $message): void
    {
        $conversation = array_map(fn(array $chatMessage): array => !empty($chatMessage['questions']) ? ['questionsAnswered' => true] + $chatMessage : $chatMessage, $this->getConversation());
        $this->session->conversation = json_encode($conversation);

        $userMessage = ['id' => SpiceUtils::createGuid(), 'role' => 'user', 'text' => $message];
        if ($message === '') $userMessage['labelKey'] = 'LBL_AI_ASSISTANT_FILES_ATTACHED';

        $this->appendConversationMessage($userMessage);
    }

    /**
     * appends the answer, questions and record links of the agent and the answer properties of the meta tools to the conversation, the plan itself stays in the session plan
     * @param string $messageId
     * @param array $response
     * @return void
     * @throws \Exception
     */
    private function appendAssistantMessage(string $messageId, array $response): void
    {
        $this->appendConversationMessage($this->describeMetaToolMessage() + array_filter([
            'id' => $messageId,
            'role' => 'assistant',
            'text' => $response['message'],
            'agentName' => $response['agentName'],
            'questions' => $response['questions'] ?: null,
            'steps' => $this->steps ?: null,
            'usage' => $response['usage']['turn'],
        ], fn($value): bool => $value !== null));
    }

    /**
     * appends a message with the current time to the conversation stored on the session
     * @param array $chatMessage
     * @return void
     */
    private function appendConversationMessage(array $chatMessage): void
    {
        $conversation = $this->getConversation();
        $conversation[] = $chatMessage + ['time' => gmdate('Y-m-d\TH:i:s\Z')];
        $this->session->conversation = json_encode($conversation);
    }

    /**
     * merges properties into a message of the conversation
     * @param string $messageId
     * @param array $properties
     * @return void
     */
    private function updateConversationMessage(string $messageId, array $properties): void
    {
        $conversation = array_map(fn(array $chatMessage): array => $chatMessage['id'] === $messageId ? $properties + $chatMessage : $chatMessage, $this->getConversation());
        $this->session->conversation = json_encode($conversation);
    }

    /**
     * the conversation stored on the session
     * @return array[]
     */
    private function getConversation(): array
    {
        $conversation = json_decode(html_entity_decode((string)$this->session->conversation), true);

        # conversations stored by the former client side persisting are JSON encoded twice
        if (is_string($conversation)) {
            $conversation = json_decode($conversation, true);
        }

        return is_array($conversation) ? $conversation : [];
    }

    /**
     * moves the changes a runner planned into the plan section of the agent, a subagent section replaces the one of an earlier run
     * @param string $sectionName
     * @param array $prompt
     * @param AIAgentRunner $runner
     * @param bool $replace
     * @return void
     */
    private function collectSection(string $sectionName, array $prompt, AIAgentRunner $runner, bool $replace): void
    {
        $calls = $runner->getPlannedCalls();
        $runner->clearPlannedCalls();

        $position = array_search($sectionName, array_column($this->plan['sections'], 'agent'), true);
        $existing = $position === false ? null : $this->plan['sections'][$position];

        if (!$replace && $existing) {
            $calls = array_merge($existing['calls'], $calls);
        }

        $section = ['agent' => $sectionName, 'label' => $prompt['name'], 'summary' => $runner->getText(), 'calls' => $calls];

        # a replaced section keeps its position, so the execution order stays the order the specialists ran in
        if ($position !== false) {
            empty($calls) ? array_splice($this->plan['sections'], $position, 1) : $this->plan['sections'][$position] = $section;
        } elseif (!empty($calls)) {
            $this->plan['sections'][] = $section;
        }
    }

    /**
     * sets the session status from the state of the entry agent and the plan
     * @return void
     */
    private function updateStatus(): void
    {
        $this->session->status = match (true) {
            $this->mainRunner->getStatus() === AIAgentRunner::STATUS_AWAITING_INPUT => GenerativeAIAssistantSession::STATUS_AWAITING_INPUT,
            $this->mainRunner->getStatus() === AIAgentRunner::STATUS_FAILED => GenerativeAIAssistantSession::STATUS_FAILED,
            $this->hasPlannedCalls() => GenerativeAIAssistantSession::STATUS_AWAITING_APPROVAL,
            default => GenerativeAIAssistantSession::STATUS_IDLE,
        };
    }

    /**
     * true if the plan contains at least one planned change
     * @return bool
     */
    private function hasPlannedCalls(): bool
    {
        foreach ($this->plan['sections'] as $section) {
            if (!empty($section['calls'])) return true;
        }

        return false;
    }

    /**
     * persists the run state, the plan and the tool log on the session
     * @return void
     */
    private function save(): void
    {
        $this->appendToolLog($this->toolLog->getEntries());
        $this->state['main'] = $this->mainRunner->toState();
        $this->session->agent_state = json_encode($this->state);
        $this->session->plan = json_encode($this->plan);
        $this->session->save();
    }

    /**
     * appends tool calls to the tool log of the session, keeping only the latest entries
     * @param array $entries
     * @return void
     */
    private function appendToolLog(array $entries): void
    {
        if (empty($entries)) return;

        $log = array_merge(json_decode((string)$this->session->tool_log, true) ?: [], $entries);
        # keeps the latest 200 entries
        $this->session->tool_log = json_encode(array_slice($log, -200));
    }

    /**
     * builds the response of a handled message for the client, including the active change request that will capture the changes
     * @return array{message: string, questions: array, status: string, needsConfirmation: bool, actions: array, agentName: ?string, changeRequest: ?string, usage: array{turn: array, session: array}}
     */
    private function buildResponse(): array
    {
        $isAwaitingInput = $this->session->status === GenerativeAIAssistantSession::STATUS_AWAITING_INPUT;
        $actions = $this->session->status === GenerativeAIAssistantSession::STATUS_AWAITING_APPROVAL ? $this->getPlanActions() : [];

        $questions = $isAwaitingInput ? $this->mainRunner->getQuestions() : [];

        return [
            'message' => $isAwaitingInput ? implode("\n", array_column($questions, 'question')) : $this->mainRunner->getText(),
            'questions' => $questions,
            'status' => $this->session->status,
            'needsConfirmation' => !empty($actions),
            'actions' => $actions,
            'agentName' => $isAwaitingInput ? $this->questionAgent : null,
            'usage' => $this->getUsage(),
        ] + $this->describeMetaToolMessage() + $this->describeMetaToolResponse();
    }

    /**
     * collects the additional properties of the answer of this turn from the meta tools of the session, e.g. the charts it shows
     * @return array<string, mixed>
     * @throws \Exception
     */
    private function describeMetaToolMessage(): array
    {
        $properties = [];

        foreach ($this->getSessionMetaTools() as $metaTool) {
            $properties += $metaTool->describeMessage($this->mainPrompt);
        }

        return $properties;
    }

    /**
     * collects the additional response properties of the meta tools of the session, e.g. the active change request
     * @return array<string, mixed>
     * @throws \Exception
     */
    private function describeMetaToolResponse(): array
    {
        $properties = [];

        foreach ($this->getSessionMetaTools() as $metaTool) {
            $properties += $metaTool->describeResponse($this->mainPrompt);
        }

        return $properties;
    }

    /**
     * stores the usage of the session including this turn
     * @return void
     */
    private function addTurnUsage(): void
    {
        $this->session->token_usage = json_encode($this->getUsage()['session']);
    }

    /**
     * returns the token usage of all model calls of this turn, and the usage of the session including this turn with the current size of the conversation of the entry agent
     * @return array{turn: array{input: int, output: int, cacheRead: int}, session: array{input: int, output: int, cacheRead: int, conversation: int}}
     */
    private function getUsage(): array
    {
        $turn = $this->toolLog->getUsage();
        $conversation = $this->toolLog->getConversationTokens($this->mainPrompt['name']) ?: $this->sessionUsage['conversation'];

        return [
            'turn' => $turn->toArray(),
            'session' => AITokenUsage::fromArray($this->sessionUsage)->add($turn)->toArray() + ['conversation' => $conversation],
        ];
    }

    /**
     * returns the stored token usage of the session: input, output and cached input tokens of all turns, and the size of the conversation
     * @return array{input: int, output: int, cacheRead: int, conversation: int}
     */
    private function getSessionUsage(): array
    {
        $usage = json_decode((string)$this->session->token_usage, true) ?: [];

        return AITokenUsage::fromArray($usage)->toArray() + ['conversation' => (int)($usage['conversation'] ?? 0)];
    }

    /**
     * converts a planned change into an action for the client, a bean save additionally carries module, record id and fields
     * @param array $section
     * @param array $call
     * @return array
     */
    private function toAction(array $section, array $call): array
    {
        $action = [
            'id' => $call['id'],
            'kind' => 'toolCall',
            'isChanged' => $this->isRevision() && ($call['turn'] ?? null) === ($this->plan['messageId'] ?? null),
            'agentName' => $section['agent'],
            'agentLabel' => $section['label'],
            'description' => $call['description'],
            'tool' => $call['tool'],
            'method' => $call['method'],
            'route' => $call['route'],
            'arguments' => $call['arguments'],
        ];

        if ($call['method'] === 'post' && $call['route'] === '/module/{beanName}/{beanId}') {
            $action['module'] = $call['arguments']['beanName'] ?? null;
            $action['recordId'] = $call['arguments']['beanId'] ?? null;
            $action['operation'] = isset($call['generatedIds']['beanId']) ? 'create' : 'update';
            $action['fields'] = $call['arguments']['beanData'] ?? [];
        }

        return $action;
    }

    /**
     * true if the plan contains changes of an earlier turn, i.e. the latest turn revised a plan
     * @return bool
     */
    private function isRevision(): bool
    {
        foreach ($this->plan['sections'] as $section) {
            foreach ($section['calls'] as $call) {
                if (($call['turn'] ?? null) !== ($this->plan['messageId'] ?? null)) return true;
            }
        }

        return false;
    }

    /**
     * creates the runner of an agent prompt with its toolbox and runtime context
     * @param array $prompt
     * @return AIAgentRunner
     * @throws \Exception
     */
    private function createRunner(array $prompt): AIAgentRunner
    {
        $toolbox = new AIToolbox(AIPromptRepository::getToolScopes($prompt), $this->request, $prompt);
        $toolbox->setMetaTools($this->getSessionMetaTools());

        $runner = new AIAgentRunner($prompt, $toolbox, $this, $this->planMode, $this->buildContext($prompt), $this->toolLog, $this);
        $runner->setTurnId($this->turnId);

        return $runner;
    }

    /**
     * builds the runtime instructions of an agent: user, language of the session, date, session record, the record the assistant was opened on, the texts of the input methods of the agent, the lines of the meta tools, plan mode rules and the available specialists and skills
     * @param array $prompt
     * @return string
     * @throws \Exception
     */
    private function buildContext(array $prompt): string
    {
        $user = AuthenticationController::getInstance()->getCurrentUser();
        # a session created before sessions had a language falls back to the language of the user
        $language = $this->session->language ?: AILabels::getUserLanguage();

        $lines = [
            '## Runtime context',
            "Current user: {$user->full_name} (id {$user->id}). The user's language is $language: write every text the user reads in this language - answers, questions, progress messages, names, labels and titles - even when your brief, the user's message or a tool result is in another language. Everything you write, the short notes between your tool calls included, is shown to the user as progress, so never write it in another language. Today is " . gmdate('Y-m-d') . ' (UTC).',
            "This conversation is stored in the record GenerativeAIAssistantSessions/{$this->session->id}; files the user uploaded are attachments of that record.",
            'You act with the permissions of the current user: a tool result starting with "Permission denied" means the user lacks that permission - do not retry it, tell the user which permission is missing.' . ($user->is_admin ? '' : ' The user is no administrator: configuration tools are only available as far as the Administration ACL actions of the user allow - tell the user when a request needs rights the user does not have.'),
            'Refer to existing CRM records as markdown links [label](record:<Module>/<id>), e.g. [Acme Ltd](record:Accounts/<id>): the module name in plural and the id taken from a tool result - never invent an id. Never link configuration rows (fieldsets, componentsets, dictionary or other sys* table rows), describe those instead.',
            'Ids of new records are GUIDs: get them with new_ids (or pass ' . AIToolbox::NEW_ID . ' as the id in the path of a simple record save, the generated id is returned) and use the same id everywhere the record is referenced.',
        ];

        $contextBean = $this->getContextBean();
        if ($contextBean) $lines[] = $this->describeRecordContext($contextBean);

        # the input methods of the agent add what it needs to know beforehand, e.g. the formats of the stylesheet of the record
        foreach (AIPromptRepository::getInputMethodTexts($prompt['id'], $contextBean) as $text) $lines[] = $text;

        foreach ($this->getSessionMetaTools() as $metaTool) {
            $line = $metaTool->describeContext();
            if ($line !== null) $lines[] = $line;
        }

        if ($this->planMode) {
            $lines[] = 'Changes are not executed immediately: every write tool call is recorded into a plan that the user reviews and approves afterwards. A recorded call returns status "planned". Plan all changes completely, then summarize the plan in your answer.';
        }

        foreach ([AIPromptRepository::TYPE_SUBAGENT => 'Specialists (run_agent)', AIPromptRepository::TYPE_SKILL => 'Skills (load_skill)'] as $type => $title) {
            $children = $this->getChildrenOfType($prompt['id'], $type);
            if (empty($children)) continue;

            $lines[] = "$title:";
            foreach ($children as $child) {
                $lines[] = "- {$child['name']}: " . ($child['description'] ?? '');
            }
        }

        return implode("\n", $lines);
    }

    /**
     * the translation of a label in the language of the user, the fallback when the label has none
     * @param string $label
     * @param string $fallback
     * @return string
     */
    private function translateLabel(string $label, string $fallback): string
    {
        return AILabels::translate($label, $fallback);
    }


    /**
     * the record the assistant was opened on, null if it has none or the user may no longer view it
     * @return SpiceBean|null
     */
    private function getContextBean(): ?SpiceBean
    {
        $module = (string)$this->session->context_bean_module;
        $id = (string)$this->session->context_bean_id;
        if ($module === '' || $id === '') return null;

        $bean = BeanFactory::getBean($module, $id);

        return $bean && $bean->ACLAccess('view') ? $bean : null;
    }

    /**
     * tells the agents which record the assistant was opened on
     * @param SpiceBean $bean
     * @return string
     */
    private function describeRecordContext(SpiceBean $bean): string
    {
        return "The user opened the assistant on the record {$bean->_module}/{$bean->id} \"" . trim((string)$bean->get_summary_text()) . "\": requests that refer to \"this\" record, company, contact or the like mean this record. Use it as the source of the conversation, e.g. link a new call, task or note the user asks for to it (parent or the matching relate field).";
    }

    /**
     * returns the session attachments not sent to the entry agent yet as file blocks with a manifest, and marks them as sent
     * @param array $prompt the prompt row of the entry agent
     * @return array
     */
    private function getNewAttachmentBlocks(array $prompt): array
    {
        $sentIds = $this->state['sentAttachmentIds'] ?? [];
        $attachments = array_filter($this->session->getAttachments(), fn(array $attachment): bool => !in_array($attachment['id'], $sentIds, true));
        $this->state['sentAttachmentIds'] = array_merge($sentIds, array_column($attachments, 'id'));

        return $this->toAttachmentBlocks($attachments, $prompt);
    }

    /**
     * returns all session attachments as file blocks with a manifest
     * @param array $prompt the prompt row of the agent that gets them
     * @return array
     */
    private function getAttachmentBlocks(array $prompt): array
    {
        return $this->toAttachmentBlocks($this->session->getAttachments(), $prompt);
    }

    /**
     * converts attachments into file blocks followed by a manifest of their ids and file names; with prompt_params.attachmentMimeTypes (mime type prefixes, e.g. ["image/"]) the agent gets only the matching files as content, every file stays in the manifest
     * @param array $attachments
     * @param array $prompt the prompt row of the agent that gets them
     * @return array
     */
    private function toAttachmentBlocks(array $attachments, array $prompt): array
    {
        $blocks = [];
        $manifest = [];
        $mimeTypes = json_decode((string)($prompt['prompt_params'] ?? ''), true)['attachmentMimeTypes'] ?? null;

        foreach ($attachments as $attachment) {
            if (empty($attachment['filemd5']) || empty($attachment['file_mime_type'])) continue;

            $manifest[] = ['id' => $attachment['id'], 'filename' => $attachment['filename'] ?? null];
            if (is_array($mimeTypes) && !array_filter($mimeTypes, fn(string $prefix): bool => str_starts_with($attachment['file_mime_type'], $prefix))) continue;

            $blocks[] = ['type' => 'file', 'md5' => $attachment['filemd5'], 'mime' => $attachment['file_mime_type'], 'filename' => $attachment['filename'] ?? null];
        }

        if (!empty($manifest)) {
            # the record holding the files lets the agent copy them onto other records, e.g. with attach_files_to_record
            $blocks[] = ['type' => 'text', 'text' => "Uploaded files, attached to the record {$this->session->_module}/{$this->session->id} "
                . '(attachment id and file name): ' . json_encode($manifest)];
        }

        return $blocks;
    }

    /**
     * returns the linked child prompts of a parent prompt with the given type
     * @param string $parentId
     * @param string $type
     * @return array[]
     */
    private function getChildrenOfType(string $parentId, string $type): array
    {
        $this->children[$parentId] ??= AIPromptRepository::getChildren($parentId);

        return array_values(array_filter($this->children[$parentId], fn(array $child): bool => $child['type'] === $type));
    }

    /**
     * finds a linked child prompt by type and name
     * @param string $parentId
     * @param string $type
     * @param string $name
     * @return array|null
     */
    private function findChild(string $parentId, string $type, string $name): ?array
    {
        foreach ($this->getChildrenOfType($parentId, $type) as $child) {
            if ($child['name'] === $name) return $child;
        }

        return null;
    }

    /**
     * builds a not paused meta tool outcome
     * @param string $content
     * @param bool $isError
     * @return array{content: string, isError: bool, paused: bool, questions: array}
     */
    private function outcome(string $content, bool $isError = false): array
    {
        return ['content' => $content, 'isError' => $isError, 'paused' => false, 'questions' => []];
    }
}
