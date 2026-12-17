<?php
/***** SPICE-HEADER-SPACEHOLDER *****/

namespace SpiceCRM\includes\GenerativeAI;

use Slim\Psr7\Factory\ServerRequestFactory;
use SpiceCRM\includes\GenerativeAI\api\controllers\GenerativeAIMCPController;
use SpiceCRM\includes\authentication\ApiUserScopes;
use SpiceCRM\includes\ErrorHandlers\Exception;
use SpiceCRM\includes\ErrorHandlers\TooManyRequestsException;
use SpiceCRM\includes\Middleware\ValidationMiddleware;
use SpiceCRM\includes\RESTManager;
use SpiceCRM\includes\SpiceSwagger\SpiceSwaggerPath;
use Psr\Http\Message\ServerRequestInterface as Request;

class GenerativeAIMCP
{
    /**
     * MCP transport routes that must never be listed/called as tools themselves, even though they carry a scope like any other route
     */
    private const TRANSPORT_FUNCTIONS = ['handle', 'streamNotSupported'];

    /**
     * argument name a bare JSON array body is exposed to the model under
     */
    private const ANONYMOUS_ARRAY_ARGUMENT = 'items';

    /**
     * builds the MCP tools/list result for a scoped user; the "get_module_schema" discovery helper is only surfaced when the catalog contains at least one other module-parameterized tool, so it self-activates as more routes get scoped without further code changes
     * @param array $userScopes
     * @return array
     */
    public function listTools(array $userScopes): array
    {
        $catalog = $this->buildToolCatalog($userScopes);
        $hasModuleParameterTool = $this->catalogHasModuleParameter($catalog);

        $tools = [];
        foreach ($catalog as $name => $route) {
            if (($route['mcpToolName'] ?? null) === 'get_module_schema' && !$hasModuleParameterTool) {
                continue;
            }

            $tools[] = $this->describeTool($name, $route);
        }

        return $tools;
    }

    /**
     * builds the MCP tool description of one catalog route
     * @param string $name
     * @param array $route
     * @return array{name: string, description: string, inputSchema: array}
     */
    public function describeTool(string $name, array $route): array
    {
        $pathArray = (new SpiceSwaggerPath($route, []))->generatePathArray();

        return [
            'name' => $name,
            'description' => $route['description'] ?? $route['summary'] ?? $name,
            'inputSchema' => $this->buildInputSchema($pathArray, $route),
        ];
    }

    /**
     * builds the map of MCP tool name to underlying route, restricted to routes covered by the given scopes - the exact same predicate RESTManager::initRoutes() uses, so a listed tool can never fail to route when called
     * @param array $userScopes
     * @return array<string, array>
     */
    public function buildToolCatalog(array $userScopes): array
    {
        $catalog = [];
        foreach (RESTManager::getInstance()->getRoutes() as $route) {
            if ($this->isTransportRoute($route)) {
                continue;
            }
            if (!ApiUserScopes::routeIsAllowed($route, $userScopes)) {
                continue;
            }
            $catalog[$this->toolNameFor($route, $catalog)] = $route;
        }

        return $catalog;
    }

    /**
     * true for the MCP endpoint's own routes (the JSON-RPC handler and its GET stub) - these must never appear as callable tools, unlike other routes on the same controller (e.g. getModuleSchema)
     * @param array $route
     * @return bool
     */
    private function isTransportRoute(array $route): bool
    {
        return ($route['class'] ?? null) === GenerativeAIMCPController::class
            && in_array($route['function'] ?? null, self::TRANSPORT_FUNCTIONS, true);
    }

    /**
     * derives a deterministic, collision-free MCP tool name for a route
     * @param array $route
     * @param array $existing
     * @return string
     */
    private function toolNameFor(array $route, array $existing): string
    {
        $name = $route['mcpToolName'] ?? (
            strtolower($route['method']) . '_' .
            preg_replace('/[^a-z0-9]+/', '_', strtolower(trim($route['route'], '/')))
        );

        if (isset($existing[$name])) {
            $name .= '_' . substr(md5($route['method'] . ':' . $route['route']), 0, 6);
        }

        return $name;
    }

    /**
     * true if any route OTHER THAN the "get_module_schema" helper itself takes a TYPE_MODULE parameter, i.e. the agent will need module field schemas
     * @param array $catalog
     * @return bool
     */
    private function catalogHasModuleParameter(array $catalog): bool
    {
        foreach ($catalog as $route) {
            if (($route['mcpToolName'] ?? null) === 'get_module_schema') {
                continue;
            }
            foreach ($route['parameters'] ?? [] as $definition) {
                if (($definition['type'] ?? null) === ValidationMiddleware::TYPE_MODULE) {
                    return true;
                }
            }
        }

        return false;
    }

    /**
     * flattens a route's OpenAPI path/query parameters plus request body schema into one flat JSON Schema object
     * @param array $pathArray
     * @param array $route
     * @return array
     */
    private function buildInputSchema(array $pathArray, array $route): array
    {
        $properties = [];
        $required = [];

        foreach ($pathArray['parameters'] ?? [] as $parameter) {
            $properties[$parameter['name']] = $parameter['schema'] ?? ['type' => 'string'];

            # the model only sees the property schema, so the parameter description has to move into it
            $description = $parameter['description'] ?? $route['parameters'][$parameter['name']]['description'] ?? null;
            if (!empty($description) && empty($properties[$parameter['name']]['description'])) {
                $properties[$parameter['name']]['description'] = $description;
            }

            if (!empty($parameter['required'])) {
                $required[] = $parameter['name'];
            }
        }

        $bodySchema = $pathArray['requestBody']['content']['application/json']['schema'] ?? null;
        if ($bodySchema) {
            foreach ($bodySchema['properties'] ?? [] as $name => $schema) {
                $properties[$name] = $schema;
            }
            foreach ($bodySchema['required'] ?? [] as $name) {
                $required[] = $name;
            }
        }

        # a body that is a bare JSON array has no property name a model can fill, so it is exposed as "items"
        if (isset($properties[ValidationMiddleware::ANONYMOUS_ARRAY])) {
            $properties[self::ANONYMOUS_ARRAY_ARGUMENT] = ['type' => 'array', 'items' => ['type' => 'object']] + $properties[ValidationMiddleware::ANONYMOUS_ARRAY];
            unset($properties[ValidationMiddleware::ANONYMOUS_ARRAY]);
            $required = array_map(fn(string $name): string => $name === ValidationMiddleware::ANONYMOUS_ARRAY ? self::ANONYMOUS_ARRAY_ARGUMENT : $name, $required);
        }

        # a bean create/update route declares its body via "bodySchemaType" instead of a normal
        # parameter, since the actual field set depends on the module - SpiceSwaggerPath can't
        # resolve that generically at tool-catalog build time, and comes back with no properties
        # at all; fall back to a generic "beanData" passthrough object so the agent still has
        # somewhere to put the record's field values
        if (($route['bodySchemaType'] ?? null) === ValidationMiddleware::TYPE_BEAN_SCHEMA) {
            $properties['beanData'] = [
                'type' => 'object',
                'description' => 'The record\'s field values as a flat JSON object (e.g. {"name": "...", "status": "Draft"}). Call get_module_schema first to see the valid field names for this module.',
            ];
            $required[] = 'beanData';
        }

        return ['type' => 'object', 'properties' => $properties, 'required' => array_values(array_unique($required))];
    }

    /**
     * decodes a structured body value (object, array, complex) that a model sent as JSON text
     * @param mixed $value
     * @param array $definition the route parameter definition
     * @return mixed
     */
    private function decodeStructuredText(mixed $value, array $definition): mixed
    {
        $structuredTypes = [ValidationMiddleware::TYPE_COMPLEX, ValidationMiddleware::TYPE_ARRAY, ValidationMiddleware::TYPE_OBJECT];
        if (!is_string($value) || !in_array($definition['type'] ?? null, $structuredTypes, true)) {
            return $value;
        }

        $decoded = json_decode($value, true);

        return is_array($decoded) ? $decoded : $value;
    }

    /**
     * resolves a tool name back to its route, re-checks the caller's scope, and dispatches the call in-process
     * @param string $toolName
     * @param array $arguments
     * @param array $userScopes
     * @param Request $inboundRequest
     * @throws \InvalidArgumentException if the tool is unknown or no longer permitted
     * @throws Exception when a route of the sub app for the current user names a class that does not exist
     * @throws TooManyRequestsException when the sub app for the current user is set up while the rate limit is exceeded
     * @throws \Exception when the routes of the current user can not be registered
     */
    public function callTool(string $toolName, array $arguments, array $userScopes, Request $inboundRequest): array
    {
        $catalog = $this->buildToolCatalog($userScopes);
        if (!isset($catalog[$toolName])) {
            throw new \InvalidArgumentException("Unknown tool: $toolName");
        }

        $route = $catalog[$toolName];
        if (!ApiUserScopes::routeIsAllowed($route, $userScopes, $arguments)) {
            throw new \InvalidArgumentException("Permission denied: the scopes do not allow $toolName with these arguments (e.g. this table). Do not retry; tell the user.");
        }

        return $this->dispatchInProcess($route, $arguments, $inboundRequest);
    }

    /**
     * dispatches a tool call through the live Slim app - real routing, real per-route middleware (ACL/validation), real error shaping - rather than hand-invoking the controller, since middleware like ModuleRouteMiddleware/ValidationMiddleware require a real Slim RouteContext to have been matched
     * @param array $route
     * @param array $arguments
     * @param Request $inboundRequest
     * @return array
     * @throws Exception when a route of the sub app for the current user names a class that does not exist
     * @throws TooManyRequestsException when the sub app for the current user is set up while the rate limit is exceeded
     * @throws \Exception when the routes of the current user can not be registered
     */
    private function dispatchInProcess(array $route, array $arguments, Request $inboundRequest): array
    {
        $path = $route['route'];
        $queryParams = [];
        $bodyParams = [];

        foreach ($route['parameters'] ?? [] as $name => $definition) {
            $value = $arguments[$name] ?? null;

            switch ($definition['in'] ?? null) {
                case 'path':
                    if ($value === null) {
                        throw new \InvalidArgumentException("Missing required argument: $name");
                    }
                    $path = str_replace('{' . $name . '}', rawurlencode((string)$value), $path);
                    break;
                case 'query':
                    if ($value !== null) {
                        $queryParams[$name] = $value;
                    }
                    break;
                case 'body':
                    if ($value !== null) {
                        $bodyParams[$name] = $this->decodeStructuredText($value, $definition);
                    }
                    break;
            }
        }

        # a path placeholder whose parameter is declared as body parameter of the same name (e.g. the id a
        # dictionary save expects in the path and in the body) is still filled from that argument
        $path = preg_replace_callback('/\{(\w+)\}/', function (array $match) use ($arguments): string {
            if (!isset($arguments[$match[1]]) || !is_scalar($arguments[$match[1]])) {
                throw new \InvalidArgumentException("Missing required argument: {$match[1]}");
            }
            return rawurlencode((string)$arguments[$match[1]]);
        }, $path);

        # a bean create/update route expects the entire request body to BE the flat field map
        # (see buildInputSchema()'s "beanData" passthrough property) rather than named body params
        if (($route['bodySchemaType'] ?? null) === ValidationMiddleware::TYPE_BEAN_SCHEMA) {
            $bodyParams = $arguments['beanData'] ?? [];
        }

        # a route whose body is a bare JSON array gets the array itself, not wrapped in its placeholder name
        if (isset($route['parameters'][ValidationMiddleware::ANONYMOUS_ARRAY])) {
            $bodyParams = $arguments[self::ANONYMOUS_ARRAY_ARGUMENT] ?? [];

            # a model sometimes sends the array as JSON text
            if (is_string($bodyParams)) {
                $bodyParams = json_decode($bodyParams, true) ?? [];
            }
        }

        $method = strtoupper($route['method']);
        $uri = $inboundRequest->getUri()
            ->withPath(RESTManager::getInstance()->app->getBasePath() . $path)
            ->withQuery(http_build_query($queryParams));

        $subRequest = (new ServerRequestFactory())->createServerRequest($method, $uri)
            ->withQueryParams($queryParams);

        if (in_array($route['method'], ['post', 'put', 'patch'], true)) {
            # withParsedBody() alone isn't enough - some controllers (e.g. SpiceBeanController::addBean())
            # check the raw body stream directly rather than the parsed body, so the JSON must also be
            # written into the stream itself
            $subRequest = $subRequest->withParsedBody($bodyParams)->withHeader('Content-Type', 'application/json');
            $subRequest->getBody()->write(json_encode($bodyParams));
            $subRequest->getBody()->rewind();
        }

        # with the routes of the current user, also when the request switched the user after its routes were registered
        $subResponse = RESTManager::getInstance()->handleInProcess($subRequest);

        return [
            'status' => $subResponse->getStatusCode(),
            'body' => (string)$subResponse->getBody(),
        ];
    }
}
