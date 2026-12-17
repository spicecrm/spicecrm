<?php
/***** SPICE-HEADER-SPACEHOLDER *****/

use SpiceCRM\includes\Middleware\ValidationMiddleware;
use SpiceCRM\includes\RESTManager;
use SpiceCRM\includes\SpiceOfficeTemplate\api\controllers\SpiceOfficeTemplateController;
use SpiceCRM\includes\SpiceOfficeTemplate\SpiceOfficeTemplate;
use SpiceCRM\includes\SpiceSwagger\OpenApiResponse;

$RESTManager = RESTManager::getInstance();
# isActive tells the frontend whether office files get a pdf preview
$RESTManager->registerExtension('spiceofficetemplate', '1.0', ['isActive' => SpiceOfficeTemplate::isConfigured()]);

$openAPI = new OpenApiResponse();

$routes = [
    [
        'method'      => 'post',
        'route'       => '/common/officetemplate/module/{module}/{id}/byfield/{fieldprefix}',
        'class'       => SpiceOfficeTemplateController::class,
        'function'    => 'uploadFileWithPdf',
        'description' => 'store an uploaded file in a file field of a record and its pdf rendition in the matching <fieldprefix>_pdf field: a pdf as it is, an office file converted by the office template service (DocumentParser.serviceUrl) with its {{...}} placeholders left as they are; any other file, or an office file while no service is configured, is stored without a rendition and the <fieldprefix>_pdf field is cleared',
        'options'     => ['noAuth' => false, 'adminOnly' => false],
        'parameters'  => [
            'module' => [
                'in'          => 'path',
                'type'        => ValidationMiddleware::TYPE_MODULE,
                'description' => 'the module of the record',
                'example'     => 'Documents',
                'required'    => true,
            ],
            'id' => [
                'in'          => 'path',
                'type'        => ValidationMiddleware::TYPE_GUID,
                'description' => 'the id of the record',
                'example'     => '894562d5-d74b-4587-a10a-fabe7ec2f696',
                'required'    => true,
            ],
            'fieldprefix' => [
                'in'          => 'path',
                'type'        => ValidationMiddleware::TYPE_STRING,
                'description' => 'the file field taking the original, the pdf goes to <fieldprefix>_pdf',
                'example'     => 'file',
                'required'    => true,
            ],
            'file' => [
                'in'          => 'body',
                'type'        => ValidationMiddleware::TYPE_BASE64,
                'description' => 'the base64 encoded content of the file',
                'example'     => 'UEsDBBQABgAIAAAAIQ...',
                'required'    => true,
            ],
            'file_name' => [
                'in'          => 'body',
                'type'        => ValidationMiddleware::TYPE_STRING,
                'description' => 'the name of the file, its extension decides whether it is converted as office file',
                'example'     => 'Verfahrensanweisung.docx',
                'required'    => true,
            ],
            'file_mime_type' => [
                'in'          => 'body',
                'type'        => ValidationMiddleware::TYPE_STRING,
                'description' => 'the mime type of the file',
                'example'     => 'application/vnd.openxmlformats-officedocument.wordprocessingml.document',
                'required'    => true,
            ],
        ],
        'responses'   => $openAPI->beanAsJson('the record with its new <fieldprefix>_* and <fieldprefix>_pdf_* fields. 400 when the record has no such file fields, 503 when the office template service is not available'),
    ],
];

$RESTManager->registerRoutes($routes);
