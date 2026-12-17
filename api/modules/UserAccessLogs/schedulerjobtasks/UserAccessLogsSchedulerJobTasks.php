<?php
namespace SpiceCRM\modules\UserAccessLogs\schedulerjobtasks;

use DateInterval;
use SpiceCRM\includes\SpiceDictionary\database\DBManagerFactory;
use SpiceCRM\includes\SugarObjects\SpiceConfig;
use SpiceCRM\includes\TimeDate;

class UserAccessLogsSchedulerJobTasks
{
    /**
     * Job 35
     * Clean User Access Log
     */
    public function cleanUserAccessLogs(): bool {
        // calculate date time in php to have a cross database conform SQL query
        $defaultDays = 90;
        $configuredDays = SpiceConfig::getInstance()->get('log_cleaning_interval.useraccesslogs');
        $days = is_numeric($configuredDays) ? (int)$configuredDays : $defaultDays;

        $timeDate = TimeDate::getInstance()->getNow();
        $timeDate->sub(new DateInterval("P{$days}D"));
        $calculatedDate = TimeDate::getInstance()->asDb($timeDate);

        $q = "DELETE FROM useraccesslogs WHERE date_entered < '{$calculatedDate}'";
        DBManagerFactory::getInstance()->query($q);
        return true;
    }
}
