<?php

namespace SpiceCRM\includes\GenerativeAI\handlers;

use InvalidArgumentException;
use SpiceCRM\includes\GenerativeAI\agents\AITokenUsage;
use SpiceCRM\includes\GenerativeAI\agents\AIToolCall;
use SpiceCRM\includes\GenerativeAI\agents\AIToolDefinition;
use SpiceCRM\includes\GenerativeAI\agents\AIToolResponse;
use SpiceCRM\includes\DataStreams\wrappers\UploadStream;
use SpiceCRM\includes\ErrorHandlers\Exception;
use SpiceCRM\includes\Logger\APILogEntryHandler;
use SpiceCRM\includes\SpiceMailParse\SpiceMailParse;
use SpiceCRM\modules\Emails\interfaces\ParseEmailObject;

class ClaudeHandler extends GenerativeAIHandlerBase
{
    /**
     * MIME types supported natively as images by Claude
     */
    private const SUPPORTED_IMAGE_TYPES = ['image/jpeg', 'image/png', 'image/gif', 'image/webp'];

    /**
     * number of user messages marked as cache breakpoint in a tool loop: the latest one writes the cache, the one before reads the previous turn from it; together with the system breakpoint this stays within the provider limit of four
     */
    private const MESSAGE_CACHE_BREAKPOINTS = 2;

    /**
     * base url of the Anthropic API, used when the handler record sets no url
     */
    protected const DEFAULT_URL = 'https://api.anthropic.com';

    /**
     * generate an AI content from the input
     * @param string | object{content: string, md5: string, mime: string} | array{int, string | object{content: string, md5: string, mime: string}} $input
     * @param object|null $params
     * @return object
     * @throws \Exception
     */
    protected function requestContent(string|array|object $input, ?object $params): object
    {
        $parts = $this->normalizeInput($input);
        $contentBlocks = $this->mapToClaudeContent($parts);

        $model = $this->config->model ?? 'claude-opus-4-8';

        # a prompt whose answer is naturally long (a full document structure rather than a handful of
        # extracted fields) can raise the cap for itself via its prompt params, without every other
        # prompt on this handler paying for the higher ceiling
        $maxTokens = $params?->max_tokens ?? $this->config->max_tokens ?? 8096;

        $payload = [
            'model'      => $model,
            'max_tokens' => $maxTokens,
            'messages'   => [
                ['role' => 'user', 'content' => $contentBlocks]
            ]
        ];

        $usesMcpServers = !empty($this->config->mcp_servers);

        if ($usesMcpServers) {
            $payload['mcp_servers'] = $this->config->mcp_servers;

            # each configured mcp server also needs a matching "mcp_toolset" tool entry, or the
            # Messages API rejects the request as a validation error even though mcp_servers is set
            $payload['tools'] = array_map(
                fn(array $server) => ['type' => 'mcp_toolset', 'mcp_server_name' => $server['name']],
                $this->config->mcp_servers
            );
        }

        $isList = empty($params?->responseJsonSchema) && !empty($params?->responseItemsSchema);
        $schemaParam = $params?->responseJsonSchema ?: $params?->responseItemsSchema;

        $outputSchema = $schemaParam ? $this->toClaudeOutputSchema($schemaParam, $isList) : null;

        # a schema beyond the limits of the native structured output is given as an instruction instead
        $usesOutputFormat = $outputSchema && $this->fitsOutputFormatLimits($outputSchema);

        if ($usesOutputFormat) {
            $payload['output_config'] = ['format' => ['type' => 'json_schema', 'schema' => $outputSchema]];
        } elseif ($schemaParam) {
            $payload['system'] = ($isList ? 'Respond with a valid JSON array of objects matching this JSON schema: ' : 'Respond with a valid JSON object matching this JSON schema: ') .
                json_encode($this->toResponseSchema($schemaParam, $isList)) .
                ($isList ? '. Output only a raw JSON array' : '. Output only raw JSON') . ' — no markdown, no code fences, no explanation.';
        }

        $curl = curl_init();

        $headers = [
            "x-api-key: {$this->config->api_key}",
            'anthropic-version: 2023-06-01',
            'Content-Type: application/json',
        ];

        # the mcp_servers field is only honored by Anthropic when this beta feature is explicitly requested
        if ($usesMcpServers) {
            $headers[] = 'anthropic-beta: mcp-client-2025-11-20';
        }

        $curlOptions = [
            CURLOPT_SSL_VERIFYPEER => 0,
            CURLOPT_SSL_VERIFYHOST => 0,
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_URL            => $this->getEndpointUrl('/v1/messages'),
            CURLOPT_POSTFIELDS     => json_encode($payload),
            CURLOPT_CUSTOMREQUEST  => 'POST',
            CURLOPT_HTTPHEADER     => $headers
        ];

        curl_setopt_array($curl, $curlOptions);

        $logEntryHandler = new APILogEntryHandler();
        $logEntryHandler->generateOutgoingLogEntry($curlOptions, '/anthropic/messages');
        $logEntryHandler->writeOutogingLogEntry();

        $attempt = 0;
        $maxAttempts = 5;
        $response = null;
        $info = [];

        while ($attempt < $maxAttempts) {

            $attempt++;

            $response = json_decode(curl_exec($curl));
            $info = curl_getinfo($curl);

            $serverUnavailable = $info['http_code'] == 529 || $info['http_code'] == 503;

            if ($response?->type === 'message') {

                $logEntryHandler->updateOutgoingLogEntry($curl, $response);
                $this->reportUsage($response->model ?? null, $this->toTokenUsage($response->usage ?? null));

                $content = $this->resolveFinalContentBlock($response->content);

                # carry the reason the model stopped on the returned block, so a caller that needs a
                # complete answer can tell a finished response from one cut off at max_tokens instead
                # of only finding out when the truncated content fails to parse
                $content->stop_reason = $response->stop_reason ?? null;

                # a list answer comes wrapped in the object the output format requires at its root
                if ($usesOutputFormat && $isList && $content->type === 'text' && $content->stop_reason !== 'max_tokens') {
                    $content->text = json_encode(json_decode($content->text)?->items ?? [], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
                }

                return $content;

            } elseif ($serverUnavailable) {

                sleep(1);

                # Reset connection to reuse cURL handle without previous error state
                curl_setopt($curl, CURLOPT_FRESH_CONNECT, true);

            } else {

                # any error except server unavailable will abort the retry attempts
                throw new Exception("Failed to generate content: {$response?->error?->type}: {$response?->error?->message}");
            }
        }

        curl_close($curl);

        if ($info['http_code'] >= 400) {
            throw new Exception("Failed to generate content: {$response?->error?->type}: {$response?->error?->message}");
        }

        return $response;
    }

    /**
     * the json schema of the native structured output for a prompt schema param: types in lower case, only the keywords Claude accepts, every object closed with additionalProperties false, and a list answer wrapped in an object with an items property since the root must be an object
     * @param object|array $schemaParam the responseJsonSchema or responseItemsSchema param
     * @param bool $isList whether the answer is a list of objects
     * @return array
     */
    private function toClaudeOutputSchema(object|array $schemaParam, bool $isList): array
    {
        $schema = $this->splitNullableEnums($this->closeSchemaObjects($this->sanitizeSchema(
            $this->lowercaseSchemaTypes($this->toResponseSchema($schemaParam, $isList)),
            ['type', 'description', 'properties', 'required', 'items', 'enum', 'format']
        )));

        return $isList ? ['type' => 'object', 'properties' => ['items' => $schema], 'required' => ['items'], 'additionalProperties' => false] : $schema;
    }

    /**
     * whether the native structured output accepts the schema: at most 24 optional properties and 16 properties with a union type
     * @param array $schema
     * @return bool
     */
    private function fitsOutputFormatLimits(array $schema): bool
    {
        $counts = $this->countOptionalAndUnionProperties($schema);
        return $counts['optional'] <= 24 && $counts['union'] <= 16;
    }

    /**
     * the number of properties not listed as required and of properties with a union type, in the schema and all its nested schemas
     * @param array $schema
     * @return array{optional: int, union: int}
     */
    private function countOptionalAndUnionProperties(array $schema): array
    {
        $counts = ['optional' => 0, 'union' => 0];

        foreach ($schema['properties'] ?? [] as $name => $property) {
            if (!is_array($property)) continue;
            if (!in_array($name, $schema['required'] ?? [], true)) $counts['optional']++;
            if (isset($property['anyOf']) || is_array($property['type'] ?? null)) $counts['union']++;

            $nested = $this->countOptionalAndUnionProperties($property);
            $counts['optional'] += $nested['optional'];
            $counts['union'] += $nested['union'];
        }

        if (isset($schema['items']) && is_array($schema['items'])) {
            $nested = $this->countOptionalAndUnionProperties($schema['items']);
            $counts['optional'] += $nested['optional'];
            $counts['union'] += $nested['union'];
        }

        return $counts;
    }

    /**
     * the schema with every nullable enum written as anyOf an enum of the other types and null, as Claude's structured output rejects an enum on a list of types
     * @param array $schema
     * @return array
     */
    private function splitNullableEnums(array $schema): array
    {
        if (isset($schema['enum']) && is_array($schema['type'] ?? null) && in_array('null', $schema['type'], true)) {
            $types = array_values(array_diff($schema['type'], ['null']));
            $values = array_values(array_filter($schema['enum'], fn(mixed $value): bool => $value !== null));
            $nullable = ['anyOf' => [['type' => count($types) == 1 ? $types[0] : $types, 'enum' => $values], ['type' => 'null']]];
            if (isset($schema['description'])) $nullable['description'] = $schema['description'];
            return $nullable;
        }
        if (isset($schema['properties'])) {
            $schema['properties'] = array_map(fn(mixed $property): mixed => is_array($property) ? $this->splitNullableEnums($property) : $property, $schema['properties']);
        }
        if (isset($schema['items']) && is_array($schema['items'])) $schema['items'] = $this->splitNullableEnums($schema['items']);

        return $schema;
    }

    /**
     * the schema with additionalProperties false on every object, as Claude's structured output requires
     * @param array $schema
     * @return array
     */
    private function closeSchemaObjects(array $schema): array
    {
        if (($schema['type'] ?? null) === 'object') $schema['additionalProperties'] = false;
        if (isset($schema['properties'])) {
            $schema['properties'] = array_map(fn(mixed $property): mixed => is_array($property) ? $this->closeSchemaObjects($property) : $property, $schema['properties']);
        }
        if (isset($schema['items']) && is_array($schema['items'])) $schema['items'] = $this->closeSchemaObjects($schema['items']);

        return $schema;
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
        $payload = [
            'model' => $this->config->model ?? 'claude-opus-4-8',
            'max_tokens' => $params?->max_tokens ?? $this->config->max_tokens ?? 8096,
            'messages' => $this->addMessageCacheBreakpoints(array_map(fn(array $message): array => $this->mapToClaudeMessage($message), $messages)),
        ];

        if (!empty($system)) {
            # the system instructions are identical on every turn of the loop, so they are cached
            $payload['system'] = [['type' => 'text', 'text' => $system, 'cache_control' => ['type' => 'ephemeral']]];
        }

        if (!empty($tools)) {
            $payload['tools'] = array_map(fn(AIToolDefinition $tool): array => [
                'name' => $tool->name,
                'description' => $tool->description,
                'input_schema' => (object)$this->sanitizeSchema($tool->inputSchema),
            ], $tools);
        }

        $response = $this->postJson(
            $this->getEndpointUrl('/v1/messages'),
            ['x-api-key' => $this->config->api_key, 'anthropic-version' => '2023-06-01'],
            $payload,
            '/anthropic/messages'
        );

        $text = '';
        $toolCalls = [];

        foreach ($response->content ?? [] as $block) {
            if ($block->type === 'text') {
                $text .= $block->text;
            } elseif ($block->type === 'tool_use') {
                $toolCalls[] = new AIToolCall($block->id, $block->name, json_decode(json_encode($block->input), true) ?: []);
            }
        }

        return new AIToolResponse($text, $toolCalls, $response->stop_reason ?? null, $response->model ?? null, $this->toTokenUsage($response->usage ?? null));
    }

    /**
     * the token usage of a messages response
     * @param object|null $usage the usage block of the response
     * @return AITokenUsage
     */
    private function toTokenUsage(?object $usage): AITokenUsage
    {
        $cacheRead = (int)($usage->cache_read_input_tokens ?? 0);
        # Anthropic counts cache reads and cache writes apart from the other input tokens
        $input = (int)($usage->input_tokens ?? 0) + $cacheRead + (int)($usage->cache_creation_input_tokens ?? 0);

        return new AITokenUsage($input, (int)($usage->output_tokens ?? 0), $cacheRead);
    }

    /**
     * marks the end of the last two user messages as cache breakpoints, so every turn of a tool loop reads the conversation so far from the cache and only processes what is new
     * @param array $messages Claude messages
     * @return array
     */
    private function addMessageCacheBreakpoints(array $messages): array
    {
        $marked = 0;

        for ($index = count($messages) - 1; $index >= 0 && $marked < self::MESSAGE_CACHE_BREAKPOINTS; $index--) {
            if ($messages[$index]['role'] !== 'user' || empty($messages[$index]['content'])) {
                continue;
            }

            $lastBlock = array_key_last($messages[$index]['content']);
            $messages[$index]['content'][$lastBlock]['cache_control'] = ['type' => 'ephemeral'];
            $marked++;
        }

        return $messages;
    }

    /**
     * maps a provider neutral message to a Claude message
     * @param array{role: string, content: array} $message
     * @return array
     * @throws \Exception
     */
    private function mapToClaudeMessage(array $message): array
    {
        $content = [];

        foreach ($message['content'] as $block) {
            $content[] = match ($block['type']) {
                'text' => ['type' => 'text', 'text' => $block['text']],
                'file' => $this->handleInputFilePart($this->fileBlockToPart($block)),
                'tool_call' => ['type' => 'tool_use', 'id' => $block['id'], 'name' => $block['name'], 'input' => (object)$block['arguments']],
                'tool_result' => ['type' => 'tool_result', 'tool_use_id' => $block['id'], 'content' => $block['content'], 'is_error' => $block['isError']],
                default => throw new InvalidArgumentException("Unknown content block type: {$block['type']}")
            };
        }

        return ['role' => $message['role'], 'content' => $content];
    }

    /**
     * pick the content block a caller should treat as Claude's answer - the last text block, since
     * MCP tool use produces multiple blocks (intro text, mcp_tool_use, mcp_tool_result, final text)
     * and only the last one is the synthesized answer; falls back to the first block when there is
     * no text block at all
     * @param array $blocks
     * @return object
     */
    private function resolveFinalContentBlock(array $blocks): object
    {
        $textBlocks = array_values(array_filter($blocks, fn(object $block): bool => $block->type === 'text'));

        return $textBlocks ? end($textBlocks) : $blocks[0];
    }

    /**
     * map input parts to Claude content blocks
     * @param array $parts
     * @return array
     * @throws \Exception
     */
    private function mapToClaudeContent(array $parts): array
    {
        $blocks = [];

        foreach ($parts as $part) {
            $block = match ($part->type) {
                'text' => ['type' => 'text', 'text' => $part->content],
                'file' => $this->handleInputFilePart($part),
                default => throw new InvalidArgumentException("Unknown part type: {$part->type}")
            };

            # letting the AI provider cache a static, repeated block (e.g. a bean-less prompt's
            # instructions) avoids re-billing the same tokens on every call
            if ($part->type === 'text' && $part->cacheable) {
                $block['cache_control'] = ['type' => 'ephemeral'];
            }

            $blocks[] = $block;
        }

        return $blocks;
    }

    /**
     * handle input file part and return a Claude content block
     * @param AIInputPart $part
     * @return array
     * @throws \Exception
     */
    private function handleInputFilePart(AIInputPart $part): array
    {
        return match (true) {
            # .eml / .msg file - either a stored attachment (md5) or inline content; the parser
            # tells the two formats apart by the file's own content
            $part->mime === 'message/rfc822'
                || str_starts_with($part->mime, 'application/vnd.ms-outlook')
                || $part->mime === 'application/x-msg' =>
                $this->formatEmailMessage($this->parseEmailFilePart($part)),

            # PDF document
            $part->mime === 'application/pdf' =>
                $this->formatPdfDocument($part),

            # JSON and text documents (html, csv, markdown, plain) - sent as a real text document
            # block rather than an inlined/base64 blob, which would otherwise leave the model to
            # decode base64 itself and inflate the input by a third for no gain
            $part->mime === 'application/json' || str_starts_with($part->mime, 'text/') =>
                $this->formatTextDocument($part),

            # Supported images
            in_array($part->mime, self::SUPPORTED_IMAGE_TYPES, true) =>
                $this->formatInlineImage($part),

            # Default fallback (logs, text, unsupported binary)
            default => $this->formatUnsupportedFileAsText($part, $this->getPartSize($part))
        };
    }

    /**
     * gets the base64 content for a file part - its inline content directly if provided,
     * otherwise read from the stored attachment identified by md5
     * @param AIInputPart $part
     * @return string
     */
    private function getBase64Content(AIInputPart $part): string
    {
        return $part->content ?? UploadStream::getFileContentBase64($part->md5);
    }

    /**
     * gets the byte size of a file part - computed from its inline content directly if
     * provided, otherwise read from the stored attachment identified by md5
     * @param AIInputPart $part
     * @return int
     */
    private function getPartSize(AIInputPart $part): int
    {
        return $part->content !== null ? strlen(base64_decode($part->content)) : UploadStream::getFileSize($part->md5);
    }

    /**
     * parses an .eml/.msg file part - the stored attachment when md5 is given, its inline base64
     * content otherwise
     * @param AIInputPart $part
     * @return ParseEmailObject
     * @throws \Exception
     */
    private function parseEmailFilePart(AIInputPart $part): ParseEmailObject
    {
        $mail = $part->md5
            ? SpiceMailParse::parseFile(UploadStream::getFilePath($part->md5), null, false)
            : SpiceMailParse::parseContent(base64_decode($this->getBase64Content($part)), null, false);

        return $mail->toParseEmailObject();
    }

    /**
     * format email message as a Claude text block
     * @param ParseEmailObject $msg
     * @return array
     */
    private function formatEmailMessage(ParseEmailObject $msg): array
    {
        $type = $msg->isHtml ? 'HTML' : 'Plain Text';

        return [
            'type' => 'text',
            'text' => "--- START OF FILE: $type EMAIL METADATA --- \n" .
                "FROM: $msg->from \n" .
                "SUBJECT: $msg->subject \n" .
                "DATE: $msg->date_sent \n" .
                "CONTENT: $msg->body \n" .
                "--- END OF FILE ---"
        ];
    }

    /**
     * format image as a base64 inline image block
     * @param AIInputPart $part
     * @return array
     */
    private function formatInlineImage(AIInputPart $part): array
    {
        return [
            'type'   => 'image',
            'source' => [
                'type'       => 'base64',
                'media_type' => $part->mime,
                'data'       => $this->getBase64Content($part)
            ]
        ];
    }

    /**
     * format PDF as a base64 document block
     * @param AIInputPart $part
     * @return array
     */
    private function formatPdfDocument(AIInputPart $part): array
    {
        return [
            'type'   => 'document',
            'source' => [
                'type'       => 'base64',
                'media_type' => 'application/pdf',
                'data'       => $this->getBase64Content($part)
            ]
        ];
    }

    /**
     * format a textual file (JSON, html, csv, markdown, plain text) as a real Claude text document
     * block, decoding its base64 content back to readable text rather than sending it as an opaque
     * base64 blob - this is what allows individual "files" to be attached without bloating the main
     * prompt text with either the raw content or a base64-inflated copy of it
     * @param AIInputPart $part
     * @return array
     */
    private function formatTextDocument(AIInputPart $part): array
    {
        return [
            'type'   => 'document',
            'source' => [
                'type'       => 'text',
                'media_type' => 'text/plain',
                'data'       => base64_decode($this->getBase64Content($part))
            ],
            'title' => $part->filename ?: ($part->mime === 'application/json' ? 'data.json' : 'document.txt')
        ];
    }

    /**
     * format unsupported files as a text block (2MB limit)
     * @param AIInputPart $part
     * @param int $size
     * @return array
     */
    private function formatUnsupportedFileAsText(AIInputPart $part, int $size): array
    {
        $textSizeLimit = 2097152;

        if ($size > $textSizeLimit) {
            $sizeMb  = round($size / 1048576, 2);
            $limitMb = $textSizeLimit / 1048576;
            throw new InvalidArgumentException("ClaudeHandler: File '{$part->mime}' ({$sizeMb}MB) is unsupported and exceeds the {$limitMb}MB text limit.");
        }

        $content = $this->getBase64Content($part);

        return [
            'type' => 'text',
            'text' => "--- START OF FILE: {$part->mime} ---\n" . $content . "\n--- END OF FILE ---"
        ];
    }
}
