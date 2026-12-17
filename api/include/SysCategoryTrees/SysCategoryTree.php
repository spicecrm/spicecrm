<?php

namespace SpiceCRM\includes\SysCategoryTrees;

use Exception;
use SpiceCRM\includes\SpiceBeans\SpiceModules;
use SpiceCRM\includes\SpiceDictionary\database\DBManagerFactory;
use SpiceCRM\includes\SpiceSingleton;

class SysCategoryTree extends SpiceSingleton
{
    private $initialized = false;

    private $categoryTreeLinks = [];

    private function initialize(){
        $db = DBManagerFactory::getInstance();

        if (!$db->tableExists('syscategorytreelinks')) return;

        $treeLinks = $db->query("SELECT module_id, syscategorytree_id, module_field, module_field_c1, module_field_c2, module_field_c3, module_field_c4, add_params_mapping FROM syscategorytreelinks");
        while($treeLink = $db->fetchByAssoc($treeLinks)){
            $this->categoryTreeLinks[$treeLink['module_id']][] = self::decodeTreeLink($treeLink);
        }
        $this->initialized = true;
    }

    /**
     * the tree link with its add params mapping decoded to a list of {addparam, field}, empty when it has none
     *
     * @param array $treeLink
     * @return array
     */
    public static function decodeTreeLink(array $treeLink): array
    {
        $mapping = !empty($treeLink['add_params_mapping']) ? json_decode(html_entity_decode($treeLink['add_params_mapping']), true) : null;
        $treeLink['add_params_mapping'] = is_array($mapping) ? $mapping : [];

        return $treeLink;
    }

    public function getTreeLinksByModule($module){
        if(!$this->initialized) $this->initialize();

        // getthe module id
        $moduleId = SpiceModules::getInstance()->getModuleId($module);

        return isset($this->categoryTreeLinks[$moduleId]) ? array_values($this->categoryTreeLinks[$moduleId]) : [];

    }

    /**
     * checks if the tree holds nodes that carry no sort sequence yet
     *
     * @param string $treeId
     * @return bool
     * @throws Exception
     */
    public function hasUnsequencedNodes(string $treeId): bool
    {
        $db = DBManagerFactory::getInstance();

        $row = $db->fetchByAssoc($db->query("SELECT count(*) unsequenced FROM syscategorytreenodes WHERE syscategorytree_id = '{$db->quote($treeId)}' AND deleted = 0 AND (node_sequence IS NULL OR node_sequence = 0)"));

        return $row['unsequenced'] > 0;
    }

    /**
     * numbers all nodes of the tree level by level, deriving the order from node_key, and writes the result to node_sequence
     *
     * @param string $treeId
     * @return void
     * @throws Exception
     */
    public function sequenceTreeNodes(string $treeId): void
    {
        $db = DBManagerFactory::getInstance();

        $levels = [];
        $rows = $db->query("SELECT id, parent_id, node_key FROM syscategorytreenodes WHERE syscategorytree_id = '{$db->quote($treeId)}' AND deleted = 0");
        while ($row = $db->fetchByAssoc($rows)) {
            # nodes sharing a parent form one level; the root nodes have no parent at all
            $levels[$row['parent_id'] ?: ''][] = $row;
        }

        foreach ($levels as $nodes) {
            $this->sequenceLevel($nodes);
        }
    }

    /**
     * numbers one set of sibling nodes from 1 to n in the order of their node_key
     *
     * @param array $nodes
     * @return void
     * @throws Exception
     */
    private function sequenceLevel(array $nodes): void
    {
        $db = DBManagerFactory::getInstance();

        usort($nodes, fn($nodeA, $nodeB) => $this->compareNodeKeys($nodeA['node_key'], $nodeB['node_key']));

        $sequence = 1;
        foreach ($nodes as $node) {
            $db->updateQuery('syscategorytreenodes', ['id' => $node['id']], ['node_sequence' => $sequence++]);
        }
    }

    /**
     * compares two node keys numerically, falling back to a string comparison as soon as one of them is not a number
     *
     * @param string|null $keyA
     * @param string|null $keyB
     * @return int
     */
    private function compareNodeKeys(?string $keyA, ?string $keyB): int
    {
        if (is_numeric($keyA) && is_numeric($keyB)) {
            return (float) $keyA <=> (float) $keyB;
        }

        return strcasecmp((string) $keyA, (string) $keyB);
    }
}
