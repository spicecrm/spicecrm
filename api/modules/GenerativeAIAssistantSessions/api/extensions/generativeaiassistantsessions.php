<?php
/***** SPICE-HEADER-SPACEHOLDER *****/

use SpiceCRM\modules\GenerativeAIAssistantSessions\api\controllers\GenerativeAIAssistantSessionsController;
use SpiceCRM\includes\Middleware\ValidationMiddleware;
use SpiceCRM\includes\RESTManager;

$RESTManager = RESTManager::getInstance();

$RESTManager->registerExtension('generativeaiassistantsessions', '1.0');

$routes = [
    [
        'method' => 'post',
        'route' => '/module/GenerativeAIAssistantSessions/{id}/analyze',
        'class' => GenerativeAIAssistantSessionsController::class,
        'function' => 'analyze',
        'description' => 'sends a user message to the agent of an assistant session; depending on the session status the message is a new request, the answer to a question of an agent, or feedback on a pending plan. The session is created on first use for the current user. Returns the answer, a question or the proposed plan of changes, which is executed only after approval via /common/ai/assistant/execute',
        'options' => ['noAuth' => false, 'validate' => true],
        'parameters' => [
            'id' => [
                'in' => 'path',
                'type' => ValidationMiddleware::TYPE_GUID,
                'required' => true,
                'description' => 'id of the GenerativeAIAssistantSessions record, created on first use',
                'example' => '3f9c1d54-7ab2-4e86-9c31-5d8f2b6a71e0',
            ],
            'promptName' => [
                'in' => 'body',
                'type' => ValidationMiddleware::TYPE_STRING,
                'required' => true,
                'description' => 'name of the entry agent prompt (type agent) of the assistant',
                'example' => 'crm_assistant',
            ],
            'messageId' => [
                'in' => 'body',
                'type' => ValidationMiddleware::TYPE_GUID,
                'required' => true,
                'description' => 'client generated id of the assistant chat message this response belongs to, recorded on the plan',
                'example' => 'b2d5e8f1-4c7a-4e3b-9d6f-1a2b3c4d5e6f',
            ],
            'message' => [
                'in' => 'body',
                'type' => ValidationMiddleware::TYPE_STRING,
                'description' => 'the user message; may be empty when files were uploaded to the session or the session has a context record, the agent then works from its prompt, the files and the record alone',
                'example' => 'create a module Projects with a status field',
            ],
            'contextBeanModule' => [
                'in' => 'body',
                'type' => ValidationMiddleware::TYPE_MODULE,
                'required' => false,
                'description' => 'module of the record the assistant is opened on; stored on a session without context with contextBeanId, the agents treat the record as the context of the conversation (e.g. "add a call to this company")',
                'example' => 'Accounts',
            ],
            'contextBeanId' => [
                'in' => 'body',
                'type' => ValidationMiddleware::TYPE_GUID,
                'required' => false,
                'description' => 'id of the record the assistant is opened on, requires contextBeanModule; the current user must be allowed to view the record',
                'example' => '5c97de6f-b1c4-608c-8c43-628669acb813',
            ],
            'stream' => [
                'in' => 'body',
                'type' => ValidationMiddleware::TYPE_BOOL,
                'required' => false,
                'description' => 'true to receive the progress live: the response is then newline delimited JSON (application/x-ndjson) with one {"type":"step","agent","kind","text","isError"} line per step (kind agent, text, skill, read, planned, executed or question), ending with {"type":"result","data":<the normal response>} or {"type":"error","message"}',
                'example' => true,
            ],
        ],
        'responses' => [
            '200' => [
                'description' => 'the answer, question or proposed plan of the agent; with stream true newline delimited JSON with the steps and this response as the final result line',
                'content' => ['application/json' => ['schema' => [
                    'type' => ValidationMiddleware::TYPE_OBJECT,
                    'properties' => [
                        'message' => ['type' => ValidationMiddleware::TYPE_STRING, 'description' => 'the answer of the agent, or the text of its questions when status is awaiting_input; existing records it refers to are markdown links of the form [label](record:<Module>/<id>)'],
                        'questions' => ['type' => ValidationMiddleware::TYPE_ARRAY, 'subtype' => ValidationMiddleware::TYPE_OBJECT, 'description' => 'the questions the agent waits for when status is awaiting_input: question, header (short topic label), options (label, description) and multiSelect; the answer is sent as the next message'],
                        'status' => ['type' => ValidationMiddleware::TYPE_STRING, 'description' => 'session status after the message: idle, awaiting_input, awaiting_approval or failed', 'example' => 'awaiting_approval'],
                        'needsConfirmation' => ['type' => ValidationMiddleware::TYPE_BOOL, 'description' => 'true when actions holds planned changes waiting for approval'],
                        'actions' => ['type' => ValidationMiddleware::TYPE_ARRAY, 'subtype' => ValidationMiddleware::TYPE_OBJECT, 'description' => 'the complete pending plan: one planned change per entry with id, agentName, agentLabel, description, tool, method, route, arguments; a record save additionally carries module, recordId, operation and fields'],
                        'agentName' => ['type' => ValidationMiddleware::TYPE_STRING, 'description' => 'name of the specialist that asked the question, null when the entry agent asked or nothing is asked'],
                        'changeRequest' => ['type' => ValidationMiddleware::TYPE_STRING, 'description' => 'id of the active change request that will capture executed configuration changes, null if none is active'],
                        'usage' => ['type' => ValidationMiddleware::TYPE_OBJECT, 'description' => 'token usage: turn = input, output and cacheRead tokens of all model calls of this message, subagents included; session = the same summed over all messages of the session plus conversation, the input tokens of the latest model call of the entry agent; missing for a stopped message'],
                    ],
                ]]],
            ],
            '400' => ['description' => 'promptName is missing or not an agent, or the message and the uploaded files are empty'],
            '403' => ['description' => 'the user has no permission for the assistant sessions, or the session belongs to another user'],
        ],
    ],
    [
        'method' => 'post',
        'route' => '/common/ai/assistant/stop',
        'class' => GenerativeAIAssistantSessionsController::class,
        'function' => 'stop',
        'description' => 'stops the agents working on a message: the running analyze request ends before its next model turn without saving anything of the turn, so the plan and the state stay as before; the conversation records the user message with a stopped note. The execution of an approved plan can not be stopped.',
        'options' => ['noAuth' => false, 'validate' => true],
        'parameters' => [
            'sessionId' => [
                'in' => 'body',
                'type' => ValidationMiddleware::TYPE_GUID,
                'required' => true,
                'description' => 'id of the GenerativeAIAssistantSessions record whose agents are stopped',
                'example' => '3f9c1d54-7ab2-4e86-9c31-5d8f2b6a71e0',
            ],
            'messageId' => [
                'in' => 'body',
                'type' => ValidationMiddleware::TYPE_STRING,
                'required' => true,
                'description' => 'id of the pending assistant message of the stopped turn, the messageId the analyze request was sent with',
                'example' => '0e029721-e9c6-ac3c-23cc-c4f76d6f4a90',
            ],
            'message' => [
                'in' => 'body',
                'type' => ValidationMiddleware::TYPE_STRING,
                'required' => false,
                'description' => 'the user message of the stopped turn, recorded in the conversation',
                'example' => 'create a module Fundraisings',
            ],
        ],
        'responses' => [
            '204' => ['description' => 'the stop is requested, the response has no body'],
            '403' => ['description' => 'the user has no permission for the assistant sessions, or the session belongs to another user'],
            '404' => ['description' => 'the session does not exist'],
        ],
    ],
    [
        'method' => 'get',
        'route' => '/module/GenerativeAIAssistantSessions/my/sessions',
        'class' => GenerativeAIAssistantSessionsController::class,
        'function' => 'getMySessions',
        'description' => 'lists the assistant sessions of the current user for an assistant that have a name or messages, pinned first, then latest first, at most 50',
        'options' => ['noAuth' => false, 'validate' => true],
        'parameters' => [
            'promptName' => [
                'in' => 'query',
                'type' => ValidationMiddleware::TYPE_STRING,
                'required' => true,
                'description' => 'name of the entry agent prompt of the assistant',
                'example' => 'crm_assistant',
            ],
        ],
        'responses' => [
            '200' => [
                'description' => 'the sessions, each with its id, its name or else the first user message as title, the last change (UTC, database format), the status and whether it is pinned',
                'content' => ['application/json' => ['schema' => [
                    'type' => ValidationMiddleware::TYPE_ARRAY,
                    'items' => [
                        'type' => ValidationMiddleware::TYPE_OBJECT,
                        'properties' => [
                            'id' => ['type' => ValidationMiddleware::TYPE_STRING, 'example' => '3f9c1d54-7ab2-4e86-9c31-5d8f2b6a71e0'],
                            'title' => ['type' => ValidationMiddleware::TYPE_STRING, 'example' => 'Create a module Fundraisings with a name and a goal amount'],
                            'date_modified' => ['type' => ValidationMiddleware::TYPE_STRING, 'example' => '2026-10-13 08:15:00'],
                            'status' => ['type' => ValidationMiddleware::TYPE_STRING, 'example' => 'done'],
                            'pinned' => ['type' => ValidationMiddleware::TYPE_BOOL, 'example' => false],
                        ],
                    ],
                ]]],
            ],
            '403' => ['description' => 'the user has no list permission for the assistant sessions'],
        ],
    ],
    [
        'method' => 'get',
        'route' => '/module/GenerativeAIAssistantSessions/my/sessions/{id}',
        'class' => GenerativeAIAssistantSessionsController::class,
        'function' => 'getMySession',
        'description' => 'returns an assistant session of the current user, including the actions of a plan waiting for approval',
        'options' => ['noAuth' => false, 'validate' => true],
        'parameters' => [
            'id' => [
                'in' => 'path',
                'type' => ValidationMiddleware::TYPE_GUID,
                'required' => true,
                'description' => 'id of the GenerativeAIAssistantSessions record',
                'example' => '3f9c1d54-7ab2-4e86-9c31-5d8f2b6a71e0',
            ],
        ],
        'responses' => [
            '200' => [
                'description' => 'the session record with an additional planActions list',
                'content' => ['application/json' => ['schema' => ['type' => ValidationMiddleware::TYPE_OBJECT]]],
            ],
            '403' => ['description' => 'the user has no permission for the assistant sessions, or the session belongs to another user'],
            '404' => ['description' => 'the session does not exist'],
        ],
    ],
    [
        'method' => 'post',
        'route' => '/common/ai/assistant/execute',
        'class' => GenerativeAIAssistantSessionsController::class,
        'function' => 'execute',
        'description' => 'executes the selected changes of the plan waiting for approval in order as the current user, stopping at the first failure; an empty selection discards the plan. Configuration changes are captured by the active change request.',
        'options' => ['noAuth' => false, 'validate' => true],
        'parameters' => [
            'sessionId' => [
                'in' => 'body',
                'type' => ValidationMiddleware::TYPE_GUID,
                'required' => true,
                'description' => 'id of the GenerativeAIAssistantSessions record whose plan is executed',
                'example' => '3f9c1d54-7ab2-4e86-9c31-5d8f2b6a71e0',
            ],
            'actionIds' => [
                'in' => 'body',
                'type' => ValidationMiddleware::TYPE_ARRAY,
                'required' => true,
                'description' => 'ids of the planned changes to execute, all others are dropped; empty to discard the plan',
                'example' => '["0e029721-e9c6-ac3c-23cc-c4f76d6f4a90"]',
            ],
            'stream' => [
                'in' => 'body',
                'type' => ValidationMiddleware::TYPE_BOOL,
                'required' => false,
                'description' => 'true to receive the progress live: the response is then newline delimited JSON (application/x-ndjson) with one {"type":"step","agent","kind","text","isError"} line per step (kind agent, text, skill, read, planned, executed or question), ending with {"type":"result","data":<the normal response>} or {"type":"error","message"}',
                'example' => true,
            ],
        ],
        'responses' => [
            '200' => [
                'description' => 'results: one result per selected change (resultId, actionId, module, description, id of the created or changed record, success, error); actions: the changes still pending after a failed execution - all of them when the execution was rolled back, otherwise the failed and the following ones - empty after a successful execution; activatedChangeRequest: id, crid and name of the change request the execution created and activated first, null if none - the client activates it in the session of the user',
                'content' => ['application/json' => ['schema' => [
                    'type' => ValidationMiddleware::TYPE_OBJECT,
                    'properties' => [
                        'results' => ['type' => ValidationMiddleware::TYPE_ARRAY, 'subtype' => ValidationMiddleware::TYPE_OBJECT],
                    ],
                ]]],
            ],
            '400' => ['description' => 'actionIds is not a list or the session has no plan waiting for approval'],
            '403' => ['description' => 'the user has no permission for the assistant sessions, or the session belongs to another user'],
        ],
    ],
];

$RESTManager->registerRoutes($routes, 'generativeaiassistantsessions');
