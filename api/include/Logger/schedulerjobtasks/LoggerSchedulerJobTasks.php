<?php
namespace SpiceCRM\includes\Logger\schedulerjobtasks;

use DateInterval;
use SpiceCRM\includes\SpiceDictionary\database\DBManagerFactory;
use SpiceCRM\includes\SugarObjects\SpiceConfig;
use SpiceCRM\includes\TimeDate;

class LoggerSchedulerJobTasks
{
    /**
     * Job 26
     * Clean SysLogs
     */
    public function cleanSysLogs(): bool {
        // calculate date time in php to have a cross database conform SQL quer
        $defaultInterval = "P7D"; // 7 days
        $timeDate = TimeDate::getInstance()->getNow();
        $timeDate->sub(new DateInterval((isset(SpiceConfig::getInstance()->config['logger']['db']['clean_interval']) && !empty(SpiceConfig::getInstance()->config['logger']['db']['clean_interval']) ? SpiceConfig::getInstance()->config['logger']['db']['clean_interval'] : $defaultInterval)));
        $calculatedDate = TimeDate::getInstance()->asDb($timeDate);
        $q = "DELETE FROM syslogs WHERE date_entered < '{$calculatedDate}' AND pinned <> 1";
        DBManagerFactory::getInstance()->query($q);
        return true;
    }


    /**
     * Job 26
     * Clean Sys API Log
     */
    public function cleanSysAPILog(): bool {
        // calculate date time in php to have a cross database conform SQL query
        $defaultDays = 7;
        $configuredDays = SpiceConfig::getInstance()->get('log_cleaning_interval.sysapilog');
        $days = is_numeric($configuredDays) ? (int)$configuredDays : $defaultDays;

        $timeDate = TimeDate::getInstance()->getNow();
        $timeDate->sub(new DateInterval("P{$days}D"));
        $calculatedDate = TimeDate::getInstance()->asDb($timeDate);

        $q = "DELETE FROM sysapilog WHERE date_entered < '{$calculatedDate}' AND pinned <> 1";
        DBManagerFactory::getInstance()->query($q);
        return true;
    }

    /**
     * deletes the AI request log rows older than log_cleaning_interval.sysailog days, 30 when the config sets none
     * @return bool
     * @throws \Exception when the configured days do not make a valid interval
     */
    public function cleanSysAILog(): bool
    {
        $configuredDays = SpiceConfig::getInstance()->get('log_cleaning_interval.sysailog');
        $days = is_numeric($configuredDays) ? (int)$configuredDays : 30;

        $timeDate = TimeDate::getInstance()->getNow();
        $timeDate->sub(new DateInterval("P{$days}D"));
        $calculatedDate = TimeDate::getInstance()->asDb($timeDate);

        DBManagerFactory::getInstance()->query("DELETE FROM sysailog WHERE date_entered < '{$calculatedDate}'");
        return true;
    }
}