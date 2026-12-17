<?php
/***** SPICE-HEADER-SPACEHOLDER *****/

namespace SpiceCRM\includes\SpiceDictionary;

/**
 * compact, targeted reads of the data model metadata: find definitions and domains by name and read one definition with its fields, indexes and relationships, instead of the complete dictionary
 */
class SpiceDictionaryLookup
{
    /**
     * maximum number of matches a find returns
     */
    private const MAX_MATCHES = 30;

    /**
     * all domains by id, loaded once per lookup
     */
    private ?array $domains = null;

    /**
     * finds dictionary definitions whose name or table name contains the search term
     * @param string $search
     * @return array<array{id: string, name: string, tablename: ?string, sysdictionary_type: string, sysdictionary_contenttype: ?string, status: string, scope: string}>
     */
    public function findDefinitions(string $search): array
    {
        $matches = array_filter(
            SpiceDictionaryDefinitions::getInstance()->retrieveDefinitions(),
            fn(array $definition): bool => $this->contains($definition['name'], $search) || $this->contains((string)$definition['tablename'], $search)
        );

        return array_slice(array_values(array_map(fn(array $definition): array => $this->pick($definition, ['id', 'name', 'tablename', 'sysdictionary_type', 'sysdictionary_contenttype', 'status', 'scope']), $matches)), 0, self::MAX_MATCHES);
    }

    /**
     * reads one definition by id, name or table name with its fields (template references resolved to the template's field names), indexes and relationships
     * @param string $idOrName
     * @return array|null null if no definition matches
     */
    public function getDefinition(string $idOrName): ?array
    {
        $definitions = SpiceDictionaryDefinitions::getInstance()->retrieveDefinitions();
        $definition = $definitions[$idOrName] ?? null;

        foreach ($definition ? [] : $definitions as $candidate) {
            if (strcasecmp($candidate['name'], $idOrName) === 0 || strcasecmp((string)$candidate['tablename'], $idOrName) === 0) {
                $definition = $candidate;
                break;
            }
        }

        if (!$definition) return null;

        $items = $this->getItemsOfDefinition($definition['id']);

        return $definition + [
            'items' => array_map(fn(array $item): array => $this->describeItem($item, $definitions), $items),
            'indexes' => $this->getIndexesOfDefinition($definition['id'], $items),
            'relationships' => $this->getRelationshipsOfDefinition($definition['id']),
        ];
    }

    /**
     * finds domains whose name contains the search term, each with its fields, validation and enum values
     * @param string $search
     * @return array[]
     */
    public function findDomains(string $search): array
    {
        $domains = array_filter(SpiceDictionaryDomains::getInstance()->retrieveDomains(), fn(array $domain): bool => $this->contains($domain['name'], $search));
        $fields = SpiceDictionaryDomainFields::getInstance()->retrieveFields();
        [$validations, $values] = SpiceDictionaryDomainValidations::getInstance()->retrieveValidationsAndValues();

        $result = [];
        foreach (array_slice($domains, 0, self::MAX_MATCHES) as $domain) {
            $domainFields = array_values(array_filter($fields, fn(array $field): bool => $field['sysdomaindefinition_id'] === $domain['id']));
            foreach ($domainFields as &$field) {
                $validationId = $field['sysdomainfieldvalidation_id'] ?? null;
                if (empty($validationId)) continue;

                $field['validation'] = $validations[$validationId] ?? null;
                $field['validationvalues'] = array_values(array_filter($values, fn(array $value): bool => $value['sysdomainfieldvalidation_id'] === $validationId));
            }
            unset($field);

            $result[] = $domain + ['fields' => $domainFields];
        }

        return $result;
    }

    /**
     * returns the items of a definition ordered by sequence
     * @param string $definitionId
     * @return array[]
     */
    private function getItemsOfDefinition(string $definitionId): array
    {
        $items = array_values(array_filter(SpiceDictionaryItems::getInstance()->retrieveItems(), fn(array $item): bool => $item['sysdictionarydefinition_id'] === $definitionId));
        usort($items, fn(array $a, array $b): int => (int)$a['sequence'] <=> (int)$b['sequence']);

        return $items;
    }

    /**
     * describes an item compactly: its domain name, or for a template reference the template name and the names of the fields it adds
     * @param array $item
     * @param array $definitions
     * @return array
     */
    private function describeItem(array $item, array $definitions): array
    {
        $described = $this->pick($item, ['id', 'name', 'sysdomaindefinition_id', 'sysdictionary_ref_id', 'label', 'required', 'non_db', 'default_value', 'sequence', 'status', 'scope', 'version', 'package']);

        if (!empty($item['sysdomaindefinition_id'])) {
            $this->domains ??= SpiceDictionaryDomains::getInstance()->retrieveDomains();
            $described['domain'] = $this->domains[$item['sysdomaindefinition_id']]['name'] ?? null;
        }

        if (!empty($item['sysdictionary_ref_id'])) {
            $described['template'] = $definitions[$item['sysdictionary_ref_id']]['name'] ?? null;
            $described['templatefields'] = array_column($this->getItemsOfDefinition($item['sysdictionary_ref_id']), 'name');
        }

        return $described;
    }

    /**
     * returns the indexes of a definition with the names of their columns
     * @param string $definitionId
     * @param array $items the items of the definition
     * @return array[]
     */
    private function getIndexesOfDefinition(string $definitionId, array $items): array
    {
        $itemNames = array_column($items, 'name', 'id');
        $indexItems = SpiceDictionaryIndexes::getInstance()->retrieveIndexItems();
        $indexes = array_filter(SpiceDictionaryIndexes::getInstance()->retrieveIndexes(), fn(array $index): bool => $index['sysdictionarydefinition_id'] === $definitionId);

        return array_values(array_map(fn(array $index): array => $this->pick($index, ['id', 'name', 'indextype', 'status', 'scope']) + [
            'columns' => array_values(array_map(
                fn(array $indexItem): string => $itemNames[$indexItem['sysdictionaryitem_id']] ?? $indexItem['sysdictionaryitem_id'],
                array_filter($indexItems, fn(array $indexItem): bool => $indexItem['sysdictionaryindex_id'] === $index['id'])
            )),
        ], $indexes));
    }

    /**
     * returns the relationships in which the definition is the left or the right side
     * @param string $definitionId
     * @return array[]
     */
    private function getRelationshipsOfDefinition(string $definitionId): array
    {
        $relationships = array_filter(
            SpiceDictionaryRelationships::getInstance()->retrieveRelationships(),
            fn(array $relationship): bool => $relationship['lhs_sysdictionarydefinition_id'] === $definitionId || $relationship['rhs_sysdictionarydefinition_id'] === $definitionId
        );

        return array_values(array_map(fn(array $relationship): array => $this->pick($relationship, [
            'id', 'relationship_name', 'relationship_type', 'lhs_sysdictionarydefinition_id', 'lhs_sysdictionaryitem_id', 'lhs_linkname',
            'rhs_sysdictionarydefinition_id', 'rhs_sysdictionaryitem_id', 'rhs_linkname', 'status', 'scope',
        ]), $relationships));
    }

    /**
     * true if the text contains the search term, ignoring case
     * @param string $text
     * @param string $search
     * @return bool
     */
    private function contains(string $text, string $search): bool
    {
        return $search === '' || stripos($text, $search) !== false;
    }

    /**
     * returns only the given keys of a row
     * @param array $row
     * @param string[] $keys
     * @return array
     */
    private function pick(array $row, array $keys): array
    {
        return array_intersect_key($row, array_flip($keys));
    }
}
