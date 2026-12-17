<?php
/***** SPICE-HEADER-SPACEHOLDER *****/

namespace SpiceCRM\includes\authentication;

use SpiceCRM\includes\ErrorHandlers\DatabaseException;
use SpiceCRM\includes\SpiceDictionary\database\DBManagerFactory;
use SpiceCRM\modules\Administration\AdministrationScopes;

class ApiUserScopes
{
    /**
     * loads the raw scope strings ("extension.property" or "extension.*") granted to a user from api_user_scopes; cached in the PHP session (one session always belongs to one user) so it's only read from the DB once per session/token
     * @param string $userId
     * @return array<int, string>
     * @throws DatabaseException
     */
    public static function getScopesForUser(string $userId): array
    {
        if (isset($_SESSION['api_user_scopes'])) {
            return $_SESSION['api_user_scopes'];
        }

        $db = DBManagerFactory::getInstance();
        $result = $db->query("SELECT user_scope FROM api_user_scopes WHERE user_id = '" . $db->quote($userId) . "'");

        $scopes = [];
        while ($row = $db->fetchByAssoc($result)) {
            $scope = trim((string)($row['user_scope'] ?? ''));
            if (!empty($scope)) {
                $scopes[$scope] = true;
            }
        }

        return $_SESSION['api_user_scopes'] = array_keys($scopes);
    }

    /**
     * checks whether a route's declared scope is covered by a user's granted scopes, either by an exact match or by an "extension.*" wildcard grant; a route's extension comes from its own registered "extension" property, its scope property holds only the property part (e.g. "tools"), and a route without a concrete scope property is always disallowed - unless the user holds the "*.*" grant, which allows every other route, scoped or not. An administration route (declaring its dictionaries, or admin only) is only allowed by administration scopes, never by regular scopes or "*.*", see AdministrationScopes
     * @param array $route
     * @param array $userScopes
     * @param array|null $arguments the route arguments when the route is called, needed for administration routes whose dictionaries come from their arguments
     * @return bool
     * @throws \Exception
     */
    public static function routeIsAllowed(array $route, array $userScopes, ?array $arguments = null): bool
    {
        if (AdministrationScopes::isAdministrationRoute($route)) {
            return AdministrationScopes::routeIsAllowed($route, $userScopes, $arguments);
        }

        if (in_array('*.*', $userScopes, true)) {
            return true;
        }

        $routeExtension = trim((string)($route['extension'] ?? ''));
        $routeScope = trim((string)($route['scope'] ?? ''));
        if ($routeExtension === '' || $routeScope === '' || $routeScope === '*') {
            return false;
        }

        foreach ($userScopes as $userScope) {
            [$userExtension, $userProperty] = self::splitScope($userScope);
            if ($userExtension === null || $userProperty === null) {
                continue;
            }
            if ($userExtension === $routeExtension && ($userProperty === $routeScope || $userProperty === '*')) {
                return true;
            }
        }

        return false;
    }

    /**
     * splits a "extension.property" scope string into its two parts, or [null, null] if malformed
     * @param string|null $scope
     * @return array
     */
    private static function splitScope(?string $scope): array
    {
        $scope = trim((string)$scope);
        if ($scope === '' || !str_contains($scope, '.')) {
            return [null, null];
        }

        [$extension, $property] = explode('.', $scope, 2);
        $extension = trim($extension);
        $property = trim($property);
        if ($extension === '' || $property === '') {
            return [null, null];
        }

        return [$extension, $property];
    }
}
