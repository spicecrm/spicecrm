<?php
/***** SPICE-HEADER-SPACEHOLDER *****/

namespace SpiceCRM\includes\GenerativeAI\agents;

/**
 * provider neutral tool call requested by the model
 */
class AIToolCall
{
    /**
     * @param string $id call id, used to match the tool result to this call
     * @param string $name tool name
     * @param array $arguments decoded tool arguments
     * @param array $meta provider specific data that must be sent back with the call (e.g. a Gemini thought signature)
     */
    public function __construct(
        public string $id,
        public string $name,
        public array $arguments,
        public array $meta = []
    ) {
    }

    /**
     * converts the call into a conversation content block
     * @return array{type: string, id: string, name: string, arguments: array, meta: array}
     */
    public function toBlock(): array
    {
        return ['type' => 'tool_call', 'id' => $this->id, 'name' => $this->name, 'arguments' => $this->arguments, 'meta' => $this->meta];
    }
}
