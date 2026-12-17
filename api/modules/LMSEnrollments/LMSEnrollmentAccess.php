<?php
/***** SPICE-HEADER-SPACEHOLDER *****/

namespace SpiceCRM\modules\LMSEnrollments;

use SpiceCRM\includes\authentication\AuthenticationController;
use SpiceCRM\includes\ErrorHandlers\ForbiddenException;
use SpiceCRM\includes\ErrorHandlers\NotFoundException;
use SpiceCRM\includes\SpiceBeans\BeanFactory;
use SpiceCRM\includes\SpiceBeans\SpiceBean;
use SpiceCRM\modules\Users\User;

/**
 * loads enrollments, unit progress and units, and the unit progress of the current user
 */
class LMSEnrollmentAccess
{
    /**
     * the unit progress with the given id, as long as the current user is the user of the participant of its enrollment
     * @param string $progressId
     * @return SpiceBean
     * @throws NotFoundException when the unit progress or its enrollment does not exist
     * @throws ForbiddenException when the current user is not the user of the participant
     */
    public static function getOwnProgress(string $progressId): SpiceBean
    {
        $progress = self::getProgress($progressId);
        if (!self::isParticipant(self::getEnrollment($progress->lmsenrollment_id))) {
            throw new ForbiddenException('only the participant can take the unit');
        }

        return $progress;
    }

    /**
     * true when the current user is the user of the participant of an enrollment
     * @param SpiceBean $enrollment
     * @return bool
     */
    public static function isParticipant(SpiceBean $enrollment): bool
    {
        $currentUser = AuthenticationController::getInstance()->getCurrentUser();
        return !empty($enrollment->parent_id) && $currentUser->parent_type === $enrollment->parent_type && $currentUser->parent_id === $enrollment->parent_id;
    }

    /**
     * the user of the participant of an enrollment, the subject of a launch
     * @param SpiceBean $enrollment
     * @return User
     * @throws NotFoundException when the participant has no user
     */
    public static function getParticipantUser(SpiceBean $enrollment): User
    {
        /** @var User $user */
        $user = BeanFactory::getBean('Users');
        if (empty($enrollment->parent_id) || !$user->retrieve_by_string_fields(['parent_type' => $enrollment->parent_type, 'parent_id' => $enrollment->parent_id])) {
            throw new NotFoundException('the participant has no user');
        }

        return $user;
    }

    /**
     * the unit progress with the given id
     * @param string|null $progressId
     * @return SpiceBean
     * @throws NotFoundException when it does not exist
     */
    public static function getProgress(?string $progressId): SpiceBean
    {
        return self::getRecord('LMSUnitProgress', $progressId, 'the unit progress does not exist');
    }

    /**
     * the enrollment with the given id
     * @param string|null $enrollmentId
     * @return SpiceBean
     * @throws NotFoundException when it does not exist
     */
    public static function getEnrollment(?string $enrollmentId): SpiceBean
    {
        return self::getRecord('LMSEnrollments', $enrollmentId, 'the enrollment does not exist');
    }

    /**
     * the course unit with the given id
     * @param string|null $unitId
     * @return SpiceBean
     * @throws NotFoundException when it does not exist
     */
    public static function getUnit(?string $unitId): SpiceBean
    {
        return self::getRecord('LMSCourseUnits', $unitId, 'the course unit does not exist');
    }

    /**
     * the classroom session with the given id
     * @param string|null $sessionId
     * @return SpiceBean
     * @throws NotFoundException when it does not exist
     */
    public static function getSession(?string $sessionId): SpiceBean
    {
        return self::getRecord('LMSCourseSessions', $sessionId, 'the session does not exist');
    }

    /**
     * a record of a module by id
     * @param string $module
     * @param string|null $id
     * @param string $message the message when it does not exist
     * @return SpiceBean
     * @throws NotFoundException when it does not exist
     */
    private static function getRecord(string $module, ?string $id, string $message): SpiceBean
    {
        $record = !empty($id) ? BeanFactory::getBean($module, $id) : false;
        if (!$record) {
            throw new NotFoundException($message);
        }

        return $record;
    }
}
