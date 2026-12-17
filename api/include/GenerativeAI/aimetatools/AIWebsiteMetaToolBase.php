<?php
/***** SPICE-HEADER-SPACEHOLDER *****/

namespace SpiceCRM\includes\GenerativeAI\aimetatools;

use SpiceCRM\includes\GenerativeAI\agents\AIMetaTool;
use SpiceCRM\includes\ErrorHandlers\Exception;
use SpiceCRM\includes\SpiceCurlWrapper\SpiceCurlWrapper;

/**
 * shared base of the website tools: the websites of the calling agent from its prompt_params, e.g. {"websites": [{"url": "https://www.example.com/en", "name": "Example website"}]}, and the fetching of their pages; only pages of these websites are fetched, also through redirects
 */
abstract class AIWebsiteMetaToolBase extends AIMetaTool
{
    /**
     * the websites of the calling agent, each with a valid http or https url
     * @param array $prompt
     * @return array<int, array{url: string, name: string, host: string}>
     */
    protected function getWebsites(array $prompt): array
    {
        $params = json_decode((string)($prompt['prompt_params'] ?? ''), true);
        $websites = [];

        foreach (is_array($params['websites'] ?? null) ? $params['websites'] : [] as $website) {
            $url = rtrim(trim((string)($website['url'] ?? '')), '/');
            $host = self::getHost($url);
            if ($host === null) continue;

            $websites[] = ['url' => $url, 'name' => trim((string)($website['name'] ?? '')) ?: $host, 'host' => $host];
        }

        return $websites;
    }

    /**
     * the website an address belongs to, null when it is on none of them; the host is compared without www.
     * @param string $url
     * @param array<int, array{url: string, name: string, host: string}> $websites
     * @return array{url: string, name: string, host: string}|null
     */
    protected function findWebsite(string $url, array $websites): ?array
    {
        $host = self::getHost($url);

        foreach ($websites as $website) {
            if ($host !== null && $host === $website['host']) {
                return $website;
            }
        }

        return null;
    }

    /**
     * fetches an address of one of the websites and follows its redirects as long as they stay on the websites
     * @param string $url
     * @param array<int, array{url: string, name: string, host: string}> $websites
     * @return array{url: string, contentType: string, body: string} the final address, its content type and its content
     * @throws Exception when the address or a redirect leaves the websites, or the page can not be read
     * @throws \Exception when the request can not be sent
     */
    protected function fetch(string $url, array $websites): array
    {
        # at most 3 redirects
        for ($redirect = 0; $redirect <= 3; $redirect++) {
            if ($this->findWebsite($url, $websites) === null) {
                throw new Exception("$url is not on a website you may read.");
            }

            $response = SpiceCurlWrapper::getRequest($url)
                ->setRouteAlias('ai_website')
                ->setAccept('text/html, text/plain, application/xml;q=0.9, */*;q=0.5')
                ->setRawOption((string)CURLOPT_TIMEOUT, '10')
                ->setRawOption((string)CURLOPT_FOLLOWLOCATION, '0')
                ->setRawOption((string)CURLOPT_MAXFILESIZE, '5000000')
                ->send();

            $code = $response->getHttpCode();
            $location = (string)($response->getInfo()['redirect_url'] ?? '');

            if ($code >= 300 && $code < 400 && $location !== '') {
                $url = $location;
                continue;
            }

            if ($code !== 200 || !is_string($response->getRawResponse())) {
                throw new Exception("$url could not be read (status $code).");
            }

            return ['url' => $url, 'contentType' => strtolower($response->getContentType()), 'body' => $response->getRawResponse()];
        }

        throw new Exception("$url redirects too often.");
    }

    /**
     * the lower-case host of an http or https address without www., null for any other address
     * @param string $url
     * @return string|null
     */
    private static function getHost(string $url): ?string
    {
        $parts = parse_url($url);
        if (!is_array($parts) || !in_array(strtolower($parts['scheme'] ?? ''), ['http', 'https'], true) || empty($parts['host'])) {
            return null;
        }

        return preg_replace('/^www\./', '', strtolower($parts['host']));
    }
}
