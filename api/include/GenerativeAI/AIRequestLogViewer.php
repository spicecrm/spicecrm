<?php
/***** SPICE-HEADER-SPACEHOLDER *****/

namespace SpiceCRM\includes\GenerativeAI;

use DateInterval;
use SpiceCRM\includes\SpiceDictionary\database\DBManagerFactory;
use SpiceCRM\includes\TimeDate;

/**
 * reads the AI request log sysailog for the admin viewer: the entries and a summary of calls and tokens
 */
class AIRequestLogViewer
{
    /**
     * the latest log entries matching the filter, newest first, with the user name of each entry
     * @param array{limit: int, agent?: string, user_id?: string, status?: string, date_start?: string, date_end?: string} $filter
     * @return array{entries: array, count: int}
     * @throws \Exception when the query fails
     */
    public function getEntries(array $filter): array
    {
        $db = DBManagerFactory::getInstance();
        $where = $this->buildWhere($filter);
        $sql = "SELECT l.*, u.user_name FROM sysailog l LEFT JOIN users u ON u.id = l.user_id"
            . ($where ? ' WHERE ' . implode(' AND ', $where) : '')
            . ' ORDER BY l.date_entered DESC';

        $entries = [];
        $result = $db->limitQuery($sql, 0, $filter['limit']);
        while ($row = $db->fetchByAssoc($result)) {
            $entries[] = $row;
        }

        return ['entries' => $entries, 'count' => count($entries)];
    }

    /**
     * the number of calls and tokens between two dates, totalled and per day, per agent and per user, the last 30 days when no dates are given
     * @param string|null $dateStart UTC, db format
     * @param string|null $dateEnd UTC, db format
     * @return array{date_start: string, date_end: string, totals: array, days: array, agents: array, users: array}
     * @throws \Exception when the query fails
     */
    public function getSummary(?string $dateStart, ?string $dateEnd): array
    {
        $timeDate = TimeDate::getInstance();
        $dateEnd = $dateEnd ?: $timeDate->nowDb();
        $dateStart = $dateStart ?: $timeDate->asDb($timeDate->getNow()->sub(new DateInterval('P30D')));

        $db = DBManagerFactory::getInstance();
        $where = $this->buildWhere(['date_start' => $dateStart, 'date_end' => $dateEnd]);
        $result = $db->query('SELECT l.date_entered, l.agent, l.user_id, u.user_name, l.status, l.input_tokens, l.output_tokens, l.cache_read_tokens FROM sysailog l LEFT JOIN users u ON u.id = l.user_id WHERE ' . implode(' AND ', $where));

        $totals = $this->emptyCounters();
        $days = [];
        $agents = [];
        $users = [];
        while ($row = $db->fetchByAssoc($result)) {
            # grouped in php, a date function in the sql would not run on every supported database
            $day = substr($row['date_entered'], 0, 10);
            $days[$day] = $this->addRow($days[$day] ?? $this->emptyCounters(), $row);
            $agents[$row['agent']] = $this->addRow($agents[$row['agent']] ?? $this->emptyCounters(), $row);
            $userKey = (string)$row['user_id'];
            $users[$userKey] = ['user_name' => (string)$row['user_name']] + $this->addRow($users[$userKey] ?? $this->emptyCounters(), $row);
            $totals = $this->addRow($totals, $row);
        }

        ksort($days);
        uasort($agents, fn(array $a, array $b): int => $this->compareTokens($a, $b));
        uasort($users, fn(array $a, array $b): int => $this->compareTokens($a, $b));

        return [
            'date_start' => $dateStart,
            'date_end' => $dateEnd,
            'totals' => $totals,
            'days' => array_map(fn(string $day, array $counters): array => ['day' => $day] + $counters, array_keys($days), $days),
            'agents' => array_map(fn(string $agent, array $counters): array => ['agent' => $agent] + $counters, array_keys($agents), $agents),
            'users' => array_map(fn(string $userId, array $counters): array => ['user_id' => $userId] + $counters, array_keys($users), $users),
        ];
    }

    /**
     * orders two summary groups by their tokens, most first
     * @param array{input_tokens: int, output_tokens: int} $a
     * @param array{input_tokens: int, output_tokens: int} $b
     * @return int
     */
    private function compareTokens(array $a, array $b): int
    {
        return ($b['input_tokens'] + $b['output_tokens']) <=> ($a['input_tokens'] + $a['output_tokens']);
    }

    /**
     * the where conditions of a filter
     * @param array{agent?: string, user_id?: string, status?: string, date_start?: string, date_end?: string} $filter
     * @return string[]
     */
    private function buildWhere(array $filter): array
    {
        $db = DBManagerFactory::getInstance();
        $where = [];

        if (!empty($filter['agent'])) $where[] = "l.agent LIKE '%" . $db->quote($filter['agent']) . "%'";
        if (!empty($filter['user_id'])) $where[] = "l.user_id = '" . $db->quote($filter['user_id']) . "'";
        if (!empty($filter['status'])) $where[] = "l.status = '" . $db->quote($filter['status']) . "'";
        if (!empty($filter['date_start'])) $where[] = "l.date_entered >= '" . $db->quote($filter['date_start']) . "'";
        if (!empty($filter['date_end'])) $where[] = "l.date_entered < '" . $db->quote($filter['date_end']) . "'";

        return $where;
    }

    /**
     * the counters of a summary group before any row is added
     * @return array{calls: int, errors: int, input_tokens: int, output_tokens: int, cache_read_tokens: int}
     */
    private function emptyCounters(): array
    {
        return ['calls' => 0, 'errors' => 0, 'input_tokens' => 0, 'output_tokens' => 0, 'cache_read_tokens' => 0];
    }

    /**
     * the counters of a summary group with one more log row added
     * @param array{calls: int, errors: int, input_tokens: int, output_tokens: int, cache_read_tokens: int} $counters
     * @param array{status: ?string, input_tokens: ?string, output_tokens: ?string, cache_read_tokens: ?string} $row
     * @return array{calls: int, errors: int, input_tokens: int, output_tokens: int, cache_read_tokens: int} the counters, any other key of the given counters is kept
     */
    private function addRow(array $counters, array $row): array
    {
        $counters['calls']++;
        if ($row['status'] === AIRequestLog::STATUS_ERROR) $counters['errors']++;
        $counters['input_tokens'] += (int)$row['input_tokens'];
        $counters['output_tokens'] += (int)$row['output_tokens'];
        $counters['cache_read_tokens'] += (int)$row['cache_read_tokens'];

        return $counters;
    }
}
