<?php
/***** SPICE-HEADER-SPACEHOLDER *****/

namespace SpiceCRM\modules\LMSCourseUnitDocuments;

use SpiceCRM\includes\SpiceBeans\BeanFactory;
use SpiceCRM\includes\SpiceBeans\SpiceBean;
use SpiceCRM\includes\SpiceDictionary\database\DBManagerFactory;

/**
 * the link of a unit to a document in Document Management: named after its document, a new one placed at the end of its unit
 */
class LMSCourseUnitDocument extends SpiceBean
{
    /**
     * names the unit document after its document and puts a new one at the end of its unit, then saves it
     * @param bool $check_notify
     * @param bool $fts_index_bean
     * @return string the id of the unit document
     */
    public function save($check_notify = false, $fts_index_bean = true)
    {
        $this->fillName();
        $this->fillSequence();
        return parent::save($check_notify, $fts_index_bean);
    }

    /**
     * the name of the linked document
     * @return void
     */
    private function fillName(): void
    {
        $document = !empty($this->document_id) ? BeanFactory::getBean('Documents', $this->document_id, ['encode' => false]) : false;
        if ($document) $this->name = $document->name;
    }

    /**
     * the next place in the unit for a unit document without a sequence
     * @return void
     */
    private function fillSequence(): void
    {
        if (($this->documentsequence !== null && $this->documentsequence !== '') || empty($this->lmscourseunit_id)) return;

        $db = DBManagerFactory::getInstance();
        $row = $db->fetchByAssoc($db->limitQuery("SELECT documentsequence FROM lmscourseunitdocuments WHERE lmscourseunit_id = '{$db->quote($this->lmscourseunit_id)}' AND deleted = 0 ORDER BY documentsequence DESC", 0, 1));
        $this->documentsequence = ((int)($row['documentsequence'] ?? 0)) + 1;
    }
}
