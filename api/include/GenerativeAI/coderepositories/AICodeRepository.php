<?php
/***** SPICE-HEADER-SPACEHOLDER *****/

namespace SpiceCRM\includes\GenerativeAI\coderepositories;

use SpiceCRM\includes\ErrorHandlers\Exception;
use SpiceCRM\includes\SpiceCache\SpiceCache;
use SpiceCRM\includes\SpiceCurlWrapper\SpiceCurlWrapper;
use SpiceCRM\includes\SugarObjects\SpiceConfig;

/**
 * a source code repository on GitLab or GitHub the agents may search and read, configured in the prompt_params of an agent, e.g.
 * {"codeRepositories": [{"provider": "github", "url": "https://api.github.com", "project": "owner/repository", "branch": "main", "name": "SpiceCRM", "paths": ["api", "src"], "excludePaths": ["api/vendor"]}]};
 * the access token is read from the config, category ai_code_repositories, name the project; only the list of the file paths is cached, never the code
 */
abstract class AICodeRepository
{
    /**
     * the maximum size of a file that is read, larger files are cut
     */
    protected const MAX_FILE_BYTES = 1000000;

    /**
     * the maximum size of the list of all files of the repository
     */
    protected const MAX_FILE_LIST_BYTES = 30000000;

    /**
     * the seconds the cached file list is used before the latest commit of the branch is checked again
     */
    private const FILE_LIST_CHECK_SECONDS = 86400;

    /**
     * the extensions of files that are no text, e.g. images and fonts, they are left out of the file list
     */
    private const BINARY_EXTENSIONS = ['png', 'jpg', 'jpeg', 'gif', 'webp', 'ico', 'bmp', 'woff', 'woff2', 'ttf', 'eot', 'otf', 'pdf', 'zip', 'gz', 'tar', 'jar', 'phar', 'mp3', 'mp4', 'wav', 'docx', 'xlsx', 'pptx', 'dll', 'exe', 'so'];

    /**
     * the file lists read in this request, by cache key
     * @var array<string, string[]>
     */
    private static array $fileLists = [];

    /**
     * @param array{name: string, url: string, project: string, branch: string, paths: string[], excludePaths: string[], token: string} $settings
     */
    public function __construct(protected array $settings)
    {
    }

    /**
     * the repository of one entry of codeRepositories, null for an entry without a known provider, url or project
     * @param array $entry
     * @return AICodeRepository|null
     */
    public static function fromParams(array $entry): ?AICodeRepository
    {
        $provider = strtolower(trim((string)($entry['provider'] ?? '')));
        $url = rtrim(trim((string)($entry['url'] ?? '')), '/');
        $project = trim((string)($entry['project'] ?? ''), " /");

        if (!preg_match('#^https://[^/\s]+#i', $url) || $project === '') return null;

        $settings = [
            'name' => trim((string)($entry['name'] ?? '')) ?: $project,
            'url' => $url,
            'project' => $project,
            'branch' => trim((string)($entry['branch'] ?? '')),
            'paths' => self::toPaths($entry['paths'] ?? []),
            'excludePaths' => self::toPaths($entry['excludePaths'] ?? []),
            'token' => (string)(SpiceConfig::getInstance()->config['ai_code_repositories'][$project] ?? ''),
        ];

        return match ($provider) {
            'gitlab' => new AIGitLabCodeRepository($settings),
            'github' => new AIGitHubCodeRepository($settings),
            default => null,
        };
    }

    /**
     * the paths of a paths parameter without surrounding slashes, empty entries left out
     * @param mixed $paths
     * @return string[]
     */
    private static function toPaths(mixed $paths): array
    {
        return array_values(array_filter(array_map(fn(mixed $path): string => trim((string)$path, " /"), (array)$paths)));
    }

    /**
     * the name the agents know the repository by
     * @return string
     */
    public function getName(): string
    {
        return $this->settings['name'];
    }

    /**
     * the files whose content matches the search term, only files the agents may read
     * @param string $searchTerm
     * @param int $limit
     * @return array<int, array{path: string, line: int, snippet: string}>
     * @throws Exception when the repository can not be searched
     * @throws \Exception when the request can not be sent
     */
    abstract public function search(string $searchTerm, int $limit): array;

    /**
     * the content of a file
     * @param string $path
     * @return string
     * @throws Exception when the file may not be read or can not be read
     * @throws \Exception when the request can not be sent
     */
    abstract public function readFile(string $path): string;

    /**
     * the id of the latest commit of the branch
     * @return string
     * @throws Exception when the branch can not be read
     * @throws \Exception when the request can not be sent
     */
    abstract protected function fetchLatestCommit(): string;

    /**
     * the paths of all files of the branch
     * @return string[]
     * @throws Exception when the files can not be listed
     * @throws \Exception when the request can not be sent
     */
    abstract protected function fetchFilePaths(): array;

    /**
     * the readable files whose path matches a pattern, file name matches first: a pattern with * or ? is matched against the whole path, e.g. src/*actionset*.ts, other words must all be in the path, e.g. actionset manager
     * @param string $pattern
     * @param int $limit
     * @return array{total: int, paths: string[]} the number of all matches and the first matches
     * @throws Exception when the files can not be listed
     * @throws \Exception when a request can not be sent
     */
    public function findFiles(string $pattern, int $limit): array
    {
        $isGlob = strpbrk($pattern, '*?') !== false;
        $words = preg_split('/[\s_\-.\/]+/', strtolower($pattern), -1, PREG_SPLIT_NO_EMPTY);
        $matches = [];

        foreach ($this->getFilePaths() as $path) {
            $lowerPath = strtolower($path);
            if ($isGlob ? !fnmatch(strtolower($pattern), $lowerPath) : !self::containsAll(str_replace(['_', '-', '.'], '', $lowerPath), $words)) continue;

            # a match in the file name ranks before a match in the folders only, then a shorter path
            $matches[] = ['path' => $path, 'rank' => [self::containsAll(str_replace(['_', '-', '.'], '', basename($lowerPath)), $words) ? 0 : 1, strlen($path)]];
        }

        usort($matches, fn(array $a, array $b): int => $a['rank'] <=> $b['rank']);

        return ['total' => count($matches), 'paths' => array_column(array_slice($matches, 0, $limit), 'path')];
    }

    /**
     * true when the text contains every word
     * @param string $text
     * @param string[] $words
     * @return bool
     */
    private static function containsAll(string $text, array $words): bool
    {
        foreach ($words as $word) {
            if (!str_contains($text, str_replace(['_', '-', '.'], '', $word))) return false;
        }

        return !empty($words);
    }

    /**
     * the readable files of the branch from the cache; the latest commit is checked once a day and the list is loaded again when the branch changed
     * @return string[]
     * @throws Exception when the files can not be listed
     * @throws \Exception when a request can not be sent
     */
    private function getFilePaths(): array
    {
        $key = 'aicodefilelist1_' . md5(json_encode([$this->settings['url'], $this->settings['project'], $this->settings['branch'], $this->settings['paths'], $this->settings['excludePaths']]));
        if (isset(self::$fileLists[$key])) return self::$fileLists[$key];

        $cached = SpiceCache::get($key);
        # an entry of another layout is loaded again
        $isValid = is_array($cached) && is_string($cached['commit'] ?? null) && is_int($cached['checkedAt'] ?? null) && is_array($cached['paths'] ?? null);

        if ($isValid && time() - $cached['checkedAt'] < self::FILE_LIST_CHECK_SECONDS) {
            return self::$fileLists[$key] = $cached['paths'];
        }

        $commit = $this->fetchLatestCommit();
        $paths = $isValid && $cached['commit'] === $commit ? $cached['paths'] : array_values(array_filter($this->fetchFilePaths(), fn(string $path): bool => $this->isListed($path)));
        SpiceCache::set($key, ['commit' => $commit, 'checkedAt' => time(), 'paths' => $paths]);

        return self::$fileLists[$key] = $paths;
    }

    /**
     * true when a file belongs into the file list: a readable file that is no binary file
     * @param string $path
     * @return bool
     */
    private function isListed(string $path): bool
    {
        return $this->isReadable($path) && !in_array(strtolower(pathinfo($path, PATHINFO_EXTENSION)), self::BINARY_EXTENSIONS, true);
    }

    /**
     * true when the agents may read the file: a relative path without .. below one of the configured paths and not below an excluded path, no hidden file and no environment, key or credentials file
     * @param string $path
     * @return bool
     */
    public function isReadable(string $path): bool
    {
        if ($path === '' || str_starts_with($path, '/') || preg_match('#(^|/)\.\.?(/|$)#', $path)) return false;

        # secrets are never read, also when a configured path contains them
        if (preg_match('#(^|/)\.|(^|/)(config_override\.php|config\.php|credentials[^/]*|secrets?[^/]*|[^/]*\.(pem|key|p12|pfx|env))$#i', $path)) return false;

        foreach ($this->settings['excludePaths'] as $excludedPath) {
            if ($path === $excludedPath || str_starts_with($path, $excludedPath . '/')) return false;
        }

        if (empty($this->settings['paths'])) return true;

        foreach ($this->settings['paths'] as $allowedPath) {
            if ($path === $allowedPath || str_starts_with($path, $allowedPath . '/')) return true;
        }

        return false;
    }

    /**
     * sends a GET request to the API of the provider
     * @param string $url
     * @param array<string, string> $headers
     * @param int $maxBytes the maximum size of the response
     * @return array{code: int, body: string, headers: array<string, string>} the response headers with lower-case names
     * @throws \Exception when the request can not be sent
     */
    protected function get(string $url, array $headers, int $maxBytes = self::MAX_FILE_BYTES): array
    {
        $request = SpiceCurlWrapper::getRequest($url)
            ->setRouteAlias('ai_code_repository')
            ->setRawOption((string)CURLOPT_TIMEOUT, '15')
            ->setRawOption((string)CURLOPT_HEADER, '1')
            ->setRawOption((string)CURLOPT_MAXFILESIZE, (string)$maxBytes);

        foreach ($headers as $name => $value) {
            $request->setHeaderOption($name, $value);
        }

        $response = $request->send();
        $body = $response->getRawResponseBody();

        return ['code' => $response->getHttpCode(), 'body' => is_string($body) ? $body : '', 'headers' => self::parseHeaders((string)$response->getRawHeader())];
    }

    /**
     * the headers of a raw response header with lower-case names, the last response when there were redirects
     * @param string $rawHeader
     * @return array<string, string>
     */
    private static function parseHeaders(string $rawHeader): array
    {
        $blocks = preg_split('/\r?\n\r?\n/', trim($rawHeader));
        $headers = [];

        foreach (preg_split('/\r?\n/', (string)end($blocks)) as $line) {
            if (str_contains($line, ':')) {
                [$name, $value] = explode(':', $line, 2);
                $headers[strtolower(trim($name))] = trim($value);
            }
        }

        return $headers;
    }

    /**
     * throws a readable error for a response that is no success
     * @param array{code: int, body: string, headers: array<string, string>} $response
     * @param string $action e.g. "searched"
     * @return void
     * @throws Exception when the status is no success
     */
    protected function assertSuccess(array $response, string $action): void
    {
        if ($response['code'] === 200) return;

        $waitSeconds = self::getRateLimitWait($response);
        if ($waitSeconds !== null) {
            throw new Exception("The repository {$this->getName()} can not be $action for the next $waitSeconds seconds: the request limit of the provider is reached. Do not call the tool again now, continue with what you found.");
        }

        $reason = match ($response['code']) {
            401, 403 => 'the access token is missing or not allowed',
            # GitLab answers 404 for a private project without access
            404 => $this->settings['token'] === '' ? 'not found, or the access token is missing' : 'not found',
            default => "status {$response['code']}",
        };

        throw new Exception("The repository {$this->getName()} could not be $action: $reason.");
    }

    /**
     * the seconds until the provider accepts requests again when the response is a rate limit, null when it is none; GitHub answers a rate limit with 403 or 429, GitLab with 429
     * @param array{code: int, body: string, headers: array<string, string>} $response
     * @return int|null
     */
    private static function getRateLimitWait(array $response): ?int
    {
        $headers = $response['headers'];
        $isRateLimit = $response['code'] === 429
            || ($response['code'] === 403 && (($headers['x-ratelimit-remaining'] ?? null) === '0' || isset($headers['retry-after']) || stripos($response['body'], 'rate limit') !== false));

        if (!$isRateLimit) return null;

        if (isset($headers['retry-after']) && is_numeric($headers['retry-after'])) return max(1, (int)$headers['retry-after']);

        $reset = $headers['x-ratelimit-reset'] ?? $headers['ratelimit-reset'] ?? null;

        # a reset is a unix time, a wait of 60 seconds is assumed without one
        return is_numeric($reset) ? max(1, (int)$reset - time()) : 60;
    }

    /**
     * a match line shortened to at most 300 characters
     * @param string $text
     * @return string
     */
    protected static function shorten(string $text): string
    {
        $text = trim(preg_replace('/\s+/', ' ', $text));

        return mb_strlen($text) > 300 ? mb_substr($text, 0, 300) . '...' : $text;
    }
}
