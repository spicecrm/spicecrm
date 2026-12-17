<?php
/***** SPICE-HEADER-SPACEHOLDER *****/

namespace SpiceCRM\includes\GenerativeAI;

/**
 * reads the json a model answered with, tolerating the code fences, the surrounding prose and the small
 * faults models realistically leave in it
 */
class GenerativeAIJsonDecoder
{
    /**
     * decodes the json payload of a model answer, repairing raw control characters in strings and dangling commas when the plain decode fails
     * @param string $text the answer of the model
     * @param bool $associative true for arrays instead of objects
     * @return mixed the decoded value, null when the answer holds no readable json
     */
    public static function decode(string $text, bool $associative = false): mixed
    {
        $json = self::extractJson($text);

        $result = json_decode($json, $associative);

        if ($result === null && json_last_error() !== JSON_ERROR_NONE) {
            $result = json_decode(self::repairJson($json), $associative);
        }

        return $result;
    }

    /**
     * true when the json payload of a model answer never closes everything it opened, which is what an answer cut off mid structure looks like
     * @param string $text the answer of the model
     * @return bool
     */
    public static function looksTruncated(string $text): bool
    {
        $json = self::extractJson($text);
        $depth = 0;
        $inString = false;
        $escaped = false;

        for ($i = 0, $length = strlen($json); $i < $length; $i++) {

            $char = $json[$i];

            if ($escaped) {
                $escaped = false;
                continue;
            }

            if ($inString && $char === '\\') {
                $escaped = true;
                continue;
            }

            if ($char === '"') {
                $inString = !$inString;
                continue;
            }

            if ($inString) continue;

            if ($char === '{' || $char === '[') $depth++;
            if ($char === '}' || $char === ']') $depth--;
        }

        return $inString || $depth > 0;
    }

    /**
     * pulls the json payload out of a model answer, without the markdown code fences and the prose around it
     * @param string $text
     * @return string
     */
    private static function extractJson(string $text): string
    {
        $text = trim($text);
        $text = trim(preg_replace('/^```(?:json)?\s*|\s*```$/', '', $text));

        # the structure is whichever bracket opens first, since an object and an array need their own closer
        $objectStart = strpos($text, '{');
        $arrayStart = strpos($text, '[');

        $isArray = $arrayStart !== false && ($objectStart === false || $arrayStart < $objectStart);

        $start = $isArray ? $arrayStart : $objectStart;
        $end = strrpos($text, $isArray ? ']' : '}');

        if ($start === false || $end === false || $end < $start) return $text;

        return substr($text, $start, $end - $start + 1);
    }

    /**
     * repairs raw control characters inside string values and the trailing comma of a dropped list entry, and leaves everything else as it is
     * @param string $json
     * @return string
     */
    private static function repairJson(string $json): string
    {
        $repaired = '';
        $inString = false;
        $escaped = false;

        for ($i = 0, $length = strlen($json); $i < $length; $i++) {

            $char = $json[$i];

            if ($escaped) {
                $repaired .= $char;
                $escaped = false;
                continue;
            }

            if ($inString && $char === '\\') {
                $repaired .= $char;
                $escaped = true;
                continue;
            }

            if ($char === '"') {
                $inString = !$inString;
                $repaired .= $char;
                continue;
            }

            if ($inString && ord($char) < 0x20) {
                $repaired .= match ($char) {
                    "\n" => '\n',
                    "\r" => '\r',
                    "\t" => '\t',
                    default => '',
                };
                continue;
            }

            if (!$inString && $char === ',' && in_array(self::nextNonWhitespace($json, $i + 1), ['}', ']'], true)) {
                continue;
            }

            $repaired .= $char;
        }

        return $repaired;
    }

    /**
     * the next character from the given offset that is not whitespace, an empty string at the end
     * @param string $text
     * @param int $offset
     * @return string
     */
    private static function nextNonWhitespace(string $text, int $offset): string
    {
        for ($i = $offset, $length = strlen($text); $i < $length; $i++) {
            if (trim($text[$i]) !== '') return $text[$i];
        }

        return '';
    }
}
