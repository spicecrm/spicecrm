<?php

namespace SpiceCRM\includes\SysCategoryTrees\api\controllers;

use Exception;
use Psr\Http\Message\RequestInterface as Request;
use SpiceCRM\includes\ErrorHandlers\DatabaseException;
use SpiceCRM\includes\SpiceCache\SpiceCache;
use SpiceCRM\includes\SpiceDictionary\database\DBManagerFactory;
use SpiceCRM\includes\SpiceSlim\SpiceResponse as Response;
use SpiceCRM\includes\SysCategoryTrees\SysCategoryTree;
use SpiceCRM\includes\TimeDate;

class SysCategoryTreesController
{

    /**
     * returns the maintained trees
     *
     * @param Request $req
     * @param Response $res
     * @param $args
     * @return Response
     */
    public function getTrees(Request $req, Response $res, $args): Response
    {
        $db = DBManagerFactory::getInstance();
        $return = [];
        $rows = $db->query('SELECT * FROM syscategorytrees');
        while ($row = $db->fetchByAssoc($rows)) {
            $return[] = $row;
        }
        return $res->withJson($return);
    }

    public function addTree(Request $req, Response $res, $args): Response
    {
        $db = DBManagerFactory::getInstance();
        $postbody = $req->getParsedBody();
        $db->insertQuery('syscategorytrees', ['id' => $args['id'], 'name' => $postbody['name'], 'add_params_component' => $postbody['add_params_component'], 'sysjsonschema_id' => $postbody['sysjsonschema_id']]);

        $result = ['id' => $args['id'], 'name' => $postbody['name']];
        return $res->withJson(['status' => 'success', 'result' => $result]);
    }

    /**
     * updates the name, the add params component and the json schema of the add params of an existing tree
     *
     * @param Request $req
     * @param Response $res
     * @param $args
     * @return Response
     * @throws Exception
     */
    public function updateTree(Request $req, Response $res, $args): Response
    {
        $db = DBManagerFactory::getInstance();
        $postbody = $req->getParsedBody();
        # an empty selection is written as an empty string, not as null - DBManager::prepareData() drops null
        # values from the statement, so a null would leave the previously selected component in place
        $addParamsComponent = !empty($postbody['add_params_component']) ? $postbody['add_params_component'] : '';
        $jsonSchemaId = !empty($postbody['sysjsonschema_id']) ? $postbody['sysjsonschema_id'] : '';
        $tree = ['name' => $postbody['name'], 'add_params_component' => $addParamsComponent, 'sysjsonschema_id' => $jsonSchemaId];
        $db->updateQuery('syscategorytrees', ['id' => $args['id']], $tree);

        return $res->withJson(['status' => 'success', 'result' => array_merge(['id' => $args['id']], $tree)]);
    }

    public function getTreeNodes(Request $req, Response $res, $args): Response
    {
        // trees maintained before the nodes had a sort order get one derived from their node keys
        $categoryTree = SysCategoryTree::getInstance();
        if ($categoryTree->hasUnsequencedNodes($args['id'])) {
            $categoryTree->sequenceTreeNodes($args['id']);
            SpiceCache::clear('categorytreenodes'.md5($args['id']));
        }

        // check if we have it cached
        $cached = SpiceCache::get('categorytreenodes'.md5($args['id']));
        if($cached) return $res->withJson($cached);

        $db = DBManagerFactory::getInstance();

        $params = $req->getQueryParams();

        $return = [];
        $where = "syscategorytree_id = '{$args['id']}'";
        if(!$params['all']){
            $dbNow = TimeDate::getInstance()->nowDb();
            $where .= " AND deleted = 0 AND node_status = 'a' AND valid_from <= '{$dbNow}' AND valid_to >= '{$dbNow}'";
        }
        $rows = $db->query("SELECT * FROM syscategorytreenodes WHERE $where ORDER BY node_sequence");
        while ($row = $db->fetchByAssoc($rows)) {
            $row['favorite'] = $row['favorite'] == 1 ? true : false;
            $row['selectable'] = $row['selectable'] == 1 ? true : false;
            $row['parent_id'] = $row['parent_id'] ?: '';
            $row['node_sequence'] = (int) $row['node_sequence'];

            // decode the json and send as object
            $row['add_params'] = json_decode(html_entity_decode($row['add_params'])) ?: null;

            $return[] = $row;
        }

        // set the cached values
        SpiceCache::set('categorytreenodes'.md5($args['id']), $return);

        return $res->withJson($return);
    }

    /**
     * writes the posted tree nodes, reporting the first one the database refuses back to the caller
     *
     * @param Request $req
     * @param Response $res
     * @param $args
     * @return Response
     * @throws DatabaseException when a node could not be written
     * @throws Exception
     */
    public function postTreeNodes(Request $req, Response $res, $args): Response
    {
        $db = DBManagerFactory::getInstance();
        $postbody = $req->getParsedBody();

        try {
            foreach ($postbody as $node){
                // convert the boolean fields
                $node['favorite'] = $node['favorite'] ? 1 : 0;
                $node['selectable'] = $node['selectable'] ? 1 : 0;

                // set teh dates to start day and end day
                $node['valid_from'] = substr($node['valid_from'], 0, 10) . ' 00:00:00' ;
                $node['valid_to'] = substr($node['valid_to'], 0, 10) . ' 23:59:59' ;

                $node['add_params'] = json_encode($node['add_params']);

                // run the query, a node the database refuses ends the request with the error it reported
                if (!$db->upsertQuery('syscategorytreenodes', ['id' => $node['id']], $node, true)) {
                    $nodeName = !empty($node['node_name']) ? $node['node_name'] : $node['id'];

                    throw (new DatabaseException("The tree node '{$nodeName}' could not be saved. " . $db->lastDbError()))
                        ->setLbl('MSG_ERROR_SAVING_RECORD');
                }
            }
        } finally {
            // clear the cached values, also when a node failed - the nodes written before it are in the table
            SpiceCache::clear('categorytreenodes'.md5($args['id']));
        }

        return $res->withJson(['status' => 'success']);
    }

    /**
     * set tree links
     *
     * @param Request $req
     * @param Response $res
     * @param $args
     * @return Response
     * @throws Exception
     */
    public function setTreeLinks(Request $req, Response $res, $args): Response
    {
        $db = DBManagerFactory::getInstance();
        $body = $req->getParsedBody();

        $delWhere = ['syscategorytree_id' => $args['id']];
        $db->deleteQuery('syscategorytreelinks', $delWhere);

        foreach ($body as $link) {
            $link['add_params_mapping'] = !empty($link['add_params_mapping']) ? json_encode($link['add_params_mapping']) : '';

            // run the query
            $db->upsertQuery('syscategorytreelinks', ['id' => $args['id']], $link, true);
        }


        return $res->withJson(['status' => 'success']);
    }

    public function getTreeLinks(Request $req, Response $res, $args): Response
    {

        $treeLinkArray = $this->getTreeLinksCategory($args['id']);
        return $res->withJson($treeLinkArray);
    }


    public function getTreeLinksCategory($id) {
        $db = DBManagerFactory::getInstance();

        $sql = $db->query("SELECT * FROM syscategorytreelinks WHERE syscategorytree_id = '{$id}'");
        $response = [];

        while ( $row = $db->fetchByAssoc($sql)) {
            $response[] = SysCategoryTree::decodeTreeLink($row);
        }

        return $response;

    }



}