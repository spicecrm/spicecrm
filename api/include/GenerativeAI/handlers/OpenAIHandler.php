<?php

namespace SpiceCRM\includes\GenerativeAI\handlers;

use InvalidArgumentException;
use SpiceCRM\includes\GenerativeAI\agents\AIRunStoppedException;
use SpiceCRM\includes\GenerativeAI\agents\AITokenUsage;
use SpiceCRM\includes\GenerativeAI\agents\AIToolCall;
use SpiceCRM\includes\GenerativeAI\agents\AIToolDefinition;
use SpiceCRM\includes\GenerativeAI\agents\AIToolResponse;
use SpiceCRM\includes\DataStreams\wrappers\UploadStream;
use SpiceCRM\includes\ErrorHandlers\Exception;

class OpenAIHandler extends GenerativeAIHandlerBase
{
    /**
     * MIME types supported natively as images by the OpenAI chat completions API
     */
    private const SUPPORTED_IMAGE_TYPES = ['image/jpeg', 'image/png', 'image/gif', 'image/webp'];

    /**
     * base url of the OpenAI API, used when the handler record sets no url
     */
    protected const DEFAULT_URL = 'https://api.openai.com';

    /**
     * generate an AI content from the input, the answer text in text
     * @param string | object{content: string, md5: string, mime: string} | array{int, string | object{content: string, md5: string, mime: string}} $input
     * @param object|null $params
     * @return object{type: string, text: string, stop_reason: string|null}
     * @throws Exception when OpenAI answers with an error
     * @throws AIRunStoppedException when the user stops the run
     * @throws InvalidArgumentException when a file input with inline content has no mime type
     */
    protected function requestContent(string|array|object $input, ?object $params): object
    {
        $contentParts = array_map(
            fn(AIInputPart $part): array => $part->type === 'file' ? $this->mapFilePart($part) : ['type' => 'text', 'text' => (string)$part->content],
            $this->normalizeInput($input)
        );

        $payload = [
            'model' => $this->config->model ?? 'gpt-4.1',
            'messages' => [['role' => 'user', 'content' => $contentParts]],
        ];

        $isList = empty($params?->responseJsonSchema) && !empty($params?->responseItemsSchema);
        $schemaParam = $params?->responseJsonSchema ?: $params?->responseItemsSchema;

        if ($schemaParam) {
            $payload['response_format'] = ['type' => 'json_schema', 'json_schema' => $this->toOpenAIResponseFormat($schemaParam, $isList)];
        }

        $response = $this->postJson(
            $this->getEndpointUrl('/v1/chat/completions'),
            ['Authorization' => "Bearer {$this->config->api_key}"],
            $payload,
            '/openai/chat/completions'
        );

        $text = (string)($response->choices[0]->message->content ?? '');

        # a list answer comes wrapped in the object the response format requires at its root
        if ($isList) {
            $text = json_encode(json_decode($text)?->items ?? [], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
        }

        $this->reportUsage($response->model ?? null, $this->toTokenUsage($response->usage ?? null));

        return (object)['type' => 'text', 'text' => $text, 'stop_reason' => $response->choices[0]->finish_reason ?? null];
    }

    /**
     * the json_schema response format for a prompt schema param, a list answer wrapped in an object with an items property since OpenAI requires an object at the root
     * @param object|array $schemaParam the responseJsonSchema or responseItemsSchema param
     * @param bool $isList whether the answer is a list of objects
     * @return array{name: string, strict: bool, schema: array}
     */
    private function toOpenAIResponseFormat(object|array $schemaParam, bool $isList): array
    {
        $schema = $this->lowercaseSchemaTypes($this->toResponseSchema($schemaParam, $isList));

        if ($isList) {
            $schema = ['type' => 'object', 'properties' => ['items' => $schema], 'required' => ['items']];
        }

        # strict mode would demand every property in required, which a prompt schema with optional fields does not fulfil
        return ['name' => 'response', 'strict' => false, 'schema' => $schema];
    }

    /**
     * runs one model turn of a tool loop on the provider neutral conversation
     * @param array $messages
     * @param AIToolDefinition[] $tools
     * @param string|null $system
     * @param object|null $params
     * @return AIToolResponse
     * @throws Exception
     */
    protected function requestWithTools(array $messages, array $tools, ?string $system, ?object $params): AIToolResponse
    {
        $chatMessages = !empty($system) ? [['role' => 'system', 'content' => $system]] : [];

        foreach ($messages as $message) {
            array_push($chatMessages, ...$this->mapToOpenAIMessages($message));
        }

        $payload = [
            'model' => $this->config->model ?? 'gpt-4.1',
            'max_completion_tokens' => $params?->max_tokens ?? $this->config->max_tokens ?? 8096,
            'messages' => $chatMessages,
        ];

        if (!empty($tools)) {
            $payload['tools'] = array_map(fn(AIToolDefinition $tool): array => [
                'type' => 'function',
                'function' => [
                    'name' => $tool->name,
                    'description' => $tool->description,
                    'parameters' => (object)$this->sanitizeSchema($tool->inputSchema),
                ],
            ], $tools);
        }

        $response = $this->postJson(
            $this->getEndpointUrl('/v1/chat/completions'),
            ['Authorization' => "Bearer {$this->config->api_key}"],
            $payload,
            '/openai/chat/completions'
        );

        return $this->parseToolResponse($response);
    }

    /**
     * converts a chat completions response into a provider neutral tool response
     * @param object $response
     * @return AIToolResponse
     */
    private function parseToolResponse(object $response): AIToolResponse
    {
        $choice = $response->choices[0] ?? null;
        $toolCalls = [];

        foreach ($choice?->message?->tool_calls ?? [] as $toolCall) {
            $toolCalls[] = new AIToolCall($toolCall->id, $toolCall->function->name, json_decode($toolCall->function->arguments ?? '', true) ?: []);
        }

        $tokenUsage = $this->toTokenUsage($response->usage ?? null);

        return new AIToolResponse((string)($choice?->message?->content ?? ''), $toolCalls, $choice?->finish_reason ?? null, $response->model ?? null, $tokenUsage);
    }

    /**
     * the token usage of a chat completion response
     * @param object|null $usage the usage block of the response
     * @return AITokenUsage
     */
    private function toTokenUsage(?object $usage): AITokenUsage
    {
        return new AITokenUsage((int)($usage->prompt_tokens ?? 0), (int)($usage->completion_tokens ?? 0), (int)($usage->prompt_tokens_details->cached_tokens ?? 0));
    }

    /**
     * maps a provider neutral message to one or more chat completions messages, tool results become separate tool messages
     * @param array{role: string, content: array} $message
     * @return array
     * @throws \Exception
     */
    private function mapToOpenAIMessages(array $message): array
    {
        if ($message['role'] === 'assistant') {
            return [$this->mapAssistantMessage($message['content'])];
        }

        $chatMessages = [];
        $parts = [];

        foreach ($message['content'] as $block) {
            if ($block['type'] === 'tool_result') {
                $chatMessages[] = ['role' => 'tool', 'tool_call_id' => $block['id'], 'content' => $block['content']];
            } else {
                $parts[] = $this->mapUserBlock($block);
            }
        }

        if (!empty($parts)) {
            $chatMessages[] = ['role' => 'user', 'content' => $parts];
        }

        return $chatMessages;
    }

    /**
     * maps the blocks of a provider neutral assistant message to a chat completions assistant message
     * @param array $blocks
     * @return array
     */
    private function mapAssistantMessage(array $blocks): array
    {
        $texts = [];
        $toolCalls = [];

        foreach ($blocks as $block) {
            if ($block['type'] === 'text') {
                $texts[] = $block['text'];
            } elseif ($block['type'] === 'tool_call') {
                $toolCalls[] = [
                    'id' => $block['id'],
                    'type' => 'function',
                    'function' => ['name' => $block['name'], 'arguments' => json_encode((object)$block['arguments'])],
                ];
            }
        }

        $assistantMessage = ['role' => 'assistant', 'content' => !empty($texts) ? implode("\n", $texts) : null];

        if (!empty($toolCalls)) {
            $assistantMessage['tool_calls'] = $toolCalls;
        }

        return $assistantMessage;
    }

    /**
     * maps a text or file block of a provider neutral user message to a chat completions content part
     * @param array $block
     * @return array
     * @throws \Exception
     */
    private function mapUserBlock(array $block): array
    {
        return match ($block['type']) {
            'text' => ['type' => 'text', 'text' => $block['text']],
            'file' => $this->mapFilePart($this->fileBlockToPart($block)),
            default => throw new InvalidArgumentException("Unknown content block type: {$block['type']}")
        };
    }

    /**
     * maps a file input part to a chat completions content part, unsupported files become a text note
     * @param AIInputPart $part
     * @return array
     */
    private function mapFilePart(AIInputPart $part): array
    {
        $filename = $part->filename ?: 'file';

        return match (true) {
            in_array($part->mime, self::SUPPORTED_IMAGE_TYPES, true) =>
                ['type' => 'image_url', 'image_url' => ['url' => "data:{$part->mime};base64,{$this->getBase64Content($part)}"]],
            $part->mime === 'application/pdf' =>
                ['type' => 'file', 'file' => ['filename' => $filename, 'file_data' => "data:application/pdf;base64,{$this->getBase64Content($part)}"]],
            $part->mime === 'application/json' || str_starts_with($part->mime, 'text/') =>
                ['type' => 'text', 'text' => "--- FILE: $filename ---\n" . base64_decode($this->getBase64Content($part))],
            default => ['type' => 'text', 'text' => "[file $filename ({$part->mime}) is not supported and was omitted]"]
        };
    }

    /**
     * gets the base64 content of a file part, inline content first, otherwise the stored file by md5
     * @param AIInputPart $part
     * @return string
     */
    private function getBase64Content(AIInputPart $part): string
    {
        return $part->content ?? UploadStream::getFileContentBase64($part->md5);
    }
}
