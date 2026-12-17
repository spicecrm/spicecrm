<?php
namespace SpiceCRM\modules\SchedulerJobTasks\schedulerjobtasks;

use DateInterval;
use SpiceCRM\includes\SpiceDictionary\database\DBManagerFactory;
use SpiceCRM\includes\SugarObjects\SpiceConfig;
use SpiceCRM\includes\TimeDate;

class SchedulerJobTasksSchedulerJobTasks
{
    /**
     * Job 33
     * Clean SchedulerJob Log
     */
    public function cleanSchedulerJobLog(): bool {
        // calculate date time in php to have a cross database conform SQL query
        $defaultDays = 90;
        $configuredDays = SpiceConfig::getInstance()->get('log_cleaning_interval.schedulerjobs');
        $days = is_numeric($configuredDays) ? (int)$configuredDays : $defaultDays;

        $timeDate = TimeDate::getInstance()->getNow();
        $timeDate->sub(new DateInterval("P{$days}D"));
        $calculatedDate = TimeDate::getInstance()->asDb($timeDate);

        $q = "DELETE FROM schedulerjob_log WHERE executed_on < '{$calculatedDate}'";
        DBManagerFactory::getInstance()->query($q);
        return true;
    }
}
