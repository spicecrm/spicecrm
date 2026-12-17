<?php
/***** SPICE-HEADER-SPACEHOLDER *****/

namespace SpiceCRM\includes\GenerativeAI\coderepositories;

use SpiceCRM\includes\ErrorHandlers\Exception;

/**
 * a GitLab project: lists its files with the repository tree API, searches their content with the project search of the GitLab API and reads them raw
 */
class AIGitLabCodeRepository extends AICodeRepository
{
    /**
     * the files of the project whose content matches the search term, only files the agents may read
     * @param string $searchTerm
     * @param int $limit
     * @return array<int, array{path: string, line: int, snippet: string}>
     * @throws Exception when the project can not be searched
     * @throws \Exception when the request can not be sent
     */
    public function search(string $searchTerm, int $limit): array
    {
        $query = ['scope' => 'blobs', 'search' => $searchTerm, 'per_page' => 50];
        if ($this->settings['branch'] !== '') $query['ref'] = $this->settings['branch'];

        $response = $this->get($this->getProjectUrl() . '/search?' . http_build_query($query), $this->getHeaders());
        $this->assertSuccess($response, 'searched');

        $matches = [];

        foreach (json_decode($response['body'], true) ?: [] as $blob) {
            $path = (string)($blob['path'] ?? '');
            if (!$this->isReadable($path)) continue;

            $matches[] = ['path' => $path, 'line' => (int)($blob['startline'] ?? 1), 'snippet' => self::shorten((string)($blob['data'] ?? ''))];
            if (count($matches) >= $limit) break;
        }

        return $matches;
    }

    /**
     * the content of a file of the project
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

        $query = $this->settings['branch'] !== '' ? '?' . http_build_query(['ref' => $this->settings['branch']]) : '';
        $response = $this->get($this->getProjectUrl() . '/repository/files/' . rawurlencode($path) . '/raw' . $query, $this->getHeaders());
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
        $response = $this->get($this->getProjectUrl() . '/repository/commits?' . http_build_query(['per_page' => 1] + $this->getRefQuery()), $this->getHeaders());
        $this->assertSuccess($response, 'read');

        return (string)(json_decode($response['body'], true)[0]['id'] ?? '');
    }

    /**
     * the paths of all files of the branch, read page by page
     * @return string[]
     * @throws Exception when the files can not be listed
     * @throws \Exception when a request can not be sent
     */
    protected function fetchFilePaths(): array
    {
        $url = $this->getProjectUrl() . '/repository/tree?' . http_build_query(['recursive' => 'true', 'per_page' => 100, 'pagination' => 'keyset'] + $this->getRefQuery());
        $paths = [];

        # at most 500 pages of 100 entries
        for ($page = 0; $url !== null && $page < 500; $page++) {
            $response = $this->get($url, $this->getHeaders());
            $this->assertSuccess($response, 'listed');

            foreach (json_decode($response['body'], true) ?: [] as $entry) {
                if (($entry['type'] ?? '') === 'blob') $paths[] = (string)$entry['path'];
            }

            $url = preg_match('/<([^>]+)>;\s*rel="next"/', $response['headers']['link'] ?? '', $match) ? $match[1] : null;
        }

        return $paths;
    }

    /**
     * the query parameter of the configured branch, none for the default branch
     * @return array<string, string>
     */
    private function getRefQuery(): array
    {
        return $this->settings['branch'] !== '' ? ['ref_name' => $this->settings['branch'], 'ref' => $this->settings['branch']] : [];
    }

    /**
     * the API address of the project
     * @return string
     */
    private function getProjectUrl(): string
    {
        return $this->settings['url'] . '/api/v4/projects/' . rawurlencode($this->settings['project']);
    }

    /**
     * the headers of a request, with the access token when one is configured
     * @return array<string, string>
     */
    private function getHeaders(): array
    {
        return $this->settings['token'] !== '' ? ['PRIVATE-TOKEN' => $this->settings['token']] : [];
    }
}
