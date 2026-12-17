<?php
/***** SPICE-HEADER-SPACEHOLDER *****/

use SpiceCRM\includes\Middleware\ValidationMiddleware;
use SpiceCRM\includes\RESTManager;
use SpiceCRM\includes\SpicePdfDiff\api\controllers\SpicePdfDiffController;
use SpiceCRM\includes\SpicePdfDiff\SpicePdfDiff;
use SpiceCRM\includes\SpiceSwagger\OpenApiResponse;

$RESTManager = RESTManager::getInstance();
# isActive tells the frontend whether pdf files can be compared
$RESTManager->registerExtension('spicepdfdiff', '1.0', ['isActive' => SpicePdfDiff::isConfigured()]);

$openAPI = new OpenApiResponse();

$routes = [
    [
        'method'      => 'get',
        'route'       => '/common/pdfdiff/module/{module}/{id}/byfield/{fieldprefix}/compare/{compareid}',
        'class'       => SpicePdfDiffController::class,
        'function'    => 'compareRecordFiles',
        'description' => 'compare the text of the pdf in a file field of a record with the pdf in the same field of another record of the module word by word with the pdf diff service (PdfDiff.serviceUrl), e.g. a document revision with a previous revision. The result pdf, with a bookmark per change, shows either each page of both pdfs side by side (mode full) or only the changed sections (mode changes): the compared record left with the words it alone has in red, this record right with the words it alone has in green, changed lines marked in the margin; rotated text such as a draft watermark is left out',
        'options'     => ['noAuth' => false, 'adminOnly' => false],
        'parameters'  => [
            'module' => [
                'in'          => 'path',
                'type'        => ValidationMiddleware::TYPE_MODULE,
                'description' => 'the module of both records',
                'example'     => 'DocumentRevisions',
                'required'    => true,
            ],
            'id' => [
                'in'          => 'path',
                'type'        => ValidationMiddleware::TYPE_GUID,
                'description' => 'the id of the record holding the newer pdf',
                'example'     => '88325d52-f484-0136-9fac-b9f988e14e25',
                'required'    => true,
            ],
            'fieldprefix' => [
                'in'          => 'path',
                'type'        => ValidationMiddleware::TYPE_STRING,
                'description' => 'the file field holding the pdf in both records',
                'example'     => 'file_pdf',
                'required'    => true,
            ],
            'compareid' => [
                'in'          => 'path',
                'type'        => ValidationMiddleware::TYPE_GUID,
                'description' => 'the id of the record holding the pdf it is compared against, e.g. the previous revision',
                'example'     => '7d31ac1b-b444-00d0-1218-8f526565a72d',
                'required'    => true,
            ],
            'mode' => [
                'in'          => 'query',
                'type'        => ValidationMiddleware::TYPE_ENUM,
                'options'     => ['full', 'changes'],
                'description' => 'full (default): every page of both pdfs side by side; changes: only the changed sections, each with some lines of context',
                'example'     => 'changes',
                'required'    => false,
            ],
            'originalLabel' => [
                'in'          => 'query',
                'type'        => ValidationMiddleware::TYPE_STRING,
                'description' => 'the caption above the pages of the compared record, at most 120 characters, default Original',
                'example'     => 'Version 1',
                'required'    => false,
            ],
            'changedLabel' => [
                'in'          => 'query',
                'type'        => ValidationMiddleware::TYPE_STRING,
                'description' => 'the caption above the pages of this record, at most 120 characters, default Changed',
                'example'     => 'Version 2',
                'required'    => false,
            ],
            'texts' => [
                'in'          => 'query',
                'type'        => ValidationMiddleware::TYPE_JSON,
                'description' => 'the texts of the result pdf as JSON object, all optional: page, removed, added, replaced (the bookmark titles); English by default',
                'example'     => '{"page": "Seite", "removed": "Entfernt", "added": "Hinzugefügt", "replaced": "Geändert"}',
                'required'    => false,
            ],
        ],
        'responses'   => $openAPI->json('the comparison as pdf with the index of its changes; file is empty when both pdfs have the same text in mode changes. 400 when the module has no such file field or a file is no pdf, 404 when a record does not exist or has no file in the field, 503 when the pdf diff service is not available')->object(
            $openAPI->property('file', ValidationMiddleware::TYPE_BASE64, 'JVBERi0xLjQK...', ['description' => 'the base64 encoded diff pdf'], true),
            $openAPI->property('file_name', ValidationMiddleware::TYPE_STRING, 'Verfahrensanweisung_diff.pdf', ['description' => 'a file name for the diff, the name of the newer pdf with _diff'], true),
            $openAPI->property('file_mime_type', ValidationMiddleware::TYPE_STRING, 'application/pdf', ['description' => 'always application/pdf'], true),
            $openAPI->property('pages_total', ValidationMiddleware::TYPE_NUMERIC, '3', ['description' => 'the number of compared page pairs, the page count of the longer pdf'], true),
            $openAPI->property('pages_differ', ValidationMiddleware::TYPE_NUMERIC, '1', ['description' => 'the number of page pairs with differences, 0 when both pdfs have the same text'], true),
            $openAPI->property('words_removed', ValidationMiddleware::TYPE_NUMERIC, '12', ['description' => 'the number of words only in the pdf of the compared record'], true),
            $openAPI->property('words_added', ValidationMiddleware::TYPE_NUMERIC, '30', ['description' => 'the number of words only in the pdf of this record'], true),
            $openAPI->propertyArrayOfObjects('changes',
                $openAPI->property('type', ValidationMiddleware::TYPE_STRING, 'replaced', ['description' => 'removed, added or replaced']),
                $openAPI->property('originalPage', ValidationMiddleware::TYPE_NUMERIC, '3', ['description' => 'the page of the change in the pdf of the compared record, 1 based']),
                $openAPI->property('changedPage', ValidationMiddleware::TYPE_NUMERIC, '3', ['description' => 'the page of the change in the pdf of this record, 1 based']),
                $openAPI->property('originalText', ValidationMiddleware::TYPE_STRING, 'Lieferant', ['description' => 'the removed words, shortened to 160 characters, empty for an addition']),
                $openAPI->property('changedText', ValidationMiddleware::TYPE_STRING, 'Kunde', ['description' => 'the added words, shortened to 160 characters, empty for a removal']),
                $openAPI->property('outputPage', ValidationMiddleware::TYPE_NUMERIC, '4', ['description' => 'the page of the result pdf showing the change, 1 based'])
            )
        ),
    ],
];

$RESTManager->registerRoutes($routes);
