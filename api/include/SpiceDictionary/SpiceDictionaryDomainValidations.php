<?php

namespace SpiceCRM\includes\SpiceDictionary;

use Exception;
use SpiceCRM\modules\SystemDeploymentCRs\SystemDeploymentCR ;
use SpiceCRM\includes\ErrorHandlers\ForbiddenException;
use SpiceCRM\includes\SpiceCache\SpiceCache;
use SpiceCRM\includes\SpiceDictionary\database\DBManagerFactory;
use SpiceCRM\includes\SugarObjects\LanguageManager;

/**
 * @property-read array<string, array> $domainValidationsWithValues all validations with their options, keyed by validation name, built on first read
 */
class SpiceDictionaryDomainValidations
{
    /**
     * the main table name
     */
    const table = 'sysdomainfieldvalidations';

    /**
     * the custom table name
     */
    const customTable = 'syscustomdomainfieldvalidations';
    /**
     * the main table name
     */
    const valuesTable = 'sysdomainfieldvalidationvalues';

    /**
     * the custom table name
     */
    const valuesCustomTable = 'syscustomdomainfieldvalidationvalues';

    /**
     * the instance for the singleton
     *
     * @var SpiceDictionaryDomainValidations|null
     */
    private static ?SpiceDictionaryDomainValidations $instance = null;

    /**
     * @var array<string, array> loaded validations with the id as the key, the only array that holds the validation data
     */
    public array $domainValidations = [];

    /**
     * @var array<string, array> loaded validation values with the id as the key, the only array that holds the value data
     */
    public array $domainValidationValues = [];

    /**
     * @var array<string, array[]> options of the foreign validations with the validation id as the key, read from the tables the validations point to
     */
    protected array $foreignValidationValues = [];

    /**
     * @var array<string, string> validation id with the validation name as the key
     */
    protected array $domainValidationIdsByName = [];

    /**
     * @var array<string, string[]> value ids, global ones first, with the validation id as the key
     */
    protected array $valueIdsByValidationId = [];

    /**
     * @var array<string, array>|null all validations with their options as built for this request, null until requested or after a change
     */
    private ?array $validationsWithValues = null;

    const cacheName = 'domainValidations';

    private function __clone()
    {
    }

    private function __wakeup()
    {
    }

    /**
     * read access to domainValidationsWithValues, warning like php for any other unknown property
     * @param string $name
     * @return mixed
     */
    public function __get(string $name): mixed
    {
        if ($name === 'domainValidationsWithValues') return $this->getValidationsWithValues();

        trigger_error('Undefined property: ' . self::class . '::$' . $name, E_USER_WARNING);
        return null;
    }

    /**
     * tells isset() and empty() that the property domainValidationsWithValues exists
     * @param string $name
     * @return bool
     */
    public function __isset(string $name): bool
    {
        return $name === 'domainValidationsWithValues';
    }

    /**
     * @return SpiceDictionaryDomainValidations
     */
    static function getInstance(): SpiceDictionaryDomainValidations
    {
        if (self::$instance === null) {
            # set the instance before loading: loading the values builds SpiceDictionaryDomainValidation objects that
            # call getInstance() again, and after a cache reset in the same request a new instance would load forever
            self::$instance = new self(false);
            self::$instance->loadItems();
        }
        return self::$instance;
    }

    private function __construct(bool $load = true)
    {
        if (!$load) return;

        $this->loadItems();
    }

    /**
     * fills the validations from the cache, or from the database when the cache holds none
     * @return void
     * @throws Exception
     */
    private function loadItems(): void
    {
        $cached = SpiceCache::get(self::cacheName);

        # a cache written before the foreign validation options were kept apart lacks them and is reloaded
        if ($cached && array_key_exists('foreignValidationValues', $cached)) {
            $this->domainValidations = $cached['domainValidations'];
            $this->domainValidationValues = $cached['domainValidationValues'];
            $this->foreignValidationValues = $cached['foreignValidationValues'];
            $this->buildLookups();
        } else {
            $this->reloadItems();
        }
    }

    /**
     * rebuild the name and value lookups from the validations and values
     * @return void
     */
    private function buildLookups(): void
    {
        $this->domainValidationIdsByName = [];
        $this->valueIdsByValidationId = [];

        foreach ($this->domainValidations as $validation) {
            $this->domainValidationIdsByName[$validation['name']] = $validation['id'];
        }

        foreach ($this->domainValidationValues as $value) {
            $this->addValueToLookup($value);
        }
    }

    /**
     * retrieve domain validations and their values from the database
     * @return array
     * @throws Exception
     */
    public function retrieveValidationsAndValues(): array
    {
        $this->domainValidations = [];
        $this->domainValidationIdsByName = [];

        $this->retrieveValidations();
        $this->retrieveValidationValues();
        $this->retrieveForeignValidationValues();

        $this->writeCache();

        return [$this->domainValidations, $this->domainValidationValues];
    }

    /**
     * retrieve domain validations from the database
     * @return array
     * @throws Exception
     */
    public function retrieveValidations(): array
    {
        $db = DBManagerFactory::getInstance();

        $scopeTables = [ 'g' => self::table, 'c' => self::customTable];

        foreach($scopeTables as $scope => $table){

            $query = $db->query("SELECT {$table}.*, '$scope' as scope FROM $table");

            while($validation = $db->fetchByAssoc($query)){
                $this->pushValidationInList($validation);
            }
        }

        $this->writeCache();

        return [$this->domainValidations, $this->domainValidationValues];
    }

    /**
     * retrieve the values of the loaded validations from the database
     * @return void
     * @throws Exception
     */
    private function retrieveValidationValues(): void
    {
        $this->domainValidationValues = [];
        $this->valueIdsByValidationId = [];

        if (count($this->domainValidations) == 0) return;

        $db = DBManagerFactory::getInstance();
        $idWhere = implode("','", array_keys($this->domainValidations));

        foreach ([ 'g' => self::valuesTable, 'c' => self::valuesCustomTable] as $scope => $table) {
            $query = $db->query("SELECT {$table}.*, '$scope' as scope FROM $table WHERE sysdomainfieldvalidation_id in ('{$idWhere}')");

            while ($value = $db->fetchByAssoc($query)) {
                $this->pushValidationValueInList($value);
            }
        }
    }

    /**
     * reads the options of every foreign validation from the table it points to
     * @return void
     * @throws Exception
     */
    private function retrieveForeignValidationValues(): void
    {
        $this->validationsWithValues = null;
        $this->foreignValidationValues = [];

        foreach ($this->domainValidations as $validation) {
            if ($validation['validation_type'] != 'foreign') continue;
            $this->foreignValidationValues[$validation['id']] = (new SpiceDictionaryDomainValidation($validation['id']))->getValidationOptions(true, true);
        }
    }

    /**
     * reload the values of one validation from the database, replacing the loaded ones
     * @param string $validationId
     * @return void
     * @throws Exception
     */
    private function reloadValuesForValidation(string $validationId): void
    {
        $this->removeValidationRelatedValuesFromList($validationId);

        $db = DBManagerFactory::getInstance();

        foreach ([ 'g' => self::valuesTable, 'c' => self::valuesCustomTable] as $scope => $table) {
            $query = $db->query("SELECT {$table}.*, '$scope' as scope FROM $table WHERE sysdomainfieldvalidation_id = '{$validationId}'");

            while ($value = $db->fetchByAssoc($query)) {
                $this->pushValidationValueInList($value);
            }
        }
    }

    /**
     * returns the id of the validation with the given name
     * @param string $name
     * @return string|null
     */
    public function getValidationIdByName(string $name): ?string
    {
        return $this->domainValidationIdsByName[$name] ?? null;
    }

    /**
     * returns all validations with their options in 'validationvalues', keyed by validation name
     * @return array<string, array>
     */
    public function getValidationsWithValues(): array
    {
        if ($this->validationsWithValues !== null) return $this->validationsWithValues;

        $this->validationsWithValues = [];

        foreach ($this->domainValidationIdsByName as $name => $validationId) {
            $this->validationsWithValues[$name] = $this->withValidationValues($this->domainValidations[$validationId]);
        }

        return $this->validationsWithValues;
    }

    /**
     * the validation with its options, active and inactive, in 'validationvalues' keyed by enum value
     * @param array $validation
     * @return array
     */
    private function withValidationValues(array $validation): array
    {
        $options = $validation['validation_type'] == 'foreign' ? $this->foreignValidationValues[$validation['id']] ?? [] : $this->buildEnumOptions($validation['id']);

        $validation['validationvalues'] = [];

        foreach ($options as $option) {
            $validation['validationvalues'][$option['enumvalue']] = $option;
        }

        return $validation;
    }

    /**
     * the not deleted options of an enum validation ordered by sequence, a custom value replacing the global value of the same enum value
     * @param string $validationId
     * @return array[]
     */
    private function buildEnumOptions(string $validationId): array
    {
        $values = [];

        foreach ($this->valueIdsByValidationId[$validationId] ?? [] as $valueId) {
            if (!empty($this->domainValidationValues[$valueId]['deleted'])) continue;
            $values[] = $this->domainValidationValues[$valueId];
        }

        usort($values, fn($a, $b) => (int) $a['sequence'] <=> (int) $b['sequence']);

        $options = [];

        foreach ($values as $value) {
            if (isset($options[$value['enumvalue']]) && $value['scope'] == 'g') continue;
            unset($options[$value['enumvalue']]);
            $options[$value['enumvalue']] = [
                'enumvalue' => $value['enumvalue'],
                'label' => $value['label'],
                'sequence' => (int) $value['sequence'],
                'status' => $value['status'],
                'icon' => $value['icon'],
                'color' => $value['color'],
            ];
        }

        return array_values($options);
    }

    /**
     * push/update a validation and map its name to it, dropping the mapping of a previous name
     * @param array $validation
     * @return void
     */
    private function pushValidationInList(array $validation): void
    {
        $this->validationsWithValues = null;
        if (isset($this->domainValidations[$validation['id']])) {
            $this->removeValidationFromList($this->domainValidations[$validation['id']]);
        }

        $this->domainValidations[$validation['id']] = $validation;
        $this->domainValidationIdsByName[$validation['name']] = $validation['id'];
    }

    /**
     * remove a validation from the list and its name from the lookup
     * @param array $validation
     * @return void
     */
    private function removeValidationFromList(array $validation): void
    {
        $this->validationsWithValues = null;
        unset($this->domainValidations[$validation['id']]);

        if (($this->domainValidationIdsByName[$validation['name']] ?? null) === $validation['id']) {
            unset($this->domainValidationIdsByName[$validation['name']]);
        }
    }

    /**
     * push/update a validation value and list its id under its validation
     * @param array $value
     * @return void
     */
    private function pushValidationValueInList(array $value): void
    {
        $this->validationsWithValues = null;
        $this->domainValidationValues[$value['id']] = $value;
        $this->addValueToLookup($value);
    }

    /**
     * list the id of a value under its validation
     * @param array $value
     * @return void
     */
    private function addValueToLookup(array $value): void
    {
        $validationId = $value['sysdomainfieldvalidation_id'];

        if (!in_array($value['id'], $this->valueIdsByValidationId[$validationId] ?? [], true)) {
            $this->valueIdsByValidationId[$validationId][] = $value['id'];
        }
    }

    /**
     * remove all values of a validation from the list and from the lookup
     * @param string $validationId
     * @return void
     */
    private function removeValidationRelatedValuesFromList(string $validationId): void
    {
        $this->validationsWithValues = null;
        foreach ($this->valueIdsByValidationId[$validationId] ?? [] as $valueId) {
            unset($this->domainValidationValues[$valueId]);
        }

        unset($this->valueIdsByValidationId[$validationId]);
    }

    /**
     * reload the items from the database
     * @return void
     * @throws Exception
     */
    public function reloadItems(): void
    {
        $this->retrieveValidationsAndValues();
    }

    /**
     * write the validations, values and foreign options to the cache, the lookups are rebuilt from them when the cache is read
     * @return void
     */
    private function writeCache(): void
    {
        SpiceCache::set(self::cacheName, [
            'domainValidations' => $this->domainValidations,
            'domainValidationValues' => $this->domainValidationValues,
            'foreignValidationValues' => $this->foreignValidationValues,
        ]);
    }

    public function createDictionaryValidationDoms($language){
        if(empty($language)){
            $language = $GLOBALS['current_language'];
        }

        $sys_app_list_strings = [];
        // $validations = self::loadDictionaryValidations();
        $syslanguagelabels[$language] = LanguageManager::loadDatabaseLanguage($language);

        foreach($this->getValidationsWithValues() as $dom => $definition){
            // re-organize and add translation
            foreach($definition['validationvalues'] as $def){
                if($def['status'] == 'a') {
                    $translation = (!empty($syslanguagelabels[$language][$def['label']]['default']) ? $syslanguagelabels[$language][$def['label']]['default'] : $def['enumvalue']);
                    $sys_app_list_strings[$dom][$language]['values'][$def['enumvalue']]['enumvalue'] = $def['enumvalue'];
                    $sys_app_list_strings[$dom][$language]['values'][$def['enumvalue']]['translation'] = $translation;
                    $sys_app_list_strings[$dom][$language]['values'][$def['enumvalue']]['sequence'] = $def['sequence'];
                }
            }

            // sort by the sequence
            if(is_array($sys_app_list_strings[$dom][$language]['values'])){
                $arrmap = array_map(function($element) {
                    return $element['sequence'];
                }, $sys_app_list_strings[$dom][$language]['values']);
                array_multisort($arrmap, ($definition['sort_flag'] == 'desc' ? SORT_DESC : SORT_ASC), $sys_app_list_strings[$dom][$language]['values']);
            }
        }

        return $sys_app_list_strings;
    }

    /**
     * adds a validation
     *
     * @param array $validation
     * @return void
     * @throws Exception
     */
    public function addValidation(array $validation)
    {
        //get teh table
        $table = $validation['scope'] == 'c' ? self::customTable : self::table;

        $this->pushValidationInList($validation);

        unset($validation['scope']);

        SystemDeploymentCR::writeDBEntry($table, $validation['id'], $validation, $validation['name']);

        $this->writeCache();
    }

    /**
     * delete a validation
     * @param string $validationId
     * @return void
     * @throws Exception
     */
    public function deleteValidationWithValues(string $validationId): void
    {
        $validation = $this->domainValidations[$validationId];

        $this->checkCanDeleteValidation($validation['id']);

        $this->deleteValidation($validation);
        $this->removeValidationFromList($validation);

        # the values are deleted in the database before they leave the list, the delete reads them from it
        $this->deleteValidationRelatedValues($validation['id']);
        $this->removeValidationRelatedValuesFromList($validation['id']);

        $this->writeCache();
    }

    /**
     * delete a validation
     * @param array $validation
     * @return void
     * @throws Exception
     */
    private function deleteValidation(array $validation): void
    {
        $table = $validation['scope'] == 'c' ? self::customTable : self::table;

        SystemDeploymentCR::deleteDBEntry($table, $validation['id'], $validation['name']);

    }

    /**
     * check if a validation can be deleted
     * @param string $validationId
     * @return void
     * @throws ForbiddenException
     */
    public function checkCanDeleteValidation(string $validationId)
    {
        $domainFields = SpiceDictionaryDomainFields::getInstance()->getDomainFields();

        foreach ($domainFields as $domainField) {
            if ($domainField['status'] == 'a' && $domainField['sysdomainfieldvalidation_id'] == $validationId) {
                throw new ForbiddenException("Domain field validation with id '$validationId' is still in use");
            }
        }
    }

    /**
     * delete validation related values
     * @param string $validationId
     * @return void
     * @throws Exception
     */
    private function deleteValidationRelatedValues(string $validationId)
    {
        foreach ($this->domainValidationValues as $validationValue) {
            if ($validationValue['sysdomainfieldvalidation_id'] !== $validationId) continue;
            $valueTable = $validationValue['scope'] == 'c' ? self::valuesCustomTable : self::valuesTable;
            SystemDeploymentCR::deleteDBEntry($valueTable, $validationValue['id'], $validationValue['name']);
        }
    }

    /**
     * save the enum values for a validation
     * @param string $validationId
     * @param array $values
     * @return void
     * @throws Exception
     */
    public function setValues(string $validationId, array $values){

        $db = DBManagerFactory::getInstance();

        $activeValues = [];

        $tableScopes = ['g' => self::valuesTable, 'c' => self::valuesCustomTable];

        foreach($tableScopes as $scope => $table){

            $query = $db->query("SELECT id, enumvalue, '$scope' scope FROM $table WHERE sysdomainfieldvalidation_id='$validationId'");

            while($option = $db->fetchByAssoc($query)){
                $activeValues[$option['id']] = $option;
            }
        }

        foreach ($values as $value){

            $table = $value['scope'] == 'c' ? self::valuesCustomTable : self::valuesTable;

            # if a global value is customized, keep the global value
            if ($value['scope'] == 'c' && $global = array_filter($activeValues, fn($v) => $v['scope'] == 'g' && $v['enumvalue'] == $value['enumvalue'])) {
                unset($activeValues[array_key_first($global)]);
            }

            unset($value['scope']);

            SystemDeploymentCR::writeDBEntry($table, $value['id'], $value, $value['enumvalue'] ?? 'empty');

            unset($activeValues[$value['id']]);
        }

        // delete the nonexistent
        foreach ($activeValues as $activeValue){
            $table = $activeValue['scope'] == 'c' ? self::valuesCustomTable : self::valuesTable;
            SystemDeploymentCR::deleteDBEntry($table,$activeValue['id'], $activeValue['enumvalue'] ?? 'empty' );
        }

        $this->reloadValuesForValidation($validationId);
        $this->writeCache();

        foreach (LanguageManager::getLanguages()['available'] as $language){
            SpiceCache::clear("app_list_strings.{$language['language_code']}");
            SpiceCache::clear("cachedlanguage{$language['language_code']}");
        }
    }

    /**
     * initialize and set validations and values from the system package for installer
     * @param array $validations
     * @param array $values
     * @return void
     */
    public static function initializeFromSystemPackage(array $validations, array $values)
    {
        self::$instance = new self(false);

        foreach ($validations as $validation) {
            $validation->scope = 'g';
            self::$instance->pushValidationInList((array) $validation);
        }

        foreach ($values as $value) {
            $value->scope = 'g';
            self::$instance->pushValidationValueInList((array) $value);
        }

        self::$instance->writeCache();
    }
}