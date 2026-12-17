<?php
/***** SPICE-HEADER-SPACEHOLDER *****/

namespace SpiceCRM\includes\GenerativeAI\aimetatools;

use SimpleXMLElement;
use SpiceCRM\includes\ErrorHandlers\Exception;
use SpiceCRM\includes\GenerativeAI\agents\AILabels;
use SpiceCRM\includes\GenerativeAI\agents\AIToolCall;
use SpiceCRM\includes\GenerativeAI\agents\AIToolDefinition;
use Throwable;

/**
 * website search for any website: offers the agent a tool that finds the pages of the websites in its prompt_params (see AIWebsiteMetaToolBase) whose address matches keywords, from the sitemaps the websites publish (robots.txt, else /sitemap.xml); read a found page with the website reader tool
 */
class AIWebsiteSearchMetaTool extends AIWebsiteMetaToolBase
{
    /**
     * the name of the tool
     */
    private const TOOL_NAME = 'search_website';

    /**
     * the page addresses of the websites read in this request, by website url
     * @var array<string, string[]>
     */
    private static array $pageUrls = [];

    /**
     * the definition of the tool that searches the websites
     * @return AIToolDefinition
     */
    public function getDefinition(): AIToolDefinition
    {
        return new AIToolDefinition(
            self::TOOL_NAME,
            'Finds pages of the websites you may read whose address matches keywords, best match first, e.g. product, feature and pricing pages. Returns the addresses; read a page with the website reader tool.',
            [
                'type' => 'object',
                'properties' => [
                    'searchTerm' => ['type' => 'string', 'description' => '1 to 3 keywords, in the language of the website addresses, usually English'],
                    'limit' => ['type' => 'integer', 'description' => 'maximum number of pages, 1 to 20, default 5'],
                ],
                'required' => ['searchTerm'],
            ]
        );
    }

    /**
     * searches the sitemaps of the websites of the calling agent
     * @param array $prompt
     * @param AIToolCall $call
     * @return array{content: string, isError: bool}
     */
    public function handle(array $prompt, AIToolCall $call): array
    {
        $keywords = self::toWords((string)($call->arguments['searchTerm'] ?? ''));
        $limit = max(1, min(20, (int)($call->arguments['limit'] ?? 5)));
        $websites = $this->getWebsites($prompt);

        if (empty($keywords)) return ['content' => 'searchTerm is empty', 'isError' => true];
        if (empty($websites)) return ['content' => 'No website is configured for you.', 'isError' => true];

        $matches = [];

        foreach ($websites as $website) {
            try {
                foreach ($this->getPageUrls($website, $websites) as $url) {
                    $score = $this->score($url, $keywords);
                    if ($score > 0) {
                        $matches[] = ['url' => $url, 'website' => $website['name'], 'score' => $score];
                    }
                }
            } catch (Throwable $e) {
                return ['content' => "The website {$website['name']} could not be searched: {$e->getMessage()}", 'isError' => true];
            }
        }

        # the best match first, a shorter address before a longer one with the same score
        usort($matches, fn(array $a, array $b): int => [$b['score'], strlen($a['url'])] <=> [$a['score'], strlen($b['url'])]);
        $pages = array_map(fn(array $match): array => ['website' => $match['website'], 'url' => $match['url']], array_slice($matches, 0, $limit));

        return ['content' => empty($pages) ? 'No page address matches. Retry with fewer or more general keywords.' : json_encode($pages, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE), 'isError' => false];
    }

    /**
     * shows the search as a step without its search term, e.g. "Search website"
     * @param AIToolCall $call
     * @param array{content: string, isError: bool} $outcome
     * @return string|null
     */
    public function describeStep(AIToolCall $call, array $outcome): ?string
    {
        return AILabels::translateName('LBL_AI_TOOL_', self::TOOL_NAME);
    }

    /**
     * the page addresses a website lists in its sitemaps, below its url
     * @param array{url: string, name: string, host: string} $website
     * @param array<int, array{url: string, name: string, host: string}> $websites
     * @return string[]
     * @throws Exception when a sitemap is not on the website or can not be read
     * @throws \Exception when a request can not be sent
     */
    private function getPageUrls(array $website, array $websites): array
    {
        if (isset(self::$pageUrls[$website['url']])) return self::$pageUrls[$website['url']];

        $sitemaps = $this->getSitemapUrls($website, $websites);
        $pageUrls = [];

        # at most 10 sitemaps per website, a sitemap index counts with the sitemaps it lists
        for ($index = 0; $index < count($sitemaps) && $index < 10; $index++) {
            $xml = simplexml_load_string($this->fetch($sitemaps[$index], $websites)['body'], SimpleXMLElement::class, LIBXML_NONET | LIBXML_NOERROR | LIBXML_NOWARNING);
            if ($xml === false) continue;

            $locations = array_map('trim', array_map('strval', $xml->xpath('//*[local-name()="loc"]') ?: []));

            # a sitemap index lists further sitemaps, a sitemap lists the pages
            if ($xml->getName() === 'sitemapindex') {
                $sitemaps = array_merge($sitemaps, $locations);
            } else {
                $pageUrls = array_merge($pageUrls, $locations);
            }
        }

        $base = self::stripScheme($website['url']);
        $pageUrls = array_filter(array_unique($pageUrls), fn(string $url): bool => self::stripScheme($url) === $base || str_starts_with(self::stripScheme($url), $base . '/'));

        return self::$pageUrls[$website['url']] = array_values($pageUrls);
    }

    /**
     * the sitemaps of a website: the ones its robots.txt names, else /sitemap.xml
     * @param array{url: string, name: string, host: string} $website
     * @param array<int, array{url: string, name: string, host: string}> $websites
     * @return string[]
     * @throws \Exception when the request can not be sent
     */
    private function getSitemapUrls(array $website, array $websites): array
    {
        $parts = parse_url($website['url']);
        $origin = $parts['scheme'] . '://' . $parts['host'] . (isset($parts['port']) ? ':' . $parts['port'] : '');

        try {
            $robots = $this->fetch($origin . '/robots.txt', $websites)['body'];
            preg_match_all('/^\s*sitemap:\s*(\S+)/mi', $robots, $matches);
        } catch (Exception) {
            # a website without robots.txt publishes its sitemap at the default address
            $matches = [1 => []];
        }

        return !empty($matches[1]) ? array_values(array_unique($matches[1])) : [$origin . '/sitemap.xml'];
    }

    /**
     * how many keywords the path of an address contains, 0 for none
     * @param string $url
     * @param string[] $keywords
     * @return int
     */
    private function score(string $url, array $keywords): int
    {
        $path = implode(' ', self::toWords((string)parse_url($url, PHP_URL_PATH)));

        return count(array_filter($keywords, fn(string $keyword): bool => str_contains($path, $keyword)));
    }

    /**
     * the lower-case words of a text with at least two characters, e.g. of a search term or an address path
     * @param string $text
     * @return string[]
     */
    private static function toWords(string $text): array
    {
        $words = preg_split('/[^\p{L}\p{N}]+/u', mb_strtolower($text), -1, PREG_SPLIT_NO_EMPTY);

        return array_values(array_unique(array_filter($words, fn(string $word): bool => mb_strlen($word) >= 2)));
    }

    /**
     * the address without scheme, www. and trailing slash, to compare a website url with a page address
     * @param string $url
     * @return string
     */
    private static function stripScheme(string $url): string
    {
        return rtrim(preg_replace('#^https?://(www\.)?#i', '', $url), '/');
    }
}
