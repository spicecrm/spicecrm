<?php
/***** SPICE-HEADER-SPACEHOLDER *****/

use SpiceCRM\includes\Middleware\ValidationMiddleware;
use SpiceCRM\includes\RESTManager;
use SpiceCRM\includes\SpiceSwagger\OpenApiResponse;
use SpiceCRM\modules\Agreements\api\controllers\AgreementsController;

/**
 * get a Rest Manager Instance
 */
$RESTManager = RESTManager::getInstance();

/**
 * register the Extension
 */
$RESTManager->registerExtension('agreements', '1.0');

$openAPI = new OpenApiResponse();

$routes = [
    [
        'method' => 'post',
        'route' => '/module/Agreements/{id}/pdffromtemplate/{documentId}',
        'class' => AgreementsController::class,
        'function' => 'createPdfFromTemplate',
        'description' => 'renders the released Word revision of a Document with the merge fields filled from the parent record of the agreement (parent_type/parent_id) and attaches the result as PDF to the agreement',
        'options' => ['noAuth' => false, 'adminOnly' => false, 'validate' => true],
        'parameters' => [
            'id' => [
                'in' => 'path',
                'description' => 'the id of the agreement the PDF is rendered for and attached to',
                'type' => ValidationMiddleware::TYPE_GUID,
                'required' => true,
                'example' => '894562d5-d74b-4587-a10a-fabe7ec2f696',
            ],
            'documentId' => [
                'in' => 'path',
                'description' => 'the id of the Document whose released Word revision is used as template',
                'type' => ValidationMiddleware::TYPE_GUID,
                'required' => true,
                'example' => '3f1c2a7e-5b8d-4c6f-9a0e-2d7b1c4e8f90',
            ],
        ],
        'responses' => $openAPI->json('the attachment that was created on the agreement for the generated PDF. A 400 with the label MSG_AGREEMENT_NO_PARENT means the agreement has no parent record to fill the merge fields from, MSG_AGREEMENT_TEMPLATE_NO_DOCX that the Document has no released Word revision, MSG_DOCX_EDITOR_NOT_CONFIGURED that the DocX editor service is not set up')->object(
            $openAPI->property('id', ValidationMiddleware::TYPE_GUID, '7d2e9b4a-1c3f-4e5a-8b6d-0f9e2c1a3b5d', [], true),
            $openAPI->property('filename', ValidationMiddleware::TYPE_STRING, 'Service Agreement - NDA Template.pdf', [], true),
            $openAPI->property('filesize', ValidationMiddleware::TYPE_NUMERIC, '48213', [], true),
            $openAPI->property('file_mime_type', ValidationMiddleware::TYPE_STRING, 'application/pdf', [], true),
            $openAPI->property('filemd5', ValidationMiddleware::TYPE_STRING, '9e107d9d372bb6826bd81d3542a419d6', [], true),
        ),
    ],
];

$RESTManager->registerRoutes($routes);
