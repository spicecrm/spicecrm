<?php
/***** SPICE-HEADER-SPACEHOLDER *****/

namespace SpiceCRM\includes\utils;

use DOMDocument;
use DOMElement;
use DOMNode;
use DOMText;

/**
 * converts HTML into plain text with the HTML parser of the DOM extension, so malformed markup, comments and attributes can not leave fragments behind
 */
class HtmlUtils
{
    /**
     * the text of the HTML: one line per block element, list items as "- " lines, table cells separated by " | ", without scripts, styles and other content that is not shown; a text without markup is only entity decoded
     * @param string $html
     * @param bool $withImages true marks every image as a line "[image <n>: <alt text>]", numbered in the order of the HTML
     * @return string
     */
    public static function toText(string $html, bool $withImages = false): string
    {
        if (!preg_match('/<[a-z!\/][^>]*>/i', $html)) {
            return html_entity_decode($html, ENT_QUOTES | ENT_HTML5, 'UTF-8');
        }

        $document = new DOMDocument();
        $isUsingInternalErrors = libxml_use_internal_errors(true);
        # the encoding declaration makes libxml read the markup as UTF-8 instead of ISO-8859-1
        $document->loadHTML('<?xml encoding="UTF-8"><body>' . $html . '</body>', LIBXML_NONET | LIBXML_NOERROR | LIBXML_NOWARNING | LIBXML_COMPACT | LIBXML_HTML_NODEFDTD);
        libxml_clear_errors();
        libxml_use_internal_errors($isUsingInternalErrors);

        $imageCount = $withImages ? 0 : null;
        $lines = explode("\n", self::nodeToText($document, $imageCount));
        $lines = array_map(fn(string $line): string => trim(preg_replace('/[ \t]+/', ' ', $line), " \t|"), $lines);

        return implode("\n", array_filter($lines, fn(string $line): bool => $line !== ''));
    }

    /**
     * the text of a node and its children, white space collapsed as a browser shows it
     * @param DOMNode $node
     * @param int|null $imageCount the number of the images marked so far, null when images are left out
     * @return string
     */
    private static function nodeToText(DOMNode $node, ?int &$imageCount = null): string
    {
        if ($node instanceof DOMText) {
            return preg_replace('/[\s\x{00A0}]+/u', ' ', $node->data);
        }

        if (!$node instanceof DOMElement && !$node instanceof DOMDocument) return '';

        $name = strtolower($node->nodeName);

        if (in_array($name, ['script', 'style', 'head', 'noscript', 'template', 'svg', 'iframe', 'object'], true)) return '';
        if ($name === 'br') return "\n";
        if ($name === 'img') return $imageCount === null ? '' : "\n[image " . ++$imageCount . ': ' . trim($node->getAttribute('alt')) . "]\n";
        if ($name === 'pre') return "\n" . $node->textContent . "\n";

        $text = '';

        foreach ($node->childNodes as $child) {
            $text .= self::nodeToText($child, $imageCount);
        }

        return match (true) {
            $name === 'li' => "\n- " . $text . "\n",
            $name === 'td' || $name === 'th' => ' | ' . $text,
            in_array($name, ['p', 'div', 'section', 'article', 'header', 'footer', 'main', 'aside', 'nav', 'blockquote', 'h1', 'h2', 'h3', 'h4', 'h5', 'h6', 'ul', 'ol', 'dl', 'dt', 'dd', 'table', 'tr', 'figure', 'figcaption', 'hr', 'address', 'form', 'fieldset'], true) => "\n" . $text . "\n",
            default => $text,
        };
    }
}
