<?php
/***** SPICE-HEADER-SPACEHOLDER *****/

use SpiceCRM\includes\Middleware\ValidationMiddleware;
use SpiceCRM\includes\RESTManager;
use SpiceCRM\includes\SpiceSwagger\OpenApiResponse;
use SpiceCRM\modules\LMSEnrollments\api\controllers\LMSSelfStudyController;

$RESTManager = RESTManager::getInstance();
$RESTManager->registerExtension('lmsselfstudy', '1.0');

$openAPI = new OpenApiResponse();

$progressIdParameter = [
    'in'          => 'path',
    'type'        => ValidationMiddleware::TYPE_GUID,
    'description' => 'the id of the unit progress of a self-study unit',
    'example'     => '3c1d2b9a-6f0e-4a1b-8c7d-2e5f4a3b1c0d',
    'required'    => true,
];

$documentsResponse = $openAPI->json('the documents of the unit in sequence, each with its latest released revision and the confirmation of the participant in Document Management; a document is unlocked once every document before it is confirmed')->arrayOfObjects(
    $openAPI->property('id', ValidationMiddleware::TYPE_GUID, '9a8b7c6d-5e4f-4a3b-8c2d-1e0f9a8b7c6d', ['description' => 'the id of the unit document'], true),
    $openAPI->property('documentId', ValidationMiddleware::TYPE_GUID, 'edf149bd-e1a0-b30e-f244-8ee37b3a5d01', ['description' => 'the id of the document'], true),
    $openAPI->property('name', ValidationMiddleware::TYPE_STRING, 'Quality policy', ['description' => 'the name of the document'], true),
    $openAPI->property('revisionId', ValidationMiddleware::TYPE_GUID, '3f7a042b-cd9f-a157-5d8f-b32aaa6684f1', ['description' => 'the latest released revision, null when the document has none'], true),
    $openAPI->property('revision', ValidationMiddleware::TYPE_STRING, '2', ['description' => 'the number of the released revision'], true),
    $openAPI->property('completionMode', ValidationMiddleware::TYPE_STRING, 'read_confirmation', ['description' => 'read_confirmation: the participant confirms having read it; opened: opening it confirms it'], true),
    $openAPI->property('confirmedAt', ValidationMiddleware::TYPE_DATETIME, '2026-11-11 09:12:00', ['description' => 'when the participant confirmed the released revision, UTC; null when not yet'], true),
    $openAPI->property('isUnlocked', ValidationMiddleware::TYPE_BOOL, 'true', ['description' => 'true once every document before it is confirmed'], true)
);

$routes = [
    [
        'method'      => 'get',
        'route'       => '/module/LMSUnitProgress/{id}/documents',
        'class'       => LMSSelfStudyController::class,
        'function'    => 'getDocuments',
        'description' => 'the documents of the self-study unit of a unit progress with their released revision and the confirmation of the participant. 403 when the current user may not see the unit progress, 404 when it does not exist',
        'options'     => ['noAuth' => false, 'adminOnly' => false],
        'parameters'  => ['id' => $progressIdParameter],
        'responses'   => $documentsResponse,
    ],
    [
        'method'      => 'post',
        'route'       => '/module/LMSUnitProgress/{id}/documents',
        'class'       => LMSSelfStudyController::class,
        'function'    => 'evaluateDocuments',
        'description' => 'updates the self-study unit of a unit progress from the read confirmations of its participant in Document Management, after the participant confirmed documents with the confirmation dialog of Document Management: the unit is in progress after the first confirmed document and completed once every document is confirmed. 400 when the unit is locked; 403 when the current user is not the participant or the participant cannot confirm documents; 404 when the unit progress does not exist',
        'options'     => ['noAuth' => false, 'adminOnly' => false],
        'parameters'  => ['id' => $progressIdParameter],
        'responses'   => $documentsResponse,
    ],
];

$RESTManager->registerRoutes($routes);
