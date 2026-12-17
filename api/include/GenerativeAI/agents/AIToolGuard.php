<?php
/***** SPICE-HEADER-SPACEHOLDER *****/

namespace SpiceCRM\includes\GenerativeAI\agents;

use SpiceCRM\includes\Middleware\TransactionMiddleware;
use SpiceCRM\includes\SpiceBeans\BeanFactory;
use SpiceCRM\includes\SpiceDictionary\database\DBManagerFactory;
use SpiceCRM\includes\SpiceDictionary\SpiceDictionaryDefinitions;
use SpiceCRM\modules\SpiceACL\SpiceACL;
use Throwable;

/**
 * guards the arguments and results of agent tool calls: caps list sizes, validates list filters and truncates oversized results
 */
class AIToolGuard
{
    /**
     * maximum number of records an agent may request from a list route
     */
    public const MAX_LIST_LIMIT = 50;

    /**
     * maximum characters of a tool result handed back to the model
     */
    public const MAX_RESULT_CHARS = 12000;

    /**
     * prefix of the generic config table routes, their table argument is checked against the content type
     */
    private const CONFIGURATOR_ROUTE_PREFIX = '/configuration/configurator/';

    /**
     * content type of tables holding installation specific credentials and connections, never available to agents
     */
    private const LOCAL_CONFIG_CONTENT_TYPE = 'local_config';

    /**
     * filter condition operators an agent may use
     */
    private const SAFE_FILTER_OPERATORS = [
        'equals', 'notequals', 'oneof', 'notoneof', 'contains', 'ncontains', 'starts',
        'empty', 'notempty', 'true', 'false', 'greater', 'gequal', 'less', 'lequal'
    ];

    /**
     * logical operators a filter group may combine its conditions with
     */
    private const SAFE_LOGICAL_OPERATORS = ['and', 'or'];

    /**
     * group scopes a filter group may restrict the list to
     */
    private const SAFE_GROUP_SCOPES = ['all', 'own', 'creator'];

    /**
     * the modules the agents of the request may work on, null when they are not restricted
     * @var string[]|null
     */
    private static ?array $allowedModules = null;

    /**
     * restricts the agents of the current request to the given modules, e.g. for anonymous visitors of a public assistant
     * @param string[] $modules
     * @return void
     */
    public static function restrictModules(array $modules): void
    {
        self::$allowedModules = $modules;
    }

    /**
     * true if the route changes data: any route with an edit or delete scope, and any other route than GET whose scope does not only read
     * @param array $route
     * @return bool
     */
    public static function isWriteRoute(array $route): bool
    {
        # edit and delete always change data, also on a GET route; read and search only read, also on another method
        if (in_array($route['scope'] ?? '', ['edit', 'delete'], true)) {
            return true;
        }

        return $route['method'] !== 'get' && !in_array($route['scope'] ?? '', ['read', 'search'], true);
    }

    /**
     * caps the list limit and validates the list filter of a tool call
     * @param array $route
     * @param array $arguments
     * @return array
     */
    public static function guardArguments(array $route, array $arguments): array
    {
        if (array_key_exists('limit', $arguments)) {
            $limit = (int)$arguments['limit'];
            $arguments['limit'] = $limit > 0 ? min($limit, self::MAX_LIST_LIMIT) : self::MAX_LIST_LIMIT;
        }

        # a module filter is checked against the fields of its module; other filters are validated by their own route
        if (isset($arguments['filter'], $arguments['beanName'])) {
            $arguments['filter'] = self::sanitizeFilter((string)($arguments['beanName'] ?? ''), $arguments['filter']);
        }

        return $arguments;
    }

    /**
     * returns why an agent may not make the call, null if it may: the user lacks the module permission, or the table is a local config table (credentials, connections)
     * @param array $route
     * @param array $arguments
     * @return string|null
     * @throws \Exception
     */
    public static function denyReason(array $route, array $arguments): ?string
    {
        return self::readOnlyDenyReason($route)
            ?? self::moduleDenyReason($route, $arguments)
            ?? self::aclDenyReason($route, $arguments)
            ?? self::localConfigDenyReason($route, $arguments);
    }

    /**
     * returns why a call is not allowed in a read only request, null if it is: a read only request never writes or changes the database schema, whatever the scopes of the agent and the ACL of the user allow
     * @param array $route
     * @return string|null
     */
    private static function readOnlyDenyReason(array $route): ?string
    {
        if (!TransactionMiddleware::isReadOnly()) return null;

        if (!self::isWriteRoute($route) && empty($route['options']['executesDDL'])) {
            return null;
        }

        return 'Not allowed: this assistant can only read. Do not retry; continue with the information you have.';
    }

    /**
     * returns why a call is not allowed for the modules the agents are restricted to, null if it is: a route that names modules, as parameter or in its path, must name only allowed ones, and a route to related records is never allowed, as its records belong to other modules
     * @param array $route
     * @param array $arguments
     * @return string|null
     */
    private static function moduleDenyReason(array $route, array $arguments): ?string
    {
        if (self::$allowedModules === null) return null;

        $deniedReason = 'Not allowed: this assistant may only use the modules ' . implode(', ', self::$allowedModules) . '. Do not retry with other modules.';

        if (str_contains($route['route'], '{linkname}') || str_contains($route['route'], '/related/')) {
            return $deniedReason;
        }

        foreach (['beanName', 'module', 'modules'] as $argument) {
            $isNamed = isset($route['parameters'][$argument]) || str_contains($route['route'], '{' . $argument . '}');
            if (!$isNamed) continue;

            $modules = array_filter(array_map('trim', explode(',', (string)($arguments[$argument] ?? ''))));

            if (empty($modules) || !empty(array_diff($modules, self::$allowedModules))) {
                return $deniedReason;
            }
        }

        return null;
    }

    /**
     * returns why the current user may not call a module route, null if the module permission allows it; a write needs the edit or the create permission, like the record save itself
     * @param array $route
     * @param array $arguments
     * @return string|null
     * @throws \Exception
     */
    private static function aclDenyReason(array $route, array $arguments): ?string
    {
        $module = (string)($arguments['beanName'] ?? '');
        if (empty($route['options']['moduleRoute']) || $module === '') return null;

        $actions = match (true) {
            $route['method'] === 'delete' => ['delete'],
            $route['method'] !== 'get' => ['edit', 'create'],
            str_contains($route['route'], '{beanId}') => ['view'],
            default => ['list'],
        };

        foreach ($actions as $action) {
            if (SpiceACL::getInstance()->checkAccess($module, $action, true)) return null;
        }

        return "Permission denied: the current user has no " . implode(' or ', $actions) . " permission for the module $module. Do not retry or plan this change; tell the user which permission is missing.";
    }

    /**
     * returns why a configurator call is not allowed, null if it is: local config tables hold credentials and connections
     * @param array $route
     * @param array $arguments
     * @return string|null
     */
    private static function localConfigDenyReason(array $route, array $arguments): ?string
    {
        if (!str_starts_with($route['route'], self::CONFIGURATOR_ROUTE_PREFIX) || empty($arguments['table'])) {
            return null;
        }

        $definition = SpiceDictionaryDefinitions::getInstance()->getDefinitionByTable((string)$arguments['table']);

        return ($definition['sysdictionary_contenttype'] ?? null) === self::LOCAL_CONFIG_CONTENT_TYPE
            ? "The table {$arguments['table']} holds installation specific credentials and connections and is not available to the assistant."
            : null;
    }

    /**
     * turns the error response of a tool call into a readable message, naming a missing permission explicitly
     * @param int $status the HTTP status of the response
     * @param string $body the response body
     * @return string
     */
    public static function describeError(int $status, string $body): string
    {
        $response = json_decode($body, true);
        $message = is_array($response) ? (string)($response['error']['message'] ?? $response['message'] ?? '') : '';
        $message = $message !== '' ? $message : $body;

        return match ($status) {
            401, 403 => "Permission denied: the current user is not allowed to do this ($message). Do not retry; tell the user which permission is missing.",
            default => $message,
        };
    }

    /**
     * truncates a tool result that would flood the model context
     * @param string $result
     * @return string
     */
    public static function truncateResult(string $result): string
    {
        if (mb_strlen($result) <= self::MAX_RESULT_CHARS) return $result;

        return mb_substr($result, 0, self::MAX_RESULT_CHARS) . "\n[result truncated - narrow the request, e.g. with a filter, fewer fields or a lower limit]";
    }

    /**
     * validates a list filter against the module fields and escapes its values, returning it JSON encoded as the list route expects
     * @param string $module
     * @param array|string $filter
     * @return string
     */
    private static function sanitizeFilter(string $module, array|string $filter): string
    {
        $group = is_string($filter) ? json_decode($filter, true) : $filter;

        try {
            $bean = BeanFactory::getBean($module);
        } catch (Throwable $e) {
            $bean = null;
        }

        if (!is_array($group) || !$bean) {
            return json_encode(['logicaloperator' => 'and', 'conditions' => []]);
        }

        return json_encode(self::sanitizeGroup($group, $bean->field_defs));
    }

    /**
     * keeps only valid conditions and nested groups of a filter group
     * @param array $group
     * @param array $fieldDefs
     * @return array
     * @throws \Exception
     */
    private static function sanitizeGroup(array $group, array $fieldDefs): array
    {
        $logicalOperator = strtolower((string)($group['logicaloperator'] ?? 'and'));
        $safe = ['logicaloperator' => in_array($logicalOperator, self::SAFE_LOGICAL_OPERATORS, true) ? $logicalOperator : 'and', 'conditions' => []];

        if (in_array($group['groupscope'] ?? null, self::SAFE_GROUP_SCOPES, true)) {
            $safe['groupscope'] = $group['groupscope'];
        }

        foreach ($group['conditions'] ?? [] as $condition) {
            if (!is_array($condition)) continue;

            if (isset($condition['conditions'])) {
                $safe['conditions'][] = self::sanitizeGroup($condition, $fieldDefs);
                continue;
            }

            $safeCondition = self::sanitizeCondition($condition, $fieldDefs);
            if ($safeCondition) $safe['conditions'][] = $safeCondition;
        }

        return $safe;
    }

    /**
     * validates one filter condition and escapes its value, null if the condition is not allowed
     * @param array $condition
     * @param array $fieldDefs
     * @return array|null
     * @throws \Exception
     */
    private static function sanitizeCondition(array $condition, array $fieldDefs): ?array
    {
        $field = $condition['field'] ?? null;
        $operator = $condition['operator'] ?? null;

        if (!is_string($field) || !isset($fieldDefs[$field]) || ($fieldDefs[$field]['source'] ?? null) === 'non-db') {
            return null;
        }
        if (!in_array($operator, self::SAFE_FILTER_OPERATORS, true)) return null;

        $safeCondition = ['field' => $field, 'operator' => $operator];

        if (isset($condition['filtervalue'])) {
            $db = DBManagerFactory::getInstance();
            $values = is_array($condition['filtervalue']) ? $condition['filtervalue'] : [$condition['filtervalue']];
            $safeCondition['filtervalue'] = implode(',', array_map(fn($value): string => $db->quote((string)$value), $values));
        }

        return $safeCondition;
    }
}
