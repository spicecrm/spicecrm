<?php
/***** SPICE-HEADER-SPACEHOLDER *****/

namespace SpiceCRM\includes\Middleware;

use Psr\Http\Message\ResponseInterface as Response;
use Psr\Http\Message\ServerRequestInterface as Request;
use Psr\Http\Server\RequestHandlerInterface as RequestHandler;
use Slim\Routing\RouteContext;
use SpiceCRM\includes\ErrorHandlers\ValidationException;
use SpiceCRM\includes\Middleware\Validation\ValidatorFactory;
use SpiceCRM\includes\RESTManager;

/**
 * validates the id and module parameters in the path, query and top level body of every route, also of routes without full validation, by their declared type or their name
 */
class IdentifierValidationMiddleware
{
    /**
     * checks the item as single value
     */
    private const SINGLE = 'single';

    /**
     * checks every item of a list value
     */
    private const LIST = 'list';

    /**
     * validates the id and module parameters of the request before the route runs
     * @param Request $request
     * @param RequestHandler $handler
     * @return Response
     * @throws ValidationException when an id is not a guid or a module does not exist
     */
    public function __invoke(Request $request, RequestHandler $handler): Response
    {
        $route = RouteContext::fromRequest($request)->getRoute();
        $routeDefinition = $route ? RESTManager::getInstance()->getRoute($route->getIdentifier(), strtolower($request->getMethod())) : null;
        $declaredParameters = is_array($routeDefinition['parameters'] ?? null) ? $routeDefinition['parameters'] : [];

        $validationErrors = [];
        foreach ($this->collectParameters($request, $route ? $route->getArguments() : [], $routeDefinition['options'] ?? []) as [$name, $value, $isPath]) {
            $check = $this->getCheck($name, $declaredParameters[$name] ?? null, $isPath);
            if (!$check) continue;

            foreach ($this->getValuesToCheck($value, $check['mode']) as $item) {
                if ($check['type'] === ValidationMiddleware::TYPE_GUID && in_array($item, $check['allowed'], true)) continue;
                try {
                    ValidatorFactory::createValidator((string) $name, $item, ['type' => $check['type']])->validate();
                } catch (ValidationException $e) {
                    $validationErrors[$e->getParamName() ?: $name] = $e->getValidationErrors();
                }
            }
        }

        if (!empty($validationErrors)) {
            throw new ValidationException($validationErrors);
        }

        return $handler->handle($request);
    }

    /**
     * collects the path, query and top level body parameters of the request, the body only when the route does not exclude it from validation
     * @param Request $request
     * @param array $pathParameters
     * @param array $routeOptions
     * @return array<int, array{0: string, 1: mixed, 2: bool}> name, value and whether it is a path parameter
     */
    private function collectParameters(Request $request, array $pathParameters, array $routeOptions): array
    {
        $parameters = [];
        foreach ($pathParameters as $name => $value) $parameters[] = [(string) $name, $value, true];
        foreach ($request->getQueryParams() as $name => $value) $parameters[] = [(string) $name, $value, false];

        # record payloads like the generic bean save exclude their body, their keys are field names and no parameters
        $body = $request->getParsedBody();
        if (is_array($body) && ($routeOptions['excludeBodyValidation'] ?? false) !== true) {
            foreach ($body as $name => $value) {
                if (is_string($name)) $parameters[] = [$name, $value, false];
            }
        }

        return $parameters;
    }

    /**
     * determines how a parameter is checked, from its declaration and its name
     * @param string $name
     * @param array|null $definition the declared parameter definition, null when the route does not declare it
     * @param bool $isPath whether it is a path parameter, the only ones whose type is guessed from an id like name
     * @return array{type: string, mode: string, allowed: string[]}|null null when the parameter is not checked
     */
    private function getCheck(string $name, ?array $definition, bool $isPath): ?array
    {
        $declaredType = $definition['type'] ?? null;

        # values that are not guids although their name looks like an id
        if (in_array($name, ['rpId', 'callid', 'agentid', 'message_id', 'test_id', 'ext_id', 'externalId', 'extId', 'placeId', 'calendarId', 'threadId', 'session_id', 'vatid', 'currencyid', 'nameOrId', 'processId', 'characteristicId', 'participant_id', 'textId', 'categoryId', 'category_ids', 'scopeids', 'wbsids'], true)) {
            return null;
        }
        # an id declared as string is deliberately not a guid, e.g. the ids of duplicated reports
        if ($name === 'id' && $declaredType === ValidationMiddleware::TYPE_STRING) {
            return null;
        }
        # any other declared type (enum, bool, numeric, ...) is validated by its own definition
        if ($declaredType !== null && !in_array($declaredType, [ValidationMiddleware::TYPE_GUID, ValidationMiddleware::TYPE_MODULE, ValidationMiddleware::TYPE_STRING, ValidationMiddleware::TYPE_ARRAY, ValidationMiddleware::TYPE_JSON], true)) {
            return null;
        }

        $guid = ['type' => ValidationMiddleware::TYPE_GUID, 'mode' => self::SINGLE, 'allowed' => []];
        $module = ['type' => ValidationMiddleware::TYPE_MODULE, 'mode' => self::SINGLE, 'allowed' => []];

        if (in_array($name, ['beanName', 'parentType', 'parenttype', 'beanModule', 'personmodule', 'bean_module', 'contextBeanModule', 'fromBeanName', 'parent_module', 'module', 'parentmodule', 'modulename', 'parent_type', 'parentbeanModule'], true)) {
            return $module;
        }
        if ($name === 'modules') {
            return ['mode' => self::LIST] + $module;
        }
        if ($name === 'listid') {
            return ['allowed' => ['all', 'owner']] + $guid;
        }
        if ($name === 'assigneduserid') {
            return ['allowed' => ['own']] + $guid;
        }
        if (in_array($name, ['ids', 'beanIds', 'userIds', 'userids', 'objectIds', 'orgunitids', 'employeeIds', 'targetListIds', 'selectedFileIds', 'excludedFileIds', 'mediaFilesIds', 'definitionIds', 'cardsIds', 'poolitem_ids', 'prospectListIds', 'actionIds', 'relatedids'], true)) {
            return ['mode' => self::LIST] + $guid;
        }
        if (in_array($name, ['id', 'beanId', 'parentid', 'userId', 'user_id', 'folder_id', 'role_id', 'actionid', 'messageId', 'templateId'], true)) {
            return $guid;
        }

        if ($declaredType === ValidationMiddleware::TYPE_GUID) return $guid;
        if ($declaredType === ValidationMiddleware::TYPE_MODULE) return $module;

        # an undeclared path placeholder named like an id, e.g. parent_id or campaignTaskId
        if ($isPath && $declaredType === null && preg_match('/^[a-z0-9]*[a-z0-9](Id|_id|id)$/', $name)) {
            return $guid;
        }

        return null;
    }

    /**
     * the non empty string values to check: the value itself, or for a list the items of an array, a JSON array or a comma separated string
     * @param mixed $value
     * @param string $mode
     * @return string[]
     */
    private function getValuesToCheck(mixed $value, string $mode): array
    {
        if ($mode === self::LIST) {
            if (is_string($value)) {
                $decoded = json_decode(html_entity_decode($value), true);
                $value = is_array($decoded) ? $decoded : explode(',', $value);
            }
            $items = is_array($value) ? $value : [];
        } else {
            $items = [$value];
        }

        return array_values(array_filter($items, fn($item) => is_string($item) && $item !== ''));
    }
}
