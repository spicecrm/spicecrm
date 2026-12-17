<?php
/***** SPICE-HEADER-SPACEHOLDER *****/

namespace SpiceCRM\includes\GenerativeAI\agents;

use SpiceCRM\includes\ErrorHandlers\ConflictException;
use SpiceCRM\includes\ErrorHandlers\DatabaseException;
use SpiceCRM\includes\ErrorHandlers\NotFoundException;
use SpiceCRM\includes\SpiceBeans\SpiceBean;
use SpiceCRM\includes\SpiceDictionary\database\DBManagerFactory;
use SpiceCRM\includes\utils\SpiceUtils;

/**
 * loads AI prompts and the prompts linked to them from the global and custom prompt tables
 */
class AIPromptRepository
{
    /**
     * prompt type of the entry agent of an assistant session
     */
    public const TYPE_AGENT = 'agent';

    /**
     * prompt type of an isolated specialist run started by an agent
     */
    public const TYPE_SUBAGENT = 'subagent';

    /**
     * prompt type of instructions loaded into a running agent
     */
    public const TYPE_SKILL = 'skill';

    /**
     * prompt tables by scope, global first so a global prompt wins a name clash
     */
    private const PROMPT_TABLES = ['g' => 'sysaiprompts', 'c' => 'syscustomaiprompts'];

    /**
     * link tables of both scopes
     */
    private const LINK_TABLES = ['sysaiprompts_links', 'syscustomaiprompts_links'];

    /**
     * meta tool tables of both scopes, global first
     */
    private const META_TOOL_TABLES = ['sysaipromptmetatools', 'syscustomaipromptmetatools'];

    /**
     * input method tables of both scopes, global first
     */
    private const INPUT_METHOD_TABLES = ['sysaipromptinputmethods', 'syscustomaipromptinputmethods'];

    /**
     * loads a prompt by its id or name
     * @param string $idOrName
     * @return array{id: string, name: string, prompt_text: string, prompt_params: ?string, type: string, description: ?string, tool_scopes: ?string, requires_approval: ?int, scope: string}
     * @throws NotFoundException
     */
    public static function get(string $idOrName): array
    {
        $db = DBManagerFactory::getInstance();
        $quoted = $db->quote($idOrName);

        foreach (self::PROMPT_TABLES as $scope => $table) {
            $row = $db->fetchOne("SELECT * FROM $table WHERE id = '$quoted' OR name = '$quoted'");
            if ($row) {
                return $row + ['scope' => $scope];
            }
        }

        throw new NotFoundException("AI prompt '$idOrName' not found");
    }

    /**
     * loads a prompt of type skill by its name, a global skill wins a name clash with a custom one
     * @param string $name
     * @return array{id: string, name: string, description: ?string, prompt_text: string, scope: string}
     * @throws NotFoundException
     */
    public static function getSkill(string $name): array
    {
        $db = DBManagerFactory::getInstance();
        $quotedName = $db->quote($name);
        $type = self::TYPE_SKILL;

        foreach (self::PROMPT_TABLES as $scope => $table) {
            $row = $db->fetchOne("SELECT id, name, description, prompt_text FROM $table WHERE name = '$quotedName' AND type = '$type'");
            if ($row) {
                return $row + ['scope' => $scope];
            }
        }

        throw new NotFoundException("AI skill '$name' not found");
    }

    /**
     * creates or updates the custom skill (syscustomaiprompts) with the given name and returns it as getSkill() does
     * @param string $name
     * @param string $promptText the skill's instructions
     * @param string|null $description when to use the skill, kept unchanged on an update when null
     * @return array{id: string, name: string, description: ?string, prompt_text: string, scope: string}
     * @throws ConflictException when a global skill has this name, it would hide the custom one
     * @throws DatabaseException
     * @throws NotFoundException
     */
    public static function saveCustomSkill(string $name, string $promptText, ?string $description = null): array
    {
        $db = DBManagerFactory::getInstance();
        $quotedName = $db->quote($name);
        $type = self::TYPE_SKILL;

        if ($db->getOne("SELECT id FROM sysaiprompts WHERE name = '$quotedName' AND type = '$type'")) {
            throw new ConflictException("a global AI skill '$name' exists, a custom skill of that name would never be loaded");
        }

        $id = $db->getOne("SELECT id FROM syscustomaiprompts WHERE name = '$quotedName' AND type = '$type'") ?: SpiceUtils::createGuid();
        $data = ['id' => $id, 'name' => $name, 'type' => $type, 'prompt_text' => $promptText];
        if ($description !== null) $data['description'] = $description;

        $db->upsertQuery('syscustomaiprompts', ['id' => $id], $data);

        return self::getSkill($name);
    }

    /**
     * the entry agents of both scopes by their translated name, a custom agent replaces a global one of the same name
     * @return array<array{id: string, name: string, label: string, description: ?string}>
     */
    public static function getAgents(): array
    {
        $db = DBManagerFactory::getInstance();
        $agents = [];

        foreach (self::PROMPT_TABLES as $table) {
            $result = $db->query("SELECT id, name, description FROM $table WHERE type = '" . self::TYPE_AGENT . "'");
            while ($row = $db->fetchByAssoc($result)) {
                $agents[$row['name']] = ['id' => $row['id'], 'name' => $row['name'], 'label' => AILabels::translateName('LBL_AI_AGENT_NAME_', $row['name']), 'description' => $row['description']];
            }
        }

        usort($agents, fn(array $a, array $b): int => strcasecmp($a['label'], $b['label']));

        return $agents;
    }

    /**
     * the texts the input methods of a prompt add to it, in the order of the scopes; a method is called with the record and its params, a method that is missing or returns no text adds nothing
     * @param string $promptId
     * @param SpiceBean|null $bean the record the prompt runs on
     * @return string[]
     */
    public static function getInputMethodTexts(string $promptId, ?SpiceBean $bean): array
    {
        $db = DBManagerFactory::getInstance();
        $quoted = $db->quote($promptId);
        $texts = [];

        foreach (self::INPUT_METHOD_TABLES as $table) {
            foreach ($db->fetchAll("SELECT prompt_method, method_params FROM $table WHERE prompt_id = '$quoted'") ?: [] as $method) {
                $classMethod = SpiceUtils::loadExecutionClassMethod($method['prompt_method']);
                if (!$classMethod) continue;

                $text = $classMethod->class->{$classMethod->method}($bean, $method['method_params']);
                if (is_string($text) && $text !== '') $texts[] = $text;
            }
        }

        return $texts;
    }

    /**
     * loads the prompts linked to a parent prompt, ordered by the link sequence
     * @param string $parentId
     * @return array[] prompt rows as returned by get()
     * @throws NotFoundException|DatabaseException
     */
    public static function getChildren(string $parentId): array
    {
        $db = DBManagerFactory::getInstance();
        $quoted = $db->quote($parentId);
        $links = [];

        foreach (self::LINK_TABLES as $table) {
            $result = $db->query("SELECT child_id, sequence FROM $table WHERE parent_id = '$quoted'");
            while ($link = $db->fetchByAssoc($result)) {
                $links[] = $link;
            }
        }

        usort($links, fn(array $a, array $b): int => (int)$a['sequence'] <=> (int)$b['sequence']);

        return array_map(fn(array $link): array => self::get($link['child_id']), $links);
    }

    /**
     * returns the class names of the meta tools declared on a prompt, ordered by sequence, global before custom
     * @param string $promptId
     * @return string[]
     * @throws DatabaseException
     */
    public static function getMetaToolClasses(string $promptId): array
    {
        $db = DBManagerFactory::getInstance();
        $quoted = $db->quote($promptId);
        $rows = [];

        foreach (self::META_TOOL_TABLES as $table) {
            $result = $db->query("SELECT class_name, sequence FROM $table WHERE prompt_id = '$quoted' ORDER BY sequence");
            while ($row = $db->fetchByAssoc($result)) {
                if (!empty($row['class_name'])) $rows[] = $row;
            }
        }

        # usort is stable, so a global row stays before a custom row with the same sequence
        usort($rows, fn(array $a, array $b): int => (int)$a['sequence'] <=> (int)$b['sequence']);

        return array_column($rows, 'class_name');
    }

    /**
     * returns the id of the AI handler assigned to a prompt, null for the system default handler
     * @param string $promptId
     * @return string|null
     * @throws \Exception
     */
    public static function getHandlerId(string $promptId): ?string
    {
        $db = DBManagerFactory::getInstance();
        $quoted = $db->quote($promptId);

        return $db->getOne("SELECT handler_id FROM sysaihandlers_sysaiprompts WHERE prompt_id = '$quoted' OR custom_prompt_id = '$quoted'") ?: null;
    }

    /**
     * returns the tool scopes configured on a prompt
     * @param array $prompt
     * @return string[]
     */
    public static function getToolScopes(array $prompt): array
    {
        return array_values(array_filter(array_map('trim', explode(',', (string)($prompt['tool_scopes'] ?? '')))));
    }
}
