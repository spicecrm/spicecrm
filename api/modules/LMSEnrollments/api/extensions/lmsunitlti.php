<?php
/***** SPICE-HEADER-SPACEHOLDER *****/

use SpiceCRM\includes\Middleware\ValidationMiddleware;
use SpiceCRM\includes\RESTManager;
use SpiceCRM\includes\SpiceSwagger\OpenApiResponse;
use SpiceCRM\modules\LMSEnrollments\api\controllers\LMSUnitLTIController;

$RESTManager = RESTManager::getInstance();
$RESTManager->registerExtension('lmsunitlti', '1.0');

$openAPI = new OpenApiResponse();

$unitIdParameter = [
    'in'          => 'path',
    'type'        => ValidationMiddleware::TYPE_GUID,
    'description' => 'the id of the online unit the line item belongs to',
    'example'     => '7e2b51d0-2c6f-4c2e-9d6c-5b3f0a7d1e44',
    'required'    => true,
];
$authorizeParameters = [
    'login_hint'    => ['in' => 'query', 'type' => ValidationMiddleware::TYPE_STRING, 'description' => 'the one-time login hint the launch or the content selection was started with', 'example' => '9f86d081884c7d659a2feaa0c55ad015a3bf4f1b2b0b822cd15d6c15b0f00a08', 'required' => true],
    'client_id'     => ['in' => 'query', 'type' => ValidationMiddleware::TYPE_STRING, 'description' => 'the client id of the tool registration', 'example' => 'spicecrm-moodle', 'required' => true],
    'redirect_uri'  => ['in' => 'query', 'type' => ValidationMiddleware::TYPE_STRING, 'description' => 'the url of the tool the message is posted to: the launch url of the unit or the deep linking url of the tool', 'example' => 'https://moodle.spicecrm.cloud/enrol/lti/launch.php', 'required' => true],
    'nonce'         => ['in' => 'query', 'type' => ValidationMiddleware::TYPE_STRING, 'description' => 'the nonce the tool expects back in the id token', 'example' => 'c2f1a9e0', 'required' => true],
    'state'         => ['in' => 'query', 'type' => ValidationMiddleware::TYPE_STRING, 'description' => 'the state of the tool, posted back unchanged', 'example' => 'state-4e1b', 'required' => false],
    'scope'         => ['in' => 'query', 'type' => ValidationMiddleware::TYPE_STRING, 'description' => 'always openid', 'example' => 'openid', 'required' => true],
    'response_type' => ['in' => 'query', 'type' => ValidationMiddleware::TYPE_STRING, 'description' => 'always id_token', 'example' => 'id_token', 'required' => true],
];
$authorizeResponses = [200 => ['description' => 'an html page that posts the signed launch or deep linking request (id_token) and the state to the redirect uri of the tool. 400 when the request does not match the tool registration or the login hint is unknown or expired, 503 when the platform is not configured']];

$routes = [
    [
        'method'      => 'post',
        'route'       => '/module/LMSCourseUnits/lti/selection',
        'class'       => LMSUnitLTIController::class,
        'function'    => 'startSelection',
        'description' => 'starts the selection of the content of an online unit in the LTI tool by Deep Linking: the browser opens the returned url in a window, the author picks a course or activity in the tool, and the tool posts it back. Requires edit access to course units',
        'options'     => ['noAuth' => false, 'adminOnly' => false],
        'parameters'  => [
            'courseId' => ['in' => 'body', 'type' => ValidationMiddleware::TYPE_GUID, 'description' => 'the course of the unit, sent to the tool as context', 'example' => 'a78f9a29-5cc1-98f2-b36c-376123d0a1bd', 'required' => false],
        ],
        'responses'   => $openAPI->json('the url to open and the id to ask for the selected content with. 400 when the tool offers no content selection, 403 when the user may not edit course units, 503 when the platform is not configured')->object(
            $openAPI->property('url', ValidationMiddleware::TYPE_STRING, 'https://moodle.spicecrm.cloud/enrol/lti/login.php?iss=...&login_hint=...', ['description' => 'the third party initiated login url at the tool'], true),
            $openAPI->property('selectionId', ValidationMiddleware::TYPE_STRING, '9f86d081884c7d659a2feaa0c55ad015a3bf4f1b2b0b822cd15d6c15b0f00a08', ['description' => 'identifies the selection, valid for 15 minutes'], true)
        ),
    ],
    [
        'method'      => 'get',
        'route'       => '/module/LMSCourseUnits/lti/selection/{selectionId}',
        'class'       => LMSUnitLTIController::class,
        'function'    => 'getSelection',
        'description' => 'the state of a content selection of the current user: pending while the tool is open, selected with the content once the tool returned it, or cancelled when the tool returned none. Requires edit access to course units',
        'options'     => ['noAuth' => false, 'adminOnly' => false],
        'parameters'  => [
            'selectionId' => ['in' => 'path', 'type' => ValidationMiddleware::TYPE_ALPHANUMERIC, 'description' => 'the id the selection was started with', 'example' => '9f86d081884c7d659a2feaa0c55ad015a3bf4f1b2b0b822cd15d6c15b0f00a08', 'required' => true],
        ],
        'responses'   => $openAPI->json('the state and, once selected, the content. 403 when the user may not edit course units, 404 when the selection is unknown, expired or started by another user')->object(
            $openAPI->property('status', ValidationMiddleware::TYPE_STRING, 'selected', ['description' => 'pending, selected or cancelled'], true),
            $openAPI->property('title', ValidationMiddleware::TYPE_STRING, 'Data Protection (GDPR)', ['description' => 'the title of the selected content'], false),
            $openAPI->property('url', ValidationMiddleware::TYPE_STRING, 'https://moodle.spicecrm.cloud/enrol/lti/launch.php', ['description' => 'the launch url of the selected content, empty when the tool names none'], false),
            $openAPI->property('custom', ValidationMiddleware::TYPE_OBJECT, '{"id":"7deb8c43-c045-439f-987e-50d54f175347"}', ['description' => 'the custom parameters the launch of the content carries'], false),
            $openAPI->property('moodleCourseId', ValidationMiddleware::TYPE_NUMERIC, '5', ['description' => 'the Moodle course the content stands for when it comes from the configured Moodle and one course has its title, else null'], false)
        ),
    ],
    [
        'method'      => 'post',
        'route'       => '/module/LMSCourseUnits/lti/selection/return',
        'class'       => LMSUnitLTIController::class,
        'function'    => 'completeSelection',
        'description' => 'the deep linking return url of the LTI 1.3 platform: the tool posts the signed deep linking response (form field JWT) in the window of the selection',
        'options'     => ['noAuth' => true, 'validate' => false],
        'parameters'  => [
            'JWT' => ['in' => 'body', 'type' => ValidationMiddleware::TYPE_STRING, 'description' => 'the deep linking response signed by the tool', 'example' => 'eyJhbGciOiJSUzI1NiIsImtpZCI6...', 'required' => true],
        ],
        'responses'   => [200 => ['description' => 'an html page that closes the window of the tool. 400 when the response is invalid, not issued for this platform or names no open selection, 503 when the platform is not configured']],
    ],
    [
        'method'      => 'post',
        'route'       => '/module/LMSUnitProgress/{id}/completion',
        'class'       => LMSUnitLTIController::class,
        'function'    => 'completeUnit',
        'description' => 'completes the online unit of a unit progress by its participant, who confirmed in the launch dialog having worked through the content of the tool, once the tool has loaded the content of the latest launch; the enrollment then moves on to the next unit. Completing it again changes nothing',
        'options'     => ['noAuth' => false, 'adminOnly' => false],
        'parameters'  => [
            'id' => [
                'in'          => 'path',
                'type'        => ValidationMiddleware::TYPE_GUID,
                'description' => 'the id of the unit progress',
                'example'     => '3c1d2b9a-6f0e-4a1b-8c7d-2e5f4a3b1c0d',
                'required'    => true,
            ],
        ],
        'responses'   => $openAPI->json('the progress after the completion. 400 when the unit is locked, is no online unit, or the tool has not yet loaded the content of the latest launch (the tool requested no authentication for it), 403 when the current user is not the user of the participant, 404 when the unit progress does not exist')->object(
            $openAPI->property('status', ValidationMiddleware::TYPE_STRING, 'completed', ['description' => 'the status of the unit progress'], true)
        ),
    ],
    [
        'method'      => 'post',
        'route'       => '/module/LMSUnitProgress/{id}/ltilaunch',
        'class'       => LMSUnitLTIController::class,
        'function'    => 'startLaunch',
        'description' => 'starts the LTI 1.3 launch of the online unit of a unit progress; only the user of the participant of the enrollment can start it',
        'options'     => ['noAuth' => false, 'adminOnly' => false],
        'parameters'  => [
            'id' => [
                'in'          => 'path',
                'type'        => ValidationMiddleware::TYPE_GUID,
                'description' => 'the id of the unit progress',
                'example'     => '3c1d2b9a-6f0e-4a1b-8c7d-2e5f4a3b1c0d',
                'required'    => true,
            ],
        ],
        'responses'   => $openAPI->json('the login url at the tool the browser opens to start the launch. 400 when the unit is locked or has no LTI content, 403 when the current user is not the user of the participant, 404 when the unit progress does not exist, 503 when the platform is not configured')->object(
            $openAPI->property('url', ValidationMiddleware::TYPE_STRING, 'https://moodle.spicecrm.cloud/enrol/lti/login.php?iss=...&login_hint=...', ['description' => 'the third party initiated login url at the tool'], true)
        ),
    ],
    [
        'method'      => 'get',
        'route'       => '/module/LMSUnitProgress/lti/authorize',
        'class'       => LMSUnitLTIController::class,
        'function'    => 'authorizeLaunch',
        'description' => 'the OIDC authentication endpoint of the LTI 1.3 platform, called by the browser on its way back from the login at the tool',
        'options'     => ['noAuth' => true, 'validate' => false],
        'parameters'  => $authorizeParameters,
        'responses'   => $authorizeResponses,
    ],
    [
        'method'      => 'post',
        'route'       => '/module/LMSUnitProgress/lti/authorize',
        'class'       => LMSUnitLTIController::class,
        'function'    => 'authorizeLaunch',
        'description' => 'the OIDC authentication endpoint of the LTI 1.3 platform, for tools that send the authentication request as form post',
        'options'     => ['noAuth' => true, 'validate' => false],
        'parameters'  => array_map(fn(array $parameter): array => array_merge($parameter, ['in' => 'body']), $authorizeParameters),
        'responses'   => $authorizeResponses,
    ],
    [
        'method'      => 'get',
        'route'       => '/module/LMSCourseUnits/{id}/lti/lineitem',
        'class'       => LMSUnitLTIController::class,
        'function'    => 'getLineItem',
        'description' => 'the line item of an online unit for the LTI assignment and grade services; needs a bearer access token of the platform',
        'options'     => ['noAuth' => true, 'validate' => false],
        'parameters'  => ['id' => $unitIdParameter],
        'responses'   => $openAPI->json('the line item as application/vnd.ims.lis.v2.lineitem+json. 401 without a valid access token, 404 when the unit does not exist')->object(
            $openAPI->property('id', ValidationMiddleware::TYPE_STRING, 'https://crm.example.com/api/module/LMSCourseUnits/7e2b51d0-2c6f-4c2e-9d6c-5b3f0a7d1e44/lti/lineitem', ['description' => 'the url of the line item'], true),
            $openAPI->property('scoreMaximum', ValidationMiddleware::TYPE_NUMERIC, '100', ['description' => 'always 100, the score is kept in percent'], true),
            $openAPI->property('label', ValidationMiddleware::TYPE_STRING, 'Data protection basics', ['description' => 'the name of the unit'], true),
            $openAPI->property('resourceLinkId', ValidationMiddleware::TYPE_STRING, '7e2b51d0-2c6f-4c2e-9d6c-5b3f0a7d1e44', ['description' => 'the resource link id of the launch, the id of the unit'], true)
        ),
    ],
    [
        'method'      => 'post',
        'route'       => '/module/LMSCourseUnits/{id}/lti/lineitem/scores',
        'class'       => LMSUnitLTIController::class,
        'function'    => 'postScore',
        'description' => 'takes the score the tool reports for a participant on an online unit and completes the unit progress once the activity is completed or fully graded with at least the minimum score of the unit; needs a bearer access token of the platform',
        'options'     => ['noAuth' => true, 'validate' => false],
        'parameters'  => [
            'id'               => $unitIdParameter,
            'userId'           => ['in' => 'body', 'type' => ValidationMiddleware::TYPE_STRING, 'description' => 'the subject of the launch, the id of the user of the participant', 'example' => '1', 'required' => true],
            'scoreGiven'       => ['in' => 'body', 'type' => ValidationMiddleware::TYPE_NUMERIC, 'description' => 'the score reached', 'example' => '8', 'required' => false],
            'scoreMaximum'     => ['in' => 'body', 'type' => ValidationMiddleware::TYPE_NUMERIC, 'description' => 'the maximum score', 'example' => '10', 'required' => false],
            'activityProgress' => ['in' => 'body', 'type' => ValidationMiddleware::TYPE_STRING, 'description' => 'Initialized, Started, InProgress, Submitted or Completed', 'example' => 'Completed', 'required' => true],
            'gradingProgress'  => ['in' => 'body', 'type' => ValidationMiddleware::TYPE_STRING, 'description' => 'FullyGraded, Pending, PendingManual, Failed or NotReady', 'example' => 'FullyGraded', 'required' => true],
            'timestamp'        => ['in' => 'body', 'type' => ValidationMiddleware::TYPE_STRING, 'description' => 'when the score was set, ISO 8601', 'example' => '2026-11-10T15:30:00+00:00', 'required' => true],
        ],
        'responses'   => $openAPI->empty('the score is stored on the unit progress. 400 when the score names no user, 401 without a valid access token, 404 when the user has no open enrollment with this unit'),
    ],
];

$RESTManager->registerRoutes($routes);
