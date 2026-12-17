<?php
/***** SPICE-HEADER-SPACEHOLDER *****/

namespace SpiceCRM\modules\LMSEnrollments;

use SpiceCRM\includes\authentication\AuthenticationController;
use SpiceCRM\includes\ErrorHandlers\BadRequestException;
use SpiceCRM\includes\ErrorHandlers\Exception;
use SpiceCRM\includes\ErrorHandlers\ForbiddenException;
use SpiceCRM\includes\ErrorHandlers\NotFoundException;
use SpiceCRM\includes\SpiceBeans\BeanFactory;
use SpiceCRM\includes\SpiceBeans\SpiceBean;
use SpiceCRM\includes\SpiceDictionary\database\DBManagerFactory;

/**
 * the enrollment of an employee in a course by themself: open courses for every employee, courses with approval as a request,
 * courses by invitation for the invited employees only; enforced courses are enrolled by HR, a workflow or the manager
 */
class LMSSelfEnrollment
{
    /**
     * the participant module an employee enrolls as
     */
    private const PARTICIPANT_MODULE = 'Employees';

    /**
     * the enrollment types an employee can enroll in without an invitation
     */
    private const SELF_TYPES = ['open', 'approval'];

    /**
     * the statuses of an enrollment that is still open, so the employee cannot enroll again
     */
    private const OPEN_STATUSES = ['requested', 'enrolled', 'in_progress'];

    /**
     * the published courses the current employee can enroll in, request or accept an invitation for, and those already requested
     * @return array<int, array{courseId: string, name: string, description: string, enrollmentType: string, state: string}>
     */
    public static function getAvailableCourses(): array
    {
        $employeeId = self::getEmployeeId();
        if ($employeeId === null) return [];

        $db = DBManagerFactory::getInstance();
        $states = self::getEnrollmentStates($employeeId);
        $result = $db->query("SELECT id, name, description, enrollment_type FROM lmscourses WHERE deleted = 0 AND trainingstatus = 'published' AND enrollment_type IN ('open', 'approval', 'invitation') ORDER BY name");
        $courses = [];
        while ($row = $db->fetchByAssoc($result)) {
            $state = self::getCourseState($row['enrollment_type'], $states[$row['id']] ?? []);
            if ($state === null) continue;

            $courses[] = ['courseId' => $row['id'], 'name' => html_entity_decode((string)$row['name']), 'description' => html_entity_decode((string)$row['description']),
                          'enrollmentType' => $row['enrollment_type'], 'state' => $state];
        }

        return $courses;
    }

    /**
     * enrolls the current employee in a course: enrolled in an open course, requested in a course with approval, the invitation accepted in a course by invitation
     * @param string $courseId
     * @return array{enrollmentId: string, status: string}
     * @throws NotFoundException when the course does not exist
     * @throws ForbiddenException when the user stands for no employee, the course is enforced or the employee is not invited
     * @throws BadRequestException when the course is not published or the employee has an open enrollment in it
     * @throws Exception when the enrollment cannot be saved
     */
    public static function enroll(string $courseId): array
    {
        $employeeId = self::getEmployeeId();
        if ($employeeId === null) {
            throw new ForbiddenException('only an employee can enroll in a course');
        }

        $course = BeanFactory::getBean('LMSCourses', $courseId);
        if (!$course) {
            throw new NotFoundException('the course does not exist');
        }
        if ($course->trainingstatus !== 'published') {
            throw new BadRequestException('the course is not published');
        }

        $states = self::getEnrollmentStates($employeeId)[$courseId] ?? [];
        if (array_intersect($states, self::OPEN_STATUSES)) {
            throw new BadRequestException('you are already enrolled in the course');
        }

        if ($course->enrollment_type === 'invitation') return self::acceptInvitation($courseId, $employeeId);
        if (!in_array($course->enrollment_type, self::SELF_TYPES, true)) {
            throw new ForbiddenException('the enrollment in the course is done by HR, a workflow or the manager');
        }

        return self::createEnrollment($course, $employeeId, $course->enrollment_type === 'approval' ? 'requested' : 'enrolled');
    }

    /**
     * a new enrollment of the employee in the course with the given status
     * @param SpiceBean $course
     * @param string $employeeId
     * @param string $status
     * @return array{enrollmentId: string, status: string}
     * @throws Exception when the enrollment cannot be saved
     */
    private static function createEnrollment(SpiceBean $course, string $employeeId, string $status): array
    {
        $enrollment = BeanFactory::newBean('LMSEnrollments');
        $enrollment->lmscourse_id = $course->id;
        $enrollment->parent_type = self::PARTICIPANT_MODULE;
        $enrollment->parent_id = $employeeId;
        $enrollment->status = $status;
        $enrollment->source = 'self';
        $enrollment->save();

        return ['enrollmentId' => $enrollment->id, 'status' => $status];
    }

    /**
     * enrolls the employee by accepting the open invitation to the course
     * @param string $courseId
     * @param string $employeeId
     * @return array{enrollmentId: string, status: string}
     * @throws ForbiddenException when the employee is not invited
     * @throws Exception when the enrollment cannot be saved
     */
    private static function acceptInvitation(string $courseId, string $employeeId): array
    {
        $db = DBManagerFactory::getInstance();
        $row = $db->fetchByAssoc($db->limitQuery("SELECT id FROM lmsenrollments WHERE lmscourse_id = '{$db->quote($courseId)}' AND parent_type = '" . self::PARTICIPANT_MODULE . "'
            AND parent_id = '{$db->quote($employeeId)}' AND status = 'invited' AND deleted = 0 ORDER BY date_invited DESC", 0, 1));
        $enrollment = $row ? BeanFactory::getBean('LMSEnrollments', $row['id']) : false;
        if (!$enrollment) {
            throw new ForbiddenException('you are not invited to the course');
        }

        $enrollment->status = 'enrolled';
        $enrollment->save();

        return ['enrollmentId' => $enrollment->id, 'status' => 'enrolled'];
    }

    /**
     * what the employee can do in a course of an enrollment type with the statuses of their enrollments in it, null when the course is not offered
     * @param string $enrollmentType
     * @param string[] $statuses
     * @return string|null enroll, request, accept or requested
     */
    private static function getCourseState(string $enrollmentType, array $statuses): ?string
    {
        if (in_array('requested', $statuses, true)) return 'requested';
        if (array_intersect($statuses, ['enrolled', 'in_progress'])) return null;
        if ($enrollmentType === 'invitation') return in_array('invited', $statuses, true) ? 'accept' : null;

        return $enrollmentType === 'approval' ? 'request' : 'enroll';
    }

    /**
     * the statuses of the enrollments of an employee per course
     * @param string $employeeId
     * @return array<string, string[]>
     */
    private static function getEnrollmentStates(string $employeeId): array
    {
        $db = DBManagerFactory::getInstance();
        $result = $db->query("SELECT lmscourse_id, status FROM lmsenrollments WHERE parent_type = '" . self::PARTICIPANT_MODULE . "' AND parent_id = '{$db->quote($employeeId)}' AND deleted = 0");
        $states = [];
        while ($row = $db->fetchByAssoc($result)) {
            $states[$row['lmscourse_id']][] = $row['status'];
        }

        return $states;
    }

    /**
     * the employee the current user stands for, null when the user stands for none
     * @return string|null
     */
    private static function getEmployeeId(): ?string
    {
        $user = AuthenticationController::getInstance()->getCurrentUser();
        return $user->parent_type === self::PARTICIPANT_MODULE && !empty($user->parent_id) ? (string)$user->parent_id : null;
    }
}
