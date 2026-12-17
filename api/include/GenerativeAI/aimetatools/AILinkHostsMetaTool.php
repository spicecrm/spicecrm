<?php
/***** SPICE-HEADER-SPACEHOLDER *****/

namespace SpiceCRM\includes\GenerativeAI\aimetatools;

use SpiceCRM\includes\GenerativeAI\agents\AIMetaTool;

/**
 * allows web links in the answers of an agent: tells the client the hosts the answers may link to, from the prompt_params of the entry agent, e.g. {"linkHosts": ["www.example.com"]}; the client shows links to other hosts as text only, so an injected text can not make the model link to another site with data in the address
 */
class AILinkHostsMetaTool extends AIMetaTool
{
    /**
     * the hosts the answers may link to, lower case
     * @param array $prompt the prompt row of the entry agent of the session
     * @return array{linkHosts: string[]}
     */
    public function describeResponse(array $prompt): array
    {
        $params = json_decode((string)($prompt['prompt_params'] ?? ''), true);
        $hosts = is_array($params['linkHosts'] ?? null) ? $params['linkHosts'] : [];

        return ['linkHosts' => array_values(array_filter(array_map(fn(mixed $host): string => strtolower(trim((string)$host)), $hosts)))];
    }
}
