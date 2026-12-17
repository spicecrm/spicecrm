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

class MistralHandler extends GenerativeAIHandlerBase
{
    /**
     * MIME types supported natively as images by Mistral multimodal models
     */
    private const SUPPORTED_IMAGE_TYPES = ['image/jpeg', 'image/png', 'image/gif', 'image/webp'];

    /**
     * base url of the Mistral API, used when the handler record sets no url
     */
    protected const DEFAULT_URL = 'https://api.mistral.ai';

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
        $contentBlocks = $this->mapToMistralContent($parts);

        $model = $this->config->model ?? 'mistral-large-latest';
        $maxTokens = $this->config->max_tokens ?? 8096;

        $messages = [];

        if ($params?->responseJsonSchema) {
            $messages[] = [
                'role'    => 'system',
                'content' => 'Respond with a valid JSON object matching this JSON schema: ' .
                    json_encode($this->toResponseSchema($params->responseJsonSchema, false)) .
                    '. Output only raw JSON — no markdown, no code fences, no explanation.'
            ];
        } elseif ($params?->responseItemsSchema) {
            $messages[] = [
                'role'    => 'system',
                'content' => 'Respond with a valid JSON array of objects matching this JSON schema: ' .
                    json_encode($this->toResponseSchema($params->responseItemsSchema, true)) .
                    '. Output only a raw JSON array — no markdown, no code fences, no explanation.'
            ];
        }

        $messages[] = ['role' => 'user', 'content' => $contentBlocks];

        $payload = [
            'model'      => $model,
            'max_tokens' => $maxTokens,
            'messages'   => $messages
        ];

        if ($params?->responseJsonSchema || $params?->responseItemsSchema) {
            $payload['response_format'] = ['type' => 'json_object'];
        }

        $curl = curl_init();

        $curlOptions = [
            CURLOPT_SSL_VERIFYPEER => 0,
            CURLOPT_SSL_VERIFYHOST => 0,
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_URL            => $this->getEndpointUrl('/v1/chat/completions'),
            CURLOPT_POSTFIELDS     => json_encode($payload),
            CURLOPT_CUSTOMREQUEST  => 'POST',
            CURLOPT_HTTPHEADER     => [
                "Authorization: Bearer {$this->config->api_key}",
                'Content-Type: application/json',
            ]
        ];

        curl_setopt_array($curl, $curlOptions);

        $logEntryHandler = new APILogEntryHandler();
        $logEntryHandler->generateOutgoingLogEntry($curlOptions, '/mistral/chat/completions');
        $logEntryHandler->writeOutogingLogEntry();

        $attempt = 0;
        $maxAttempts = 5;
        $response = null;
        $info = [];

        while ($attempt < $maxAttempts) {

            $attempt++;

            $response = json_decode(curl_exec($curl));
            $info = curl_getinfo($curl);

            # 429 = rate limit, 503 = service unavailable — both are transient
            $serverUnavailable = $info['http_code'] == 503 || $info['http_code'] == 429;

            if (isset($response->choices[0]->message)) {

                $logEntryHandler->updateOutgoingLogEntry($curl, $response);

                $this->reportUsage($response->model ?? null, $this->toTokenUsage($response->usage ?? null));
                return $response->choices[0]->message;

            } elseif ($serverUnavailable) {

                sleep(1);

                # Reset connection to reuse cURL handle without previous error state
                curl_setopt($curl, CURLOPT_FRESH_CONNECT, true);

            } else {

                # any error except server unavailable will abort the retry attempts
                throw new Exception("Failed to generate content: {$response?->type}: {$response?->message}");
            }
        }

        curl_close($curl);

        if ($info['http_code'] >= 400) {
            throw new Exception("Failed to generate content: {$response?->type}: {$response?->message}");
        }

        return $response;
    }

    /**
     * map input parts to Mistral content blocks
     * @param array $parts
     * @return array
     * @throws \Exception
     */
    private function mapToMistralContent(array $parts): array
    {
        $blocks = [];

        foreach ($parts as $part) {
            $blocks[] = match ($part->type) {
                'text' => ['type' => 'text', 'text' => $part->content],
                'file' => $this->handleInputFilePart($part),
                default => throw new InvalidArgumentException("Unknown part type: {$part->type}")
            };
        }

        return $blocks;
    }

    /**
     * handle input file part and return a Mistral content block
     * @param AIInputPart $part
     * @return array
     * @throws \Exception
     */
    private function handleInputFilePart(AIInputPart $part): array
    {
        $path = UploadStream::getFilePath($part->md5);
        $size = UploadStream::getFileSize($part->md5);

        return match (true) {
            # .eml / .msg file - the parser tells the two apart by the file's own content
            $part->mime === 'message/rfc822'
                || str_starts_with($part->mime, 'application/vnd.ms-outlook')
                || $part->mime === 'application/x-msg' =>
                $this->formatEmailMessage(SpiceMailParse::parseFile($path, null, false)->toParseEmailObject()),

            # PDF document
            $part->mime === 'application/pdf' =>
                $this->formatPdfDocument($part),

            # Supported images
            in_array($part->mime, self::SUPPORTED_IMAGE_TYPES, true) =>
                $this->formatInlineImage($part),

            # Default fallback (logs, text, unsupported binary)
            default => $this->formatUnsupportedFileAsText($part, $size)
        };
    }

    /**
     * format email message as a Mistral text block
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
     * format image as a data URI image_url block
     * @param AIInputPart $part
     * @return array
     */
    private function formatInlineImage(AIInputPart $part): array
    {
        $data = UploadStream::getFileContentBase64($part->md5);

        return [
            'type'      => 'image_url',
            'image_url' => [
                'url' => "data:{$part->mime};base64,{$data}"
            ]
        ];
    }

    /**
     * format PDF as a document_url block
     * @param AIInputPart $part
     * @return array
     */
    private function formatPdfDocument(AIInputPart $part): array
    {
        $data = UploadStream::getFileContentBase64($part->md5);

        return [
            'type'         => 'document_url',
            'document_url' => "data:application/pdf;base64,{$data}"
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
            throw new InvalidArgumentException("MistralHandler: File '{$part->mime}' ({$sizeMb}MB) is unsupported and exceeds the {$limitMb}MB text limit.");
        }

        $content = UploadStream::getFileContentBase64($part->md5);

        return [
            'type' => 'text',
            'text' => "--- START OF FILE: {$part->mime} ---\n" . $content . "\n--- END OF FILE ---"
        ];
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
            array_push($chatMessages, ...$this->mapToMistralMessages($message));
        }

        $payload = [
            'model' => $this->config->model ?? 'mistral-large-latest',
            'max_tokens' => $params?->max_tokens ?? $this->config->max_tokens ?? 8096,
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
            '/mistral/chat/completions'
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
            $arguments = $toolCall->function->arguments ?? '';
            # Mistral may return the arguments already decoded instead of as a JSON string
            $decoded = is_string($arguments) ? json_decode($arguments, true) : json_decode(json_encode($arguments), true);
            $toolCalls[] = new AIToolCall($toolCall->id, $toolCall->function->name, $decoded ?: []);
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
        return new AITokenUsage((int)($usage->prompt_tokens ?? 0), (int)($usage->completion_tokens ?? 0));
    }

    /**
     * maps a provider neutral message to one or more Mistral chat messages, tool results become separate tool messages
     * @param array{role: string, content: array} $message
     * @return array
     * @throws \Exception
     */
    private function mapToMistralMessages(array $message): array
    {
        if ($message['role'] === 'assistant') {
            return [$this->mapAssistantMessage($message['content'])];
        }

        $chatMessages = [];
        $parts = [];

        foreach ($message['content'] as $block) {
            if ($block['type'] === 'tool_result') {
                $chatMessages[] = ['role' => 'tool', 'tool_call_id' => $block['id'], 'name' => $block['name'], 'content' => $block['content']];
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
     * maps the blocks of a provider neutral assistant message to a Mistral assistant message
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
     * maps a text or file block of a provider neutral user message to a Mistral content part
     * @param array $block
     * @return array
     * @throws \Exception
     */
    private function mapUserBlock(array $block): array
    {
        return match ($block['type']) {
            'text' => ['type' => 'text', 'text' => $block['text']],
            'file' => $this->mapToolFilePart($this->fileBlockToPart($block)),
            default => throw new InvalidArgumentException("Unknown content block type: {$block['type']}")
        };
    }

    /**
     * maps a stored or inline file part to a Mistral content part, PDFs and unsupported binaries become a text note
     * @param AIInputPart $part
     * @return array
     * @throws \Exception
     */
    private function mapToolFilePart(AIInputPart $part): array
    {
        $filename = $part->filename ?: 'file';

        return match (true) {
            $part->mime === 'message/rfc822'
                || str_starts_with($part->mime, 'application/vnd.ms-outlook')
                || $part->mime === 'application/x-msg' =>
                $this->formatEmailMessage($this->parseEmailFilePart($part)),
            in_array($part->mime, self::SUPPORTED_IMAGE_TYPES, true) =>
                ['type' => 'image_url', 'image_url' => "data:{$part->mime};base64,{$this->getBase64Content($part)}"],
            $part->mime === 'application/json' || str_starts_with($part->mime, 'text/') =>
                ['type' => 'text', 'text' => "--- FILE: $filename ---\n" . base64_decode($this->getBase64Content($part))],
            default => ['type' => 'text', 'text' => "[file $filename ({$part->mime}) is not supported and was omitted]"]
        };
    }

    /**
     * parses an .eml/.msg file part from the stored file when md5 is given, from its inline base64 content otherwise
     * @param AIInputPart $part
     * @return ParseEmailObject
     * @throws \Exception
     */
    private function parseEmailFilePart(AIInputPart $part): ParseEmailObject
    {
        $mail = $part->md5
            ? SpiceMailParse::parseFile(UploadStream::getFilePath($part->md5), null, false)
            : SpiceMailParse::parseContent(base64_decode($part->content ?? ''), null, false);

        return $mail->toParseEmailObject();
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
