<?php
/***** SPICE-SUGAR-HEADER-SPACEHOLDER *****/
namespace SpiceCRM\modules\Tasks;

use DateInterval;
use SpiceCRM\includes\SpiceBeans\BeanFactory;
use SpiceCRM\includes\SpiceBeans\SpiceBean;
use DateTime;
use SpiceCRM\includes\authentication\AuthenticationController;
use SpiceCRM\includes\SugarObjects\SpiceConfig;
use SpiceCRM\includes\TimeDate;
use SpiceCRM\includes\utils\SpiceUtils;

class Task extends SpiceBean
{
    /**
     * Available status values
     */
    const NOT_STARTED = 'Not Started';
    const IN_PROGRESS = 'In Progress';
    const COMPLETED = 'Completed';
    const PENDING_INPUT = 'Pending Input';
    const DEFERRED = 'Deferred';


    /**
     * save
     *
     * Saves the Task Bean and if necessary also saves the Google Task
     *
     * @param bool $check_notify
     * @param bool $fts_index_bean
     * @return string
     * @throws \Exception when the configured task.default_start_date_interval is not a valid interval
     */
    public function save($check_notify = false, $fts_index_bean = true)
    {
        if (empty($this->status)) {
            $this->status = $this->getDefaultStatus();
        }

        if (empty($this->date_start)) $this->setDefaultStartDate();

        return parent::save($check_notify, $fts_index_bean);
    }

    /**
     * derives date_start from date_due minus the configured default interval; a date-only date_due is completed to midnight, an empty or unparsable one leaves date_start empty
     * @return void
     * @throws \Exception when the configured task.default_start_date_interval is not a valid interval
     */
    private function setDefaultStartDate(): void
    {
        if (empty($this->date_due)) return;

        $timeDate = TimeDate::getInstance();
        $dueDate = $timeDate->fromDb($this->date_due) ?: $timeDate->fromDbFormat($this->date_due, '!' . TimeDate::DB_DATE_FORMAT);
        if (!$dueDate) return;

        # a date-only value (e.g. from the AI assistant) is stored as a full datetime so all databases accept it
        $this->date_due = $timeDate->asDb($dueDate);

        $config = SpiceConfig::getInstance()->config;
        $dueDate->sub(new DateInterval($config['task']['default_start_date_interval'] ?: 'PT30M'));
        $this->date_start = $timeDate->asDb($dueDate);
    }

    public function getDefaultStatus()
    {
        $def = $this->field_defs['status'];
        if (isset($def['default'])) {
            return $def['default'];
        } else {
            $app = SpiceUtils::returnAppListStringsLanguage($GLOBALS['current_language']);
            if (isset($def['options']) && isset($app[$def['options']])) {
                $keys = array_keys($app[$def['options']]);
                return $keys[0];
            }
        }
        return '';
    }

    /**
     * sets the proper date either date_entered, date_start or date_
     */
    public function add_fts_fields()
    {

        if($this->date_due){
            $retvalue = $this->date_due;
        } else if($this->date_start){
            $retvalue = $this->date_start;
        } else {
            $retvalue = $this->date_entered;
        }

        return ['date_activity' => $retvalue];
    }
}
