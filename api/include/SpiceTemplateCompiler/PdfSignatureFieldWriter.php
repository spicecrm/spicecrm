<?php
/***** SPICE-HEADER-SPACEHOLDER *****/

namespace SpiceCRM\includes\SpiceTemplateCompiler;

use SpiceCRM\includes\Logger\LoggerManager;

/**
 * turns the signature links the template compiler renders for data-spicesignature into named signature form fields (AcroForm /FT /Sig) of the PDF
 *
 * Every PDF renderer writes a link of the document as a link annotation with its rectangle on its page, so
 * the field ends up exactly where the element was laid out. The PDF is changed by an incremental update:
 * the link annotations are replaced by signature widgets under their own object numbers, so the pages keep
 * referencing them, and the catalog gets the /AcroForm that lists them. DocuSign (transformPdfFields) and
 * Adobe Sign (form fields) pick these fields up as signature fields.
 */
class PdfSignatureFieldWriter
{
    /**
     * the address the compiler gives a signature link, the url encoded field name follows, the signer as query (module, id) if the template names one
     */
    const LINK_URL_PREFIX = 'https://spicesignature.invalid/';

    /**
     * builds the address of the signature link for a field, with the signer when both its module and id are given
     *
     * @param string $fieldName
     * @param string $signerModule
     * @param string $signerId
     * @return string
     */
    public static function buildLinkUrl(string $fieldName, string $signerModule = '', string $signerId = ''): string
    {
        $url = self::LINK_URL_PREFIX . rawurlencode($fieldName);

        if ($signerModule === '' || $signerId === '') return $url;

        return $url . '?' . http_build_query(['module' => $signerModule, 'id' => $signerId], '', '&', PHP_QUERY_RFC3986);
    }

    /**
     * how far before the address of a link its object header is looked for, in bytes
     */
    const OBJECT_HEADER_SEARCH_WINDOW = 2000;

    /**
     * returns the PDF with every signature link turned into a signature field of the same name and position, the PDF unchanged when it has no signature link or a structure this writer cannot update
     *
     * @param string $pdfContent the raw bytes of the PDF
     * @return string
     */
    public function addSignatureFields(string $pdfContent): string
    {
        if (!str_contains($pdfContent, self::LINK_URL_PREFIX)) return $pdfContent;

        $trailer = $this->getLastTrailer($pdfContent);
        $links = $this->findSignatureLinks($pdfContent);

        if (!$trailer || empty($links)) {
            LoggerManager::getLogger()->warn('PdfSignatureFieldWriter: the PDF has signature links but no classic xref trailer or readable link annotations, no signature fields were added');
            return $pdfContent;
        }

        $catalog = $this->getObjectBody($pdfContent, $trailer['root']);

        if ($catalog === null || str_contains($catalog, '/AcroForm')) {
            LoggerManager::getLogger()->warn('PdfSignatureFieldWriter: the catalog of the PDF is not readable or already holds a form, no signature fields were added');
            return $pdfContent;
        }

        $objects = [];
        foreach ($links as $objectNumber => $link) {
            $objects[$objectNumber] = $this->buildSignatureWidget($link);
        }
        $objects[$trailer['root']] = $this->addAcroForm($catalog, array_keys($links));

        return $this->appendIncrementalUpdate($pdfContent, $objects, $trailer);
    }

    /**
     * returns the signature links of the PDF by the number of their annotation object, each with its field name, rectangle and signer
     *
     * @param string $pdfContent
     * @return array<int, array{name: string, rect: string, signerModule: string, signerId: string}>
     */
    private function findSignatureLinks(string $pdfContent): array
    {
        $links = [];
        $offset = 0;

        while (($position = strpos($pdfContent, self::LINK_URL_PREFIX, $offset)) !== false) {
            $offset = $position + strlen(self::LINK_URL_PREFIX);
            $objectNumber = $this->findEnclosingObjectNumber($pdfContent, $position);
            $body = $objectNumber === null ? null : $this->getObjectBody($pdfContent, $objectNumber);

            if ($body === null || !preg_match('/\/Rect\s*(\[[^\]]*\])/', $body, $rect)) continue;
            if (!preg_match('/\/URI\s*\(' . preg_quote(self::LINK_URL_PREFIX, '/') . '([^)?]*)(?:\?([^)]*))?\)/', $body, $address)) continue;

            parse_str($address[2] ?? '', $signer);
            $links[$objectNumber] = [
                'name' => rawurldecode($address[1]),
                'rect' => $rect[1],
                'signerModule' => is_string($signer['module'] ?? null) ? $signer['module'] : '',
                'signerId' => is_string($signer['id'] ?? null) ? $signer['id'] : '',
            ];
        }

        return $links;
    }

    /**
     * returns the number of the object the given position lies in, null if no object header precedes it
     *
     * @param string $pdfContent
     * @param int $position
     * @return int|null
     */
    private function findEnclosingObjectNumber(string $pdfContent, int $position): ?int
    {
        $windowStart = max(0, $position - self::OBJECT_HEADER_SEARCH_WINDOW);
        $window = substr($pdfContent, $windowStart, $position - $windowStart);

        if (!preg_match_all('/(\d+)\s+0\s+obj\b/', $window, $headers)) return null;

        return (int) end($headers[1]);
    }

    /**
     * returns the content between "N 0 obj" and "endobj" of the last definition of an object, null if it is not found
     *
     * @param string $pdfContent
     * @param int $objectNumber
     * @return string|null
     */
    private function getObjectBody(string $pdfContent, int $objectNumber): ?string
    {
        if (!preg_match_all('/(?<![\d])' . $objectNumber . '\s+0\s+obj\b(.*?)endobj/s', $pdfContent, $matches)) return null;

        return trim(end($matches[1]));
    }

    /**
     * returns the last trailer with its root object, size and the offset of its xref section, null when the PDF uses an xref stream
     *
     * @param string $pdfContent
     * @return array{root: int, size: int, prev: int, entries: string}|null
     */
    private function getLastTrailer(string $pdfContent): ?array
    {
        if (!preg_match_all('/trailer\s*<<(.*?)>>\s*startxref\s*(\d+)/s', $pdfContent, $trailers, PREG_SET_ORDER)) return null;

        [, $entries, $xrefOffset] = end($trailers);

        if (!preg_match('/\/Root\s+(\d+)\s+0\s+R/', $entries, $root) || !preg_match('/\/Size\s+(\d+)/', $entries, $size)) return null;

        return ['root' => (int) $root[1], 'size' => (int) $size[1], 'prev' => (int) $xrefOffset, 'entries' => $entries];
    }

    /**
     * returns the dictionary of a signature field merged with its widget, unsigned and printed, with the record that is to sign it (/SpiceSignerModule, /SpiceSignerId) if the link names one
     *
     * @param array{name: string, rect: string, signerModule: string, signerId: string} $link
     * @return string
     */
    private function buildSignatureWidget(array $link): string
    {
        $signer = $link['signerModule'] !== '' && $link['signerId'] !== ''
            ? ' /SpiceSignerModule ' . $this->encodeString($link['signerModule']) . ' /SpiceSignerId ' . $this->encodeString($link['signerId'])
            : '';

        return '<< /Type /Annot /Subtype /Widget /FT /Sig /T ' . $this->encodeString($link['name']) . $signer . ' /F 4 /Rect ' . $link['rect'] . ' >>';
    }

    /**
     * returns the catalog dictionary with an /AcroForm listing the given signature fields
     *
     * @param string $catalog the dictionary of the catalog
     * @param int[] $fieldObjectNumbers
     * @return string
     */
    private function addAcroForm(string $catalog, array $fieldObjectNumbers): string
    {
        $fields = implode(' ', array_map(fn(int $number) => "$number 0 R", $fieldObjectNumbers));
        $closing = strrpos($catalog, '>>');

        return substr($catalog, 0, $closing) . "/AcroForm << /Fields [$fields] >>\n>>";
    }

    /**
     * returns a PDF literal string, a UTF-16BE hex string for names beyond printable ASCII
     *
     * @param string $value
     * @return string
     */
    private function encodeString(string $value): string
    {
        if (preg_match('/^[\x20-\x7E]*$/', $value)) {
            return '(' . strtr($value, ['\\' => '\\\\', '(' => '\\(', ')' => '\\)']) . ')';
        }

        return '<FEFF' . strtoupper(bin2hex(mb_convert_encoding($value, 'UTF-16BE', 'UTF-8'))) . '>';
    }

    /**
     * appends the objects as an incremental update with its own xref section and a trailer pointing back to the previous one
     *
     * @param string $pdfContent
     * @param array<int, string> $objects the new bodies by object number
     * @param array{root: int, size: int, prev: int, entries: string} $trailer
     * @return string
     */
    private function appendIncrementalUpdate(string $pdfContent, array $objects, array $trailer): string
    {
        $update = str_ends_with($pdfContent, "\n") ? '' : "\n";
        $offsets = [];

        ksort($objects);
        foreach ($objects as $objectNumber => $body) {
            $offsets[$objectNumber] = strlen($pdfContent) + strlen($update);
            $update .= "$objectNumber 0 obj\n$body\nendobj\n";
        }

        $xrefOffset = strlen($pdfContent) + strlen($update);
        $update .= "xref\n";
        foreach ($offsets as $objectNumber => $offset) {
            $update .= "$objectNumber 1\n" . sprintf('%010d 00000 n ', $offset) . "\n";
        }

        $keptEntries = preg_replace('/\/(Prev|Size)\s+\d+/', '', $trailer['entries']);
        $update .= "trailer\n<< /Size {$trailer['size']} /Prev {$trailer['prev']} " . trim($keptEntries) . " >>\nstartxref\n$xrefOffset\n%%EOF\n";

        return $pdfContent . $update;
    }
}
