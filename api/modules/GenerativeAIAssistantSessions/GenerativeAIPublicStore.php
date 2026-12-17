<?php
/***** SPICE-HEADER-SPACEHOLDER *****/

namespace SpiceCRM\modules\GenerativeAIAssistantSessions;

use SpiceCRM\includes\SpiceDictionary\database\DBManager;
use SpiceCRM\includes\SpiceDictionary\database\DBManagerFactory;
use SpiceCRM\includes\TimeDate;

/**
 * the temporary data of the public AI assistant (the links of visitors to their sessions, hourly counters, bans, used challenges) in the table syspublicaistore instead of the cache, so a cache reset neither loses sessions nor lifts limits and bans; it writes through its own database connection, which the rollback of the read only public requests does not reach. An entry is addressed by its type, its optional key and its owner (visitor_id for a visitor, network_key for a network, both '*' for an entry of all visitors), e.g. ['type' => 'session', 'key' => $sessionId, 'visitor_id' => $visitorId]; its id is derived from these, so an entry exists only once, also when parallel requests write it. The key is part of the id only, the table keeps the type and the owner
 */
class GenerativeAIPublicStore
{
    /**
     * the name of the own database connection
     */
    private const CONNECTION = 'publicaistore';

    /**
     * the table of the store
     */
    private const TABLE = 'syspublicaistore';

    /**
     * the JSON data of the entry, null when there is none or it expired
     * @param array{type: string, key?: string, visitor_id?: string, network_key?: string} $entry
     * @return array|null
     * @throws \Exception
     */
    public static function getData(array $entry): ?array
    {
        $data = self::getRow($entry)['data'] ?? null;
        $decoded = is_string($data) ? json_decode($data, true) : null;

        return is_array($decoded) ? $decoded : null;
    }

    /**
     * the JSON data of the valid entries of a type and owner, the one that expires last first, e.g. the latest saved sessions of a visitor
     * @param string $type
     * @param array{visitor_id?: string, network_key?: string} $owner
     * @return array[]
     * @throws \Exception
     */
    public static function getDataList(string $type, array $owner): array
    {
        $db = self::getConnection();
        $where = self::getTypeAndOwnerCondition($db, $type, $owner);

        $result = $db->query('SELECT data FROM ' . self::TABLE . " WHERE $where ORDER BY expires DESC");
        $dataList = [];

        while ($row = $db->fetchByAssoc($result)) {
            $decoded = json_decode((string)$row['data'], true);
            if (is_array($decoded)) $dataList[] = $decoded;
        }

        return $dataList;
    }

    /**
     * stores JSON data in the entry for the given seconds, replacing what was there
     * @param array{type: string, key?: string, visitor_id?: string, network_key?: string} $entry
     * @param array $data
     * @param int $ttl seconds the data is kept
     * @return void
     * @throws \Exception
     */
    public static function setData(array $entry, array $data, int $ttl): void
    {
        self::delete($entry);
        self::insert($entry, 0, json_encode($data, JSON_UNESCAPED_UNICODE), $ttl);
    }

    /**
     * the counter of the entry, 0 when there is none or it expired
     * @param array{type: string, key?: string, visitor_id?: string, network_key?: string} $entry
     * @return int
     * @throws \Exception
     */
    public static function getCounter(array $entry): int
    {
        return (int)(self::getRow($entry)['counter'] ?? 0);
    }

    /**
     * raises the counter of the entry in one statement, so parallel requests do not lose counts, and returns it; a missing or expired counter starts at the amount and is kept for the given seconds; the returned value can include raises of parallel requests, never less than this one
     * @param array{type: string, key?: string, visitor_id?: string, network_key?: string} $entry
     * @param int $amount
     * @param int $ttl seconds a new counter is kept
     * @return int
     * @throws \Exception
     */
    public static function addToCounter(array $entry, int $amount, int $ttl): int
    {
        $db = self::getConnection();
        $id = $db->quoted(self::getId($entry));
        $now = $db->quoted(TimeDate::getInstance()->nowDb());
        $result = $db->query('UPDATE ' . self::TABLE . " SET counter = counter + $amount WHERE id = $id AND expires >= $now");

        if ($db->getAffectedRowCount($result) === 0) {
            self::delete($entry);

            # a parallel request may have created the counter meanwhile, then it is raised instead
            if (!self::insert($entry, $amount, null, $ttl)) {
                $db->query('UPDATE ' . self::TABLE . " SET counter = counter + $amount WHERE id = $id");
            }
        }

        return self::getCounter($entry);
    }

    /**
     * stores the entry once for the given seconds; false when it is already stored, also for parallel requests, e.g. for a challenge that was already used
     * @param array{type: string, key?: string, visitor_id?: string, network_key?: string} $entry
     * @param int $ttl
     * @return bool
     * @throws \Exception
     */
    public static function addOnce(array $entry, int $ttl): bool
    {
        if (self::getRow($entry) !== null) return false;

        self::delete($entry);

        return self::insert($entry, 1, null, $ttl);
    }

    /**
     * true if the entry is stored and valid
     * @param array{type: string, key?: string, visitor_id?: string, network_key?: string} $entry
     * @return bool
     * @throws \Exception
     */
    public static function has(array $entry): bool
    {
        return self::getRow($entry) !== null;
    }

    /**
     * the number of valid entries of a type, optionally of one owner only
     * @param string $type
     * @param array{visitor_id?: string, network_key?: string} $owner
     * @return int
     * @throws \Exception
     */
    public static function countEntries(string $type, array $owner = []): int
    {
        $db = self::getConnection();
        $where = self::getTypeAndOwnerCondition($db, $type, $owner);

        $row = $db->fetchByAssoc($db->query('SELECT count(*) entries FROM ' . self::TABLE . " WHERE $where"));

        return (int)($row['entries'] ?? 0);
    }

    /**
     * deletes the entry, also an expired one
     * @param array{type: string, key?: string, visitor_id?: string, network_key?: string} $entry
     * @return void
     * @throws \Exception
     */
    public static function delete(array $entry): void
    {
        $db = self::getConnection();
        $db->query('DELETE FROM ' . self::TABLE . ' WHERE id = ' . $db->quoted(self::getId($entry)));
    }

    /**
     * deletes the expired entries, called by every public request that is not refused
     * @return void
     * @throws \Exception
     */
    public static function deleteExpired(): void
    {
        $db = self::getConnection();
        $db->query('DELETE FROM ' . self::TABLE . ' WHERE expires < ' . $db->quoted(TimeDate::getInstance()->nowDb()));
    }

    /**
     * the condition on the valid entries of a type, of one owner only when an owner is given
     * @param DBManager $db
     * @param string $type
     * @param array{visitor_id?: string, network_key?: string} $owner
     * @return string
     * @throws \Exception
     */
    private static function getTypeAndOwnerCondition(DBManager $db, string $type, array $owner): string
    {
        $conditions = ['store_type = ' . $db->quoted($type), 'expires >= ' . $db->quoted(TimeDate::getInstance()->nowDb())];

        foreach (array_intersect_key($owner, ['visitor_id' => true, 'network_key' => true]) as $column => $value) {
            $conditions[] = "$column = " . $db->quoted($value);
        }

        return implode(' AND ', $conditions);
    }

    /**
     * the valid row of the entry, null when there is none or it expired
     * @param array{type: string, key?: string, visitor_id?: string, network_key?: string} $entry
     * @return array{counter: ?string, data: ?string}|null
     * @throws \Exception
     */
    private static function getRow(array $entry): ?array
    {
        $db = self::getConnection();
        $row = $db->fetchByAssoc($db->query('SELECT counter, data FROM ' . self::TABLE . ' WHERE id = ' . $db->quoted(self::getId($entry)) . ' AND expires >= ' . $db->quoted(TimeDate::getInstance()->nowDb())));

        return is_array($row) ? $row : null;
    }

    /**
     * inserts the entry, false when it exists already
     * @param array{type: string, key?: string, visitor_id?: string, network_key?: string} $entry
     * @param int $counter
     * @param string|null $data
     * @param int $ttl seconds the entry is kept
     * @return bool
     * @throws \Exception
     */
    private static function insert(array $entry, int $counter, ?string $data, int $ttl): bool
    {
        $db = self::getConnection();
        # from the current time, getNow() would return the start of the request, which ends a counter early after a long run
        $expires = TimeDate::getInstance()->fromTimestamp(time() + $ttl);
        $values = [self::getId($entry), $entry['type'], (string)$counter, $data, TimeDate::getInstance()->asDb($expires), $entry['visitor_id'] ?? null, $entry['network_key'] ?? null];
        $quoted = array_map(fn(?string $value): string => $value === null ? 'NULL' : $db->quoted($value), $values);

        # a primary key violation of a parallel insert is expected and not logged
        return (bool)$db->query('INSERT INTO ' . self::TABLE . ' (id, store_type, counter, data, expires, visitor_id, network_key) VALUES (' . implode(', ', $quoted) . ')', false, '', true);
    }

    /**
     * the id of the entry: a hash of its type, key and owner in the form of a GUID
     * @param array{type: string, key?: string, visitor_id?: string, network_key?: string} $entry
     * @return string
     */
    private static function getId(array $entry): string
    {
        $hash = md5(json_encode([$entry['type'], $entry['key'] ?? '', $entry['visitor_id'] ?? '', $entry['network_key'] ?? '']));

        return implode('-', [substr($hash, 0, 8), substr($hash, 8, 4), substr($hash, 12, 4), substr($hash, 16, 4), substr($hash, 20)]);
    }

    /**
     * the own database connection of the store, outside the transaction of the request, e.g. to save the public assistant sessions
     * @return DBManager
     * @throws \Exception
     */
    public static function getConnection(): DBManager
    {
        return DBManagerFactory::getInstance(self::CONNECTION);
    }
}
