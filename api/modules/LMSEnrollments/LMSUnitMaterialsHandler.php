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
 * the materials of a unit, e.g. the presentation of a classroom unit: documents from Document Management kept as unit documents, maintained in the unit through a non-db JSON field
 */
class LMSUnitMaterialsHandler extends SpiceDictionaryDomainHandler
{
    /**
     * the completion mode of a unit document that is material and not part of the completion
     */
    public const MATERIAL = 'material';

    /**
     * fills the field with the materials of the unit as JSON
     * @param array $item
     * @param SpiceDictionaryDomain $domain
     * @param array $fields
     * @param SpiceBean $bean
     * @return bool
     */
    public function onRetrieve(array $item, SpiceDictionaryDomain $domain, array &$fields, SpiceBean $bean): bool
    {
        $fields[$item['name']] = json_encode(self::getMaterials((string)$bean->id));
        return true;
    }

    /**
     * writes the materials of the JSON in the field to the unit documents after the unit is saved, removing those no longer in it; a save without the field keeps them
     * @param array $item
     * @param SpiceDictionaryDomain $domain
     * @param array $fields
     * @param SpiceBean $bean
     * @return bool
     * @throws Exception when a unit document cannot be saved
     */
    public function afterSave(array $item, SpiceDictionaryDomain $domain, array &$fields, SpiceBean $bean): bool
    {
        $materials = json_decode((string)($fields[$item['name']] ?? ''), true);
        if (!is_array($materials)) return false;

        $documentIds = array_values(array_unique(array_filter(array_column($materials, 'document_id'), 'is_string')));
        foreach (self::getMaterials((string)$bean->id) as $material) {
            if (in_array($material['document_id'], $documentIds, true)) {
                $documentIds = array_values(array_diff($documentIds, [$material['document_id']]));
                continue;
            }
            $unitDocument = BeanFactory::getBean('LMSCourseUnitDocuments', $material['id']);
            if ($unitDocument) $unitDocument->mark_deleted($material['id']);
        }

        foreach ($documentIds as $documentId) {
            $unitDocument = BeanFactory::newBean('LMSCourseUnitDocuments');
            $unitDocument->lmscourseunit_id = $bean->id;
            $unitDocument->document_id = $documentId;
            $unitDocument->completion_mode = self::MATERIAL;
            $unitDocument->save();
        }

        return true;
    }

    /**
     * the materials of a unit in their sequence
     * @param string $unitId
     * @return array<array{id: string, document_id: string, document_name: string}>
     */
    private static function getMaterials(string $unitId): array
    {
        if ($unitId === '') return [];

        $db = DBManagerFactory::getInstance();
        $result = $db->query("SELECT u.id, u.document_id, d.name document_name FROM lmscourseunitdocuments u INNER JOIN documents d ON d.id = u.document_id AND d.deleted = 0
            WHERE u.lmscourseunit_id = '{$db->quote($unitId)}' AND u.completion_mode = '" . self::MATERIAL . "' AND u.deleted = 0 ORDER BY u.documentsequence");
        $materials = [];
        while ($row = $db->fetchByAssoc($result)) {
            $materials[] = ['id' => $row['id'], 'document_id' => $row['document_id'], 'document_name' => html_entity_decode((string)$row['document_name'])];
        }

        return $materials;
    }
}
