<?php

namespace SpiceCRM\includes\SpiceUI\Loaders;

use SpiceCRM\includes\ErrorHandlers\DatabaseException;
use SpiceCRM\includes\SpiceCache\SpiceCache;
use SpiceCRM\includes\SpiceDictionary\database\DBManagerFactory;

/**
 * loader methods to load the metadata for the spice ui e.g. actionsets, fieldsets, etc…
 */
class SpiceUIMetadataLoader
{
    /**
     * get fieldset data with items
     * @param bool $useCache
     * @return array
     * @throws DatabaseException
     */
    public static function getFieldSets(bool $useCache = true): array
    {
        // check if cached
        if ($useCache) {
            $cached = SpiceCache::get('spiceFieldSets');
            if($cached) return $cached;
        }

        $db = DBManagerFactory::getInstance();

        $retArray = [];
        $fieldsets = $db->query("SELECT sysuifieldsetsitems.*, sysuifieldsets.id fid, sysuifieldsets.module, sysuifieldsets.name,
                                sysuifieldsets.package fieldsetpackage, sysuifieldsets.version fieldsetversion FROM sysuifieldsets LEFT JOIN sysuifieldsetsitems ON sysuifieldsetsitems.fieldset_id = sysuifieldsets.id ORDER BY fieldset_id, sequence");
        while ($fieldset = $db->fetchByAssoc($fieldsets)) {

            if (!isset($retArray[$fieldset['fid']])) {
                $retArray[$fieldset['fid']] = [
                    'id' => $fieldset['fid'],
                    'name' => $fieldset['name'],
                    'package' => $fieldset['fieldsetpackage'],
                    'version' => $fieldset['fieldsetversion'],
                    'module' => $fieldset['module'] ?: '*',
                    'type' => 'global',
                    'items' => []
                ];
            }

            if (!empty($fieldset['field']))
                $retArray[$fieldset['fid']]['items'][] = [
                    'id' => $fieldset['id'],
                    'package' => $fieldset['package'],
                    'version' => $fieldset['version'],
                    'field' => $fieldset['field'],
                    'fieldconfig' => json_decode(str_replace(["\r", "\n", "\t", "&#039;", "'"], ['', '', '', '"', '"'], html_entity_decode($fieldset['fieldconfig'])), true) ?: new \stdClass(),
                    'sequence' => $fieldset['sequence']
                ];
            elseif (!empty($fieldset['fieldset']))
                $retArray[$fieldset['fid']]['items'][] = [
                    'id' => $fieldset['id'],
                    'package' => $fieldset['package'],
                    'version' => $fieldset['version'],
                    'fieldset' => $fieldset['fieldset'],
                    'fieldconfig' => json_decode(str_replace(["\r", "\n", "\t", "&#039;", "'"], ['', '', '', '"', '"'], html_entity_decode($fieldset['fieldconfig'])), true) ?: new \stdClass(),
                    'sequence' => $fieldset['sequence']
                ];
        }


        $fieldsets = $db->query("SELECT sysuicustomfieldsetsitems.*, sysuicustomfieldsets.id fid, sysuicustomfieldsets.module, sysuicustomfieldsets.name, sysuicustomfieldsets.package fieldsetpackage, sysuicustomfieldsets.version fieldsetversion
FROM sysuicustomfieldsets LEFT JOIN sysuicustomfieldsetsitems ON sysuicustomfieldsetsitems.fieldset_id = sysuicustomfieldsets.id ORDER BY fieldset_id, sequence");
        while ($fieldset = $db->fetchByAssoc($fieldsets)) {

            if (!isset($retArray[$fieldset['fid']])) {
                $retArray[$fieldset['fid']] = [
                    'id' => $fieldset['fid'],
                    'name' => $fieldset['name'],
                    'package' => $fieldset['fieldsetpackage'],
                    'version' => $fieldset['fieldsetversion'],
                    'module' => $fieldset['module'] ?: '*',
                    'type' => 'custom',
                    'items' => []
                ];
            }

            if (!empty($fieldset['field']))
                $retArray[$fieldset['fid']]['items'][] = [
                    'id' => $fieldset['id'],
                    'package' => $fieldset['package'],
                    'version' => $fieldset['version'],
                    'field' => $fieldset['field'],
                    'fieldconfig' => json_decode(str_replace(["\r", "\n", "\t", "&#039;", "'"], ['', '', '', '"', '"'], html_entity_decode($fieldset['fieldconfig'])), true) ?: new \stdClass(),
                    'sequence' => $fieldset['sequence']
                ];
            elseif (!empty($fieldset['fieldset']))
                $retArray[$fieldset['fid']]['items'][] = [
                    'id' => $fieldset['id'],
                    'package' => $fieldset['package'],
                    'version' => $fieldset['version'],
                    'fieldset' => $fieldset['fieldset'],
                    'fieldconfig' => json_decode(str_replace(["\r", "\n", "\t", "&#039;", "'"], ['', '', '', '"', '"'], html_entity_decode($fieldset['fieldconfig'])), true) ?: new \stdClass(),
                    'sequence' => $fieldset['sequence']
                ];
        }

        // set the Cache
        if ($useCache) {
            SpiceCache::set('spiceFieldSets', $retArray);
        }

        return $retArray;
    }
}