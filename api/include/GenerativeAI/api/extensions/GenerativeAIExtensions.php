<?php

use SpiceCRM\includes\GenerativeAI\AIRequestLog;
use SpiceCRM\includes\GenerativeAI\api\controllers\AIRequestLogController;
use SpiceCRM\includes\GenerativeAI\api\controllers\GenerativeAIController;
use SpiceCRM\includes\GenerativeAI\GenerativeAIFactory;
use SpiceCRM\includes\Middleware\ValidationMiddleware;
use SpiceCRM\includes\RESTManager;
use SpiceCRM\includes\SpiceSwagger\OpenApiResponse;

/**
 * get a Rest Manager Instance
 */
$RESTManager = RESTManager::getInstance();
$openAPI = new OpenApiResponse();

$settings = [
    'isActive' => GenerativeAIFactory::isActive()
];
/**
 * register the Extension
 */
$RESTManager->registerExtension('generative_ai', '1.0', $settings);


$routes = [
    [
        'method' => 'post',
        'route' => '/common/ai/content/generate',
        'class' => GenerativeAIController::class,
        'function' => 'generateContent',
        'description' => 'generate AI content',
        'options' => ['validate' => true],
        'parameters'  => [
            'input' => [
                'in'          => 'body',
                'type'        => ValidationMiddleware::TYPE_STRING,
                'required'    => true,
                'description' => 'Prompt input',
            ],
            'params' => [
                'in' => 'body',
                'type' => ValidationMiddleware::TYPE_COMPLEX,
                'description' => 'params for the service provider'
            ]
        ],
        'responses' => [
            '200' => [
                'description' => 'OK',
                'content' => [
                    'application/json' => [
                        'schema' => [
                            'type' => ValidationMiddleware::TYPE_OBJECT,
                            'properties' => [
                                'parts' => [
                                    'type' => ValidationMiddleware::TYPE_ARRAY,
                                    'subtype' => ValidationMiddleware::TYPE_OBJECT
                                ]
                            ]
                        ]
                    ]
                ]
            ]
        ]
    ],
    [
        'method' => 'post',
        'route' => '/common/ai/prompt/{id}/submit',
        'class' => GenerativeAIController::class,
        'function' => 'submitPromptWithInputs',
        'description' => 'generate AI content',
        'options' => ['validate' => true],
        'parameters'  => [
            'id' => [
                'in'          => 'path',
                'type'        => ValidationMiddleware::TYPE_GUID,
                'required'    => true,
                'description' => 'The prompt id to be submitted',
            ],
            'inputs' => [
                'in'          => 'body',
                'type'        => ValidationMiddleware::TYPE_ARRAY,
                'required'    => true,
                'description' => 'Inputs to be passed when submitting the prompt',
            ],
            'params' => [
                'in' => 'body',
                'type' => ValidationMiddleware::TYPE_COMPLEX,
                'description' => 'params for the service provider'
            ]
        ],
        'responses' => [
            '200' => [
                'description' => 'OK',
                'content' => [
                    'application/json' => [
                        'schema' => [
                            'type' => ValidationMiddleware::TYPE_OBJECT,
                            'properties' => [
                                'parts' => [
                                    'type' => ValidationMiddleware::TYPE_ARRAY,
                                    'subtype' => ValidationMiddleware::TYPE_OBJECT
                                ]
                            ]
                        ]
                    ]
                ]
            ]
        ]
    ],
    [
        'method' => 'get',
        'route' => '/module/{module}/{beanId}/AIPrompt/{id}',
        'class' => GenerativeAIController::class,
        'function' => 'parsePrompt',
        'description' => 'parse prompt and generate AI content',
        'options' => ['validate' => true],
        'parameters'  => [
            'module' => [
                'in'          => 'path',
                'type'        => ValidationMiddleware::TYPE_MODULE,
                'required'    => true,
                'description' => 'module name',
            ],
            'beanId' => [
                'in' => 'path',
                'type' => ValidationMiddleware::TYPE_GUID,
                'description' => 'id of the bean'
            ],
            'id' => [
                'in' => 'path',
                'type' => ValidationMiddleware::TYPE_GUID,
                'description' => 'id of the prompt'
            ]
        ],
        'responses' => [
            '200' => [
                'description' => 'OK',
                'content' => [
                    'application/json' => [
                        'schema' => [
                            'type' => ValidationMiddleware::TYPE_OBJECT,
                            'properties' => [
                                'parts' => [
                                    'type' => ValidationMiddleware::TYPE_ARRAY,
                                    'subtype' => ValidationMiddleware::TYPE_OBJECT
                                ]
                            ]
                        ]
                    ]
                ]
            ]
        ]
    ],
    [
        'method' => 'get',
        'route' => '/common/ai/agents',
        'class' => GenerativeAIController::class,
        'function' => 'getAgents',
        'description' => 'lists the entry agents (prompts of type agent) of both scopes a record can name, e.g. the import agent of a knowledge book; a custom agent replaces a global one of the same name',
        'options' => ['validate' => true],
        'parameters' => [],
        'responses' => [
            '200' => [
                'description' => 'the agents ordered by their translated name: id is the prompt id a record stores (domain aiagent_id), name the prompt name, label its translated name, description what the agent does',
                'content' => [
                    'application/json' => [
                        'schema' => [
                            'type' => ValidationMiddleware::TYPE_ARRAY,
                            'items' => [
                                'type' => ValidationMiddleware::TYPE_OBJECT,
                                'properties' => [
                                    'id' => ['type' => ValidationMiddleware::TYPE_GUID, 'description' => 'the prompt id of the agent', 'example' => '3f9c1d54-7ab2-4e86-9c31-5d8f2b6a71e0'],
                                    'name' => ['type' => ValidationMiddleware::TYPE_STRING, 'description' => 'the prompt name of the agent', 'example' => 'knowledge_document_import'],
                                    'label' => ['type' => ValidationMiddleware::TYPE_STRING, 'description' => 'the translated name of the agent', 'example' => 'Document import'],
                                    'description' => ['type' => ValidationMiddleware::TYPE_STRING, 'description' => 'what the agent does'],
                                ]
                            ]
                        ]
                    ]
                ]
            ]
        ]
    ],
    [
        'method' => 'get',
        'route' => '/common/ai/metatools',
        'class' => GenerativeAIController::class,
        'function' => 'getMetaTools',
        'description' => 'lists the meta tools available in the system: every class extending AIMetaTool in an aimetatools folder of a module or extension, to be declared on a prompt in sysaipromptmetatools',
        'options' => ['validate' => true],
        'parameters' => [],
        'responses' => [
            '200' => [
                'description' => 'the meta tools ordered by class name: className is the full PHP class name stored in sysaipromptmetatools.class_name, name the tool name the declaring agent calls (null for a meta tool that only adds behaviour), description what it does',
                'content' => [
                    'application/json' => [
                        'schema' => [
                            'type' => ValidationMiddleware::TYPE_ARRAY,
                            'items' => [
                                'type' => ValidationMiddleware::TYPE_OBJECT,
                                'properties' => [
                                    'className' => ['type' => ValidationMiddleware::TYPE_STRING, 'description' => 'full PHP class name', 'example' => 'SpiceCRM\\extensions\\modules\\SystemDeploymentCRs\\aimetatools\\AIConfigurationDefaultsMetaTool'],
                                    'name' => ['type' => ValidationMiddleware::TYPE_STRING, 'description' => 'tool name, null without a tool', 'example' => 'set_configuration_defaults'],
                                    'description' => ['type' => ValidationMiddleware::TYPE_STRING, 'description' => 'what the meta tool does'],
                                ]
                            ]
                        ]
                    ]
                ]
            ]
        ]
    ],
    [
        'method' => 'get',
        'route' => '/common/ai/skills/{name}',
        'class' => GenerativeAIController::class,
        'function' => 'getSkill',
        'description' => 'returns the instructions of an AI skill: the prompt of type skill with the given name from sysaiprompts, or from syscustomaiprompts when no global skill has that name. Follow prompt_text as the skill\'s instructions.',
        'mcpToolName' => 'get_ai_skill',
        'scope' => 'skills',
        'options' => ['validate' => true],
        'parameters' => [
            'name' => [
                'in' => 'path',
                'type' => ValidationMiddleware::TYPE_STRING,
                'required' => true,
                'description' => 'the name of the skill prompt, matched exactly',
                'example' => 'module-specialist'
            ]
        ],
        'responses' => [
            '200' => [
                'description' => 'the skill prompt: id and name of the prompt row, description when to use the skill, prompt_text the skill\'s instructions, scope g for a global (sysaiprompts) or c for a custom (syscustomaiprompts) skill',
                'content' => [
                    'application/json' => [
                        'schema' => [
                            'type' => ValidationMiddleware::TYPE_OBJECT,
                            'properties' => [
                                'id' => ['type' => ValidationMiddleware::TYPE_STRING, 'description' => 'id of the prompt row', 'example' => '3f2a1c9e-6b7d-4e8f-9a0b-1c2d3e4f5a6b'],
                                'name' => ['type' => ValidationMiddleware::TYPE_STRING, 'description' => 'name of the skill', 'example' => 'module-specialist'],
                                'description' => ['type' => ValidationMiddleware::TYPE_STRING, 'description' => 'when to use the skill'],
                                'prompt_text' => ['type' => ValidationMiddleware::TYPE_STRING, 'description' => 'the skill\'s instructions'],
                                'scope' => ['type' => ValidationMiddleware::TYPE_STRING, 'description' => 'g for global, c for custom', 'example' => 'g'],
                            ]
                        ]
                    ]
                ]
            ],
            '404' => [
                'description' => 'no prompt of type skill with this name exists in sysaiprompts or syscustomaiprompts'
            ]
        ]
    ],
    [
        'method' => 'put',
        'route' => '/common/ai/skills/{name}',
        'class' => GenerativeAIController::class,
        'function' => 'saveSkill',
        'description' => 'creates or updates the custom AI skill with the given name: the prompt of type skill in syscustomaiprompts. An existing skill gets the new prompt_text, and the new description when one is given; otherwise the skill is created. Refused when a global skill (sysaiprompts) has the same name. Returns the saved skill as get_ai_skill does.',
        'mcpToolName' => 'save_ai_skill',
        'scope' => 'skills_write',
        'options' => ['validate' => true],
        'parameters' => [
            'name' => [
                'in' => 'path',
                'type' => ValidationMiddleware::TYPE_STRING,
                'required' => true,
                'description' => 'the name of the skill prompt, matched exactly; a new name creates the skill',
                'example' => 'module-specialist'
            ],
            'prompt_text' => [
                'in' => 'body',
                'type' => ValidationMiddleware::TYPE_STRING,
                'required' => true,
                'description' => 'the skill\'s complete instructions in markdown, replacing the stored ones',
                'example' => "# Module Specialist\n\nCreates and edits the UI wiring of a module..."
            ],
            'description' => [
                'in' => 'body',
                'type' => ValidationMiddleware::TYPE_STRING,
                'required' => false,
                'description' => 'when to use the skill; required in practice for a new skill, left unchanged on an update when omitted',
                'example' => 'Create or adjust the SpiceCRM UI metadata of a module. Use whenever the user asks to build or change a module\'s details view, list view or tabs.'
            ]
        ],
        'responses' => [
            '200' => [
                'description' => 'the saved skill: id and name of the syscustomaiprompts row, description when to use the skill, prompt_text the skill\'s instructions, scope c for custom',
                'content' => [
                    'application/json' => [
                        'schema' => [
                            'type' => ValidationMiddleware::TYPE_OBJECT,
                            'properties' => [
                                'id' => ['type' => ValidationMiddleware::TYPE_STRING, 'description' => 'id of the prompt row', 'example' => '3f2a1c9e-6b7d-4e8f-9a0b-1c2d3e4f5a6b'],
                                'name' => ['type' => ValidationMiddleware::TYPE_STRING, 'description' => 'name of the skill', 'example' => 'module-specialist'],
                                'description' => ['type' => ValidationMiddleware::TYPE_STRING, 'description' => 'when to use the skill'],
                                'prompt_text' => ['type' => ValidationMiddleware::TYPE_STRING, 'description' => 'the skill\'s instructions'],
                                'scope' => ['type' => ValidationMiddleware::TYPE_STRING, 'description' => 'c for custom', 'example' => 'c'],
                            ]
                        ]
                    ]
                ]
            ],
            '403' => [
                'description' => 'the user is neither an API user with the skills_write scope nor an administrator'
            ],
            '409' => [
                'description' => 'a global skill (sysaiprompts) has this name, so a custom skill of the same name would never be loaded'
            ]
        ]
    ],
    [
        'method' => 'get',
        'route' => '/admin/ailog',
        'class' => AIRequestLogController::class,
        'function' => 'getEntries',
        'scope' => 'read',
        'dictionaries' => ['sysailog'],
        'description' => 'lists the latest requests to an AI provider from the AI request log, newest first: one entry per request with the agent (the prompt or agent name, or the calling class and method), the user, the handler, the model, the request type, the input, output and cached tokens, the runtime and the status',
        'options' => ['noAuth' => false, 'adminOnly' => true, 'validate' => true, 'aclAction' => 'operationsbasic'],
        'parameters' => [
            'limit' => [
                'in' => 'query',
                'description' => 'the maximum number of entries',
                'type' => ValidationMiddleware::TYPE_NUMERIC,
                'example' => 100,
                'default' => 100
            ],
            'agent' => [
                'in' => 'query',
                'description' => 'only entries whose agent contains this text',
                'type' => ValidationMiddleware::TYPE_STRING,
                'example' => 'crm_assistant'
            ],
            'user_id' => [
                'in' => 'query',
                'description' => 'only entries of this user',
                'type' => ValidationMiddleware::TYPE_GUID,
                'example' => '5d99df5a-96b6-11eb-b689-00fffe0c4f07'
            ],
            'status' => [
                'in' => 'query',
                'description' => 'only entries with this status',
                'type' => ValidationMiddleware::TYPE_ENUM,
                'options' => [AIRequestLog::STATUS_SUCCESS, AIRequestLog::STATUS_ERROR, AIRequestLog::STATUS_STOPPED],
                'example' => AIRequestLog::STATUS_ERROR
            ],
            'date_start' => [
                'in' => 'query',
                'description' => 'only entries from this UTC date and time on',
                'type' => ValidationMiddleware::TYPE_DATETIME,
                'example' => '2026-11-01 00:00:00'
            ],
            'date_end' => [
                'in' => 'query',
                'description' => 'only entries before this UTC date and time, the date of the last loaded entry loads the next page',
                'type' => ValidationMiddleware::TYPE_DATETIME,
                'example' => '2026-11-27 12:00:00'
            ]
        ],
        'responses' => $openAPI->json('the matching entries, newest first')->object(
            $openAPI->property('count', ValidationMiddleware::TYPE_NUMERIC, '100', ['description' => 'the number of entries returned']),
            $openAPI->propertyArrayOfObjects('entries',
                $openAPI->property('id', ValidationMiddleware::TYPE_STRING, '5d99df5a-96b6-11eb-b689-00fffe0c4f07', ['description' => 'the id of the entry']),
                $openAPI->property('date_entered', ValidationMiddleware::TYPE_STRING, '2026-11-27 12:18:13', ['description' => 'when the request was sent, UTC']),
                $openAPI->property('user_id', ValidationMiddleware::TYPE_STRING, '1', ['description' => 'the user who invoked the request']),
                $openAPI->property('user_name', ValidationMiddleware::TYPE_STRING, 'admin', ['description' => 'the user name of that user']),
                $openAPI->property('agent', ValidationMiddleware::TYPE_STRING, 'crm_assistant', ['description' => 'the prompt or agent name, or the calling class and method when no agent was named']),
                $openAPI->property('handler_id', ValidationMiddleware::TYPE_STRING, '00e9f1eb-2317-ad10-942b-68d97ea9e954', ['description' => 'the AI handler record the request went through']),
                $openAPI->property('model', ValidationMiddleware::TYPE_STRING, 'claude-opus-4-8', ['description' => 'the model that answered']),
                $openAPI->property('request_type', ValidationMiddleware::TYPE_STRING, 'tools', ['description' => 'content for a single prompt, tools for a model turn of an agent']),
                $openAPI->property('input_tokens', ValidationMiddleware::TYPE_NUMERIC, '1200', ['description' => 'the input tokens, cached tokens included']),
                $openAPI->property('output_tokens', ValidationMiddleware::TYPE_NUMERIC, '350', ['description' => 'the output tokens, thinking tokens included']),
                $openAPI->property('cache_read_tokens', ValidationMiddleware::TYPE_NUMERIC, '800', ['description' => 'the input tokens read from the provider cache']),
                $openAPI->property('runtime', ValidationMiddleware::TYPE_NUMERIC, '2140', ['description' => 'the runtime of the request in milliseconds']),
                $openAPI->property('status', ValidationMiddleware::TYPE_STRING, 'success', ['description' => 'success, error or stopped']),
                $openAPI->property('error', ValidationMiddleware::TYPE_STRING, '', ['description' => 'the error message of a failed request'])
            )
        )
    ],
    [
        'method' => 'get',
        'route' => '/admin/ailog/summary',
        'class' => AIRequestLogController::class,
        'function' => 'getSummary',
        'scope' => 'read',
        'dictionaries' => ['sysailog'],
        'description' => 'summarizes the AI request log between two dates: the number of calls, failed calls and input, output and cached tokens in total, per UTC day, per agent and per user; the last 30 days when no dates are given',
        'options' => ['noAuth' => false, 'adminOnly' => true, 'validate' => true, 'aclAction' => 'operationsbasic'],
        'parameters' => [
            'date_start' => [
                'in' => 'query',
                'description' => 'the start of the period, UTC, 30 days before the end when not given',
                'type' => ValidationMiddleware::TYPE_DATETIME,
                'example' => '2026-11-01 00:00:00'
            ],
            'date_end' => [
                'in' => 'query',
                'description' => 'the end of the period, UTC, now when not given',
                'type' => ValidationMiddleware::TYPE_DATETIME,
                'example' => '2026-11-27 23:59:59'
            ]
        ],
        'responses' => $openAPI->json('the counters of the period')->object(
            $openAPI->property('date_start', ValidationMiddleware::TYPE_STRING, '2026-11-01 00:00:00', ['description' => 'the start of the period, UTC']),
            $openAPI->property('date_end', ValidationMiddleware::TYPE_STRING, '2026-11-27 23:59:59', ['description' => 'the end of the period, UTC']),
            $openAPI->propertyObject('totals',
                $openAPI->property('calls', ValidationMiddleware::TYPE_NUMERIC, '420', ['description' => 'the number of requests']),
                $openAPI->property('errors', ValidationMiddleware::TYPE_NUMERIC, '3', ['description' => 'the number of failed requests']),
                $openAPI->property('input_tokens', ValidationMiddleware::TYPE_NUMERIC, '512000', ['description' => 'the input tokens']),
                $openAPI->property('output_tokens', ValidationMiddleware::TYPE_NUMERIC, '64000', ['description' => 'the output tokens']),
                $openAPI->property('cache_read_tokens', ValidationMiddleware::TYPE_NUMERIC, '300000', ['description' => 'the input tokens read from the provider cache'])
            ),
            $openAPI->propertyArrayOfObjects('days',
                $openAPI->property('day', ValidationMiddleware::TYPE_STRING, '2026-11-27', ['description' => 'the UTC day, the counters as in totals follow'])
            ),
            $openAPI->propertyArrayOfObjects('agents',
                $openAPI->property('agent', ValidationMiddleware::TYPE_STRING, 'crm_assistant', ['description' => 'the agent, sorted by tokens descending, the counters as in totals follow'])
            ),
            $openAPI->propertyArrayOfObjects('users',
                $openAPI->property('user_id', ValidationMiddleware::TYPE_STRING, '1', ['description' => 'the user who invoked the requests, sorted by tokens descending, the counters as in totals follow']),
                $openAPI->property('user_name', ValidationMiddleware::TYPE_STRING, 'admin', ['description' => 'the user name of that user, empty for requests without a user, e.g. of a scheduler job'])
            )
        )
    ],
];

$RESTManager->registerRoutes($routes, 'generative_ai');