<?php
/***** SPICE-HEADER-SPACEHOLDER *****/

namespace SpiceCRM\modules\LMSEnrollments;

use SpiceCRM\includes\ErrorHandlers\BadRequestException;
use SpiceCRM\includes\ErrorHandlers\DatabaseException;
use SpiceCRM\includes\ErrorHandlers\Exception;
use SpiceCRM\includes\ErrorHandlers\ForbiddenException;
use SpiceCRM\includes\ErrorHandlers\NotFoundException;
use SpiceCRM\includes\SpiceBeans\BeanFactory;
use SpiceCRM\includes\SpiceBeans\SpiceBean;
use SpiceCRM\includes\SpiceDictionary\database\DBManagerFactory;
use SpiceCRM\includes\SpiceLTI\SpiceLTIPlatform;
use SpiceCRM\includes\TimeDate;
use SpiceCRM\modules\Users\User;

/**
 * launches an online unit of an enrollment at the LTI tool and takes the score the tool reports back onto the unit progress
 */
class LMSUnitLTIHandler
{
    /**
     * seconds between the start of a launch and the authentication request of the tool
     */
    private const LAUNCH_LIFETIME = 300;

    /**
     * completes the online unit of a progress by its participant, who confirmed having worked through the content of the tool, once the tool has loaded the content of the latest launch; completing it again changes nothing
     * @param string $progressId
     * @return array{status: string}
     * @throws NotFoundException when the unit progress, its enrollment or its unit does not exist
     * @throws ForbiddenException when the current user is not the user of the participant
     * @throws BadRequestException when the unit is locked, is no online unit, or the tool has not loaded the content of the latest launch
     * @throws Exception when the unit progress cannot be saved
     */
    public static function completeUnit(string $progressId): array
    {
        $progress = LMSEnrollmentAccess::getOwnProgress($progressId);
        if ($progress->status === 'locked') {
            throw new BadRequestException('the unit is not unlocked yet');
        }
        if (LMSEnrollmentAccess::getUnit($progress->lmscourseunit_id)->delivery !== 'online_lti') {
            throw new BadRequestException('only an online unit is completed by its participant');
        }
        if ($progress->status === 'completed') return ['status' => 'completed'];
        if (empty($progress->date_started) || !empty($progress->ltilaunchtoken)) {
            throw new BadRequestException('the content of the tool has not been loaded yet');
        }

        $progress->status = 'completed';
        $progress->date_completed = TimeDate::getInstance()->nowDbDate();
        $progress->save();

        return ['status' => 'completed'];
    }

    /**
     * starts the launch of the unit of a progress for the user of the participant: a one-time login hint is kept on the progress
     * @param string $progressId
     * @return string the login url at the tool the browser opens
     * @throws NotFoundException when the unit progress, its enrollment or its unit does not exist
     * @throws ForbiddenException when the current user is not the user of the participant
     * @throws BadRequestException when the unit is locked or has no LTI content
     * @throws Exception when the unit progress cannot be saved
     */
    public static function startLaunch(string $progressId): string
    {
        $progress = LMSEnrollmentAccess::getOwnProgress($progressId);
        if ($progress->status === 'locked') {
            throw new BadRequestException('the unit is not unlocked yet');
        }

        $unit = LMSEnrollmentAccess::getUnit($progress->lmscourseunit_id);
        if (empty($unit->lticustom) && empty($unit->ltiresourceid) && empty($unit->ltilaunchurl)) {
            throw new BadRequestException('the unit has no LTI content');
        }

        $loginHint = bin2hex(random_bytes(32));
        # getNow() can hand out its cached instance, which modify() would move for everyone
        $expiry = clone TimeDate::getInstance()->getNow();
        $expiry->modify('+' . self::LAUNCH_LIFETIME . ' seconds');
        $progress->ltilaunchtoken = hash('sha256', $loginHint);
        $progress->ltilaunchexpiry = TimeDate::getInstance()->asDb($expiry);
        $progress->save();

        return SpiceLTIPlatform::buildLoginUrl($loginHint, self::getTargetLink($unit));
    }

    /**
     * answers the authentication request of a tool with the page posting the signed message: the deep linking request of a content selection, or the launch of a unit, whose login hint is used up and which is set in progress
     * @param array $request the query or form parameters of the authentication request
     * @return string the html page
     * @throws BadRequestException when the request does not match the tool registration or the login hint is unknown or expired
     * @throws NotFoundException when the enrollment, the unit or the user of the participant does not exist
     * @throws DatabaseException when the new key pair cannot be stored
     * @throws Exception when no key pair can be created or the unit progress cannot be saved
     */
    public static function authorizeLaunch(array $request): string
    {
        $loginHint = (string)($request['login_hint'] ?? '');
        if (LMSUnitDeepLinkHandler::isSelection($loginHint)) return LMSUnitDeepLinkHandler::authorize($request);

        $progress = self::getProgressByLoginHint($loginHint);
        $enrollment = LMSEnrollmentAccess::getEnrollment($progress->lmsenrollment_id);
        $unit = LMSEnrollmentAccess::getUnit($progress->lmscourseunit_id);
        $targetLink = self::getTargetLink($unit);
        SpiceLTIPlatform::checkAuthenticationRequest($request, $targetLink);
        $user = LMSEnrollmentAccess::getParticipantUser($enrollment);

        $idToken = SpiceLTIPlatform::sign(self::buildLaunchClaims($enrollment, $unit, $user, (string)$request['nonce']));
        self::markStarted($progress);

        return SpiceLTIPlatform::buildFormPost($targetLink, $idToken, (string)($request['state'] ?? ''));
    }

    /**
     * the url a unit is launched at: the url of its content, else the launch url of the tool
     * @param SpiceBean $unit
     * @return string
     */
    private static function getTargetLink(SpiceBean $unit): string
    {
        return !empty($unit->ltilaunchurl) ? (string)$unit->ltilaunchurl : SpiceLTIPlatform::getSetting('toolredirecturl');
    }

    /**
     * the custom parameters of the content of a unit as the tool returned them, else the resource id as id
     * @param SpiceBean $unit
     * @return array<string, string>
     */
    private static function getCustomParameters(SpiceBean $unit): array
    {
        $custom = json_decode((string)$unit->lticustom, true);
        if (is_array($custom) && !empty($custom)) return array_map('strval', $custom);

        return !empty($unit->ltiresourceid) ? ['id' => (string)$unit->ltiresourceid] : [];
    }

    /**
     * the line item of an online unit for the assignment and grade services
     * @param string $unitId
     * @return array{id: string, scoreMaximum: int, label: string, resourceLinkId: string}
     * @throws NotFoundException when the unit does not exist
     */
    public static function getLineItem(string $unitId): array
    {
        $unit = LMSEnrollmentAccess::getUnit($unitId);

        return ['id' => self::getLineItemUrl($unit->id), 'scoreMaximum' => 100, 'label' => (string)$unit->name, 'resourceLinkId' => $unit->id];
    }

    /**
     * takes the score the tool reports for a user on an online unit: completed once the activity is completed or fully graded with at least the minimum score of the unit in percent
     * @param string $unitId
     * @param array{userId?: string, scoreGiven?: float, scoreMaximum?: float, activityProgress?: string, gradingProgress?: string, timestamp?: string} $score
     * @return void
     * @throws BadRequestException when the score names no user
     * @throws NotFoundException when the unit does not exist, or the user has no open enrollment with this unit
     * @throws Exception when the unit progress cannot be saved
     */
    public static function applyScore(string $unitId, array $score): void
    {
        if (empty($score['userId'])) {
            throw new BadRequestException('the score names no user');
        }

        $unit = LMSEnrollmentAccess::getUnit($unitId);
        $progress = self::getOpenProgress($unit, (string)$score['userId']);
        $percent = isset($score['scoreGiven']) && !empty($score['scoreMaximum']) ? $score['scoreGiven'] / $score['scoreMaximum'] * 100 : null;

        $isReported = ($score['activityProgress'] ?? '') === 'Completed' || ($score['gradingProgress'] ?? '') === 'FullyGraded';
        $isScoreReached = empty($unit->ltiminscore) || ($percent !== null && $percent >= (float)$unit->ltiminscore);
        if ($isReported && $isScoreReached && $progress->status !== 'completed') {
            $progress->status = 'completed';
            $progress->date_completed = substr(self::toDbDateTime($score['timestamp'] ?? null), 0, 10);
        } elseif ($progress->status === 'open') {
            $progress->status = 'in_progress';
        }

        $progress->save();
    }

    /**
     * the url of the line item of an online unit
     * @param string $unitId
     * @return string
     */
    public static function getLineItemUrl(string $unitId): string
    {
        return SpiceLTIPlatform::getUrl('/module/LMSCourseUnits/' . $unitId . '/lti/lineitem');
    }

    /**
     * the progress of the unit in the open enrollment of the participant the user belongs to
     * @param SpiceBean $unit
     * @param string $userId
     * @return SpiceBean
     * @throws NotFoundException when the user has no open enrollment with this unit
     */
    private static function getOpenProgress(SpiceBean $unit, string $userId): SpiceBean
    {
        /** @var User $user */
        $user = BeanFactory::getBean('Users', $userId);
        $db = DBManagerFactory::getInstance();
        $row = $user && !empty($user->parent_id) ? $db->fetchByAssoc($db->limitQuery(
            "SELECT p.id FROM lmsunitprogress p JOIN lmsenrollments e ON e.id = p.lmsenrollment_id AND e.deleted = 0
             WHERE p.lmscourseunit_id = '{$db->quote($unit->id)}' AND p.deleted = 0 AND e.parent_type = '{$db->quote($user->parent_type)}'
               AND e.parent_id = '{$db->quote($user->parent_id)}' AND e.status IN ('enrolled', 'in_progress') ORDER BY e.enrollment_no DESC", 0, 1)) : false;
        if (!$row) {
            throw new NotFoundException('the user has no open enrollment with this unit');
        }

        return LMSEnrollmentAccess::getProgress($row['id']);
    }

    /**
     * the claims of the resource link launch of a unit for the participant: the course is the context, the unit the resource link
     * @param SpiceBean $enrollment
     * @param SpiceBean $unit
     * @param User $user
     * @param string $nonce
     * @return array
     */
    private static function buildLaunchClaims(SpiceBean $enrollment, SpiceBean $unit, User $user, string $nonce): array
    {
        $claims = SpiceLTIPlatform::buildMessageClaims($user->id, $nonce);
        $course = BeanFactory::getBean('LMSCourses', $enrollment->lmscourse_id);

        return array_merge($claims, [
            'given_name'  => (string)$user->first_name,
            'family_name' => (string)$user->last_name,
            'name'        => trim($user->first_name . ' ' . $user->last_name),
            'email'       => (string)$user->email1,
            'https://purl.imsglobal.org/spec/lti/claim/message_type'    => 'LtiResourceLinkRequest',
            'https://purl.imsglobal.org/spec/lti/claim/target_link_uri' => self::getTargetLink($unit),
            'https://purl.imsglobal.org/spec/lti/claim/resource_link'   => ['id' => $unit->id, 'title' => (string)$unit->name],
            'https://purl.imsglobal.org/spec/lti/claim/roles'           => ['http://purl.imsglobal.org/vocab/lis/v2/membership#Learner'],
            # Moodle refuses a context without type
            'https://purl.imsglobal.org/spec/lti/claim/context'         => ['id' => $enrollment->lmscourse_id, 'label' => (string)($course->trainingcode ?? ''),
                                                                            'title' => (string)($course->name ?? $unit->name), 'type' => ['http://purl.imsglobal.org/vocab/lis/v2/course#CourseOffering']],
            # Moodle finds the published course or activity by the custom property id; force_embed drops its header and navigation inside the modal
            'https://purl.imsglobal.org/spec/lti/claim/custom'          => array_merge(self::getCustomParameters($unit), ['force_embed' => $unit->ltilaunchmode === 'window' ? '0' : '1']),
            'https://purl.imsglobal.org/spec/lti/claim/lis'             => ['person_sourcedid' => (string)$user->user_name],
            'https://purl.imsglobal.org/spec/lti-ags/claim/endpoint'    => [
                'scope'    => SpiceLTIPlatform::AGS_SCOPES,
                'lineitem' => self::getLineItemUrl($unit->id),
            ],
        ]);
    }

    /**
     * uses up the login hint and sets an open unit in progress with its start
     * @param SpiceBean $progress
     * @return void
     * @throws Exception when the unit progress cannot be saved
     */
    private static function markStarted(SpiceBean $progress): void
    {
        $progress->ltilaunchtoken = '';
        $progress->ltilaunchexpiry = '';
        if ($progress->status === 'open') $progress->status = 'in_progress';
        if (empty($progress->date_started)) $progress->date_started = TimeDate::getInstance()->nowDb();

        $progress->save();
    }

    /**
     * the unit progress the login hint was issued for, as long as the hint has not expired
     * @param string $loginHint
     * @return SpiceBean
     * @throws BadRequestException when the login hint is unknown or expired
     */
    private static function getProgressByLoginHint(string $loginHint): SpiceBean
    {
        $progress = BeanFactory::getBean('LMSUnitProgress');
        if (empty($loginHint) || !$progress->retrieve_by_string_fields(['ltilaunchtoken' => hash('sha256', $loginHint)])) {
            throw new BadRequestException('unknown login hint');
        }

        if (empty($progress->ltilaunchexpiry) || $progress->ltilaunchexpiry < TimeDate::getInstance()->nowDb()) {
            throw new BadRequestException('the launch has expired, start the unit again');
        }

        return $progress;
    }

    /**
     * an ISO timestamp of the tool as UTC database date time, now when it is missing or invalid
     * @param string|null $timestamp
     * @return string
     */
    private static function toDbDateTime(?string $timestamp): string
    {
        $time = !empty($timestamp) ? strtotime($timestamp) : false;

        return $time === false ? TimeDate::getInstance()->nowDb() : gmdate('Y-m-d H:i:s', $time);
    }
}
