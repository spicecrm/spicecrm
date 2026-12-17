<?php
/***** SPICE-HEADER-SPACEHOLDER *****/

namespace SpiceCRM\modules\LMSEnrollments;

use SpiceCRM\includes\ErrorHandlers\Exception;
use SpiceCRM\includes\SpiceBeans\BeanFactory;
use SpiceCRM\includes\SpiceBeans\SpiceBean;
use SpiceCRM\includes\SpiceDictionary\database\DBManagerFactory;
use SpiceCRM\includes\SpiceDictionary\domainhandlers\SpiceDictionaryDomainHandler;
use SpiceCRM\includes\SpiceDictionary\SpiceDictionaryDomain;

/**
 * the documents of a self-study unit from Document Management in sequence, each confirmed as read by the participant, kept as unit documents and maintained in the unit through a non-db JSON field
 */
class LMSSelfStudyDocumentsHandler extends SpiceDictionaryDomainHandler
{
    /**
     * the completion mode of a self-study document: the participant confirms it as read
     */
    private const READ_CONFIRMATION = 'read_confirmation';

    /**
     * the levels of parent folders walked up for the folder path of a document
     */
    private const MAX_FOLDER_DEPTH = 10;

    /**
     * fills the field with the documents of the unit as JSON
     * @param array $item
     * @param SpiceDictionaryDomain $domain
     * @param array $fields
     * @param SpiceBean $bean
     * @return bool
     */
    public function onRetrieve(array $item, SpiceDictionaryDomain $domain, array &$fields, SpiceBean $bean): bool
    {
        $fields[$item['name']] = json_encode(self::getDocuments((string)$bean->id));
        return true;
    }

    /**
     * writes the documents of the JSON in the field to the unit documents after the unit is saved, in the order of the JSON, removing those no longer in it; a save without the field keeps them
     * @param array $item
     * @param SpiceDictionaryDomain $domain
     * @param array $fields
     * @param SpiceBean $bean
     * @return bool
     * @throws Exception when a unit document cannot be saved
     */
    public function afterSave(array $item, SpiceDictionaryDomain $domain, array &$fields, SpiceBean $bean): bool
    {
        $documents = json_decode((string)($fields[$item['name']] ?? ''), true);
        if (!is_array($documents)) return false;

        $existing = array_column(self::getDocuments((string)$bean->id), 'id', 'document_id');
        $sequence = 0;
        $savedDocumentIds = [];
        foreach ($documents as $document) {
            $documentId = $document['document_id'] ?? null;
            if (!is_string($documentId) || in_array($documentId, $savedDocumentIds, true)) continue;

            $savedDocumentIds[] = $documentId;
            self::saveUnitDocument($bean->id, $existing[$documentId] ?? null, $documentId, ++$sequence);
        }

        foreach (array_diff_key($existing, array_flip($savedDocumentIds)) as $unitDocumentId) {
            $unitDocument = BeanFactory::getBean('LMSCourseUnitDocuments', $unitDocumentId);
            if ($unitDocument) $unitDocument->mark_deleted($unitDocumentId);
        }

        return true;
    }

    /**
     * creates a unit document or updates its sequence and completion mode when they changed
     * @param string $unitId
     * @param string|null $unitDocumentId null for a document not yet in the unit
     * @param string $documentId
     * @param int $sequence
     * @return void
     * @throws Exception when the unit document cannot be saved
     */
    private static function saveUnitDocument(string $unitId, ?string $unitDocumentId, string $documentId, int $sequence): void
    {
        $unitDocument = $unitDocumentId ? BeanFactory::getBean('LMSCourseUnitDocuments', $unitDocumentId) : BeanFactory::newBean('LMSCourseUnitDocuments');
        if (!$unitDocument) return;
        if ($unitDocumentId && $unitDocument->completion_mode === self::READ_CONFIRMATION && (int)$unitDocument->documentsequence === $sequence) return;

        $unitDocument->lmscourseunit_id = $unitId;
        $unitDocument->document_id = $documentId;
        $unitDocument->completion_mode = self::READ_CONFIRMATION;
        $unitDocument->documentsequence = $sequence;
        $unitDocument->save();
    }

    /**
     * the documents of a unit in their sequence, with the file type from the file name extension and the folder path for the display
     * @param string $unitId
     * @return array<array{id: string, document_id: string, document_name: string, file_type: string, folder_path: string[]}>
     */
    private static function getDocuments(string $unitId): array
    {
        if ($unitId === '') return [];

        $db = DBManagerFactory::getInstance();
        $result = $db->query("SELECT u.id, u.document_id, d.name document_name, d.file_name, d.folder_id FROM lmscourseunitdocuments u
            INNER JOIN documents d ON d.id = u.document_id AND d.deleted = 0
            WHERE u.lmscourseunit_id = '{$db->quote($unitId)}' AND u.completion_mode <> '" . LMSUnitMaterialsHandler::MATERIAL . "' AND u.deleted = 0 ORDER BY u.documentsequence, d.name");
        $documents = [];
        while ($row = $db->fetchByAssoc($result)) {
            $documents[] = [
                'id' => $row['id'], 'document_id' => $row['document_id'], 'document_name' => html_entity_decode((string)$row['document_name']),
                'file_type' => strtoupper(pathinfo((string)$row['file_name'], PATHINFO_EXTENSION)),
                'folder_path' => self::getFolderPath((string)$row['folder_id']),
            ];
        }

        return $documents;
    }

    /**
     * the names of the folders of a document from the top folder down
     * @param string $folderId
     * @return string[]
     */
    private static function getFolderPath(string $folderId): array
    {
        $db = DBManagerFactory::getInstance();
        $path = [];
        while ($folderId !== '' && count($path) < self::MAX_FOLDER_DEPTH) {
            $folder = $db->fetchByAssoc($db->query("SELECT name, parent_id FROM folders WHERE id = '{$db->quote($folderId)}' AND deleted = 0"));
            if (!$folder) break;
            array_unshift($path, html_entity_decode((string)$folder['name']));
            $folderId = (string)$folder['parent_id'];
        }

        return $path;
    }
}
