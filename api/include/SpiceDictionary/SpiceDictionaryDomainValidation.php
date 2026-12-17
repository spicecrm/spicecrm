<?php

namespace SpiceCRM\includes\SpiceDictionary;

use SpiceCRM\modules\SystemDeploymentCRs\SystemDeploymentCR ;
use SpiceCRM\includes\ErrorHandlers\Exception;
use SpiceCRM\includes\SpiceCache\SpiceCache;
use SpiceCRM\includes\SpiceDictionary\database\DBManagerFactory;
use SpiceCRM\includes\SugarObjects\LanguageManager;

class SpiceDictionaryDomainValidation
{
    /**
     * @var the id of the domain
     */
    protected $id;

    public $domainvalidation;

    /**
     * @param array|string $id
     * @throws Exception
     */
    public function __construct($id){
        if(is_array($id)) $id = $id['id'];

        $this->id = $id;

        $res = SpiceDictionaryDomainValidations::getInstance()->domainValidations[$id];

        if(!$res){
            throw new Exception("Domainfieldvalidation with ID {$id} is not defined or not active");
        }

        $this->domainvalidation = (object) $res;
    }

    /**
     * @param bool $detailed if true, returns the full value record (enumvalue, label, sequence, status, icon, color) instead of just the enumvalue
     * @param bool $includeInactive if true, inactive enum values are returned as well, with their status
     * @return array
     */
    public function getValidationOptions($detailed = false, bool $includeInactive = false){
        switch($this->domainvalidation->validation_type){
            case 'foreign':
                return $this->getForeignValidationOptions($detailed);
            default:
                return $this->getEnumValidationOptions($detailed, $includeInactive);
        }
    }

    /**
     * gets the enum values for an options/enum type validation from the sysdomainfieldvalidationvalues tables, a custom value replaces the global value with the same enumvalue
     *
     * @param bool $detailed
     * @param bool $includeInactive
     * @return array
     */
    private function getEnumValidationOptions($detailed = false, bool $includeInactive = false){
        $enumValues = [];
        $db = DBManagerFactory::getInstance();
        $statusWhere = $includeInactive ? '' : " AND status='a'";
        $optionsObject = $db->query("SELECT * FROM (SELECT enumvalue, sequence, label, status, icon, color, 'g' scope FROM sysdomainfieldvalidationvalues WHERE deleted = 0{$statusWhere} AND sysdomainfieldvalidation_id='{$this->id}' UNION ALL SELECT enumvalue, sequence, label, status, icon, color, 'c' scope FROM syscustomdomainfieldvalidationvalues WHERE deleted = 0{$statusWhere} AND sysdomainfieldvalidation_id='{$this->id}') unres ORDER BY sequence");

        $options = [];
        while($option = $db->fetchByAssoc($optionsObject)){
            if(isset($options[$option['enumvalue']]) && $option['scope'] == 'g') continue;
            unset($options[$option['enumvalue']]);
            $options[$option['enumvalue']] = $option;
        }

        foreach($options as $option){
            if($detailed){
                $enumValues[] = [
                    'enumvalue' => $option['enumvalue'],
                    'label' => $option['label'],
                    'sequence' => (int)$option['sequence'],
                    'status' => $option['status'],
                    'icon' => $option['icon'],
                    'color' => $option['color'],
                ];
            } else {
                $enumValues[] = $option['enumvalue'];
            }
        }
        return $enumValues;
    }

    /**
     * gets the enum values for a foreign type validation by selecting the value, label and (optional) color field from the linked dictionary table
     *
     * @param bool $detailed
     * @return array
     */
    private function getForeignValidationOptions($detailed = false){
        $parameters = json_decode($this->domainvalidation->validation_parameters, true);
        if(empty($parameters['dictionarydefinition_id']) || empty($parameters['item_value_id']) || empty($parameters['item_label_id'])) return [];

        $definition = new SpiceDictionaryDefinition($parameters['dictionarydefinition_id'], false);
        if(!$definition->tablename) return [];
        $tablename = $definition->tablename;

        $valuefield = (new SpiceDictionaryItem($parameters['item_value_id']))->name;
        $labelfield = (new SpiceDictionaryItem($parameters['item_label_id']))->name;
        $colorfield = !empty($parameters['item_color_id']) ? (new SpiceDictionaryItem($parameters['item_color_id']))->name : null;

        $definitionItems = SpiceDictionaryItems::getInstance()->getItemsForDictionary($parameters['dictionarydefinition_id'], null);
        $hasDeletedField = in_array('deleted', array_column($definitionItems, 'name'));
        $whereClause = $hasDeletedField ? " WHERE deleted = 0" : "";

        $colorSelect = $colorfield ? ", {$colorfield} AS color" : "";

        $enumValues = [];
        $db = DBManagerFactory::getInstance();
        $optionsObject = $db->query("SELECT {$valuefield} AS enumvalue, {$labelfield} AS label{$colorSelect} FROM {$tablename}{$whereClause} ORDER BY {$labelfield}");
        $sequence = 0;
        while($option = $db->fetchByAssoc($optionsObject)){
            if($detailed){
                $enumValues[] = [
                    'enumvalue' => $option['enumvalue'],
                    'label' => $option['label'],
                    'sequence' => $sequence,
                    'status' => 'a',
                    'icon' => null,
                    'color' => $colorfield ? $option['color'] : null,
                ];
            } else {
                $enumValues[] = $option['enumvalue'];
            }
            $sequence++;
        }
        return $enumValues;
    }

    /**
     * gets the definition
     *
     * @return object
     */
    public function getDefinition(){
        return $this->domainvalidation;
    }

}