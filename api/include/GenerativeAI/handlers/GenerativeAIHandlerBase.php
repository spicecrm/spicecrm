<?php

namespace SpiceCRM\includes\GenerativeAI\handlers;

use InvalidArgumentException;
use SpiceCRM\includes\GenerativeAI\agents\AIRunControl;
use SpiceCRM\includes\GenerativeAI\agents\AITokenUsage;
use SpiceCRM\includes\GenerativeAI\AIRequestLog;
use SpiceCRM\includes\GenerativeAI\agents\AIRunStoppedException;
use SpiceCRM\includes\GenerativeAI\agents\AIToolDefinition;
use SpiceCRM\includes\GenerativeAI\agents\AIToolResponse;
use SpiceCRM\includes\DataStreams\wrappers\UploadStream;
use SpiceCRM\includes\ErrorHandlers\Exception;
use SpiceCRM\includes\SpiceCurlWrapper\SpiceCurlResponse;
use SpiceCRM\includes\SpiceCurlWrapper\SpiceCurlWrapper;
use SpiceCRM\includes\utils\SpiceFileUtils;

/**
 * base class of the generative AI provider handlers
 *
 * the tool loop works on a provider neutral conversation: a list of messages
 * `['role' => 'user'|'assistant', 'content' => [block, ...]]`, where a block is one of
 * `['type' => 'text', 'text' => string]`,
 * `['type' => 'file', 'md5' => ?string, 'content' => ?string (base64), 'mime' => ?string, 'filename' => ?string]`,
 * `['type' => 'tool_call', 'id' => string, 'name' => string, 'arguments' => array, 'meta' => array]` (assistant only),
 * `['type' => 'tool_result', 'id' => string, 'name' => string, 'content' => string, 'isError' => bool]` (user only)
 */
abstract class GenerativeAIHandlerBase
{
    /**
     * http status codes of transient provider errors that are retried
     */
    private const RETRY_HTTP_CODES = [429, 503, 529];

    /**
     * maximum attempts for one provider request
     */
    private const MAX_ATTEMPTS = 5;

    /**
     * base url of the provider API, used when the handler record sets no url
     */
    protected const DEFAULT_URL = '';

    /**
     * seconds the retries of one provider request may wait in total
     */
    private static int $maxRetryWait = 60;

    /**
     * @var object holds the config for the service handler
     */
    protected object $config;

    /**
     * the agent the next request is logged under, set with forAgent()
     */
    private ?string $logAgent = null;

    /**
     * whether the agent of the next request is set to be logged, set with forAgent()
     */
    private bool $isLogAgentLogged = false;

    /**
     * the model the provider answered the running request with
     */
    private ?string $reportedModel = null;

    /**
     * the token usage the provider reported for the running request
     */
    private ?AITokenUsage $reportedUsage = null;

    public function __construct(object $config)
    {
        $this->config = $config;
    }

    /**
     * limits the seconds the retries of one provider request may wait in total for the rest of the request, e.g. so a public request does not hold a PHP worker for long
     * @param int $seconds
     * @return void
     */
    public static function limitRetryWait(int $seconds): void
    {
        self::$maxRetryWait = max(0, $seconds);
    }

    /**
     * the url of a provider endpoint: the url of the handler record, or the default url of the handler class when the record sets none, followed by the given path
     * @param string $path endpoint path, e.g. /v1/messages
     * @return string
     */
    protected function getEndpointUrl(string $path): string
    {
        $baseUrl = !empty($this->config->url) ? $this->config->url : static::DEFAULT_URL;
        return rtrim($baseUrl, '/') . $path;
    }

    /**
     * names the agent the next request is logged under in sysailog, without it the request is logged under its caller and counts as an agent not set to be logged
     * @param string $agent
     * @param bool $isLogged whether the agent is set to be logged, decides when the handler leaves logging to the agent
     * @return static
     */
    public function forAgent(string $agent, bool $isLogged = false): static
    {
        $this->logAgent = $agent;
        $this->isLogAgentLogged = $isLogged;
        return $this;
    }

    /**
     * generates an AI content from the input and logs the request to sysailog
     * @param string | object{content: string, md5: string, mime: string} | array{int, string | object{content: string, md5: string, mime: string}} $input
     * @param object|null $params
     * @return object
     * @throws \Exception when the provider request fails
     */
    final public function generateContent(string|array|object $input, ?object $params = null): object
    {
        return $this->logRequest(AIRequestLog::TYPE_CONTENT, fn(): object => $this->requestContent($input, $params));
    }

    /**
     * runs one model turn of a tool loop on the provider neutral conversation, returns the text and the requested tool calls and logs the request to sysailog
     * @param array $messages provider neutral conversation, see the class description
     * @param AIToolDefinition[] $tools tools the model may call
     * @param string|null $system system instructions
     * @param object|null $params prompt params, e.g. max_tokens
     * @return AIToolResponse
     * @throws Exception when the provider request fails
     * @throws AIRunStoppedException when the user stopped the run
     */
    final public function generateWithTools(array $messages, array $tools, ?string $system, ?object $params): AIToolResponse
    {
        return $this->logRequest(AIRequestLog::TYPE_TOOLS, function () use ($messages, $tools, $system, $params): AIToolResponse {
            $response = $this->requestWithTools($messages, $tools, $system, $params);
            $this->reportUsage($response->model, $response->usage);
            return $response;
        });
    }

    /**
     * generates an AI content from the input, implemented by the provider handler, which reports its token usage with reportUsage()
     * @param string | object{content: string, md5: string, mime: string} | array{int, string | object{content: string, md5: string, mime: string}} $input
     * @param object|null $params
     * @return object
     * @throws \Exception when the provider request fails
     */
    abstract protected function requestContent(string|array|object $input, ?object $params): object;

    /**
     * runs one model turn of a tool loop on the provider neutral conversation, implemented by the provider handler
     * @param array $messages provider neutral conversation, see the class description
     * @param AIToolDefinition[] $tools tools the model may call
     * @param string|null $system system instructions
     * @param object|null $params prompt params, e.g. max_tokens
     * @return AIToolResponse
     * @throws Exception when the provider request fails
     */
    abstract protected function requestWithTools(array $messages, array $tools, ?string $system, ?object $params): AIToolResponse;

    /**
     * records the model and the token usage the provider answered with, for the log row of the running request
     * @param string|null $model
     * @param AITokenUsage $usage
     * @return void
     */
    protected function reportUsage(?string $model, AITokenUsage $usage): void
    {
        $this->reportedModel = $model;
        $this->reportedUsage = $usage;
    }

    /**
     * runs a provider request and writes its log row when the request is to be logged, also when it fails or is stopped
     * @param string $requestType one of the AIRequestLog::TYPE_ constants
     * @param \Closure $request the request to run
     * @return mixed the result of the request
     * @throws \Throwable whatever the request throws
     */
    private function logRequest(string $requestType, \Closure $request): mixed
    {
        $agent = $this->logAgent ?? $this->getCallerName();
        $isLogged = AIRequestLog::isLogged($this->config->log_mode ?? AIRequestLog::LOG_MODE_ALL, $this->isLogAgentLogged);
        $this->logAgent = null;
        $this->isLogAgentLogged = false;
        $this->reportedModel = null;
        $this->reportedUsage = null;
        $status = AIRequestLog::STATUS_SUCCESS;
        $error = null;
        $start = microtime(true);

        try {
            return $request();
        } catch (AIRunStoppedException $e) {
            $status = AIRequestLog::STATUS_STOPPED;
            throw $e;
        } catch (\Throwable $e) {
            $status = AIRequestLog::STATUS_ERROR;
            $error = $e->getMessage();
            throw $e;
        } finally {
            if ($isLogged) AIRequestLog::write([
                'agent' => $agent,
                'handler_id' => $this->config->handler_id ?? null,
                'model' => $this->reportedModel ?? $this->config->model ?? null,
                'request_type' => $requestType,
                'usage' => $this->reportedUsage ?? new AITokenUsage(),
                'runtime' => (int)round((microtime(true) - $start) * 1000),
                'status' => $status,
                'error' => $error,
            ]);
        }
    }

    /**
     * the class and method that called the public request method, as the agent of a request no agent was named for
     * @return string
     */
    private function getCallerName(): string
    {
        # frame 0 is this method, 1 logRequest, 2 the public request method, 3 its caller
        $caller = debug_backtrace(DEBUG_BACKTRACE_IGNORE_ARGS, 4)[3] ?? [];
        $class = isset($caller['class']) ? substr(strrchr('\\' . $caller['class'], '\\'), 1) . '::' : '';

        return $class . ($caller['function'] ?? 'unknown');
    }

    /**
     * posts a JSON payload to the provider, retrying transient errors, and returns the decoded response
     * @param string $url
     * @param array<string, string> $headers header name => value
     * @param array $payload
     * @param string $routeAlias name the request is logged under in the API log
     * @return object
     * @throws Exception|AIRunStoppedException
     */
    protected function postJson(string $url, array $headers, array $payload, string $routeAlias): object
    {
        $response = null;
        $waited = 0;

        for ($attempt = 1; $attempt <= self::MAX_ATTEMPTS; $attempt++) {
            # a stop of the user aborts the waiting for the model at once
            $request = SpiceCurlWrapper::postRequest($url)
                ->setRouteAlias($routeAlias)
                ->setPostFields($payload)
                ->setAbortCallback([AIRunControl::class, 'isStopRequested']);

            foreach ($headers as $name => $value) {
                $request->setHeaderOption($name, $value);
            }

            $response = $request->send();
            AIRunControl::throwIfStopRequested();
            $httpCode = $response->getHttpCode();

            if (!in_array($httpCode, self::RETRY_HTTP_CODES, true)) {
                break;
            }

            $delay = max($attempt, $this->readRetryDelay($response));
            if ($attempt === self::MAX_ATTEMPTS || $waited + $delay > self::$maxRetryWait) {
                break;
            }

            sleep($delay);
            $waited += $delay;
        }

        $decoded = $response->getJsonResponse(false);

        if ($response->getHttpCode() >= 400 || !is_object($decoded)) {
            # some providers answer an error with a list of error objects instead of one object
            $error = is_array($decoded) ? ($decoded[0] ?? null) : $decoded;
            $message = is_object($error) ? ($error->error->message ?? json_encode($error->error ?? $error)) : (string)$response->getRawResponse();
            throw new Exception("Failed to generate content ({$response->getHttpCode()}): $message");
        }

        return $decoded;
    }

    /**
     * the seconds the provider asks to wait before a retry, from its error message, e.g. "try again in 20s" (OpenAI) or "retryDelay": "20s" (Gemini), 0 if it names none
     * @param SpiceCurlResponse $response
     * @return int
     */
    private function readRetryDelay(SpiceCurlResponse $response): int
    {
        # the requests do not receive the response headers, so a Retry-After header can not be read
        if (!preg_match('/(?:try again in|"retryDelay"\s*:\s*")\s*(\d+(?:\.\d+)?)\s*(ms|s)\b/i', (string)$response->getRawResponse(), $match)) {
            return 0;
        }

        return (int)ceil($match[2] === 'ms' ? $match[1] / 1000 : (float)$match[1]);
    }

    /**
     * converts a provider neutral file block into an input part, reading a stored file by md5 when no inline content is given
     * @param array{md5?: string, content?: string, mime?: string, filename?: string} $block
     * @return AIInputPart
     */
    protected function fileBlockToPart(array $block): AIInputPart
    {
        # an object is one input, an array would be read as a list of inputs and turn the md5 into a text part
        return $this->normalizeInput((object)array_filter([
            'md5' => $block['md5'] ?? null,
            'content' => $block['content'] ?? null,
            'mime' => $block['mime'] ?? null,
            'filename' => $block['filename'] ?? null,
        ], fn($value) => $value !== null))[0];
    }

    /**
     * the response schema param as complete JSON schema of the answer: the properties of one object, or of the objects of a list; a param that already is a complete schema is kept
     * @param object|array $schemaParam the responseJsonSchema or responseItemsSchema param
     * @param bool $isList whether the answer is a list of objects
     * @return array
     */
    protected function toResponseSchema(object|array $schemaParam, bool $isList): array
    {
        $schema = json_decode(json_encode($schemaParam), true);
        $isCompleteSchema = is_string($schema['type'] ?? null) && (isset($schema['properties']) || isset($schema['items']));
        if ($isCompleteSchema) return $schema;

        $objectSchema = ['type' => 'object', 'properties' => $schema];
        return $isList ? ['type' => 'array', 'items' => $objectSchema] : $objectSchema;
    }

    /**
     * the schema with its type names in lower case, as OpenAI and Claude reject the upper case names Gemini accepts
     * @param array $schema
     * @return array
     */
    protected function lowercaseSchemaTypes(array $schema): array
    {
        foreach ($schema as $key => $value) {
            if ($key === 'type' && is_string($value)) {
                $schema[$key] = strtolower($value);
            } elseif (is_array($value)) {
                $schema[$key] = $this->lowercaseSchemaTypes($value);
            }
        }

        return $schema;
    }

    /**
     * reduces a JSON schema recursively to the keywords a provider accepts
     * @param array $schema
     * @param string[] $allowedKeys
     * @return array
     */
    protected function sanitizeSchema(array $schema, array $allowedKeys = ['type', 'description', 'properties', 'required', 'items', 'enum']): array
    {
        $clean = [];

        foreach ($schema as $key => $value) {
            if (!in_array($key, $allowedKeys, true)) continue;

            $clean[$key] = match ($key) {
                'properties' => array_map(fn($property) => is_array($property) ? $this->sanitizeSchema($property, $allowedKeys) : $property, $value),
                'items' => is_array($value) ? $this->sanitizeSchema($value, $allowedKeys) : $value,
                default => $value,
            };
        }

        if (isset($clean['properties']) && empty($clean['properties'])) {
            unset($clean['properties']);
        }

        return $clean;
    }

    /**
     * normalize the input to the service handler format
     *
     * a file input can either reference an existing stored attachment (md5, with content
     * omitted - the content is read from disk), or carry its content inline (base64-encoded
     * in content, with md5 omitted - in which case mime must be given explicitly, since there
     * is no stored file to infer it from)
     *
     * @param string | object{content?: string, md5?: string, mime?: string, filename?: string} | array{int, string | object{content?: string, md5?: string, mime?: string, filename?: string}} $input
     * @return array
     */
    final protected function normalizeInput(object|string|array $input): array
    {
        $items = is_array($input) ? $input : [$input];
        $parts = [];

        /** @var string | object{content?: string, md5?: string, mime?: string, filename?: string} $item */
        foreach ($items as $item) {
            if (is_string($item)) {
                $parts[] = new AIInputPart(type: 'text', content: $item);
                continue;
            }

            # a cacheable plain-text part (e.g. a bean-less prompt's static instructions) is marked
            # explicitly so it isn't mistaken for an inline file input lacking a mime type
            if (!empty($item->cacheable) && empty($item->md5) && empty($item->mime)) {
                $parts[] = new AIInputPart(type: 'text', content: $item->content ?? null, cacheable: true);
                continue;
            }

            $isFile = !empty($item->md5) || !empty($item->content);
            // we might have more than just the mime type ... e.g. charset that needs to be stripped for AI to understand it
            $mime = !empty($item->mime) ? explode(';', $item->mime)[0] : null;

            if ($isFile && !$mime) {
                if (empty($item->md5)) {
                    throw new InvalidArgumentException('GenerativeAIAgent: a file input with inline content must specify its mime type.');
                }
                $mime = SpiceFileUtils::getMimeSoap(UploadStream::getFilePath($item->md5));
            }

            $parts[] = new AIInputPart(
                type: $isFile ? 'file' : 'text',
                content: $item->content ?? null,
                mime: $mime,
                md5: $item->md5 ?? null,
                filename: $item->filename ?? null
            );
        }

        return $parts;
    }
}