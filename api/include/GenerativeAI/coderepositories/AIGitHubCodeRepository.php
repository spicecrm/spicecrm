<?php
/***** SPICE-HEADER-SPACEHOLDER *****/

namespace SpiceCRM\includes\GenerativeAI\coderepositories;

use SpiceCRM\includes\ErrorHandlers\Exception;

/**
 * a GitHub repository: lists its files with the trees API, searches their content with the code search of the GitHub API, which needs an access token, allows 10 searches a minute and covers the default branch only, and reads them raw from raw.githubusercontent.com, outside the API quota; the url is https://api.github.com or the API of a GitHub Enterprise server
 */
class AIGitHubCodeRepository extends AICodeRepository
{
    /**
     * the files of the repository whose content matches the search term, only files the agents may read
     * @param string $searchTerm
     * @param int $limit
     * @return array<int, array{path: string, line: int, snippet: string}>
     * @throws Exception when the repository can not be searched
     * @throws \Exception when the request can not be sent
     */
    public function search(string $searchTerm, int $limit): array
    {
        $query = http_build_query(['q' => $searchTerm . ' repo:' . $this->settings['project'], 'per_page' => 50]);
        $response = $this->get($this->settings['url'] . '/search/code?' . $query, $this->getHeaders('application/vnd.github.text-match+json'));
        $this->assertSuccess($response, 'searched');

        $matches = [];

        foreach (json_decode($response['body'], true)['items'] ?? [] as $item) {
            $path = (string)($item['path'] ?? '');
            if (!$this->isReadable($path)) continue;

            $matches[] = ['path' => $path, 'line' => 0, 'snippet' => self::shorten((string)($item['text_matches'][0]['fragment'] ?? ''))];
            if (count($matches) >= $limit) break;
        }

        return $matches;
    }

    /**
     * the content of a file of the repository
     * @param string $path
     * @return string
     * @throws Exception when the file may not be read or can not be read
     * @throws \Exception when the request can not be sent
     */
    public function readFile(string $path): string
    {
        if (!$this->isReadable($path)) {
            throw new Exception("The file $path may not be read.");
        }

        $encodedPath = implode('/', array_map('rawurlencode', explode('/', $path)));

        # the raw host of github.com does not count against the API quota, a GitHub Enterprise server has none
        $response = $this->isGitHubCom()
            ? $this->get('https://raw.githubusercontent.com/' . $this->settings['project'] . '/' . rawurlencode($this->getBranch()) . '/' . $encodedPath, $this->getHeaders('*/*'))
            : $this->get($this->settings['url'] . '/repos/' . $this->settings['project'] . '/contents/' . $encodedPath . '?' . http_build_query(['ref' => $this->getBranch()]), $this->getHeaders('application/vnd.github.raw'));
        $this->assertSuccess($response, 'read');

        return $response['body'];
    }

    /**
     * the id of the latest commit of the branch
     * @return string
     * @throws Exception when the branch can not be read
     * @throws \Exception when the request can not be sent
     */
    protected function fetchLatestCommit(): string
    {
        $response = $this->get($this->settings['url'] . '/repos/' . $this->settings['project'] . '/commits/' . rawurlencode($this->getBranch()), $this->getHeaders('application/vnd.github.sha'));
        $this->assertSuccess($response, 'read');

        return trim($response['body']);
    }

    /**
     * the paths of all files of the branch
     * @return string[]
     * @throws Exception when the files can not be listed
     * @throws \Exception when the request can not be sent
     */
    protected function fetchFilePaths(): array
    {
        $response = $this->get($this->settings['url'] . '/repos/' . $this->settings['project'] . '/git/trees/' . rawurlencode($this->getBranch()) . '?recursive=1', $this->getHeaders('application/vnd.github+json'), self::MAX_FILE_LIST_BYTES);
        $this->assertSuccess($response, 'listed');

        $entries = json_decode($response['body'], true)['tree'] ?? [];

        return array_values(array_map(fn(array $entry): string => (string)$entry['path'], array_filter($entries, fn(array $entry): bool => ($entry['type'] ?? '') === 'blob')));
    }

    /**
     * the configured branch, the default branch of the repository when none is configured
     * @return string
     */
    private function getBranch(): string
    {
        return $this->settings['branch'] !== '' ? $this->settings['branch'] : 'HEAD';
    }

    /**
     * true for a repository on github.com, false for a GitHub Enterprise server
     * @return bool
     */
    private function isGitHubCom(): bool
    {
        return strtolower((string)parse_url($this->settings['url'], PHP_URL_HOST)) === 'api.github.com';
    }

    /**
     * the headers of a request, with the access token when one is configured
     * @param string $accept
     * @return array<string, string>
     */
    private function getHeaders(string $accept): array
    {
        $headers = ['Accept' => $accept, 'X-GitHub-Api-Version' => '2022-11-28', 'User-Agent' => 'SpiceCRM'];
        if ($this->settings['token'] !== '') $headers['Authorization'] = 'Bearer ' . $this->settings['token'];

        return $headers;
    }
}
