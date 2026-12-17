<?php
/***** SPICE-HEADER-SPACEHOLDER *****/
use SpiceCRM\includes\RESTManager;
use SpiceCRM\includes\Middleware\ValidationMiddleware;
use SpiceCRM\includes\PageBuilder\api\controllers\PageBuilderController;


$RESTManager = RESTManager::getInstance();

$routes = [
    [
        'method'      => 'get',
        'route'       => '/common/PageBuilder/customElements',
        'class'       => PageBuilderController::class,
        'function'    => 'getCustomElements',
        'description' => 'get page builder custom elements',
        'options'     => ['noAuth' => false, 'adminOnly' => false]
    ],
    [
        'method'      => 'post',
        'route'       => '/common/PageBuilder/customElements',
        'class'       => PageBuilderController::class,
        'function'    => 'addCustomElements',
        'description' => 'save page builder custom elements',
        'options'     => ['noAuth' => false, 'adminOnly' => false, 'validate' => true],
        'parameters'  => [
            'id' => [
                'in' => 'body',
                'type' => ValidationMiddleware::TYPE_GUID,
                'description' => 'id of the custom element',
            ],
            'name' => [
                'in' => 'body',
                'type' => ValidationMiddleware::TYPE_STRING,
                'description' => 'name of the custom element',
            ],
            'type' => [
                'in' => 'body',
                'type' => ValidationMiddleware::TYPE_STRING,
                'description' => 'type of the custom element',
            ],
            'content' => [
                'in' => 'body',
                'type' => ValidationMiddleware::TYPE_STRING,
                'description' => 'content of the custom element',
            ],
            'stylesheet' => [
                'in' => 'body',
                'type' => ValidationMiddleware::TYPE_STRING,
                'description' => 'stylesheet of the custom element',
            ]
        ]
    ],
    [
        'method'      => 'post',
        'route'       => '/common/PageBuilder/parseEmail',
        'class'       => PageBuilderController::class,
        'function'    => 'parseEmail',
        'description' => 'read a dropped .eml / .msg email file and return its html body and css for preview',
        'options'     => ['noAuth' => false, 'adminOnly' => false, 'validate' => true],
        'parameters'  => [
            'file' => [
                'in' => 'body',
                'type' => ValidationMiddleware::TYPE_FILE,
                'required' => true,
                'description' => 'base64 encoded content of the dropped email file',
            ],
            'filename' => [
                'in' => 'body',
                'type' => ValidationMiddleware::TYPE_STRING,
                'required' => true,
                'description' => 'name of the dropped email file, used to determine the email format',
            ],
            'filemimetype' => [
                'in' => 'body',
                'type' => ValidationMiddleware::TYPE_STRING,
                'description' => 'mime type of the dropped email file as reported by the browser',
            ]
        ]
    ],
    [
        'method'      => 'post',
        'route'       => '/common/PageBuilder/generateFromHTML',
        'class'       => PageBuilderController::class,
        'function'    => 'generateFromHTML',
        'description' => 'analyse html with generative AI and return the page builder structure representing its content',
        'options'     => ['noAuth' => false, 'adminOnly' => false, 'validate' => true],
        'parameters'  => [
            'html' => [
                'in' => 'body',
                'type' => ValidationMiddleware::TYPE_STRING,
                'required' => true,
                'description' => 'the html to convert into a page builder structure',
            ],
            'subject' => [
                'in' => 'body',
                'type' => ValidationMiddleware::TYPE_STRING,
                'description' => 'subject of the mail the html came from, used to name the template',
            ],
            'generated' => [
                'in' => 'body',
                'type' => ValidationMiddleware::TYPE_STRING,
                'required' => false,
                'description' => 'the answer the email import agent already gave (the json with name, subject, notes, page and optionally css, the generated stylesheet); converted without submitting the prompt again',
                'example' => '{"name": "Spring release", "subject": "Our spring release is here", "notes": "", "page": {"tagName": "mjml", "children": []}}',
            ]
        ]
    ],
    [
        'method'      => 'delete',
        'route'       => '/common/PageBuilder/customElements/{id}',
        'class'       => PageBuilderController::class,
        'function'    => 'deleteCustomElements',
        'description' => 'save page builder custom elements',
        'options'     => ['noAuth' => false, 'adminOnly' => false, 'validate' => true],
        'parameters'  => [
            'id' => [
                'in' => 'path',
                'type' => ValidationMiddleware::TYPE_GUID,
                'description' => 'id of the custom element',
            ],
        ]
    ],
];

/**
 * register the Extension
 */
$RESTManager->registerExtension('pagebuilder', '1.0', [], $routes);
