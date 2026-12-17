<?php
/***** SPICE-HEADER-SPACEHOLDER *****/

namespace SpiceCRM\includes\GenerativeAI\agents\interfaces;

use SpiceCRM\includes\GenerativeAI\agents\AIAgentRunner;
use SpiceCRM\includes\GenerativeAI\agents\AIToolCall;
use SpiceCRM\includes\GenerativeAI\agents\AIToolDefinition;

/**
 * handles the meta tools of an agent that are not CRM routes, e.g. delegating to a subagent or loading a skill
 */
interface AIMetaToolHandler
{
    /**
     * meta tool an agent delegates a task to a subagent with
     */
    public const RUN_AGENT_TOOL = 'run_agent';

    /**
     * meta tool an agent loads the instructions of a skill with
     */
    public const LOAD_SKILL_TOOL = 'load_skill';

    /**
     * returns the meta tool definitions offered to the agent of the given prompt
     * @param array $prompt
     * @return AIToolDefinition[]
     */
    public function getMetaToolDefinitions(array $prompt): array;

    /**
     * true if the tool is a meta tool of this handler
     * @param string $toolName
     * @return bool
     */
    public function handlesMetaTool(string $toolName): bool;

    /**
     * runs a meta tool call
     * @param AIAgentRunner $runner the calling agent
     * @param AIToolCall $call
     * @return array{content: string, isError: bool, paused: bool, questions: array}
     */
    public function handleMetaTool(AIAgentRunner $runner, AIToolCall $call): array;

    /**
     * continues a paused meta tool call with the user's answer
     * @param AIAgentRunner $runner the calling agent
     * @param AIToolCall $call
     * @param string $answer
     * @return array{content: string, isError: bool, paused: bool, questions: array}
     */
    public function resumeMetaTool(AIAgentRunner $runner, AIToolCall $call, string $answer): array;

    /**
     * the step a meta tool call of an agent shows in the progress, null for a silent call
     * @param AIAgentRunner $runner the runner of the calling agent
     * @param AIToolCall $call
     * @param array{content: string, isError: bool} $outcome
     * @return string|null
     */
    public function describeMetaToolStep(AIAgentRunner $runner, AIToolCall $call, array $outcome): ?string;
}
