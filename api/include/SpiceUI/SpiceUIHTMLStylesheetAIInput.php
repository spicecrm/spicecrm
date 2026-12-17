<?php
/***** SPICE-HEADER-SPACEHOLDER *****/

namespace SpiceCRM\includes\SpiceUI;

use SpiceCRM\includes\SpiceBeans\SpiceBean;
use SpiceCRM\includes\SpiceUI\api\controllers\SpiceUIHTMLStylesheetsController;

/**
 * input method of AI prompts (sysaipromptinputmethods) that tells an agent the html stylesheet of a record, so it marks up content the way the stylesheet styles it
 */
class SpiceUIHTMLStylesheetAIInput
{
    /**
     * the style elements of the stylesheet a record names: its formats with element and classes, and the elements and classes its css styles
     * @param SpiceBean|null $bean the record, e.g. a knowledge book
     * @param string|null $params the field of the record that holds the stylesheet id, stylesheet_id when empty
     * @return string|null null when the record names no active stylesheet
     */
    public function describeStyleElements(?SpiceBean $bean, ?string $params): ?string
    {
        $stylesheetId = $bean?->{trim((string) $params) ?: 'stylesheet_id'} ?? null;
        $stylesheet = SpiceUIHTMLStylesheetsController::loadHTMLStyleSheets()['stylesheets'][$stylesheetId] ?? null;
        if (!$stylesheet) return null;

        $lines = ["Style elements of the stylesheet \"{$stylesheet['name']}\" the content is shown with - mark up content with them, by its meaning:"];
        foreach ($stylesheet['formats'] ?? [] as $format) {
            $lines[] = '- format ' . $this->describeFormat($format);
        }

        $selectors = $this->getSelectors((string) $stylesheet['csscode']);
        if (!empty($selectors)) {
            $lines[] = 'The stylesheet styles these elements and classes: ' . implode(', ', $selectors) . '.';
        }

        return implode("\n", $lines);
    }

    /**
     * a format as "<name>: <element> with class ..., style ..., wrapped in ..."
     * @param array{name: string, inline: ?string, block: ?string, classes: ?string, styles: ?string, wrapper: ?string} $format
     * @return string
     */
    private function describeFormat(array $format): string
    {
        $parts = [($format['block'] ? "block element <{$format['block']}>" : "inline element <{$format['inline']}>")];
        if (!empty($format['classes'])) $parts[] = "class=\"{$format['classes']}\"";
        if (!empty($format['styles'])) $parts[] = "style=\"{$format['styles']}\"";
        if (!empty($format['wrapper'])) $parts[] = "wrapped in <{$format['wrapper']}>";

        return "{$format['name']}: " . implode(', ', $parts);
    }

    /**
     * the distinct selectors of a css, without comments, at-rules and pseudo elements
     * @param string $css
     * @return string[]
     */
    private function getSelectors(string $css): array
    {
        $css = preg_replace('#/\*.*?\*/#s', '', $css);
        preg_match_all('/([^{}@;]+)\{/', $css, $matches);

        $selectors = [];
        foreach ($matches[1] as $group) {
            foreach (explode(',', $group) as $selector) {
                $selector = trim(preg_replace('/::?(before|after|hover|last-child|first-child|nth-child\([^)]*\))/', '', $selector));
                if ($selector !== '' && !in_array($selector, ['body', 'html'], true)) $selectors[$selector] = true;
            }
        }

        return array_keys($selectors);
    }
}
