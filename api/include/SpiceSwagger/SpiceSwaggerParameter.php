<?php
namespace SpiceCRM\includes\SpiceSwagger;

use Exception;
use SpiceCRM\includes\Middleware\ValidationMiddleware;
use SpiceCRM\includes\SpiceBeans\BeanFactory;
use SpiceCRM\includes\SpiceDictionary\SpiceDictionaryDomainLoader;

class SpiceSwaggerParameter
{
    private $swaggerParameter = [];
    private $parameterName;
    private $parameterArray   = [];

    const TYPE_ARRAY   = 'array';
    const TYPE_BOOLEAN = 'boolean';
    const TYPE_INTEGER = 'integer';
    const TYPE_NUMBER  = 'number';
    const TYPE_OBJECT  = 'object';
    const TYPE_STRING  = 'string';
    /**
     * @var array generated bean schemas
     */
    private array $beanSchemas;

    public function __construct(string $parameterName, array $parameterArray, array $beanSchemas = []) {
        $this->parameterName  = $parameterName;
        $this->parameterArray = $parameterArray;
        $this->beanSchemas = $beanSchemas;
    }

    public function generateSwaggerParameter() {
        try {
            $this->generateIn();
            $this->swaggerParameter['name'] = $this->parameterName;
            $this->swaggerParameter['required'] = $this->parameterArray['required'] ?? false;

            if ($this->swaggerParameter['in'] === 'path') {
                $this->swaggerParameter['required'] = true;
            }

            $this->swaggerParameter['description'] = $this->parameterArray['description'] ?? "";
            $this->generateSchema();
        }catch(Exception $e){
            error_log('Error generating path for route: '. json_encode($this->parameterArray));
            error_log('Exception: '. $e->getMessage());
        }

        return $this->swaggerParameter;
    }

    private function generateIn() {
        switch ($this->parameterArray['in']) {
            case 'path':
                $this->swaggerParameter['in'] = 'path';
                break;
            case 'query':
                $this->swaggerParameter['in'] = 'query';
                break;
            case 'body':
                break;
        }
    }

    public function generateSwaggerSchemaParameter() {
        try {
            $schemaParameter = [
                'type' => 'object',
                'properties' => [],
                'required' => []
            ];

            if (!empty($this->parameterArray['description'])) {
                $schemaParameter['description'] = $this->parameterArray['description'];
            }

            $propertySchema = $this->resolveType($this->parameterArray['type'], $this->parameterArray['subtype'] ?? null);

            # the description belongs to the property itself, otherwise it is lost on the way into the schema
            if (!empty($this->parameterArray['description']) && is_array($propertySchema) && !isset($propertySchema['$ref'])) {
                $propertySchema['description'] = $this->parameterArray['description'];
            }

            $schemaParameter['properties'][$this->parameterName] = $propertySchema;

            if ($this->parameterArray['required'] ?? false) {
                $schemaParameter['required'][] = $this->parameterName;
            }

            if (empty($schemaParameter['required'])) {
                unset($schemaParameter['required']);
            }

            return $schemaParameter;
        }catch(Exception $e){
            error_log('Error generating schema parameter for: '. json_encode($this->parameterArray));
            error_log('Exception: '. $e->getMessage());
            return null;
        }

    }

    private function generateSchema() {
        if (!empty($this->parameterArray['subtype'])) { // arrays
            $this->swaggerParameter['schema'] = $this->resolveType($this->parameterArray['type'], $this->parameterArray['subtype']);
        } else { // other types
            $this->swaggerParameter['schema'] = $this->resolveType($this->parameterArray['type']);
        }


        $this->swaggerParameter['schema']['example'] = $this->parameterArray['example'];
    }

    private function resolveType(string|null $type, /*?string*/ $subtype = null): ?array {
        # a schema pointing at a component is taken as it is, there is nothing left to resolve
        if (!empty($this->parameterArray['$ref'])) {
            return ['$ref' => $this->parameterArray['$ref']];
        }

        switch ($type) {
            case 'alphanumeric':
            case 'module':
            case 'extension':
            case 'string':
                return [
                    'type' => self::TYPE_STRING,
                ];
            case 'enum':
                return [
                    'type' => self::TYPE_STRING,
                    'enum' => $this->generateEnumOptions(),
                ];
            case 'guid':
                return [
                    'type'   => self::TYPE_STRING,
                    'format' => 'guid',
                ];
            case 'date':
                return [
                    'type'   => self::TYPE_STRING,
                    'format' => 'date',
                ];
            case 'datetime':
                return [
                    'type'   => self::TYPE_STRING,
                    'format' => 'date-time',
                ];
            case 'bool':
                return [
                    'type'   => self::TYPE_BOOLEAN,
                ];
            case 'numeric':
                return [
                    'type'   => self::TYPE_NUMBER,
                ];
            case 'email':
                return [
                    'type'   => self::TYPE_STRING,
                    'format' => 'email',
                ];
            case 'json':
                return [
                    'type'   => self::TYPE_STRING,
                    'format' => 'json',
                ];
            case 'base64':
                return [
                    'type'   => self::TYPE_STRING,
                    'format' => 'byte',
                ];
            case 'array':
                if (!empty($this->parameterArray['items'])) {
                    $currentParameter = new SpiceSwaggerParameter('subitem', $this->parameterArray['items'], $this->beanSchemas);
                    $items = $currentParameter->generateSwaggerSchemaParameter()['properties']['subitem'];
                    return [
                        'type'  => self::TYPE_ARRAY,
                        'items' => $items,
                    ];
                } else if (is_string($subtype)) {
                    return [
                        'type'  => self::TYPE_ARRAY,
                        'items' => $this->resolveType($subtype),
                    ];
                } elseif (is_array($subtype) && isset($subtype['type'])) {
                    return [
                        'type'  => self::TYPE_ARRAY,
                        'items' => $this->resolveType($subtype['type']),
                    ];
                } else {
                    return [
                        'type'  => self::TYPE_ARRAY,
                        'items' => ['type' => 'string'], // default to string if no subtype
                    ];
                }
            case ValidationMiddleware::TYPE_OBJECT:
                $schema = ['type' => self::TYPE_OBJECT];
                $properties = [];

                # every property is resolved by its own instance, so a nested array or object is read off that
                # property and not off the object holding it - reading it off the holder recursed endlessly
                foreach ($this->parameterArray['properties'] ?? [] as $propName => $property) {
                    $currentParameter = new SpiceSwaggerParameter($propName, $property, $this->beanSchemas);
                    $properties[$propName] = $currentParameter->generateSwaggerSchemaParameter()['properties'][$propName];
                }

                if (!empty($properties)) {
                    $schema['properties'] = $properties;
                }

                if (isset($this->parameterArray['additionalProperties'])) {
                    $schema['additionalProperties'] = self::resolveAdditionalProperties($this->parameterArray['additionalProperties'], $this->beanSchemas);
                }

                return $schema;
            case ValidationMiddleware::TYPE_ONE_OF:
                $oneOf = [];

                foreach ($this->parameterArray['oneOfSchemas'] ?? [] as $oneOfSchema) {
                    $currentParameter = new SpiceSwaggerParameter('schema', $oneOfSchema, $this->beanSchemas);
                    $oneOf[] = $currentParameter->generateSwaggerSchemaParameter()['properties']['schema'];
                }

                return ['oneOf' => $oneOf];
            case ValidationMiddleware::TYPE_COMPLEX:
                if (isset($this->parameterArray['schema'])) {
                    return $this->parameterArray['schema'];
                } else {
                    return [
                        'type' => self::TYPE_OBJECT,
                        'additionalProperties' => true,
                        'description' => 'A complex object structure'
                    ];
                }

            case ValidationMiddleware::TYPE_BEAN_SCHEMA:

                if (count($this->beanSchemas) == 1) {
                    return ['$ref' => "#/components/schemas/{$this->beanSchemas[0]}"];
                } else {

                    $schemaRefs = [];

                    foreach ($this->beanSchemas as $beanSchema) {
                        $schemaRefs['- $ref'] = "#/components/schemas/$beanSchema";
                    }

                    return ['oneOf' => $schemaRefs];
                }
            case ValidationMiddleware::TYPE_LINK:

                return [
                    'type' => self::TYPE_OBJECT,
                    'properties' => [
                        'beans' => [
                            'type' => self::TYPE_STRING,
                            'format' => "dictionary::$subtype"
                        ],
                        'beans_relations_to_delete' => [
                            'type' => self::TYPE_STRING,
                            'format' => "dictionary::$subtype"
                        ],
                    ]
                ];
            case ValidationMiddleware::TYPE_FILE:
                return [
                    'type' => self::TYPE_OBJECT,
                    'properties' => [
                        'file' => [
                            'type' => self::TYPE_STRING,
                            'format' => 'base64',
                            'description' => 'the file content base64 encoded',
                        ],
                        'filemimetype' => [
                            'type'        => self::TYPE_STRING,
                            'description' => 'the file Mime Type',
                        ],
                        'filename' => [
                            'type'        => self::TYPE_STRING,
                            'description' => 'the file Name',
                        ],
                        'category_ids' => [
                            'type' => self::TYPE_STRING,
                            'description' => 'ids of categories joined with ,',
                        ],
                        'folder_id' => [
                            'type'        => self::TYPE_STRING,
                            'description' => 'the folder ID in which the file is stored',
                        ],
                        'display_name' =>[
                            'type'        => self::TYPE_STRING,
                            'description' => 'optional file name to display',
                        ]
                    ]
                ];
            default:
                return null;
        }
    }

    /**
     * resolves the schema the entries of an object with dynamic keys share, e.g. one entry per module, so the
     * entries are described without naming a key that is not fix
     * @param array|bool $additionalProperties true for entries of any shape
     * @param array $beanSchemas
     * @return array|bool
     */
    public static function resolveAdditionalProperties(array|bool $additionalProperties, array $beanSchemas = []): array|bool {
        if (!is_array($additionalProperties)) {
            return $additionalProperties;
        }

        $currentParameter = new SpiceSwaggerParameter('entry', $additionalProperties, $beanSchemas);

        return $currentParameter->generateSwaggerSchemaParameter()['properties']['entry'];
    }

    private function generateEnumOptions() {
        if ($this->parameterArray['type'] == 'enum' && isset($this->parameterArray['options'])) {
            if (is_array($this->parameterArray['options'])) {
                return $this->parameterArray['options'];
            } elseif (is_string($this->parameterArray['options'])) {
                $domainLoader = new SpiceDictionaryDomainLoader();
                return $domainLoader->loadValidationValuesForDomain($this->parameterArray['options']);
            }
        }
    }
}