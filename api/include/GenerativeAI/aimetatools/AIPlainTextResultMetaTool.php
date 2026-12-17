<?php
/***** SPICE-HEADER-SPACEHOLDER *****/

namespace SpiceCRM\includes\GenerativeAI\aimetatools;

use SpiceCRM\includes\GenerativeAI\agents\AIMetaTool;
use SpiceCRM\includes\utils\HtmlUtils;

/**
 * token saver for agents that read documents: converts the HTML in the results of every route call of the session into plain text with numbered image markers and leaves out binary content such as base64 encoded files
 */
class AIPlainTextResultMetaTool extends AIMetaTool
{
    /**
     * converts the HTML of the result into plain text, a JSON result value by value
     * @param array $prompt
     * @param array $route
     * @param array $arguments
     * @param string $body
     * @return string
     */
    public function prepareResult(array $prompt, array $route, array $arguments, string $body): string
    {
        $decoded = json_decode($body, true);

        if (!is_array($decoded)) return $this->toPlainText($body);

        array_walk_recursive($decoded, function (mixed &$value): void {
            if (is_string($value)) $value = $this->toPlainText($value);
        });

        return json_encode($decoded, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
    }

    /**
     * the text with its HTML converted into plain text with one line per block element and a line "[image <n>: <alt text>]" per image, binary content replaced by a placeholder
     * @param string $text
     * @return string
     */
    private function toPlainText(string $text): string
    {
        # a long text without white space is binary content such as a base64 encoded file
        if (strlen($text) >= 500 && !preg_match('/\s/', $text)) {
            return '[binary content left out]';
        }

        # stored HTML is often entity encoded itself, e.g. &lt;p&gt;
        return HtmlUtils::toText(html_entity_decode($text, ENT_QUOTES | ENT_HTML5, 'UTF-8'), true);
    }
}
