<?php


namespace SpiceCRM\includes\SpiceNotifications\api\controllers;


use Slim\Psr7\Request;
use Slim\Psr7\Response;
use SpiceCRM\includes\authentication\AuthenticationController;
use SpiceCRM\includes\SpiceDictionary\database\DBManagerFactory;
use SpiceCRM\includes\SpiceNotifications\SpiceNotificationsLoader;

class SpiceNotificationsController
{
    /**
     * mark the notification as read in the database
     * for the current user
     * @param Request $req
     * @param Response $res
     * @param array $args
     * @return false
     * @throws \Exception
     */
    public function markAllAsRead(Request $req, Response $res, array $args)
    {
        $current_user = AuthenticationController::getInstance()->getCurrentUser();
        $db = DBManagerFactory::getInstance();
        $query = $db->query("UPDATE spicenotifications SET notification_read = 1 WHERE user_id = '{$current_user->id}' AND notification_read <> 1");
        return $res->withJson(['success' => !$query ? 0 : 1]);
    }
    /**
     * mark one of the current user's notifications as read in the database
     * @param Request $req
     * @param Response $res
     * @param array $args
     * @return Response
     * @throws \Exception
     */
    public function markAsRead(Request $req, Response $res, array $args): Response
    {
        $currentUser = AuthenticationController::getInstance()->getCurrentUser();
        $db = DBManagerFactory::getInstance();
        $query = $db->query("UPDATE spicenotifications SET notification_read = 1 WHERE id = {$db->quoted($args['id'])} AND user_id = {$db->quoted($currentUser->id)}");
        return $res->withJson(['success' => !$query ? 0 : 1]);
    }

    /**
     * save the notification
     * @param Request $req
     * @param Response $res
     * @param array $args
     * @return void
     * @throws \Exception
     */
    public function save(Request $req, Response $res, array $args)
    {
        $current_user = AuthenticationController::getInstance()->getCurrentUser();
        $db = DBManagerFactory::getInstance();
        $params = $req->getParsedBody();

        $db->query("INSERT INTO spicenotifications (id, bean_module, bean_id, created_by, user_id, notification_date, notification_type)
                VALUES ({$db->quoted($args['id'])}, {$db->quoted($params['beanModule'])}, {$db->quoted($params['beanId'])}, {$db->quoted($current_user->id)}, {$db->quoted($params['userId'])}, {$db->quoted($params['notificationDate'])}, {$db->quoted($params['notificationType'])})");
    }

    /**
     * Loads user notifications.
     *
     * @param Request $req
     * @param Response $res
     * @param array $args
     * @return Response
     * @throws \Exception
     */
    public function loadNotifications(Request $req, Response $res, array $args): Response {
        $queryParams = $req->getQueryParams();
        $offset = $queryParams['offset'] ?: 0;
        $limit  = $queryParams['limit'] ?: 50;

        $loader = new SpiceNotificationsLoader();

        return $res->withJson($loader->loadUserNotificationsAndCount($offset, $limit));
    }
}