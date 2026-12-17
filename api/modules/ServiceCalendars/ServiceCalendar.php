<?php
/***** SPICE-HEADER-SPACEHOLDER *****/

namespace SpiceCRM\modules\ServiceCalendars;

use DateInterval;
use DateTime;
use DateTimeZone;
use SpiceCRM\includes\SpiceBeans\BeanFactory;
use SpiceCRM\includes\SpiceBeans\SpiceBean;
use SpiceCRM\includes\SpiceBeans\traits\NoRecordNavigationTrait;
use SpiceCRM\includes\SpiceDictionary\database\DBManagerFactory;
use SpiceCRM\includes\TimeDate;

class ServiceCalendar extends SpiceBean
{
    use NoRecordNavigationTrait;

    /**
     * the minutes of a day, the minute of the day that stands for its end
     */
    private const MINUTES_PER_DAY = 1440;

    /**
     * how many days a backward search goes back at most before it gives up
     */
    private const MAX_DAYS_SEARCHED = 3660;

    public $workingdays;
    public $workingtimes;
    public $holidays;

    /**
     * overwrites teh retrieve and also loads the holidays as well as working times slots
     *
     * @param int $id
     * @param bool $encode
     * @param bool $deleted
     * @param bool $relationships
     * @return SpiceBean|null
     */
    public function retrieve($id = -1, $encode = false, $deleted = true, $relationships = true)
    {
        $ret = parent::retrieve($id, $encode, $deleted, $relationships);

        // determine the calendar details
        $this->retrieveCalendarWorkingTimes();

        return $ret;
    }

    /**
     * retrieves the array of working days and the holidays for the calendar
     *
     * @return array
     */
    public function retrieveCalendarWorkingTimes()
    {
        $db = DBManagerFactory::getInstance();

        $this->holidays = [];
        if ($this->systemholidaycalendar_id) {
            $holidayCalendar = BeanFactory::getBean('SystemHolidayCalendars', $this->systemholidaycalendar_id);
            $this->holidays = $holidayCalendar ? $holidayCalendar->getHolidays() : [];
        }

        $this->workingtimes = [];
        $this->workingdays = [];
        $workingTimes = $db->query("SELECT id, dayofweek, timestart, timeend FROM servicecalendartimes WHERE servicecalendar_id = '$this->id' AND deleted = 0 ORDER BY dayofweek, timestart");
        while ($workingTime = $db->fetchByAssoc($workingTimes)) {
            $this->workingtimes[] = (object)$workingTime;
            if (array_search($workingTime['dayofweek'], $this->workingdays) === false) $this->workingdays[] = $workingTime['dayofweek'];
        }
    }

    /**
     * takes a startdate and adds a given number of calendardays considering all workingdays per calendar as well as the holidays
     *
     * @param $startdate
     * @param $days
     * @return mixed
     * @throws Exception
     */
    public function addNCalerndarDays($startdate, $days) {

        // convert the timestamp to calendar Time
        $endDate = new DateTime($startdate->format('c'), new DateTimeZone('UTC'));
        $endDate->setTimezone(new DateTimeZone($this->timezone));

        // add the number of days
        $endDate->add(new DateInterval("P{$days}D"));

        if(!$this->isWorkingTime($endDate)){
            $endDate = $this->getNextWorkingStartTime($endDate);
        }

        // format back to UTC
        return $endDate->setTimezone(new DateTimeZone('UTC'));
    }
    /**
     * takes a startdate and adds a given number of workingdays considering all workingdays per calendar as well as the holidays
     *
     * @param $startdate
     * @param $days
     * @return mixed
     * @throws Exception
     */
    public function addNWorkingDays($startdate, $days) {

        // convert the timestamp to calendar Time
        $endDate = new DateTime($startdate->format('c'), new DateTimeZone('UTC'));
        $endDate->setTimezone(new DateTimeZone($this->timezone));

        // if we have no working days and no holidays .. just add the days
        if (count($this->workingdays) == 0 && count($this->holidays) == 0) {
            $endDate->add(new DateInterval("P{$days}D"));
        } else {
            $i = 0;
            while ($i < $days) {
                // add a day
                $endDate->add(new DateInterval("P1D"));

                // check if the day is a working day according to the calendar
                // if not add another day
                while (!$this->isWorkingDay($endDate) || $this->isHoliday($endDate)) {
                    $endDate->add(new DateInterval("P1D"));
                }

                $i++;
            }
        }

        // check that we have a working time on that day .. if not shift to the next workingtime
        if(!$this->isWorkingTime($endDate)){
            $endDate = $this->getNextWorkingStartTime($endDate);
        }

        // format back to UTC
        return $endDate->setTimezone(new DateTimeZone('UTC'));
    }

    /**
     * adds a number of calendar hours to a date according to the calendar definition and considers also holidays if a holiday calendar is attached to the calendar
     *
     * @param $startdate
     * @param $hours
     * @return mixed
     * @throws Exception
     */
    public function addNCalendarHours($startdate, $hours)
    {
        // convert the timestamp to calendar Time
        $endDate = new DateTime($startdate->format('c'), new DateTimeZone('UTC'));
        $endDate->setTimezone(new DateTimeZone($this->timezone));

        // add the hours
        $endDate->add(new DateInterval("PT{$hours}H"));

        if(!$this->isWorkingTime($endDate)){
            $endDate = $this->getNextWorkingStartTime($endDate);
        }

        // format back to UTC
        return $endDate->setTimezone(new DateTimeZone('UTC'));
    }

    /**
     * adds a number of working hours to a date according to the calendar definition and considers also holidays if a holiday calendar is attached to the calendar
     *
     * @param $startdate
     * @param $hours
     * @return mixed
     * @throws Exception
     */
    public function addNWorkingHours($startdate, $hours)
    {
        // convert the timestamp to calendar Time
        $calendarStartTime = new DateTime($startdate->format('c'), new DateTimeZone('UTC'));
        $calendarStartTime->setTimezone(new DateTimeZone($this->timezone));

        // calculate all the times in Calendartime
        $endDate = $this->addWorkingHours($calendarStartTime, $hours);

        // format back to UTC
        return $endDate->setTimezone(new DateTimeZone('UTC'));
    }

    /**
     * goes back a number of calendar days from a date, moving to the previous working time when it lands outside one
     *
     * @param DateTime $startdate
     * @param int $days
     * @return DateTime in UTC
     * @throws \Exception when the calendar timezone is invalid
     */
    public function subNCalendarDays(DateTime $startdate, int $days): DateTime
    {
        $endDate = $this->toCalendarTime($startdate);
        $endDate->sub(new DateInterval("P{$days}D"));

        if (!$this->isWorkingTime($endDate)) $endDate = $this->getPreviousWorkingEndTime($endDate);

        return $endDate->setTimezone(new DateTimeZone('UTC'));
    }

    /**
     * goes back a number of working days from a date, skipping non working days and holidays
     *
     * @param DateTime $startdate
     * @param int $days
     * @return DateTime in UTC
     * @throws \Exception when the calendar timezone is invalid
     */
    public function subNWorkingDays(DateTime $startdate, int $days): DateTime
    {
        $endDate = $this->toCalendarTime($startdate);

        for ($i = 0; $i < $days; $i++) {
            $endDate->sub(new DateInterval('P1D'));
            while (!$this->isWorkingDay($endDate) || $this->isHoliday($endDate)) {
                $endDate->sub(new DateInterval('P1D'));
            }
        }

        if (!$this->isWorkingTime($endDate)) $endDate = $this->getPreviousWorkingEndTime($endDate);

        return $endDate->setTimezone(new DateTimeZone('UTC'));
    }

    /**
     * goes back a number of calendar hours from a date, moving to the previous working time when it lands outside one
     *
     * @param DateTime $startdate
     * @param int $hours
     * @return DateTime in UTC
     * @throws \Exception when the calendar timezone is invalid
     */
    public function subNCalendarHours(DateTime $startdate, int $hours): DateTime
    {
        $endDate = $this->toCalendarTime($startdate);
        $endDate->sub(new DateInterval("PT{$hours}H"));

        if (!$this->isWorkingTime($endDate)) $endDate = $this->getPreviousWorkingEndTime($endDate);

        return $endDate->setTimezone(new DateTimeZone('UTC'));
    }

    /**
     * goes back a number of working hours from a date, counting only the working time slots outside holidays
     *
     * @param DateTime $startdate
     * @param int $hours
     * @return DateTime in UTC
     * @throws \Exception when the calendar timezone is invalid
     */
    public function subNWorkingHours(DateTime $startdate, int $hours): DateTime
    {
        $endDate = $this->toCalendarTime($startdate);

        if (count($this->workingtimes) == 0) {
            $endDate->sub(new DateInterval("PT{$hours}H"));
        } else {
            $endDate = $this->subtractWorkingMinutes($endDate, $hours * 60);
        }

        return $endDate->setTimezone(new DateTimeZone('UTC'));
    }

    /**
     * returns the latest working time at or before the given date, the date itself when it lies in a working time
     *
     * @param DateTime $date
     * @return DateTime in the timezone of the calendar
     * @throws \Exception when the calendar timezone is invalid
     */
    public function getPreviousWorkingEndTime(DateTime $date): DateTime
    {
        $previous = $this->toCalendarTime($date);
        $minuteOfDay = $this->getMinuteOfDay($previous);

        for ($day = 0; $day < self::MAX_DAYS_SEARCHED; $day++) {
            if ($this->isWorkingDay($previous) && !$this->isHoliday($previous)) {
                if (count($this->workingtimes) == 0) return $previous;

                foreach (array_reverse($this->getDaySlotMinutes($previous)) as [$slotStart, $slotEnd]) {
                    if ($slotStart > $minuteOfDay) continue;
                    return $this->setMinuteOfDay($previous, min($minuteOfDay, $slotEnd));
                }
            }

            $previous->sub(new DateInterval('P1D'));
            $minuteOfDay = self::MINUTES_PER_DAY;
        }

        return $previous;
    }

    /**
     * goes back the given number of working minutes from a date through the working time slots of the calendar
     *
     * @param DateTime $date in the timezone of the calendar
     * @param int $minutes
     * @return DateTime
     */
    private function subtractWorkingMinutes(DateTime $date, int $minutes): DateTime
    {
        $minuteOfDay = $this->getMinuteOfDay($date);

        for ($day = 0; $day < self::MAX_DAYS_SEARCHED; $day++) {
            if ($this->isWorkingDay($date) && !$this->isHoliday($date)) {
                foreach (array_reverse($this->getDaySlotMinutes($date)) as [$slotStart, $slotEnd]) {
                    if ($slotStart >= $minuteOfDay) continue;

                    $available = min($minuteOfDay, $slotEnd) - $slotStart;
                    if ($available >= $minutes) return $this->setMinuteOfDay($date, min($minuteOfDay, $slotEnd) - $minutes);

                    $minutes -= $available;
                    $minuteOfDay = $slotStart;
                }
            }

            $date->sub(new DateInterval('P1D'));
            $minuteOfDay = self::MINUTES_PER_DAY;
        }

        return $date;
    }

    /**
     * returns the working time slots of the weekday of the date as start and end minute of the day, ordered by start, a slot ending at midnight ending at 1440
     *
     * @param DateTime $date
     * @return int[][]
     */
    private function getDaySlotMinutes(DateTime $date): array
    {
        $slots = [];
        foreach ($this->workingtimes as $workingtimeslot) {
            if ($workingtimeslot->dayofweek != $date->format('N')) continue;
            $slotStart = $this->slotTimeToMinutes($workingtimeslot->timestart);
            $slotEnd = $this->slotTimeToMinutes($workingtimeslot->timeend);
            # a slot running to midnight is stored with the end 0000
            $slots[] = [$slotStart, $slotEnd <= $slotStart ? self::MINUTES_PER_DAY : $slotEnd];
        }
        usort($slots, fn(array $a, array $b): int => $a[0] <=> $b[0]);

        return $slots;
    }

    /**
     * converts a slot time held as Hi into the minute of the day
     *
     * @param string|int $slotTime
     * @return int
     */
    private function slotTimeToMinutes($slotTime): int
    {
        $padded = str_pad((string) $slotTime, 4, '0', STR_PAD_LEFT);
        return (int) substr($padded, 0, 2) * 60 + (int) substr($padded, 2, 2);
    }

    /**
     * returns the minute of the day of a date
     *
     * @param DateTime $date
     * @return int
     */
    private function getMinuteOfDay(DateTime $date): int
    {
        return (int) $date->format('H') * 60 + (int) $date->format('i');
    }

    /**
     * sets a date to the given minute of its day, a minute of 1440 being the end of that day
     *
     * @param DateTime $date
     * @param int $minuteOfDay
     * @return DateTime
     */
    private function setMinuteOfDay(DateTime $date, int $minuteOfDay): DateTime
    {
        return $date->setTime(intdiv($minuteOfDay, 60), $minuteOfDay % 60, 0);
    }

    /**
     * returns a copy of the date in the timezone of the calendar
     *
     * @param DateTime $date
     * @return DateTime
     * @throws \Exception when the calendar timezone is invalid
     */
    private function toCalendarTime(DateTime $date): DateTime
    {
        $calendarTime = new DateTime($date->format('c'), new DateTimeZone('UTC'));
        return $calendarTime->setTimezone(new DateTimeZone($this->timezone));
    }

    /**
     * chek if the given date is a working day. If there are no working days defined in the calendar assume all days are working days and return true
     *
     * @param $date
     * @return bool
     */
    public function isWorkingDay($date)
    {
        return count($this->workingdays) > 0 && array_search($date->format('N'), $this->workingdays) === false ? false : true;
    }

    /**
     * chek if the given date is a holiday
     * @param $date
     * @return bool
     */
    public function isHoliday($date) {
        $timedate = TimeDate::getInstance();
        return array_search($date->format($timedate->get_db_date_format()), $this->holidays) !== false ? true : false;
    }

    /**
     * returns the working time in seconds for a given date
     *
     * @param $date
     * @return void
     */
    public function getWorkingSeconds($date){
        $totaltime = 0;
        foreach ($this->workingtimes as $workingtimeslot) {
            if ($workingtimeslot->dayofweek == $date->format('N')) {
                $workingtime = str_pad($workingtimeslot->timeend - $workingtimeslot->timestart, 4, "0", STR_PAD_LEFT) ;
                $workingseconds = (((int) substr($workingtime, 0, 2) * 60) + (int) substr($workingtime, 2, 2)) * 60;
                $totaltime += $workingseconds;
            }
        }
        return $totaltime;
    }

    /**
     * returns the working time slots defined for the weekday of the given date, each as start and end in H:i
     *
     * @param DateTime $date
     * @return array[]
     * @throws Exception
     */
    public function getWorkingTimes(DateTime $date): array
    {
        $slots = [];

        foreach ($this->workingtimes as $workingtimeslot) {
            if ($workingtimeslot->dayofweek != $date->format('N')) continue;

            $slots[] = [
                'start' => $this->formatSlotTime($workingtimeslot->timestart),
                'end'   => $this->formatSlotTime($workingtimeslot->timeend),
            ];
        }

        return $slots;
    }

    /**
     * formats a working time of a slot, held as Hi, into H:i
     *
     * @param string|int $slotTime
     * @return string
     */
    private function formatSlotTime($slotTime): string
    {
        $padded = str_pad((string) $slotTime, 4, '0', STR_PAD_LEFT);

        return substr($padded, 0, 2) . ':' . substr($padded, 2, 2);
    }

    /**
     * checks if the given date is a working hour
     *
     * @param $date
     * @param $workingtimeslots
     * @return bool
     */
    private function isWorkingTime($date)
    {

        if (!$this->isWorkingDay($date) || $this->isHoliday($date)) return false;

        $mtime = $date->format('Hi');
        foreach ($this->workingtimes as $workingtimeslot) {
            if ($workingtimeslot->dayofweek == $date->format('N') && $workingtimeslot->timestart <= $mtime && $workingtimeslot->timeend >= $mtime) {
                return true;
            }
        }
        return false;
    }

    /**
     * returns the next working timestart date
     *
     * @param $date
     */
    public function getNextWorkingStartTime($date = null)
    {
        // create a new Startdate time object
        $startDate = new DateTime($date ? $date->format('c') : '');
        // set the start date to the timezone of the service calendar
        $startDate->setTimezone( new DateTimeZone($this->timezone ));

        // check if we have a workingday .. otherwise move one day and set to 00:00
        while (!$this->isWorkingDay($startDate) || $this->isHoliday($startDate)) {
            $startDate->add(new DateInterval('P1D'));
            $startDate->setTime(0, 0, 0);
        }

        // if we have no workingtimeslots return the current date
        if (count($this->workingtimes) == 0) {
            return $startDate;
        }

        // the simples of while loops
        while (!$this->checkCalendartimes($startDate)) ;

        // return the start date (converted to the timezone of the given function parameter or UTC)
        $startDate->setTimezone( $date ? $date->getTimezone() : new DateTimeZone('UTC'));
        return $startDate;
    }

    /**
     * runs through the calendar times
     *
     * @param $startDate
     */
    private function checkCalendartimes(&$startDate)
    {
        $startTime = $startDate->format('Hi');
        // loop through workingtimes
        foreach ($this->workingtimes as $workingtime) {
            // if we are past the startday then the first slot that hits is the start date
            if ($startDate->format('N') < $workingtime->dayofweek) {
                $diff = $workingtime->dayofweek - $startDate->format('N');
                $startDate->add(new DateInterval("P{$diff}D"));
                if ($this->isWorkingDay($startDate) && !$this->isHoliday($startDate)) {
                    // set the time
                    $startDate->setTime(substr($workingtime->timestart, 0, 2), substr($workingtime->timestart, 2, 2), 0);
                    return true;
                }
            } else if ($workingtime->dayofweek == $startDate->format('N') && $workingtime->timeend >= $startTime) {
                // check if we hit the current window .. the startime is before the endtime of an interval
                // if the startdate is also after the startdate we are in a working window
                // otherwise set the starttime to the startime of the window
                if ($workingtime->timestart >= $startTime) {
                    $startDate->setTime(substr($workingtime->timestart, 0, 2), substr($workingtime->timestart, 2, 2), 0);
                }
                return true;
            }
        }

        // we did not find a slot this week ... add days until we are on Sunday 00:00 and then start over
        $startDate->setTime(0, 0, 0);
        while ($startDate->format('N') != 1) $startDate->add(new DateInterval('P1D'));

        return false;
    }

    /**
     * adds working hours to a date accoring to the calendar in teh calendar timezon considring non working and holidays
     *
     * @param $startDate
     * @param $hours
     * @return DateTime
     * @throws Exception
     */
    private function addWorkingHours($startDate, $hours)
    {
        // internally we work with minutes
        $minutes = $hours * 60;

        // create a new Startdate time object
        $endDate = new DateTime($startDate ? $startDate->format('c') : '', new DateTimeZone($this->timezone));

        // check if we have a workingday .. otherwise move one day and set to 00:00
        while (!$this->isWorkingDay($endDate) || $this->isHoliday($endDate)) {
            $endDate->add(new DateInterval('P1D'));
            $endDate->setTime(0, 0, 0);
        }

        // if we have no workingtimeslots return the date + the minutes
        if (count($this->workingtimes) == 0) {
            $endDate->add(new DateInterval("PT{$minutes}M"));
            return $endDate;
        }

        // run the loop to add timeslots until we have zero minutes left
        while ($minutes > 0) {
            $this->addCalendarMinutes($endDate, $minutes);
        }

        // return the startdate
        return $endDate;

    }

    /**
     * runs through the calendar times
     *
     * @param $startDate
     */
    private function addCalendarMinutes(&$date, &$minutes)
    {
        $startTime = $date->format('Hi');
        // loop through workingtimes
        foreach ($this->workingtimes as $workingtime) {
            // if we are past the startday then the first slot that hits is the start date
            if ($date->format('N') < $workingtime->dayofweek) {
                $diff = $workingtime->dayofweek - $date->format('N');
                $date->add(new DateInterval("P{$diff}D"));
                if ($this->isWorkingDay($date) && !$this->isHoliday($date)) {
                    // set the time to the start time of the segment
                    $date->setTime(substr($workingtime->timestart, 0, 2), substr($workingtime->timestart, 2, 2), 0);

                    // get the diff minutes
                    $slotminutes = $this->getMinutesBetweenTimestamps($date->format('Hi'), $workingtime->timeend);
                    if ($slotminutes > $minutes) {
                        $date->add(new DateInterval("PT{$minutes}M"));
                        $minutes = 0;
                        return true;
                    } else {
                        $date->add(new DateInterval("PT{$slotminutes}M"));
                        $minutes = $minutes - $slotminutes;
                    }
                }
            } else if ($workingtime->dayofweek == $date->format('N') && $workingtime->timeend >= $startTime) {
                // check if we hit the current window .. the startime is before the endtime of an interval
                // if the startdate is also after the startdate we are in a working window
                // otherwise set the starttime to the startime of the window
                if ($workingtime->timestart >= $startTime) {
                    $date->setTime(substr($workingtime->timestart, 0, 2), substr($workingtime->timestart, 2, 2), 0);
                }

                // get the diff minutes
                $slotminutes = $this->getMinutesBetweenTimestamps($date->format('Hi'), $workingtime->timeend);
                if ($slotminutes > $minutes) {
                    $date->add(new DateInterval("PT{$minutes}M"));
                    $minutes = 0;
                    return true;
                } else {
                    $date->add(new DateInterval("PT{$slotminutes}M"));
                    $minutes = $minutes - $slotminutes;
                }
            }
        }

        // we did not find a slot this week ... add days until we are on Sunday 00:00 and then start over
        $date->setTime(0, 0, 0);
        while ($date->format('N') != 1) $date->add(new DateInterval('P1D'));

        // retrun false
        return false;
    }

    /**
     * calculates the total minutes between two military timestamps
     *
     * @param $startpoint e.g. 0800
     * @param $endpoint e.g. 1530
     */
    private function getMinutesBetweenTimestamps($startpoint, $endpoint)
    {
        $minutes = (int)substr($endpoint, 2, 2) - (int)substr($startpoint, 2, 2);;
        $hours = (int)substr($endpoint, 0, 2) - (int)substr($startpoint, 0, 2);
        return $hours * 60 + $minutes;
    }

    /**
     * @param $startDate
     * returns an array with total hours worked between the two dates (not yet finished)
     */
    function getWorkTime($startDate, $endDate, $step = '+1 day', $output_format = 'd/m/Y')
    {

        $dates = array();
        $current = strtotime($startDate);
        $endDate = strtotime($endDate);

        while ($current <= $endDate) {

            $dates[] = date($output_format, $current);
            $current = strtotime($step, $current);
        }

        return $dates;
    }
}
