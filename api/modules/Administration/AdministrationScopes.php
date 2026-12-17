<?php
/***** SPICE-HEADER-SPACEHOLDER *****/

namespace SpiceCRM\modules\Administration;

use SpiceCRM\includes\SpiceCache\SpiceCache;
use SpiceCRM\includes\SpiceDictionary\database\DBManagerFactory;

/**
 * scopes for the administration routes, which mostly are generic configuration routes and can not be scoped per route:
 * a scope grants an operation on the admin components of an ACL action of the module Administration, e.g.
 * Administration:configurationbasic:domain_manager.read, Administration:configurationbasic:domain_manager:*,
 * Administration:configurationbasic:* or Administration:*. An administration route declares the dictionaries it
 * touches ('dictionaries', placeholders like {table} are taken from the route arguments) and its operation ('scope':
 * read, edit or delete); a scope allows the route when it grants the operation on admin components whose
 * componentconfig lists all of these dictionaries ('dictionary' or 'dictionaries').
 */
class AdministrationScopes
{
    /**
     * prefix of an administration scope
     */
    public const PREFIX = 'Administration:';

    /**
     * the operations an administration scope grants
     */
    public const OPERATIONS = ['read', 'edit', 'delete'];

    /**
     * the wildcard of a scope segment
     */
    private const WILDCARD = '*';

    /**
     * cache key of the admin components with their ACL action, admin action and dictionaries
     */
    private const COMPONENTS_CACHE_KEY = 'administration_scope_components';

    /**
     * the admin components of this request, loaded once
     * @var array<array{aclAction: string, adminAction: string, label: string, component: string, dictionaries: string[]}>|null
     */
    private static ?array $components = null;

    /**
     * the dictionaries a set of scopes allows per operation, resolved once per scope set and request
     * @var array<string, array<string, array<string, bool>>>
     */
    private static array $allowedDictionaries = [];

    /**
     * true if the scope is an administration scope
     * @param string $scope
     * @return bool
     */
    public static function isAdministrationScope(string $scope): bool
    {
        return stripos(trim($scope), self::PREFIX) === 0;
    }

    /**
     * true if the route is an administration route: it declares the dictionaries it touches (open to the Administration ACL actions of these dictionaries) or is admin only; only administration scopes grant it, never regular scopes
     * @param array $route
     * @return bool
     */
    public static function isAdministrationRoute(array $route): bool
    {
        return !empty($route['dictionaries']) || !empty($route['options']['adminOnly']);
    }

    /**
     * true if the dictionaries of the route depend on its arguments, so it has to be checked again when it is called
     * @param array $route
     * @return bool
     */
    public static function hasDictionaryPlaceholders(array $route): bool
    {
        foreach ((array)($route['dictionaries'] ?? []) as $dictionary) {
            if (self::isPlaceholder($dictionary)) return true;
        }

        return false;
    }

    /**
     * true if the administration scopes allow the route; its operation is its scope (read, edit or delete), a route without such a scope is never allowed; without arguments a dictionary placeholder is allowed when the scopes grant the operation on any dictionary; a route without dictionaries only by "Administration:*", or by "Administration:<aclaction>:*" when the route option aclAction names that ACL action
     * @param array $route
     * @param string[] $userScopes
     * @param array|null $arguments the route arguments, null when the route is checked without a call, e.g. when the routes are registered
     * @return bool
     * @throws \Exception
     */
    public static function routeIsAllowed(array $route, array $userScopes, ?array $arguments = null): bool
    {
        $routeScope = self::getRouteScope($route);
        if ($routeScope === null) return false;

        # an administration route without dictionaries can not be assigned to an admin component
        if (empty($route['dictionaries'])) {
            $grantingScopes = [self::PREFIX . self::WILDCARD];
            if (!empty($route['options']['aclAction'])) {
                $grantingScopes[] = self::PREFIX . self::normalize($route['options']['aclAction']) . ':' . self::WILDCARD;
            }

            return !empty(array_intersect($grantingScopes, array_map([self::class, 'normalizeScope'], $userScopes)));
        }

        $allowed = self::getAllowedDictionaries($userScopes)[$routeScope] ?? [];
        if (empty($allowed)) return false;

        foreach ((array)$route['dictionaries'] as $dictionary) {
            if (self::isPlaceholder($dictionary)) {
                if ($arguments === null) continue;
                $dictionary = (string)($arguments[trim($dictionary, '{}')] ?? '');
            }

            if (!isset($allowed[self::normalize($dictionary)])) return false;
        }

        return true;
    }

    /**
     * the normalized dictionaries a route touches, placeholders resolved from the arguments; null if a placeholder can not be resolved
     * @param array $route
     * @param array $arguments
     * @return string[]|null
     */
    public static function getRouteDictionaries(array $route, array $arguments): ?array
    {
        $dictionaries = [];

        foreach ((array)($route['dictionaries'] ?? []) as $dictionary) {
            if (self::isPlaceholder($dictionary)) {
                $dictionary = (string)($arguments[trim($dictionary, '{}')] ?? '');
                if ($dictionary === '') return null;
            }
            $dictionaries[] = self::normalize($dictionary);
        }

        return $dictionaries;
    }

    /**
     * the normalized ACL actions of the admin components that edit a dictionary
     * @param string $dictionary
     * @return string[]
     * @throws \Exception
     */
    public static function getAclActionsForDictionary(string $dictionary): array
    {
        $dictionary = self::normalize($dictionary);
        $aclActions = [];

        foreach (self::getComponents() as $component) {
            if (in_array($dictionary, $component['dictionaries'], true)) {
                $aclActions[$component['aclAction']] = true;
            }
        }

        return array_keys($aclActions);
    }

    /**
     * the grantable administration scopes: the ACL actions of the module Administration with their admin components, for picking administration scopes
     * @return array<array{name: string, label: string, adminActions: array<array{name: string, label: string, component: string, dictionaries: string[]}>}>
     * @throws \Exception
     */
    public static function getScopes(): array
    {
        $scopes = [];

        foreach (self::loadAclActions() as $aclAction) {
            $scopes[self::normalize($aclAction)] = ['name' => self::normalize($aclAction), 'label' => $aclAction, 'adminActions' => []];
        }

        foreach (self::getComponents() as $component) {
            $scopes[$component['aclAction']] ??= ['name' => $component['aclAction'], 'label' => $component['aclAction'], 'adminActions' => []];
            $scopes[$component['aclAction']]['adminActions'][] = [
                'name' => $component['adminAction'],
                'label' => $component['label'],
                'component' => $component['component'],
                'dictionaries' => $component['dictionaries'],
            ];
        }

        ksort($scopes);

        return array_values($scopes);
    }

    /**
     * normalizes an administration scope: the prefix kept, the rest normalized; other scopes are only trimmed
     * @param string $scope
     * @return string
     */
    public static function normalizeScope(string $scope): string
    {
        if (!self::isAdministrationScope($scope)) return trim($scope);

        return self::PREFIX . self::normalize(substr(trim($scope), strlen(self::PREFIX)));
    }

    /**
     * normalizes an ACL action, admin action or dictionary name: trimmed, lowercase, spaces replaced by underscores
     * @param string $name
     * @return string
     */
    public static function normalize(string $name): string
    {
        return strtolower(preg_replace('/\s+/', '_', trim($name)));
    }

    /**
     * parses an administration scope into its ACL action, admin action and operation, each possibly the wildcard; null if it is malformed.
     * The allowed forms (names lowercase, spaces replaced by underscores):
     * - Administration:*                                          every operation on every admin component
     * - Administration:<aclaction>:*                              every operation on the admin components of the ACL action
     * - Administration:<aclaction>:<adminaction>:*                every operation on one admin component
     * - Administration:<aclaction>:<adminaction>.<operation>      one operation (read, edit or delete) on one admin component
     * @param string $scope
     * @return array{aclAction: string, adminAction: string, operation: string}|null
     */
    public static function parse(string $scope): ?array
    {
        if (!self::isAdministrationScope($scope)) return null;

        $parts = explode(':', self::normalize(substr(trim($scope), strlen(self::PREFIX))));
        [$aclAction, $adminAction, $lastPart] = array_pad($parts, 3, '');

        # the number of parts after "Administration:" decides which form the scope has
        return match (count($parts)) {
            # Administration:*
            1 => $aclAction === self::WILDCARD
                ? self::scopeParts(self::WILDCARD, self::WILDCARD, self::WILDCARD)
                : null,
            # Administration:<aclaction>:*  or  Administration:<aclaction>:<adminaction>.<read|edit|delete>
            2 => $adminAction === self::WILDCARD
                ? self::scopeParts($aclAction, self::WILDCARD, self::WILDCARD)
                : self::parseAdminAction($aclAction, $adminAction),
            # Administration:<aclaction>:<adminaction>:*
            3 => $lastPart === self::WILDCARD
                ? self::scopeParts($aclAction, $adminAction, self::WILDCARD)
                : null,
            default => null,
        };
    }

    /**
     * parses "adminaction.operation" of a scope
     * @param string $aclAction
     * @param string $adminActionWithOperation
     * @return array{aclAction: string, adminAction: string, operation: string}|null
     */
    private static function parseAdminAction(string $aclAction, string $adminActionWithOperation): ?array
    {
        $separator = strrpos($adminActionWithOperation, '.');
        if ($separator === false) return null;

        $operation = substr($adminActionWithOperation, $separator + 1);
        if (!in_array($operation, self::OPERATIONS, true)) return null;

        return self::scopeParts($aclAction, substr($adminActionWithOperation, 0, $separator), $operation);
    }

    /**
     * the parts of a parsed scope, null if a name is empty
     * @param string $aclAction
     * @param string $adminAction
     * @param string $operation
     * @return array{aclAction: string, adminAction: string, operation: string}|null
     */
    private static function scopeParts(string $aclAction, string $adminAction, string $operation): ?array
    {
        if ($aclAction === '' || $adminAction === '') return null;

        return ['aclAction' => $aclAction, 'adminAction' => $adminAction, 'operation' => $operation];
    }

    /**
     * the dictionaries the administration scopes allow per operation, resolved once per scope set and request
     * @param string[] $userScopes
     * @return array<string, array<string, bool>>
     * @throws \Exception
     */
    private static function getAllowedDictionaries(array $userScopes): array
    {
        $scopes = array_values(array_filter($userScopes, [self::class, 'isAdministrationScope']));
        sort($scopes);
        $key = implode('|', $scopes);

        if (isset(self::$allowedDictionaries[$key])) return self::$allowedDictionaries[$key];

        $allowed = array_fill_keys(self::OPERATIONS, []);
        foreach (array_filter(array_map([self::class, 'parse'], $scopes)) as $scope) {
            $operations = $scope['operation'] === self::WILDCARD ? self::OPERATIONS : [$scope['operation']];

            foreach (self::getComponents() as $component) {
                if (!self::matches($scope['aclAction'], $component['aclAction']) || !self::matches($scope['adminAction'], $component['adminAction'])) {
                    continue;
                }

                foreach ($operations as $operation) {
                    $allowed[$operation] += array_fill_keys($component['dictionaries'], true);
                }
            }
        }

        return self::$allowedDictionaries[$key] = $allowed;
    }

    /**
     * true if a scope segment matches a name
     * @param string $segment
     * @param string $name
     * @return bool
     */
    private static function matches(string $segment, string $name): bool
    {
        return $segment === self::WILDCARD || $segment === $name;
    }

    /**
     * the scope of an administration route, which is its operation: read, edit or delete; null for any other or no scope
     * @param array $route
     * @return string|null
     */
    private static function getRouteScope(array $route): ?string
    {
        $scope = strtolower(trim((string)($route['scope'] ?? '')));

        return in_array($scope, self::OPERATIONS, true) ? $scope : null;
    }

    /**
     * true if a route dictionary is a placeholder for a route argument, e.g. {table}
     * @param mixed $dictionary
     * @return bool
     */
    private static function isPlaceholder(mixed $dictionary): bool
    {
        return is_string($dictionary) && str_starts_with($dictionary, '{') && str_ends_with($dictionary, '}');
    }

    /**
     * the global and custom admin components that can grant access - having an ACL action, an admin action and dictionaries - with their normalized names and dictionaries, cached until the cache is reset
     * @return array<array{aclAction: string, adminAction: string, label: string, component: string, dictionaries: string[]}>
     * @throws \Exception
     */
    private static function getComponents(): array
    {
        if (self::$components !== null) return self::$components;

        $cached = SpiceCache::get(self::COMPONENTS_CACHE_KEY);
        if (is_array($cached)) return self::$components = $cached;

        $db = DBManagerFactory::getInstance();
        $components = [];

        foreach (['sysuiadmincomponents', 'sysuicustomadmincomponents'] as $table) {
            $result = $db->query("SELECT aclaction, adminaction, admin_label, component, componentconfig FROM $table");
            while ($row = $db->fetchByAssoc($result)) {
                $component = [
                    'aclAction' => self::normalize((string)$row['aclaction']),
                    'adminAction' => self::normalize((string)$row['adminaction']),
                    'label' => (string)($row['admin_label'] ?: $row['adminaction']),
                    'component' => (string)$row['component'],
                    'dictionaries' => self::getComponentDictionaries((string)$row['componentconfig']),
                ];

                # without ACL action, admin action or dictionaries a component can not grant anything
                if (!empty($component['aclAction']) && !empty($component['adminAction']) && !empty($component['dictionaries'])) {
                    $components[] = $component;
                }
            }
        }

        SpiceCache::set(self::COMPONENTS_CACHE_KEY, $components);

        return self::$components = $components;
    }

    /**
     * the dictionaries an admin component edits, from the 'dictionary' and 'dictionaries' of its componentconfig
     * @param string $componentConfig
     * @return string[]
     */
    private static function getComponentDictionaries(string $componentConfig): array
    {
        $config = json_decode(html_entity_decode($componentConfig, ENT_QUOTES), true);
        if (!is_array($config)) return [];

        $dictionaries = array_merge(
            is_string($config['dictionary'] ?? null) ? [$config['dictionary']] : [],
            is_array($config['dictionaries'] ?? null) ? array_filter($config['dictionaries'], 'is_string') : []
        );

        return array_values(array_unique(array_filter(array_map([self::class, 'normalize'], $dictionaries))));
    }

    /**
     * the ACL actions of the module Administration, global and custom
     * @return string[]
     * @throws \Exception
     */
    private static function loadAclActions(): array
    {
        $db = DBManagerFactory::getInstance();
        $actions = [];

        foreach (['spiceaclmoduleactions', 'spiceaclcustommoduleactions'] as $table) {
            $result = $db->query("SELECT a.action FROM $table a, sysmodules m WHERE m.id = a.sysmodule_id AND m.module = 'Administration'");
            while ($row = $db->fetchByAssoc($result)) {
                $action = trim((string)$row['action']);
                if ($action !== '') $actions[$action] = true;
            }
        }

        return array_keys($actions);
    }
}
