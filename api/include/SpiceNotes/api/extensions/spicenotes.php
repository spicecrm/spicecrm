<?php
/***** SPICE-HEADER-SPACEHOLDER *****/
use SpiceCRM\includes\RESTManager;
use SpiceCRM\includes\SpiceNotes\api\controllers\SpiceNotesController;
use SpiceCRM\includes\Middleware\ValidationMiddleware;
/**
 * get a Rest Manager Instance
 */
$RESTManager = RESTManager::getInstance();

$routes = [
    [
        'method'      => 'get',
        'route'       => '/module/{beanName}/{beanId}/note',
        'class'       => SpiceNotesController::class,
        'function'    => 'getQuickNotesForBean',
        'description' => 'returns the latest ten top level notes of a record the current user may see (their own and the global ones), newest first. Each note carries its replies (oldest first, one level deep), plus parent_id, user_id, user_name, user_image (the image of the record behind the user, else the user image), own, date (UTC), text and global. Requires view access to the record.',
        'options'     => ['noAuth' => false, 'adminOnly' => false, 'validate' => true],
        'parameters'  => [
            'beanName'        => [
                'in'          => 'path',
                'type'        => ValidationMiddleware::TYPE_MODULE,
                'required'    => true,
                'description' => 'The name of the module',
            ],
            'beanId'          => [
                'in'          => 'path',
                'type'        => ValidationMiddleware::TYPE_GUID,
                'required'    => true,
                'description' => 'GUID of the bean',
            ],
        ],
    ],
    [
        'method'      => 'post',
        'route'       => '/module/{beanName}/{beanId}/note',
        'class'       => SpiceNotesController::class,
        'function'    => 'saveQuickNote',
        'description' => 'adds a note to a record, or a reply when parent_id is posted. A reply always hangs on the top level note of the thread - a reply to a reply is attached to its top level note - and takes over the visibility of that note, the posted global is ignored for it. Requires view access to the record and a parent the user may see. Returns a one element list with the saved note in the shape the note list returns.',
        'options'     => ['noAuth' => false, 'adminOnly' => false, 'validate' => true],
        'parameters'  => [
            'beanName' => [
                'in'          => 'path',
                'type'        => ValidationMiddleware::TYPE_MODULE,
                'required'    => true,
                'description' => 'The name of the module',
            ],
            'beanId'   => [
                'in'          => 'path',
                'type'        => ValidationMiddleware::TYPE_GUID,
                'required'    => true,
                'description' => 'GUID of the bean',
            ],
            'global'   => [
                'in'          => 'body',
                'type'        => ValidationMiddleware::TYPE_BOOL,
                'required'    => true,
                'description' => 'true when every user may see the note, false for a private note only the author and admins see',
                'example'     => true,
            ],
            'text'     => [
                'in'          => 'body',
                'type'        => ValidationMiddleware::TYPE_STRING,
                'required'    => true,
                'description' => 'the text of the note',
                'example'     => 'called the customer, they confirm the offer next week',
            ],
            'parent_id' => [
                'in'          => 'body',
                'type'        => ValidationMiddleware::TYPE_GUID,
                'required'    => false,
                'description' => 'the note this one answers, empty for a top level note',
                'example'     => '6588d3f8-2321-8a94-d72c-6286678f44db',
            ],
        ],
    ],
    [
        'method'      => 'post',
        'route'       => '/module/{beanName}/{beanId}/note/{noteId}',
        'class'       => SpiceNotesController::class,
        'function'    => 'editQuickNote',
        'description' => 'changes the text of a note the current user wrote (any note for an admin). The visibility is only taken from a top level note and passed on to all its replies. Requires view access to the record. Returns true.',
        'options'     => ['noAuth' => false, 'adminOnly' => false, 'validate' => true],
        'parameters'  => [
            'beanName' => [
                'in'          => 'path',
                'type'        => ValidationMiddleware::TYPE_MODULE,
                'required'    => true,
                'description' => 'The name of the module',
            ],
            'beanId'   => [
                'in'          => 'path',
                'type'        => ValidationMiddleware::TYPE_GUID,
                'required'    => true,
                'description' => 'GUID of the bean',
            ],
            'noteId'   => [
                'in'          => 'path',
                'type'        => ValidationMiddleware::TYPE_GUID,
                'required'    => true,
                'description' => 'SpiceNote GUID',
            ],
            'global'   => [
                'in'          => 'body',
                'type'        => ValidationMiddleware::TYPE_BOOL,
                'required'    => true,
                'description' => '',
            ],
            'text'     => [
                'in'          => 'body',
                'type'        => ValidationMiddleware::TYPE_STRING,
                'required'    => true,
                'description' => '',
            ],
        ],
    ],
    [
        'method'      => 'delete',
        'route'       => '/module/{beanName}/{beanId}/note/{noteId}',
        'class'       => SpiceNotesController::class,
        'function'    => 'deleteQuickNote',
        'description' => 'deletes a note the current user wrote (any note for an admin); a top level note is deleted together with all its replies. Requires view access to the record. Returns {"status": "success"}.',
        'options'     => ['noAuth' => false, 'adminOnly' => false, 'validate' => true],
        'parameters'  => [
            'beanName' => [
                'in'          => 'path',
                'type'        => ValidationMiddleware::TYPE_MODULE,
                'required'    => true,
                'description' => 'The name of the module',
            ],
            'beanId'   => [
                'in'          => 'path',
                'type'        => ValidationMiddleware::TYPE_GUID,
                'required'    => true,
                'description' => 'GUID of the bean',
            ],
            'noteId'   => [
                'in'          => 'path',
                'type'        => ValidationMiddleware::TYPE_GUID,
                'required'    => true,
                'description' => 'SpiceNote GUID',
            ],
        ],
    ],
];

/**
 * register the Extension
 */
$RESTManager->registerExtension('spicenotes', '1.0', [], $routes);
