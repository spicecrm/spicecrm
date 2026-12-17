<?php
/***** SPICE-HEADER-SPACEHOLDER *****/

namespace SpiceCRM\includes\GenerativeAI\aimetatools;

use SpiceCRM\includes\GenerativeAI\agents\AIMetaTool;
use SpiceCRM\includes\GenerativeAI\coderepositories\AICodeRepository;

/**
 * shared base of the source code tools: the code repositories of the calling agent from its prompt_params (see AICodeRepository)
 */
abstract class AICodeRepositoryMetaToolBase extends AIMetaTool
{
    /**
     * the code repositories of the calling agent, entries without a known provider, url or project are left out
     * @param array $prompt
     * @return AICodeRepository[]
     */
    protected function getRepositories(array $prompt): array
    {
        $params = json_decode((string)($prompt['prompt_params'] ?? ''), true);
        $entries = is_array($params['codeRepositories'] ?? null) ? $params['codeRepositories'] : [];

        return array_values(array_filter(array_map(fn(mixed $entry): ?AICodeRepository => is_array($entry) ? AICodeRepository::fromParams($entry) : null, $entries)));
    }
}
