<?php

namespace SpiceCRM\includes\SpiceUI\api\controllers;

use Psr\Http\Message\ServerRequestInterface as Request;
use SpiceCRM\includes\ErrorHandlers\Exception;
use SpiceCRM\includes\SpiceCache\SpiceCache;
use SpiceCRM\includes\SpiceDictionary\database\DBManagerFactory;
use SpiceCRM\includes\SpiceSlim\SpiceResponse as Response;
use SpiceCRM\includes\SpiceUI\SpiceUIConfLoader;
use stdClass;

class SpiceUILoadtasksController
{
    /**
     * @throws \Exception
     */
    public function getLoadTasks(Request $req, Response $res, array $args): Response {
        // check if cached
        $cached = SpiceCache::get('spiceUILoadTasks');
        if($cached) return $res->withJson($cached);

        $confLoader = new SpiceUIConfLoader();
        $sysuiloadtasksColumns = implode(', ', $confLoader->getTableColumns('sysuiloadtasks'));

        $db = DBManagerFactory::getInstance();
        $tasksArray = [];
        $routes = $db->query("SELECT {$sysuiloadtasksColumns} FROM sysuiloadtasks UNION SELECT {$sysuiloadtasksColumns} FROM sysuicustomloadtasks");
        while ($route = $db->fetchByAssoc($routes)) {

            $tasksArray[] = $route;

        }

        // set the Cache
        SpiceCache::set('spiceUILoadTasks', $tasksArray);

        return $res->withJson($tasksArray);
    }

    /**
     * execute all items of the given load task and return their class method results keyed by item name
     * @param Request $req
     * @param Response $res
     * @param array $args
     * @return Response
     * @throws \Exception
     */
    public function executeLoadTask(Request $req, Response $res, array $args): Response {
        $db = DBManagerFactory::getInstance();
        $responseArray = [];
        $loadTaskId = $db->quoted($args['loadtaskid']);
        $taskitems = $db->query("SELECT * FROM sysuiloadtaskitems WHERE sysuiloadtasks_id = {$loadTaskId} UNION SELECT * FROM sysuicustomloadtaskitems WHERE sysuiloadtasks_id = {$loadTaskId}");
        while ($taskitem = $db->fetchByAssoc($taskitems)) {
            // check if static call or not
            try {
                if (strpos($taskitem['method'], '::') > 0) {
                    $responseArray[$taskitem['name']] = $taskitem['method']();
                } elseif (strpos($taskitem['method'], '->') > 0) {
                    $funcArray = explode('->', $taskitem['method']);
                    if (!class_exists($funcArray[0])) {
                        throw new Exception("Class {$funcArray[0]} not found.");
                    }
                    $obj = new $funcArray[0]();
                    $responseArray[$taskitem['name']] = $obj->{$funcArray[1]}();
                } else {
                    throw new Exception('Load task method malformed.');
                }
            } catch (Exception $e) {
                if (!isset($responseArray[$taskitem['name']])) {
                    $responseArray[$taskitem['name']] = $e->getMessage();
                }
            } catch (\Exception $e) {
                $responseArray[$taskitem['name']] = new stdClass();
            }
        }
        return $res->withJson($responseArray);
    }

    /**
     * execute load task item by name and return the class method result
     * @param Request $req
     * @param Response $res
     * @param array $args
     * @return Response
     * @throws \Exception
     */
    public function executeLoadTaskItemByName(Request $req, Response $res, array $args): Response {
        $db = DBManagerFactory::getInstance();
        $responseArray = [];
        $name = $db->quoted($args['name']);
        $taskitems = $db->query("SELECT * FROM sysuiloadtaskitems WHERE name = {$name} UNION SELECT * FROM sysuicustomloadtaskitems WHERE name = {$name}");
        while ($taskitem = $db->fetchByAssoc($taskitems)) {
            // check if static call or not
            try {
                if (strpos($taskitem['method'], '::') > 0) {
                    $responseArray[$taskitem['name']] = $taskitem['method']();
                } elseif (strpos($taskitem['method'], '->') > 0) {
                    $funcArray = explode('->', $taskitem['method']);
                    if (!class_exists($funcArray[0])) {
                        throw new Exception("Class {$funcArray[0]} not found.");
                    }
                    $obj = new $funcArray[0]();
                    $responseArray[$taskitem['name']] = $obj->{$funcArray[1]}();
                } else {
                    throw new Exception('Load task method malformed.');
                }
            } catch (Exception $e) {
                if (!isset($responseArray[$taskitem['name']])) {
                    $responseArray[$taskitem['name']] = $e->getMessage();
                }
            } catch (\Exception $e) {
                $responseArray[$taskitem['name']] = new stdClass();
            }
        }
        return $res->withJson($responseArray);
    }
}
