<?php
/***** SPICE-HEADER-SPACEHOLDER *****/

use SpiceCRM\includes\GenerativeAI\api\controllers\GenerativeAIMCPController;
use SpiceCRM\includes\Middleware\ValidationMiddleware;
use SpiceCRM\includes\RESTManager;

/**
 * get a Rest Manager Instance
 */
$RESTManager = RESTManager::getInstance();

$RESTManager->registerExtension('generative_ai_mcp', '1.0');

$routes = [
    [
        'method'      => 'post',
        'route'       => '/common/ai/mcp',
        'class'       => GenerativeAIMCPController::class,
        'function'    => 'handle',
        'description' => 'MCP Streamable HTTP JSON-RPC endpoint (initialize, tools/list, tools/call)',
        'scope'       => 'tools',
        'parameters'  => [
            'jsonrpc' => [
                'in'          => 'body',
                'type'        => ValidationMiddleware::TYPE_COMPLEX,
                'description' => 'JSON-RPC 2.0 request envelope',
            ],
        ],
        'responses' => [
            '200' => ['description' => 'JSON-RPC result or error envelope'],
        ],
    ],
    [
        'method'      => 'get',
        'route'       => '/common/ai/mcp',
        'class'       => GenerativeAIMCPController::class,
        'function'    => 'streamNotSupported',
        'description' => 'MCP Streamable HTTP GET (server-initiated SSE) - not supported, returns 405 per spec',
        'scope'       => 'tools',
        'responses'   => [
            '405' => ['description' => 'Method Not Allowed'],
        ],
    ],
    [
        'method'      => 'get',
        'route'       => '/common/ai/mcp/schema/{beanName}',
        'class'       => GenerativeAIMCPController::class,
        'function'    => 'getModuleSchema',
        'description' => 'resolve concrete field schema for one CRM module, for AI agents about to call a generic module tool',
        'mcpToolName' => 'get_module_schema',
        'scope'       => 'tools',
        'options'     => ['moduleRoute' => true, 'validate' => true],
        'parameters'  => [
            'beanName' => [
                'in'          => 'path',
                'type'        => ValidationMiddleware::TYPE_MODULE,
                'required'    => true,
                'description' => 'module name',
            ],
        ],
        'responses' => [
            '200' => ['description' => 'OK'],
        ],
    ],
];

$RESTManager->registerRoutes($routes, 'generative_ai_mcp');
