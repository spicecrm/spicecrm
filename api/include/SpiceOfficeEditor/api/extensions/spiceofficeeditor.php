<?php
/***** SPICE-HEADER-SPACEHOLDER *****/

use SpiceCRM\includes\Middleware\ValidationMiddleware;
use SpiceCRM\includes\RESTManager;
use SpiceCRM\includes\SpiceOfficeEditor\api\controllers\SpiceOfficeEditorController;
use SpiceCRM\includes\SpiceOfficeEditor\SpiceOfficeEditor;
use SpiceCRM\includes\SpiceSwagger\OpenApiResponse;

$RESTManager = RESTManager::getInstance();
# isActive tells the frontend whether the office editor can be offered
$RESTManager->registerExtension('spiceofficeeditor', '1.0', ['isActive' => SpiceOfficeEditor::isConfigured()]);

$openAPI = new OpenApiResponse();

$fileIdParameter = [
    'in'          => 'path',
    'type'        => ValidationMiddleware::TYPE_GUID,
    'description' => 'the WOPI file id, which is the id of the record holding the file',
    'example'     => '894562d5-d74b-4587-a10a-fabe7ec2f696',
    'required'    => true,
];
$accessTokenParameter = [
    'in'          => 'query',
    'type'        => ValidationMiddleware::TYPE_STRING,
    'description' => 'the access token issued with the editing session',
    'example'     => 'eyJ1IjoiMSIsIm0iOiJEb2N1bWVudHMifQ.4f1c...',
    'required'    => true,
];

$routes = [
    [
        'method'      => 'post',
        'route'       => '/common/officeeditor/module/{module}/{id}/byfield/{fieldprefix}/session',
        'class'       => SpiceOfficeEditorController::class,
        'function'    => 'createSession',
        'description' => 'open a Collabora Online editing session on the office file in a file field of a record',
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
                'description' => 'the file field holding the office file',
                'example'     => 'file',
                'required'    => true,
            ],
            'origin' => [
                'in'          => 'body',
                'type'        => ValidationMiddleware::TYPE_STRING,
                'description' => 'the origin of the page embedding the editor, the editor posts its messages to it',
                'example'     => 'https://crm.example.com',
                'required'    => true,
            ],
            'language' => [
                'in'          => 'body',
                'type'        => ValidationMiddleware::TYPE_STRING,
                'description' => 'the ui language of the editor',
                'example'     => 'de_DE',
                'required'    => true,
            ],
        ],
        'responses'   => $openAPI->json('the editor url to post the access token to in an iframe. 400 when the field holds no office file, 503 when Collabora is not available')->object(
            $openAPI->property('actionUrl', ValidationMiddleware::TYPE_STRING, 'http://localhost:9980/browser/febe91b271/cool.html?WOPISrc=...', [], true),
            $openAPI->property('accessToken', ValidationMiddleware::TYPE_STRING, 'eyJ1IjoiMSIsIm0iOiJEb2N1bWVudHMifQ.4f1c...', [], true),
            $openAPI->property('accessTokenTtl', ValidationMiddleware::TYPE_NUMERIC, '1794244000000', [], true),
        ),
    ],
    [
        'method'      => 'post',
        'route'       => '/common/officeeditor/module/{module}/{id}/byfield/{fieldprefix}/blank',
        'class'       => SpiceOfficeEditorController::class,
        'function'    => 'createBlankFile',
        'description' => 'store a blank Word, Excel or PowerPoint file named after the record in a file field, with its pdf rendition in <fieldprefix>_pdf, so it can be opened in the office editor',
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
                'description' => 'the file field taking the blank file',
                'example'     => 'file',
                'required'    => true,
            ],
            'type' => [
                'in'          => 'body',
                'type'        => ValidationMiddleware::TYPE_ENUM,
                'options'     => ['docx', 'xlsx', 'pptx'],
                'description' => 'the kind of file: docx (Word), xlsx (Excel) or pptx (PowerPoint)',
                'example'     => 'docx',
                'required'    => true,
            ],
        ],
        'responses'   => $openAPI->beanAsJson('the record with its new <fieldprefix>_* and <fieldprefix>_pdf_* fields. 400 for an unknown type, 503 when the office template service is not available'),
    ],
    [
        'method'      => 'get',
        'route'       => '/common/officeeditor/wopi/files/{fileid}',
        'class'       => SpiceOfficeEditorController::class,
        'function'    => 'checkFileInfo',
        'description' => 'WOPI CheckFileInfo, called by Collabora Online and authorized by the access token',
        'options'     => ['noAuth' => true, 'validate' => false],
        'parameters'  => ['fileid' => $fileIdParameter, 'access_token' => $accessTokenParameter],
        'responses'   => $openAPI->json('the WOPI file properties. 401 when the access token is invalid')->object(
            $openAPI->property('BaseFileName', ValidationMiddleware::TYPE_STRING, 'Verfahrensanweisung.docx', [], true),
            $openAPI->property('Size', ValidationMiddleware::TYPE_NUMERIC, '37284', [], true),
            $openAPI->property('Version', ValidationMiddleware::TYPE_STRING, '3b6c5a6015679e270f42d8ce45411187', [], true),
            $openAPI->property('UserId', ValidationMiddleware::TYPE_STRING, '1', [], true),
            $openAPI->property('UserFriendlyName', ValidationMiddleware::TYPE_STRING, 'Christian Knoll', [], true),
            $openAPI->property('UserCanWrite', ValidationMiddleware::TYPE_BOOL, 'true', [], true),
            $openAPI->property('LastModifiedTime', ValidationMiddleware::TYPE_STRING, '2026-11-09T08:05:00Z', [], true),
        ),
    ],
    [
        'method'      => 'get',
        'route'       => '/common/officeeditor/wopi/files/{fileid}/contents',
        'class'       => SpiceOfficeEditorController::class,
        'function'    => 'getFile',
        'description' => 'WOPI GetFile, the raw file for Collabora Online, authorized by the access token',
        'options'     => ['noAuth' => true, 'validate' => false],
        'parameters'  => ['fileid' => $fileIdParameter, 'access_token' => $accessTokenParameter],
        'responses'   => [200 => ['description' => 'the raw file as application/octet-stream. 401 when the access token is invalid']],
    ],
    [
        'method'      => 'post',
        'route'       => '/common/officeeditor/wopi/files/{fileid}/contents',
        'class'       => SpiceOfficeEditorController::class,
        'function'    => 'putFile',
        'description' => 'WOPI PutFile, Collabora Online saves the edited file as new original with a new pdf rendition, authorized by the access token',
        'options'     => ['noAuth' => true, 'validate' => false],
        'parameters'  => ['fileid' => $fileIdParameter, 'access_token' => $accessTokenParameter],
        'responses'   => $openAPI->json('the file was stored. 401 when the access token is invalid')->object(
            $openAPI->property('LastModifiedTime', ValidationMiddleware::TYPE_STRING, '2026-11-09T08:05:00Z', [], true),
        ),
    ],
];

$RESTManager->registerRoutes($routes);
