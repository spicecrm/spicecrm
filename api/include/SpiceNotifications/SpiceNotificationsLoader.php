<?php
namespace SpiceCRM\includes\SpiceNotifications;

use SpiceCRM\includes\authentication\AuthenticationController;
use SpiceCRM\includes\SpiceBeans\BeanFactory;
use SpiceCRM\includes\SpiceBeans\SpiceBean;
use SpiceCRM\includes\SpiceDictionary\database\DBManagerFactory;
use SpiceCRM\includes\SpiceSocket\SpiceSocket;
use SpiceCRM\includes\SpiceSubscriptions\SpiceSubscriptionsLoader;

class SpiceNotificationsLoader
{
    private $fieldNamesExcludedFromChange = [
        'assigned_user_id', 'deleted',
    ];

    /**
     * Returns the notifications for the current user and the number of all notifications for that user.
     *
     * @param int $offset
     * @param int $limit
     * @return array
     * @throws \Exception
     */
    public function loadUserNotificationsAndCount(int $offset = 0, int $limit = 50): array {
        return [
            'count'   => $this->getUserNotificationCount(),
            'records' => $this->loadUserNotifications($offset, $limit),
        ];
    }

    /**
     * load the user notification from the database
     *
     * @param int $offset
     * @param int $limit
     * @return array
     * @throws \Exception
     */
    public function loadUserNotifications(int $offset, int $limit): array {
        $current_user = AuthenticationController::getInstance()->getCurrentUser();
        $db = DBManagerFactory::getInstance();
        $notifications = [];
        $query = $db->limitQuery("SELECT * FROM spicenotifications WHERE deleted <> 1 AND user_id = '{$current_user->id}'
                            ORDER BY notification_date desc", $offset, $limit);

        while ($notification = $db->fetchByAssoc($query)) {
            if (empty($notification['bean_id']) || empty($notification['bean_module'])) {
                continue;
            }

            $bean = BeanFactory::getBean($notification['bean_module'], $notification['bean_id']);
            if ($bean) {
                $notification['bean_name'] = $bean->get_summary_text();
            }

            if (!empty($notification['created_by'])) {
                $createdByUser = BeanFactory::getBean('Users', $notification['created_by']);
                if ($createdByUser) {
                    $notification['created_by_name'] = $createdByUser->get_summary_text();
                }
            }

            $notifications[] = $notification;
        }
        return $notifications;
    }

    /**
     * Returns the number of all notifications for a user.
     *
     * @return int
     * @throws \Exception
     */
    public function getUserNotificationCount(): int {
        $current_user = AuthenticationController::getInstance()->getCurrentUser();
        $db = DBManagerFactory::getInstance();

        $query = $db->query("SELECT COUNT(*) AS cnt FROM spicenotifications WHERE deleted <> 1 AND user_id = '{$current_user->id}'");
        $notificationCount = $db->fetchRow($query)['cnt'];

        return is_null($notificationCount) ? 0 : $notificationCount;
    }

    /**
     * Creates a change type notification.
     * It adds the names of the changed fields into additional_infos.
     *
     * @param SpiceBean $bean
     * @param bool $checkNotify
     * @throws \Exception
     */
    public function createChangeNotifications(SpiceBean $bean, bool $checkNotify): void {
        if (empty($bean->auditDataChanges)) {
            return;
        }

        $subscriptionLoader = new SpiceSubscriptionsLoader();

        if ($subscriptionLoader->hasSubscription($bean->id)) {
            $changedFields = array_values(array_filter($bean->auditDataChanges, fn($change) => !in_array($change['field_name'], $this->fieldNamesExcludedFromChange)));
            $changes = array_column($changedFields, 'field_name');

            foreach ($subscriptionLoader->loadSubscriptionsForBean($bean->id) as $subscription) {
                $notification = new SpiceNotifications($bean, SpiceNotifications::TYPE_CHANGE, $subscription['user_id']);
                $notification->additional_infos = json_encode(['fieldsNames' => $changes]);
                $notification->setChangedFields($changedFields);
                $notification->saveNotification();
            }
        }
    }

    /**
     * Creates an assignment type notification.
     *
     * @param SpiceBean $bean
     * @param bool $checkNotify
     * @throws \Exception
     */
    public function createAssignNotification(SpiceBean $bean, bool $checkNotify): void {
        if ($bean->sendsOwnAssignNotification()) return;

        $currentUser = AuthenticationController::getInstance()->getCurrentUser();
        // notification will be sent if the assigned user has been changed AND the new assigned user is not the current user
        if ($checkNotify && $bean->assigned_user_id != $bean->fetched_row['assigned_user_id']
            && $bean->assigned_user_id != $currentUser->id) {
            $notification = new SpiceNotifications($bean, SpiceNotifications::TYPE_ASSIGNMENT);
            $notification->saveNotification();
        }
    }

    /**
     * Deletes notifications and tells every affected user over the socket which of their notifications are gone, so the frontend removes them.
     *
     * @param string[] $notificationIds
     * @return void
     * @throws \Exception
     */
    public function deleteNotifications(array $notificationIds): void {
        if (empty($notificationIds)) return;

        $db = DBManagerFactory::getInstance();
        $idList = "'" . implode("','", array_map(fn($id) => $db->quote($id), $notificationIds)) . "'";

        $idsByUser = [];
        $query = $db->query("SELECT id, user_id FROM spicenotifications WHERE deleted <> 1 AND id IN ({$idList})");
        while ($row = $db->fetchByAssoc($query)) {
            $idsByUser[$row['user_id']][] = $row['id'];
        }
        if (empty($idsByUser)) return;

        $db->query("UPDATE spicenotifications SET deleted = 1 WHERE id IN ({$idList})");

        foreach ($idsByUser as $userId => $userNotificationIds) {
            # php turns a numeric user id like '1' used as array key into an int, the socket room has to stay a string
            SpiceSocket::getInstance()->emit('notifications', 'deleted', (string) $userId, ['ids' => $userNotificationIds]);
        }
    }

    /**
     * Deletes the notifications about a workflow task: the workflow notifications naming it and the assignment notifications on the task itself.
     *
     * @param string $workflowTaskId
     * @param string|null $keptUserId the user whose notifications stay, null deletes the notifications of every user
     * @return void
     * @throws \Exception
     */
    public function deleteWorkflowTaskNotifications(string $workflowTaskId, ?string $keptUserId = null): void {
        $db = DBManagerFactory::getInstance();
        $taskId = $db->quote($workflowTaskId);
        $taskInfo = '"' . SpiceNotifications::WORKFLOW_TASK_ID_INFO . '":"' . $taskId . '"';

        $sql = "SELECT id FROM spicenotifications WHERE deleted <> 1"
            . " AND ((notification_type = '" . SpiceNotifications::TYPE_WORKFLOW . "' AND additional_infos LIKE '%{$taskInfo}%')"
            . " OR (notification_type = '" . SpiceNotifications::TYPE_ASSIGNMENT . "' AND bean_id = '{$taskId}'))";
        if (!empty($keptUserId)) $sql .= " AND user_id <> '{$db->quote($keptUserId)}'";

        $notificationIds = [];
        $query = $db->query($sql);
        while ($row = $db->fetchByAssoc($query)) {
            $notificationIds[] = $row['id'];
        }

        $this->deleteNotifications($notificationIds);
    }

    /**
     * Creates a delete type notification.
     *
     * @param SpiceBean $bean
     * @throws \Exception
     */
    public function createDeleteNotification(SpiceBean $bean): void {
        $notification = new SpiceNotifications($bean, SpiceNotifications::TYPE_DELETE);
        $notification->saveNotification();

        // delete the subscription on the deleted bean
        if($bean->id) {
            $subscriptionLoader = new SpiceSubscriptionsLoader();
            $subscriptionLoader->deleteSubscription($bean->_module, $bean->id);
        }
    }
}
