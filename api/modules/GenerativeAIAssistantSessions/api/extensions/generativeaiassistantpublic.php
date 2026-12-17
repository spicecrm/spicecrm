<?php
/***** SPICE-HEADER-SPACEHOLDER *****/

use SpiceCRM\modules\GenerativeAIAssistantSessions\api\controllers\GenerativeAIAssistantPublicController;
use SpiceCRM\modules\GenerativeAIAssistantSessions\GenerativeAIPublicAssistant;
use SpiceCRM\includes\Middleware\ValidationMiddleware;
use SpiceCRM\includes\RESTManager;
use SpiceCRM\includes\SpiceSwagger\OpenApiResponse;

$RESTManager = RESTManager::getInstance();
$openAPI = new OpenApiResponse();

# without a public user neither the extension nor its routes exist
if (!GenerativeAIPublicAssistant::hasPublicUser()) return;

$isPublicAssistantActive = GenerativeAIPublicAssistant::isActive();

# anonymous visitors read this extension from the login sysinfo to decide whether they are offered a public assistant; publicComponents lets them load the chat and the icon a public route component renders dynamically, publicLibraries the libraries the answers need, e.g. mermaid for diagrams
$RESTManager->registerExtension('generative_ai_public', '1.0', [
    'isActive' => $isPublicAssistantActive,
    'prompts' => $isPublicAssistantActive ? GenerativeAIPublicAssistant::getAllowedPrompts() : [],
    'publicComponents' => $isPublicAssistantActive ? ['GenerativeAIAssistantPublicChat', 'GenerativeAIAssistantIcon'] : [],
    'publicLibraries' => $isPublicAssistantActive ? ['mermaid'] : [],
]);

$visitorTokenParameter = [
    'in' => 'body',
    'type' => ValidationMiddleware::TYPE_STRING,
    'required' => true,
    'description' => 'the visitor token returned by the visitor verification',
    'example' => 'eyJ2aXNpdG9yIjoiLi4uIn0.5f2c...',
];

$routes = [
    [
        'method' => 'get',
        'route' => '/common/ai/assistant/public/challenge',
        'class' => GenerativeAIAssistantPublicController::class,
        'function' => 'getChallenge',
        'description' => 'returns a proof of work challenge for the visitor verification of the public assistant: find a nonce so that SHA-256(salt + nonce) starts with difficulty zero bits and send it to the visitor verification before the challenge expires',
        'options' => ['noAuth' => true, 'validate' => true],
        'responses' => [
            '200' => [
                'description' => 'the signed challenge',
                'content' => ['application/json' => ['schema' => [
                    'type' => ValidationMiddleware::TYPE_OBJECT,
                    'properties' => [
                        'salt' => ['type' => ValidationMiddleware::TYPE_STRING, 'description' => 'random hex string the nonce is appended to', 'example' => '9b1f0c2d3e4a5b6c7d8e9f0a1b2c3d4e'],
                        'difficulty' => ['type' => ValidationMiddleware::TYPE_NUMERIC, 'description' => 'the number of leading zero bits the hash must have', 'example' => 16],
                        'expires' => ['type' => ValidationMiddleware::TYPE_NUMERIC, 'description' => 'unix time the challenge expires at', 'example' => 1794318000],
                        'signature' => ['type' => ValidationMiddleware::TYPE_STRING, 'description' => 'the signature of the challenge, sent back unchanged', 'example' => '4c1d...'],
                    ],
                ]]],
            ],
            '403' => ['description' => 'the public assistant is not configured'],
            '429' => ['description' => 'the network of the visitor (IPv4 address or IPv6 /64) is blocked after too many invalid requests, or requested too many challenges this hour; Retry-After gives the seconds to wait'],
        ],
    ],
    [
        'method' => 'post',
        'route' => '/common/ai/assistant/public/visitor',
        'class' => GenerativeAIAssistantPublicController::class,
        'function' => 'verifyVisitor',
        'description' => 'verifies a solved proof of work challenge and returns a visitor token; a challenge can be used once',
        'options' => ['noAuth' => true, 'validate' => true],
        'parameters' => [
            'challenge' => [
                'in' => 'body',
                'type' => ValidationMiddleware::TYPE_COMPLEX,
                'required' => true,
                'description' => 'the challenge as returned by the challenge route',
                'example' => '{"salt": "9b1f...", "difficulty": 16, "expires": 1794318000, "signature": "4c1d..."}',
            ],
            'nonce' => [
                'in' => 'body',
                'type' => ValidationMiddleware::TYPE_STRING,
                'required' => true,
                'description' => 'the nonce that solves the challenge, at most 32 characters',
                'example' => '48213',
            ],
        ],
        'responses' => [
            '200' => [
                'description' => 'the visitor token, sent with every message of the visitor until it expires',
                'content' => ['application/json' => ['schema' => [
                    'type' => ValidationMiddleware::TYPE_OBJECT,
                    'properties' => [
                        'token' => ['type' => ValidationMiddleware::TYPE_STRING, 'description' => 'the signed visitor token', 'example' => 'eyJ2aXNpdG9yIjoiLi4uIn0.5f2c...'],
                        'expires' => ['type' => ValidationMiddleware::TYPE_NUMERIC, 'description' => 'unix time the token and the sessions of the visitor expire at', 'example' => 1794361200],
                    ],
                ]]],
            ],
            '403' => ['description' => 'the public assistant is not configured, or the challenge is invalid, expired, used or not solved'],
            '429' => ['description' => 'the network of the visitor (IPv4 address or IPv6 /64) is blocked after too many invalid requests, or sent too many verifications this hour; Retry-After gives the seconds to wait'],
        ],
    ],
    [
        'method' => 'post',
        'route' => '/common/ai/assistant/public/session',
        'class' => GenerativeAIAssistantPublicController::class,
        'function' => 'loadPublic',
        'description' => 'returns the latest session of an anonymous visitor with a public assistant and its conversation, e.g. to show it again after the page was reloaded; a visitor has one conversation per assistant. A POST, so the visitor token is not part of the address',
        'options' => ['noAuth' => true, 'validate' => true],
        'parameters' => [
            'promptName' => [
                'in' => 'body',
                'type' => ValidationMiddleware::TYPE_STRING,
                'required' => true,
                'description' => 'name of a public entry agent prompt',
                'example' => 'HelpAssistant',
            ],
            'visitorToken' => $visitorTokenParameter,
        ],
        'responses' => [
            '200' => ['description' => 'sessionId: the id of the latest session of the visitor with the assistant, to continue it with the analyze route, null when the visitor has none or it expired; messages: its chat messages in order, each with its id, role (user or assistant), text, time and the steps, questions and links the agents gave'],
            '400' => ['description' => 'the prompt is no agent'],
            '403' => ['description' => 'the public assistant is not configured, the request comes from another website (errorCode originNotAllowed), the assistant is not public or the visitor token is invalid or expired (errorCode invalidVisitorToken)'],
            '404' => ['description' => 'the prompt does not exist'],
            '429' => ['description' => 'the network of the visitor is blocked after too many invalid requests, Retry-After gives the seconds to wait'],
        ],
    ],
    [
        'method' => 'post',
        'route' => '/common/ai/assistant/public/sessions/{id}/analyze',
        'class' => GenerativeAIAssistantPublicController::class,
        'function' => 'analyzePublic',
        'description' => 'sends a message of an anonymous visitor to a public agent (public_ai_assistant.allowed_prompts). The agents run as the public user (public_ai_assistant.user_name), so its ACL and the tool scopes of the agents decide what they can read, in read only mode: every database change, full text indexing, socket event, webhook and email of the request is discarded; the session is kept in the cache for the visitor only. Limited per visitor and IP address per hour.',
        'options' => ['noAuth' => true, 'validate' => true],
        'parameters' => [
            'id' => [
                'in' => 'path',
                'type' => ValidationMiddleware::TYPE_GUID,
                'required' => true,
                'description' => 'client generated id of the session of the visitor',
                'example' => '3f9c1d54-7ab2-4e86-9c31-5d8f2b6a71e0',
            ],
            'promptName' => [
                'in' => 'body',
                'type' => ValidationMiddleware::TYPE_STRING,
                'required' => true,
                'description' => 'name of a public entry agent prompt',
                'example' => 'HelpAssistant',
            ],
            'visitorToken' => $visitorTokenParameter,
            'messageId' => [
                'in' => 'body',
                'type' => ValidationMiddleware::TYPE_GUID,
                'required' => true,
                'description' => 'client generated id of the assistant chat message this response belongs to',
                'example' => 'b2d5e8f1-4c7a-4e3b-9d6f-1a2b3c4d5e6f',
            ],
            'message' => [
                'in' => 'body',
                'type' => ValidationMiddleware::TYPE_STRING,
                'required' => true,
                'description' => 'the question or answer of the visitor',
                'example' => 'How do I create a workflow?',
            ],
            'language' => [
                'in' => 'body',
                'type' => ValidationMiddleware::TYPE_STRING,
                'required' => false,
                'description' => 'the language the visitor chose on the docs page, else the language of the browser (navigator.language); a new session starts in it until the agent sets the language of the first message; a value that is no language code is ignored and the language of the public user applies',
                'example' => 'de-DE',
            ],
            'stream' => [
                'in' => 'body',
                'type' => ValidationMiddleware::TYPE_BOOL,
                'required' => false,
                'description' => 'true to receive the steps live as newline delimited JSON, see the analyze route of the assistant sessions',
                'example' => true,
            ],
        ],
        'responses' => [
            '200' => ['description' => 'the answer or question of the agent, the same response as the analyze route of the assistant sessions; with stream true newline delimited JSON with the steps and this response as the final result line'],
            '400' => ['description' => 'the message is empty or longer than 2000 characters, the prompt is no agent or the session belongs to another assistant'],
            '403' => ['description' => 'the assistant is not public, the visitor token is invalid or expired (errorCode invalidVisitorToken), or the public user is not configured correctly: missing or inactive (errorCode publicUserInvalid), an administrator (errorCode publicUserIsAdmin), without list or view access to an allowed module (errorCode publicUserNoReadAccess) or allowed to create, edit, delete, import or mass update records of one (errorCode publicUserNotReadOnly); the modules are written to the log'],
            '429' => ['description' => 'the network of the visitor is blocked after too many invalid requests, or the visitor, its network (IPv4 address or IPv6 /64) or all visitors reached the hourly limit of messages or tokens, Retry-After gives the seconds until the next window; when a limit of all visitors is reached the public user is alerted by email'],
            '500' => ['description' => 'the agent run failed, the message is general and hides the cause (e.g. a provider error), which is written to the log'],
        ],
    ],
    [
        'method' => 'post',
        'route' => '/common/ai/assistant/public/stop',
        'class' => GenerativeAIAssistantPublicController::class,
        'function' => 'stopPublic',
        'description' => 'stops the agents working on a message of an anonymous visitor; the conversation of the visitor records the message with a stopped note',
        'options' => ['noAuth' => true, 'validate' => true],
        'parameters' => [
            'sessionId' => [
                'in' => 'body',
                'type' => ValidationMiddleware::TYPE_GUID,
                'required' => true,
                'description' => 'id of the session of the visitor',
                'example' => '3f9c1d54-7ab2-4e86-9c31-5d8f2b6a71e0',
            ],
            'visitorToken' => $visitorTokenParameter,
            'messageId' => [
                'in' => 'body',
                'type' => ValidationMiddleware::TYPE_GUID,
                'required' => true,
                'description' => 'id of the pending assistant message of the stopped turn',
                'example' => 'b2d5e8f1-4c7a-4e3b-9d6f-1a2b3c4d5e6f',
            ],
            'message' => [
                'in' => 'body',
                'type' => ValidationMiddleware::TYPE_STRING,
                'required' => false,
                'description' => 'the message of the stopped turn, recorded in the conversation',
                'example' => 'How do I create a workflow?',
            ],
        ],
        'responses' => $openAPI->empty('the stop is requested') + [
            '400' => ['description' => 'the message is longer than 2000 characters'],
            '403' => ['description' => 'the public assistant is not configured, the visitor token is invalid or expired (errorCode invalidVisitorToken), or the public user is not configured correctly (errorCode publicUserInvalid, publicUserIsAdmin, publicUserNoReadAccess or publicUserNotReadOnly)'],
            '404' => ['description' => 'the visitor has no such session'],
            '429' => ['description' => 'the network of the visitor is blocked after too many invalid requests, or the visitor, its network (IPv4 address or IPv6 /64) or all visitors reached the hourly limit of requests or tokens, Retry-After gives the seconds until the next window'],
            '500' => ['description' => 'the stop failed, the message is general and hides the cause, which is written to the log'],
        ],
    ],
];

$RESTManager->registerRoutes($routes, 'generative_ai_public');
