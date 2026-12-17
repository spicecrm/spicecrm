<?php
/***** SPICE-HEADER-SPACEHOLDER *****/

namespace SpiceCRM\modules\LMSEnrollments;

use SpiceCRM\includes\authentication\AuthenticationController;
use SpiceCRM\includes\ErrorHandlers\BadRequestException;
use SpiceCRM\includes\ErrorHandlers\DatabaseException;
use SpiceCRM\includes\ErrorHandlers\Exception;
use SpiceCRM\includes\ErrorHandlers\NotFoundException;
use SpiceCRM\includes\SpiceBeans\BeanFactory;
use SpiceCRM\includes\SpiceCache\SpiceCache;
use SpiceCRM\includes\SpiceLTI\SpiceLTIPlatform;

/**
 * the selection of the content of an online unit in the LTI tool by Deep Linking: the author opens the tool in a window, picks a course or activity, and the tool returns it to SpiceCRM, where the unit dialog collects it
 */
class LMSUnitDeepLinkHandler
{
    /**
     * seconds a selection stays open
     */
    private const LIFETIME = 900;

    /**
     * the prefix of the cache key of a selection
     */
    private const CACHE_PREFIX = 'lms_lti_selection_';

    /**
     * the claim prefix of the Deep Linking messages
     */
    private const DL = 'https://purl.imsglobal.org/spec/lti-dl/claim/';

    /**
     * starts a content selection of the current user in the tool: the url the browser opens the tool at, and the id the dialog asks for the selected content with
     * @param string|null $courseId the course the unit belongs to, the context of the selection
     * @return array{url: string, selectionId: string}
     * @throws BadRequestException when the tool offers no content selection
     */
    public static function start(?string $courseId): array
    {
        $deepLinkUrl = SpiceLTIPlatform::getSetting('tooldeeplinkurl');
        if (empty($deepLinkUrl)) {
            throw new BadRequestException('the tool offers no content selection');
        }

        $selectionId = bin2hex(random_bytes(32));
        self::store($selectionId, [
            'userId'   => AuthenticationController::getInstance()->getCurrentUser()->id,
            'courseId' => $courseId ?: null,
            'expires'  => time() + self::LIFETIME,
            'status'   => 'pending',
            'content'  => null,
        ]);

        return ['url' => SpiceLTIPlatform::buildLoginUrl($selectionId, $deepLinkUrl), 'selectionId' => $selectionId];
    }

    /**
     * true when the login hint belongs to an open content selection
     * @param string $loginHint
     * @return bool
     */
    public static function isSelection(string $loginHint): bool
    {
        return $loginHint !== '' && self::load($loginHint) !== null;
    }

    /**
     * answers the authentication request of the tool for a content selection with the page posting the signed deep linking request
     * @param array $request the query or form parameters of the authentication request
     * @return string the html page
     * @throws BadRequestException when the request does not match the tool registration or the selection is unknown or expired
     * @throws NotFoundException when the user of the selection does not exist
     * @throws DatabaseException when the new key pair cannot be stored
     * @throws Exception when no key pair can be created
     */
    public static function authorize(array $request): string
    {
        $selectionId = (string)($request['login_hint'] ?? '');
        $selection = self::load($selectionId);
        if ($selection === null) {
            throw new BadRequestException('the content selection has expired, start it again');
        }

        $deepLinkUrl = SpiceLTIPlatform::getSetting('tooldeeplinkurl');
        SpiceLTIPlatform::checkAuthenticationRequest($request, $deepLinkUrl);
        $user = BeanFactory::getBean('Users', $selection['userId'], ['encode' => false]);
        if (!$user) {
            throw new NotFoundException('the user of the content selection does not exist');
        }

        $course = !empty($selection['courseId']) ? BeanFactory::getBean('LMSCourses', $selection['courseId'], ['encode' => false]) : false;
        $claims = array_merge(SpiceLTIPlatform::buildMessageClaims($user->id, (string)$request['nonce']), [
            'given_name'  => (string)$user->first_name,
            'family_name' => (string)$user->last_name,
            'name'        => trim($user->first_name . ' ' . $user->last_name),
            'email'       => (string)$user->email1,
            'https://purl.imsglobal.org/spec/lti/claim/message_type'    => 'LtiDeepLinkingRequest',
            'https://purl.imsglobal.org/spec/lti/claim/target_link_uri' => $deepLinkUrl,
            'https://purl.imsglobal.org/spec/lti/claim/roles'           => ['http://purl.imsglobal.org/vocab/lis/v2/membership#Instructor'],
            # Moodle refuses a context without type
            'https://purl.imsglobal.org/spec/lti/claim/context'         => ['id' => $course ? $course->id : $user->id, 'title' => $course ? (string)$course->name : trim($user->first_name . ' ' . $user->last_name),
                                                                            'type' => ['http://purl.imsglobal.org/vocab/lis/v2/course#CourseOffering']],
            self::DL . 'deep_linking_settings' => [
                'deep_link_return_url'                => SpiceLTIPlatform::getUrl('/module/LMSCourseUnits/lti/selection/return'),
                'accept_types'                        => ['ltiResourceLink'],
                'accept_presentation_document_targets' => ['iframe', 'window'],
                'accept_multiple'                     => false,
                'auto_create'                         => false,
                'data'                                => $selectionId,
            ],
        ]);

        return SpiceLTIPlatform::buildFormPost($deepLinkUrl, SpiceLTIPlatform::sign($claims), (string)($request['state'] ?? ''));
    }

    /**
     * takes the deep linking response the tool posts back: the first resource link becomes the content of the selection, with the Moodle course it stands for, none cancels it; answers with a page closing the window of the tool
     * @param string $jwt the JWT the tool posted
     * @return string the html page
     * @throws BadRequestException when the response is invalid, not issued for this platform or names no open selection
     */
    public static function complete(string $jwt): string
    {
        $claims = json_decode(json_encode(SpiceLTIPlatform::decodeToolMessage($jwt)), true);

        $isForPlatform = in_array(SpiceLTIPlatform::getIssuer(), (array)($claims['aud'] ?? []), true);
        $deploymentId = $claims['https://purl.imsglobal.org/spec/lti/claim/deployment_id'] ?? '';
        if (!$isForPlatform || ($claims['https://purl.imsglobal.org/spec/lti/claim/message_type'] ?? '') !== 'LtiDeepLinkingResponse' || $deploymentId !== SpiceLTIPlatform::getSetting('deploymentid')) {
            throw new BadRequestException('the deep linking response is not issued for this platform');
        }

        $selectionId = (string)($claims[self::DL . 'data'] ?? '');
        $selection = self::load($selectionId);
        if ($selection === null) {
            throw new BadRequestException('the content selection has expired, start it again');
        }

        $item = current(array_filter($claims[self::DL . 'content_items'] ?? [], fn($candidate): bool => is_array($candidate) && ($candidate['type'] ?? '') === 'ltiResourceLink'));
        # Moodle sends the title html encoded
        $title = html_entity_decode((string)($item['title'] ?? ''), ENT_QUOTES | ENT_HTML5);
        $selection['status'] = $item ? 'selected' : 'cancelled';
        $selection['content'] = $item ? [
            'title'          => $title,
            'url'            => (string)($item['url'] ?? ''),
            'custom'         => array_map('strval', array_filter((array)($item['custom'] ?? []), 'is_scalar')),
            'moodleCourseId' => LMSMoodleCourseReader::findCourseId($title, (string)(($item['url'] ?? '') ?: SpiceLTIPlatform::getSetting('toolredirecturl'))),
        ] : null;
        self::store($selectionId, $selection);

        return '<!doctype html><html><head><meta charset="utf-8"><title>LTI</title></head><body onload="window.close()"></body></html>';
    }

    /**
     * the state of a content selection of the current user: pending while the tool is open, then the selected content or cancelled
     * @param string $selectionId
     * @return array{status: string, title?: string, url?: string, custom?: array<string, string>, moodleCourseId?: int|null}
     * @throws NotFoundException when the selection is unknown, expired or started by another user
     */
    public static function getResult(string $selectionId): array
    {
        $selection = self::load($selectionId);
        if ($selection === null || $selection['userId'] !== AuthenticationController::getInstance()->getCurrentUser()->id) {
            throw new NotFoundException('the content selection is unknown or has expired');
        }

        return array_merge(['status' => $selection['status']], $selection['content'] ?? []);
    }

    /**
     * keeps a selection in the cache
     * @param string $selectionId
     * @param array $selection
     * @return void
     */
    private static function store(string $selectionId, array $selection): void
    {
        SpiceCache::set(self::CACHE_PREFIX . hash('sha256', $selectionId), $selection, self::LIFETIME);
    }

    /**
     * a selection from the cache, null when it is unknown or expired
     * @param string $selectionId
     * @return array|null
     */
    private static function load(string $selectionId): ?array
    {
        $selection = $selectionId !== '' ? SpiceCache::get(self::CACHE_PREFIX . hash('sha256', $selectionId)) : null;

        return is_array($selection) && ($selection['expires'] ?? 0) >= time() ? $selection : null;
    }
}
