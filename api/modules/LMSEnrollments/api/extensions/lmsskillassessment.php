<?php
/***** SPICE-HEADER-SPACEHOLDER *****/

use SpiceCRM\includes\Middleware\ValidationMiddleware;
use SpiceCRM\includes\RESTManager;
use SpiceCRM\includes\SpiceSwagger\OpenApiResponse;
use SpiceCRM\modules\LMSEnrollments\api\controllers\LMSSkillAssessmentController;

$RESTManager = RESTManager::getInstance();
$RESTManager->registerExtension('lmsskillassessment', '1.0');

$openAPI = new OpenApiResponse();

$routes = [
    [
        'method'      => 'post',
        'route'       => '/module/LMSUnitProgress/{id}/questionnaire',
        'class'       => LMSSkillAssessmentController::class,
        'function'    => 'startQuestionnaire',
        'description' => 'starts a new attempt at the questionnaire of a questionnaire unit: a skill assessment of the participant, which is the parent of the questionnaire participation the participant fills in. Only the user of the participant of the enrollment can start it',
        'options'     => ['noAuth' => false, 'adminOnly' => false],
        'parameters'  => [
            'id' => ['in' => 'path', 'type' => ValidationMiddleware::TYPE_GUID, 'description' => 'the id of the unit progress', 'example' => '3c1d2b9a-6f0e-4a1b-8c7d-2e5f4a3b1c0d', 'required' => true],
        ],
        'responses'   => $openAPI->json('the attempt and the questionnaire to fill in. 400 when the unit is locked or completed or has no questionnaire, 403 when the current user is not the participant, 404 when the unit progress does not exist')->object(
            $openAPI->property('skillAssessmentId', ValidationMiddleware::TYPE_GUID, '5b0e7f3c-1a2d-4c5e-8f9a-0b1c2d3e4f5a', ['description' => 'the skill assessment, the parent of the questionnaire participation'], true),
            $openAPI->property('questionnaireId', ValidationMiddleware::TYPE_GUID, '0c4e1b7a-9d2f-4e3a-8b6c-1f5d7a9e2c40', ['description' => 'the questionnaire of the unit'], true)
        ),
    ],
    [
        'method'      => 'post',
        'route'       => '/module/SkillAssessments/{id}/questionnaire/complete',
        'class'       => LMSSkillAssessmentController::class,
        'function'    => 'completeQuestionnaire',
        'description' => 'evaluates a questionnaire attempt once its questionnaire participation is completed: the points of the chosen options against the points the unit needs. A pass completes the unit progress',
        'options'     => ['noAuth' => false, 'adminOnly' => false],
        'parameters'  => [
            'id' => ['in' => 'path', 'type' => ValidationMiddleware::TYPE_GUID, 'description' => 'the id of the skill assessment', 'example' => '5b0e7f3c-1a2d-4c5e-8f9a-0b1c2d3e4f5a', 'required' => true],
        ],
        'responses'   => $openAPI->json('the result. 400 when the attempt is no open questionnaire attempt or its questionnaire is not completed, 403 when the current user is not the participant, 404 when it does not exist')->object(
            $openAPI->property('points', ValidationMiddleware::TYPE_NUMERIC, '12', ['description' => 'the points of the chosen options'], true),
            $openAPI->property('passScore', ValidationMiddleware::TYPE_NUMERIC, '10', ['description' => 'the points needed to pass'], true),
            $openAPI->property('passed', ValidationMiddleware::TYPE_BOOL, 'true', ['description' => 'true when the unit is completed'], true)
        ),
    ],
    [
        'method'      => 'get',
        'route'       => '/module/LMSCourses/{id}/assessments/results',
        'class'       => LMSSkillAssessmentController::class,
        'function'    => 'getCourseResults',
        'description' => 'the results of the assessment steps (AI and questionnaire units) of a course, in their order: the submitted attempts passed and failed, the participants who submitted one and the average attempts per participant',
        'options'     => ['noAuth' => false, 'adminOnly' => false],
        'parameters'  => [
            'id' => ['in' => 'path', 'type' => ValidationMiddleware::TYPE_GUID, 'description' => 'the id of the course', 'example' => 'a78f9a29-5cc1-98f2-b36c-376123d0a1bd', 'required' => true],
        ],
        'responses'   => $openAPI->json('the steps, an empty list for a course without assessment steps. 403 when the user may not see courses')->arrayOfObjects(
            $openAPI->property('id', ValidationMiddleware::TYPE_GUID, '91c38bef-94c2-4d16-46ea-11c7a53bcfbe', ['description' => 'the id of the unit'], true),
            $openAPI->property('name', ValidationMiddleware::TYPE_STRING, 'Abschluss-Assessment', ['description' => 'the name of the unit'], true),
            $openAPI->property('delivery', ValidationMiddleware::TYPE_STRING, 'skill_assessment', ['description' => 'skill_assessment or questionnaire'], true),
            $openAPI->property('passed', ValidationMiddleware::TYPE_NUMERIC, '4', ['description' => 'attempts passed'], true),
            $openAPI->property('failed', ValidationMiddleware::TYPE_NUMERIC, '2', ['description' => 'attempts failed'], true),
            $openAPI->property('participants', ValidationMiddleware::TYPE_NUMERIC, '5', ['description' => 'participants with at least one attempt'], true),
            $openAPI->property('averageAttempts', ValidationMiddleware::TYPE_NUMERIC, '1.4', ['description' => 'attempts per participant'], true)
        ),
    ],
];

$RESTManager->registerRoutes($routes);
