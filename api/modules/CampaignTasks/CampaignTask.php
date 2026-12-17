<?php
/***** SPICE-HEADER-SPACEHOLDER *****/

namespace SpiceCRM\modules\CampaignTasks;

use SpiceCRM\extensions\modules\TextMessages\TextMessage;
use SpiceCRM\extensions\modules\TextMessageTemplates\TextMessageTemplate;
use SpiceCRM\includes\authentication\AuthenticationController;
use SpiceCRM\includes\ErrorHandlers\Exception;
use SpiceCRM\includes\ErrorHandlers\MessageInterceptedException;
use SpiceCRM\includes\SpiceAttachments\SpiceAttachments;
use SpiceCRM\includes\SpiceBeans\api\handlers\SpiceBeanHandler;
use SpiceCRM\includes\SpiceBeans\BeanFactory;
use SpiceCRM\includes\SpiceBeans\SpiceBean;
use SpiceCRM\includes\SpiceDictionary\database\DBManagerFactory;
use SpiceCRM\includes\SpiceFTSManager\SpiceFTSHandler;
use SpiceCRM\includes\SugarObjects\SpiceConfig;
use SpiceCRM\includes\SugarObjects\templates\person\Person;
use SpiceCRM\includes\SysModuleFilters\SysModuleFilters;
use SpiceCRM\includes\TimeDate;
use SpiceCRM\includes\utils\SpiceUtils;
use SpiceCRM\modules\EmailAddresses\EmailAddress;
use SpiceCRM\modules\Emails\Email;
use SpiceCRM\modules\EmailTemplates\EmailTemplate;
use SpiceCRM\modules\Mailboxes\Mailbox;
use SpiceCRM\modules\OutputTemplates\OutputTemplate;
use SpiceCRM\modules\Users\User;

class CampaignTask extends SpiceBean
{

    public function get_summary_text()
    {
        return $this->name;
    }

    public function bean_implements($interface)
    {
        switch ($interface) {
            case 'ACL':
                return true;
        }
        return false;
    }

    /**
     * return exclusion list id
     * @param string $campaignTaskId
     * @param string $type
     * @return array
     * @throws Exception
     */
    public static function getListIdsByType(string $campaignTaskId, string $type): array
    {
        $db = DBManagerFactory::getInstance();
        return array_column(
            $db->fetchAll("SELECT pl.id FROM prospect_lists pl INNER JOIN prospect_list_campaigntasks plc ON plc.prospect_list_id = pl.id WHERE plc.campaigntask_id = '$campaignTaskId' and pl.list_type = '$type' and pl.deleted != 1  and plc.deleted != 1 ") ?: [],
            'id'
        );
    }

    public function getCampaignSuppressionList()
    {
        $campaign = BeanFactory::getBean('Campaigns', $this->campaign_id);
        return $campaign->prospectlist_id;
    }

    /**
     * get all targets count
     * @return int
     * @throws Exception
     */
    public function getAllTargetsCount(): int
    {
        return (int) $this->getTargetCount() + $this->getTargetsFilterEntries(true);
    }
    /**
     * merge targets arrays to remove duplicates by key (bean.id)
     * @return array|int
     * @throws Exception
     */
    public function getAllTargetsEntries()
    {
        return array_merge(
            $this->getTargetsEntries(),
            $this->getTargetsFilterEntries()
        );
    }

    /**
     * remove entries from campaign log for passed status
     * created entries in campaign log with passed status
     * set campaign task to activated
     * @param string $status
     * @return array
     * @throws Exception
     */
    public function activate(string $status = 'targeted', $additionalParams = []): array
    {
        $this->preActivateCheck();

        $delQuery = "DELETE FROM campaign_log WHERE campaign_id='$this->campaign_id' AND campaigntask_id='$this->id' AND activity_type='$status'";
        $this->db->query($delQuery);


        $guidSQL = $this->db->getGuidSQL();
        $currentDate = $this->db->now();

        // handle additional params
        $addQueryCols = '';
        $addQueryValues = '';
        if(!empty($additionalParams)){
            $addQueryCols = ", ".implode(", ", array_keys($additionalParams));
            $addQueryValues = ", "."'".implode("', '", array_values($additionalParams))."'";
        }

        $emailAddresses = [];
        $prospectLists = [];

        $chunks = array_chunk($this->getAllTargetsEntries(), 500);

        foreach ($chunks as $chunkTargets) {

            $query = "INSERT INTO campaign_log (id,activity_date, planned_activity_date, campaign_id, campaigntask_id, target_tracker_key,list_id, target_id, target_type, email_addr_bean_rel_id, activity_type, deleted, date_modified, assigned_user_id $addQueryCols) VALUES ";

            foreach ($chunkTargets as $target) {

                $targetStatus = $this->handleTargetDuplicateEmailAddressStatus($target, $status, $emailAddresses, $prospectLists);
                $plannedDate = !$this->planned_activity_date ? 'NULL' : "'$this->planned_activity_date'";
                $query .= "($guidSQL, $currentDate, $plannedDate, '$this->campaign_id', '$this->id', $guidSQL, '{$target['prospect_list_id']}', '{$target['related_id']}', '{$target['related_type']}','{$target['email_addr_bean_rel_id']}', '$targetStatus', 0, $currentDate, '$this->assigned_user_id' $addQueryValues),";
            }

            # remove the last comma from the query
            $query = substr($query, 0, -1);

            $this->db->query($query, true);
        }

        $this->activated = true;
        if ($this->campaigntask_type === 'Email') {
            $this->status = $status;
        } else {
            $this->status = 'Active';
        }

        $this->save();

        return ['success' => true, 'id' => $this->id];
    }

    /**
     * handle target duplicate email address status
     * @param array $target
     * @param string $targetStatus
     * @param array $emailAddresses
     * @param array $prospectLists
     * @return string duplicate | $targetStatus
     */
    private function handleTargetDuplicateEmailAddressStatus(array $target, string $targetStatus, array &$emailAddresses, array &$prospectLists): string
    {
        # collect the email addresses to set the duplicate status on the log entry if the only_unique_email_addresses flag is set
        if ($this->only_unique_email_addresses == 1) {

            if (!$prospectLists[$target['prospect_list_id']]) {
                $prospectLists[$target['prospect_list_id']] = BeanFactory::getBean('ProspectLists', $target['prospect_list_id']);
            }

            $where = $prospectLists[$target['prospect_list_id']]->allow_multiple_emails_per_target && !empty($target['email_addr_bean_rel_id']) ? "id = '{$target['email_addr_bean_rel_id']}'" : "primary_address = 1 AND deleted = 0 AND bean_id = '{$target['related_id']}'";
            $emailAddress = (string) $this->db->getOne("SELECT email_address_id FROM email_addr_bean_rel WHERE $where");

            if ($emailAddress && $emailAddresses[$emailAddress]) {
                $targetStatus = 'duplicate';
            } else if ($emailAddress) {
                $emailAddresses[$emailAddress] = 1;
            }
        }

        return $targetStatus;
    }

    /**
     * pre activate check for all types
     * @return void
     * @throws Exception
     */
    public function preActivateCheck()
    {
        switch ($this->campaigntask_type) {
            case 'Email':
                if (empty($this->mailbox_id)) throw (new Exception('Mailbox required'))->setLbl('MSG_MAILBOX_REQUIRED');
                if (empty($this->email_subject)) throw (new Exception('Email subject required'))->setLbl('MSG_EMAIL_TEMPLATE_SUBJECT_REQUIRED');
                if (empty($this->email_body)) throw (new Exception('Email body required'))->setLbl('MSG_EMAIL_TEMPLATE_BODY_REQUIRED');
                break;
            case 'EventWithCampaign':

                if ($this->getEventTargetsCount() == 0) {
                    throw (new Exception("No processable event targets "))->setLbl('MSG_NO_PROCESSABLE_TARGETS');
                }
                return;
            case 'Event':
            case 'NewsLetter':
            case 'Telesales':
            case 'Mail':
            case 'mailmerge':
            case 'Feedback':
            case 'Print':
            case 'Web':
            case 'Radio':
            case 'Television':
                break;
        }

        if ($this->getAllTargetsCount() == 0) {
            throw (new Exception('No processable targets'))->setLbl('MSG_NO_PROCESSABLE_TARGETS');
        }
    }

    /**
     * get event targets query
     * @param bool $countOnly
     * @param string|null $status
     * @return string
     */
    public function getEventTargetsQuery(bool $countOnly = false, ?string $status = ''): string
    {
        $filter = '';
        $sysModuleFilters = new SysModuleFilters();

        if(!empty($this->module_filter)){
            $filter = $sysModuleFilters->generateWhereClauseForFilterId($this->module_filter);
            $filter = !empty($filter) ? "AND $filter" : "";
        }

        $campaign = BeanFactory::getBean('Campaigns', $this->campaign_id, ['relationships' => false]);

        if (!$countOnly) {
            $current_date = TimeDate::getInstance()->nowDb();
            $guidSQL = $this->db->getGuidSQL();
            $target_tracker_key = $this->db->getGuidSQL();
            $query = "SELECT $guidSQL, '$current_date', '$campaign->id', '$this->id', $target_tracker_key, eventregistrations.parent_id, eventregistrations.parent_type,'$status',0, '$current_date', '{$this->assigned_user_id}', eventregistrations.id, 'EventRegistrations'";
        } else {
            $query = "SELECT COUNT(*)";
        }

        $query .= " FROM events INNER JOIN eventregistrations ON eventregistrations.event_id = events.id ";
        return $query . " WHERE events.id = '$campaign->event_id' AND events.deleted != 1 AND eventregistrations.deleted != 1 $filter ";

    }

    /**
     * get event targets count
     * @return int
     */
    public function getEventTargetsCount(): int
    {
        return (int) $this->db->getOne(
            $this->getEventTargetsQuery(true)
        );
    }

    public function activateFromEvent($status)
    {
        $this->preActivateCheck();

        $sysModuleFilters = new SysModuleFilters();

        // delete old campaignLog
        $campaignLog = BeanFactory::getBean('CampaignLog');
        $deleteWhere = ['campaign_id' => $this->campaign_id, 'campaigntask_id' => $this->id, 'activity_type' => $status];
        $campaignLog->db->deleteQuery($campaignLog->_tablename, $deleteWhere);

        $campaign = BeanFactory::getBean('Campaigns', $this->campaign_id, ['relationships' => false]);

        $filter = '';
        if(!empty($this->module_filter)){
            $filter = $sysModuleFilters->generateWhereClauseForFilterId($this->module_filter);
            $filter = !empty($filter) ? "AND $filter" : "";
        }

        # create campaign log entries
        $insert_query = "INSERT INTO campaign_log (id,activity_date, campaign_id, campaigntask_id, target_tracker_key, target_id, target_type, activity_type, deleted, date_modified, assigned_user_id, source_id, source_type) ";
        $insert_query .= $this->getEventTargetsQuery(false, $status);

        if($success = $this->db->query($insert_query)){
            // set to activated
            $this->activated = true;
            $this->status = 'Active';
            $this->save();

            // set eventregistrationstatus if any value set
            if(!empty($this->eventregistration_status)){
                $eventReg = BeanFactory::getBean('EventRegistrations');
                $where = "event_id = '$campaign->event_id' ".$filter;
                $registrations = $eventReg->get_full_list('', $where);
                foreach($registrations as $registration){
                    $registration->registration_status = $this->eventregistration_status;
                    $registration->save(); // update and index
                }
            }
        }

        return $success;
    }

    /**
     * fetch targets modules
     * @param array $prospectLists
     * @return array
     */
    public function fetchTargetsModules(array $prospectLists): array
    {
        $listsString = implode(',', array_map(function ($e) {return "'$e'";}, $prospectLists));
        $query = $this->db->query("SELECT DISTINCT plp.related_type FROM prospect_lists_prospects plp WHERE plp.prospect_list_id IN ($listsString) AND deleted != 1");

        $modules = [];

        while($module = $this->db->fetchByAssoc($query)) {
            $modules[] = $module['related_type'];
        }

        return $modules;
    }

    /**
     * get campaign target lists
     * @return array
     */
    public function getCampaignTargetLists(): array
    {
        $query = $this->db->query("
            SELECT pl.id, pl.name, pl.list_type, pl.is_generated_by_system FROM prospect_list_campaigntasks plc INNER JOIN prospect_lists pl ON pl.id = plc.prospect_list_id 
            WHERE pl.list_type != 'test' AND campaigntask_id = '$this->id' AND plc.deleted != 1 AND pl.deleted != 1 ORDER BY pl.name"
        );

        $lists = [];

        while($list = $this->db->fetchByAssoc($query)) {
            $lists[] = $list;
        }
        return $lists;
    }

    /**
     * generate targets fts search body for
     * @param string $modules
     * @param string $limit
     * @param string $offset
     * @param array $targetsIds
     * @param string|null $searchTerm
     * @param object|null $sort
     * @return array
     */
    public function generateTargetsSearchBody(string $modules, string $limit, string $offset, array $targetsIds, ?string $searchTerm, ?object $sort): array
    {
        $addFilter = [
            'bool' => [
                'must' => [
                    [
                        'terms' => [
                            "id" => array_keys($targetsIds)
                        ]
                    ],
                ],
            ]
        ];

        return [
            'modules' => $modules,
            'addFilter' => $addFilter,
            'searchterm' => $searchTerm,
            'records' => $limit,
            'start' => $offset,
            'useGlobalFilter' => false,
            'sort' => !$sort || !$sort->sortfield ? [] : ['sortfield' => $sort->sortfield, 'sortdirection' => $sort->sortdirection]
        ];
    }

    /**
     * get targets ids for the provided list ids
     * @param array $listIds
     * @param string|null $status
     * @return array
     */
    public function getListsTargets(array $listIds, ?string $status): array
    {
        $listIdsString = implode(',', array_map(fn($listId) => $this->db->quoted($listId), $listIds));

        $this->db->relaxGroupByMode();

        $query = $this->db->query("
            SELECT related_id, GROUP_CONCAT(prospect_list_id) AS listsIds, st.status, st.date_modified AS status_date_changed FROM prospect_lists_prospects plp
            LEFT JOIN campaigntask_targets_status st on plp.related_id = st.prospect_id and st.campaigntask_id = {$this->db->quoted($this->id)}
            WHERE prospect_list_id IN ($listIdsString) AND deleted != 1 GROUP BY related_id"
        );

        $targets = [];
        while($target = $this->db->fetchByAssoc($query)) {
            if (!$this->statusMatch($status, $target['status'])) continue;
            $targets[$target['related_id']] = $target;
        }

        return $targets;
    }

    /**
     * get campaign targets
     * @param string $modules
     * @param int $limit
     * @param int $offset
     * @param string|null $status
     * @param array|null $prospectListIds
     * @param string|null $searchTerm
     * @param object|null $sort
     * @return array
     */
    public function getTargets(string $modules, int $limit, int $offset, ?string $status, ?array $prospectListIds, ?string $searchTerm, ?object $sort): array
    {
        $response = [
            'prospectlists' => $this->getCampaignTargetLists(),
            'prospects' => [],
            'count' => 0
        ];

        $prospectListIds = $prospectListIds ?: array_column($response['prospectlists'], 'id');
        $listsTargets = $this->getListsTargets($prospectListIds, $status);

        $postBody = $this->generateTargetsSearchBody($modules, $limit, $offset, $listsTargets, $searchTerm, $sort);

        $searchRes = SpiceFTSHandler::getInstance()->search($postBody);

        $beanHandler = new SpiceBeanHandler();

        foreach ($searchRes as $module => $moduleRes) {

            # sum total count from each module
            $response['count'] += $moduleRes['total']['value'];

            foreach ($moduleRes['hits'] as $target) {

                $target['listsIds'] = $listsTargets[$target['_id']]['listsIds'];
                $target['status'] = $listsTargets[$target['_id']]['status'];
                $target['status_date_changed'] = $listsTargets[$target['_id']]['status_date_changed'];

                $response['prospects'][] = $this->generateTargetArray($target, $module, $beanHandler);
            }
        }

        return $response;
    }

    /**
     * check if the given status matches the target status
     * @param string|null $status
     * @param array|false $targetStatus
     * @return bool
     */
    public function statusMatch(?string $status, $targetStatus): bool
    {
        return empty($status) || ($status == 'unchecked' && !$targetStatus) || $status == $targetStatus;
    }

    /**
     * generate target array from the db entry
     * @param array $target
     * @param string $module
     * @param SpiceBeanHandler $beanHandler
     * @return array
     */
    public function generateTargetArray(array $target, string $module, SpiceBeanHandler $beanHandler): array
    {
        $bean = BeanFactory::getBean($module, $target['_id']);

        return [
            'id' => $target['_id'],
            'module' => $module,
            'prospectlists' => explode(',', $target['listsIds']),
            'data' => $beanHandler->mapBeanToArray($module, $bean, false),
            'status' => $target['status'],
            'status_date_changed' => $target['status_date_changed'],
        ];
    }

    /**
     * send test emails
     * @return int[]
     * @throws Exception
     * @throws MessageInterceptedException
     */
    public function sendTestEmails()
    {
        # set the current user to the one assigned to the task. fallback set the admin user
        $current_user = AuthenticationController::getInstance()->getCurrentUser();
        $user = BeanFactory::getBean('Users', $this->assigned_user_id ?: '1');
        AuthenticationController::getInstance()->setCurrentUser($user);

        [$sentCount, $testCount] = 0;

        $res = $this->db->query("SELECT plp.related_id, plp.related_type, plp.email_addr_bean_rel_id, pl.id FROM prospect_list_campaigntasks plc INNER JOIN prospect_lists pl ON pl.list_type = 'test' AND plc.campaigntask_id = '{$this->id}' AND plc.prospect_list_id = pl.id INNER JOIN prospect_lists_prospects plp ON plp.prospect_list_id = pl.id WHERE plc.deleted = 0 AND pl.deleted = 0 AND plp.deleted = 0");

        while ($row = $this->db->fetchByAssoc($res)) {

            $bean = BeanFactory::getBean($row['related_type'], $row['related_id']);
            $emailAddress = BeanFactory::getBean('EmailAddresses')->getEmailAddressForBean($bean, $row['email_addr_bean_rel_id']);
            if (!$bean || !$emailAddress) continue;

            $email = $this->sendEmail($bean, $emailAddress->email_address, true, true);
            $testCount++;
            if ($email->status === 'sent' or $email->status === 'intercepted') $sentCount++;
        }

        # reset the current user for the system after parsing
        AuthenticationController::getInstance()->setCurrentUser($current_user);

        if ($testCount == 0) throw (new Exception("No test targets found"))->setLbl('LBL_NO_TEST_TARGETS');
        if ($sentCount == 0) throw (new Exception("Could not send any test email"))->setLbl('MSG_NO_TEST_EMAILS_SENT');

        return ['sent' => $sentCount, 'total' => $testCount];
    }

    /**
     * send queued emails for email campaign tasks there the log entry is set to queued
     * @return bool
     * @throws MessageInterceptedException
     */
    public function sendQueuedEmails($campaignTaskType='Email'){
        // set the admin user
        /** @var User $admin */
        $admin = BeanFactory::getBean('Users', '1');
        AuthenticationController::getInstance()->setCurrentUser($admin);
        $current_user = AuthenticationController::getInstance()->getCurrentUser();

        $queuedCampaignTasks = $this->db->fetchAll("SELECT DISTINCT campaigntask_id FROM campaign_log cl WHERE cl.deleted = 0 AND activity_type = 'queued'");

        foreach ($queuedCampaignTasks as $queuedCampaignTasksId) {
            /** @var CampaignTask $campaignTask */
            $campaignTask = BeanFactory::getBean('CampaignTasks', $queuedCampaignTasksId['campaigntask_id']);
            if (!$campaignTask) continue;

            if ($current_user->id != $campaignTask->assigned_user_id) {
                /** @var User $user */
                $user = BeanFactory::getBean('Users', $campaignTask->assigned_user_id ?: '1');
                AuthenticationController::getInstance()->setCurrentUser($user);
                $current_user = AuthenticationController::getInstance()->getCurrentUser();
            }

            $limit = SpiceConfig::getInstance()->get('campaign.emails_limit') ?: 500;
            $now = gmDate('Y-m-d H:i:s');
            $schedulerTime = date("Y-m-d H:i:s", strtotime($now . '+ 24 hours'));
            /** @var Mailbox $mailbox */
            $mailbox = BeanFactory::getBean('Mailboxes', $campaignTask->mailbox_id);
            $mailbox->initTransportHandler();
            $where = $mailbox->transport_handler->canSendScheduled ? " AND (campaigntasks.planned_activity_date IS NULL OR campaigntasks.planned_activity_date <= '$schedulerTime')" : " AND (campaigntasks.planned_activity_date IS NULL OR campaigntasks.planned_activity_date <= '$now')";

            // get the queued emails
            $queuedEmails = $this->db->limitQuery("SELECT campaign_log.id, target_type, target_id, campaigntask_id, list_id, email_addr_bean_rel_id FROM campaign_log, campaigntasks  WHERE campaign_log.deleted = 0 AND campaign_log.campaigntask_id = campaigntasks.id AND campaigntasks.campaigntask_type = '$campaignTaskType' AND activity_type = 'queued' AND campaigntask_id <> '' and campaigntask_id = '$campaignTask->id' $where ORDER by activity_date DESC", 0, $limit);
            while ($queuedEmail = $this->db->fetchByAssoc($queuedEmails)) {

                /// load the campaign task if we have a new one
                if ($queuedEmail['campaigntask_id'] != $this->id) {
                    $this->retrieve($queuedEmail['campaigntask_id']);

                    // set the current user to the one assigned to the task .. if none assigned go back to the admin
                    if ($current_user->id != $this->assigned_user_id) {
                        /** @var User $user */
                        $user = BeanFactory::getBean('Users', $this->assigned_user_id ?: '1');
                        AuthenticationController::getInstance()->setCurrentUser($user);
                        $current_user = AuthenticationController::getInstance()->getCurrentUser();
                    }
                }

                /** @var Person $seed */
                $seed = BeanFactory::getBean($queuedEmail['target_type'], $queuedEmail['target_id']);

                if ($seed) {
                    $emailAddress = BeanFactory::getBean('EmailAddresses')->getEmailAddressForBean($seed, $queuedEmail['email_addr_bean_rel_id']);
                }

                $campaignLog = BeanFactory::getBean('CampaignLog', $queuedEmail['id']);
                $campaignLog->activity_type = "error";

                # do pre send checks before sending the email
                if (!$seed) {
                    $campaignLog->activity_comment = 'LBL_ERROR_LOADING_RECORD';

                } else if (empty($emailAddress?->email_address) && empty($queuedEmail['email_addr_bean_rel_id'])) {

                    $campaignLog->activity_comment = 'LBL_ERROR_LOADING_RELATED_EMAIL';

                } else if (empty($emailAddress?->email_address)) {

                    $campaignLog->activity_comment = 'ERR_NO_PRIMARY_EMAIL';

                } else if ($this->disable_inactive_check != 1 && $seed->is_inactive) {

                    $campaignLog->activity_comment = 'LBL_IS_INACTIVE';

                } else if ($this->disable_marketing_agreement_check != 1 && $seed->gdpr_marketing_agreement == 'r') {

                    $campaignLog->activity_comment = 'ERR_MARKETING_AGREEMENT_REJECTED';

                } else if ($this->disable_opt_out_check != 1 && $emailAddress->opt_in_status == 'opted_out') {

                    $campaignLog->activity_comment = 'LBL_OPTED_OUT';

                    # try to send the email after the pre send checks
                } else {

                    $email = $this->sendEmail($seed, $emailAddress->email_address, $this->save_emails == 1, false, ['CampaignLog' => $campaignLog]);

                    $campaignLog->external_id = $email->message_id;

                    if (!empty($email->status)) {
                        $campaignLog->activity_type = $email->status;
                    }

                    if ($this->save_emails == 1) {
                        $campaignLog->related_id = $email->id;
                        $campaignLog->related_type = 'Emails';
                    }
                }

                $campaignLog->save();
            }
        }
        if (!empty($campaignTask->id)) {
            $queuedEmailsCount = $this->db->getOne("SELECT COUNT(cl.id) FROM campaign_log cl, campaigntasks ct WHERE cl.deleted = 0 AND cl.campaigntask_id = ct.id AND ct.id = '$campaignTask->id' AND activity_type = 'queued' AND campaigntask_id <> ''");
            if ($queuedEmailsCount == 0) {
                $campaignTask->status = 'sent';
                $campaignTask->save();
            }
        }

        // set the assigned user back to the admin
        AuthenticationController::getInstance()->setCurrentUser($admin);

        return true;
    }


    /**
     * send queued text messages for text message campaign tasks where the log entry is set to queued
     * @return bool
     */
    public function sendQueuedTextMessages($addBeans = []){
        // set the admin user
        $admin = BeanFactory::getBean('Users', '1');
        AuthenticationController::getInstance()->setCurrentUser($admin);
        $current_user = AuthenticationController::getInstance()->getCurrentUser();

        $campaigntasksWithInvalidMailbox = [];

        // get the queued emails
        $queuedEmails = $this->db->limitQuery("SELECT campaign_log.id, target_type, target_id, campaigntask_id FROM campaign_log, campaigntasks WHERE campaign_log.deleted = 0 AND campaign_log.campaigntask_id = campaigntasks.id AND campaigntasks.campaigntask_type = 'SMS' AND activity_type = 'queued' AND campaigntask_id <> '' ORDER by activity_date DESC", 0, 50);
        while($queuedTextMessage = $this->db->fetchByAssoc($queuedEmails)){
            /// load the campaign task if we have a new one
            if($queuedTextMessage['campaigntask_id'] != $this->id){
                $this->retrieve($queuedTextMessage['campaigntask_id']);
                // Check whether the CampaignTask actually has a valid mailbox ID (not missing, not unknown):
                if ( empty( $this->mailbox_id ) or BeanFactory::getBean('Mailboxes', $this->mailbox_id) === false ) $campaigntasksWithInvalidMailbox[$this->id] = true;
            };

            // Switch to the next CampaignLog entry,
            // in case we already know, that the mailbox ID of the associated CampaignTask has no mailbox ID (missing or unknown).
            if ( !empty( $campaigntasksWithInvalidMailbox[$this->id] )) continue;

            // load the bean and send the email
            $seed = BeanFactory::getBean($queuedTextMessage['target_type'], $queuedTextMessage['target_id']);
            $campaignLog = BeanFactory::getBean('CampaignLog', $queuedTextMessage['id']);
            if($seed && $seed->is_inactive) {
                $campaignLog->activity_type = 'inactive';
                $campaignLog->save();
            } else if($seed) {
                $textMessage = $this->sendTextMessage($seed, true, false, ['CampaignLog' => $campaignLog]);
                if($textMessage == false){
                    $campaignLog->activity_type = 'noemail';
                    $campaignLog->save();
                } else {
                    $campaignLog->activity_type = 'sent';
                    $campaignLog->related_id = $textMessage->id;
                    $campaignLog->related_type = 'TextMessages';
                    $campaignLog->save();
                }
            } else {
                $campaignLog->activity_type = 'error';
                $campaignLog->save();
            }
        }
        return true;
    }

    /**
     * send the email to the recipient
     * @param SpiceBean $seed
     * @param bool $saveEmail
     * @param bool $test
     * @param array $addBeans
     * @param string $emailAddress
     * @return Email with status sent or send_error
     * @throws MessageInterceptedException
     */
    public function sendEmail(SpiceBean $seed, string $emailAddress, bool $saveEmail = false, bool $test = false, array $addBeans = []): Email
    {
        /** @var EmailTemplate $emailTemplate */
        $emailTemplate = BeanFactory::getBean('EmailTemplates');
        /** @var Email $email */
        $email = BeanFactory::getBean('Emails');
        $mailbox = BeanFactory::getBean('Mailboxes', $this->mailbox_id);

        if(!empty($this->email_template_id)){
            $emailTemplate->retrieve($this->email_template_id);
        } else {
            $emailTemplate->subject = $this->email_subject;
            $emailTemplate->body_html = $this->email_body;
            $emailTemplate->style = $this->email_stylesheet_id;
        }
        $email->id = SpiceUtils::createGuid();
        $email->new_with_id = true;

        $addBeans['Emails'] = $email;
        $parsedContent = $emailTemplate->parse($seed, ['campaignTask' => $this->id], $addBeans);

        $email->mailbox_id = $this->mailbox_id;
        $email->name = $parsedContent['subject'];
        $email->body = $parsedContent['body_html'];
        if ($test) $email->name = '[TEST] ' . $email->name;
        $email->track_all = $this->track_all;

        $email->addEmailAddress('to', $emailAddress);

        $email->addEmailAddress('from', $this->handleFromAddress($mailbox));

        $categories = SpiceAttachments::getAttachmentCategories('CampaignTasks', true);
        $categoryId = !empty($categories) ? $categories[0]['id'] : null;
        $email->setAttachments(
            SpiceAttachments::cloneAttachmentsForBean('Emails', $email->id, 'CampaignTasks', $this->id, $saveEmail, $categoryId)
        );

        if (isset($addBeans['CampaignLog'])) {
            $email->registerTrackingParentData('CampaignLog', $addBeans['CampaignLog']->id);
            $email->date_scheduled = $addBeans['CampaignLog']->planned_activity_date;
        }

        if($saveEmail){
            $email->parent_type = $seed->_module;
            $email->parent_id = $seed->id;
            $email->to_be_sent_now = true;

            $email->save(false, false);
        } else {

            try {
                $email->loadAttachments();
                $result = $email->sendEmail();
                $email->status = $result['result'] ? 'sent' : 'send_error';
            } catch ( MessageInterceptedException $e ) {
                $email->status = 'intercepted';
            } catch (\Throwable $e) {
                $email->status = 'send_error';
            }

        }

        return $email;
    }

    /**
     * sends the text message
     *
     * @param $seed
     * @param false $saveTextMessage
     * @param false $test
     * @return false|SpiceBean
     */
    public function sendTextMessage($seed, $saveTextMessage = false, $test = false, $addBeans = [])
    {
        if(!$seed->phone_mobile) {
            return false;
        }

        $textMessageTemplate = (function(): TextMessageTemplate {return BeanFactory::getBean('TextMessageTemplates');})();
        $textMessage = (function(): TextMessage {return BeanFactory::getBean('TextMessages');})();

        if(!empty($this->textmessage_template_id)){
            $textMessageTemplate->retrieve($this->textmessage_template_id);
        } else {
            $textMessageTemplate->body = $this->email_body;
        }

        $textMessage->description = $textMessageTemplate->parse($seed, ['campaignTask' => $this->id], $addBeans);
        $textMessage->id = SpiceUtils::createGuid();
        $textMessage->new_with_id = true;
        $textMessage->mailbox_id = $this->mailbox_id;
        $textMessage->name = $test ? ('[TEST] ' . $this->email_subject) : $this->email_subject;

        $textMessage->msisdn = $seed->phone_mobile;

        try {
            if ($saveTextMessage) {
                $textMessage->parent_type = $seed->_module;
                $textMessage->parent_id = $seed->id;
                $textMessage->to_be_sent = true;
                $textMessage->save(false, false);
            } else {
                $textMessage->send();
            }
        }
        catch ( MessageInterceptedException $e ) { }
        return $textMessage;
    }

    /**
     * @deprecated because of typo. Use generateServiceFeedbacks from now on
     * @return void
     * @throws Exception
     */
    public function genereateServiceFeedbacks(){
        return $this->generateServiceFeedbacks();
    }

    /**
     * send queued emails for email campaign tasks thewre the log entry is set to queued
     * @return bool
     */
    public function generateServiceFeedbacks(){
        $queuedFeedbacks = $this->db->query("SELECT campaign_log.id, target_type, target_id, campaigntask_id FROM campaign_log, campaigntasks WHERE campaign_log.deleted = 0 AND campaign_log.campaigntask_id = campaigntasks.id AND campaigntasks.campaigntask_type = 'Feedback' AND activity_type = 'queued' AND campaigntask_id <> '' AND related_id IS NULL ORDER by activity_date DESC");
        while($queuedFeedback = $this->db->fetchByAssoc($queuedFeedbacks)){
            /// load the campaign task if we have a new one
            if($queuedFeedback['campaigntask_id'] != $this->id){
                $this->retrieve($queuedFeedback['campaigntask_id']);
            };

            // check that the target is a contact
            /*
            if($queuedFeedback['target_type'] != 'Contacts'){
                $campaignLog = BeanFactory::getBean('CampaignLog', $queuedFeedback['id']);
                $campaignLog->activity_type = 'error';
                $campaignLog->save();
                continue;
            }
            */


            // load the bean and send the email
            $seed = BeanFactory::getBean($queuedFeedback['target_type'], $queuedFeedback['target_id']);
            if($seed){
                $feedback = BeanFactory::getBean('ServiceFeedbacks');
                $feedback->contact_id = $seed->id;
                $feedback->related_type = $seed->_module;
                $feedback->related_id = $seed->id;
                $feedback->servicefeedback_status = 'created';
                $feedback->questionnaire_id = $this->questionnaire_id;
                $feedback->parent_type = 'CampaignTasks';
                $feedback->parent_id = $this->id;
                $feedback->save();

                $campaignLog = BeanFactory::getBean('CampaignLog', $queuedFeedback['id']);
                //$campaignLog->activity_type = $feedback->servicefeedback_status;
                $campaignLog->related_id = $feedback->id;
                $campaignLog->related_type = 'ServiceFeedbacks';
                $campaignLog->save();

            } else {
                $campaignLog = BeanFactory::getBean('CampaignLog', $queuedFeedback['id']);
                $campaignLog->activity_type = 'error';
                $campaignLog->save();
            }
        }
        return true;
    }

    /**
     * returns an array of beans linked to the prospect lists
     * take care as this instantiates beans for each record and thus might take some time and resources
     * default limit is 100 records
     *
     * @param int $start
     * @param int $limit
     * @return array
     * @throws Exception
     */
    public function getProspectBeans(int $start = 0, int $limit = 100): array
    {
        $beans = [];

        $targets = $this->getTargetsEntries($start, $limit);

        foreach ($targets as $target) {
            $seed = BeanFactory::getBean($target['related_type'], $target['related_id']);
            if ($seed) $beans[] = $seed;
        }

        return $beans;
    }

    /**
     * get targets entries
     * @param int $start
     * @param int $limit
     * @return array ['related_id' => string, 'related_type' => string, 'prospect_list_id' => string]
     * @throws Exception
     */
    public function getTargetsEntries(int $start = 0, int $limit = 1000000): array
    {
        $entries = [];

        $query = $this->buildTargetsEntriesQuery();

        $records = $this->db->limitQuery($query, $start, $limit);

        while($entry = $this->db->fetchByAssoc($records)){
            if($entries[$entry['related_id']]) continue;
            $entries[$entry['related_id']] = $entry;
        }

        return $entries;
    }

    /**
     * build targets entries query
     * @param bool $countOnly
     * @return string
     * @throws Exception
     */
    public function buildTargetsEntriesQuery(bool $countOnly = false): string
    {
        $exclusionListIds = self::getListIdsByType($this->id, 'exclude');

        $suppressionList = $this->getCampaignSuppressionList();

        $query = 'SELECT ' . ($countOnly ? 'COUNT(distinct plp.related_id) ' : "plp.related_id, plp.related_type, plp.prospect_list_id, plp.email_addr_bean_rel_id ");
        $query .= "FROM prospect_lists pl INNER JOIN prospect_lists_prospects plp ON plp.prospect_list_id = pl.id ";
        $query .= "INNER JOIN prospect_list_campaigntasks plc ON plc.prospect_list_id = pl.id ";
        $query .= "WHERE plc.campaigntask_id='$this->id' AND pl.deleted=0 AND plc.deleted=0 AND plp.deleted=0 ";
        $query .= "AND pl.list_type != 'test' AND pl.list_type != 'exclude' AND pl.list_type not like 'exempt%'";

        if (!empty($exclusionListIds)) {
            $exclusionListIds = implode("','", $exclusionListIds);
            $query .= " AND NOT EXISTS(SELECT id FROM prospect_lists_prospects WHERE prospect_list_id in ('$exclusionListIds') AND plp.related_id = related_id AND deleted != 1)";
        }
        if (!empty($suppressionList)) {
            $query .= " AND NOT EXISTS(SELECT id FROM prospect_lists_prospects WHERE prospect_list_id = '$suppressionList' AND plp.related_id = related_id AND deleted != 1)";
        }
        // check its not in unsubscribe group
        $query.= " AND plp.unsubscribegroup_status = 0";

        return $query;
    }

    /**
     * get targets filter entries
     * @return array | int
     * @throws Exception
     */
    public function getTargetsFilterEntries(bool $countOnly = false)
    {
        $entries = [];

        $listFilters = "SELECT plf.module, plf.module_filter, plf.prospectlist_id FROM prospect_list_filters plf";
        $listFilters .= " INNER JOIN prospect_list_campaigntasks plc ON plf.prospectlist_id = plc.prospect_list_id";
        $listFilters .= " WHERE plc.campaigntask_id = '$this->id' AND plc.deleted != 1 AND plf.deleted != 1";
        $listFilters = $this->db->query($listFilters);

        $sysModuleFilters = new SysModuleFilters();

        while ($listFilter = $this->db->fetchByAssoc($listFilters)) {
            $seed = BeanFactory::getBean($listFilter['module']);
            $where = $sysModuleFilters->generateWhereClauseForFilterId($listFilter['module_filter']);

            if (empty($where)) {
                throw (new Exception("Module filter {$listFilter['module_filter']} generated empty where"))->setLbl('MSG_MODULE_FILTER_EMPTY_CONDITIONS');
            }

            if ($countOnly) {
                $entries[] = (int) $this->db->getOne("SELECT count(id) FROM $seed->_tablename WHERE deleted != 1 AND $where");
                continue;
            }

            $query = $this->db->query("SELECT id FROM $seed->_tablename WHERE deleted != 1 AND $where");

            while($entry = $this->db->fetchByAssoc($query)) {

                if ($entries[$entry['id']]) continue;

                $entries[$entry['id']] = [
                    'related_id' => $entry['id'],
                    'prospectlist_id' => $listFilter['prospectlist_id'],
                    'related_type' => $listFilter['module'],
                ];
            }
        }

        return $countOnly ? array_sum($entries) : $entries;
    }

    /**
     * get target count
     * @return array|false
     * @throws Exception
     */
    public function getTargetCount()
    {
        $query = $this->buildTargetsEntriesQuery(true);

        return $this->db->getOne($query);
    }

    /**
     * produces a mailmerge PDF for the campaign
     *
     * @return array
     * @throws Exception
     */
    public function mailMerge($start = 0, $limit = 100, $mailMergeSubject = null, $mailMergeBody = null){

        $html = '';
        $inactiveCount = 0;
        foreach ($this->getProspectBeans($start, $limit) as $prospectBean){

            // exclude inactive items from generated pdf
            if($prospectBean->is_inactive == 1) {
                $inactiveCount += 1;
            }
            // generate pdf only with active items
            else {
                /** @var OutputTemplate $outputTemplate */
                $outputTemplate = BeanFactory::getBean('OutputTemplates', $this->output_template_id);

                $style = $outputTemplate->getStyle();
                $header = html_entity_decode( $outputTemplate->header);
                $footer = html_entity_decode( $outputTemplate->footer);

                // set the mailmerge subject and body for rendering pdf template
                $prospectBean->mailmerge_subject = $mailMergeSubject;
                $prospectBean->mailmerge_body = $mailMergeBody;

                $html .= $outputTemplate->translateBody($prospectBean, true);
                $html .= '<div style="page-break-after: always;"></div>';
            }
        }
        $html = "<html><head><style>$style</style></head><body><header>$header</header><footer>$footer</footer><main>$html</main></body></html>";

        $class = SpiceConfig::getInstance()->config['outputtemplates']['pdf_handler_class'];
        if(!$class) $class = '\SpiceCRM\modules\OutputTemplates\handlers\pdf\DomPdfHandler';
        $pdfHandler = new $class($outputTemplate);

        $pdfHandler->process($html);

        // return the pdf and the inactiveCount
        $res = ['pdfcontent' => $pdfHandler->__toString(), 'inactiveCount' => $inactiveCount];
        return $res;
    }

    /**
     * deactivate campaign task and delete the unprocessed log entries
     * @return void
     * @throws Exception
     */
    public function deactivate()
    {
        $this->db->query("DELETE FROM campaign_log WHERE campaign_id='$this->campaign_id' AND campaigntask_id='$this->id' AND activity_type IN ('targeted', 'queued', 'inactive')");

        $this->activated = 0;
        $this->status = 'Inactive';
        $this->save();
    }


    /**
     * determine the from address
     * @param Mailbox $mailbox
     * @return mixed
     */
    public function handleFromAddress(Mailbox $mailbox){

        switch($mailbox->transport){
            case Mailbox::TRANSPORT_PERSONAL_GMAIL:
            case Mailbox::TRANSPORT_PERSONAL_MSGRAPH:
                // get email address of the assigned user of the campaigntask
                $assignedUser = BeanFactory::getBean('Users', $this->assigned_user_id);
                if($assignedUser){
                    $from = $assignedUser->user_name;
                }
                break;
            default:
                $from = $mailbox->imap_pop3_username;
        }

        return $from;
    }
}
