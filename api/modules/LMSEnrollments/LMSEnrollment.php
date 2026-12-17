<?php
/***** SPICE-HEADER-SPACEHOLDER *****/

namespace SpiceCRM\modules\LMSEnrollments;

use SpiceCRM\includes\ErrorHandlers\Exception;
use SpiceCRM\includes\SpiceBeans\BeanFactory;
use SpiceCRM\includes\SpiceBeans\SpiceBean;
use SpiceCRM\includes\SpiceDictionary\database\DBManagerFactory;
use SpiceCRM\includes\TimeDate;

/**
 * one participant in one course, one run: gets its running number, dates and name on save, then sets up and re-evaluates its unit progress and grants the skills of the course once completed
 */
class LMSEnrollment extends SpiceBean
{
    /**
     * fills number, dates and name, saves the enrollment, then re-evaluates it and grants the skills of the course when it changed to completed
     * @param bool $check_notify
     * @param bool $fts_index_bean
     * @return string the id of the enrollment
     * @throws Exception when a unit progress, the enrollment or a granted skill cannot be saved
     */
    public function save($check_notify = false, $fts_index_bean = true)
    {
        $this->fillNumber();
        $this->fillDates();
        $this->fillName();
        $isCompleting = $this->status === 'completed' && ($this->fetched_row['status'] ?? null) !== 'completed';
        if ($isCompleting && empty($this->date_completed)) $this->date_completed = TimeDate::getInstance()->nowDbDate();

        $id = parent::save($check_notify, $fts_index_bean);

        LMSEnrollmentCompletion::evaluate($this);
        if ($isCompleting) LMSSkillGrant::apply($this);

        return $id;
    }

    /**
     * the running number per participant and course and the link to the previous enrollment, for a new enrollment
     * @return void
     */
    private function fillNumber(): void
    {
        if (!empty($this->enrollment_no) || empty($this->lmscourse_id) || empty($this->parent_id)) return;

        $db = DBManagerFactory::getInstance();
        $previous = $db->fetchByAssoc($db->limitQuery("SELECT id, enrollment_no FROM lmsenrollments WHERE lmscourse_id = '{$db->quote($this->lmscourse_id)}' AND parent_id = '{$db->quote($this->parent_id)}'
            AND deleted = 0 AND id <> '{$db->quote((string)$this->id)}' ORDER BY enrollment_no DESC", 0, 1));
        $this->enrollment_no = ((int)($previous['enrollment_no'] ?? 0)) + 1;
        if ($previous && empty($this->previous_enrollment_id)) $this->previous_enrollment_id = $previous['id'];
    }

    /**
     * the date of the invitation and of the enrollment, set once when the status reaches them
     * @return void
     */
    private function fillDates(): void
    {
        $today = TimeDate::getInstance()->nowDbDate();
        if ($this->status === 'invited' && empty($this->date_invited)) $this->date_invited = $today;
        if (in_array($this->status, ['enrolled', 'in_progress', 'completed'], true) && empty($this->date_enrolled)) $this->date_enrolled = $today;
    }

    /**
     * the name of the enrollment: the participant and the running number
     * @return void
     */
    private function fillName(): void
    {
        $participant = !empty($this->parent_id) ? BeanFactory::getBean($this->parent_type, $this->parent_id, ['encode' => false]) : false;
        $this->name = trim(($participant ? $participant->get_summary_text() : (string)$this->parent_name) . ' · #' . $this->enrollment_no);
    }
}
