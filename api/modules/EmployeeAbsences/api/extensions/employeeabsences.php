<?php
/***** SPICE-HEADER-SPACEHOLDER *****/

use SpiceCRM\includes\Middleware\ValidationMiddleware;
use SpiceCRM\includes\RESTManager;
use SpiceCRM\includes\SpiceSwagger\OpenApiResponse;
use SpiceCRM\modules\EmployeeAbsences\api\controllers\EmployeeAbsencesController;

/**
 * get a Rest Manager Instance
 */
$RESTManager = RESTManager::getInstance();
$openAPI = new OpenApiResponse();

/**
 * register the Extension
 */
$RESTManager->registerExtension('employeeabsences', '1.0');

$routes = [
    [
        'method' => 'get',
        'route' => '/module/EmployeeAbsences/timeline',
        'class' => EmployeeAbsencesController::class,
        'function' => 'getTimeline',
        'description' => 'returns every absence the current user may list whose period overlaps the given window, earliest start first. The absence carries its whole record, so the caller can render it without reading it again, plus the name of the employee it belongs to, which the caller groups its row on. A module filter narrows the absences down further, the delivered one leaves out the statuses that mean the absence does not take place. An absence carrying no employee is left out either way.',
        'options' => ['noAuth' => false, 'adminOnly' => false, 'validate' => true],
        'parameters' => [
            'date_start' => [
                'in' => 'query',
                'type' => ValidationMiddleware::TYPE_DATE,
                'description' => 'first day of the window, an absence ending before it is left out',
                'example' => '2026-09-14',
                'required' => true
            ],
            'date_end' => [
                'in' => 'query',
                'type' => ValidationMiddleware::TYPE_DATE,
                'description' => 'last day of the window, an absence starting after it is left out',
                'example' => '2026-10-11',
                'required' => true
            ],
            'modulefilter' => [
                'in' => 'query',
                'type' => ValidationMiddleware::TYPE_GUID,
                'description' => 'id of the module filter the absences are narrowed down by, none applied without it',
                'example' => 'b3e1a9f2-5c47-4d18-90a6-7f2c8d41e5b7',
                'required' => false
            ]
        ],
        'responses' => $openAPI->json('The absences touching the window, earliest start first')->arrayOfObjects(
            $openAPI->property('id', 'string', '61730f67-a510-3c66-b23f-7cc306d224a8', ['description' => 'id of the absence']),
            $openAPI->property('employee_id', 'string', '388adc3c-0785-7fcd-53bd-d71880ee6015', ['description' => 'id of the employee the absence belongs to, what the timeline groups its row on, never empty']),
            $openAPI->property('employee_fullname', 'string', 'Christian Knoll', ['description' => 'full name of the employee the absence belongs to, what the row is titled with']),
            $openAPI->property('employee_lastname', 'string', 'Knoll', ['description' => 'last name of the employee, what the timeline sorts its rows by']),
            $openAPI->property('date_start', 'string', '2026-09-14', ['description' => 'first day of the absence']),
            $openAPI->property('date_end', 'string', '2026-09-18', ['description' => 'last day of the absence']),
            $openAPI->property('type', 'string', 'Vacation', ['description' => 'type of the absence, the value the domain validation absencetypes holds the color for']),
            $openAPI->property('status', 'string', 'approved', ['description' => 'status of the absence']),
            $openAPI->property('description', 'string', 'Summer holidays', ['description' => 'description of the absence']),
            $openAPI->property('representative_name', 'string', 'Maria Muster', ['description' => 'name of the employee standing in during the absence']),
            $openAPI->property('summary_text', 'string', 'Vacation, 14.09.2026', ['description' => 'the text the record is listed under']),
            $openAPI->property('assigned_user_id', 'string', '1', ['description' => 'id of the user the absence is assigned to']),
            $openAPI->property('acl', 'object', '{"detail":true,"edit":false}', ['description' => 'what the current user may do with the absence']),
            $openAPI->property('...', 'string', '', ['description' => 'every other field of the absence record, mapped the same way the module list route maps it'])
        )
    ],
];

$RESTManager->registerRoutes($routes);
