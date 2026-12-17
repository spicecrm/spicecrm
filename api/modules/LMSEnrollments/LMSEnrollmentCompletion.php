<?php
/***** SPICE-HEADER-SPACEHOLDER *****/

namespace SpiceCRM\modules\LMSEnrollments;

use SpiceCRM\includes\ErrorHandlers\Exception;
use SpiceCRM\includes\SpiceBeans\BeanFactory;
use SpiceCRM\includes\SpiceBeans\SpiceBean;
use SpiceCRM\includes\SpiceDictionary\database\DBManagerFactory;
use SpiceCRM\includes\TimeDate;

/**
 * the completion engine of an enrollment: keeps one unit progress per unit, unlocks the units in sequence when the course enforces it, and sets the enrollment in progress or completed
 */
class LMSEnrollmentCompletion
{
    /**
     * read the records from the database, not from the bean cache, which still holds them as they were before a save
     */
    private const FRESH = ['forceRetrieve' => true, 'encode' => false];

    /**
     * the enrollments being evaluated, so the progress saved by an evaluation does not start another one
     * @var array<string, bool>
     */
    private static array $evaluating = [];

    /**
     * re-evaluates an enrollment; an invited, closed or completed enrollment only gets its progress summary refreshed
     * @param SpiceBean $enrollment
     * @return void
     * @throws Exception when a unit progress or the enrollment cannot be saved
     */
    public static function evaluate(SpiceBean $enrollment): void
    {
        if (isset(self::$evaluating[$enrollment->id])) return;

        self::$evaluating[$enrollment->id] = true;
        try {
            if (in_array($enrollment->status, ['enrolled', 'in_progress'], true)) {
                self::evaluateUnits($enrollment);
            } else {
                self::saveSummary($enrollment, self::getSummary($enrollment), false);
            }
        } finally {
            unset(self::$evaluating[$enrollment->id]);
        }
    }

    /**
     * the statuses of the unit progress of an enrollment in the sequence of the units, as kept in the progress summary of the enrollment
     * @param SpiceBean $enrollment
     * @return string the statuses as JSON list
     */
    private static function getSummary(SpiceBean $enrollment): string
    {
        $db = DBManagerFactory::getInstance();
        $result = $db->query("SELECT p.status FROM lmsunitprogress p INNER JOIN lmscourseunits u ON u.id = p.lmscourseunit_id AND u.deleted = 0
            WHERE p.lmsenrollment_id = '{$db->quote($enrollment->id)}' AND p.deleted = 0 ORDER BY u.unitsequence, u.name");
        $statuses = [];
        while ($row = $db->fetchByAssoc($result)) {
            $statuses[] = $row['status'];
        }

        return json_encode($statuses);
    }

    /**
     * stores the progress summary on the enrollment, saving it when the summary changed or when a status change is due anyway
     * @param SpiceBean $enrollment
     * @param string $summary
     * @param bool $isDirty true when the enrollment has to be saved anyway
     * @return void
     * @throws Exception when the enrollment cannot be saved
     */
    private static function saveSummary(SpiceBean $enrollment, string $summary, bool $isDirty): void
    {
        if ($summary === (string)$enrollment->unitprogress && !$isDirty) return;

        $enrollment->unitprogress = $summary;
        $enrollment->save();
    }

    /**
     * creates the missing unit progress, unlocks what is due and closes the enrollment when every mandatory unit is completed
     * @param SpiceBean $enrollment
     * @return void
     * @throws Exception when a unit progress or the enrollment cannot be saved
     */
    private static function evaluateUnits(SpiceBean $enrollment): void
    {
        $course = BeanFactory::getBean('LMSCourses', $enrollment->lmscourse_id, self::FRESH);
        if (!$course) return;

        $units = self::getUnits($course->id);
        $progressByUnit = self::getProgressByUnit($enrollment, $units);
        $isStarted = false;
        $isComplete = true;
        $previousDone = true;
        foreach ($units as $unit) {
            $progress = $progressByUnit[$unit->id];
            $isDone = $progress->status === 'completed';
            $isUnlocked = !$course->enforce_sequence || $previousDone;
            if ($progress->status === 'locked' && $isUnlocked) {
                $progress->status = 'open';
                $progress->save();
            }

            $isStarted = $isStarted || in_array($progress->status, ['booked', 'in_progress', 'completed', 'failed'], true);
            if ($unit->mandatory) {
                $isComplete = $isComplete && $isDone;
                $previousDone = $previousDone && $isDone;
            }
        }

        self::updateEnrollmentStatus($enrollment, $isStarted, $isComplete && !empty($units));
    }

    /**
     * sets the enrollment in progress once a unit is started and completed with the date once every mandatory unit is completed, and refreshes its progress summary
     * @param SpiceBean $enrollment
     * @param bool $isStarted
     * @param bool $isComplete
     * @return void
     * @throws Exception when the enrollment cannot be saved
     */
    private static function updateEnrollmentStatus(SpiceBean $enrollment, bool $isStarted, bool $isComplete): void
    {
        $status = $isComplete ? 'completed' : ($isStarted ? 'in_progress' : $enrollment->status);
        $isChanged = $status !== $enrollment->status;
        if ($isChanged) {
            $enrollment->status = $status;
            if ($isComplete) $enrollment->date_completed = TimeDate::getInstance()->nowDbDate();
        }
        self::saveSummary($enrollment, self::getSummary($enrollment), $isChanged);
    }

    /**
     * the units of a course in their sequence
     * @param string $courseId
     * @return SpiceBean[]
     */
    private static function getUnits(string $courseId): array
    {
        $db = DBManagerFactory::getInstance();
        $result = $db->query("SELECT id FROM lmscourseunits WHERE lmscourse_id = '{$db->quote($courseId)}' AND deleted = 0 ORDER BY unitsequence, name");
        $units = [];
        while ($row = $db->fetchByAssoc($result)) {
            $unit = BeanFactory::getBean('LMSCourseUnits', $row['id'], self::FRESH);
            if ($unit) $units[] = $unit;
        }

        return $units;
    }

    /**
     * the unit progress of the enrollment per unit id; a missing one is created locked
     * @param SpiceBean $enrollment
     * @param SpiceBean[] $units
     * @return array<string, SpiceBean>
     * @throws Exception when a new unit progress cannot be saved
     */
    private static function getProgressByUnit(SpiceBean $enrollment, array $units): array
    {
        $db = DBManagerFactory::getInstance();
        $result = $db->query("SELECT id, lmscourseunit_id FROM lmsunitprogress WHERE lmsenrollment_id = '{$db->quote($enrollment->id)}' AND deleted = 0");
        $progressByUnit = [];
        while ($row = $db->fetchByAssoc($result)) {
            $progress = BeanFactory::getBean('LMSUnitProgress', $row['id'], self::FRESH);
            if ($progress) $progressByUnit[$row['lmscourseunit_id']] = $progress;
        }

        foreach ($units as $unit) {
            if (isset($progressByUnit[$unit->id])) continue;

            $progress = BeanFactory::newBean('LMSUnitProgress');
            $progress->name = $unit->name;
            $progress->lmsenrollment_id = $enrollment->id;
            $progress->lmscourseunit_id = $unit->id;
            $progress->status = 'locked';
            $progress->save();
            $progressByUnit[$unit->id] = $progress;
        }

        return $progressByUnit;
    }
}
