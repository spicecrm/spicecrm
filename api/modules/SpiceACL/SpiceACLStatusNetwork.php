<?php
/***** SPICE-HEADER-SPACEHOLDER *****/

namespace SpiceCRM\modules\SpiceACL;

use Exception;
use SpiceCRM\includes\SpiceBeans\SpiceBean;
use SpiceCRM\includes\SpiceCache\SpiceCache;
use SpiceCRM\includes\SpiceDictionary\database\DBManagerFactory;

/**
 * the access rules of a status network: a status managed field only changes along its network, a transition with a required ACL action needs that action, and that action alone lets a user without edit right save the status change
 */
class SpiceACLStatusNetwork
{
    /**
     * the fields a save sends along besides the changed ones
     */
    private const TRANSPORT_FIELDS = ['id', 'date_modified'];

    /**
     * the key the status networks are cached under
     */
    private const CACHE_KEY = 'spiceACLStatusNetworks';

    /**
     * the status networks per domain, loaded once per request
     * @var array<string, array<string, array>>|null
     */
    private static ?array $networks = null;

    /**
     * returns the change of a status managed field the posted data makes, with the transition of its status network or null if the network has none for it; null if no status managed field changes
     * @param SpiceBean $bean the record as it is stored
     * @param array $postParams the posted record data
     * @return array{statusfield: string, transition: ?array}|null
     * @throws Exception
     */
    public static function getStatusChange(SpiceBean $bean, array $postParams): ?array
    {
        foreach ($bean->field_defs as $fieldName => $fieldDefinition) {
            if (empty($fieldDefinition['options']) || !array_key_exists($fieldName, $postParams) || is_array($postParams[$fieldName])) continue;

            $statusFrom = (string)$bean->{$fieldName};
            $statusTo = (string)$postParams[$fieldName];
            if ($statusFrom === $statusTo || !self::hasNetwork($fieldDefinition['options'])) continue;

            return ['statusfield' => $fieldName, 'transition' => self::findTransition($fieldDefinition['options'], $statusFrom, $statusTo)];
        }

        return null;
    }

    /**
     * true if the posted data changes nothing but the given status field of the record
     * @param SpiceBean $bean the record as it is stored
     * @param array $postParams the posted record data
     * @param string $statusField
     * @return bool
     */
    public static function changesOnlyStatus(SpiceBean $bean, array $postParams, string $statusField): bool
    {
        foreach ($postParams as $fieldName => $value) {
            if ($fieldName == $statusField || in_array($fieldName, self::TRANSPORT_FIELDS)) continue;
            if (!isset($bean->field_defs[$fieldName])) continue;
            if (is_array($value) || (string)$value !== (string)$bean->{$fieldName}) return false;
        }

        return true;
    }

    /**
     * returns the transition of a domain from one status to another, null if its status network has none
     * @param string $domain
     * @param string $statusFrom
     * @param string $statusTo
     * @return array|null the status network row
     * @throws Exception
     */
    private static function findTransition(string $domain, string $statusFrom, string $statusTo): ?array
    {
        return self::getNetworks()[$domain]["$statusFrom|$statusTo"] ?? null;
    }

    /**
     * true if the domain has a status network
     * @param string $domain
     * @return bool
     * @throws Exception
     */
    private static function hasNetwork(string $domain): bool
    {
        return isset(self::getNetworks()[$domain]);
    }

    /**
     * returns the transitions of all status networks per domain, keyed by status from and status to; held for the request and in the SpiceCache, which a configuration save resets
     * @return array<string, array<string, array>>
     * @throws Exception
     */
    private static function getNetworks(): array
    {
        if (self::$networks === null) {
            $cached = SpiceCache::get(self::CACHE_KEY);
            self::$networks = is_array($cached) ? $cached : self::buildNetworksCache();
        }

        return self::$networks;
    }

    /**
     * reads the transitions of all domains, a customized domain from the custom table only, and writes them to the cache
     * @return array<string, array<string, array>>
     * @throws Exception
     */
    private static function buildNetworksCache(): array
    {
        $db = DBManagerFactory::getInstance();
        $tables = $db->tableExists('systcustomstatusnetworks') ? ['systcustomstatusnetworks', 'syststatusnetworks'] : ['syststatusnetworks'];

        $networks = [];
        foreach ($tables as $table) {
            $customizedDomains = array_keys($networks);
            $rows = $db->query("SELECT * FROM $table");
            while ($row = $db->fetchByAssoc($rows)) {
                if (in_array($row['domain'], $customizedDomains)) continue;
                $networks[$row['domain']]["{$row['status_from']}|{$row['status_to']}"] = $row;
            }
        }

        SpiceCache::set(self::CACHE_KEY, $networks);

        return $networks;
    }
}
