<?php
/***** SPICE-HEADER-SPACEHOLDER *****/

namespace SpiceCRM\includes\GenerativeAI\aimetatools;

use SpiceCRM\includes\GenerativeAI\agents\AILabels;
use SpiceCRM\includes\GenerativeAI\agents\AIMetaTool;
use SpiceCRM\includes\GenerativeAI\agents\AIToolCall;
use SpiceCRM\includes\GenerativeAI\agents\AIToolDefinition;

/**
 * lets the declaring agent set the language of the session from the message of the user, e.g. the agent of the public assistant whose anonymous visitors have no language preference
 */
class AIUserLanguageMetaTool extends AIMetaTool
{
    /**
     * the tool that sets the language of the user
     * @return AIToolDefinition
     */
    public function getDefinition(): AIToolDefinition
    {
        return new AIToolDefinition('set_user_language', 'sets the language of the conversation to the language the user writes in; the language in the runtime context is the language of the conversation so far, at the start only the language of the browser of the user. Call it first, before your other tool calls, whenever the latest message of the user is written in another language than the one in the runtime context, e.g. in your first response or when the user switches the language; this takes precedence over keeping the language of the runtime context. The progress the user sees and your answer then use the new language.', [
            'type' => 'object',
            'properties' => ['language' => ['type' => 'string', 'description' => 'ISO 639-1 code of the language of the user message, e.g. de or fr']],
            'required' => ['language'],
        ]);
    }

    /**
     * sets the language of the session and of the current request when the message of the user is written in another language than the session
     * @param array $prompt
     * @param AIToolCall $call
     * @return array{content: string, isError: bool}
     * @throws \Exception when the translations can not be read
     */
    public function handle(array $prompt, AIToolCall $call): array
    {
        $language = AILabels::resolveLanguage((string)($call->arguments['language'] ?? ''));
        if ($language === null) {
            return ['content' => 'language must be an ISO 639-1 code, e.g. de', 'isError' => true];
        }

        if ($this->session && $this->session->language === $language) {
            return ['content' => "The language of the user is already $language.", 'isError' => false];
        }

        AILabels::setRequestLanguage($language);
        if ($this->session) $this->session->language = $language;

        return ['content' => "The language of the user is now $language: write every text the user reads in this language.", 'isError' => false];
    }
}
