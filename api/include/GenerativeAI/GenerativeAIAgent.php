<?php

namespace SpiceCRM\includes\GenerativeAI;

use SpiceCRM\includes\GenerativeAI\agents\AIPromptRepository;
use SpiceCRM\includes\GenerativeAI\handlers\GenerativeAIHandlerBase;
use SpiceCRM\includes\SpiceBeans\SpiceBean;
use SpiceCRM\includes\SpiceDictionary\database\DBManagerFactory;
use SpiceCRM\includes\ErrorHandlers\Exception;
use SpiceCRM\includes\SpiceTemplateCompiler\Compiler;

class GenerativeAIAgent
{
    /**
     * @var array{int, string | object{content: string, md5: string, mime: string}} stores the inputs for the prompt
     */
    private array $inputs;
    /**
     * @var object|mixed|null the prompt params
     */
    private ?object $params;
    /**
     * @var SpiceBean|null the bean that the prompt is related to
     */
    private ?SpiceBean $bean;
    /**
     * @var string|null the language of the prompt
     */
    private ?string $language;
    /**
     * @var GenerativeAIHandlerBase|null stores the generative ai handler instance
     */
    private ?GenerativeAIHandlerBase $handler;

    /**
     * the name of the prompt, the agent its requests are logged under
     */
    private string $promptName;

    /**
     * whether the prompt is set to have its requests logged
     */
    private bool $isLogged;

    /**
     * load the prompt from the DB and set the properties
     * @param string $idOrName
     * @param string|null $language
     * @param SpiceBean|null $bean
     * @throws \Exception
     */
    public function __construct(string $idOrName, ?string $language = null, ?SpiceBean $bean = null)
    {
        $db = DBManagerFactory::getInstance();
        $idOrName = $db->quote($idOrName);
        $row = $db->fetchOne("SELECT * FROM sysaiprompts WHERE id = '$idOrName' OR name = '$idOrName'");
        if (!$row) {
            $row = $db->fetchOne("SELECT * FROM syscustomaiprompts WHERE id = '$idOrName' OR name = '$idOrName'");
        }

        if (!$row) {
            throw new Exception("Prompt with ID '$idOrName' not found");
        }

        $this->bean = $bean;
        $this->promptName = $row['name'];
        $this->isLogged = !empty($row['log_requests']);
        $this->params = json_decode($row['prompt_params']);
        $this->language = $language ?? 'en_us';
        $this->inputs = [...$this->parseText($row['prompt_text'], $bean), ...AIPromptRepository::getInputMethodTexts($row['id'], $bean)];

        $this->initHandlerInstance($row['id']);
    }

    /**
     * parse the text with the bean data
     * @param string $text
     * @param SpiceBean|null $bean
     * @return array
     */
    private function parseText(string $text, ?SpiceBean $bean): array
    {
        $rawText = $text;

        if ($bean) {
            $templateCompiler = new Compiler($this);
            $text = $templateCompiler->compileblock($text, ['bean' => $this->bean], $this->language, true);
        }

        # a prompt text that came out of the compiler unchanged is identical on every submission - no
        # bean, or a text with nothing in it to substitute - so mark it cacheable to avoid re-billing
        # the same instructions on every call. A prompt that does carry a record into its text cannot
        # be cached, its instructions differ per record
        return [$text === $rawText ? (object)['content' => $text, 'cacheable' => true] : $text];
    }

    /**
     * submit the prompt to the AI service provider and return the result
     * @return object
     * @throws Exception
     */
    public function submit(): object
    {
        return $this->handler->forAgent($this->promptName, $this->isLogged)->generateContent($this->inputs, $this->params);
    }

    /**
     * initialize a new handler instance by the relationship id or system default
     * @param string $id
     * @return void
     * @throws \Exception
     */
    private function initHandlerInstance(string $id): void
    {
        $db = DBManagerFactory::getInstance();
        $handlerId = $db->getOne("SELECT handler_id FROM sysaihandlers_sysaiprompts WHERE prompt_id = '$id' OR custom_prompt_id = '$id'");

        $this->handler = GenerativeAIFactory::getInstance($handlerId);
    }

    /**
     * append an input to the prompt
     * @param string | object{content: string, md5: string, mime: string} $input
     * @return void
     */
    public function appendInput(object|string $input): void
    {
        $this->inputs[] = $input;
    }

    /**
     * whether the prompt itself defines the shape of its answer
     * @return bool
     */
    public function hasResponseSchema(): bool
    {
        return !empty($this->params?->responseJsonSchema) || !empty($this->params?->responseItemsSchema);
    }

    /**
     * the answer text of a submit result, whichever provider answered
     * @param object $response
     * @return string
     */
    public static function getResponseText(object $response): string
    {
        return (string)($response->text ?? $response->parts[0]->text ?? '');
    }
}