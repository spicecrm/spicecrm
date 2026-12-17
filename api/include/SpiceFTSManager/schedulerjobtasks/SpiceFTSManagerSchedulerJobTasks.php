<?php
/***** SPICE-HEADER-SPACEHOLDER *****/
namespace SpiceCRM\includes\SpiceFTSManager\schedulerjobtasks;

use DateInterval;
use Exception;
use SpiceCRM\includes\ErrorHandlers\FTSException;
use SpiceCRM\includes\Logger\LoggerManager;
use SpiceCRM\includes\SpiceBeans\BeanFactory;
use SpiceCRM\includes\SpiceDictionary\database\DBManagerFactory;
use SpiceCRM\includes\SpiceFTSManager\ElasticHandler;
use SpiceCRM\includes\SpiceFTSManager\SpiceFTSHandler;
use SpiceCRM\includes\SpiceFTSManager\SpiceFTSAttachmentsHandler;
use SpiceCRM\includes\SugarObjects\SpiceConfig;
use SpiceCRM\includes\TimeDate;
use SpiceCRM\modules\Mailboxes\Mailbox;

class SpiceFTSManagerSchedulerJobTasks
{
    private const HEALTH_CHECK_RETRIES = 5;
    private const HEALTH_CHECK_DELAY_SECONDS = 2;

    /**
     * Job 27
     * Clean sysftslogs
     * @deprecated
     */
    public function cleanSysFTSLogs(): bool
    {
        // calculate date time in php to have a cross database conform SQL quer
        $defaultInterval = "P14D"; // 14 days
        $timeDate = TimeDate::getInstance()->getNow();
        $timeDate->sub(new DateInterval((isset(SpiceConfig::getInstance()->config['logger']['fts']['log_clean_interval']) && !empty(SpiceConfig::getInstance()->config['logger']['fts']['log_clean_interval']) ? SpiceConfig::getInstance()->config['logger']['fts']['log_clean_interval'] : $defaultInterval)));
        $calculatedDate = TimeDate::getInstance()->asDb($timeDate);
        $db = DBManagerFactory::getInstance();

        if($db->tableExists('sysapilog')){
            $q = "DELETE FROM sysapilog WHERE date_entered < '{$calculatedDate}' AND route like '/elasticsearch%'";
            $db->query($q);
        }
        elseif($db->tableExists('sysftslog')){
            $q = "DELETE FROM sysftslog WHERE date_created < '{$calculatedDate}'";
            $db->query($q);
        }
        return true;
    }

    /**
     * Job 30 (20B) .. run the bulk text indexer
     *
     * @return bool
     */
    public function fullTextIndexBulk(): bool {
        // determine package size
        $packagesize = SpiceConfig::getInstance()->config['fts']['schedulerpackagesize'] ?: 5000;

        # the bulk indexer echoes its progress, so capture and discard it instead of letting it reach the job output
        ob_start();
        SpiceFTSHandler::getInstance()->bulkIndexBeans($packagesize, null, true);
        ob_end_clean();

        return true;
    }

    /**
     * Job 34
     * index attachments that have not been indexed yet, working through a configured batch size per run so a
     * large backlog - left behind by an update, or by a module that just had attachment indexing turned on - is
     * worked through gradually across scheduled runs instead of all at once
     *
     * @return bool
     */
    public function attachmentsIndexBulk(): bool
    {
        $batchSize = SpiceFTSAttachmentsHandler::getInstance()->getIndexingBatchSize();

        $indexedCount = SpiceFTSAttachmentsHandler::getInstance()->indexUnindexedAttachments($batchSize);

        LoggerManager::getLogger()->info('scheduler', "attachmentsIndexBulk indexed $indexedCount attachment(s)"
            . ($indexedCount >= $batchSize ? ', batch size reached, more may remain for the next run' : ''));

        return true;
    }

    /**
     * Pings elasticsearch health up to HEALTH_CHECK_RETRIES times.
     * Any single unhealthy reply triggers one notification email.
     *
     * @return bool
     * @throws \Exception
     */
    public function serverPing(): bool
    {
        $handler = new ElasticHandler();

        $failureErrors   = [];
        $failureWarnings = [];
        $hasFailure      = false;

        for ($i = 1; $i <= self::HEALTH_CHECK_RETRIES; ++$i) {
            try {
                $handler->checkHealth();
            } catch (FTSException $e) {
                $hasFailure       = true;
                $failureErrors    = array_merge($failureErrors, $e->getErrors());
                $failureWarnings  = array_merge($failureWarnings, $e->getWarnings());
            }

            if ($i < self::HEALTH_CHECK_RETRIES) {
                sleep(self::HEALTH_CHECK_DELAY_SECONDS);
            }
        }

        if ($hasFailure) {
            $this->notifyElasticDown(array_unique($failureErrors), array_unique($failureWarnings));
        }

        return true;
    }

    /**
     * Logs and sends a single notification that Elasticsearch failed at least one health check.
     *
     * @param array $errors
     * @param array $warnings
     * @return void
     */
    private function notifyElasticDown(array $errors, array $warnings): void
    {
        LoggerManager::getLogger()->error(
            'Elasticsearch health check failed. Errors: ' . print_r($errors, true) .
            ' Warnings: ' . print_r($warnings, true)
        );

        $recipients = !empty(SpiceConfig::getInstance()->config['fts']['notify_emails'])
            ? json_decode(SpiceConfig::getInstance()->config['fts']['notify_emails'])
            : [];

        if (empty($recipients)) {
            LoggerManager::getLogger()->warn('fts.notify_emails not configured — skipping down-alert email.');
            return;
        }

        $templateId = SpiceConfig::getInstance()->config['fts']['notification_template'] ?? null;
        if (empty($templateId)) {
            LoggerManager::getLogger()->warn('fts.notification_template not configured — skipping down-alert email.');
            return;
        }

        $tpl = BeanFactory::getBean('EmailTemplates', $templateId);
        if (!$tpl || $tpl->id != $templateId) {
            LoggerManager::getLogger()->error("fts.notification_template '{$templateId}' could not be loaded — skipping down-alert email.");
            return;
        }

        $additionalValues = [
            'errors' => implode("\n", $errors),
            'warnings' => implode("\n", $warnings),
            'checkTime' => TimeDate::getInstance()->nowDb(),
        ];
        $parsedTpl = $tpl->parse(null, $additionalValues);

        try {
            $mailbox = Mailbox::getDefaultMailbox();

            $email = BeanFactory::getBean('Emails');
            $email->mailbox_id = $mailbox->id;
            $email->name = $parsedTpl['subject'];
            $email->body = $parsedTpl['body_html'];
            foreach ($recipients as $recipient) {
                $email->addEmailAddress('to', $recipient);
            }
            $email->addEmailAddress('from', $mailbox->getEmailAddress());

            $sendResults = $email->sendEmail();
            if (isset($sendResults['errors'])) {
                LoggerManager::getLogger()->fatal('Error sending Elasticsearch down-alert email.');
                LoggerManager::getLogger()->fatal($sendResults);
            }
        } catch (Exception $e) {
            LoggerManager::getLogger()->fatal('Elasticsearch down-alert email not sent. Please check if a default mailbox is set. ' . $e->getMessage());
        }
    }
}