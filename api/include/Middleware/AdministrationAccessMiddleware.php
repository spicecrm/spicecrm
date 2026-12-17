<?php
/***** SPICE-HEADER-SPACEHOLDER *****/

namespace SpiceCRM\includes\Middleware;

use Psr\Http\Message\ResponseInterface;
use Psr\Http\Message\ServerRequestInterface as Request;
use Psr\Http\Server\RequestHandlerInterface as RequestHandler;
use Slim\Routing\RouteContext;
use SpiceCRM\includes\ErrorHandlers\ForbiddenException;
use SpiceCRM\modules\Administration\AdministrationAccess;
use SpiceCRM\modules\Administration\AdministrationScopes;

/**
 * guards a call of an administration route (declaring its dictionaries, or admin only): for an api user the administration scopes must cover the dictionaries taken from the route arguments (e.g. {table}); the administration rights - an administrator, or a user with the Administration ACL action of every dictionary - are passed on as request attribute, read by AdministrationAccess::isAdministrator($request), and an admin only route is refused without them
 */
readonly class AdministrationAccessMiddleware
{
    /**
     * @param array $route the route definition
     * @param bool $isRequired true for an admin only route, refused without administration rights
     * @param string[]|null $apiUserScopes the scopes of an api user, null when the caller is no api user
     */
    public function __construct(private array $route, private bool $isRequired, private ?array $apiUserScopes = null)
    {
    }

    /**
     * checks the scopes of an api user and the administration rights, then passes the rights on to the route as request attribute
     * @param Request $request
     * @param RequestHandler $handler
     * @return ResponseInterface
     * @throws ForbiddenException|\Exception
     */
    public function __invoke(Request $request, RequestHandler $handler): ResponseInterface
    {
        # a dictionary placeholder is resolved from the path arguments, or else from the query parameters (e.g. ?table=)
        $arguments = array_merge($request->getQueryParams(), RouteContext::fromRequest($request)->getRoute()?->getArguments() ?? []);

        if (!$this->isCoveredByScopes($arguments)) {
            throw new ForbiddenException('The administration scopes of the api key do not cover this route.');
        }

        $isGranted = AdministrationAccess::hasRouteAccess($this->route, $arguments);
        if ($this->isRequired && !$isGranted) {
            throw (new ForbiddenException('No administration privileges.'))->setErrorCode('notAdmin');
        }

        return $handler->handle($request->withAttribute(AdministrationAccess::REQUEST_ATTRIBUTE, $isGranted));
    }

    /**
     * true if the call is not restricted by api user scopes or the scopes cover the dictionaries taken from the route arguments; routes with fixed dictionaries were already checked when they were registered
     * @param array $arguments
     * @return bool
     * @throws \Exception
     */
    private function isCoveredByScopes(array $arguments): bool
    {
        if ($this->apiUserScopes === null || !AdministrationScopes::hasDictionaryPlaceholders($this->route)) {
            return true;
        }

        return AdministrationScopes::routeIsAllowed($this->route, $this->apiUserScopes, $arguments);
    }
}
