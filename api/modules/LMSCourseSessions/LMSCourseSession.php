<?php
/***** SPICE-HEADER-SPACEHOLDER *****/

namespace SpiceCRM\modules\LMSCourseSessions;

use DateTimeZone;
use SpiceCRM\includes\authentication\AuthenticationController;
use SpiceCRM\includes\ErrorHandlers\Exception;
use SpiceCRM\includes\SpiceBeans\BeanFactory;
use SpiceCRM\includes\SpiceBeans\SpiceBean;
use SpiceCRM\includes\SpiceDictionary\database\DBManagerFactory;
use SpiceCRM\includes\TimeDate;

/**
 * a dated occurrence of a classroom unit: gets its course, capacity, check-in token and name from its unit, keeps the counter of its seats and completes its participations once it is completed
 */
class LMSCourseSession extends SpiceBean
{
    /**
     * read the records from the database, not from the bean cache, which still holds them as they were before a save
     */
    private const FRESH = ['forceRetrieve' => true, 'encode' => false];

    /**
     * fills course, capacity, check-in token and name from the unit, saves the session, then completes its participations when it changed to completed
     * @param bool $check_notify
     * @param bool $fts_index_bean
     * @return string the id of the session
     * @throws Exception when an attendance, a unit progress or an enrollment cannot be saved
     */
    public function save($check_notify = false, $fts_index_bean = true)
    {
        $this->fillFromUnit();
        $isCompleting = $this->status === 'completed' && ($this->fetched_row['status'] ?? null) !== 'completed';

        $id = parent::save($check_notify, $fts_index_bean);

        if ($isCompleting) $this->completeParticipations();
        return $id;
    }

    /**
     * sets the booked counter of a session to the attendances holding a seat
     * @param string $sessionId
     * @return void
     */
    public static function recountSeats(string $sessionId): void
    {
        $db = DBManagerFactory::getInstance();
        $row = $db->fetchByAssoc($db->query("SELECT count(id) seats FROM lmssessionattendances WHERE lmscoursesession_id = '{$db->quote($sessionId)}' AND deleted = 0 AND status IN ('booked', 'attended', 'completed')"));
        $db->query("UPDATE lmscoursesessions SET booked = " . (int)($row['seats'] ?? 0) . " WHERE id = '{$db->quote($sessionId)}'");
    }

    /**
     * the course, the capacity, the check-in token and the name of the session from its unit
     * @return void
     */
    private function fillFromUnit(): void
    {
        $unit = !empty($this->lmscourseunit_id) ? BeanFactory::getBean('LMSCourseUnits', $this->lmscourseunit_id, self::FRESH) : false;
        if ($unit) {
            $this->lmscourse_id = $unit->lmscourse_id;
            if ($this->capacity === null || $this->capacity === '') $this->capacity = $unit->default_capacity;
        }

        if (empty($this->checkin_token)) $this->checkin_token = bin2hex(random_bytes(16));
        if (empty($this->name) && $unit) {
            $start = !empty($this->date_start) ? TimeDate::getInstance()->fromDb($this->date_start)->setTimezone(self::getUserTimeZone()) : null;
            $this->name = trim($unit->name . ($start ? ' · ' . $start->format('Y-m-d H:i') : ''));
        }
    }

    /**
     * completes the participations of the session: checked-in participants are completed, which completes their classroom unit and unlocks the next one, booked participants without a check-in become no-shows
     * @return void
     * @throws Exception when an attendance, a unit progress or an enrollment cannot be saved
     */
    private function completeParticipations(): void
    {
        $db = DBManagerFactory::getInstance();
        $result = $db->query("SELECT id FROM lmssessionattendances WHERE lmscoursesession_id = '{$db->quote($this->id)}' AND deleted = 0 AND status IN ('booked', 'attended')");
        while ($row = $db->fetchByAssoc($result)) {
            $attendance = BeanFactory::getBean('LMSSessionAttendances', $row['id'], self::FRESH);
            if (!$attendance) continue;

            $attendance->status = $attendance->status === 'attended' ? 'completed' : 'no_show';
            $attendance->save();
        }
    }

    /**
     * the time zone of the current user, UTC when the user has none or an unknown one
     * @return DateTimeZone
     */
    private static function getUserTimeZone(): DateTimeZone
    {
        $timeZone = (string)AuthenticationController::getInstance()->getCurrentUser()->getPreference('timezone');
        try {
            return new DateTimeZone($timeZone ?: 'UTC');
        } catch (\Exception) {
            return new DateTimeZone('UTC');
        }
    }
}
