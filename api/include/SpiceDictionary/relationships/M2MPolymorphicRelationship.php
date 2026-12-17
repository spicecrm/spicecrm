<?php
/***** SPICE-HEADER-SPACEHOLDER *****/

namespace SpiceCRM\includes\SpiceDictionary\relationships;

use SpiceCRM\includes\SpiceDictionary\SpiceDictionary;
use SpiceCRM\includes\SpiceDictionary\SpiceDictionaryDefinition;
use SpiceCRM\includes\SpiceDictionary\SpiceDictionaryRelationship;
use SpiceCRM\includes\SpiceDictionary\SpiceDictionaryRelationships;

/**
 * a many to many relationship whose join table links the left record to records of several modules: the join table
 * holds the id and the module of the related record (the role column). The main relationship defines the left side
 * and the join table, each polymorph entry adds a module the left records can be linked to and becomes a many to many
 * relationship of its own, filtered on and writing the module into the role column. The left module gets a link per
 * polymorph, named after the link of the main relationship and the table of the module, the module a link back.
 * @api
 */
class M2MPolymorphicRelationship extends M2MRelationship
{
    var $type = "many-to-many-polymorph";

    /**
     * initialize the instance from a polymorph entry of the relationship
     * @param array $relationship
     * @return void
     * @throws \Exception
     */
    protected function initialize(array $relationship): void
    {
        $this->def = $this->buildRelationshipDef($relationship);
        $this->lhsLink = $this->def['lhs_linkname'] ?? null;
        $this->rhsLink = $this->def['rhs_linkname'] ?? null;
    }

    /**
     * the many to many definition of one polymorph entry: the left side and the join table of the main relationship, the module of the polymorph as right side, the module as value of the role column; empty for the main relationship itself, which links nothing on its own
     * @param array $relationship the polymorph entry
     * @return array
     * @throws \Exception
     */
    public function buildRelationshipDef(array $relationship): array
    {
        if (empty($relationship['relationship_id'])) return [];

        try {
            $mainRelationship = new SpiceDictionaryRelationship($relationship['relationship_id']);
            $main = $mainRelationship->relationship;
            $leftDefinition = new SpiceDictionaryDefinition($main->lhs_sysdictionarydefinition_id);
            $rightDefinition = new SpiceDictionaryDefinition($relationship['lhs_sysdictionarydefinition_id']);
            $joinDefinition = new SpiceDictionaryDefinition($main->join_sysdictionarydefinition_id);
            $dictionary = SpiceDictionary::getInstance();
            $leftField = $dictionary->getFieldByDefinitionNameAndItemId($leftDefinition->name, $main->lhs_sysdictionaryitem_id);
            $rightField = $dictionary->getFieldByDefinitionNameAndItemId($rightDefinition->name, $relationship['lhs_sysdictionaryitem_id']);
            $joinLeftField = $dictionary->getFieldByDefinitionNameAndItemId($joinDefinition->name, $main->join_lhs_sysdictionaryitem_id);
            $joinRightField = $dictionary->getFieldByDefinitionNameAndItemId($joinDefinition->name, $main->join_rhs_sysdictionaryitem_id);
            $roleField = $dictionary->getFieldByDefinitionNameAndItemId($joinDefinition->name, $main->relationship_role_column);
        } catch (\Exception $e) {
            return [];
        }

        return [
            'id' => $relationship['id'],
            'relationship_name' => $relationship['relationship_name'],
            'relationship_type' => $this->type,
            'lhs_table' => $leftDefinition->tablename,
            'lhs_module' => $leftDefinition->getModuleName(),
            'lhs_key' => $leftField->name,
            'lhs_linkname' => self::getLeftLinkName($main->lhs_linkname, $rightDefinition->tablename),
            'rhs_table' => $rightDefinition->tablename,
            'rhs_module' => $rightDefinition->getModuleName(),
            'rhs_key' => $rightField->name,
            'rhs_linkname' => $relationship['rhs_link_name'],
            'join_table' => $joinDefinition->tablename,
            'join_key_lhs' => $joinLeftField->name,
            'join_key_rhs' => $joinRightField->name,
            'relationship_role_column' => $roleField->name,
            'relationship_role_column_value' => $rightDefinition->getModuleName(),
            'deleted' => 0,
            'fields' => $dictionary->getDefs($joinDefinition->tablename)['fields']
        ];
    }

    /**
     * the link fields of a dictionary: the left dictionary gets a link per polymorph, a polymorph module the link back to the left records
     * @param SpiceDictionaryRelationship $relationship the main relationship
     * @param string $definitionId
     * @return array[]
     * @throws \Exception
     */
    public static function buildLinkFields(SpiceDictionaryRelationship $relationship, string $definitionId): array
    {
        $main = $relationship->relationship;

        try {
            $leftDefinition = new SpiceDictionaryDefinition($main->lhs_sysdictionarydefinition_id);
        } catch (\Exception $e) {
            return [];
        }

        $fields = [];
        foreach (SpiceDictionaryRelationships::getInstance()->getPolymorphListForRelationship($relationship->id) as $polymorph) {
            try {
                $rightDefinition = new SpiceDictionaryDefinition($polymorph['lhs_sysdictionarydefinition_id']);
            } catch (\Exception $e) {
                continue;
            }

            if ($definitionId == $leftDefinition->id && !empty($main->lhs_linkname)) {
                $linkName = self::getLeftLinkName($main->lhs_linkname, $rightDefinition->tablename);
                $fields[$linkName] = [
                    'name' => $linkName,
                    'type' => 'link',
                    'relationship' => $polymorph['relationship_name'],
                    'module' => $rightDefinition->getModuleName(),
                    'source' => 'non-db',
                    'vname' => $main->lhs_linklabel,
                    'duplicate_merge' => $main->lhs_duplicatemerge,
                    'duplicate_linked' => $main->lhs_duplicatelinked,
                    'default' => (bool) $main->lhs_linkdefault
                ];
            }

            if ($definitionId == $rightDefinition->id && !empty($polymorph['rhs_link_name'])) {
                $fields[$polymorph['rhs_link_name']] = [
                    'name' => $polymorph['rhs_link_name'],
                    'type' => 'link',
                    'relationship' => $polymorph['relationship_name'],
                    'module' => $leftDefinition->getModuleName(),
                    'source' => 'non-db',
                    'vname' => $polymorph['rhs_link_label'],
                    'duplicate_merge' => $polymorph['rhs_duplicatemerge'],
                    'duplicate_linked' => $polymorph['rhs_duplicatelinked']
                ];
            }
        }

        return $fields;
    }

    /**
     * the name of the link of the left module to the records of one polymorph module
     * @param string $linkName the link name of the main relationship
     * @param string $tablename the table of the polymorph module
     * @return string
     */
    public static function getLeftLinkName(string $linkName, string $tablename): string
    {
        return "{$linkName}_{$tablename}";
    }
}
