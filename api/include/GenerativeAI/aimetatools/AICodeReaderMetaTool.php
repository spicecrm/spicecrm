<?php
/***** SPICE-HEADER-SPACEHOLDER *****/

namespace SpiceCRM\includes\GenerativeAI\aimetatools;

use SpiceCRM\includes\GenerativeAI\agents\AILabels;
use SpiceCRM\includes\GenerativeAI\agents\AIToolCall;
use SpiceCRM\includes\GenerativeAI\agents\AIToolDefinition;
use SpiceCRM\includes\GenerativeAI\agents\AIToolGuard;
use SpiceCRM\includes\GenerativeAI\coderepositories\AICodeRepository;
use Throwable;

/**
 * source code reader: offers the agent a tool that reads lines of a file of the code repositories in its prompt_params, never hidden, environment, key or credentials files
 */
class AICodeReaderMetaTool extends AICodeRepositoryMetaToolBase
{
    /**
     * the name of the tool
     */
    private const TOOL_NAME = 'read_code_file';

    /**
     * the definition of the tool that reads a source file
     * @return AIToolDefinition
     */
    public function getDefinition(): AIToolDefinition
    {
        return new AIToolDefinition(
            self::TOOL_NAME,
            'Reads lines of a file of a source code repository you may read, with line numbers. Use only paths the file finder or the source code search returned, never guess one. A long file is cut: read the next lines with fromLine, or read only the lines around a word with search.',
            [
                'type' => 'object',
                'properties' => [
                    'repository' => ['type' => 'string', 'description' => 'the repository name the file finder or the source code search returned'],
                    'path' => ['type' => 'string', 'description' => 'the path of the file'],
                    'fromLine' => ['type' => 'integer', 'description' => 'the first line to read, default 1; ignored with search'],
                    'search' => ['type' => 'string', 'description' => 'returns only the lines that contain this text, case-insensitive, with 3 lines before and after, e.g. a function or label name'],
                ],
                'required' => ['repository', 'path'],
            ]
        );
    }

    /**
     * reads the file with line numbers from the requested line, or the lines around a searched text, as many lines as fit into a tool result
     * @param array $prompt
     * @param AIToolCall $call
     * @return array{content: string, isError: bool}
     */
    public function handle(array $prompt, AIToolCall $call): array
    {
        $name = trim((string)($call->arguments['repository'] ?? ''));
        $path = trim((string)($call->arguments['path'] ?? ''), " /");
        $fromLine = max(1, (int)($call->arguments['fromLine'] ?? 1));
        $search = trim((string)($call->arguments['search'] ?? ''));
        $repositories = $this->getRepositories($prompt);
        $repository = current(array_filter($repositories, fn(AICodeRepository $repository): bool => $repository->getName() === $name));

        if (!$repository) {
            return ['content' => 'Unknown repository: use one of ' . implode(', ', array_map(fn(AICodeRepository $repository): string => $repository->getName(), $repositories)) . '.', 'isError' => true];
        }

        try {
            $lines = preg_split('/\r\n|\r|\n/', $repository->readFile($path));
        } catch (Throwable $e) {
            return ['content' => $e->getMessage(), 'isError' => true];
        }

        return ['content' => $search !== '' ? self::searchLines($lines, $search) : self::numberLines($lines, $fromLine), 'isError' => false];
    }

    /**
     * shows the read as a step, e.g. "Read source file: src/modules/accounts/moduleaccounts.ts"
     * @param AIToolCall $call
     * @param array{content: string, isError: bool} $outcome
     * @return string|null
     */
    public function describeStep(AIToolCall $call, array $outcome): ?string
    {
        return AILabels::translateName('LBL_AI_TOOL_', self::TOOL_NAME) . ': ' . basename(trim((string)($call->arguments['path'] ?? '')));
    }

    /**
     * the lines that contain the text with 3 lines before and after and their numbers, "..." between parts, as many as fit into a tool result
     * @param string[] $lines
     * @param string $search
     * @return string
     */
    private static function searchLines(array $lines, string $search): string
    {
        $shown = [];

        foreach ($lines as $index => $line) {
            if (mb_stripos($line, $search) === false) continue;

            for ($context = max(0, $index - 3); $context <= min(count($lines) - 1, $index + 3); $context++) {
                $shown[$context] = true;
            }
        }

        if (empty($shown)) return "No line contains \"$search\". The file has " . count($lines) . ' lines.';

        ksort($shown);
        $text = '';
        $previous = null;
        # a little room is left for the note
        $maxChars = AIToolGuard::MAX_RESULT_CHARS - 200;

        foreach (array_keys($shown) as $index) {
            $line = ($previous !== null && $index > $previous + 1 ? "...\n" : '') . ($index + 1) . ': ' . $lines[$index] . "\n";
            if (mb_strlen($text) + mb_strlen($line) > $maxChars) {
                return $text . '[cut: more lines contain "' . $search . '", read on with fromLine ' . ($index + 1) . ']';
            }
            $text .= $line;
            $previous = $index;
        }

        return $text;
    }

    /**
     * the lines from the first line on with their numbers, as many as fit into a tool result, and a note where to continue
     * @param string[] $lines
     * @param int $fromLine
     * @return string
     */
    private static function numberLines(array $lines, int $fromLine): string
    {
        if ($fromLine > count($lines)) return 'The file has only ' . count($lines) . ' lines.';

        $text = '';
        # a little room is left for the note
        $maxChars = AIToolGuard::MAX_RESULT_CHARS - 200;

        for ($index = $fromLine - 1; $index < count($lines); $index++) {
            $line = ($index + 1) . ': ' . $lines[$index] . "\n";
            if (mb_strlen($text) + mb_strlen($line) > $maxChars) {
                return $text . '[cut: ' . count($lines) . ' lines, read on with fromLine ' . ($index + 1) . ']';
            }
            $text .= $line;
        }

        return $text;
    }
}
