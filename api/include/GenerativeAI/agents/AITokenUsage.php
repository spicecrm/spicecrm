<?php
/***** SPICE-HEADER-SPACEHOLDER *****/

namespace SpiceCRM\includes\GenerativeAI\agents;

/**
 * provider neutral token usage of one or more model calls
 */
class AITokenUsage
{
    /**
     * @param int $input all input tokens sent to the model, including the ones read from the cache
     * @param int $output tokens the model generated, including thinking tokens
     * @param int $cacheRead input tokens the provider read from its prompt cache
     */
    public function __construct(
        public readonly int $input = 0,
        public readonly int $output = 0,
        public readonly int $cacheRead = 0
    ) {
    }

    /**
     * restores a usage saved with toArray(), an empty usage for missing data
     * @param array|null $data
     * @return self
     */
    public static function fromArray(?array $data): self
    {
        return new self((int)($data['input'] ?? 0), (int)($data['output'] ?? 0), (int)($data['cacheRead'] ?? 0));
    }

    /**
     * returns the sum of this and another usage
     * @param AITokenUsage $usage
     * @return self
     */
    public function add(AITokenUsage $usage): self
    {
        return new self($this->input + $usage->input, $this->output + $usage->output, $this->cacheRead + $usage->cacheRead);
    }

    /**
     * returns the usage as serializable array
     * @return array{input: int, output: int, cacheRead: int}
     */
    public function toArray(): array
    {
        return ['input' => $this->input, 'output' => $this->output, 'cacheRead' => $this->cacheRead];
    }
}
