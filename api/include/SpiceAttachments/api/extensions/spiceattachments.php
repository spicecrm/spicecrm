<?php
/***** SPICE-HEADER-SPACEHOLDER *****/
use SpiceCRM\includes\RESTManager;
use SpiceCRM\includes\SpiceAttachments\api\controllers\SpiceAttachmentsController;
use SpiceCRM\includes\Middleware\ValidationMiddleware;
use SpiceCRM\includes\SpiceSwagger\OpenApiResponse;
use SpiceCRM\includes\SpiceAttachments\SpiceAttachmentsMobileUpload;


/**
 * get a Rest Manager Instance
 */
$RESTManager = RESTManager::getInstance();

$openAPI = new OpenApiResponse();

$mobileUploadTokenParameter = [
    'in'          => 'path',
    'type'        => ValidationMiddleware::TYPE_GUID,
    'description' => 'the one-time token of the mobile upload, as returned when it was opened',
    'example'     => '3f2b7c1e-9a4d-4e8b-b6c2-7d1e0f5a9c34',
    'required'    => true,
];

$routes = [
    [
        'method'      => 'get',
        'route'       => '/common/spiceattachments/module/{beanName}/{beanId}',
        'class'       => SpiceAttachmentsController::class,
        'function'    => 'getAttachments',
        'description' => '',
        'options'     => ['noAuth' => false, 'adminOnly' => false, 'validate' => true],
        'parameters'  => [
            'beanName' => [
                'in' => 'path',
                'type'        => ValidationMiddleware::TYPE_MODULE,
                'description' => 'name of a module',
                'example' => 'Accounts',
                'required' => true
            ],
            'beanId' => [
                'in' => 'path',
                'type'        => ValidationMiddleware::TYPE_GUID,
                'description' => 'GUID of bean',
                'required' => true
            ],
            'categoryId' => [
                'in' => 'query',
                'type'        => ValidationMiddleware::TYPE_STRING,
                'description' => 'category id to filter loaded attachments',
                'required' => false
            ]
        ]
    ],
    [
        'method'      => 'get',
        'route'       => '/common/spiceattachments/module/{beanName}/{beanId}/count',
        'class'       => SpiceAttachmentsController::class,
        'function'    => 'getAttachmentsCount',
        'description' => 'get spice attachments coutn. Define this route before this one /common/spiceattachments/module/{beanName}/{beanId}/{attachmentId} to avoid conflict',
        'options'     => ['noAuth' => false, 'adminOnly' => false, 'validate' => true],
        'parameters'  => [
            'beanName' => [
                'in' => 'path',
                'type'        => ValidationMiddleware::TYPE_MODULE,
                'description' => 'name of a module',
                'example' => 'Accounts',
                'required' => true
            ],
            'beanId' => [
                'in' => 'path',
                'type'        => ValidationMiddleware::TYPE_GUID,
                'description' => 'GUID of bean',
                'required' => true
            ],
            'categoryId' => [
                'in' => 'query',
                'type' => ValidationMiddleware::TYPE_STRING,
                'description' => 'ids of categories joined with ,',
            ]
        ]
    ],

    [
        'method'      => 'post',
        'route'       => '/common/spiceattachments/count/module/{beanName}',
        'class'       => SpiceAttachmentsController::class,
        'function'    => 'getAttachmentsCountPerBean',
        'description' => 'get spice attachments count for the bean ids given as input',
        'options'     => ['noAuth' => false, 'adminOnly' => false, 'validate' => false],
        'parameters'  => [
            'beanName' => [
                'in' => 'path',
                'type'        => ValidationMiddleware::TYPE_MODULE,
                'description' => 'name of a module',
                'example' => 'Accounts',
                'required' => true
            ],
            'beanIds' => [
                'in' => 'body',
                'type'        => ValidationMiddleware::TYPE_ARRAY,
                'subtype'     => ValidationMiddleware::TYPE_STRING,
                'description' => 'GUID of bean',
                'required' => false
            ],
        ]
    ],
    [
        'method'      => 'get',
        'route'       => '/common/spiceattachments/module/{beanName}/{beanId}/{attachmentId}',
        'class'       => SpiceAttachmentsController::class,
        'function'    => 'getAttachment',
        'description' => '',
        'options'     => ['noAuth' => false, 'adminOnly' => false, 'validate' => true],
        'parameters'  => [
            'beanName' => [
                'in' => 'path',
                'type'        => ValidationMiddleware::TYPE_MODULE,
                'description' => 'name of a module',
                'example' => 'Accounts',
                'required' => true
            ],
            'beanId' => [
                'in' => 'path',
                'type'        => ValidationMiddleware::TYPE_GUID,
                'description' => 'GUID of bean',
                'required' => true
            ],
            'attachmentId' => [
                'in' => 'path',
                'type'        => ValidationMiddleware::TYPE_GUID,
                'description' => 'GUID of the attachment',
                'required' => true
            ]
        ]
    ],
    [
        'method'      => 'post',
        'route'       => '/common/spiceattachments/module/{beanName}/{beanId}/download',
        'class'       => SpiceAttachmentsController::class,
        'function'    => 'downloadAttachments',
        'description' => 'download selected attachments',
        'options'     => ['noAuth' => false, 'adminOnly' => false, 'validate' => true],
        'parameters'  => [
            'beanName' => [
                'in' => 'path',
                'type'        => ValidationMiddleware::TYPE_MODULE,
                'description' => 'name of a module',
                'example' => 'Accounts',
                'required' => true
            ],
            'beanId' => [
                'in' => 'path',
                'type'        => ValidationMiddleware::TYPE_GUID,
                'description' => 'GUID of bean',
                'required' => true
            ],
            'selectedAttachments' => [
                'in' => 'body',
                'type'        => ValidationMiddleware::TYPE_ARRAY,
                'subtype'     => ValidationMiddleware::TYPE_GUID,
                'description' => 'the selected attachments to be downloaded',
                'required' => true,
            ]
        ]
    ],
    [
        'method'      => 'get',
        'route'       => '/common/spiceattachments/module/{beanName}/{beanId}/byfield/{fieldprefix}',
        'class'       => SpiceAttachmentsController::class,
        'function'    => 'getAttachmentForField',
        'description' => '',
        'options'     => ['noAuth' => false, 'adminOnly' => false, 'validate' => true],
        'parameters'  => [
            'beanName' => [
                'in' => 'path',
                'type'        => ValidationMiddleware::TYPE_MODULE,
                'description' => 'name of a module',
                'example' => 'Accounts',
                'required' => true
            ],
            'beanId' => [
                'in' => 'path',
                'type'        => ValidationMiddleware::TYPE_GUID,
                'description' => 'GUID of bean',
                'required' => true
            ],
            'fieldprefix' => [
                'in' => 'path',
                'type'        => "string",
                'description' => 'Prefix of the field',
                'required' => true
            ]
        ]
    ],
    [
        'method'      => 'get',
        'route'       => '/common/spiceattachments/module/{beanName}/{beanId}/byfield/{fieldprefix}/{fieldmd5}',
        'class'       => SpiceAttachmentsController::class,
        'function'    => 'getAttachmentForField',
        'description' => 'returns one file stored in a field of a record by its md5: the file of a file field, one of the files of a multifile field, or a file the user uploaded in this session and has not saved on the record yet. Any other md5 is refused, so knowing an md5 does not grant access to the file',
        'options'     => ['validate' => true],
        'parameters'  => [
            'beanName' => [
                'in' => 'path',
                'type'        => ValidationMiddleware::TYPE_MODULE,
                'description' => 'name of a module',
                'example' => 'Accounts',
                'required' => true
            ],
            'beanId' => [
                'in' => 'path',
                'type'        => ValidationMiddleware::TYPE_GUID,
                'description' => 'GUID of bean',
                'required' => true
            ],
            'fieldprefix' => [
                'in' => 'path',
                'type'        => ValidationMiddleware::TYPE_STRING,
                'description' => 'Prefix of the field',
                'required' => true
            ],
            'fieldmd5' => [
                'in' => 'path',
                'type'        => ValidationMiddleware::TYPE_STRING,
                'description' => 'the md5 the file is stored under',
                'example' => '91db26d2fff86a847f85999a1648f322',
                'required' => true
            ],
            'thumbnail' => [
                'in' => 'query',
                'type'        => ValidationMiddleware::TYPE_BOOL,
                'description' => 'set to receive only {filemd5, thumbnail} with a 300 x 300 jpeg preview, base64 encoded, instead of the whole file; the thumbnail is empty for files that are no jpeg, png or gif image',
                'example' => '1',
                'required' => false
            ]
        ]
    ],
    [
        'method'      => 'post',
        'route'       => '/common/spiceattachments/module/{beanName}/{beanId}/byfield/{fieldprefix}',
        'class'       => SpiceAttachmentsController::class,
        'function'    => 'saveAttachmentContentByField',
        'description' => '',
        'options'     => ['validate' => true],
        'parameters'  => [
            'beanName' => [
                'in' => 'path',
                'type'        => ValidationMiddleware::TYPE_MODULE,
                'description' => 'name of a module',
                'example' => 'Accounts',
                'required' => true
            ],
            'beanId' => [
                'in' => 'path',
                'type'        => ValidationMiddleware::TYPE_GUID,
                'description' => 'GUID of bean',
                'required' => true
            ],
            'fieldprefix' => [
                'in' => 'path',
                'type'        => ValidationMiddleware::TYPE_STRING,
                'description' => 'Prefix of the field',
                'required' => true
            ],
            'file_mime_type' => [
                'in' => 'body',
                'type'        => ValidationMiddleware::TYPE_STRING,
                'description' => 'the mime type',
                'required' => false
            ],
            'file_name' => [
                'in' => 'body',
                'type'        => ValidationMiddleware::TYPE_STRING,
                'description' => 'the file name',
                'required' => false
            ],
            'file' => [
                'in' => 'body',
                'type'        => ValidationMiddleware::TYPE_STRING,
                'description' => 'thew file content of the Field',
                'required' => true
            ]
        ]
    ],    [
        'method'      => 'put',
        'route'       => '/common/spiceattachments/module/{beanName}/{beanId}/byid/{attachmentId}',
        'class'       => SpiceAttachmentsController::class,
        'function'    => 'updateAttachmentContentById',
        'scope'       => 'edit',
        'mcpToolName' => 'update_file_content',
        'description' => 'replaces the content of a file that is already attached to a record with new content, keeping the attachment entry itself (id, file name, display name, categories, folder) unchanged. The new content is sent base64 encoded. Requires edit access to the record, and the attachment must belong to that record, otherwise 404 is returned. Returns the filesize of the new content and its date_modified.',
        'options'     => ['validate' => true],
        'parameters'  => [
            'beanName' => [
                'in' => 'path',
                'type'        => ValidationMiddleware::TYPE_MODULE,
                'description' => 'module name of the record the file is attached to',
                'example' => 'Accounts',
                'required' => true
            ],
            'beanId' => [
                'in' => 'path',
                'type'        => ValidationMiddleware::TYPE_GUID,
                'description' => 'id (GUID) of the record the file is attached to',
                'example' => '6588d3f8-2321-8a94-d72c-6286678f44db',
                'required' => true
            ],
            'attachmentId' => [
                'in' => 'path',
                'type'        => ValidationMiddleware::TYPE_GUID,
                'description' => 'id (GUID) of the attachment entry whose file content is replaced',
                'example' => 'a201dd9d-8ce4-14fb-e867-6ad0e13c828d',
                'required' => true
            ],
            'file' => [
                'in' => 'body',
                'type'        => ValidationMiddleware::TYPE_BASE64,
                'description' => 'the new file content, base64 encoded',
                'example' => 'IyBVc2FnZQoKVGhpcyBmZWF0dXJlIGxldHMgYWRtaW5zLi4u',
                'required' => true
            ]
        ]
    ],
    [
        'method'      => 'post',
        'route'       => '/common/spiceattachments',
        'class'       => SpiceAttachmentsController::class,
        'function'    => 'saveAttachment',
        'description' => '',
        'options'     => ['noAuth' => false, 'adminOnly' => false, 'validate' => true],
        'parameters'  => [
            'file'       => [
                'in' => 'body',
                'type' => ValidationMiddleware::TYPE_STRING,
                'required' => true,
                'description' => 'file content',
            ],
            'filename' => [
                'in' => 'body',
                'type' => ValidationMiddleware::TYPE_STRING,
                'required' => true,
                'description' => 'name of file',
            ],
            'filemimetype' => [
                'in' => 'body',
                'type' => ValidationMiddleware::TYPE_STRING,
                'description' => 'type of file (Guesses if not given)',
            ],
            'beanId' => [
                'in' => 'body',
                'type' => ValidationMiddleware::TYPE_GUID,
                'description' => 'GUID of bean',
                'required' => false
            ],
            'beanModule' => [
                'in' => 'body',
                'type' => ValidationMiddleware::TYPE_MODULE,
                'description' => 'name of a module',
                'example' => 'Accounts',
                'required' => false
            ],
            'category_ids' => [
                'in' => 'body',
                'type' => ValidationMiddleware::TYPE_STRING,
                'description' => 'ids of categories joined with ,',
            ],
            'folder_id'       => [
                'in'          => 'body',
                'type'        => ValidationMiddleware::TYPE_STRING,
                'description' => 'the id of the folder to be set',
            ]
        ]
    ],
    [
        'method'      => 'post',
        'route'       => '/common/spiceattachments/{id}',
        'class'       => SpiceAttachmentsController::class,
        'function'    => 'spiceUpdateAttachmentData',
        'description' => 'save the attachment changes',
        'options'     => ['validate' => true],
        'parameters'  => [
            'id'       => [
                'in'          => 'path',
                'type'        => ValidationMiddleware::TYPE_GUID,
                'required'    => true,
                'description' => 'GUID of the Attachment',
            ],
            'filename'       => [
                'in'          => 'body',
                'type'        => ValidationMiddleware::TYPE_STRING,
                'required'    => false,
                'description' => 'name of the attachment',
            ],
            'category_ids' => [
                'in' => 'body',
                'type' => ValidationMiddleware::TYPE_STRING,
                'description' => 'ids of categories joined with ,',
            ],
            'text'       => [
                'in'          => 'body',
                'type'        => ValidationMiddleware::TYPE_STRING,
                'description' => 'text',
            ],
            'display_name'       => [
                'in'          => 'body',
                'type'        => ValidationMiddleware::TYPE_STRING,
                'description' => 'the name to set as display name for the attachment',
            ],
            'folder_id'       => [
                'in'          => 'body',
                'type'        => ValidationMiddleware::TYPE_STRING,
                'description' => 'the id of the folder to be set',
            ]
        ]
    ],
    [
        'method'      => 'post',
        'route'       => '/common/spiceattachments/module/{beanName}/{beanId}',
        'class'       => SpiceAttachmentsController::class,
        'function'    => 'saveAttachments',
        'scope'       => 'edit',
        'mcpToolName' => 'upload_file_to_record',
        'description' => 'uploads one new file (e.g. a document, an image or a markdown text) and attaches it to a record. The file content is sent base64 encoded. Requires edit access to the record; when the record does not exist yet the file is attached to the given id anyway, so it shows once a record with that id is saved. A file extension listed in the system\'s blocked upload extensions is stored with an additional ".txt" extension. Returns an array with the one created attachment entry (id, user_id, user_name, date, text, filename, filesize, file_mime_type and the given category_ids, folder_id and display_name).',
        'options'     => ['noAuth' => false, 'adminOnly' => false, 'validate' => true],
        'parameters'  => [
            'beanName' => [
                'in' => 'path',
                'type'        => ValidationMiddleware::TYPE_MODULE,
                'description' => 'module name of the record the file is attached to',
                'example' => 'Accounts',
                'required' => true
            ],
            'beanId' => [
                'in' => 'path',
                'type'        => ValidationMiddleware::TYPE_GUID,
                'description' => 'id (GUID) of the record the file is attached to',
                'example' => '6588d3f8-2321-8a94-d72c-6286678f44db',
                'required' => true
            ],
            'file' => [
                'in' => 'body',
                'type'        => ValidationMiddleware::TYPE_BASE64,
                'description' => 'the file content, base64 encoded',
                'example' => 'IyBVc2FnZQoKVGhpcyBmZWF0dXJlIGxldHMgYWRtaW5zLi4u',
                'required' => true
            ],
            'filemimetype' => [
                'in' => 'body',
                'type'        => ValidationMiddleware::TYPE_STRING,
                'description' => 'the mime type of the file',
                'example' => 'text/markdown',
                'required' => true
            ],
            'filename' => [
                'in' => 'body',
                'type'        => ValidationMiddleware::TYPE_STRING,
                'description' => 'the file name including its extension',
                'example' => 'usage.md',
                'required' => true
            ],
            'category_ids' => [
                'in' => 'body',
                'type' => ValidationMiddleware::TYPE_STRING,
                'description' => 'optional ids of attachment categories the file is assigned to, joined with ,',
                'example' => '3c2a1b9e-5f4d-4c3b-9a8e-7d6c5b4a3f2e',
            ],
            'folder_id' => [
                'in' => 'body',
                'type'        => ValidationMiddleware::TYPE_GUID,
                'description' => 'optional id (GUID) of the attachment folder of the record the file is stored in',
                'example' => '9b1e4c2d-7a3f-4e8b-b6d5-2f1c0a9e8d7c',
                'required' => false
            ],
            'display_name' => [
                'in' => 'body',
                'type'        => ValidationMiddleware::TYPE_STRING,
                'description' => 'optional name shown for the file instead of the file name',
                'example' => 'Usage Guide',
                'required' => false
            ],
        ]
    ],
    [
        'method'      => 'post',
        'route'       => '/common/spiceattachments/module/{beanName}/{beanId}/files',
        'class'       => SpiceAttachmentsController::class,
        'function'    => 'saveMultipleAttachments',
        'description' => 'upload multiple files to a record',
        'options'     => ['noAuth' => false, 'adminOnly' => false, 'validate' => true],
        'parameters'  => [
            'beanName' => [
                'in' => 'path',
                'type'        => ValidationMiddleware::TYPE_MODULE,
                'description' => 'name of a module',
                'example' => 'Accounts',
                'required' => true
            ],
            'beanId' => [
                'in' => 'path',
                'type'        => ValidationMiddleware::TYPE_GUID,
                'description' => 'GUID of bean',
                'required' => true
            ],
            'files' => [
                'in' => 'body',
                'type'        => ValidationMiddleware::TYPE_ARRAY,
                'subtype' => ValidationMiddleware::TYPE_FILE,
                'description' => 'the file array',
                'required' => true
            ],
        ]
    ],[
        'method'      => 'post',
        'route'       => '/common/spiceattachments/module/{beanName}/{beanId}/folder',
        'class'       => SpiceAttachmentsController::class,
        'function'    => 'saveFolder',
        'description' => 'adds a folder',
        'options'     => ['validate' => true],
        'parameters'  => [
            'beanName' => [
                'in' => 'path',
                'type'        => ValidationMiddleware::TYPE_MODULE,
                'description' => 'name of a module',
                'example' => 'Accounts',
                'required' => true
            ],
            'beanId' => [
                'in' => 'path',
                'type'        => ValidationMiddleware::TYPE_GUID,
                'description' => 'GUID of bean',
                'required' => true
            ],
            'folder_name' => [
                'in' => 'body',
                'type'        => ValidationMiddleware::TYPE_STRING,
                'description' => 'the folder Name',
                'required' => true
            ],
            'folder_id' => [
                'in' => 'body',
                'type'        => ValidationMiddleware::TYPE_GUID,
                'description' => 'the file Name',
                'required' => false
            ]
        ]
    ],
    [
        'method'      => 'post',
        'route'       => '/common/spiceattachments/module/{beanName}/{beanId}/document/{documentId}',
        'class'       => SpiceAttachmentsController::class,
        'function'    => 'attachReleasedDocument',
        'scope'       => 'edit',
        'description' => 'attaches the pdf of the latest released revision of a document to a record; the attachment entry points to the stored file of the document by its md5, the file itself is not copied. Requires edit access to the record and view access to the document',
        'options'     => ['noAuth' => false, 'adminOnly' => false, 'validate' => true],
        'parameters'  => [
            'beanName' => [
                'in' => 'path',
                'type'        => ValidationMiddleware::TYPE_MODULE,
                'description' => 'module name of the record the document is attached to',
                'example' => 'Emails',
                'required' => true
            ],
            'beanId' => [
                'in' => 'path',
                'type'        => ValidationMiddleware::TYPE_GUID,
                'description' => 'id (GUID) of the record the document is attached to',
                'example' => '6588d3f8-2321-8a94-d72c-6286678f44db',
                'required' => true
            ],
            'documentId' => [
                'in' => 'path',
                'type'        => ValidationMiddleware::TYPE_GUID,
                'description' => 'id (GUID) of the document whose latest released revision is attached',
                'example' => 'f678cb63-4d2a-22b4-cfa4-d5cbfd9c4ccc',
                'required' => true
            ],
            'categoryId' => [
                'in' => 'body',
                'type'        => ValidationMiddleware::TYPE_STRING,
                'description' => 'optional attachment category id the new attachment is assigned to',
                'required' => false
            ]
        ],
        'responses'   => $openAPI->json('the new attachment entry in a list, as an upload returns it. 403 when the record may not be edited or the document not viewed; 404 when the document does not exist (errorCode noReleasedRevision when it has no released revision, noReleasedFile when its released file is missing)')->arrayOfObjects(
            $openAPI->property('id', ValidationMiddleware::TYPE_GUID, '3c2a1b9e-5f4d-4c3b-9a8e-7d6c5b4a3f2e', ['description' => 'the id of the new attachment entry'], true),
            $openAPI->property('filename', ValidationMiddleware::TYPE_STRING, 'Terms and Conditions.pdf', ['description' => 'the file name of the released revision'], true),
            $openAPI->property('filesize', ValidationMiddleware::TYPE_NUMERIC, '182044', ['description' => 'the size of the file in bytes'], true),
            $openAPI->property('filemd5', ValidationMiddleware::TYPE_STRING, '9e107d9d372bb6826bd81d3542a419d6', ['description' => 'the md5 the file is stored under'], true),
            $openAPI->property('file_mime_type', ValidationMiddleware::TYPE_STRING, 'application/pdf', ['description' => 'the mime type of the file'], true),
            $openAPI->property('thumbnail', ValidationMiddleware::TYPE_STRING, '', ['description' => 'a base64 preview picture of the file, empty when none can be made'], false),
            $openAPI->property('category_ids', ValidationMiddleware::TYPE_STRING, '', ['description' => 'the attachment category ids'], false),
            $openAPI->property('user_id', ValidationMiddleware::TYPE_GUID, '1', ['description' => 'the user who attached the document'], true),
            $openAPI->property('user_name', ValidationMiddleware::TYPE_STRING, 'admin', ['description' => 'the user name of that user'], true),
            $openAPI->property('date', ValidationMiddleware::TYPE_STRING, '2026-11-29 10:15:00', ['description' => 'when the document was attached, UTC'], true),
            $openAPI->property('text', ValidationMiddleware::TYPE_STRING, '', ['description' => 'the note of the attachment, empty'], true),
            $openAPI->property('fileextension', ValidationMiddleware::TYPE_STRING, 'pdf', ['description' => 'the extension of the file name'], true)
        ),
    ],
    [
        'method'      => 'post',
        'route'       => '/common/spiceattachments/module/{beanName}/{beanId}/clone/{fromBeanName}/{fromBeanId}',
        'class'       => SpiceAttachmentsController::class,
        'function'    => 'cloneAttachments',
        'scope'       => 'edit',
        'mcpToolName' => 'attach_files_to_record',
        'description' => 'attaches files that are already attached to one record (the source, e.g. an Email or a Document) to another record (the target, e.g. an Account or a Case) by copying their attachment entries; the file content itself is shared, not duplicated. Requires view access to the source record. Without selectedFileIds, selectedFiles or categoryId all attachments of the source record (the 100 most recent) are copied. To copy only some files, pass the ids of the chosen attachment entries of the source record in selectedFileIds - if none of them belongs to the source record nothing is copied. Returns the array of the newly created attachment entries on the target record (each with its new id, filename, filesize, file_mime_type, display_name, category_ids).',
        'options'     => ['noAuth' => false, 'adminOnly' => false, 'validate' => true],
        'parameters'  => [
            'beanName' => [
                'in' => 'path',
                'type'        => ValidationMiddleware::TYPE_MODULE,
                'description' => 'module name of the target record the files are attached to',
                'example' => 'Accounts',
                'required' => true
            ],
            'beanId' => [
                'in' => 'path',
                'type'        => ValidationMiddleware::TYPE_GUID,
                'description' => 'id (GUID) of the target record the files are attached to',
                'example' => '6588d3f8-2321-8a94-d72c-6286678f44db',
                'required' => true
            ],
            'fromBeanName' => [
                'in' => 'path',
                'type'        => ValidationMiddleware::TYPE_MODULE,
                'description' => 'module name of the source record that currently holds the files',
                'example' => 'Emails',
                'required' => true
            ],
            'fromBeanId' => [
                'in' => 'path',
                'type'        => ValidationMiddleware::TYPE_GUID,
                'description' => 'id (GUID) of the source record that currently holds the files',
                'example' => 'f678cb63-4d2a-22b4-cfa4-d5cbfd9c4ccc',
                'required' => true
            ],
            'selectedFileIds' => [
                'in' => 'body',
                'type' => ValidationMiddleware::TYPE_ARRAY,
                'subtype' => ValidationMiddleware::TYPE_GUID,
                'description' => 'optional list of attachment ids (the "id" of the source record\'s attachment entries) to copy; only these attachments of the source record are copied, ids not attached to the source record are ignored. Takes precedence over selectedFiles',
                'example' => '["3c2a1b9e-5f4d-4c3b-9a8e-7d6c5b4a3f2e"]',
                'required' => false
            ],
            'categoryId' => [
                'in' => 'body',
                'type'        => ValidationMiddleware::TYPE_STRING,
                'description' => 'optional attachment category id; when neither selectedFileIds nor selectedFiles is given, only the source record\'s attachments in this category are copied',
                'required' => false
            ],
            'selectedFiles' => [
                'in' => 'body',
                'type'        => ValidationMiddleware::TYPE_ARRAY,
                'description' => 'legacy: complete attachment entries (as returned by the attachment list) to copy, used by the email client; prefer selectedFileIds',
                'required' => false
            ],
            'excludedFileIds' => [
                'in' => 'body',
                'type' => ValidationMiddleware::TYPE_ARRAY,
                'description' => 'optional list of external file ids (the "external_id" of an attachment entry, not its id) that are not copied',
                'required' => false
            ]
        ]
    ],
    [
        'method'      => 'delete',
        'route'       => '/common/spiceattachments/module/{beanName}/{beanId}/deleteattachments',
        'class'       => SpiceAttachmentsController::class,
        'function'    => 'deleteAttachments',
        'description' => '',
        'options'     => ['noAuth' => false, 'adminOnly' => false, 'validate' => true],
        'parameters'  => [
            'beanName' => [
                'in' => 'path',
                'type'        => ValidationMiddleware::TYPE_MODULE,
                'description' => 'name of a module',
                'example' => 'Accounts',
                'required' => true
            ],
            'beanId' => [
                'in' => 'path',
                'type'        => ValidationMiddleware::TYPE_GUID,
                'description' => 'GUID of bean',
                'required' => true
            ],
            'selectedAttachments' => [
                'in' => 'query',
                'type'        => ValidationMiddleware::TYPE_STRING,
                'description' => 'GUIDs of the attachments to delete',
                'required' => true
            ]
        ]
    ],
    [
        'method'      => 'delete',
        'route'       => '/common/spiceattachments/module/{beanName}/{beanId}/{attachmentId}',
        'class'       => SpiceAttachmentsController::class,
        'function'    => 'deleteAttachment',
        'description' => '',
        'options'     => ['noAuth' => false, 'adminOnly' => false, 'validate' => true],
        'parameters'  => [
            'beanName' => [
                'in' => 'path',
                'type'        => ValidationMiddleware::TYPE_MODULE,
                'description' => 'name of a module',
                'example' => 'Accounts',
                'required' => true
            ],
            'beanId' => [
                'in' => 'path',
                'type'        => ValidationMiddleware::TYPE_GUID,
                'description' => 'GUID of bean',
                'required' => true
            ],
            'attachmentId' => [
                'in' => 'path',
                'type'        => ValidationMiddleware::TYPE_GUID,
                'description' => 'GUID of the attachment',
                'required' => true
            ]
        ]
    ],
    [
        'method'      => 'get',
        'route'       => '/common/spiceattachments/categories/{module}',
        'class'       => SpiceAttachmentsController::class,
        'function'    => 'getModuleCategories',
        'description' => '',
        'options'     => ['noAuth' => false, 'adminOnly' => false, 'validate' => true],
        'parameters'  => [
            'module' => [
                'in' => 'path',
                'type'        => ValidationMiddleware::TYPE_MODULE,
                'description' => 'name of a module',
                'example' => 'Accounts',
                'required' => true
            ]
        ]
    ],
    [
        'method'      => 'post',
        'route'       => '/common/spiceattachments/mobileupload',
        'class'       => SpiceAttachmentsController::class,
        'function'    => 'openMobileUpload',
        'description' => 'opens a one-time token for the current user and a record, with which a file can be taken or picked on another device through the mobile upload landing page while the attachment dialog of the record waits for it',
        'options'     => ['noAuth' => false, 'adminOnly' => false, 'validate' => true],
        'parameters'  => [
            'beanModule' => [
                'in'          => 'body',
                'type'        => ValidationMiddleware::TYPE_MODULE,
                'description' => 'the module of the record the file is attached to',
                'example'     => 'Accounts',
                'required'    => true,
            ],
            'beanId' => [
                'in'          => 'body',
                'type'        => ValidationMiddleware::TYPE_GUID,
                'description' => 'the id of the record the file is attached to; the record may not exist yet, e.g. an email being written',
                'example'     => 'ec01663b-ecbe-6db7-c5d9-6ad30ee34765',
                'required'    => true,
            ],
            'maxFiles' => [
                'in'          => 'body',
                'type'        => ValidationMiddleware::TYPE_NUMERIC,
                'description' => 'how many files the token takes, 1 (the default) up to the limit set on the attachments administration',
                'example'     => '5',
                'required'    => false,
            ],
        ],
        'responses'   => $openAPI->json('the token and the landing page url the dialog shows as QR code, built from the site url as lp#/{landingPageId}/{beanId}?token={token}. 403 when the current user may not edit the record; 503 when the mobile upload landing page or the socket is not configured')->object(
            $openAPI->property('token', ValidationMiddleware::TYPE_GUID, '3f2b7c1e-9a4d-4e8b-b6c2-7d1e0f5a9c34', ['description' => 'the one-time token, also the socket room the dialog is told in when the file arrives'], true),
            $openAPI->property('url', ValidationMiddleware::TYPE_STRING, 'https://crm.example.com/lp#/9b1c2d3e-4f50-4172-8394-a5b6c7d8e9f0/ec01663b-ecbe-6db7-c5d9-6ad30ee34765?token=3f2b7c1e-9a4d-4e8b-b6c2-7d1e0f5a9c34', ['description' => 'the landing page url of the token'], true),
            $openAPI->property('expires', ValidationMiddleware::TYPE_NUMERIC, '1763300000', ['description' => 'the unix time the token expires at'], true),
            $openAPI->property('maxFiles', ValidationMiddleware::TYPE_NUMERIC, '5', ['description' => 'how many files the token takes'], true)
        ),
    ],
    [
        'method'      => 'get',
        'route'       => '/common/spiceattachments/mobileupload/{token}/{fileId}',
        'class'       => SpiceAttachmentsController::class,
        'function'    => 'fetchMobileUpload',
        'description' => 'a file uploaded on the other device with a token of the current user, once; the token stays open for further files until the dialog closes it',
        'options'     => ['noAuth' => false, 'adminOnly' => false, 'validate' => true],
        'parameters'  => [
            'token'  => $mobileUploadTokenParameter,
            'fileId' => [
                'in'          => 'path',
                'type'        => ValidationMiddleware::TYPE_GUID,
                'description' => 'the id of the file, announced over the socket when it was uploaded',
                'example'     => '8c2d4e6f-1a3b-4c5d-9e7f-0a1b2c3d4e5f',
                'required'    => true,
            ],
        ],
        'responses'   => $openAPI->json('the uploaded file. 404 when the token is unknown, expired or opened by another user, or the file is unknown or already fetched')->object(
            $openAPI->property('filename', ValidationMiddleware::TYPE_STRING, 'IMG_2041.jpg', ['description' => 'the name of the file on the device'], true),
            $openAPI->property('filemimetype', ValidationMiddleware::TYPE_STRING, 'image/jpeg', ['description' => 'the mime type of the file'], true),
            $openAPI->property('file', ValidationMiddleware::TYPE_STRING, '/9j/4AAQSkZJRgABAQ...', ['description' => 'the content of the file, base64 encoded'], true)
        ),
    ],
    [
        'method'      => 'delete',
        'route'       => '/common/spiceattachments/mobileupload/{token}',
        'class'       => SpiceAttachmentsController::class,
        'function'    => 'cancelMobileUpload',
        'description' => 'closes a token of the current user when the dialog is closed, so its landing page no longer takes a file; an unknown or expired token is ignored',
        'options'     => ['noAuth' => false, 'adminOnly' => false, 'validate' => true],
        'parameters'  => ['token' => $mobileUploadTokenParameter],
        'responses'   => $openAPI->empty('the token is closed'),
    ],
    [
        'method'      => 'get',
        'route'       => '/common/spiceattachments/admin',
        'class'       => SpiceAttachmentsController::class,
        'function'    => 'getAnalysis',
        'description' => '',
        'options'     => ['noAuth' => false, 'adminOnly' => true, 'validate' => true]
    ],
    [
        'method'      => 'get',
        'route'       => '/common/spiceattachments/admin/missingfiles',
        'class'       => SpiceAttachmentsController::class,
        'function'    => 'getMissingFiles',
        'description' => '',
        'options'     => ['noAuth' => false, 'adminOnly' => true, 'validate' => true]
    ],
    [
        'method'      => 'post',
        'route'       => '/common/spiceattachments/admin/cleanup',
        'class'       => SpiceAttachmentsController::class,
        'function'    => 'cleanErroneous',
        'description' => '',
        'options'     => ['noAuth' => false, 'adminOnly' => true, 'validate' => true],
    ]
];

/**
 * register the Extension
 */
$RESTManager->registerExtension('spiceattachments', '1.0', ['mobileupload' => SpiceAttachmentsMobileUpload::isConfigured(), 'mobileuploadmaxfiles' => SpiceAttachmentsMobileUpload::getMaxFiles()], $routes);
