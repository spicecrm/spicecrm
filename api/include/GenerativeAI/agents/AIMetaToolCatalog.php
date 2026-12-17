<?php
/***** SPICE-HEADER-SPACEHOLDER *****/

namespace SpiceCRM\includes\GenerativeAI\agents;

use ReflectionClass;

/**
 * lists the meta tools available in the system: every concrete class extending AIMetaTool in an aimetatools folder of a module or extension, core and custom
 */
class AIMetaToolCatalog
{
    /**
     * the folders meta tool classes are looked for in, relative to the api root
     */
    private const FOLDER_PATTERNS = [
        'modules/*/aimetatools',
        'include/*/aimetatools',
        'extensions/modules/*/aimetatools',
        'extensions/include/*/aimetatools',
        'custom/modules/*/aimetatools',
        'custom/include/*/aimetatools',
        'custom/extensions/modules/*/aimetatools',
        'custom/extensions/include/*/aimetatools',
    ];

    /**
     * returns the available meta tools ordered by class name
     * @return array<array{className: string, name: ?string, description: string}>
     */
    public static function getAvailable(): array
    {
        $apiRoot = dirname(__DIR__, 3);
        $metaTools = [];

        foreach (self::FOLDER_PATTERNS as $pattern) {
            foreach (glob("$apiRoot/$pattern/*.php") ?: [] as $file) {
                $metaTool = self::describe($file);
                if ($metaTool) $metaTools[$metaTool['className']] = $metaTool;
            }
        }

        ksort($metaTools);

        return array_values($metaTools);
    }

    /**
     * describes the meta tool class of a file, null if the file holds no concrete AIMetaTool class
     * @param string $file
     * @return array{className: string, name: ?string, description: string}|null
     */
    private static function describe(string $file): ?array
    {
        if (!preg_match('/^namespace\s+([^;]+);/m', (string)file_get_contents($file), $match)) return null;

        $className = $match[1] . '\\' . basename($file, '.php');
        if (!class_exists($className) || !is_subclass_of($className, AIMetaTool::class)) return null;

        $reflection = new ReflectionClass($className);
        if ($reflection->isAbstract()) return null;

        $state = [];
        $definition = (new $className($state))->getDefinition();

        return [
            'className' => $className,
            'name' => $definition?->name,
            'description' => $definition?->description ?? self::getSummary((string)$reflection->getDocComment()),
        ];
    }

    /**
     * returns the description line of a class docblock
     * @param string $docComment
     * @return string
     */
    private static function getSummary(string $docComment): string
    {
        foreach (explode("\n", $docComment) as $line) {
            $line = trim($line, " \t*/");
            if ($line !== '' && !str_starts_with($line, '@')) return $line;
        }

        return '';
    }
}
