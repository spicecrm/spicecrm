<?php
namespace SpiceCRM\includes\SysTrashCan\schedulerjobtasks;

use SpiceCRM\includes\SpiceDictionary\database\DBManagerFactory;

class SysTrashCanSchedulerJobTasks
{

    public function cleanupSysTrashCan(): bool {

        $db = DBManagerFactory::getInstance();
        $queries = [];
        $queries[] = "DELETE FROM systrashcan WHERE date_deleted < DATE_SUB(CURRENT_DATE(), INTERVAL 7 DAY)";

        foreach($queries as $q)
            $db->query($q);

        return true;

        return true;
    }
}