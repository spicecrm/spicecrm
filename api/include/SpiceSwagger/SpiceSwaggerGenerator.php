<?php
namespace SpiceCRM\includes\SpiceSwagger;

use SpiceCRM\includes\ErrorHandlers\Exception;
use SpiceCRM\includes\SpiceBeans\SpiceModules;
use SpiceCRM\includes\SpiceDictionary\SpiceDictionaryDefinition;
use SpiceCRM\includes\SugarObjects\SpiceConfig;
use SpiceCRM\includes\utils\SpiceUtils;
use Symfony\Component\Yaml\Yaml;

/**
 * Class SpiceSwaggerGenerator
 *
 * Generates a swagger file for the given routes.
 *
 * @package SpiceCRM\includes\SpiceSwagger
 */
class SpiceSwaggerGenerator
{
    private $routes;
    private $allRoutes;
    private $extensions;
    private $allExtensions;
    private $structureArray = [];
    private $selectedRoute;
    private $includeSubroutes;
    /**
     * @var array|null holds the modules
     */
    private array $modules = [];
    /**
     * @var array generated bean schemas
     */
    private array $beanSchemas = [];

    /**
     * SpiceSwaggerGenerator constructor.
     * @param array $allRoutes
     * @param array $allExtensions
     * @param array|null $extensions
     * @param array|null $modules
     * @param string|null $node
     */
    public function __construct(string|null $selectedRoute, bool $includeSubroutes, array $allRoutes, array $allExtensions, ?array $extensions, ?array $modules, string $node = "/") {
        $this->allRoutes     = $allRoutes;
        $this->routes        = $allRoutes;
        $this->extensions    = $allExtensions;
        $this->allExtensions = $allExtensions;
        $this->selectedRoute = $selectedRoute;
        $this->includeSubroutes = $includeSubroutes;
        if($modules) {
            $this->modules = $modules;
        }

        $this->filterRoutes($extensions, $node);

        if ($extensions) {
            $this->filterExtensions($extensions);
        }
    }

    /**
     * Generates all the necessary parts for the swagger file and converts it into the yaml format.
     *
     * @return string
     * @throws Exception
     */
    public function generateSwaggerFile(): string {
        $this->generateStructure();
        $this->generateComponents();
        $this->generateInfo();
        $this->generateTags();
//        $this->generateSchemes();
        $this->generatePaths();
        $this->generateSecuritySchemes();
//        $this->generateDefinitions();
        $this->generateExternalDocs();
        return $this->convertToYaml();
    }

    /**
     * Sets up the main structure of data needed by swagger.
     */
    private function generateStructure(): void {
        $this->structureArray['openapi']  = '3.0.0';
        $this->structureArray['info']     = [];
        $this->structureArray['security'] = [];
//        $this->structureArray['host']     = 'slim4.local'; SpiceConfig::getInstance()->get('site_url'); // todo fix it
//        $this->structureArray['basePath'] = SpiceUtils::determineAppBasePath();
        $this->structureArray['tags']     = [];
//        $this->structureArray['schemes']  = [];
        $this->structureArray['paths']    = [];
//        $this->structureArray['securityDefinitions'] = [];
//        $this->structureArray['definitions']  = [];
        $this->structureArray['externalDocs'] = [];
    }

    private function generateInfo():void {
        $infoArray = [];
        $infoArray['description']    = 'SpiceCRM Swagger Definition';
        $infoArray['version']        = '2025.02.001';
        $infoArray['title']          = 'SpiceCRM';
        $infoArray['termsOfService'] = '';
        $infoArray['contact']        = [
            'email' => 'info@spicecrm.com',
        ];
        /*$infoArray['license']        = [
            'name' => 'AGPL-3.0',
            'url'  => 'https://github.com/spicecrm/spicecrm_be_release_core/blob/master/LICENSE',
        ];*/

        $this->structureArray['info'] = $infoArray;
    }

    /**
     * Generates tags.
     * Tags are extension names.
     */
    private function generateTags(): void {
        $usedExtensions = [];

        // Collect used extensions from the filtered routes
        foreach ($this->routes as $route) {
            if (!empty($route['extension'])) {
                $usedExtensions[$route['extension']] = true;
            }
        }

        // Only add tags for extensions that are actually used
        foreach ($usedExtensions as $extensionName => $used) {
            if (isset($this->extensions[$extensionName])) {
                $tags[] = [
                    'name' => $extensionName,
                    'description' => $extensionName . ' v' . $this->extensions[$extensionName]['version'],
                ];
            }
        }

        // Add 'custom' tag only if there are custom routes
        $hasCustomRoutes = array_reduce($this->routes, function($carry, $route) {
            return $carry || (!empty($route['custom']) && $route['custom'] === true);
        }, false);

        if ($hasCustomRoutes) {
            $tags[] = [
                'name' => 'custom',
                'description' => 'Customer specific routes',
            ];
        }

        $this->structureArray['tags'] = $tags;
    }

    /**
     * Generates schemes.
     */
    private function generateSchemes(): void {
        $this->structureArray['schemes'][] = 'https';
        $this->structureArray['schemes'][] = 'http';
    }

    /**
     * Generates paths.
     */
    private function generatePaths(): void {
        $pathsArray = [];

        foreach ($this->routes as $route) {
                $path = new SpiceSwaggerPath($route, $this->beanSchemas);
                $pathRoute = $route['route'];
                $pathMethod = $route['method'];
                $pathsArray[$pathRoute][$pathMethod] = $path->generatePathArray();
        }

        $this->structureArray['paths'] = $pathsArray;
    }

    /**
     * Generates the security schemes, one per way the rest layer accepts a credential, and requires them
     * globally - any one of them authenticates a request, a route flagged noAuth requires none of them
     *
     * @return void
     */
    private function generateSecuritySchemes(): void {
        $this->structureArray['components']['securitySchemes'] = self::getSecuritySchemes();
        $this->structureArray['security'] = self::getSecurityRequirement();
    }

    /**
     * The ways the rest layer accepts a credential, as OpenAPI security schemes
     *
     * Any document describing routes this installation serves authenticates them the same way, so
     * this is what the generator writes and what anything else generating a document asks for
     * rather than describing the same three schemes again.
     *
     * @return array the securitySchemes section of an OpenAPI document
     */
    public static function getSecuritySchemes(): array {
        return [
            'sessionToken' => [
                'type'        => 'apiKey',
                'in'          => 'header',
                'name'        => 'OAuth-Token',
                'description' => 'The session token of a logged in user, obtained by calling GET /authentication/login once with basicAuth. '
                    . 'Send the header OAuth-Issuer alongside it to name the authenticator the token was issued by, it defaults to SpiceCRM '
                    . '(or to the configured system.defaultAuthenticator, and to LDAP while ldap is enabled); the issuer resolves to an '
                    . 'authenticator registered in the authentication_services table, the shipped ones being SpiceCRM, LDAP, OAuth2, Google, '
                    . 'APIKey, Passkey, SpiceAPI and DeploymentTrustedToken. An externally issued token is sent with OAuth-Refresh-Token and '
                    . 'OAuth-Token-Valid-Until next to it.',
            ],
            'basicAuth' => [
                'type'        => 'http',
                'scheme'      => 'basic',
                'description' => 'The username and password of a user, used to log in and obtain a session token. '
                    . 'A second factor is passed in the header code2fa, together with device-id and remember-device to trust the device. '
                    . 'An admin logs in as another user by sending the credentials of the admin and the query parameter impersonationuser, '
                    . 'as long as system.impersonation_enabled is set.',
            ],
            'apiKey' => [
                'type'        => 'http',
                'scheme'      => 'bearer',
                'description' => 'An api key of a user, sent as "Authorization: Bearer <key>" and authenticated against the active, '
                    . 'not yet expired keys of the api_keys table. The same key is accepted in the OAuth-Token header with OAuth-Issuer: APIKey. '
                    . 'Keys are managed under /authentication/apiKeys, and the scope of the key limits the routes it may call.',
            ],
        ];
    }

    /**
     * The global security requirement: every scheme is its own requirement object, so they read as
     * alternatives and not as a combination
     *
     * @return array the security section of an OpenAPI document
     */
    public static function getSecurityRequirement(): array {
        return [
            ['sessionToken' => []],
            ['basicAuth' => []],
            ['apiKey' => []],
        ];
    }

    /**
     * Generates definitions.
     */
    private function generateDefinitions(): void {

    }

    /**
     * Generates components.
     * @throws \Exception
     */
    private function generateComponents(): void {
        $this->structureArray['components'] = [
            'schemas' => [
                'GenericSchema' => [
                    'type' => 'string',
                    'format' => 'json',
                ]
            ]
        ];

        $this->generateBeanSchemas();
        $this->generateRouteSchemas();
    }

    /**
     * generates the schemas the filtered routes declare in their "schemas" key, resolved like a response schema,
     * so a route references one of them with {"$ref": "#/components/schemas/<name>"} rather than repeating it
     * @return void
     */
    private function generateRouteSchemas(): void
    {
        foreach ($this->routes as $route) {
            foreach ($route['schemas'] ?? [] as $name => $schema) {
                $currentParameter = new SpiceSwaggerParameter($name, $schema, $this->beanSchemas);
                $this->structureArray['components']['schemas'][$name] = $currentParameter->generateSwaggerSchemaParameter()['properties'][$name];
            }
        }
    }

    /**
     * generate module schemas
     * @return void
     * @throws \Exception
     */
    private function generateBeanSchemas(): void
    {
        if($this->modules) {
            foreach ($this->modules as $module) {

                $moduleDetails = SpiceModules::getInstance()->getModuleDetails($module);

                if (!SpiceUtils::isValidModule($module) || !$moduleDetails['bean']) continue;

                $this->beanSchemas[] = $moduleDetails['bean'];

                $properties = (new SpiceDictionaryDefinition($moduleDetails['sysdictionarydefinition_id']))->exportFields();
                $properties = json_decode(json_encode($properties), true);

                uksort($properties, function ($a, $b) {
                    if ($a === 'id') return -1;
                    if ($b === 'id') return 1;
                    return strcmp($a, $b);
                });

                $this->structureArray['components']['schemas'][$moduleDetails['bean']] = [
                    'type' => 'object',
                    'properties' => $properties
                ];
            }
        }
    }

    /**
     * Generates external docs.
     */
    private function generateExternalDocs(): void {
        $this->structureArray['externalDocs']['description'] = 'Find out more about SpiceCRM';
        $this->structureArray['externalDocs']['url']         = 'https://www.spicecrm.com/';
    }

    /**
     * Generates a YAML out of the structure array.
     *
     * @return string
     */
    private function convertToYaml(): string {
        $yaml = Yaml::dump($this->structureArray, 12, 2, Yaml::DUMP_MULTI_LINE_LITERAL_BLOCK);

        //This is used to find the response codes and turn them into strings instead of leaving them as numbers
        $yaml = preg_replace_callback(
            '/^(\s+)(\d{3}):$/m',
            function($matches) {
                return $matches[1] . "'" . $matches[2] . "':";
            },
            $yaml
        );

        # an empty scope list and an empty security requirement are sequences in openapi, while the dumper
        # writes every empty array as a mapping - the keys carrying one are the security schemes plus security itself
        $emptySequenceKeys = array_merge(['security'], array_keys($this->structureArray['components']['securitySchemes'] ?? []));
        $yaml = preg_replace(
            '/^(\s*)(' . implode('|', array_map('preg_quote', $emptySequenceKeys)) . '): \{\s*\}$/m',
            '$1$2: []',
            $yaml
        );

        return $yaml;
    }

    /**
     * Filters the routes.
     * Only the routes belonging to the $extensions will be added to the swagger file output.
     *
     * @param string $node
     * @param array $extensions
     */
    private function filterRoutes(?array $extensions, string $node = "/"): void {
        $routes = [];

        foreach ($this->allRoutes as $route) {
            if ($this->belongsToNode($route, $node) && $this->belongsToExtensions($route, $extensions)) {
                if ($this->includeSubroutes && strpos($route['route'], $this->selectedRoute) === 0) {
                    $routes[] = $route;
                } elseif ($route['route'] === $this->selectedRoute) {
                    $routes[] = $route;
                }
            }
        }

        $this->routes = $routes;
    }

    /**
     * Checks if a given route belongs to the node.
     *
     * @param array $route
     * @param string $node
     * @return bool
     */
    private function belongsToNode(array $route, string $node): bool {
        if (strpos($route['route'], $node) === 0) {
            return true;
        }

        return false;
    }

    /**
     * Checks if a given route belongs to any of the given extensions.
     *
     * @param array $route
     * @param array $extensions
     * @return bool
     */
    private function belongsToExtensions(array $route, ?array $extensions): bool {
        // Empty extension array means that there is no extension filtering
        if (empty($extensions)) {
            return true;
        }

        foreach ($extensions as $extensionName) {
            if ($route['extension'] == $extensionName) {
                return true;
            }
        }

        return false;
    }

    /**
     * Checks if an extension with the given name exists.
     *
     * @param $searchedExtension
     * @return bool
     */
    private function extensionExists($searchedExtension): bool {
        foreach ($this->extensions as $extensionName => $extension) {
            if ($extensionName == $searchedExtension) {
                return true;
            }
        }

        return false;
    }

    /**
     * Filters the extensions
     *
     * @param array $extensions
     */
    private function filterExtensions(array $extensions): void {
        $this->extensions = [];
        foreach ($extensions as $extensionName) {
            if ($extensionName == '' || !isset($this->allExtensions[$extensionName])) {
                continue;
            }
            $this->extensions[$extensionName] = $this->allExtensions[$extensionName];
        }
    }
}