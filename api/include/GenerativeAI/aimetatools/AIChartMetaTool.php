<?php
/***** SPICE-HEADER-SPACEHOLDER *****/

namespace SpiceCRM\includes\GenerativeAI\aimetatools;

use SpiceCRM\includes\GenerativeAI\agents\AILabels;
use SpiceCRM\includes\GenerativeAI\agents\AIMetaTool;
use SpiceCRM\includes\GenerativeAI\agents\AIToolCall;
use SpiceCRM\includes\GenerativeAI\agents\AIToolDefinition;

/**
 * lets the declaring agent draw a chart of figures it got from its tools: the tool checks the chart and gives it an id, the agent puts a chart block with the id into its answer and the chart is sent and stored with the answer
 */
class AIChartMetaTool extends AIMetaTool
{
    /**
     * the name of the tool
     */
    private const TOOL_NAME = 'show_chart';

    /**
     * the chart types, Pie and Doughnut take one series only
     */
    private const TYPES = ['Column', 'Bar', 'Line', 'Area', 'Pie', 'Doughnut'];

    /**
     * the most categories a chart may have
     */
    private const MAX_CATEGORIES = 30;

    /**
     * the most series a chart may have
     */
    private const MAX_SERIES = 6;

    /**
     * the charts drawn in this turn by their id
     * @var array<string, array{title: string, type: string, categories: string[], series: array<array{label: string, values: float[]}>, unit: string, precision: int, stacked: bool}>
     */
    private array $charts = [];

    /**
     * the tool that draws a chart
     * @return AIToolDefinition
     */
    public function getDefinition(): AIToolDefinition
    {
        return new AIToolDefinition(self::TOOL_NAME, 'draws a chart of figures in your answer, e.g. counts or sums per status, per month or per user. Use it when a chart shows the figures better than text, e.g. a comparison of 3 or more values or a trend. Chart only figures your tools returned in this conversation, never estimated or invented ones; the important figures stay in the text too. Call it before you write your answer, without any text next to the call: the tool returns the block you then put into your answer on its own lines where the chart belongs.', [
            'type' => 'object',
            'properties' => [
                'title' => ['type' => 'string', 'description' => 'the title of the chart in the language of the answer'],
                'type' => ['type' => 'string', 'enum' => self::TYPES, 'description' => 'Column or Bar to compare values, Line or Area for a trend over time, Pie or Doughnut for the shares of a whole with one series'],
                'categories' => ['type' => 'array', 'items' => ['type' => 'string'], 'description' => 'the labels of the categories, e.g. the months or the statuses, at most ' . self::MAX_CATEGORIES],
                'series' => ['type' => 'array', 'description' => 'the series, at most ' . self::MAX_SERIES . ', each with one value per category in the order of the categories', 'items' => [
                    'type' => 'object',
                    'properties' => [
                        'label' => ['type' => 'string', 'description' => 'the name of the series, e.g. Opportunities'],
                        'values' => ['type' => 'array', 'items' => ['type' => 'number']],
                    ],
                    'required' => ['label', 'values'],
                ]],
                'unit' => ['type' => 'string', 'description' => 'the unit shown with the values, e.g. % or EUR'],
                'precision' => ['type' => 'integer', 'description' => 'the decimal places of the values, 0 to 4, default 0'],
                'stacked' => ['type' => 'boolean', 'description' => 'true stacks the series of a Column, Bar or Area chart'],
            ],
            'required' => ['title', 'type', 'categories', 'series'],
        ]);
    }

    /**
     * checks the chart and keeps it for the answer of this turn
     * @param array $prompt
     * @param AIToolCall $call
     * @return array{content: string, isError: bool}
     */
    public function handle(array $prompt, AIToolCall $call): array
    {
        $error = $this->validate($call->arguments);
        if ($error !== null) return ['content' => $error, 'isError' => true];

        $this->state['chartCount'] = ($this->state['chartCount'] ?? 0) + 1;
        $chartId = 'chart-' . $this->state['chartCount'];
        $this->charts[$chartId] = $this->normalize($call->arguments);

        return ['content' => "Put this block into your answer on its own lines where the chart belongs, unchanged:\n```chart\n$chartId\n```", 'isError' => false];
    }

    /**
     * the step the user sees with the title of the chart
     * @param AIToolCall $call
     * @param array $outcome
     * @return string|null
     */
    public function describeStep(AIToolCall $call, array $outcome): ?string
    {
        return AILabels::translateName('LBL_AI_TOOL_', self::TOOL_NAME) . ': ' . trim((string)($call->arguments['title'] ?? ''));
    }

    /**
     * the charts of this turn for the answer, nothing when no chart was drawn
     * @param array $prompt
     * @return array{charts?: array}
     */
    public function describeMessage(array $prompt): array
    {
        return empty($this->charts) ? [] : ['charts' => $this->charts];
    }

    /**
     * the error the agent has to fix in its chart, null for a valid chart
     * @param array $arguments
     * @return string|null
     */
    private function validate(array $arguments): ?string
    {
        $categories = $arguments['categories'] ?? null;
        $series = $arguments['series'] ?? null;

        return match (true) {
            trim((string)($arguments['title'] ?? '')) === '' => 'title is required',
            !in_array($arguments['type'] ?? null, self::TYPES, true) => 'type must be one of ' . implode(', ', self::TYPES),
            !is_array($categories) || empty($categories) || count($categories) > self::MAX_CATEGORIES => 'categories must have 1 to ' . self::MAX_CATEGORIES . ' labels',
            !is_array($series) || empty($series) || count($series) > self::MAX_SERIES => 'series must have 1 to ' . self::MAX_SERIES . ' entries',
            in_array($arguments['type'], ['Pie', 'Doughnut'], true) && count($series) > 1 => 'a Pie or Doughnut chart takes one series only',
            default => $this->validateSeries($series, count($categories)),
        };
    }

    /**
     * the error in the series, null when each has a label and one number per category
     * @param array $series
     * @param int $categoryCount
     * @return string|null
     */
    private function validateSeries(array $series, int $categoryCount): ?string
    {
        foreach ($series as $index => $entry) {
            $values = $entry['values'] ?? null;
            if (!is_array($values) || count($values) !== $categoryCount) {
                return "series $index must have one value per category, $categoryCount values";
            }
            if (count(array_filter($values, 'is_numeric')) !== $categoryCount) {
                return "the values of series $index must be numbers";
            }
        }

        return null;
    }

    /**
     * the chart as it is sent to the client: trimmed texts, numbers as floats, the precision between 0 and 4
     * @param array $arguments a valid chart
     * @return array{title: string, type: string, categories: string[], series: array<array{label: string, values: float[]}>, unit: string, precision: int, stacked: bool}
     */
    private function normalize(array $arguments): array
    {
        return [
            'title' => trim((string)$arguments['title']),
            'type' => $arguments['type'],
            'categories' => array_map(fn(mixed $category): string => trim((string)$category), array_values($arguments['categories'])),
            'series' => array_map(fn(array $entry): array => [
                'label' => trim((string)($entry['label'] ?? '')),
                'values' => array_map('floatval', array_values($entry['values'])),
            ], array_values($arguments['series'])),
            'unit' => trim((string)($arguments['unit'] ?? '')),
            'precision' => max(0, min(4, (int)($arguments['precision'] ?? 0))),
            'stacked' => !empty($arguments['stacked']),
        ];
    }
}
