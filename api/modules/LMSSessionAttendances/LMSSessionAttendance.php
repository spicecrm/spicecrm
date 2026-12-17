<?php
/***** SPICE-HEADER-SPACEHOLDER *****/

namespace SpiceCRM\modules\LMSSessionAttendances;

use SpiceCRM\includes\authentication\AuthenticationController;
use SpiceCRM\includes\ErrorHandlers\Exception;
use SpiceCRM\includes\SpiceBeans\BeanFactory;
use SpiceCRM\includes\SpiceBeans\SpiceBean;
use SpiceCRM\includes\TimeDate;
use SpiceCRM\modules\LMSCourseSessions\LMSCourseSession;
use SpiceCRM\modules\LMSUnitProgress\LMSUnitProgress;

/**
 * the booking, check-in, attendance and completion of one enrollment for one session: keeps the seat counter of the session and the progress of the classroom unit up to date
 */
class LMSSessionAttendance extends SpiceBean
{
    /**
     * read the records from the database, not from the bean cache, which still holds them as they were before a save
     */
    private const FRESH = ['forceRetrieve' => true, 'encode' => false];

    /**
     * fills the booking time, a check-in set by a trainer and the name, saves the attendance, then recounts the seats of the session and updates the progress of the classroom unit
     * @param bool $check_notify
     * @param bool $fts_index_bean
     * @return string the id of the attendance
     * @throws Exception when the unit progress or the enrollment cannot be saved
     */
    public function save($check_notify = false, $fts_index_bean = true)
    {
        $this->fillCheckin();
        $this->fillName();
        $id = parent::save($check_notify, $fts_index_bean);

        if (!empty($this->lmscoursesession_id)) {
            LMSCourseSession::recountSeats($this->lmscoursesession_id);
            $session = BeanFactory::getBean('LMSCourseSessions', $this->lmscoursesession_id, self::FRESH);
            if ($session && !empty($this->lmsenrollment_id)) LMSUnitProgress::updateClassroomProgress($this->lmsenrollment_id, $session->lmscourseunit_id);
        }

        return $id;
    }

    /**
     * the booking time, and the time, method and recorder of a check-in a trainer set on the record
     * @return void
     */
    private function fillCheckin(): void
    {
        $now = TimeDate::getInstance()->nowDb();
        if (empty($this->booked_at)) $this->booked_at = $now;
        if ($this->status !== 'attended' || !empty($this->checkin_at)) return;

        $this->checkin_at = $now;
        $this->checkin_method = 'trainer';
        $this->recorded_by = AuthenticationController::getInstance()->getCurrentUser()->id;
    }

    /**
     * the name of the attendance: the enrollment and the session
     * @return void
     */
    private function fillName(): void
    {
        $enrollment = !empty($this->lmsenrollment_id) ? BeanFactory::getBean('LMSEnrollments', $this->lmsenrollment_id, ['encode' => false]) : false;
        $session = !empty($this->lmscoursesession_id) ? BeanFactory::getBean('LMSCourseSessions', $this->lmscoursesession_id, ['encode' => false]) : false;
        $this->name = implode(' · ', array_filter([$enrollment ? $enrollment->name : '', $session ? $session->name : '']));
    }
}
