<?php
/***** SPICE-HEADER-SPACEHOLDER *****/

namespace SpiceCRM\includes\SpiceDictionary\domainhandlers;

use Exception;
use SpiceCRM\includes\SpiceBeans\BeanFactory;
use SpiceCRM\includes\SpiceBeans\SpiceBean;
use SpiceCRM\includes\SpiceDictionary\SpiceDictionaryDomain;

/**
 * the data of a json_schema domain field: kept in a module characteristic of the record, named after the field and
 * tagged with the json schema the record holds in {field}_schema_id
 */
class JsonSchemaHandler extends SpiceDictionaryDomainHandler
{
    /**
     * fills the non-db data field with the data of the module characteristic of the field
     * @param array $item
     * @param SpiceDictionaryDomain $domain
     * @param array $fields
     * @param SpiceBean $bean
     * @return bool
     * @throws Exception when the module characteristic cannot be loaded
     */
    public function onRetrieve(array $item, SpiceDictionaryDomain $domain, array &$fields, SpiceBean $bean): bool
    {
        if (empty($bean->id)) return true;

        $characteristic = $this->findCharacteristic($item['name'], $bean);
        $fields[$item['name']] = $characteristic && !empty($characteristic->value) ? json_decode($characteristic->value) : null;

        return true;
    }

    /**
     * writes the data of the field to its module characteristic, creating it when the field gets data for the first time
     * @param array $item
     * @param SpiceDictionaryDomain $domain
     * @param array $fields
     * @param SpiceBean $bean
     * @return bool
     * @throws Exception when the module characteristic cannot be loaded or saved
     */
    public function afterSave(array $item, SpiceDictionaryDomain $domain, array &$fields, SpiceBean $bean): bool
    {
        $data = $this->encodeData($bean->{$item['name']});
        $characteristic = $this->findCharacteristic($item['name'], $bean);

        if ($data === null && !$characteristic) return true;

        if (!$characteristic) {
            $characteristic = BeanFactory::newBean('ModuleCharacteristics');
            $characteristic->name = $item['name'];
            $characteristic->parent_type = $bean->_module;
            $characteristic->parent_id = $bean->id;
        }

        $characteristic->value = $data;
        $characteristic->sysjsonschema_id = $bean->{$item['name'] . '_schema_id'};
        $characteristic->save();

        return true;
    }

    /**
     * the module characteristic holding the data of the field of the record, null when it has none yet
     * @param string $fieldName
     * @param SpiceBean $bean
     * @return SpiceBean|null
     * @throws Exception when the module characteristics cannot be loaded
     */
    private function findCharacteristic(string $fieldName, SpiceBean $bean): ?SpiceBean
    {
        $seed = BeanFactory::getBean('ModuleCharacteristics');
        $characteristic = $seed->retrieve_by_string_fields(['parent_type' => $bean->_module, 'parent_id' => $bean->id, 'name' => $fieldName], false, true, false);

        return $characteristic ?: null;
    }

    /**
     * the data as json string, null for no data
     * @param mixed $data the object or array the frontend sent, or a json string
     * @return string|null
     */
    private function encodeData(mixed $data): ?string
    {
        if ($data === null || $data === '') return null;
        if (is_string($data)) return $data;

        return json_encode($data);
    }
}
