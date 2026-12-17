<?php

namespace SpiceCRM\includes\GenerativeAI\api\controllers;
use Psr\Http\Message\ServerRequestInterface as Request;
use SpiceCRM\includes\GenerativeAI\GenerativeAIFactory;
use SpiceCRM\includes\GenerativeAI\agents\AIMetaToolCatalog;
use SpiceCRM\includes\GenerativeAI\agents\AIPromptRepository;
use SpiceCRM\includes\GenerativeAI\GenerativeAIAgent;
use SpiceCRM\includes\authentication\ApiUserScopes;
use SpiceCRM\includes\authentication\AuthenticationController;
use SpiceCRM\includes\ErrorHandlers\ConflictException;
use SpiceCRM\includes\ErrorHandlers\DatabaseException;
use SpiceCRM\includes\ErrorHandlers\Exception;
use SpiceCRM\includes\ErrorHandlers\ForbiddenException;
use SpiceCRM\includes\ErrorHandlers\NotFoundException;
use SpiceCRM\includes\SpiceBeans\BeanFactory;
use SpiceCRM\includes\SpiceSlim\SpiceResponse as Response;
use SpiceCRM\modules\Administration\AdministrationAccess;
use SpiceCRM\modules\SpiceACL\SpiceACL;

class GenerativeAIController
{
    /**
     * generate AI content based on the prompt input
     * @param Request $request
     * @param Response $response
     * @param array $args
     * @return Response
     * @throws Exception
     */
    public function generateContent(Request $request, Response $response, array $args): Response
    {
        $body = $request->getParsedBody();
        $result = GenerativeAIFactory::getInstance()->generateContent($body['input'], (object) $body['params']);
        return $response->withJson($result);
    }

    /**
     * submit prompt with the passes dynamic inputs
     * @param Request $req
     * @param Response $res
     * @param array $args
     * @return Response
     * @throws \Exception
     */
    public function submitPromptWithInputs(Request $req, Response $res, array $args): Response
    {
        $payload = json_decode($req->getBody());
        $agent = new GenerativeAIAgent($args['id'], 'en_us');
        foreach ($payload->inputs as $input) {
            $agent->appendInput($input);
        }

        $result = $agent->submit();

        return $res->withJson($result);
    }

    /**
     *
     * @param Request $request
     * @param Response $response
     * @param array $args
     * @return Response
     * @throws ForbiddenException|\Exception
     */
    public function parsePrompt(Request $request, Response $response, array $args): Response
    {
        if (!SpiceACL::getInstance()->checkAccess($args['module'], 'view', true))  {
            throw (new ForbiddenException("Forbidden to view in module {$args['module']}."))->setErrorCode('noModuleView');
        }

        $bean = BeanFactory::getBean($args['module'], $args['beanId']);

        if (!$bean->ACLAccess('view')) {
            throw (new ForbiddenException('not allowed to view this record'))->setErrorCode('noModuleView');
        }

        $language = AuthenticationController::getInstance()->getCurrentUser()->getPreference('language');

        $agent = new GenerativeAIAgent($args['id'], $language, $bean);

        return $response->withJson($agent->submit());
    }

    /**
     * lists the meta tools available in the system
     * @param Request $req
     * @param Response $res
     * @param array $args
     * @return Response
     */
    public function getMetaTools(Request $req, Response $res, array $args): Response
    {
        return $res->withJson(AIMetaToolCatalog::getAvailable());
    }

    /**
     * lists the entry agents a record can name, e.g. the import agent of a knowledge book
     * @param Request $req
     * @param Response $res
     * @param array $args
     * @return Response
     */
    public function getAgents(Request $req, Response $res, array $args): Response
    {
        return $res->withJson(AIPromptRepository::getAgents());
    }

    /**
     * returns a global or custom AI prompt of type skill matched by its name
     * @param Request $req
     * @param Response $res
     * @param array $args
     * @return Response
     * @throws NotFoundException
     */
    public function getSkill(Request $req, Response $res, array $args): Response
    {
        return $res->withJson(AIPromptRepository::getSkill($args['name']));
    }

    /**
     * creates or updates a custom AI skill by its name; the user needs the skills_write scope of the generative_ai extension or administration rights
     * @param Request $req
     * @param Response $res
     * @param array $args
     * @return Response
     * @throws ForbiddenException when the user has neither the scope nor administration rights
     * @throws ConflictException when a global skill has this name
     * @throws NotFoundException
     * @throws DatabaseException
     */
    public function saveSkill(Request $req, Response $res, array $args): Response
    {
        $authController = AuthenticationController::getInstance();
        $scopes = ApiUserScopes::getScopesForUser($authController->getImpersonatingUserId() ?? $authController->getCurrentUser()->id);
        if (!ApiUserScopes::routeIsAllowed(['extension' => 'generative_ai', 'scope' => 'skills_write'], $scopes)) {
            AdministrationAccess::checkAdministrator($req);
        }

        $body = $req->getParsedBody();
        return $res->withJson(AIPromptRepository::saveCustomSkill($args['name'], $body['prompt_text'], $body['description'] ?? null));
    }
}
