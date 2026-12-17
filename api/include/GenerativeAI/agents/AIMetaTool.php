<?php
/***** SPICE-HEADER-SPACEHOLDER *****/

namespace SpiceCRM\includes\GenerativeAI\agents;

use SpiceCRM\modules\GenerativeAIAssistantSessions\GenerativeAIAssistantSession;

/**
 * behaviour implemented in code, declared on a prompt (sysaipromptmetatools): it may offer a tool to the declaring agent and adjust the calls, the instructions and the plan execution of every agent of the session
 */
abstract class AIMetaTool
{
    /**
     * @param array $state the part of the session state the meta tool keeps, saved with the session
     * @param GenerativeAIAssistantSession|null $session the session the agents run in, saved after the turn; null when the meta tool is only described
     */
    public function __construct(protected array &$state, protected ?GenerativeAIAssistantSession $session = null)
    {
    }

    /**
     * the definition of the tool offered to the declaring agent, null for a meta tool that only adds behaviour
     * @return AIToolDefinition|null
     */
    public function getDefinition(): ?AIToolDefinition
    {
        return null;
    }

    /**
     * runs a call of the tool
     * @param array $prompt the prompt row of the agent that makes the call, e.g. to read its prompt_params
     * @param AIToolCall $call
     * @return array{content: string, isError: bool}
     * @throws \Exception
     */
    public function handle(array $prompt, AIToolCall $call): array
    {
        return ['content' => "The tool {$call->name} is not available", 'isError' => true];
    }

    /**
     * the step a call of the tool shows in the progress of the agent, null to keep the call silent; silent by default
     * @param AIToolCall $call
     * @param array{content: string, isError: bool} $outcome
     * @return string|null
     */
    public function describeStep(AIToolCall $call, array $outcome): ?string
    {
        return null;
    }

    /**
     * the tool name the model calls the tool with, null for a meta tool without a tool
     * @return string|null
     */
    public function getName(): ?string
    {
        return $this->getDefinition()?->name;
    }

    /**
     * adjusts the arguments of a route call of any agent of the session before it is recorded into the plan or executed; unchanged by default
     * @param array $prompt the prompt row of the agent that makes the call, e.g. to read its prompt_params
     * @param array $route
     * @param array $arguments
     * @return array
     * @throws \Exception when an overriding meta tool can not prepare the arguments
     */
    public function prepareArguments(array $prompt, array $route, array $arguments): array
    {
        return $arguments;
    }

    /**
     * adjusts the result body of a successful route call of any agent of the session before the model reads it, e.g. to shorten it; unchanged by default
     * @param array $prompt the prompt row of the agent that made the call, e.g. to read its prompt_params
     * @param array $route
     * @param array $arguments the arguments the route was called with
     * @param string $body the response body of the route
     * @return string
     * @throws \Exception when an overriding meta tool can not prepare the result
     */
    public function prepareResult(array $prompt, array $route, array $arguments, string $body): string
    {
        return $body;
    }

    /**
     * a line for the instructions of every agent of the session, null for none
     * @return string|null
     * @throws \Exception
     */
    public function describeContext(): ?string
    {
        return null;
    }

    /**
     * additional properties of the response to a user message, e.g. state the client shows; none by default
     * @param array $prompt the prompt row of the entry agent of the session, e.g. to read its prompt_params
     * @return array<string, mixed>
     * @throws \Exception when an overriding meta tool can not describe the response
     */
    public function describeResponse(array $prompt): array
    {
        return [];
    }

    /**
     * additional properties of the answer of this turn, sent with the response and stored with the answer in the conversation, e.g. the charts the answer shows; none by default
     * @param array $prompt the prompt row of the entry agent of the session, e.g. to read its prompt_params
     * @return array<string, mixed>
     */
    public function describeMessage(array $prompt): array
    {
        return [];
    }

    /**
     * reorders the approved calls of a plan before they are executed; unchanged by default
     * @param array[] $calls the planned calls in execution order
     * @return array[]
     */
    public function orderCalls(array $calls): array
    {
        return $calls;
    }

    /**
     * reacts to an executed call of a plan and may change its outcome and its result, e.g. turn it into an error; unchanged by default
     * @param array $call the planned call
     * @param array{content: string, isError: bool} $outcome
     * @param array $result the result line of the call for the client
     * @return array{0: array{content: string, isError: bool}, 1: array}
     * @throws \Exception
     */
    public function afterCall(array $call, array $outcome, array $result): array
    {
        return [$outcome, $result];
    }

    /**
     * runs when the execution of a plan ends, also after a failure
     * @return void
     * @throws \Exception
     */
    public function finishExecution(): void
    {
    }
}
