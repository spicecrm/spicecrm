<?php
/***** SPICE-HEADER-SPACEHOLDER *****/

namespace SpiceCRM\includes\GenerativeAI\agents;

/**
 * audit log of one request shared by all agents of a session: model turns and tool calls in the order they started, with their duration and the shortened result of each tool call
 */
class AIToolLog
{
    /**
     * entry name of a model turn
     */
    public const MODEL_TURN = '(model)';

    /**
     * maximum length of the result of a tool call kept in the log
     */
    private const RESULT_LENGTH = 1000;

    /**
     * the log entries in start order
     */
    private array $entries = [];

    /**
     * start times of the open entries by index, in seconds
     * @var array<int, float>
     */
    private array $startTimes = [];

    /**
     * @param \Closure|null $onModelTurn called after each finished model turn, e.g. to report the token usage
     */
    public function __construct(private readonly ?\Closure $onModelTurn = null)
    {
    }

    /**
     * opens an entry and returns its index for finish()
     * @param string $agent name of the agent prompt
     * @param string $tool tool name, or MODEL_TURN for a model turn
     * @param array $arguments
     * @return int
     */
    public function start(string $agent, string $tool, array $arguments = []): int
    {
        $index = count($this->entries);
        $this->entries[] = ['agent' => $agent, 'tool' => $tool, 'arguments' => $arguments, 'at' => gmdate('Y-m-d H:i:s')];
        $this->startTimes[$index] = microtime(true);

        return $index;
    }

    /**
     * closes an entry with its outcome and duration
     * @param int $index
     * @param bool $isError
     * @param array $details additional data, e.g. the stop reason of a model turn
     * @return void
     */
    public function finish(int $index, bool $isError, array $details = []): void
    {
        $this->entries[$index]['isError'] = $isError;
        $this->entries[$index]['ms'] = (int)round((microtime(true) - $this->startTimes[$index]) * 1000);
        $this->entries[$index] += $details;
        unset($this->startTimes[$index]);

        if ($this->entries[$index]['tool'] === self::MODEL_TURN && $this->onModelTurn) ($this->onModelTurn)();
    }

    /**
     * the result of a tool call shortened for the log, so a session can be analysed without storing whole documents
     * @param string $result
     * @return string
     */
    public static function shortenResult(string $result): string
    {
        return mb_strlen($result) > self::RESULT_LENGTH ? mb_substr($result, 0, self::RESULT_LENGTH) . ' …' : $result;
    }

    /**
     * returns the entries in start order
     * @return array
     */
    public function getEntries(): array
    {
        return $this->entries;
    }

    /**
     * returns the summed token usage of all model turns of the request
     * @return AITokenUsage
     */
    public function getUsage(): AITokenUsage
    {
        $usage = new AITokenUsage();

        foreach ($this->entries as $entry) {
            if ($entry['tool'] === self::MODEL_TURN) $usage = $usage->add(AITokenUsage::fromArray($entry['usage'] ?? null));
        }

        return $usage;
    }

    /**
     * returns the input tokens of the latest model turn of an agent, the current size of its conversation; 0 if it made no model turn
     * @param string $agent name of the agent prompt
     * @return int
     */
    public function getConversationTokens(string $agent): int
    {
        foreach (array_reverse($this->entries) as $entry) {
            if ($entry['tool'] === self::MODEL_TURN && $entry['agent'] === $agent) return (int)($entry['usage']['input'] ?? 0);
        }

        return 0;
    }
}
