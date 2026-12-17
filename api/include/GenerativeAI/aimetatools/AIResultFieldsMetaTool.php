<?php
/***** SPICE-HEADER-SPACEHOLDER *****/

namespace SpiceCRM\includes\GenerativeAI\aimetatools;

use SpiceCRM\includes\GenerativeAI\agents\AIMetaTool;

/**
 * token saver: asks routes with a fields parameter for the fields the calling agent needs only. Each agent declares them per module in its prompt_params, e.g. {"resultFields": {"KnowledgeDocuments": ["name", "description"]}}; a call for a module without fields gets all fields.
 */
class AIResultFieldsMetaTool extends AIMetaTool
{
    /**
     * asks a route that has a fields parameter for the fields of the calling agent only, when the agent has fields for every module of the call and does not choose fields itself
     * @param array $prompt
     * @param array $route
     * @param array $arguments
     * @return array
     */
    public function prepareArguments(array $prompt, array $route, array $arguments): array
    {
        $params = json_decode((string)($prompt['prompt_params'] ?? ''), true);
        $fields = is_array($params['resultFields'] ?? null) ? $params['resultFields'] : [];
        $modules = array_filter(array_map('trim', explode(',', (string)($arguments['beanName'] ?? $arguments['modules'] ?? ''))));

        if (!isset($route['parameters']['fields']) || !empty($arguments['fields']) || empty($modules)) {
            return $arguments;
        }

        $moduleFields = array_map(fn(string $module): ?array => is_array($fields[$module] ?? null) ? $fields[$module] : null, $modules);

        # a module without fields keeps all its fields, and one fields parameter applies to every module of the call
        if (in_array(null, $moduleFields, true)) return $arguments;

        $arguments['fields'] = implode(',', array_unique(array_merge(['id'], ...$moduleFields)));

        return $arguments;
    }
}
