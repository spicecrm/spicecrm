<?php
/***** SPICE-HEADER-SPACEHOLDER *****/

namespace SpiceCRM\modules\Administration;

use Psr\Http\Message\ServerRequestInterface as Request;
use SpiceCRM\includes\authentication\AuthenticationController;
use SpiceCRM\includes\ErrorHandlers\ForbiddenException;
use SpiceCRM\modules\SpiceACL\SpiceACL;

/**
 * administration rights of the current user: an administrator, or for an administration route (declaring its dictionaries) a user whose ACL grants, for every dictionary, the Administration ACL action of an admin component editing it
 */
class AdministrationAccess
{
    /**
     * request attribute holding whether the administration route of the request is granted by the ACL actions of the user
     */
    public const REQUEST_ATTRIBUTE = 'administrationAccess';

    /**
     * true if the current user is an administrator, or the administration route of the request is granted by the ACL actions of the user
     * @param Request|null $request the request of the route, null to check for an administrator only
     * @return bool
     */
    public static function isAdministrator(?Request $request = null): bool
    {
        return AuthenticationController::getInstance()->getCurrentUser()->is_admin || $request?->getAttribute(self::REQUEST_ATTRIBUTE) === true;
    }

    /**
     * refuses a user who is no administrator, unless the administration route of the request is granted by the ACL actions of the user
     * @param Request|null $request the request of the route, null to allow administrators only
     * @return void
     * @throws ForbiddenException
     */
    public static function checkAdministrator(?Request $request = null): void
    {
        if (!self::isAdministrator($request)) {
            throw (new ForbiddenException('No administration privileges.'))->setErrorCode('notAdmin');
        }
    }

    /**
     * true if the current user may use an admin component: an administrator, or a user whose ACL grants the Administration ACL action of the component; a component without ACL action is for administrators only
     * @param Request|null $request the request of the route, null to check for an administrator only
     * @param string|null $aclAction the ACL action of the admin component
     * @return bool
     */
    public static function hasACLAccess(?Request $request, ?string $aclAction): bool
    {
        if (self::isAdministrator($request)) return true;

        $aclAction = trim((string)$aclAction);

        return !empty($aclAction) && SpiceACL::getInstance()->checkAccess('Administration', $aclAction);
    }

    /**
     * true if the current user may use the administration route with these arguments: an administrator, a user with the Administration ACL action named in the route option aclAction, or a user with the ACL action of every dictionary of the route
     * @param array $route
     * @param array $arguments
     * @return bool
     * @throws \Exception
     */
    public static function hasRouteAccess(array $route, array $arguments): bool
    {
        if (AuthenticationController::getInstance()->isAdmin()) return true;
        if (!empty($route['options']['aclAction']) && self::hasACLAccess(null, $route['options']['aclAction'])) return true;

        $dictionaries = AdministrationScopes::getRouteDictionaries($route, $arguments);
        if (empty($dictionaries)) return false;

        foreach ($dictionaries as $dictionary) {
            if (!self::hasDictionaryAccess($dictionary)) return false;
        }

        return true;
    }

    /**
     * true if the ACL of the current user grants the Administration ACL action of an admin component editing the dictionary; false if no admin component edits it
     * @param string $dictionary
     * @return bool
     * @throws \Exception
     */
    private static function hasDictionaryAccess(string $dictionary): bool
    {
        $aclActions = AdministrationScopes::getAclActionsForDictionary($dictionary);

        # without an admin component granting the dictionary only an administrator may use it
        if (empty($aclActions)) return false;

        foreach ($aclActions as $aclAction) {
            if (self::hasACLAccess(null, $aclAction)) return true;
        }

        return false;
    }
}
