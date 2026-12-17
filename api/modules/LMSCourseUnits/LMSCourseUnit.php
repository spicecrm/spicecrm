<?php
/***** SPICE-HEADER-SPACEHOLDER *****/

namespace SpiceCRM\modules\LMSCourseUnits;

use SpiceCRM\includes\ErrorHandlers\Exception;
use SpiceCRM\includes\SpiceBeans\BeanFactory;
use SpiceCRM\includes\SpiceBeans\SpiceBean;
use SpiceCRM\includes\SpiceDictionary\database\DBManagerFactory;
use SpiceCRM\modules\LMSEnrollments\LMSEnrollmentCompletion;
use SpiceCRM\modules\LMSUnitProgress\LMSUnitProgress;

/**
 * one step of a course: a new unit goes to the end of its course; saving a unit re-evaluates the open enrollments of the course and derives its delivery type
 */
class LMSCourseUnit extends SpiceBean
{
    /**
     * read the records from the database, not from the bean cache, which still holds them as they were before a save
     */
    private const FRESH = ['forceRetrieve' => true, 'encode' => false];

    /**
     * puts a unit without a sequence at the end of its course, saves it, then re-evaluates the open enrollments of the course and derives its delivery type
     * @param bool $check_notify
     * @param bool $fts_index_bean
     * @return string the id of the unit
     * @throws Exception when a unit progress, an enrollment or the course cannot be saved
     */
    public function save($check_notify = false, $fts_index_bean = true)
    {
        $this->fillSequence();
        $id = parent::save($check_notify, $fts_index_bean);

        $course = !empty($this->lmscourse_id) ? BeanFactory::getBean('LMSCourses', $this->lmscourse_id, self::FRESH) : false;
        if ($course) {
            $this->evaluateOpenEnrollments($course);
            self::deriveDeliveryType($course);
        }

        return $id;
    }

    /**
     * the next place in the course for a unit without a sequence
     * @return void
     */
    private function fillSequence(): void
    {
        if (($this->unitsequence !== null && $this->unitsequence !== '') || empty($this->lmscourse_id)) return;

        $db = DBManagerFactory::getInstance();
        $last = $db->fetchByAssoc($db->limitQuery("SELECT unitsequence FROM lmscourseunits WHERE lmscourse_id = '{$db->quote($this->lmscourse_id)}' AND deleted = 0 AND id <> '{$db->quote((string)$this->id)}' ORDER BY unitsequence DESC", 0, 1));
        $this->unitsequence = ((int)($last['unitsequence'] ?? 0)) + 1;
    }

    /**
     * re-evaluates the open enrollments of a course, so they get a progress for a new unit and a classroom unit follows its required sessions
     * @param SpiceBean $course
     * @return void
     * @throws Exception when a unit progress or an enrollment cannot be saved
     */
    private function evaluateOpenEnrollments(SpiceBean $course): void
    {
        $db = DBManagerFactory::getInstance();
        $result = $db->query("SELECT id FROM lmsenrollments WHERE lmscourse_id = '{$db->quote($course->id)}' AND deleted = 0 AND status IN ('enrolled', 'in_progress')");
        while ($row = $db->fetchByAssoc($result)) {
            if ($this->delivery === 'classroom') LMSUnitProgress::updateClassroomProgress($row['id'], $this->id);
            $enrollment = BeanFactory::getBean('LMSEnrollments', $row['id'], self::FRESH);
            if ($enrollment) LMSEnrollmentCompletion::evaluate($enrollment);
        }
    }

    /**
     * sets the delivery type of a course from the deliveries of its units: one delivery, or blended when they differ; assessments do not count
     * @param SpiceBean $course
     * @return void
     * @throws Exception when the course cannot be saved
     */
    private static function deriveDeliveryType(SpiceBean $course): void
    {
        $db = DBManagerFactory::getInstance();
        $deliveries = [];
        $result = $db->query("SELECT DISTINCT delivery FROM lmscourseunits WHERE lmscourse_id = '{$db->quote($course->id)}' AND deleted = 0 AND delivery NOT IN ('skill_assessment', 'questionnaire')");
        while ($row = $db->fetchByAssoc($result)) {
            $deliveries[] = ['online_lti' => 'online', 'classroom' => 'classroom', 'self_study' => 'selfstudy'][$row['delivery']] ?? $row['delivery'];
        }

        $deliveryType = count(array_unique($deliveries)) > 1 ? 'blended' : ($deliveries[0] ?? null);
        if ($deliveryType === $course->delivery_type) return;

        $course->delivery_type = $deliveryType;
        $course->save();
    }
}
