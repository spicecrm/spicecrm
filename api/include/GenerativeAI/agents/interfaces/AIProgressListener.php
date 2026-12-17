<?php
/***** SPICE-HEADER-SPACEHOLDER *****/

namespace SpiceCRM\includes\GenerativeAI\agents\interfaces;

/**
 * receives the progress of an agent run, e.g. to stream it to the client
 */
interface AIProgressListener
{
    /**
     * step kind: a specialist started or finished
     */
    public const KIND_AGENT = 'agent';

    /**
     * step kind: the model explained what it does next
     */
    public const KIND_TEXT = 'text';

    /**
     * step kind: a skill was loaded
     */
    public const KIND_SKILL = 'skill';

    /**
     * step kind: CRM data was read
     */
    public const KIND_READ = 'read';

    /**
     * step kind: a change was recorded into the plan
     */
    public const KIND_PLANNED = 'planned';

    /**
     * step kind: a change was executed
     */
    public const KIND_EXECUTED = 'executed';

    /**
     * step kind: a question was asked to the user
     */
    public const KIND_QUESTION = 'question';

    /**
     * reports one step of the run
     * @param string $agent name of the agent prompt
     * @param string $kind one of the KIND_ constants
     * @param string $text what happened, readable for the user
     * @param bool $isError true if the step failed
     * @return void
     */
    public function onStep(string $agent, string $kind, string $text, bool $isError = false): void;

    /**
     * reports the token usage after each model call of the run
     * @param array{turn: array{input: int, output: int, cacheRead: int}, session: array{input: int, output: int, cacheRead: int, conversation: int}} $usage the usage of this turn and of the session so far
     * @return void
     */
    public function onUsage(array $usage): void;
}
