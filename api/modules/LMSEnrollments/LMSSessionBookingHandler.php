<?php
/***** SPICE-HEADER-SPACEHOLDER *****/

namespace SpiceCRM\modules\LMSEnrollments;

use DateInterval;
use SpiceCRM\includes\authentication\AuthenticationController;
use SpiceCRM\includes\ErrorHandlers\BadRequestException;
use SpiceCRM\includes\ErrorHandlers\ConflictException;
use SpiceCRM\includes\ErrorHandlers\Exception;
use SpiceCRM\includes\ErrorHandlers\ForbiddenException;
use SpiceCRM\includes\ErrorHandlers\NotFoundException;
use SpiceCRM\includes\SpiceBeans\BeanFactory;
use SpiceCRM\includes\SpiceBeans\SpiceBean;
use SpiceCRM\includes\SpiceDictionary\database\DBManagerFactory;
use SpiceCRM\includes\TimeDate;
use SpiceCRM\modules\SpiceACL\SpiceACL;

/**
 * books seats of classroom sessions up to their capacity and checks the participants in
 */
class LMSSessionBookingHandler
{
    /**
     * how long before the start of a session the check-in opens
     */
    private const CHECKIN_OPENS_BEFORE = 'PT30M';

    /**
     * books a seat of a session for an enrollment, as the participant or as a user who may create attendances
     * @param string $sessionId
     * @param string $enrollmentId
     * @return array{attendanceId: string, booked: int, capacity: int}
     * @throws NotFoundException when the session or the enrollment does not exist
     * @throws ForbiddenException when the current user is neither the participant nor allowed to create attendances
     * @throws BadRequestException when the session is not planned or over, or the enrollment or its unit cannot be booked
     * @throws ConflictException when the session is full
     * @throws Exception when the attendance cannot be saved
     */
    public static function book(string $sessionId, string $enrollmentId): array
    {
        $session = LMSEnrollmentAccess::getSession($sessionId);
        $enrollment = LMSEnrollmentAccess::getEnrollment($enrollmentId);
        if (!LMSEnrollmentAccess::isParticipant($enrollment) && !SpiceACL::getInstance()->checkAccess('LMSSessionAttendances', 'create')) {
            throw new ForbiddenException('only the participant can book the session');
        }

        self::checkBookable($session, $enrollment);
        $attendance = self::getAttendance($session->id, $enrollment->id);
        if ($attendance && in_array($attendance->status, ['booked', 'attended', 'completed'], true)) {
            throw new BadRequestException('the session is already booked');
        }

        $attendance = $attendance ?: BeanFactory::newBean('LMSSessionAttendances');

        self::takeSeat($session);
        $attendance->lmscoursesession_id = $session->id;
        $attendance->lmsenrollment_id = $enrollment->id;
        $attendance->status = 'booked';
        $attendance->booked_at = TimeDate::getInstance()->nowDb();
        $attendance->checkin_at = '';
        $attendance->checkin_method = '';
        $attendance->recorded_by = '';
        $attendance->save();

        $session = BeanFactory::getBean('LMSCourseSessions', $session->id, ['forceRetrieve' => true, 'encode' => false]);
        return ['attendanceId' => $attendance->id, 'booked' => (int)$session->booked, 'capacity' => (int)$session->capacity];
    }

    /**
     * checks the participant in for a booked session: with the token of the QR code, or in the app when the unit allows self check-in
     * @param string $sessionId
     * @param string|null $token the check-in token of the QR code
     * @return array{attendanceId: string, session: string, checkinAt: string}
     * @throws NotFoundException when the session or its unit does not exist
     * @throws ForbiddenException when the token is wrong or the unit only allows the trainer to check in
     * @throws BadRequestException when the check-in is not open or the current user has no booking for the session
     * @throws Exception when the attendance cannot be saved
     */
    public static function checkIn(string $sessionId, ?string $token): array
    {
        $session = LMSEnrollmentAccess::getSession($sessionId);
        $unit = LMSEnrollmentAccess::getUnit($session->lmscourseunit_id);
        if ($unit->checkin_mode === 'trainer_only') {
            throw new ForbiddenException('the trainer checks the participants in');
        }
        if (!empty($token) && !hash_equals((string)$session->checkin_token, $token)) {
            throw new ForbiddenException('the check-in code is not valid');
        }

        self::checkCheckinOpen($session);
        $attendance = self::getOwnAttendance($session->id);
        if ($attendance->status === 'booked') {
            $attendance->status = 'attended';
            $attendance->checkin_at = TimeDate::getInstance()->nowDb();
            $attendance->checkin_method = empty($token) ? 'app' : 'qr';
            $attendance->recorded_by = AuthenticationController::getInstance()->getCurrentUser()->id;
            $attendance->save();
        }

        return ['attendanceId' => $attendance->id, 'session' => (string)$session->name, 'checkinAt' => (string)$attendance->checkin_at];
    }

    /**
     * checks that a session open for enrollment that is not over can be booked for an enrollment of its course whose unit is open or in progress
     * @param SpiceBean $session
     * @param SpiceBean $enrollment
     * @return void
     * @throws BadRequestException when it cannot be booked
     */
    private static function checkBookable(SpiceBean $session, SpiceBean $enrollment): void
    {
        $now = TimeDate::getInstance()->getNow();
        if ($session->status !== 'open_for_enrollment' || TimeDate::getInstance()->fromDb($session->date_end) < $now) {
            throw new BadRequestException('the session cannot be booked any more');
        }
        if ($enrollment->lmscourse_id !== $session->lmscourse_id || !in_array($enrollment->status, ['enrolled', 'in_progress'], true)) {
            throw new BadRequestException('the enrollment cannot book this session');
        }

        $db = DBManagerFactory::getInstance();
        $progress = $db->fetchByAssoc($db->query("SELECT status FROM lmsunitprogress WHERE lmsenrollment_id = '{$db->quote($enrollment->id)}' AND lmscourseunit_id = '{$db->quote($session->lmscourseunit_id)}' AND deleted = 0"));
        if (!$progress || !in_array($progress['status'], ['open', 'booked', 'in_progress'], true)) {
            throw new BadRequestException('the unit of the session is locked or completed');
        }

        $unit = LMSEnrollmentAccess::getUnit($session->lmscourseunit_id);
        $seats = $db->fetchByAssoc($db->query("SELECT count(a.id) seats FROM lmssessionattendances a INNER JOIN lmscoursesessions s ON s.id = a.lmscoursesession_id AND s.deleted = 0
            WHERE a.lmsenrollment_id = '{$db->quote($enrollment->id)}' AND s.lmscourseunit_id = '{$db->quote($unit->id)}' AND a.deleted = 0 AND a.status IN ('booked', 'attended', 'completed')"));
        if ((int)$seats['seats'] >= max(1, (int)$unit->required_sessions)) {
            throw new BadRequestException('the enrollment already holds the sessions the unit requires');
        }
    }

    /**
     * takes a seat of a session in one statement, so two bookings cannot take the last seat both
     * @param SpiceBean $session
     * @return void
     * @throws ConflictException when the session is full
     */
    private static function takeSeat(SpiceBean $session): void
    {
        $db = DBManagerFactory::getInstance();
        $result = $db->query("UPDATE lmscoursesessions SET booked = booked + 1 WHERE id = '{$db->quote($session->id)}' AND deleted = 0 AND booked < capacity");
        if ($db->getAffectedRowCount($result) !== 1) {
            throw new ConflictException('the session is full');
        }
    }

    /**
     * checks that the check-in of a session is open: from shortly before its start until its end
     * @param SpiceBean $session
     * @return void
     * @throws BadRequestException when it is not open
     */
    private static function checkCheckinOpen(SpiceBean $session): void
    {
        $timeDate = TimeDate::getInstance();
        $now = $timeDate->getNow();
        $opens = $timeDate->fromDb($session->date_start)->sub(new DateInterval(self::CHECKIN_OPENS_BEFORE));
        if (in_array($session->status, ['cancelled', 'called_off'], true) || $now < $opens || $now > $timeDate->fromDb($session->date_end)) {
            throw new BadRequestException('the check-in is not open');
        }
    }

    /**
     * the attendance of an enrollment for a session, cancelled ones included
     * @param string $sessionId
     * @param string $enrollmentId
     * @return SpiceBean|false
     */
    private static function getAttendance(string $sessionId, string $enrollmentId): SpiceBean|false
    {
        $db = DBManagerFactory::getInstance();
        $row = $db->fetchByAssoc($db->query("SELECT id FROM lmssessionattendances WHERE lmscoursesession_id = '{$db->quote($sessionId)}' AND lmsenrollment_id = '{$db->quote($enrollmentId)}' AND deleted = 0"));
        return $row ? BeanFactory::getBean('LMSSessionAttendances', $row['id'], ['forceRetrieve' => true, 'encode' => false]) : false;
    }

    /**
     * the booking of the current user for a session
     * @param string $sessionId
     * @return SpiceBean
     * @throws BadRequestException when the current user has no booking for the session
     */
    private static function getOwnAttendance(string $sessionId): SpiceBean
    {
        $db = DBManagerFactory::getInstance();
        $currentUser = AuthenticationController::getInstance()->getCurrentUser();
        $row = $db->fetchByAssoc($db->query("SELECT a.id FROM lmssessionattendances a INNER JOIN lmsenrollments e ON e.id = a.lmsenrollment_id AND e.deleted = 0
            WHERE a.lmscoursesession_id = '{$db->quote($sessionId)}' AND a.deleted = 0 AND a.status IN ('booked', 'attended', 'completed')
            AND e.parent_type = '{$db->quote((string)$currentUser->parent_type)}' AND e.parent_id = '{$db->quote((string)$currentUser->parent_id)}'"));
        $attendance = $row ? BeanFactory::getBean('LMSSessionAttendances', $row['id'], ['forceRetrieve' => true, 'encode' => false]) : false;
        if (!$attendance || empty($currentUser->parent_id)) {
            throw new BadRequestException('you have no booking for this session');
        }

        return $attendance;
    }
}
