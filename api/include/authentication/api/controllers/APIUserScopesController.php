<?php
/***** SPICE-HEADER-SPACEHOLDER *****/

namespace SpiceCRM\includes\authentication\api\controllers;

use Psr\Http\Message\ServerRequestInterface as Request;
use SpiceCRM\includes\ErrorHandlers\BadRequestException;
use SpiceCRM\includes\ErrorHandlers\DatabaseException;
use SpiceCRM\includes\ErrorHandlers\ForbiddenException;
use SpiceCRM\includes\SpiceBeans\BeanFactory;
use SpiceCRM\includes\SpiceBeans\SpiceBean;
use SpiceCRM\includes\SpiceDictionary\database\DBManagerFactory;
use SpiceCRM\includes\SpiceSlim\SpiceResponse as Response;
use SpiceCRM\includes\utils\SpiceUtils;
use SpiceCRM\modules\Administration\AdministrationScopes;
use SpiceCRM\modules\SpiceACL\SpiceACL;

class APIUserScopesController
{
    /**
     * lists the scopes granted to a user
     * @param Request $request
     * @param Response $response
     * @param array $args
     * @return Response
     * @throws DatabaseException|ForbiddenException
     */
    public function getUserScopes(Request $request, Response $response, array $args): Response
    {
        if (!SpiceACL::getInstance()->checkAccess('Users', 'view')) {
            throw (new ForbiddenException('Forbidden to view in module Users.'))->setErrorCode('noModuleView');
        }

        $user = BeanFactory::getBean('Users', $args['user_id']); /** @var SpiceBean $user */
        if (!$user->ACLAccess('view')) {
            throw (new ForbiddenException('not allowed to view this user'))->setErrorCode('noModuleView');
        }

        $db = DBManagerFactory::getInstance();
        $userId = $db->quote($args['user_id']);

        $scopes = $db->fetchAll("SELECT id, user_scope FROM api_user_scopes WHERE user_id = '$userId'") ?: [];

        return $response->withJson($scopes);
    }

    /**
     * grants one or more new scopes to a user in a single call
     * @param Request $request
     * @param Response $response
     * @param array $args
     * @return Response
     * @throws BadRequestException|DatabaseException|ForbiddenException
     */
    public function addScope(Request $request, Response $response, array $args): Response
    {
        if (!SpiceACL::getInstance()->checkAccess('Users', 'edit')) {
            throw (new ForbiddenException('Forbidden to edit in module Users.'))->setErrorCode('noModuleEdit');
        }

        $user = BeanFactory::getBean('Users', $args['user_id']); /** @var SpiceBean $user */
        if (!$user->ACLAccess('edit')) {
            throw (new ForbiddenException('not allowed to edit this user'))->setErrorCode('noModuleEdit');
        }

        $payload = $request->getParsedBody();
        $userScopes = $payload['user_scopes'] ?? [];

        if (!is_array($userScopes) || empty($userScopes)) {
            throw new BadRequestException('user_scopes must be a non empty array of scope strings');
        }

        $db = DBManagerFactory::getInstance();
        $userId = $db->quote($args['user_id']);
        $created = [];

        foreach ($userScopes as $userScope) {
            $userScope = $this->validateScope((string)$userScope);

            $id = SpiceUtils::createGuid();
            $quotedScope = $db->quote($userScope);

            $db->query("INSERT INTO api_user_scopes (id, user_id, user_scope) VALUES ('$id', '$userId', '$quotedScope')");

            $created[] = ['id' => $id, 'user_id' => $args['user_id'], 'user_scope' => $userScope];
        }

        return $response->withJson($created);
    }

    /**
     * revokes one or more granted scopes from a user in a single call
     * @param Request $request
     * @param Response $response
     * @param array $args
     * @return Response
     * @throws BadRequestException|DatabaseException|ForbiddenException
     */
    public function deleteScopes(Request $request, Response $response, array $args): Response
    {
        if (!SpiceACL::getInstance()->checkAccess('Users', 'edit')) {
            throw (new ForbiddenException('Forbidden to edit in module Users.'))->setErrorCode('noModuleEdit');
        }

        $user = BeanFactory::getBean('Users', $args['user_id']); /** @var SpiceBean $user */
        if (!$user->ACLAccess('edit')) {
            throw (new ForbiddenException('not allowed to edit this user'))->setErrorCode('noModuleEdit');
        }

        $ids = json_decode($request->getQueryParams()['ids'] ?? '', true);
        if (!is_array($ids) || empty($ids)) {
            throw new BadRequestException('ids must be a non empty JSON-encoded array of scope row ids');
        }

        $db = DBManagerFactory::getInstance();
        $userId = $db->quote($args['user_id']);
        $quotedIds = implode(',', array_map(fn($id) => "'" . $db->quote($id) . "'", $ids));

        $db->query("DELETE FROM api_user_scopes WHERE user_id = '$userId' AND id IN ($quotedIds)");

        return $response->withStatus(204);
    }

    /**
     * lists the ACL actions of the module Administration with their admin components, for picking administration scopes
     * @param Request $request
     * @param Response $response
     * @param array $args
     * @return Response
     * @throws \Exception
     */
    public function getAdministrationScopes(Request $request, Response $response, array $args): Response
    {
        return $response->withJson(AdministrationScopes::getScopes());
    }

    /**
     * validates a scope and returns it trimmed, an administration scope also normalized (lowercase, spaces replaced by underscores)
     * @param string $userScope
     * @return string
     * @throws BadRequestException
     */
    private function validateScope(string $userScope): string
    {
        $userScope = trim($userScope);

        if (AdministrationScopes::isAdministrationScope($userScope)) {
            $parts = AdministrationScopes::parse($userScope);
            if ($parts === null) {
                throw new BadRequestException('an administration scope must be in the form "Administration:*", "Administration:<aclaction>:*", "Administration:<aclaction>:<adminaction>:*" or "Administration:<aclaction>:<adminaction>.<read|edit|delete>"');
            }

            return AdministrationScopes::normalizeScope($userScope);
        }

        if ($userScope === '' || !str_contains($userScope, '.')) {
            throw new BadRequestException('each user_scope must be in the form "extension.property", "extension.*" or an administration scope "Administration:..."');
        }

        return $userScope;
    }
}
