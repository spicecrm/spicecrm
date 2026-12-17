<?php
/***** SPICE-HEADER-SPACEHOLDER *****/

namespace SpiceCRM\includes\GenerativeAI\aimetatools;

use SpiceCRM\includes\GenerativeAI\agents\AILabels;
use SpiceCRM\includes\GenerativeAI\agents\AIToolCall;
use SpiceCRM\includes\GenerativeAI\agents\AIToolDefinition;
use Throwable;

/**
 * source code search: offers the agent a tool that finds the files of the code repositories in its prompt_params whose content matches a search term; read a found file with the source code reader tool
 */
class AICodeSearchMetaTool extends AICodeRepositoryMetaToolBase
{
    /**
     * the name of the tool
     */
    private const TOOL_NAME = 'search_code';

    /**
     * the definition of the tool that searches the source code
     * @return AIToolDefinition
     */
    public function getDefinition(): AIToolDefinition
    {
        return new AIToolDefinition(
            self::TOOL_NAME,
            'Finds the files of the source code repositories you may read whose content contains a search term, e.g. a label, a function or a config name. It is limited to a few searches a minute: find files by their name with the file finder first and use this only for text that is no file name. Returns the repository, path and matching line of each file; read a file with the source code reader tool.',
            [
                'type' => 'object',
                'properties' => [
                    'searchTerm' => ['type' => 'string', 'description' => 'an exact text in the code, e.g. LBL_ADD_FIELDSET, KnowledgeDocument or reloadTaskItems; one identifier works better than several words'],
                    'limit' => ['type' => 'integer', 'description' => 'maximum number of files per repository, 1 to 20, default 10'],
                ],
                'required' => ['searchTerm'],
            ]
        );
    }

    /**
     * searches the code repositories of the calling agent
     * @param array $prompt
     * @param AIToolCall $call
     * @return array{content: string, isError: bool}
     */
    public function handle(array $prompt, AIToolCall $call): array
    {
        $searchTerm = trim((string)($call->arguments['searchTerm'] ?? ''));
        $limit = max(1, min(20, (int)($call->arguments['limit'] ?? 10)));
        $repositories = $this->getRepositories($prompt);

        if (mb_strlen($searchTerm) < 3) return ['content' => 'searchTerm needs at least 3 characters', 'isError' => true];
        if (empty($repositories)) return ['content' => 'No source code repository is configured for you.', 'isError' => true];

        $matches = [];

        foreach ($repositories as $repository) {
            try {
                foreach ($repository->search($searchTerm, $limit) as $match) {
                    $matches[] = ['repository' => $repository->getName()] + $match;
                }
            } catch (Throwable $e) {
                return ['content' => $e->getMessage(), 'isError' => true];
            }
        }

        return ['content' => empty($matches) ? 'No file contains the search term. Retry with another identifier, e.g. a label or class name.' : json_encode($matches, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE), 'isError' => false];
    }

    /**
     * shows the search as a step without its search term, e.g. "Search source code"
     * @param AIToolCall $call
     * @param array{content: string, isError: bool} $outcome
     * @return string|null
     */
    public function describeStep(AIToolCall $call, array $outcome): ?string
    {
        return AILabels::translateName('LBL_AI_TOOL_', self::TOOL_NAME);
    }
}
