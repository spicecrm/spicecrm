<?php
/***** SPICE-HEADER-SPACEHOLDER *****/

namespace SpiceCRM\modules\LMSUnitProgress;

use SpiceCRM\includes\ErrorHandlers\Exception;
use SpiceCRM\includes\SpiceBeans\BeanFactory;
use SpiceCRM\includes\SpiceBeans\SpiceBean;
use SpiceCRM\includes\SpiceDictionary\database\DBManagerFactory;
use SpiceCRM\includes\TimeDate;
use SpiceCRM\modules\LMSEnrollments\LMSEnrollmentCompletion;

/**
 * the progress of one unit within one enrollment: dated when it closes, re-evaluates its enrollment on save; a classroom unit follows the attendances of its sessions
 */
class LMSUnitProgress extends SpiceBean
{
    /**
     * read the records from the database, not from the bean cache, which still holds them as they were before a save
     */
    private const FRESH = ['forceRetrieve' => true, 'encode' => false];

    /**
     * dates a completed or failed progress without a completion date, saves it, then re-evaluates its enrollment
     * @param bool $check_notify
     * @param bool $fts_index_bean
     * @return string the id of the progress
     * @throws Exception when a unit progress or the enrollment cannot be saved
     */
    public function save($check_notify = false, $fts_index_bean = true)
    {
        if (in_array($this->status, ['completed', 'failed'], true) && empty($this->date_completed)) {
            $this->date_completed = TimeDate::getInstance()->nowDbDate();
        }

        $id = parent::save($check_notify, $fts_index_bean);

        $enrollment = !empty($this->lmsenrollment_id) ? BeanFactory::getBean('LMSEnrollments', $this->lmsenrollment_id, self::FRESH) : false;
        if ($enrollment) LMSEnrollmentCompletion::evaluate($enrollment);

        return $id;
    }

    /**
     * sets the status, the booking date and the completion date of the progress of a classroom unit of an enrollment from its attendances; a correction of the trainer can reopen a completed unit
     * @param string $enrollmentId
     * @param string|null $unitId
     * @return void
     * @throws Exception when the unit progress or the enrollment cannot be saved
     */
    public static function updateClassroomProgress(string $enrollmentId, ?string $unitId): void
    {
        $unit = !empty($unitId) ? BeanFactory::getBean('LMSCourseUnits', $unitId, self::FRESH) : false;
        if (!$unit) return;

        $db = DBManagerFactory::getInstance();
        $progressRow = $db->fetchByAssoc($db->query("SELECT id FROM lmsunitprogress WHERE lmsenrollment_id = '{$db->quote($enrollmentId)}' AND lmscourseunit_id = '{$db->quote($unit->id)}' AND deleted = 0"));
        $progress = $progressRow ? BeanFactory::getBean('LMSUnitProgress', $progressRow['id'], self::FRESH) : false;
        if (!$progress || $progress->status === 'locked') return;

        $counts = self::countAttendances($enrollmentId, $unit->id);
        $status = self::getClassroomStatus($counts, max(1, (int)$unit->required_sessions));
        if ($status === $progress->status) return;

        $timeDate = TimeDate::getInstance();
        $progress->status = $status;
        if (array_sum($counts) > 0 && empty($progress->date_booked)) $progress->date_booked = $timeDate->nowDbDate();
        if ($status === 'open') $progress->date_booked = '';
        if ($counts['attended'] + $counts['completed'] > 0 && empty($progress->date_started)) $progress->date_started = $timeDate->nowDb();
        $progress->date_completed = $status === 'completed' ? $timeDate->nowDbDate() : '';
        $progress->save();
    }

    /**
     * the status of a classroom unit from its attendances: completed once the trainer completed the required sessions, in progress after the first check-in, booked while sessions are only booked, open otherwise
     * @param array{booked: int, attended: int, completed: int} $counts
     * @param int $requiredSessions
     * @return string
     */
    private static function getClassroomStatus(array $counts, int $requiredSessions): string
    {
        if ($counts['completed'] >= $requiredSessions) return 'completed';
        if ($counts['attended'] + $counts['completed'] > 0) return 'in_progress';
        return $counts['booked'] > 0 ? 'booked' : 'open';
    }

    /**
     * the booked, the attended and the completed sessions of an enrollment for a unit
     * @param string $enrollmentId
     * @param string $unitId
     * @return array{booked: int, attended: int, completed: int}
     */
    private static function countAttendances(string $enrollmentId, string $unitId): array
    {
        $db = DBManagerFactory::getInstance();
        $counts = ['booked' => 0, 'attended' => 0, 'completed' => 0];
        $result = $db->query("SELECT a.status, count(a.id) attendances FROM lmssessionattendances a INNER JOIN lmscoursesessions s ON s.id = a.lmscoursesession_id AND s.deleted = 0
            WHERE a.lmsenrollment_id = '{$db->quote($enrollmentId)}' AND s.lmscourseunit_id = '{$db->quote($unitId)}' AND a.deleted = 0 AND a.status IN ('booked', 'attended', 'completed') GROUP BY a.status");
        while ($row = $db->fetchByAssoc($result)) {
            $counts[$row['status']] = (int)$row['attendances'];
        }

        return $counts;
    }
}
