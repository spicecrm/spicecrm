<?php
/***** SPICE-HEADER-SPACEHOLDER *****/

namespace SpiceCRM\includes\GenerativeAI\agents;

use SpiceCRM\includes\GenerativeAI\agents\interfaces\AIMetaToolHandler;
use SpiceCRM\includes\GenerativeAI\agents\interfaces\AIProgressListener;
use SpiceCRM\includes\GenerativeAI\GenerativeAIFactory;
use SpiceCRM\includes\GenerativeAI\handlers\GenerativeAIHandlerBase;
use SpiceCRM\includes\ErrorHandlers\Exception;
use SpiceCRM\includes\utils\SpiceUtils;

/**
 * runs the tool loop of one agent prompt: calls the model, executes or records its tool calls and pauses when the agent asks the user a question; the whole run state is serializable so a paused run can continue in a later request
 */
class AIAgentRunner
{
    /**
     * run status while the loop is running
     */
    public const STATUS_RUNNING = 'running';

    /**
     * run status when the agent waits for an answer of the user
     */
    public const STATUS_AWAITING_INPUT = 'awaiting_input';

    /**
     * run status when the agent finished its answer
     */
    public const STATUS_DONE = 'done';

    /**
     * run status when the loop was aborted
     */
    public const STATUS_FAILED = 'failed';

    /**
     * name of the meta tool an agent asks the user a question with
     */
    public const ASK_USER_TOOL = 'ask_user';

    /**
     * name of the meta tool an agent gets new record ids from
     */
    public const NEW_IDS_TOOL = 'new_ids';

    /**
     * maximum ids returned by one new_ids call
     */
    private const MAX_NEW_IDS = 50;

    /**
     * name of the tool an agent removes one of its planned changes with
     */
    public const REMOVE_PLANNED_CHANGE_TOOL = 'remove_planned_change';

    /**
     * maximum questions of one ask_user call
     */
    private const MAX_QUESTIONS = 4;

    /**
     * maximum options of one question
     */
    private const MAX_OPTIONS = 6;

    /**
     * maximum model turns of one run before it is aborted, an agent can lower it with prompt_params.maxIterations
     */
    private const MAX_ITERATIONS = 25;

    /**
     * the provider neutral conversation of this agent
     */
    private array $messages = [];

    /**
     * tool call blocks of the current model turn that are not executed yet, the first one is the paused call while awaiting input
     */
    private array $pendingCalls = [];

    /**
     * tool result blocks of the current model turn that are already computed
     */
    private array $pendingResults = [];

    /**
     * write calls recorded while planning
     */
    private array $plannedCalls = [];

    /**
     * text blocks added to the next user message, e.g. execution results of an approved plan
     */
    private array $notes = [];


    /**
     * current run status
     */
    private string $status = self::STATUS_RUNNING;

    /**
     * the questions the agent asked while awaiting input, each with question, header, options and multiSelect
     */
    private array $questions = [];

    /**
     * the final answer text of the agent
     */
    private string $text = '';

    /**
     * the AI handler the prompt runs on
     */
    private GenerativeAIHandlerBase $handler;

    /**
     * id of the chat message of the current turn, planned changes remember the turn they were planned or replaced in
     */
    private string $turnId = '';

    /**
     * the tool definitions offered to the model, built once per run
     * @var AIToolDefinition[]|null
     */
    private ?array $toolDefinitions = null;

    /**
     * the step the agent reported last, to report a repeated step once when the agent groups its steps
     * @var array{kind: string, text: string, isError: bool}|null
     */
    private ?array $lastStep = null;

    /**
     * @param array $prompt the agent prompt row, see AIPromptRepository::get()
     * @param AIToolbox $toolbox the CRM routes the agent may call
     * @param AIMetaToolHandler $metaToolHandler handles the meta tools other than ask_user
     * @param bool $planMode true to record write calls instead of executing them
     * @param string $context runtime instructions appended to the prompt text
     * @param AIToolLog $toolLog the audit log shared by all agents of the request
     * @param AIProgressListener|null $progress receives the steps of the run, e.g. to stream them to the client
     * @throws \Exception
     */
    public function __construct(
        private array $prompt,
        private AIToolbox $toolbox,
        private AIMetaToolHandler $metaToolHandler,
        private bool $planMode,
        private string $context,
        private AIToolLog $toolLog,
        private ?AIProgressListener $progress = null
    ) {
        $this->handler = GenerativeAIFactory::getInstance(AIPromptRepository::getHandlerId($prompt['id']));
    }

    /**
     * the prompt row of this agent
     * @return array
     */
    public function getPrompt(): array
    {
        return $this->prompt;
    }

    /**
     * the current run status
     * @return string
     */
    public function getStatus(): string
    {
        return $this->status;
    }

    /**
     * the questions the agent asked while awaiting input
     * @return array<array{question: string, header: string, options: array<array{label: string, description: string}>, multiSelect: bool}>
     */
    public function getQuestions(): array
    {
        return $this->questions;
    }

    /**
     * the final answer text of the agent
     * @return string
     */
    public function getText(): string
    {
        return $this->text;
    }

    /**
     * the write calls recorded while planning
     * @return array
     */
    public function getPlannedCalls(): array
    {
        return $this->plannedCalls;
    }

    /**
     * sets the chat message of the current turn
     * @param string $turnId
     * @return void
     */
    public function setTurnId(string $turnId): void
    {
        $this->turnId = $turnId;
    }

    /**
     * removes the recorded write calls, e.g. after they were moved into the session plan
     * @return void
     */
    public function clearPlannedCalls(): void
    {
        $this->plannedCalls = [];
    }

    /**
     * adds a text that is sent with the next user message, e.g. the results of an executed plan
     * @param string $note
     * @return void
     */
    public function addNote(string $note): void
    {
        $this->notes[] = ['type' => 'text', 'text' => $note];
    }

    /**
     * restores the run state saved with toState()
     * @param array $state
     * @return void
     */
    public function restoreState(array $state): void
    {
        $this->messages = $state['messages'] ?? [];
        $this->pendingCalls = $state['pendingCalls'] ?? [];
        $this->pendingResults = $state['pendingResults'] ?? [];
        $this->plannedCalls = $state['plannedCalls'] ?? [];
        $this->notes = $state['notes'] ?? [];
        $this->status = $state['status'] ?? self::STATUS_DONE;
        $this->questions = $state['questions'] ?? [];
    }

    /**
     * returns the serializable run state
     * @return array
     */
    public function toState(): array
    {
        return [
            'messages' => $this->messages,
            'pendingCalls' => $this->pendingCalls,
            'pendingResults' => $this->pendingResults,
            'plannedCalls' => $this->plannedCalls,
            'notes' => $this->notes,
            'status' => $this->status,
            'questions' => $this->questions,
        ];
    }

    /**
     * starts a new user turn with the given content blocks and runs the loop until the agent answers or asks a question
     * @param array $content provider neutral content blocks of the user message
     * @return void
     * @throws Exception
     */
    public function start(array $content): void
    {
        $this->messages[] = ['role' => 'user', 'content' => array_merge($this->notes, $content)];
        $this->notes = [];
        $this->status = self::STATUS_RUNNING;
        $this->questions = [];
        $this->text = '';

        $this->loop();
    }

    /**
     * continues a run that awaits input with the user's answer
     * @param string $answer
     * @return void
     * @throws Exception
     */
    public function resume(string $answer): void
    {
        $this->status = self::STATUS_RUNNING;
        $this->questions = [];

        if ($this->processPendingCalls($answer)) return;

        $this->loop();
    }

    /**
     * runs model turns until the agent answers without tool calls, pauses or exceeds the iteration limit, the last allowed turn is told to answer without tools; stops before a model turn when the user asked for it
     * @return void
     * @throws Exception|AIRunStoppedException
     */
    private function loop(): void
    {
        $maxIterations = $this->getMaxIterations();

        for ($iteration = 0; $iteration < $maxIterations; $iteration++) {
            AIRunControl::throwIfStopRequested();
            $logIndex = $this->toolLog->start($this->prompt['name'], AIToolLog::MODEL_TURN);
            $response = $this->handler->forAgent($this->prompt['name'], !empty($this->prompt['log_requests']))->generateWithTools($this->messages, $this->getToolDefinitions(), $this->getSystem(), $this->getParams());
            $this->toolLog->finish($logIndex, false, ['stopReason' => $response->stopReason, 'model' => $response->model, 'usage' => $response->usage->toArray()]);
            $this->messages[] = $response->toAssistantMessage();

            # the text the model writes before its tool calls explains what it does next
            if (!empty($response->toolCalls) && trim($response->text) !== '') {
                $this->reportProgress(AIProgressListener::KIND_TEXT, trim($response->text), false);
            }

            if (empty($response->toolCalls)) {
                $this->text = $response->text;
                $this->status = self::STATUS_DONE;
                return;
            }

            $this->pendingCalls = array_map(fn(AIToolCall $call): array => $call->toBlock(), $response->toolCalls);
            $this->pendingResults = [];

            if ($this->processPendingCalls(null)) return;

            # a run that reaches its limit would lose everything it found: its last turn answers with it instead
            if ($iteration === $maxIterations - 2) {
                $this->messages[array_key_last($this->messages)]['content'][] = ['type' => 'text', 'text' => 'This is your last turn: do not call any tool, answer now with what you found so far and name what you could not check.'];
            }
        }

        $this->status = self::STATUS_FAILED;
        $this->text = 'The assistant stopped after ' . $maxIterations . ' steps without finishing.';
    }

    /**
     * the model turns a run of the agent may take: prompt_params.maxIterations when it is lower than MAX_ITERATIONS, e.g. to keep the runs of a public agent short
     * @return int
     */
    private function getMaxIterations(): int
    {
        $maxIterations = (int)($this->getParams()?->maxIterations ?? 0);

        return $maxIterations > 0 ? min($maxIterations, self::MAX_ITERATIONS) : self::MAX_ITERATIONS;
    }

    /**
     * executes the pending tool calls of the current turn and adds their results as user message, true if a call paused the run
     * @param string|null $answer the user's answer for the first pending call, null when no call is paused
     * @return bool
     * @throws Exception
     */
    private function processPendingCalls(?string $answer): bool
    {
        while (!empty($this->pendingCalls)) {
            $call = $this->toToolCall($this->pendingCalls[0]);
            $logIndex = $this->toolLog->start($this->prompt['name'], $call->name, $call->arguments);
            $outcome = $answer !== null ? $this->resumeCall($call, $answer) : $this->executeCall($call);
            $this->toolLog->finish($logIndex, $outcome['isError'], ($outcome['paused'] ? ['paused' => true] : []) + ['result' => AIToolLog::shortenResult((string)($outcome['content'] ?? ''))]);
            $this->reportStep($call, $outcome);
            $answer = null;

            if ($outcome['paused']) {
                $this->status = self::STATUS_AWAITING_INPUT;
                $this->questions = $outcome['questions'];
                return true;
            }

            $this->pendingResults[] = ['type' => 'tool_result', 'id' => $call->id, 'name' => $call->name, 'content' => $outcome['content'], 'isError' => $outcome['isError']];
            array_shift($this->pendingCalls);
        }

        $this->messages[] = ['role' => 'user', 'content' => $this->pendingResults];
        $this->pendingResults = [];

        return false;
    }

    /**
     * executes one tool call: a meta tool, a recorded write while planning or a CRM route
     * @param AIToolCall $call
     * @return array{content: string, isError: bool, paused: bool, questions: array}
     */
    private function executeCall(AIToolCall $call): array
    {
        if ($call->name === self::ASK_USER_TOOL) {
            return ['content' => '', 'isError' => false, 'paused' => true, 'questions' => $this->normalizeQuestions($call->arguments)];
        }

        if ($call->name === self::REMOVE_PLANNED_CHANGE_TOOL) {
            return $this->removePlannedCall((string)($call->arguments['changeId'] ?? ''));
        }

        if ($call->name === self::NEW_IDS_TOOL) {
            $count = max(1, min(self::MAX_NEW_IDS, (int)($call->arguments['count'] ?? 1)));
            return $this->outcome(json_encode(array_map(fn(): string => SpiceUtils::createGuid(), range(1, $count))));
        }

        if ($this->metaToolHandler->handlesMetaTool($call->name)) {
            return $this->metaToolHandler->handleMetaTool($this, $call);
        }

        if (!$this->toolbox->has($call->name)) {
            return $this->outcome("Unknown tool: {$call->name}", true);
        }

        if ($this->planMode && $this->toolbox->isWrite($call->name)) {
            $denyReason = $this->toolbox->denyReason($call->name, $call->arguments);
            if ($denyReason) {
                return $this->outcome($denyReason, true);
            }

            $planned = $this->addPlannedCall($this->toolbox->recordCall($call->name, $call->arguments));

            return $this->outcome(json_encode(['status' => 'planned - will be executed after the user approves the plan', 'changeId' => $planned['id'], 'generatedIds' => (object)$planned['generatedIds']]));
        }

        $result = $this->toolbox->call($call->name, $call->arguments);

        return $this->outcome($result['content'], $result['isError']);
    }

    /**
     * adds a recorded call to the plan; a call for the same row as an earlier planned call replaces it at its position
     * @param array $planned the recorded call
     * @return array the planned call with its id and turn
     */
    private function addPlannedCall(array $planned): array
    {
        $planned['turn'] = $this->turnId;
        $key = $this->getPlannedCallKey($planned);

        foreach ($this->plannedCalls as $index => $existing) {
            if ($key !== null && $this->getPlannedCallKey($existing) === $key) {
                $this->plannedCalls[$index] = ['id' => $existing['id']] + $planned;
                return $this->plannedCalls[$index];
            }
        }

        $planned['id'] = SpiceUtils::createGuid();
        $this->plannedCalls[] = $planned;

        return $planned;
    }

    /**
     * identifies the rows a planned call writes: the tool with the table, the id in the path or config and the keys of add or update maps; null if the call names no row
     * @param array $planned
     * @return string|null
     */
    private function getPlannedCallKey(array $planned): ?string
    {
        $arguments = $planned['arguments'];
        $rows = array_filter([
            $arguments['table'] ?? null,
            $arguments['id'] ?? null,
            $arguments['config']['id'] ?? null,
            is_array($arguments['add'] ?? null) ? implode(',', array_keys($arguments['add'])) : null,
            is_array($arguments['update'] ?? null) ? implode(',', array_keys($arguments['update'])) : null,
            isset($arguments['index']['id']) ? $arguments['index']['id'] : null,
            isset($arguments['relationship']['id']) ? $arguments['relationship']['id'] : null,
            is_array($arguments['items'] ?? null) ? implode(',', array_filter(array_column($arguments['items'], 'id'))) : null,
        ], fn($value): bool => is_scalar($value) && (string)$value !== '');

        return empty($rows) ? null : $planned['tool'] . '|' . implode('|', $rows);
    }

    /**
     * removes a planned change by the changeId its recording returned
     * @param string $changeId
     * @return array{content: string, isError: bool, paused: bool, questions: array}
     */
    private function removePlannedCall(string $changeId): array
    {
        $count = count($this->plannedCalls);
        $this->plannedCalls = array_values(array_filter($this->plannedCalls, fn(array $planned): bool => $planned['id'] !== $changeId));

        return count($this->plannedCalls) < $count ? $this->outcome('The planned change is removed.') : $this->outcome("No planned change with id $changeId", true);
    }

    /**
     * reports a handled tool call as a step; specialists report themselves and internal tools are not reported
     * @param AIToolCall $call
     * @param array{content: string, isError: bool, paused: bool, questions: array} $outcome
     * @return void
     */
    private function reportStep(AIToolCall $call, array $outcome): void
    {
        if (!$this->progress || $call->name === self::NEW_IDS_TOOL) return;

        # specialists report their own steps and expanding meta tools report every call they make, other meta tools may describe their call
        if ($this->metaToolHandler->handlesMetaTool($call->name) && $call->name !== AIMetaToolHandler::LOAD_SKILL_TOOL) {
            $step = $this->metaToolHandler->describeMetaToolStep($this, $call, $outcome);
            if ($step !== null) $this->reportProgress(AIProgressListener::KIND_TEXT, $step, $outcome['isError']);
            return;
        }

        [$kind, $text] = match (true) {
            $call->name === self::ASK_USER_TOOL => [AIProgressListener::KIND_QUESTION, implode(' · ', array_map(fn(array $question): string => $question['header'] ?: $question['question'], $outcome['questions']))],
            $call->name === AIMetaToolHandler::LOAD_SKILL_TOOL => [AIProgressListener::KIND_SKILL, (string)($call->arguments['skill'] ?? '')],
            !$this->toolbox->has($call->name) => [AIProgressListener::KIND_READ, $call->name],
            $this->toolbox->isWrite($call->name) => [$this->planMode ? AIProgressListener::KIND_PLANNED : AIProgressListener::KIND_EXECUTED, (string)($call->arguments[AIToolbox::PURPOSE_ARGUMENT] ?? $call->name)],
            default => [AIProgressListener::KIND_READ, $this->describeRead($call)],
        };

        $this->reportProgress($kind, $text, $outcome['isError']);
    }

    /**
     * reports a step of the agent to the progress listener; with prompt_params.groupSteps a step that repeats the previous step of the agent, e.g. one of several searches, is reported once
     * @param string $kind one of the AIProgressListener::KIND_* constants
     * @param string $text
     * @param bool $isError
     * @return void
     */
    private function reportProgress(string $kind, string $text, bool $isError): void
    {
        $step = ['kind' => $kind, 'text' => $text, 'isError' => $isError];
        $isRepeated = $step === $this->lastStep && !empty($this->getParams()?->groupSteps);
        $this->lastStep = $step;

        if (!$isRepeated) {
            $this->progress?->onStep($this->prompt['name'], $kind, $text, $isError);
        }
    }

    /**
     * describes a read call readably: the tool name in words and its main argument or the searched modules, e.g. "find dictionary definitions: fundraising" or "search: Documents"; search terms are left out, the user sees what is searched, not the agent's keywords
     * @param AIToolCall $call
     * @return string
     */
    private function describeRead(AIToolCall $call): string
    {
        $text = AILabels::translateName('LBL_AI_TOOL_', $call->name);
        $modules = is_string($call->arguments['modules'] ?? null) ? $this->translateModules($call->arguments['modules']) : '';

        foreach (['nameOrId', 'table', 'label_name', 'name', 'beanName', 'personmodule', 'modules', 'skill', 'url'] as $argument) {
            if (is_scalar($call->arguments[$argument] ?? null) && (string)$call->arguments[$argument] !== '') {
                $value = (string)$call->arguments[$argument];

                # module names are shown as the module labels of the user's language
                if (in_array($argument, ['beanName', 'personmodule', 'modules'], true)) {
                    return "$text: " . $this->translateModules($value);
                }

                return "$text: $value" . ($modules !== '' ? " ($modules)" : '');
            }
        }

        return $text;
    }

    /**
     * the module labels of a comma separated module list in the user's language
     * @param string $modules
     * @return string
     */
    private function translateModules(string $modules): string
    {
        return implode(', ', array_map(fn(string $module): string => AILabels::translateModule(trim($module)), array_filter(explode(',', $modules), fn(string $module): bool => trim($module) !== '')));
    }

    /**
     * continues a paused tool call with the user's answer
     * @param AIToolCall $call
     * @param string $answer
     * @return array{content: string, isError: bool, paused: bool, questions: array}
     */
    private function resumeCall(AIToolCall $call, string $answer): array
    {
        if ($call->name === self::ASK_USER_TOOL) {
            return $this->outcome($answer);
        }

        return $this->metaToolHandler->resumeMetaTool($this, $call, $answer);
    }

    /**
     * reduces the ask_user arguments to a bounded list of well formed questions, accepting a plain question string too
     * @param array $arguments
     * @return array<array{question: string, header: string, options: array<array{label: string, description: string}>, multiSelect: bool}>
     */
    private function normalizeQuestions(array $arguments): array
    {
        $questions = $arguments['questions'] ?? (isset($arguments['question']) ? [['question' => $arguments['question']]] : []);
        $normalized = [];

        foreach (array_slice(is_array($questions) ? $questions : [], 0, self::MAX_QUESTIONS) as $question) {
            if (!is_array($question) || trim((string)($question['question'] ?? '')) === '') {
                continue;
            }

            $options = array_filter(is_array($question['options'] ?? null) ? $question['options'] : [], fn($option): bool => is_array($option) && trim((string)($option['label'] ?? '')) !== '');
            $normalized[] = [
                'question' => trim((string)$question['question']),
                'header' => mb_substr(trim((string)($question['header'] ?? '')), 0, 20),
                'options' => array_values(array_map(fn(array $option): array => ['label' => trim((string)$option['label']), 'description' => trim((string)($option['description'] ?? ''))], array_slice($options, 0, self::MAX_OPTIONS))),
                'multiSelect' => !empty($question['multiSelect']),
            ];
        }

        return $normalized;
    }

    /**
     * builds a not paused tool outcome
     * @param string $content
     * @param bool $isError
     * @return array{content: string, isError: bool, paused: bool, questions: array}
     */
    private function outcome(string $content, bool $isError = false): array
    {
        return ['content' => $content, 'isError' => $isError, 'paused' => false, 'questions' => []];
    }

    /**
     * all tools offered to the model: the CRM routes, ask_user and the meta tools of the handler
     * @return AIToolDefinition[]
     */
    private function getToolDefinitions(): array
    {
        return $this->toolDefinitions ??= $this->buildToolDefinitions();
    }

    /**
     * builds the tool definitions offered to the model
     * @return AIToolDefinition[]
     */
    private function buildToolDefinitions(): array
    {
        $askUser = new AIToolDefinition(self::ASK_USER_TOOL, 'asks the user when information required for the task is missing or a decision is the user\'s to make; the run pauses until the user answers. Ask all open points at once (at most ' . self::MAX_QUESTIONS . ' questions) and offer the likely answers as options - the user can always type another answer. Put a recommended option first and end its label with "(recommended)".', [
            'type' => 'object',
            'properties' => ['questions' => ['type' => 'array', 'description' => 'the questions, in the user\'s language', 'items' => [
                'type' => 'object',
                'properties' => [
                    'question' => ['type' => 'string', 'description' => 'the complete question, ending with a question mark'],
                    'header' => ['type' => 'string', 'description' => 'a very short topic label of at most 12 characters, e.g. "Package"'],
                    'options' => ['type' => 'array', 'description' => '2 to ' . self::MAX_OPTIONS . ' distinct answers to choose from, leave empty for a free text question', 'items' => [
                        'type' => 'object',
                        'properties' => [
                            'label' => ['type' => 'string', 'description' => 'the answer in 1 to 5 words'],
                            'description' => ['type' => 'string', 'description' => 'what choosing this answer means'],
                        ],
                        'required' => ['label'],
                    ]],
                    'multiSelect' => ['type' => 'boolean', 'description' => 'true if several options may be chosen together'],
                ],
                'required' => ['question'],
            ]]],
            'required' => ['questions'],
        ]);

        $removePlannedChange = new AIToolDefinition(self::REMOVE_PLANNED_CHANGE_TOOL, 'removes one of your planned changes from the plan, e.g. when the user does not want it anymore. To change a planned change, call its tool again for the same row (same ids) - the new call replaces the planned one.', [
            'type' => 'object',
            'properties' => ['changeId' => ['type' => 'string', 'description' => 'the changeId the planned call returned']],
            'required' => ['changeId'],
        ]);

        $newIds = new AIToolDefinition(self::NEW_IDS_TOOL, 'returns new unique GUIDs for records you create; use each id consistently wherever the record is referenced (path, body and other records)', [
            'type' => 'object',
            'properties' => ['count' => ['type' => 'integer', 'description' => 'number of ids, at most ' . self::MAX_NEW_IDS]],
            'required' => ['count'],
        ]);

        return array_merge([$askUser, $newIds], $this->planMode ? [$removePlannedChange] : [], $this->metaToolHandler->getMetaToolDefinitions($this->prompt), $this->toolbox->getDefinitions());
    }

    /**
     * the system instructions: the prompt text followed by the runtime context
     * @return string
     */
    private function getSystem(): string
    {
        return trim($this->prompt['prompt_text'] . "\n\n" . $this->context);
    }

    /**
     * the decoded prompt params
     * @return object|null
     */
    private function getParams(): ?object
    {
        $params = json_decode((string)($this->prompt['prompt_params'] ?? ''));

        return is_object($params) ? $params : null;
    }

    /**
     * converts a stored tool call block back into a tool call
     * @param array $block
     * @return AIToolCall
     */
    private function toToolCall(array $block): AIToolCall
    {
        return new AIToolCall($block['id'], $block['name'], $block['arguments'] ?? [], $block['meta'] ?? []);
    }
}
