<?php

namespace SpiceCRM\includes\SpiceUI\api\controllers;

use Exception;
use Psr\Http\Message\ServerRequestInterface as Request;
use SpiceCRM\modules\SystemDeploymentCRs\SystemDeploymentCR ;
use SpiceCRM\includes\ErrorHandlers\ForbiddenException;
use SpiceCRM\includes\SpiceCache\SpiceCache;
use SpiceCRM\includes\SpiceDictionary\database\DBManagerFactory;
use SpiceCRM\includes\SpiceSlim\SpiceResponse as Response;
use SpiceCRM\modules\Administration\AdministrationAccess;
use stdClass;

class SpiceUIFieldsetsController
{
    /**
     * get fieldsets with items
     * @param Request $req
     * @param Response $res
     * @param $args
     * @return Response
     * @throws Exception
     */
    public function getFieldsetsWithItems(Request $req, Response $res, $args): Response
    {
        $db = DBManagerFactory::getInstance();

        $fieldsetsGlobal = $db->fetchAll("SELECT sysuifieldsets.*, 'global' scope FROM sysuifieldsets ORDER BY module, name", false, '', false, true);
        $fieldsetsCustom = $db->fetchAll("SELECT sysuicustomfieldsets.*, 'custom' scope FROM sysuicustomfieldsets ORDER BY module, name",false, '', false, true);
        $fieldsetItemsGlobal = $db->fetchAll("SELECT sysuifieldsetsitems.*, 'global' scope FROM sysuifieldsetsitems ORDER BY fieldset_id, sequence", false, '', false, true);
        $fieldsetItemsCustom = $db->fetchAll("SELECT sysuicustomfieldsetsitems.*, 'custom' scope FROM sysuicustomfieldsetsitems ORDER BY fieldset_id, sequence",false, '', false, true);

        return $res->withJson([
            'fieldsets' => $fieldsetsGlobal + $fieldsetsCustom,
            'fieldsetItems' => $fieldsetItemsGlobal + $fieldsetItemsCustom,
        ]);
    }
    /**
     * @throws ForbiddenException
     * @throws Exception
     */
    static function setFieldSets(Request $req, Response $res, $args): Response
    {
        $db = DBManagerFactory::getInstance();

        $data = $req->getParsedBody();

        // check if we are an admin user
        AdministrationAccess::checkAdministrator($req);

        // add items
        foreach ($data['add'] as $fieldsetId => $fieldsetData) {

            self::insertFieldset($fieldsetId, $fieldsetData);

            $fieldsetItemTable = "sysui" . ($fieldsetData['type'] == 'custom' ? 'custom' : '') . "fieldsetsitems";

            foreach ($fieldsetData['items'] as $fieldsetItem) {

                self::insertFieldsetItem($fieldsetItem, $fieldsetId, $fieldsetData, $fieldsetItemTable);
            }
        }

        // handle the update
        foreach ($data['update'] as $fieldsetId => $fieldsetData) {

            $fieldsetTable = "sysui" . ($fieldsetData['type'] == 'custom' ? 'custom' : '') . "fieldsets";

            $existingFieldset = $db->fetchByAssoc($db->query("SELECT * FROM $fieldsetTable WHERE id='$fieldsetId'"));

            // handle fieldset
            if ($existingFieldset && SystemDeploymentCR::hasChanged($existingFieldset, $fieldsetData, ['name', 'version', 'package'])) {

                $dbData = [
                    'name' => $fieldsetData['name'],
                    'package' => $fieldsetData['package'],
                    'version' => $fieldsetData['version']
                ];

                $name = $fieldsetData['module'] . "/" . $fieldsetData['name'];

                SystemDeploymentCR::writeDBEntry($fieldsetTable, $fieldsetId, $dbData, $name, SystemDeploymentCR::ACTION_UPDATE);

            } else if (!$existingFieldset) {

                self::insertFieldset($fieldsetId, $fieldsetData);
            }

            self::handleFieldsetItems($fieldsetId, $fieldsetData);
        }

        // clear the Cache
        SpiceCache::clear('spiceFieldSets');

        return $res->withJson(true);
    }

    /**
     * @throws Exception
     */
    private static function handleFieldsetItems($fieldsetId, $fieldsetData)
    {
        $db = DBManagerFactory::getInstance();

        $fieldsetItemTable = "sysui" . ($fieldsetData['type'] == 'custom' ? 'custom' : '') . "fieldsetsitems";
        $name = $fieldsetData['module'] . "/" . $fieldsetData['name'] . '/';

        $query = $db->query("SELECT * FROM $fieldsetItemTable WHERE fieldset_id = '$fieldsetId'");

        // manage existing items
        while ($existingItem = $db->fetchByAssoc($query)) {

            $fieldsetItem = null;

            // check if the existing item exists in the update array
            $existingItemInPostData = false;
            foreach ($fieldsetData['items'] as $index => $fieldsetItem) {

                if ($fieldsetItem['id'] == $existingItem['id']) {

                    $fieldsetItem = $fieldsetData['items'][$index];
                    // remove the item from items array
                    unset($fieldsetData['items'][$index]);
                    $existingItemInPostData = true;
                    break;
                }
            }

            // prepare for check
            $existingItem['fieldconfig'] = json_decode($existingItem['fieldconfig']);

            // if we have the item and it has changed
            if ($existingItemInPostData && SystemDeploymentCR::hasChanged($existingItem, $fieldsetItem, ['sequence', 'package', 'version', 'field', 'fieldset', 'fieldconfig'])) {

                $dbData = [
                    'field' => $fieldsetItem['field'],
                    'fieldset' => $fieldsetItem['fieldset'],
                    'sequence' => $fieldsetItem['sequence'],
                    # an empty config is stored as an object, an empty PHP array would become []
                    'fieldconfig' => json_encode($fieldsetItem['fieldconfig'] ?: new stdClass()),
                    'package' => $fieldsetItem['package'] ?: $fieldsetData['package'],
                    'version' => $fieldsetItem['version'] ?: $fieldsetData['version']
                ];

                $name = $name . $fieldsetItem['field'];

                SystemDeploymentCR::writeDBEntry($fieldsetItemTable, $fieldsetItem['id'], $dbData, $name, SystemDeploymentCR::ACTION_UPDATE);

            } else if (!$existingItemInPostData) {

                $name = $name . $existingItem['field'];
                SystemDeploymentCR::deleteDBEntry($fieldsetItemTable, $existingItem['id'], $name);
            }
        }

        // add all new items
        foreach ($fieldsetData['items'] as $fieldsetItem) {

            self::insertFieldsetItem($fieldsetItem, $fieldsetId, $fieldsetData, $fieldsetItemTable);
        }

        // clear the Cache
        SpiceCache::clear('spiceFieldSets');
    }

    /**
     * insert fieldset items
     * @param array $fieldsetItem
     * @param string $fieldsetId
     * @param array $fieldsetData
     * @param string $fieldsetItemTable
     * @throws Exception
     */
    private static function insertFieldsetItem(array $fieldsetItem, string $fieldsetId, array $fieldsetData, string $fieldsetItemTable)
    {
        $dbData = [
            'id' => $fieldsetItem['id'],
            'fieldset_id' => $fieldsetId,
            'field' => $fieldsetItem['field'],
            'fieldset' => $fieldsetItem['fieldset'],
            'sequence' => $fieldsetItem['sequence'],
            'fieldconfig' => json_encode($fieldsetItem['fieldconfig'] ?: new stdClass()),
            'package' => $fieldsetItem['package'] ?: $fieldsetData['package'],
            'version' => $fieldsetItem['version'] ?: $fieldsetData['version']
        ];

        $itemName = $fieldsetItem['field'];

        if (empty($fieldsetItem['field']) && !empty($fieldsetItem['fieldset'])) {
            $db = DBManagerFactory::getInstance();
            $itemName = $db->getOne("SELECT name FROM sysuifieldsets WHERE id='{$fieldsetItem['fieldset']}' UNION SELECT name FROM sysuicustomfieldsets WHERE id='{$fieldsetItem['fieldset']}' ");
        }

        $name = $fieldsetData['module'] . "/" . $fieldsetData['name'] . '/' . $itemName;

        SystemDeploymentCR::writeDBEntry($fieldsetItemTable, $fieldsetItem['id'], $dbData, $name, SystemDeploymentCR::ACTION_INSERT);
    }

    /**
     * insert fieldset
     * @param string $fieldsetId
     * @param array $fieldsetData
     * @return void
     * @throws Exception
     */
    private static function insertFieldset(string $fieldsetId, array $fieldsetData)
    {
        $fieldsetTable = "sysui" . ($fieldsetData['type'] == 'custom' ? 'custom' : '') . "fieldsets";

        $dbData = [
            'id' => $fieldsetId,
            'module' => $fieldsetData['module'],
            'name' => $fieldsetData['name'],
            'package' => $fieldsetData['package'],
            'version' => $fieldsetData['version'],
        ];

        $name = $fieldsetData['module'] . "/" . $fieldsetData['name'];

        SystemDeploymentCR::writeDBEntry($fieldsetTable, $fieldsetId, $dbData, $name, SystemDeploymentCR::ACTION_INSERT);
    }

    /**
     * delete fieldset and it's corresponding items
     * @param Request $req
     * @param Response $res
     * @param $args
     * @return Response
     * @throws Exception
     */
    static function deleteFieldset(Request $req, Response $res, $args): Response
    {
        $db = DBManagerFactory::getInstance();
        AdministrationAccess::checkAdministrator($req);

        $fieldsetItemsTable = strpos($args['tableName'], 'custom') ? 'sysuicustomfieldsetsitems' : 'sysuifieldsetsitems';
        $fieldsetItemsQuery = "SELECT id FROM {$fieldsetItemsTable} WHERE fieldset_id = '{$args['id']}' OR fieldset = '{$args['id']}'";
        $queryResult = $db->query($fieldsetItemsQuery);

        SystemDeploymentCR::deleteDBEntry($args['tableName'], $args['id'], $args['tableName']);

        while($row = $db->fetchByAssoc($queryResult)) {
            SystemDeploymentCR::deleteDBEntry($fieldsetItemsTable, $row['id'], $fieldsetItemsTable);
        }

        SpiceCache::clear('spiceFieldSets');

        return $res->withJson(true);
    }
}
