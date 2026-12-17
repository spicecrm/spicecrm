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

class GeminiHandler extends GenerativeAIHandlerBase
{

    /**
     * model used when the handler config does not set one
     */
    private const DEFAULT_MODEL = 'gemini-3.1-pro-preview';

    /**
     * base url of the Gemini API, used when the handler record sets no url
     */
    protected const DEFAULT_URL = 'https://generativelanguage.googleapis.com';

    /**
     * inline file limit 10MB
     */
    private int $inlineFileLimit = 10485760;

    /**
     * generate an AI content from the input
     * @param string | object{content: string, md5: string, mime: string} | array{int, string | object{content: string, md5: string, mime: string}} $input
     * @param object|null $params
     * @return object
     * @throws \Exception
     */
    protected function requestContent(string|array|object $input, ?object $params): object
    {
        $curl = curl_init();

        $parts = $this->normalizeInput($input);
        $geminiParts = $this->mapToGeminiParts($parts);

        $payload = [
            'contents' => [['parts' => $geminiParts]],
        ];

        if ($params?->responseJsonSchema) {
            $payload['generationConfig'] = [
                'responseMimeType' => 'application/json',
                'responseJsonSchema' => $this->toResponseSchema($params->responseJsonSchema, false)
            ];
        } else if ($params?->responseItemsSchema) {
            $payload['generationConfig'] = [
                'responseMimeType' => 'application/json',
                'responseJsonSchema' => $this->toResponseSchema($params->responseItemsSchema, true)
            ];
        }

        $model = $this->config->model ?? self::DEFAULT_MODEL;

        $curlOptions = [
            CURLOPT_SSL_VERIFYPEER => 0,
            CURLOPT_SSL_VERIFYHOST => 0,
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_URL            => $this->getEndpointUrl("/v1beta/models/$model:generateContent"),
            CURLOPT_POSTFIELDS => json_encode($payload),
            CURLOPT_CUSTOMREQUEST => 'POST',
            CURLOPT_HTTPHEADER     => [
                "x-goog-api-key: {$this->config->api_key}",
                'Content-Type: application/json',
            ]
        ];

        curl_setopt_array($curl, $curlOptions);

        $logEntryHandler = new APILogEntryHandler();
        $logEntryHandler->generateOutgoingLogEntry($curlOptions, '/google/generative');
        $logEntryHandler->writeOutogingLogEntry();

        $attempt = 0;
        $maxAttempts = 5;
        $response = null;

        while ($attempt < $maxAttempts) {

            $attempt++;

            $response = json_decode(curl_exec($curl));
            $info = curl_getinfo($curl);

            $serverUnavailable = $response?->error?->code == 503;

            if (!$response->error) {

                $logEntryHandler->updateOutgoingLogEntry($curl, $response);

                $this->reportUsage($response->modelVersion ?? null, $this->toTokenUsage($response->usageMetadata ?? null));
                return $response->candidates[0]->content;

            } else if ($serverUnavailable) {

                sleep(1);

                # Reset connection to reuse cURL handle without previous error state
                curl_setopt($curl, CURLOPT_FRESH_CONNECT, true);

            } else {

                # any error except the server unavailable will abort the retry attempts
                throw new Exception("Failed to generate content: Error Code: {$response->error->code}: {$response->error->message}");
            }
        }

        # after 5 retry attempts with error response close and throw error

        if ($info['http_code'] >= 400) {
            throw new Exception("Failed to generate content: Error Code: {$response->error->code}: {$response->error->message}");
        }

        return $response;
    }

    /**
     * map input parts to gemini parts
     * @param array $parts
     * @return array
     * @throws \Exception
     */
    private function mapToGeminiParts(array $parts): array
    {
        $mapped = [];

        foreach ($parts as $part) {
            $mapped[] = match ($part->type) {
                'text' => [
                    'text' => $part->content
                ],
                'file' => $this->handleInputFilePart($part),
                default => throw new InvalidArgumentException("Unknown part type: {$part->type}")
            };
        }

        return $mapped;
    }

    /**
     * handle a stored (md5) or inline (base64 content) input file part
     * @param AIInputPart $part
     * @return array[]|string[]
     * @throws \Exception
     */
    private function handleInputFilePart(AIInputPart $part): array
    {
        $size = $this->getPartSize($part);

        return match (true) {
            # .eml / .msg file - the parser tells the two apart by the file's own content
            $part->mime === 'message/rfc822'
            || str_starts_with($part->mime, 'application/vnd.ms-outlook')
            || $part->mime === 'application/x-msg' =>
            $this->formatEmailMessage($this->parseEmailFilePart($part)),

            # Supported files (Images, Video, Audio, PDF) - the resumable upload streams from disk, so inline content is always sent inline
            $this->isSupportedByGemini($part->mime) => (empty($part->md5) || $size <= $this->inlineFileLimit)
                ? $this->formatInlineFile($part)
                : $this->formatAsFileReference($part),

            # Default Fallback (Logs, Text, etc.)
            default => $this->formatUnsupportedFileAsText($part, $size)
        };
    }

    /**
     * format unsupported file parts as text
     * @param AIInputPart $part
     * @param int $size
     * @return string[]
     */
    private function formatUnsupportedFileAsText(AIInputPart $part, int $size): array
    {
        # 2MB max size for raw text
        $textSizeLimit = 2097152;

        if ($size > $textSizeLimit) {
            $sizeMb = round($size / 1048576, 2);
            $limitMb = $textSizeLimit / 1048576;
            throw new InvalidArgumentException("GeminiHandler: File '{$part->mime}' ({$sizeMb}MB) is unsupported and exceeds the {$limitMb}MB text limit.");
        }

        $content = $this->getBase64Content($part);

        return [
            'text' => "--- START OF FILE: {$part->mime} ---\n" . $content . "\n--- END OF FILE ---"
        ];
    }

    /**
     * gets the base64 content of a file part, the stored file when md5 is given, its inline content otherwise
     * @param AIInputPart $part
     * @return string
     */
    private function getBase64Content(AIInputPart $part): string
    {
        return !empty($part->md5) ? UploadStream::getFileContentBase64($part->md5) : ($part->content ?? '');
    }

    /**
     * gets the byte size of a file part, the stored file when md5 is given, its decoded inline content otherwise
     * @param AIInputPart $part
     * @return int
     */
    private function getPartSize(AIInputPart $part): int
    {
        return !empty($part->md5) ? UploadStream::getFileSize($part->md5) : strlen(base64_decode($part->content ?? ''));
    }

    /**
     * parses an .eml/.msg file part from the stored file when md5 is given, from its inline base64 content otherwise
     * @param AIInputPart $part
     * @return ParseEmailObject
     * @throws \Exception
     */
    private function parseEmailFilePart(AIInputPart $part): ParseEmailObject
    {
        $mail = !empty($part->md5)
            ? SpiceMailParse::parseFile(UploadStream::getFilePath($part->md5), null, false)
            : SpiceMailParse::parseContent(base64_decode($part->content ?? ''), null, false);

        return $mail->toParseEmailObject();
    }

    /**
     * format .msg parts for AI
     * @param ParseEmailObject $msg
     * @return array
     */
    private function formatEmailMessage(ParseEmailObject $msg): array
    {
        $type = $msg->isHtml ? 'HTML' : 'Plain Text';

        return [
            'text' => "--- START OF FILE: $type EMAIL METADATA --- \n" .
                "FROM: $msg->from \n" .
                "SUBJECT: $msg->subject \n" .
                "DATE: $msg->date_sent \n" .
                "CONTENT: $msg->body \n" .
                "--- END OF FILE ---"
        ];
    }

    /**
     * format inline file parts
     * @param AIInputPart $part
     * @return array[]
     */
    private function formatInlineFile(AIInputPart $part): array
    {
        return [
            'inline_data' => [
                'mime_type' => $part->mime,
                'data'      => $this->getBase64Content($part)
            ]
        ];
    }

    /**
     * upload file and return a format file part as file reference
     * @param AIInputPart $part
     * @return array[]
     * @throws \Exception
     */
    private function formatAsFileReference(AIInputPart $part): array
    {
        $uploadUrl = $this->startFileUpload($part);
        $fileUri = $this->streamFileUpload($part, $uploadUrl);

        return [
            'file_data' => [
                'mime_type' => $part->mime,
                'file_uri'  => $fileUri
            ]
        ];
    }

    /**
     * Handshake with Google for large files
     * @throws \Exception
     */
    private function startFileUpload(AIInputPart $part): string
    {
        $size = UploadStream::getFileSize($part->md5);
        $url = $this->getEndpointUrl("/upload/v1beta/files?key={$this->config->api_key}");

        $headers = [
            "X-Goog-Upload-Protocol: resumable",
            "X-Goog-Upload-Command: start",
            "X-Goog-Upload-Header-Content-Length: $size",
            "X-Goog-Upload-Header-Content-Type: $part->mime",
            "Content-Type: application/json",
        ];

        $ch = curl_init($url);
        curl_setopt($ch, CURLOPT_POST, true);
        curl_setopt($ch, CURLOPT_HTTPHEADER, $headers);
        curl_setopt($ch, CURLOPT_POSTFIELDS, json_encode(["file" => ["display_name" => $part->md5]]));
        curl_setopt($ch, CURLOPT_RETURNTRANSFER, true);
        curl_setopt($ch, CURLOPT_HEADER, true);

        $response = curl_exec($ch);

        preg_match('/X-Goog-Upload-URL: (.+)/i', $response, $matches);
        $uploadUrl = trim($matches[1]);

        if (!$uploadUrl) {
            throw new \Exception("Upload handshake failed");
        }

        return $uploadUrl;
    }

    /**
     * Stream bytes from disk to Google (Memory Safe)
     */
    private function streamFileUpload(AIInputPart $part, string $uploadUrl): string
    {
        $filePath = UploadStream::getFilePath($part->md5);
        $fileSize = UploadStream::getFileSize($part->md5);
        $handle = fopen($filePath, 'rb');

        $ch = curl_init($uploadUrl);

        curl_setopt($ch, CURLOPT_PUT, true);
        curl_setopt($ch, CURLOPT_INFILE, $handle);
        curl_setopt($ch, CURLOPT_INFILESIZE, $fileSize);
        curl_setopt($ch, CURLOPT_RETURNTRANSFER, true);

        curl_setopt($ch, CURLOPT_HTTPHEADER, [
            "Content-Length: $fileSize",
            "X-Goog-Upload-Offset: 0",
            "X-Goog-Upload-Command: upload, finalize"
        ]);

        $rawResponse = curl_exec($ch);
        $httpCode = curl_getinfo($ch, CURLINFO_HTTP_CODE);
        $curlError = curl_error($ch);

        fclose($handle);

        # Debugging: If it failed, we need to know why
        if ($rawResponse === false) {
            throw new \Exception("CURL Error: " . $curlError);
        }

        if ($httpCode !== 200 && $httpCode !== 201) {
            throw new \Exception("Upload failed with HTTP $httpCode: " . $rawResponse);
        }

        $result = json_decode($rawResponse);

        return $result->file->uri ?? '';
    }

    /**
     * check if Gemini supports the mime type
     * @param string $mime
     * @return bool
     */
    private function isSupportedByGemini(string $mime): bool
    {
        return in_array(strtolower($mime), ['image/png', 'image/jpeg', 'image/webp', 'image/heic', 'image/heif', 'image/gif', 'image/bmp', 'image/tiff', 'audio/wav', 'audio/mp3', 'audio/aiff', 'audio/aac', 'audio/ogg', 'audio/flac', 'audio/mpeg', 'audio/mp4', 'audio/webm', 'video/mp4', 'video/mpeg', 'video/mov', 'video/quicktime', 'video/x-flv', 'video/mpg', 'video/webm', 'video/wmv', 'video/3gpp', 'application/pdf', 'text/plain', 'text/csv', 'text/html', 'text/md', 'text/xml', 'text/css', 'text/javascript', 'application/json', 'application/x-javascript', 'text/rtf', 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet', 'application/vnd.ms-excel'], true);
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
        $model = $this->config->model ?? self::DEFAULT_MODEL;

        $payload = [
            'contents' => array_map(fn(array $message): array => $this->mapToGeminiContent($message), $messages),
            'generationConfig' => ['maxOutputTokens' => $params?->max_tokens ?? $this->config->max_tokens ?? 8096],
        ];

        if (!empty($system)) {
            $payload['systemInstruction'] = ['parts' => [['text' => $system]]];
        }

        if (!empty($tools)) {
            $payload['tools'] = [['functionDeclarations' => array_map(fn(AIToolDefinition $tool): array => $this->mapFunctionDeclaration($tool), $tools)]];
        }

        $response = $this->postJson(
            $this->getEndpointUrl("/v1beta/models/$model:generateContent"),
            ['x-goog-api-key' => $this->config->api_key],
            $payload,
            '/google/generative'
        );

        return $this->parseToolResponse($response);
    }

    /**
     * maps a tool definition to a Gemini function declaration, omitting the parameters when the schema has no properties
     * @param AIToolDefinition $tool
     * @return array
     */
    private function mapFunctionDeclaration(AIToolDefinition $tool): array
    {
        $declaration = ['name' => $tool->name, 'description' => $tool->description];
        $schema = $this->sanitizeSchema($tool->inputSchema);

        if (!empty($schema['properties'])) {
            $declaration['parameters'] = $schema;
        }

        return $declaration;
    }

    /**
     * converts a Gemini response into a provider neutral tool response, generating ids for the function calls
     * @param object $response
     * @return AIToolResponse
     * @throws \Exception
     */
    private function parseToolResponse(object $response): AIToolResponse
    {
        $candidate = $response->candidates[0] ?? null;
        $text = '';
        $toolCalls = [];

        foreach ($candidate?->content?->parts ?? [] as $part) {
            if (isset($part->text) && empty($part->thought)) {
                $text .= $part->text;
            } elseif (isset($part->functionCall)) {
                $meta = isset($part->thoughtSignature) ? ['thoughtSignature' => $part->thoughtSignature] : [];
                $arguments = json_decode(json_encode($part->functionCall->args ?? new \stdClass()), true) ?: [];
                $toolCalls[] = new AIToolCall('call_' . bin2hex(random_bytes(6)), $part->functionCall->name, $arguments, $meta);
            }
        }

        $tokenUsage = $this->toTokenUsage($response->usageMetadata ?? null);

        return new AIToolResponse($text, $toolCalls, $candidate?->finishReason ?? null, $response->modelVersion ?? null, $tokenUsage);
    }

    /**
     * the token usage of a generate content response, thinking tokens count as output
     * @param object|null $usage the usageMetadata block of the response
     * @return AITokenUsage
     */
    protected function toTokenUsage(?object $usage): AITokenUsage
    {
        $output = (int)($usage->candidatesTokenCount ?? 0) + (int)($usage->thoughtsTokenCount ?? 0);

        return new AITokenUsage((int)($usage->promptTokenCount ?? 0), $output, (int)($usage->cachedContentTokenCount ?? 0));
    }

    /**
     * maps a provider neutral message to a Gemini content entry
     * @param array{role: string, content: array} $message
     * @return array
     * @throws \Exception
     */
    private function mapToGeminiContent(array $message): array
    {
        return [
            'role' => $message['role'] === 'assistant' ? 'model' : 'user',
            'parts' => array_map(fn(array $block): array => $this->mapToGeminiPart($block), $message['content']),
        ];
    }

    /**
     * maps a provider neutral content block to a Gemini part
     * @param array $block
     * @return array
     * @throws \Exception
     */
    private function mapToGeminiPart(array $block): array
    {
        return match ($block['type']) {
            'text' => ['text' => $block['text']],
            'file' => $this->handleInputFilePart($this->fileBlockToPart($block)),
            'tool_call' => $this->mapFunctionCallPart($block),
            'tool_result' => $this->mapFunctionResponsePart($block),
            default => throw new InvalidArgumentException("Unknown content block type: {$block['type']}")
        };
    }

    /**
     * maps a tool_call block to a Gemini functionCall part, echoing back the thought signature Gemini returned with it
     * @param array{name: string, arguments: array, meta?: array} $block
     * @return array
     */
    private function mapFunctionCallPart(array $block): array
    {
        $part = ['functionCall' => ['name' => $block['name'], 'args' => (object)$block['arguments']]];

        if (!empty($block['meta']['thoughtSignature'])) {
            $part['thoughtSignature'] = $block['meta']['thoughtSignature'];
        }

        return $part;
    }

    /**
     * maps a tool_result block to a Gemini functionResponse part, the result is wrapped so the response is always an object
     * @param array{name: string, content: string} $block
     * @return array
     */
    private function mapFunctionResponsePart(array $block): array
    {
        $decoded = json_decode($block['content'], true);

        return [
            'functionResponse' => [
                'name' => $block['name'],
                'response' => ['result' => is_array($decoded) ? $decoded : $block['content']],
            ],
        ];
    }
}
