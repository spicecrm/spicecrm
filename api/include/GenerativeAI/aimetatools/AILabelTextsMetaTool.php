<?php
/***** SPICE-HEADER-SPACEHOLDER *****/

namespace SpiceCRM\includes\GenerativeAI\aimetatools;

use SpiceCRM\includes\GenerativeAI\agents\AILabels;
use SpiceCRM\includes\GenerativeAI\agents\AIMetaTool;
use SpiceCRM\includes\GenerativeAI\agents\AIToolCall;
use SpiceCRM\includes\GenerativeAI\agents\AIToolDefinition;

/**
 * label texts: offers the agent a tool that returns the texts the UI shows for label names found in the source code, e.g. LBL_SECURITY_SETTINGS, in the language of the user
 */
class AILabelTextsMetaTool extends AIMetaTool
{
    /**
     * the name of the tool
     */
    private const TOOL_NAME = 'get_label_texts';

    /**
     * the maximum number of labels per call
     */
    private const MAX_LABELS = 30;

    /**
     * the definition of the tool that returns label texts
     * @return AIToolDefinition
     */
    public function getDefinition(): AIToolDefinition
    {
        return new AIToolDefinition(
            self::TOOL_NAME,
            'Returns the texts the user sees for label names from the source code, e.g. LBL_SECURITY_SETTINGS or MSG_PASSKEY_DESCRIPTION, in the language of the user. Use it for the buttons, menu entries, tooltips and dialog titles you name in your steps.',
            [
                'type' => 'object',
                'properties' => [
                    'labels' => ['type' => 'array', 'items' => ['type' => 'string'], 'description' => 'up to 30 label names'],
                ],
                'required' => ['labels'],
            ]
        );
    }

    /**
     * the texts of the labels in the language of the user, the English text marked as such when the label has none in it, null for a label the system does not know
     * @param array $prompt
     * @param AIToolCall $call
     * @return array{content: string, isError: bool}
     */
    public function handle(array $prompt, AIToolCall $call): array
    {
        $labels = array_values(array_unique(array_filter(array_map(fn(mixed $label): string => strtoupper(trim((string)$label)), (array)($call->arguments['labels'] ?? [])), fn(string $label): bool => (bool)preg_match('/^[A-Z][A-Z0-9_]{1,99}$/', $label))));

        if (empty($labels)) return ['content' => 'labels needs label names, e.g. ["LBL_SAVE"]', 'isError' => true];

        $texts = [];
        $isEnglishUsed = false;
        foreach (array_slice($labels, 0, self::MAX_LABELS) as $label) {
            $texts[$label] = AILabels::findTranslation($label);
            if ($texts[$label] !== null) continue;

            $english = AILabels::findTranslation($label, 'en_us');
            $texts[$label] = $english === null ? null : "$english (English)";
            $isEnglishUsed = $isEnglishUsed || $english !== null;
        }

        $notes = ($isEnglishUsed ? "\n(English): the label has no text in the language of the user, translate it." : '') . (in_array(null, $texts, true) ? "\nnull: the system has no text for the label, interpret its name instead." : '');

        return ['content' => json_encode($texts, JSON_UNESCAPED_UNICODE) . $notes, 'isError' => false];
    }

    /**
     * shows the lookup as a step, e.g. "Look up UI texts"
     * @param AIToolCall $call
     * @param array{content: string, isError: bool} $outcome
     * @return string|null
     */
    public function describeStep(AIToolCall $call, array $outcome): ?string
    {
        return AILabels::translateName('LBL_AI_TOOL_', self::TOOL_NAME);
    }
}
