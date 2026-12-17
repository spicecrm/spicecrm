<?php
/***** SPICE-HEADER-SPACEHOLDER *****/

namespace SpiceCRM\includes\GenerativeAI\aimetatools;

use SpiceCRM\includes\GenerativeAI\agents\AILabels;
use SpiceCRM\includes\GenerativeAI\agents\AIToolCall;
use SpiceCRM\includes\GenerativeAI\agents\AIToolDefinition;
use Throwable;

/**
 * source file finder: offers the agent a tool that finds the files of the code repositories in its prompt_params by their path, from the cached file list of the repository, without a request limit
 */
class AICodeFilesMetaTool extends AICodeRepositoryMetaToolBase
{
    /**
     * the name of the tool
     */
    private const TOOL_NAME = 'find_code_files';

    /**
     * the definition of the tool that finds source files by their path
     * @return AIToolDefinition
     */
    public function getDefinition(): AIToolDefinition
    {
        return new AIToolDefinition(
            self::TOOL_NAME,
            'Finds the files of the source code repositories you may read by their path, file names first. File names are the class names in lower case, so a class or component name finds its file. Use it first, it has no limit. Read a found file with the source code reader tool.',
            [
                'type' => 'object',
                'properties' => [
                    'pattern' => ['type' => 'string', 'description' => 'words that must all be in the path, e.g. "actionset manager" or "WorkflowTask", or a pattern with * and ?, e.g. "src/*actionset*.ts" or "*Controller.php"'],
                    'limit' => ['type' => 'integer', 'description' => 'maximum number of files per repository, 1 to 50, default 20'],
                ],
                'required' => ['pattern'],
            ]
        );
    }

    /**
     * finds the files in the code repositories of the calling agent
     * @param array $prompt
     * @param AIToolCall $call
     * @return array{content: string, isError: bool}
     */
    public function handle(array $prompt, AIToolCall $call): array
    {
        $pattern = trim((string)($call->arguments['pattern'] ?? ''));
        $limit = max(1, min(50, (int)($call->arguments['limit'] ?? 20)));
        $repositories = $this->getRepositories($prompt);

        if (mb_strlen(trim($pattern, '*? ')) < 3) return ['content' => 'pattern needs at least 3 characters besides * and ?', 'isError' => true];
        if (empty($repositories)) return ['content' => 'No source code repository is configured for you.', 'isError' => true];

        $lines = [];

        foreach ($repositories as $repository) {
            try {
                $found = $repository->findFiles($pattern, $limit);
            } catch (Throwable $e) {
                return ['content' => $e->getMessage(), 'isError' => true];
            }

            if ($found['total'] === 0) continue;

            $lines[] = "{$repository->getName()}: {$found['total']} files" . ($found['total'] > count($found['paths']) ? ', the first ' . count($found['paths']) . ' - narrow the pattern for others' : '');
            array_push($lines, ...$found['paths']);
        }

        return ['content' => empty($lines) ? 'No file path matches. Retry with another or a shorter name, or search the content with the source code search.' : implode("\n", $lines), 'isError' => false];
    }

    /**
     * shows the search as a step without its pattern, e.g. "Find source files"
     * @param AIToolCall $call
     * @param array{content: string, isError: bool} $outcome
     * @return string|null
     */
    public function describeStep(AIToolCall $call, array $outcome): ?string
    {
        return AILabels::translateName('LBL_AI_TOOL_', self::TOOL_NAME);
    }
}
