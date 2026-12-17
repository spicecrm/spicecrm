<?php
/***** SPICE-HEADER-SPACEHOLDER *****/

use SpiceCRM\includes\Middleware\ValidationMiddleware;
use SpiceCRM\includes\RESTManager;
use SpiceCRM\includes\SpiceSwagger\OpenApiResponse;
use SpiceCRM\modules\LMSEnrollments\api\controllers\LMSMyTrainingsController;

$RESTManager = RESTManager::getInstance();
$RESTManager->registerExtension('lmsmytrainings', '1.0');

$openAPI = new OpenApiResponse();

$routes = [
    [
        'method'      => 'get',
        'route'       => '/module/LMSEnrollments/my',
        'class'       => LMSMyTrainingsController::class,
        'function'    => 'getMine',
        'description' => 'the learning of the current user, read from the person the user stands for: the enrollments that are requested, invited, enrolled, in progress or completed, each with its status, the one due first first, each with its units in sequence (status, sessions of classroom units with seats and the own booking, documents of self-study units with their confirmation, assessment attempts), the booked session of today whose check-in is open, and the next step in the priority check in, continue an online unit, read a document, take the assessment, book a session; and the skills the person holds with level and expiry. Empty lists when the user stands for no person',
        'options'     => ['noAuth' => false, 'adminOnly' => false],
        'parameters'  => [],
        'responses'   => $openAPI->json('the learning of the current user')->object(
            $openAPI->property('enrollments', ValidationMiddleware::TYPE_ARRAY, '[{"id":"bcd7415a-b47c-4a66-97ff-f624bf7e8d82","courseName":"Intro","enrollmentNo":3,"status":"in_progress","dateCompleted":null,"dateDue":null,"isOverdue":false,"units":[],"todaySession":null,"action":{"type":"launch","progressId":"5f589299-9be3-7654-9b7e-6af41980ad95","unitId":"91c38bef-94c2-4d16-46ea-11c7a53bcfbe","sessionId":null}}]',
                ['description' => 'the enrollments with their status, units, the session of today and the next step'], true),
            $openAPI->property('skills', ValidationMiddleware::TYPE_ARRAY, '[{"name":"LBL_PROBLEM_IDENTIFICATION","level":"advanced","levelNumber":3,"validUntil":"2027-11-11"}]',
                ['description' => 'the skills of the person: name (a label of the skill tree), level, its place among the levels and the expiry'], true),
            $openAPI->property('available', ValidationMiddleware::TYPE_ARRAY, '[{"courseId":"a78f9a29-5cc1-98f2-b36c-376123d0a1bd","name":"Intro","description":"","enrollmentType":"open","state":"enroll"}]',
                ['description' => 'the published courses the employee can enroll in (state enroll), request (request), accept an invitation for (accept) or has requested (requested); open and approval courses for every employee, invitation courses only for the invited, enforced courses never'], true)
        ),
    ],
    [
        'method'      => 'post',
        'route'       => '/module/LMSCourses/{id}/enrollment',
        'class'       => LMSMyTrainingsController::class,
        'function'    => 'enroll',
        'description' => 'enrolls the current employee in a published course by its enrollment type: an open course enrolls at once, a course with approval creates a request that HR or the manager approves, a course by invitation accepts the open invitation of the employee. Enforced courses are enrolled by HR, a workflow or the manager',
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
        'responses'   => $openAPI->json('the enrollment. 400 when the course is not published or the employee has an open enrollment in it; 403 when the user stands for no employee, the course is enforced or the employee is not invited; 404 when the course does not exist')->object(
            $openAPI->property('enrollmentId', ValidationMiddleware::TYPE_GUID, 'bcd7415a-b47c-4a66-97ff-f624bf7e8d82', ['description' => 'the id of the enrollment'], true),
            $openAPI->property('status', ValidationMiddleware::TYPE_STRING, 'enrolled', ['description' => 'enrolled, or requested for a course with approval'], true)
        ),
    ],
];

$RESTManager->registerRoutes($routes);
