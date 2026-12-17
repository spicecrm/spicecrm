<?php
/***** SPICE-HEADER-SPACEHOLDER *****/

use SpiceCRM\includes\Middleware\ValidationMiddleware;
use SpiceCRM\includes\RESTManager;
use SpiceCRM\includes\SpiceSwagger\OpenApiResponse;
use SpiceCRM\modules\LMSEnrollments\api\controllers\LMSCourseSessionController;

$RESTManager = RESTManager::getInstance();
$RESTManager->registerExtension('lmscoursesession', '1.0');

$openAPI = new OpenApiResponse();

$sessionIdParameter = [
    'in'          => 'path',
    'type'        => ValidationMiddleware::TYPE_GUID,
    'description' => 'the id of the classroom session',
    'example'     => '5b2c7e1a-3d4f-4e6a-9b8c-1d2e3f4a5b6c',
    'required'    => true,
];

$routes = [
    [
        'method'      => 'post',
        'route'       => '/module/LMSCourseSessions/{id}/booking',
        'class'       => LMSCourseSessionController::class,
        'function'    => 'book',
        'description' => 'books a seat of a classroom session open for enrollment for an enrollment of its course; the participant books for themself, other users need the create right on LMSSessionAttendances. The seat is taken in one statement, so the capacity cannot be exceeded by two bookings at the same time',
        'options'     => ['noAuth' => false, 'adminOnly' => false],
        'parameters'  => [
            'id'           => $sessionIdParameter,
            'enrollmentId' => [
                'in'          => 'body',
                'type'        => ValidationMiddleware::TYPE_GUID,
                'description' => 'the id of the enrollment the seat is booked for',
                'example'     => 'bcd7415a-b47c-4a66-97ff-f624bf7e8d82',
                'required'    => true,
            ],
        ],
        'responses'   => $openAPI->json('the booking. 400 when the session is not open for enrollment or over, the enrollment belongs to another course or is closed, its unit is locked or completed, or the session is already booked; 403 when the current user may not book for the enrollment; 404 when the session or the enrollment does not exist; 409 when the session is full')->object(
            $openAPI->property('attendanceId', ValidationMiddleware::TYPE_GUID, '7c1e2d3f-4a5b-6c7d-8e9f-0a1b2c3d4e5f', ['description' => 'the id of the attendance holding the seat'], true),
            $openAPI->property('booked', ValidationMiddleware::TYPE_NUMERIC, '7', ['description' => 'the booked seats of the session after the booking'], true),
            $openAPI->property('capacity', ValidationMiddleware::TYPE_NUMERIC, '10', ['description' => 'the seats of the session'], true)
        ),
    ],
    [
        'method'      => 'post',
        'route'       => '/module/LMSCourseSessions/{id}/checkin',
        'class'       => LMSCourseSessionController::class,
        'function'    => 'checkIn',
        'description' => 'checks the current user in for a session they booked, from 30 minutes before its start until its end: with the token of the QR code shown by the trainer, or without a token in the app when the unit allows self check-in. Checking in again returns the first check-in',
        'options'     => ['noAuth' => false, 'adminOnly' => false],
        'parameters'  => [
            'id'    => $sessionIdParameter,
            'token' => [
                'in'          => 'body',
                'type'        => ValidationMiddleware::TYPE_STRING,
                'description' => 'the check-in token from the QR code of the session; without it the check-in counts as made in the app',
                'example'     => '9f86d081884c7d659a2feaa0c55ad015',
                'required'    => false,
            ],
        ],
        'responses'   => $openAPI->json('the check-in. 400 when the check-in is not open or the current user has no booking for the session; 403 when the token is wrong or the unit only lets the trainer check in; 404 when the session does not exist')->object(
            $openAPI->property('attendanceId', ValidationMiddleware::TYPE_GUID, '7c1e2d3f-4a5b-6c7d-8e9f-0a1b2c3d4e5f', ['description' => 'the id of the attendance'], true),
            $openAPI->property('session', ValidationMiddleware::TYPE_STRING, 'Stage II · 2026-11-12 09:00', ['description' => 'the name of the session'], true),
            $openAPI->property('checkinAt', ValidationMiddleware::TYPE_DATETIME, '2026-11-12 08:47:12', ['description' => 'the time of the check-in, UTC'], true)
        ),
    ],
];

$RESTManager->registerRoutes($routes);
