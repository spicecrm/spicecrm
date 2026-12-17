<?php
/***** SPICE-HEADER-SPACEHOLDER *****/

use SpiceCRM\includes\Middleware\ValidationMiddleware;
use SpiceCRM\includes\RESTManager;
use SpiceCRM\includes\SpiceSwagger\OpenApiResponse;
use SpiceCRM\modules\LMSEnrollments\api\controllers\LMSSkillGrantController;

$RESTManager = RESTManager::getInstance();
$RESTManager->registerExtension('lmsskillgrant', '1.0');

$openAPI = new OpenApiResponse();

$routes = [
    [
        'method'      => 'get',
        'route'       => '/module/LMSEnrollments/{id}/skills',
        'class'       => LMSSkillGrantController::class,
        'function'    => 'getPreview',
        'description' => 'the skills the course of an enrollment grants and what the completion does to the skills of the participant: a skill not held is added, a lower level is raised, a same or higher level is kept, and the validity is extended from the later of the old expiry and the completion when the course skill defines an extension. Once the enrollment is completed it shows the skills as they are. 403 when the current user may not see the enrollment, 404 when it does not exist',
        'options'     => ['noAuth' => false, 'adminOnly' => false],
        'parameters'  => [
            'id' => [
                'in'          => 'path',
                'type'        => ValidationMiddleware::TYPE_GUID,
                'description' => 'the id of the enrollment',
                'example'     => 'bcd7415a-b47c-4a66-97ff-f624bf7e8d82',
                'required'    => true,
            ],
        ],
        'responses'   => $openAPI->json('the skill preview')->object(
            $openAPI->property('holdsSkills', ValidationMiddleware::TYPE_BOOL, 'true', ['description' => 'false when the participant holds no skills; the completion is recorded without skills'], true),
            $openAPI->property('isApplied', ValidationMiddleware::TYPE_BOOL, 'false', ['description' => 'true once the enrollment is completed and the skills are applied'], true),
            $openAPI->property('skills', ValidationMiddleware::TYPE_ARRAY, '[{"name":"SAP FI","grantedLevel":"advanced","currentLevel":"beginner","validUntil":"2026-03-31","levelAfter":"advanced","validUntilAfter":"2027-11-11","outcome":"raised"}]',
                ['description' => 'per granted skill: name, granted level, current level and expiry, level and expiry after the completion, outcome new, raised or kept'], true)
        ),
    ],
];

$RESTManager->registerRoutes($routes);
