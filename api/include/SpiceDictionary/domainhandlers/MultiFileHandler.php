<?php
/***** SPICE-HEADER-SPACEHOLDER *****/

namespace SpiceCRM\includes\SpiceDictionary\domainhandlers;

use SpiceCRM\includes\SpiceBeans\SpiceBean;
use SpiceCRM\includes\SpiceDictionary\SpiceDictionaryDomain;

/**
 * keeps the JSON list of a multifile field consistent: every entry references a stored file, a page is held by one file at most and the rotation is a quarter turn
 */
class MultiFileHandler extends SpiceDictionaryDomainHandler
{
    /**
     * cleans the list before it is written
     * @param array $item the dictionary item of the field
     * @param SpiceDictionaryDomain $domain
     * @param array $fields the values of the domain fields, the field itself holds the JSON list
     * @param SpiceBean $bean
     * @return bool true when the value was changed
     */
    public function beforeSave(array $item, SpiceDictionaryDomain $domain, array &$fields, SpiceBean $bean): bool
    {
        $value = $fields[$item['name']] ?? null;
        if (empty($value)) return false;

        $files = json_decode(html_entity_decode((string) $value, ENT_QUOTES), true);
        $cleaned = is_array($files) ? $this->cleanFiles($files) : [];

        $fields[$item['name']] = empty($cleaned) ? '' : json_encode($cleaned, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);

        return true;
    }

    /**
     * drops entries without a stored file, removes the page from every file after the first that claims it and the rotation when it is no quarter turn
     * @param array $files
     * @return array<int, array{filename: string, filemd5: string, file_mime_type: string|null, filesize: int|null, slot?: string, rotation?: int}>
     */
    private function cleanFiles(array $files): array
    {
        $cleaned = [];
        $usedSlots = [];

        foreach ($files as $file) {
            if (!is_array($file) || empty($file['filemd5']) || empty($file['filename'])) continue;

            $entry = [
                'filename' => (string) $file['filename'],
                'filemd5' => (string) $file['filemd5'],
                'file_mime_type' => isset($file['file_mime_type']) ? (string) $file['file_mime_type'] : null,
                'filesize' => isset($file['filesize']) ? (int) $file['filesize'] : null,
            ];

            if (!empty($file['slot']) && !isset($usedSlots[$file['slot']])) {
                $entry['slot'] = (string) $file['slot'];
                $usedSlots[$file['slot']] = true;
            }

            if (in_array((int) ($file['rotation'] ?? 0), [90, 180, 270], true)) {
                $entry['rotation'] = (int) $file['rotation'];
            }

            $cleaned[] = $entry;
        }

        return $cleaned;
    }
}
