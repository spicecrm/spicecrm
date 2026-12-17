<?php
/***** SPICE-HEADER-SPACEHOLDER *****/

namespace SpiceCRM\includes\GenerativeAI\api\controllers;

use Psr\Http\Message\ServerRequestInterface as Request;
use SpiceCRM\includes\GenerativeAI\GenerativeAIMCP;
use SpiceCRM\includes\authentication\ApiUserScopes;
use SpiceCRM\includes\authentication\AuthenticationController;
use SpiceCRM\includes\ErrorHandlers\ForbiddenException;
use SpiceCRM\includes\Logger\LoggerManager;
use SpiceCRM\includes\SpiceBeans\SpiceModules;
use SpiceCRM\includes\SpiceDictionary\SpiceDictionaryDefinition;
use SpiceCRM\includes\SpiceSlim\SpiceResponse as Response;
use SpiceCRM\modules\SpiceACL\SpiceACL;

class GenerativeAIMCPController
{
    private const PROTOCOL_VERSION = '2025-06-18';

    /**
     * MCP Streamable HTTP JSON-RPC endpoint - parses the JSON-RPC envelope, dispatches initialize/tools/list/tools/call, and always returns HTTP 200 with a JSON-RPC envelope, catching every error itself so SpiceCRM's normal exception middleware never reshapes it
     * @param Request $request
     * @param Response $response
     * @param array $args
     * @return Response
     */
    public function handle(Request $request, Response $response, array $args): Response {
        $payload = json_decode((string)$request->getBody(), true);

        if (json_last_error() !== JSON_ERROR_NONE || !is_array($payload)) {
            return $this->rpcError($response, null, -32700, 'Parse error');
        }

        if (array_is_list($payload) || !isset($payload['jsonrpc']) || $payload['jsonrpc'] !== '2.0' || !isset($payload['method'])) {
            return $this->rpcError($response, $payload['id'] ?? null, -32600, 'Invalid Request');
        }

        $id = $payload['id'] ?? null;
        $method = $payload['method'];
        $params = $payload['params'] ?? [];

        try {
            $authController = AuthenticationController::getInstance();
            $scopes = ApiUserScopes::getScopesForUser($authController->getImpersonatingUserId() ?? $authController->getCurrentUser()->id);
            $mcp = new GenerativeAIMCP();

            switch ($method) {
                case 'initialize':
                    $result = [
                        'protocolVersion' => self::PROTOCOL_VERSION,
                        'capabilities'    => ['tools' => ['listChanged' => false]],
                        'serverInfo'      => ['name' => 'SpiceCRM', 'version' => '1.0'],
                    ];
                    break;

                case 'notifications/initialized':
                    return $response->withStatus(202);

                case 'ping':
                    $result = [];
                    break;

                case 'tools/list':
                    $result = ['tools' => $mcp->listTools($scopes)];
                    break;

                case 'tools/call':
                    if (empty($params['name'])) {
                        return $this->rpcError($response, $id, -32602, 'Invalid params: missing tool name');
                    }
                    try {
                        $callResult = $mcp->callTool($params['name'], $params['arguments'] ?? [], $scopes, $request);
                    } catch (\InvalidArgumentException $e) {
                        return $this->rpcError($response, $id, -32602, $e->getMessage());
                    }
                    # tool EXECUTION failures (target route returned 4xx/5xx) are a normal result with isError=true,
                    # not a JSON-RPC error, so the calling model can see and react to them
                    $result = [
                        'content' => [['type' => 'text', 'text' => $callResult['body']]],
                        'isError' => $callResult['status'] >= 400,
                    ];
                    break;

                default:
                    return $this->rpcError($response, $id, -32601, "Method not found: $method");
            }
        } catch (\Throwable $e) {
            LoggerManager::getLogger()->fatal($e);
            return $this->rpcError($response, $id, -32603, 'Internal error');
        }

        if ($id === null) {
            return $response->withStatus(202);
        }

        return $response->withJson(['jsonrpc' => '2.0', 'id' => $id, 'result' => $result]);
    }

    /**
     * MCP Streamable HTTP GET (server-initiated SSE) - not supported by this stateless implementation
     * @param Request $request
     * @param Response $response
     * @param array $args
     * @return Response
     */
    public function streamNotSupported(Request $request, Response $response, array $args): Response
    {
        return $response->withHeader('Allow', 'POST')->withStatus(405);
    }

    /**
     * resolves the concrete field schema for one CRM module, backing the "get_module_schema" MCP discovery tool
     * @param Request $request
     * @param Response $response
     * @param array $args
     * @throws ForbiddenException
     */
    public function getModuleSchema(Request $request, Response $response, array $args): Response
    {
        $module = $args['beanName'];

        if (!SpiceACL::getInstance()->checkAccess($module, 'view', true)) {
            throw (new ForbiddenException("Forbidden to view module $module."))->setErrorCode('noModuleView');
        }

        $moduleDetails = SpiceModules::getInstance()->getModuleDetails($module);
        $fields = (new SpiceDictionaryDefinition($moduleDetails['sysdictionarydefinition_id']))->exportFields();

        return $response->withJson(['module' => $module, 'fields' => $fields]);
    }

    /**
     * wraps an application-level failure into a JSON-RPC error envelope, always returned with HTTP 200
     * @param Response $response
     * @param mixed $id
     * @param int $code
     * @param string $message
     */
    private function rpcError(Response $response, $id, int $code, string $message): Response {
        return $response->withJson(['jsonrpc' => '2.0', 'id' => $id, 'error' => ['code' => $code, 'message' => $message]]);
    }
}
