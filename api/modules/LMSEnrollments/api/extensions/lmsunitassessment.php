<?php
/***** SPICE-HEADER-SPACEHOLDER *****/

use SpiceCRM\includes\Middleware\ValidationMiddleware;
use SpiceCRM\includes\RESTManager;
use SpiceCRM\includes\SpiceSwagger\OpenApiResponse;
use SpiceCRM\modules\LMSEnrollments\api\controllers\LMSUnitAssessmentController;
use SpiceCRM\modules\LMSEnrollments\LMSMoodleCourseReader;

$RESTManager = RESTManager::getInstance();
# moodle tells whether the Moodle course of an online unit can be read as content of an assessment
$RESTManager->registerExtension('lmsunitassessment', '1.0', ['moodle' => LMSMoodleCourseReader::isConfigured()]);

$openAPI = new OpenApiResponse();

$progressIdParameter = [
    'in'          => 'path',
    'type'        => ValidationMiddleware::TYPE_GUID,
    'description' => 'the id of the unit progress',
    'example'     => '3c1d2b9a-6f0e-4a1b-8c7d-2e5f4a3b1c0d',
    'required'    => true,
];

$routes = [
    [
        'method'      => 'get',
        'route'       => '/module/LMSCourses/{id}/assessment/sources',
        'class'       => LMSUnitAssessmentController::class,
        'function'    => 'getSources',
        'description' => 'lists the units of a course an AI assessment can ask about (online, classroom and self-study units, in their order) with the content that can be read from each: the Moodle course of an online unit when Moodle is configured, and the documents and materials with a released PDF. A unit without such content cannot be a source. Requires edit access to course units',
        'options'     => ['noAuth' => false, 'adminOnly' => false],
        'parameters'  => [
            'id' => [
                'in'          => 'path',
                'type'        => ValidationMiddleware::TYPE_GUID,
                'description' => 'the id of the course',
                'example'     => 'a78f9a29-5cc1-98f2-b36c-376123d0a1bd',
                'required'    => true,
            ],
        ],
        'responses'   => $openAPI->json('the units in their order, an empty list for an unknown course. 403 when the user may not edit course units')->arrayOfObjects(
            $openAPI->property('id', ValidationMiddleware::TYPE_GUID, '91c38bef-94c2-4d16-46ea-11c7a53bcfbe', ['description' => 'the id of the unit'], true),
            $openAPI->property('name', ValidationMiddleware::TYPE_STRING, 'Workshop vor Ort', ['description' => 'the name of the unit'], true),
            $openAPI->property('delivery', ValidationMiddleware::TYPE_STRING, 'classroom', ['description' => 'the delivery of the unit: online_lti, classroom or self_study'], true),
            $openAPI->property('moodleCourseId', ValidationMiddleware::TYPE_NUMERIC, '12', ['description' => 'the Moodle course read for an online unit, null when there is none or Moodle is not configured'], true),
            $openAPI->property('documents', ValidationMiddleware::TYPE_ARRAY, '["Präsentation Workshop"]', ['description' => 'the names of the documents and materials with a released PDF'], true),
            $openAPI->property('isReadable', ValidationMiddleware::TYPE_BOOL, 'true', ['description' => 'true when the unit has content an assessment can read'], true)
        ),
    ],
    [
        'method'      => 'get',
        'route'       => '/module/LMSCourseUnits/assessment/agents',
        'class'       => LMSUnitAssessmentController::class,
        'function'    => 'getAgents',
        'description' => 'lists the AI agents an AI assessment unit can use to write its questions: the prompts of the system and the custom prompts whose answer schema requires a list of questions, sorted by name. Requires edit access to course units',
        'options'     => ['noAuth' => false, 'adminOnly' => false],
        'responses'   => $openAPI->json('the agents, each with its name, which the unit keeps, and its description. 403 when the user may not edit course units')->arrayOfObjects(
            $openAPI->property('name', ValidationMiddleware::TYPE_STRING, 'LMS Training Assessment', ['description' => 'the name of the prompt'], true),
            $openAPI->property('description', ValidationMiddleware::TYPE_STRING, 'writes the multiple choice questions of an assessment unit', ['description' => 'what the prompt does'], true)
        ),
    ],
    [
        'method'      => 'post',
        'route'       => '/module/LMSUnitProgress/{id}/assessment',
        'class'       => LMSUnitAssessmentController::class,
        'function'    => 'startAssessment',
        'description' => 'starts the AI assessment of a unit: the agent of the unit reads the content of its source units (their descriptions, the Moodle courses of online units and the documents of self-study units) and writes new multiple choice questions with four options each; only the user of the participating employee can start it. The right answers stay on the server',
        'options'     => ['noAuth' => false, 'adminOnly' => false],
        'parameters'  => [
            'id'       => $progressIdParameter,
            'language' => [
                'in'          => 'body',
                'type'        => ValidationMiddleware::TYPE_STRING,
                'description' => 'the language the user works in, the questions are written in it; the language preference of the user when empty or not a system language',
                'example'     => 'de_DE',
                'required'    => false,
            ],
        ],
        'responses'   => $openAPI->json('a new attempt (skill assessment) with the questions without their right answers. 400 when the unit is locked or completed, 403 when the current user is not the participant, 404 when the unit progress does not exist, 503 when a source unit has a Moodle course and Moodle is not configured or does not answer')->object(
            $openAPI->property('skillAssessmentId', ValidationMiddleware::TYPE_GUID, '5b0e7f3c-1a2d-4c5e-8f9a-0b1c2d3e4f5a', ['description' => 'the attempt, which logs questions, answers and grading'], true),
            $openAPI->property('questions', ValidationMiddleware::TYPE_ARRAY, '[{"question":"Who is the Quality Manager?","options":["Yesenia","Christian","Siti","Ayu"]}]', ['description' => 'the questions, each with its text and four options'], true),
            $openAPI->property('passMark', ValidationMiddleware::TYPE_NUMERIC, '4', ['description' => 'the right answers needed to pass'], true)
        ),
    ],
    [
        'method'      => 'post',
        'route'       => '/module/LMSUnitProgress/{id}/assessment/answers',
        'class'       => LMSUnitAssessmentController::class,
        'function'    => 'submitAnswers',
        'description' => 'scores the answers to the open assessment; with enough right answers the unit progress is completed with the date and the rate of right answers. The questions are used up either way, another try starts a new assessment',
        'options'     => ['noAuth' => false, 'adminOnly' => false],
        'parameters'  => [
            'id'      => $progressIdParameter,
            'answers' => [
                'in'          => 'body',
                'type'        => ValidationMiddleware::TYPE_ARRAY,
                'description' => 'the index (0 to 3) of the chosen option per question, in the order of the questions',
                'example'     => '[0, 2, 1, 3, 0]',
                'required'    => true,
            ],
        ],
        'responses'   => $openAPI->json('the result. 400 when no assessment is open or the answers do not match its questions, 403 when the current user is not the participant')->object(
            $openAPI->property('correct', ValidationMiddleware::TYPE_NUMERIC, '4', ['description' => 'the right answers'], true),
            $openAPI->property('total', ValidationMiddleware::TYPE_NUMERIC, '5', ['description' => 'the questions'], true),
            $openAPI->property('passMark', ValidationMiddleware::TYPE_NUMERIC, '4', ['description' => 'the right answers needed to pass'], true),
            $openAPI->property('passed', ValidationMiddleware::TYPE_BOOL, 'true', ['description' => 'true when the unit is completed'], true),
            $openAPI->property('rightOptions', ValidationMiddleware::TYPE_ARRAY, '[0, 2, 1, 3, 1]', ['description' => 'the index of the right option per question'], true)
        ),
    ],
];

$RESTManager->registerRoutes($routes);
