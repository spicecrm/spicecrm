<?php
namespace SpiceCRM\modules\Dashboards\api\controllers;

use Psr\Http\Message\ServerRequestInterface as Request;
use SpiceCRM\includes\ErrorHandlers\Exception;
use SpiceCRM\includes\SpiceBeans\BeanFactory;
use SpiceCRM\includes\SpiceDictionary\database\DBManagerFactory;
use SpiceCRM\includes\SpiceSlim\SpiceResponse as Response;

class DashboardManagerController{

    /**
     * selects all global and custom dashlets
     *
     * @param Request $req
     * @param Response $res
     * @param array $args
     * @return Response
     * @throws \Exception
     */
    public function getGlobalAndCustomDashlet(Request $req, Response $res, array $args): Response {
        $db = DBManagerFactory::getInstance();
        $dashBoardDashlets = [];
        $dashletsQuery = "SELECT 'global' dashlettype, dlts.* FROM sysuidashboarddashlets dlts ";
        $dashlets = $db->query($dashletsQuery);
        while ($dashBoardDashlet = $db->fetchByAssoc($dashlets)) {
            $dashBoardDashlet['type'] = $dashBoardDashlet['dashlettype'];
            unset($dashBoardDashlet['dashlettype']);
            $dashBoardDashlets[] = $dashBoardDashlet;
        }

        $dashletsQuery = "SELECT 'custom' dashlettype, cdlts.* FROM sysuicustomdashboarddashlets cdlts";
        $dashlets = $db->query($dashletsQuery);
        while ($dashBoardDashlet = $db->fetchByAssoc($dashlets)) {
            $dashBoardDashlet['type'] = $dashBoardDashlet['dashlettype'];
            unset($dashBoardDashlet['dashlettype']);
            $dashBoardDashlets[] = $dashBoardDashlet;
        }

        return $res->withJson($dashBoardDashlets);
    }

    /**
     * replaces into the database
     *
     * @param Request $req
     * @param Response $res
     * @param array $args
     * @return Response
     * @throws \Exception
     */
    public function replaceDashlet(Request $req, Response $res, array $args): Response {
        $db = DBManagerFactory::getInstance();
        $columns = [];
        $values = [];
        $params = $req->getParsedBody();
        $table = $params['type'] == 'global' ? 'sysuidashboarddashlets' : 'sysuicustomdashboarddashlets';
        foreach ($params as $column => $value) {
            if ($column != 'type') {
                $columns[] = $db->quote($column);
                $values[] = "'" . $db->quote($value) . "'";
            }
        }
        $columns = implode(',',$columns);
        $values = implode(',',$values);

        $isAdded = $db->query("REPLACE INTO $table ($columns) VALUES ($values)");
        return $res->withJson($isAdded);
    }

    /**
     * deletes a dashlet depending on the id
     *
     * @param Request $req
     * @param Response $res
     * @param array $args
     * @return Response
     * @throws \Exception
     */
    public function deleteDashlet(Request $req, Response $res, array $args): Response {
        $db = DBManagerFactory::getInstance();
        $id = $db->quote($args['dashletId']);
        $isDeleted = $db->query("DELETE FROM sysuidashboarddashlets WHERE id = '$id'");
        $isDeletedCustom = $db->query("DELETE FROM sysuicustomdashboarddashlets WHERE id = '$id'");
        return $res->withJson($isDeleted && $isDeletedCustom);
    }

    /**
     * selects everything form dashboards
     *
     * @param Request $req
     * @param Response $res
     * @param array $args
     * @return Response
     * @throws \Exception
     */
    public function getAllDashboards(Request $req, Response $res, array $args): Response {
        $db = DBManagerFactory::getInstance();
        $dashBoards = [];
        $dashBoardsObj = $db->query("SELECT * FROM dashboards");
        while ($dashBoard = $db->fetchByAssoc($dashBoardsObj))
            $dashBoards[] = $dashBoard;
        return $res->withJson($dashBoards);
    }

    /**
     * Returns dashboard components
     *
     * @param Request $req
     * @param Response $res
     * @param array $args
     * @return Response
     */
    public function getDashboard(Request $req, Response $res, array $args): Response {
        $dashBoardBean = BeanFactory::getBean('Dashboards', $args['id']);
//        $dashBoardBean = $dashBoardBean->retrieve($args['id']);
        return $res->withJson($dashBoardBean->components);
    }

    /**
     * replaces all components of the dashboard with the posted ones
     *
     * @param Request $req
     * @param Response $res
     * @param array $args
     * @return Response
     * @throws Exception when an insert fails
     */
    public function addDashboardComponents(Request $req, Response $res, array $args): Response {
        $db = DBManagerFactory::getInstance();
        $postbodyitems = $req->getParsedBody();
        $dashboardId = $db->quoted($args['dashboardId']);

        $status = true;
        # todo: check if this is right to delete and reinsert all records .. might be nicer to check what exists and update ...
        $db->query("DELETE FROM dashboardcomponents WHERE dashboard_id = $dashboardId");
        foreach ($postbodyitems as $postbodyitem) {
            $refreshInterval = is_numeric($postbodyitem['refresh_interval'] ?? null) ? (int) $postbodyitem['refresh_interval'] : 'NULL';
            $values = [
                $db->quoted($postbodyitem['id']),
                $dashboardId,
                $db->quoted($postbodyitem['name']),
                $db->quoted($postbodyitem['component']),
                $db->quoted(json_encode($postbodyitem['componentconfig'])),
                $db->quoted(json_encode($postbodyitem['position'])),
                $db->quoted($postbodyitem['dashlet_id']),
                $refreshInterval,
            ];
            $sql = "INSERT INTO dashboardcomponents (id, dashboard_id, name, component, componentconfig, position, dashlet_id, refresh_interval) VALUES (" . implode(', ', $values) . ")";
            if (!$db->query($sql)) {
                throw (new Exception($db->last_error))->setFatal(true);
            }
        }
        return $res->withJson(['status' => $status]);
    }
}