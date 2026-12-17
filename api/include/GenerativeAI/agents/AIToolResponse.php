<?php
/***** SPICE-HEADER-SPACEHOLDER *****/

namespace SpiceCRM\includes\GenerativeAI\agents;

/**
 * provider neutral result of one model turn in a tool loop
 */
class AIToolResponse
{
    /**
     * @param string $text text the model returned in this turn, may be empty when it only called tools
     * @param AIToolCall[] $toolCalls tools the model wants to call before it continues
     * @param string|null $stopReason provider stop reason, e.g. to detect a max token cut off
     * @param string|null $model the model that answered
     * @param AITokenUsage $usage token usage reported by the provider
     */
    public function __construct(
        public string $text = '',
        public array $toolCalls = [],
        public ?string $stopReason = null,
        public ?string $model = null,
        public AITokenUsage $usage = new AITokenUsage()
    ) {
    }

    /**
     * converts the model turn into an assistant conversation message
     * @return array{role: string, content: array}
     */
    public function toAssistantMessage(): array
    {
        $content = [];

        if ($this->text !== '') {
            $content[] = ['type' => 'text', 'text' => $this->text];
        }

        foreach ($this->toolCalls as $toolCall) {
            $content[] = $toolCall->toBlock();
        }

        return ['role' => 'assistant', 'content' => $content];
    }
}
