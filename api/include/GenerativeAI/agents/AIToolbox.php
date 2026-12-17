<?php
/***** SPICE-HEADER-SPACEHOLDER *****/

namespace SpiceCRM\includes\GenerativeAI\agents;

use SpiceCRM\modules\Administration\AdministrationAccess;
use SpiceCRM\modules\Administration\AdministrationScopes;
use Psr\Http\Message\ServerRequestInterface as Request;
use SpiceCRM\includes\GenerativeAI\GenerativeAIMCP;
use SpiceCRM\includes\authentication\AuthenticationController;
use SpiceCRM\includes\utils\SpiceUtils;

/**
 * the CRM routes an agent may call as tools: builds the tool definitions from the scoped route catalog, records writes while planning and runs the calls in process as the current user
 */
class AIToolbox
{
    /**
     * maximum length of a provider tool name
     */
    private const MAX_TOOL_NAME_LENGTH = 64;

    /**
     * argument value the model passes for the id of a record it wants to create
     */
    public const NEW_ID = '{GUID}';

    /**
     * name of the argument every write tool gets for a human readable description of the change
     */
    public const PURPOSE_ARGUMENT = 'purpose';

    /**
     * the scoped route catalog, keyed by the provider safe tool name
     * @var array<string, array>
     */
    private array $routes = [];

    /**
     * catalog tool name per provider safe tool name
     * @var array<string, string>
     */
    private array $catalogNames = [];

    /**
     * the MCP tool layer the routes are resolved and dispatched with
     */
    private GenerativeAIMCP $mcp;

    /**
     * the meta tools of the session, they adjust the arguments of every call
     * @var AIMetaTool[]
     */
    private array $metaTools = [];

    /**
     * @param string[] $scopes tool scopes of the agent ("extension.scope")
     * @param Request $inboundRequest the request the agent runs in, sub requests are dispatched relative to it
     * @param array $prompt the prompt row of the agent the toolbox belongs to, handed to the meta tools that adjust its results
     * @throws \Exception
     */
    public function __construct(private readonly array $scopes, private readonly Request $inboundRequest, private readonly array $prompt = [])
    {
        $this->mcp = new GenerativeAIMCP();

        if (empty($this->scopes)) return;

        $isAdmin = (bool)AuthenticationController::getInstance()->getCurrentUser()->is_admin;

        foreach ($this->mcp->buildToolCatalog($this->scopes) as $catalogName => $route) {
            # a route the user can not call would only produce planned calls that fail on execution
            if (!$isAdmin && !empty($route['options']['adminOnly']) && !$this->mayUseAdministrationRoute($route)) {
                continue;
            }

            $toolName = $this->toProviderName($catalogName);
            $this->routes[$toolName] = $route;
            $this->catalogNames[$toolName] = $catalogName;
        }
    }

    /**
     * true if a user who is no administrator may use the administration route by the ACL actions of its dictionaries; a dictionary taken from the call arguments is checked when the route is called
     * @param array $route
     * @return bool
     * @throws \Exception
     */
    private function mayUseAdministrationRoute(array $route): bool
    {
        if (!AdministrationScopes::isAdministrationRoute($route)) return false;
        if (AdministrationScopes::hasDictionaryPlaceholders($route)) return true;

        return AdministrationAccess::hasRouteAccess($route, []);
    }

    /**
     * sets the meta tools of the session, which adjust the arguments of every call before it is recorded or executed
     * @param AIMetaTool[] $metaTools
     * @return void
     */
    public function setMetaTools(array $metaTools): void
    {
        $this->metaTools = $metaTools;
    }

    /**
     * lets every meta tool of the session adjust the arguments of a call, in their order
     * @param array $route
     * @param array $arguments
     * @return array
     * @throws \Exception
     */
    private function prepareArguments(array $route, array $arguments): array
    {
        foreach ($this->metaTools as $metaTool) {
            $arguments = $metaTool->prepareArguments($this->prompt, $route, $arguments);
        }

        return $arguments;
    }

    /**
     * returns the tool definitions of all routes in the catalog, write tools get an additional purpose argument
     * @return AIToolDefinition[]
     */
    public function getDefinitions(): array
    {
        $definitions = [];

        foreach ($this->routes as $toolName => $route) {
            $tool = $this->mcp->describeTool($toolName, $route);
            $schema = $tool['inputSchema'];

            if ($this->isWrite($toolName)) {
                $schema['properties'][self::PURPOSE_ARGUMENT] = ['type' => 'string', 'description' => 'one short sentence in the user\'s language describing this change, shown to the user for approval'];
                $schema['required'][] = self::PURPOSE_ARGUMENT;
            }

            $definitions[] = new AIToolDefinition($toolName, $tool['description'], $schema);
        }

        return $definitions;
    }

    /**
     * true if the toolbox contains the given tool
     * @param string $toolName
     * @return bool
     */
    public function has(string $toolName): bool
    {
        return isset($this->routes[$toolName]);
    }

    /**
     * true if the tool changes data and is therefore recorded instead of executed while planning
     * @param string $toolName
     * @return bool
     */
    public function isWrite(string $toolName): bool
    {
        return AIToolGuard::isWriteRoute($this->routes[$toolName]);
    }

    /**
     * true if the tool executes DDL (changes the database schema), which commits the open transaction implicitly
     * @param string $toolName
     * @return bool
     */
    public function executesDDL(string $toolName): bool
    {
        return !empty($this->routes[$toolName]['options']['executesDDL']);
    }

    /**
     * returns why the call is not allowed for an agent, null if it is
     * @param string $toolName
     * @param array $arguments
     * @return string|null
     * @throws \Exception
     */
    public function denyReason(string $toolName, array $arguments): ?string
    {
        return AIToolGuard::denyReason($this->routes[$toolName], $arguments);
    }

    /**
     * records a write call for the plan instead of executing it, after the meta tools of the session adjusted its arguments, replacing {GUID} ids with generated GUIDs
     * @param string $toolName
     * @param array $arguments
     * @return array{tool: string, method: string, route: string, description: string, arguments: array, generatedIds: array<string, string>, scopes: string[]}
     * @throws \Exception
     */
    public function recordCall(string $toolName, array $arguments): array
    {
        $route = $this->routes[$toolName];
        $description = (string)($arguments[self::PURPOSE_ARGUMENT] ?? '');
        unset($arguments[self::PURPOSE_ARGUMENT]);
        $arguments = $this->prepareArguments($route, $arguments);

        $generatedIds = [];

        foreach ($route['parameters'] ?? [] as $name => $definition) {
            if (($definition['in'] ?? null) !== 'path') continue;

            $value = $arguments[$name] ?? null;
            $isIdParameter = $name === 'id' || str_ends_with(strtolower($name), 'id');

            if ($value === self::NEW_ID || ($value === null && $isIdParameter)) {
                $arguments[$name] = $generatedIds[$name] = SpiceUtils::createGuid();
            }
        }

        return [
            'tool' => $toolName,
            'method' => $route['method'],
            'route' => $route['route'],
            'description' => $description,
            'arguments' => $arguments,
            'generatedIds' => $generatedIds,
            'scopes' => $this->scopes,
        ];
    }

    /**
     * runs a tool call in process as the current user and returns the guarded result
     * @param string $toolName
     * @param array $arguments
     * @return array{content: string, isError: bool}
     * @throws \Exception
     */
    public function call(string $toolName, array $arguments): array
    {
        if (!$this->has($toolName)) {
            return ['content' => "The tool $toolName is not available", 'isError' => true];
        }

        unset($arguments[self::PURPOSE_ARGUMENT]);
        $route = $this->routes[$toolName];
        $arguments = AIToolGuard::guardArguments($route, $this->prepareArguments($route, $arguments));

        $denyReason = AIToolGuard::denyReason($route, $arguments);
        if ($denyReason) {
            return ['content' => $denyReason, 'isError' => true];
        }

        try {
            $result = $this->mcp->callTool($this->catalogNames[$toolName], $arguments, $this->scopes, $this->inboundRequest);
        } catch (\Throwable $e) {
            return ['content' => $e->getMessage(), 'isError' => true];
        }

        if ($result['status'] >= 400) {
            return ['content' => AIToolGuard::truncateResult(AIToolGuard::describeError($result['status'], $result['body'])), 'isError' => true];
        }

        return ['content' => AIToolGuard::truncateResult($this->prepareResult($route, $arguments, $result['body'])), 'isError' => false];
    }

    /**
     * lets every meta tool of the session adjust the result body of a successful call of the agent, in their order
     * @param array $route
     * @param array $arguments
     * @param string $body
     * @return string
     * @throws \Exception
     */
    private function prepareResult(array $route, array $arguments, string $body): string
    {
        foreach ($this->metaTools as $metaTool) {
            $body = $metaTool->prepareResult($this->prompt, $route, $arguments, $body);
        }

        return $body;
    }

    /**
     * converts a catalog tool name into a provider safe name of at most 64 characters
     * @param string $catalogName
     * @return string
     */
    private function toProviderName(string $catalogName): string
    {
        $name = preg_replace('/[^a-zA-Z0-9_-]/', '_', $catalogName);

        if (strlen($name) <= self::MAX_TOOL_NAME_LENGTH) return $name;

        return substr($name, 0, self::MAX_TOOL_NAME_LENGTH - 7) . '_' . substr(md5($catalogName), 0, 6);
    }
}
