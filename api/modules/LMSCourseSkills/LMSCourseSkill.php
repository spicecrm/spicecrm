<?php
/***** SPICE-HEADER-SPACEHOLDER *****/

namespace SpiceCRM\modules\LMSCourseSkills;

use SpiceCRM\includes\SpiceBeans\SpiceBean;
use SpiceCRM\includes\SpiceDictionary\database\DBManagerFactory;
use SpiceCRM\modules\LMSEnrollments\LMSSkillGrant;

/**
 * a skill a course grants on completion, with level and validity extension; named after its node in the skill tree
 */
class LMSCourseSkill extends SpiceBean
{
    /**
     * names the granted skill after its node in the skill tree, then saves it
     * @param bool $check_notify
     * @param bool $fts_index_bean
     * @return string the id of the granted skill
     */
    public function save($check_notify = false, $fts_index_bean = true)
    {
        $this->fillName();
        return parent::save($check_notify, $fts_index_bean);
    }

    /**
     * the name of the node of the skill tree the granted skill points to
     * @return void
     */
    private function fillName(): void
    {
        $nodeKey = LMSSkillGrant::getNodeKey($this);
        if (!$nodeKey) return;

        $db = DBManagerFactory::getInstance();
        $row = $db->fetchByAssoc($db->query("SELECT n.node_name FROM syscategorytreenodes n INNER JOIN syscategorytreelinks l ON l.syscategorytree_id = n.syscategorytree_id
            INNER JOIN sysmodules m ON m.id = l.module_id WHERE m.module = '{$db->quote($this->_module)}' AND n.node_key = '{$db->quote($nodeKey)}' AND n.deleted = 0"));
        if ($row) $this->name = $row['node_name'];
    }
}
