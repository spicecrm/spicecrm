<?php
/***** SPICE-HEADER-SPACEHOLDER *****/

namespace SpiceCRM\includes\GenerativeAI\aimetatools;

use SpiceCRM\includes\GenerativeAI\agents\AILabels;
use SpiceCRM\includes\GenerativeAI\agents\AIToolCall;
use SpiceCRM\includes\GenerativeAI\agents\AIToolDefinition;
use SpiceCRM\includes\GenerativeAI\agents\AIToolGuard;
use SpiceCRM\includes\utils\HtmlUtils;
use Throwable;

/**
 * website reader for any website: offers the agent a tool that reads a page of the websites in its prompt_params (see AIWebsiteMetaToolBase) as plain text, never a page of another website
 */
class AIWebsiteReaderMetaTool extends AIWebsiteMetaToolBase
{
    /**
     * the name of the tool
     */
    private const TOOL_NAME = 'read_website_page';

    /**
     * the definition of the tool that reads a website page
     * @return AIToolDefinition
     */
    public function getDefinition(): AIToolDefinition
    {
        return new AIToolDefinition(
            self::TOOL_NAME,
            'Reads a page of the websites you may read and returns its title and text. Use only addresses you were given or found with the website search, never guess one.',
            [
                'type' => 'object',
                'properties' => [
                    'url' => ['type' => 'string', 'description' => 'the full address of the page'],
                ],
                'required' => ['url'],
            ]
        );
    }

    /**
     * reads the page as plain text, refused for an address that is not on a website of the calling agent
     * @param array $prompt
     * @param AIToolCall $call
     * @return array{content: string, isError: bool}
     */
    public function handle(array $prompt, AIToolCall $call): array
    {
        $url = trim((string)($call->arguments['url'] ?? ''));
        $websites = $this->getWebsites($prompt);

        if ($this->findWebsite($url, $websites) === null) {
            return ['content' => 'Not allowed: read only pages of ' . implode(', ', array_column($websites, 'url')) . '.', 'isError' => true];
        }

        try {
            $page = $this->fetch($url, $websites);
        } catch (Throwable $e) {
            return ['content' => $e->getMessage(), 'isError' => true];
        }

        if (!str_starts_with($page['contentType'], 'text/html') && !str_starts_with($page['contentType'], 'text/plain')) {
            return ['content' => "$url is no text page ({$page['contentType']}).", 'isError' => true];
        }

        $title = preg_match('#<title[^>]*>(.*?)</title>#is', $page['body'], $match) ? trim(html_entity_decode($match[1], ENT_QUOTES | ENT_HTML5, 'UTF-8')) : '';
        $text = mb_substr(HtmlUtils::toText($page['body']), 0, AIToolGuard::MAX_RESULT_CHARS);

        return ['content' => "Title: $title\nURL: {$page['url']}\n\n$text", 'isError' => false];
    }

    /**
     * shows the read as a step, e.g. "Read website page: https://www.example.com/en/pricing"
     * @param AIToolCall $call
     * @param array{content: string, isError: bool} $outcome
     * @return string|null
     */
    public function describeStep(AIToolCall $call, array $outcome): ?string
    {
        return AILabels::translateName('LBL_AI_TOOL_', self::TOOL_NAME) . ': ' . trim((string)($call->arguments['url'] ?? ''));
    }
}
