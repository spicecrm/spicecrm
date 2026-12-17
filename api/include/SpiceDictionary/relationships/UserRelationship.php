<?php

namespace SpiceCRM\includes\SpiceDictionary\relationships;

use SpiceCRM\includes\SpiceDictionary\SpiceDictionary;
use SpiceCRM\includes\SpiceDictionary\SpiceDictionaryDefinition;
use SpiceCRM\includes\SpiceDictionary\SpiceDictionaryRelationship;

class UserRelationship extends One2MBeanRelationship
{
    /**
     * set the type
     *
     * @var string
     */
    var $type = "user";

    /**
     * build relationship definition
     * @param array $relationship
     * @return array[]
     * @throws \Exception
     */
    public function buildRelationshipDef(array $relationship): array
    {
        $relationship = new SpiceDictionaryRelationship($relationship['id']);

        try {
            $leftDefinition = new SpiceDictionaryDefinition($relationship->relationship->lhs_sysdictionarydefinition_id);
            $leftField = SpiceDictionary::getInstance()->getFieldByDefinitionNameAndItemId($leftDefinition->name, $relationship->relationship->lhs_sysdictionaryitem_id);
            $rightDefinition = new SpiceDictionaryDefinition($relationship->relationship->rhs_sysdictionarydefinition_id);
            if ($rightDefinition->type == 'template') {
                $rightDefinition = new SpiceDictionaryDefinition($this->linkInstance->getFocus()->_sysdictionarydefinition_id);
            }
            $rightField = SpiceDictionary::getInstance()->getFieldByDefinitionNameAndItemId($rightDefinition->name, $relationship->relationship->rhs_sysdictionaryitem_id);
        } catch (\Exception $e){
            return [];
        }

        return [
            'id' => $relationship->id,
            'relationship_name' => $relationship->relationship->relationship_name,
            'relationship_type' => $this->type,
            'lhs_table' => $leftDefinition->tablename,
            'lhs_module' => $leftDefinition->getModuleName(),
            'lhs_key' => $leftField->name,
            'rhs_table' => $rightDefinition->tablename,
            'rhs_module' => $rightDefinition->getModuleName(),
            'rhs_key' => $rightField->name,
            'deleted' => 0
        ];
    }

    /**
     * build link fields
     * @param SpiceDictionaryRelationship $relationship
     * @param string $definitionId
     * @return array[]
     */
    public static function buildLinkFields(SpiceDictionaryRelationship $relationship, string $definitionId): array
    {
        $forSide = Relationship::getDefinitionSide($relationship, $definitionId);

        # only right side has link fields
        if ($forSide != 'rhs' || !$relationship->relationship->rhs_linkname) {
            return [];
        }

        try {
            $leftDefinition = new SpiceDictionaryDefinition($relationship->relationship->lhs_sysdictionarydefinition_id);
            $rightDefinition = new SpiceDictionaryDefinition($definitionId);
            $rightField = SpiceDictionary::getInstance()->getFieldByDefinitionNameAndItemId($rightDefinition->name, $relationship->relationship->rhs_sysdictionaryitem_id);
        } catch (\Exception $e) {
            return [];
        }

        $fields = [];

        $linkField = [
            'name' => $relationship->relationship->rhs_linkname,
            'type' => 'link',
            'relationship' => $relationship->relationship->relationship_name,
            'source' => 'non-db',
            'module' => $leftDefinition->getModuleName(),
            'vname' => $relationship->relationship->rhs_linklabel,
            'duplicate_merge' => $relationship->relationship->rhs_duplicatemerge
        ];

        $fields[$relationship->relationship->rhs_linkname] = $linkField;

        if ($relationship->relationship->rhs_relatename) {
            $fields[$relationship->relationship->rhs_relatename] = [
                'name' => $relationship->relationship->rhs_relatename,
                'type' => 'linkeduser',
                'rname' => 'user_name',
                'id_name' => $rightField->name,
                'link' => $relationship->relationship->rhs_linkname,
                'source' => 'non-db',
                'module' => $leftDefinition->getModuleName(),
                'vname' => $relationship->relationship->rhs_relatelabel,
                'duplicate_merge' => $relationship->relationship->rhs_duplicatemerge
            ];
        }

        return $fields;
    }
}