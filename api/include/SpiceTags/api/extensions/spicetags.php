<?php
/***** SPICE-HEADER-SPACEHOLDER *****/

use SpiceCRM\includes\RESTManager;
use Slim\Routing\RouteCollectorProxy;
use SpiceCRM\includes\SpiceTags\api\controllers\SpiceTagsController;
use SpiceCRM\includes\Middleware\ValidationMiddleware;
use SpiceCRM\includes\SpiceSwagger\OpenApiResponse;

/**
 * get a Rest Manager Instance
 */
$RESTManager = RESTManager::getInstance();
$openAPI = new OpenApiResponse();

$routes = [
    /* route not found in fe
     * [
        'method'      => 'get',
        'route'=>'/common/spicetags',
        'class'       => SpiceTagsController::class,
        'function'    => 'searchTags',
        'description' => '',
        'options'     => ['noAuth' => false, 'adminOnly' => false],
        'parameters' => []

    ],*/
    [
        'method' => 'post',
        'route' => '/common/spicetags',
        'class' => SpiceTagsController::class,
        'function' => 'searchPostTags',
        'description' => 'finds the tags used on the records of all indexed modules that contain the search term, case insensitive, with the number of records holding each; used to suggest tags while tagging a record',
        'options' => ['noAuth' => false, 'adminOnly' => false, 'validate' => true],
        'parameters' => [
            'search' => [
                'in' => 'body',
                'description' => 'the text the tags have to contain',
                'type' => ValidationMiddleware::TYPE_STRING,
                'required' => true,
                'example' => 'mytag',
            ]
        ],
        'responses' => $openAPI->json('the matching tags, the most used first, at most 100')->arrayOfObjects(
            $openAPI->property('tag', ValidationMiddleware::TYPE_STRING, 'Stammkunde', ['description' => 'the tag as it is spelled on the records']),
            $openAPI->property('count', ValidationMiddleware::TYPE_NUMERIC, '26', ['description' => 'the number of records holding the tag'])
        )
    ],
];

/**
 * register the Extension
 */
$RESTManager->registerExtension('spicetags', '1.0', [], $routes);
