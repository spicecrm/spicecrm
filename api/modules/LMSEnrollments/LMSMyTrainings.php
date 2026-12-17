<?php
/***** SPICE-HEADER-SPACEHOLDER *****/

namespace SpiceCRM\modules\LMSEnrollments;

use DateInterval;
use SpiceCRM\includes\authentication\AuthenticationController;
use SpiceCRM\includes\ErrorHandlers\Exception;
use SpiceCRM\includes\SpiceBeans\BeanFactory;
use SpiceCRM\includes\SpiceBeans\SpiceBean;
use SpiceCRM\includes\SpiceDictionary\database\DBManagerFactory;
use SpiceCRM\includes\TimeDate;

/**
 * the learning of the current user: the open enrollments with their units and the next step of each, and the skills the user holds
 */
class LMSMyTrainings
{
    /**
     * how long before the start of a session the check-in opens
     */
    private const CHECKIN_OPENS_BEFORE = 'PT30M';

    /**
     * the sessions offered for booking per unit
     */
    private const BOOKABLE_SESSIONS = 3;

    /**
     * the enrollments of the current user (requested, invited, active and completed) with their units and the next step, the skills of the user and the courses the user can enroll in
     * @return array{enrollments: array<int, array>, skills: array<int, array>, available: array<int, array>}
     * @throws Exception when the skill levels cannot be read
     */
    public static function getMine(): array
    {
        $user = AuthenticationController::getInstance()->getCurrentUser();
        if (empty($user->parent_id)) return ['enrollments' => [], 'skills' => [], 'available' => []];

        $enrollments = [];
        foreach (self::getOpenEnrollments($user->parent_type, $user->parent_id) as $enrollment) {
            $enrollments[] = self::describeEnrollment($enrollment);
        }

        return ['enrollments' => $enrollments, 'skills' => self::getSkills($user->parent_type, $user->parent_id), 'available' => LMSSelfEnrollment::getAvailableCourses()];
    }

    /**
     * the enrollments of a participant that are requested, invited, enrolled, in progress or completed, the one due first first
     * @param string $parentType
     * @param string $parentId
     * @return SpiceBean[]
     */
    private static function getOpenEnrollments(string $parentType, string $parentId): array
    {
        $db = DBManagerFactory::getInstance();
        $result = $db->query("SELECT id FROM lmsenrollments WHERE parent_type = '{$db->quote($parentType)}' AND parent_id = '{$db->quote($parentId)}' AND deleted = 0
            AND status IN ('requested', 'invited', 'enrolled', 'in_progress', 'completed') ORDER BY date_due, date_enrolled");
        $enrollments = [];
        while ($row = $db->fetchByAssoc($result)) {
            $enrollment = BeanFactory::getBean('LMSEnrollments', $row['id'], ['encode' => false]);
            if ($enrollment) $enrollments[] = $enrollment;
        }

        return $enrollments;
    }

    /**
     * an enrollment with its course, its units in sequence, the session of today, the next step and the sessions it can book
     * @param SpiceBean $enrollment
     * @return array
     */
    private static function describeEnrollment(SpiceBean $enrollment): array
    {
        $units = self::describeUnits($enrollment);
        $todaySession = self::getTodaySession($units);
        $current = current(array_filter($units, fn(array $unit): bool => !in_array($unit['status'], ['completed', 'locked'], true))) ?: null;
        $today = TimeDate::getInstance()->nowDbDate();

        return [
            'id' => $enrollment->id,
            'name' => (string)$enrollment->name,
            'courseId' => $enrollment->lmscourse_id,
            'courseName' => (string)$enrollment->lmscourse_name,
            'enrollmentNo' => (int)$enrollment->enrollment_no,
            'status' => (string)$enrollment->status,
            'dateCompleted' => $enrollment->date_completed ?: null,
            'dateDue' => $enrollment->date_due ?: null,
            'isOverdue' => !empty($enrollment->date_due) && $enrollment->date_due < $today,
            'units' => $units,
            'currentProgressId' => $current['progressId'] ?? null,
            'todaySession' => $todaySession,
            'action' => self::getAction($units, $todaySession),
        ];
    }

    /**
     * the units of an enrollment in sequence with their progress and what their delivery needs
     * @param SpiceBean $enrollment
     * @return array<int, array>
     */
    private static function describeUnits(SpiceBean $enrollment): array
    {
        $db = DBManagerFactory::getInstance();
        $result = $db->query("SELECT p.id progress_id, u.id unit_id FROM lmsunitprogress p INNER JOIN lmscourseunits u ON u.id = p.lmscourseunit_id AND u.deleted = 0
            WHERE p.lmsenrollment_id = '{$db->quote($enrollment->id)}' AND p.deleted = 0 ORDER BY u.unitsequence, u.name");
        $units = [];
        while ($row = $db->fetchByAssoc($result)) {
            $progress = BeanFactory::getBean('LMSUnitProgress', $row['progress_id'], ['encode' => false]);
            $unit = BeanFactory::getBean('LMSCourseUnits', $row['unit_id'], ['encode' => false]);
            if (!$progress || !$unit) continue;

            $units[] = self::describeUnit($enrollment, $progress, $unit, count($units) + 1);
        }

        return $units;
    }

    /**
     * a unit of an enrollment with its progress, and per delivery its sessions, documents or attempts
     * @param SpiceBean $enrollment
     * @param SpiceBean $progress
     * @param SpiceBean $unit
     * @param int $sequence the place of the unit in the course
     * @return array
     */
    private static function describeUnit(SpiceBean $enrollment, SpiceBean $progress, SpiceBean $unit, int $sequence): array
    {
        $description = [
            'progressId' => $progress->id, 'unitId' => $unit->id, 'sequence' => $sequence, 'name' => (string)$unit->name, 'delivery' => (string)$unit->delivery,
            'isMandatory' => (bool)$unit->mandatory, 'status' => (string)$progress->status, 'dateCompleted' => $progress->date_completed ?: null,
            'isLaunchedInWindow' => $unit->ltilaunchmode === 'window',
            'checkinMode' => (string)$unit->checkin_mode, 'requiredSessions' => max(1, (int)$unit->required_sessions),
            'sessions' => [], 'documents' => [], 'attempts' => self::countAttempts((string)$progress->id),
        ];
        if ($unit->delivery === 'classroom') $description['sessions'] = self::getUnitSessions($enrollment, $unit);
        if ($unit->delivery === 'self_study') {
            $description['documents'] = array_map(fn(array $document): array => ['id' => $document['id'], 'name' => $document['name'], 'isConfirmed' => !empty($document['confirmedAt'])],
                LMSSelfStudyHandler::getParticipantDocuments($progress, $enrollment));
        }

        return $description;
    }

    /**
     * the sessions of a classroom unit the enrollment holds a seat of, and those open for enrollment still to come, with seats and trainer
     * @param SpiceBean $enrollment
     * @param SpiceBean $unit
     * @return array<int, array>
     */
    private static function getUnitSessions(SpiceBean $enrollment, SpiceBean $unit): array
    {
        $db = DBManagerFactory::getInstance();
        $now = TimeDate::getInstance()->nowDb();
        $result = $db->query("SELECT s.id, s.name, s.date_start, s.date_end, s.location, s.capacity, s.booked, s.status, s.trainer_id, a.status attendance
            FROM lmscoursesessions s LEFT JOIN lmssessionattendances a ON a.lmscoursesession_id = s.id AND a.lmsenrollment_id = '{$db->quote($enrollment->id)}' AND a.deleted = 0 AND a.status IN ('booked', 'attended', 'completed')
            WHERE s.lmscourseunit_id = '{$db->quote($unit->id)}' AND s.deleted = 0 AND s.status NOT IN ('cancelled', 'called_off')
            AND (a.id IS NOT NULL OR (s.status = 'open_for_enrollment' AND s.date_end > '$now')) ORDER BY s.date_start");
        $sessions = [];
        while ($row = $db->fetchByAssoc($result)) {
            $trainer = !empty($row['trainer_id']) ? BeanFactory::getBean('Users', $row['trainer_id'], ['encode' => false]) : false;
            $sessions[] = [
                'id' => $row['id'], 'dateStart' => $row['date_start'], 'dateEnd' => $row['date_end'], 'location' => (string)$row['location'],
                'trainer' => $trainer ? (string)$trainer->full_name : '', 'capacity' => (int)$row['capacity'], 'booked' => (int)$row['booked'],
                'attendance' => $row['attendance'] ?: null, 'isBookable' => $row['status'] === 'open_for_enrollment' && (int)$row['booked'] < (int)$row['capacity'],
            ];
        }

        return $sessions;
    }

    /**
     * the booked session of today whose check-in is open now, with its unit and its place among the sessions of the unit
     * @param array<int, array> $units
     * @return array|null
     */
    private static function getTodaySession(array $units): ?array
    {
        $timeDate = TimeDate::getInstance();
        $now = $timeDate->getNow();
        foreach ($units as $unit) {
            $held = array_values(array_filter($unit['sessions'], fn(array $session): bool => !empty($session['attendance'])));
            foreach ($held as $index => $session) {
                $opens = $timeDate->fromDb($session['dateStart'])->sub(new DateInterval(self::CHECKIN_OPENS_BEFORE));
                if ($session['attendance'] !== 'booked' || $now < $opens || $now > $timeDate->fromDb($session['dateEnd'])) continue;

                return $session + ['unitName' => $unit['name'], 'unitSequence' => $unit['sequence'], 'number' => $index + 1, 'count' => $unit['requiredSessions'],
                                   'canCheckIn' => $unit['checkinMode'] !== 'trainer_only'];
            }
        }

        return null;
    }

    /**
     * the next step of the participant in the priority of the design: check in, continue an online unit, read a document, take the assessment, book a session
     * @param array<int, array> $units
     * @param array|null $todaySession
     * @return array{type: string, progressId: ?string, unitId: ?string, sessionId: ?string}|null
     */
    private static function getAction(array $units, ?array $todaySession): ?array
    {
        if ($todaySession && $todaySession['canCheckIn']) return ['type' => 'checkin', 'progressId' => null, 'unitId' => null, 'sessionId' => $todaySession['id']];

        $open = array_filter($units, fn(array $unit): bool => !in_array($unit['status'], ['locked', 'completed'], true));
        foreach (['online_lti' => 'launch', 'self_study' => 'read', 'skill_assessment' => 'assessment', 'questionnaire' => 'questionnaire'] as $delivery => $type) {
            $unit = current(array_filter($open, fn(array $candidate): bool => $candidate['delivery'] === $delivery));
            if ($unit) return ['type' => $type, 'progressId' => $unit['progressId'], 'unitId' => $unit['unitId'], 'sessionId' => null];
        }

        $classroom = current(array_filter($open, fn(array $unit): bool => $unit['delivery'] === 'classroom'
            && count(array_filter($unit['sessions'], fn(array $session): bool => !empty($session['attendance']))) < $unit['requiredSessions']));
        return $classroom ? ['type' => 'book', 'progressId' => $classroom['progressId'], 'unitId' => $classroom['unitId'], 'sessionId' => null] : null;
    }

    /**
     * the submitted attempts at the assessment of a unit progress
     * @param string $progressId
     * @return int
     */
    private static function countAttempts(string $progressId): int
    {
        $db = DBManagerFactory::getInstance();
        return (int)$db->getOne("SELECT count(id) FROM skillassessments WHERE parent_type = '" . LMSSkillAssessmentHandler::PARENT . "' AND parent_id = '{$db->quote($progressId)}' AND date_submitted IS NOT NULL AND deleted = 0");
    }

    /**
     * the skills of a person with their level, its place among the levels, and their expiry
     * @param string $parentType
     * @param string $parentId
     * @return array<int, array{name: string, level: string, levelNumber: int, validUntil: ?string}>
     * @throws Exception when the skill levels cannot be read
     */
    private static function getSkills(string $parentType, string $parentId): array
    {
        $db = DBManagerFactory::getInstance();
        $levels = LMSSkillGrant::getLevels();
        $result = $db->query("SELECT s.skill_level, s.date_end, s.hcmskilltypecategory_id1 c1, s.hcmskilltypecategory_id2 c2, s.hcmskilltypecategory_id3 c3, s.hcmskilltypecategory_id4 c4
            FROM hcmskills s WHERE s.parent_type = '{$db->quote($parentType)}' AND s.parent_id = '{$db->quote($parentId)}' AND s.deleted = 0");
        $skills = [];
        while ($row = $db->fetchByAssoc($result)) {
            $keys = array_values(array_filter([$row['c1'], $row['c2'], $row['c3'], $row['c4']]));
            $node = $keys ? $db->fetchByAssoc($db->limitQuery("SELECT n.node_name FROM syscategorytreenodes n INNER JOIN syscategorytreelinks l ON l.syscategorytree_id = n.syscategorytree_id
                WHERE l.module_field = 'hcmskilltypecategory' AND n.node_key = '{$db->quote(end($keys))}' AND n.deleted = 0", 0, 1)) : null;
            $index = array_search((string)$row['skill_level'], $levels, true);
            $skills[] = ['name' => (string)($node['node_name'] ?? ''), 'level' => (string)$row['skill_level'], 'levelNumber' => $index === false ? 0 : $index + 1,
                         'validUntil' => !empty($row['date_end']) ? substr($row['date_end'], 0, 10) : null];
        }
        usort($skills, fn(array $a, array $b): int => strcmp($a['validUntil'] ?? '9999', $b['validUntil'] ?? '9999'));

        return $skills;
    }
}
