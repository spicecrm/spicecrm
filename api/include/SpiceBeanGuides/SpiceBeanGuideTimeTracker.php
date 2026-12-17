<?php

/***** SPICE-HEADER-SPACEHOLDER *****/

namespace SpiceCRM\includes\SpiceBeanGuides;

use DateInterval;
use Exception;
use SpiceCRM\includes\SpiceBeans\SpiceBean;
use SpiceCRM\includes\SpiceDictionary\database\DBManagerFactory;
use SpiceCRM\includes\TimeDate;
use SpiceCRM\includes\utils\SpiceUtils;

/**
 * records how long a bean stays in the active stages of the time tracked bean guides of its module
 */
class SpiceBeanGuideTimeTracker
{
    /**
     * the table holding the tracked stage times
     */
    const TABLE = 'spicebeanguidetimetrackers';

    /**
     * the level a stage carries while it ran past neither of its times
     */
    const LEVEL_OK = 'ok';

    /**
     * the level a stage reaches once it ran past its alert time
     */
    const LEVEL_ALERT = 'alert';

    /**
     * the level a stage reaches once it ran past its escalation time
     */
    const LEVEL_ESCALATION = 'escalation';

    /**
     * the seconds each unit an alert or an escalation time can be set in holds
     */
    const TIME_UNITS = [
        'minutes' => 60,
        'hours' => 3600,
        'days' => 86400,
        'weeks' => 604800,
        'months' => 2592000,
        'years' => 31536000
    ];

    /**
     * the time tracked guides keyed by module, null until they were loaded
     */
    private ?array $guidesByModule = null;

    /**
     * the active stages of a guide keyed by guide id
     */
    private array $stagesByGuide = [];

    /**
     * get only one instance singleton strategy
     */
    public static function getInstance(): self
    {
        static $instance = null;

        if (!$instance) $instance = new self();

        return $instance;
    }

    /**
     * writes the stage times of the bean for every time tracked guide of its module, closing the stage that was left and opening the one that was entered, and does nothing while the stage is unchanged
     * @param SpiceBean $bean
     * @return void
     * @throws Exception
     */
    public function trackBean(SpiceBean $bean): void
    {
        foreach ($this->getGuidesForModule($bean->_module) as $guide) {

            $statusField = $guide['status_field'];

            if (empty($statusField) || !isset($bean->field_defs[$statusField])) continue;

            $currentStage = $bean->$statusField;
            $previousStage = is_array($bean->fetched_row) ? ($bean->fetched_row[$statusField] ?? null) : null;

            if ($currentStage == $previousStage) continue;

            if (!empty($previousStage)) $this->closeStage($bean, $guide, $previousStage);
            if (!empty($currentStage)) $this->openStage($bean, $guide, $currentStage);
        }
    }

    /**
     * the seconds the bean spent in each active stage of the guide, keyed by stage id, with the time since the current stage was entered added to it
     * @param string $guideId
     * @param SpiceBean $bean
     * @return array
     * @throws Exception
     */
    public function getStageTimes(string $guideId, SpiceBean $bean): array
    {
        $db = DBManagerFactory::getInstance();

        if (!$db->tableExists(self::TABLE)) return [];

        $trackers = $db->fetchAll("SELECT spicebeanguidestage_id, date_last_set, total_duration FROM " . self::TABLE . " WHERE bean_id = '{$bean->id}' AND bean_module = '{$bean->_module}'") ?: [];

        $currentStageId = $this->getCurrentStageId($guideId, $bean);
        $times = [];

        foreach ($trackers as $tracker) {
            $seconds = (int)$tracker['total_duration'];

            if ($tracker['spicebeanguidestage_id'] == $currentStageId) {
                $seconds += $this->secondsSince($tracker['date_last_set']);
            }

            $times[$tracker['spicebeanguidestage_id']] = $seconds;
        }

        return $times;
    }

    /**
     * the id of the active stage the bean sits on right now within the given guide, null while the guide is not time tracked or holds no active stage for the value
     * @param string $guideId
     * @param SpiceBean $bean
     * @return string|null
     * @throws Exception
     */
    private function getCurrentStageId(string $guideId, SpiceBean $bean): ?string
    {
        $guide = $this->getGuideById($guideId);

        if (!$guide) return null;

        $statusField = $guide['status_field'];

        if (empty($statusField) || empty($bean->$statusField)) return null;

        return $this->getStageId($guide, $bean->$statusField);
    }

    /**
     * the time the bean spent in the stage it sits on within the default time tracked guide of its module, with the
     * level that time reached, null while the module has no such guide or the bean never entered an active stage
     * @param SpiceBean $bean
     * @return array{stage_id: string, duration: int, level: string, alert_due: string|null, escalation_due: string|null}|null
     * @throws Exception
     */
    public function getStageTimer(SpiceBean $bean): ?array
    {
        $guide = $this->getDefaultGuide($bean->_module);

        if (!$guide) return null;

        $statusField = $guide['status_field'];

        if (empty($statusField) || empty($bean->$statusField)) return null;

        $stage = $this->getStage($guide, $bean->$statusField);

        if (!$stage) return null;

        $tracker = $this->getTracker($bean, $stage['id']);

        if (!$tracker) return null;

        $duration = (int)$tracker['total_duration'] + $this->secondsSince($tracker['date_last_set']);

        return [
            'stage_id' => $stage['id'],
            'duration' => $duration,
            'level' => $this->exceededLevel($stage, $duration),
            'alert_due' => $tracker['alert_due'] ?: null,
            'escalation_due' => $tracker['escalation_due'] ?: null
        ];
    }

    /**
     * the default time tracked guide of the module, null when the module has none
     * @param string $module
     * @return array|null
     * @throws Exception
     */
    private function getDefaultGuide(string $module): ?array
    {
        foreach ($this->getGuidesForModule($module) as $guide) {
            if ($guide['is_default'] == 1) return $guide;
        }

        return null;
    }

    /**
     * the level the time spent in the stage reached, the escalation taking precedence, an empty string while it ran past neither time
     * @param array $stage the stage holding the two times
     * @param int $seconds the seconds the bean spent in the stage
     * @return string
     */
    private function exceededLevel(array $stage, int $seconds): string
    {
        $escalation = $this->thresholdSeconds($stage['time_to_escalate'], $stage['time_to_escalate_unit']);
        $alert = $this->thresholdSeconds($stage['time_to_alert'], $stage['time_to_alert_unit']);

        if ($escalation > 0 && $seconds >= $escalation) return self::LEVEL_ESCALATION;
        if ($alert > 0 && $seconds >= $alert) return self::LEVEL_ALERT;

        return '';
    }

    /**
     * the given amount of the given unit in seconds, 0 while the stage carries no such time
     * @param string|null $amount the amount of units
     * @param string|null $unit the unit the amount is set in
     * @return int
     */
    private function thresholdSeconds(?string $amount, ?string $unit): int
    {
        return (int)$amount > 0 && isset(self::TIME_UNITS[$unit]) ? (int)$amount * self::TIME_UNITS[$unit] : 0;
    }

    /**
     * the time tracked guides of the module, an empty array when the module has none
     * @param string $module
     * @return array
     * @throws Exception
     */
    private function getGuidesForModule(string $module): array
    {
        if ($this->guidesByModule === null) $this->loadGuides();

        return $this->guidesByModule[$module] ?? [];
    }

    /**
     * the time tracked guide with the given id, null when it is not time tracked
     * @param string $guideId
     * @return array|null
     * @throws Exception
     */
    private function getGuideById(string $guideId): ?array
    {
        if ($this->guidesByModule === null) $this->loadGuides();

        foreach ($this->guidesByModule as $guides) {
            foreach ($guides as $guide) {
                if ($guide['id'] == $guideId) return $guide;
            }
        }

        return null;
    }

    /**
     * reads the guides flagged as time tracked from both scopes and groups them by module
     * @return void
     * @throws Exception
     */
    private function loadGuides(): void
    {
        $this->guidesByModule = [];

        $db = DBManagerFactory::getInstance();

        # the tracker table and the timetracked flag are deployed together, so a missing table means the flag is missing too
        if (!$db->tableExists(self::TABLE)) return;

        $fields = "id, module, status_field, is_default";
        $guides = $db->fetchAll("SELECT $fields, 'global' as scope FROM spicebeanguides WHERE timetracked = 1 UNION SELECT $fields, 'custom' as scope FROM spicebeancustomguides WHERE timetracked = 1") ?: [];

        foreach ($guides as $guide) {
            $this->guidesByModule[$guide['module']][] = $guide;
        }
    }

    /**
     * the id of the active stage the given status value belongs to, null when the guide has no active stage for it
     * @param array{id: string, scope: string} $guide
     * @param string $stageValue
     * @return string|null
     * @throws Exception
     */
    private function getStageId(array $guide, string $stageValue): ?string
    {
        return $this->getStage($guide, $stageValue)['id'] ?? null;
    }

    /**
     * the active stage the given status value belongs to, null when the guide has no active stage for it
     * @param array{id: string, scope: string} $guide
     * @param string $stageValue
     * @return array|null
     * @throws Exception
     */
    private function getStage(array $guide, string $stageValue): ?array
    {
        $fallback = null;

        foreach ($this->getStages($guide) as $stage) {
            if ($stage['stage'] . $stage['secondary_stage'] == $stageValue) return $stage;
            if ($stage['stage'] == $stageValue && $fallback === null) $fallback = $stage;
        }

        return $fallback;
    }

    /**
     * the active stages of the guide, the ones excluded from the kanban are left out
     * @param array{id: string, scope: string} $guide
     * @return array
     * @throws Exception
     */
    private function getStages(array $guide): array
    {
        if (isset($this->stagesByGuide[$guide['id']])) return $this->stagesByGuide[$guide['id']];

        $table = $guide['scope'] == 'global' ? 'spicebeanguidestages' : 'spicebeancustomguidestages';

        $this->stagesByGuide[$guide['id']] = DBManagerFactory::getInstance()->fetchAll("SELECT id, stage, secondary_stage, time_to_alert, time_to_alert_unit, time_to_escalate, time_to_escalate_unit FROM $table WHERE spicebeanguide_id = '{$guide['id']}' AND (not_in_kanban IS NULL OR not_in_kanban != 1) ORDER BY stage_sequence") ?: [];

        return $this->stagesByGuide[$guide['id']];
    }

    /**
     * stamps the entry into the stage, creating the tracker row the first time the bean enters it
     * @param SpiceBean $bean
     * @param array{id: string, scope: string} $guide
     * @param string $stageValue
     * @return void
     * @throws Exception
     */
    private function openStage(SpiceBean $bean, array $guide, string $stageValue): void
    {
        $stage = $this->getStage($guide, $stageValue);

        if (!$stage) return;

        $db = DBManagerFactory::getInstance();
        $now = TimeDate::getInstance()->nowDb();
        $tracker = $this->getTracker($bean, $stage['id']);
        $spent = $tracker ? (int)$tracker['total_duration'] : 0;
        $trackerId = $tracker ? $tracker['id'] : SpiceUtils::createGuid();

        if ($tracker) {
            $db->updateQuery(self::TABLE, ['id' => $trackerId], ['date_last_set' => $now]);
        } else {
            $db->insertQuery(self::TABLE, [
                'id' => $trackerId,
                'bean_id' => $bean->id,
                'bean_module' => $bean->_module,
                'spicebeanguidestage_id' => $stage['id'],
                'date_last_set' => $now,
                'total_duration' => 0
            ]);
        }

        $this->writeDueDates(
            $trackerId,
            $this->dueDate($stage, 'time_to_alert', 'time_to_alert_unit', $spent),
            $this->dueDate($stage, 'time_to_escalate', 'time_to_escalate_unit', $spent)
        );
    }

    /**
     * writes the two due dates of the tracker row by hand, the query helpers drop a null instead of clearing the column
     * @param string $trackerId
     * @param string|null $alertDue
     * @param string|null $escalationDue
     * @return void
     * @throws Exception
     */
    private function writeDueDates(string $trackerId, ?string $alertDue, ?string $escalationDue): void
    {
        $alert = $alertDue ? "'$alertDue'" : 'NULL';
        $escalation = $escalationDue ? "'$escalationDue'" : 'NULL';

        DBManagerFactory::getInstance()->query("UPDATE " . self::TABLE . " SET alert_due = $alert, escalation_due = $escalation WHERE id = '$trackerId'");
    }

    /**
     * the moment the bean runs past the given time of the stage, counted from now and reduced by the time it already spent there, null while the stage carries no such time
     * @param array $stage the stage holding the time
     * @param string $amountField the column holding the amount
     * @param string $unitField the column holding the unit
     * @param int $spent the seconds the bean already spent in the stage
     * @return string|null
     * @throws Exception
     */
    private function dueDate(array $stage, string $amountField, string $unitField, int $spent): ?string
    {
        $threshold = $this->thresholdSeconds($stage[$amountField], $stage[$unitField]);

        if ($threshold == 0) return null;

        $timeDate = TimeDate::getInstance();
        $due = $timeDate->getNow();

        # a bean that already spent more than the threshold in earlier visits is past it the moment it returns
        $due->add(new DateInterval('PT' . max(0, $threshold - $spent) . 'S'));

        return $timeDate->asDb($due);
    }

    /**
     * adds the seconds since the stage was last entered to the total time the bean spent in it
     * @param SpiceBean $bean
     * @param array{id: string, scope: string} $guide
     * @param string $stageValue
     * @return void
     * @throws Exception
     */
    private function closeStage(SpiceBean $bean, array $guide, string $stageValue): void
    {
        $stageId = $this->getStageId($guide, $stageValue);

        if (!$stageId) return;

        $tracker = $this->getTracker($bean, $stageId);

        if (!$tracker || empty($tracker['date_last_set'])) return;

        $total = (int)$tracker['total_duration'] + $this->secondsSince($tracker['date_last_set']);

        DBManagerFactory::getInstance()->updateQuery(self::TABLE, ['id' => $tracker['id']], ['total_duration' => $total]);

        # the bean left the stage, so it no longer runs towards either of its times
        $this->writeDueDates($tracker['id'], null, null);
    }

    /**
     * the tracker row of the bean for the given stage, null while the bean never entered it
     * @param SpiceBean $bean
     * @param string $stageId
     * @return array|null
     * @throws Exception
     */
    private function getTracker(SpiceBean $bean, string $stageId): ?array
    {
        $tracker = DBManagerFactory::getInstance()->fetchOne("SELECT id, date_last_set, total_duration, alert_due, escalation_due FROM " . self::TABLE . " WHERE bean_id = '{$bean->id}' AND bean_module = '{$bean->_module}' AND spicebeanguidestage_id = '$stageId'");

        return $tracker ?: null;
    }

    /**
     * the full seconds that passed since the given database timestamp, 0 for a timestamp in the future
     * @param string|null $dbDate
     * @return int
     * @throws Exception
     */
    private function secondsSince(?string $dbDate): int
    {
        if (empty($dbDate)) return 0;

        $timeDate = TimeDate::getInstance();
        $seconds = $timeDate->getNow()->getTimestamp() - $timeDate->fromDb($dbDate)->getTimestamp();

        return max(0, $seconds);
    }
}
