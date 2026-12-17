<?php
/***** SPICE-HEADER-SPACEHOLDER *****/

namespace SpiceCRM\includes\GenerativeAI\aimetatools;

use SpiceCRM\includes\GenerativeAI\agents\AIMetaTool;
use SpiceCRM\includes\GenerativeAI\agents\AIToolCall;
use SpiceCRM\includes\GenerativeAI\agents\AIToolDefinition;

/**
 * progress of longer tasks: offers the agent a tool to tell the user in one sentence what it found or does next, shown at once as a step while the agent keeps working
 */
class AIProgressMetaTool extends AIMetaTool
{
    /**
     * the definition of the tool that reports the progress
     * @return AIToolDefinition
     */
    public function getDefinition(): AIToolDefinition
    {
        return new AIToolDefinition(
            'report_progress',
            'Tells the user in one short sentence what you found or what you do next, while you keep working on a longer task. The user sees it at once; it does not wait for an answer.',
            [
                'type' => 'object',
                'properties' => [
                    'message' => ['type' => 'string', 'description' => 'one short sentence in the language of the user'],
                ],
                'required' => ['message'],
            ]
        );
    }

    /**
     * accepts the progress message, it is shown by describeStep
     * @param array $prompt
     * @param AIToolCall $call
     * @return array{content: string, isError: bool}
     */
    public function handle(array $prompt, AIToolCall $call): array
    {
        if (trim((string) ($call->arguments['message'] ?? '')) === '') {
            return ['content' => 'message is empty', 'isError' => true];
        }

        return ['content' => 'shown to the user, continue with the task', 'isError' => false];
    }

    /**
     * shows the progress message as a step
     * @param AIToolCall $call
     * @param array{content: string, isError: bool} $outcome
     * @return string|null
     */
    public function describeStep(AIToolCall $call, array $outcome): ?string
    {
        $message = trim((string) ($call->arguments['message'] ?? ''));

        return $message === '' ? null : $message;
    }
}
