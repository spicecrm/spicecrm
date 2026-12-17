<?php
/***** SPICE-HEADER-SPACEHOLDER *****/

namespace SpiceCRM\includes\GenerativeAI\agents;

/**
 * provider neutral definition of a tool the model may call
 */
class AIToolDefinition
{
    /**
     * @param string $name provider safe tool name ([a-zA-Z0-9_-], max 64 chars)
     * @param string $description what the tool does, the model picks tools based on it
     * @param array $inputSchema JSON schema of the tool arguments (type object)
     */
    public function __construct(
        public string $name,
        public string $description,
        public array $inputSchema
    ) {
    }
}
