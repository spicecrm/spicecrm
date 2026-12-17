<?php
/***** SPICE-HEADER-SPACEHOLDER *****/

namespace SpiceCRM\modules\EmailTrackingActions;

use DeviceDetector\Cache\StaticCache;
use DeviceDetector\DeviceDetector;
use SpiceCRM\includes\SpiceBeans\SpiceBean;
use SpiceCRM\includes\SpiceCache\SpiceCache;
use SpiceCRM\includes\SpiceDictionary\database\DBManagerFactory;

/**
 * reads the browser, the operating system and the kind of device from the user agent of a tracked email action with the device detector of matomo, and tells link scanners from recipients
 */
class EmailTrackingUserAgent
{
    /**
     * the actions logged from a request of the recipient, the only ones that carry a user agent; the others come from the mail provider
     */
    private const REQUEST_ACTIONS = ['link', 'unsubscribe', 'newsletterunsubscribe', 'suppression', 'doubleoptin'];

    /**
     * the device types of the device detector that are reported as smartphone
     */
    private const SMARTPHONE_TYPES = ['smartphone', 'phablet', 'feature phone', 'wearable'];

    /**
     * the parsed user agents of the request, the same few user agents come back for many clicks
     * @var array<string, array{browser: string|null, os: string|null, device: string}>
     */
    private static array $parsed = [];

    /**
     * the cache the device detectors of the request share, without it every detector loads its rule files again
     * @var StaticCache|null
     */
    private static ?StaticCache $cache = null;

    /**
     * the browser with its major version, the operating system with its version and the kind of device of a user agent; a request without user agent, from a bot or from a script library comes from a link scanner, a mail gateway checking the link before it lets the recipient through
     * @param string|null $userAgent
     * @return array{browser: string|null, os: string|null, device: string} the device as desktop, smartphone, tablet or scanner
     */
    public static function parse(?string $userAgent): array
    {
        if (empty($userAgent)) return ['browser' => null, 'os' => null, 'device' => 'scanner'];

        return self::$parsed[$userAgent] ??= self::lookup($userAgent);
    }

    /**
     * true when a request comes from a link scanner and not from the recipient: without user agent, from a bot or from a script library, e.g. a mail gateway checking a link before it lets the recipient through
     * @param string|null $userAgent
     * @return bool
     */
    public static function isScanner(?string $userAgent): bool
    {
        return self::parse($userAgent)['device'] == 'scanner';
    }

    /**
     * the parsed user agent from the cache, parsed and cached when it is new; the device detector takes its time on every user agent and the same ones come back for every email
     * @param string $userAgent
     * @return array{browser: string|null, os: string|null, device: string}
     */
    private static function lookup(string $userAgent): array
    {
        $key = 'spicemarketingengagement_useragent_' . md5($userAgent);
        $cached = SpiceCache::get($key);
        if (is_array($cached)) return $cached;

        $parsed = self::detect($userAgent);
        SpiceCache::set($key, $parsed);

        return $parsed;
    }

    /**
     * runs the device detector on a user agent
     * @param string $userAgent
     * @return array{browser: string|null, os: string|null, device: string}
     */
    private static function detect(string $userAgent): array
    {
        $detector = new DeviceDetector($userAgent);
        $detector->setCache(self::$cache ??= new StaticCache());
        $detector->discardBotInformation();
        $detector->parse();

        if ($detector->isBot() || $detector->getClient('type') == 'library') return ['browser' => null, 'os' => null, 'device' => 'scanner'];

        return [
            'browser' => self::describe($detector->getClient()),
            'os' => self::describe($detector->getOs()),
            'device' => self::toDevice($detector->getDeviceName())
        ];
    }

    /**
     * the name of a browser or an operating system with its major version, null when the device detector does not know it
     * @param array|string|null $detected the client or the operating system as the device detector returns it
     * @return string|null
     */
    private static function describe($detected): ?string
    {
        if (!is_array($detected) || empty($detected['name'])) return null;

        $version = explode('.', (string) ($detected['version'] ?? ''))[0];

        return $version !== '' ? "{$detected['name']} $version" : $detected['name'];
    }

    /**
     * the kind of device for a device type of the device detector: a tablet, a smartphone, or otherwise a desktop
     * @param string $deviceName
     * @return string
     */
    private static function toDevice(string $deviceName): string
    {
        if ($deviceName == 'tablet') return 'tablet';
        if (in_array($deviceName, self::SMARTPHONE_TYPES)) return 'smartphone';

        return 'desktop';
    }

    /**
     * sets what a mail provider reports about the recipient on a tracked action: the user agent with the browser, operating system and device read from it, the ip address and the mail client; nothing for what it does not report
     * @param SpiceBean $trackedAction the tracked action, not saved
     * @param string|null $userAgent
     * @param string|null $ipAddress
     * @param string|null $mailClient
     */
    public static function applyClient(SpiceBean $trackedAction, ?string $userAgent, ?string $ipAddress = null, ?string $mailClient = null): void
    {
        # the column still holds 15 characters, an ipv6 address would fail the insert until the dictionary repair widens it
        if (!empty($ipAddress) && strlen($ipAddress) <= 15) $trackedAction->ip_address = $ipAddress;
        if (!empty($mailClient)) $trackedAction->mail_client = mb_substr($mailClient, 0, 100);
        if (empty($userAgent)) return;

        $parsed = self::parse($userAgent);
        $trackedAction->user_agent = mb_substr($userAgent, 0, 255);
        $trackedAction->browser = $parsed['browser'];
        $trackedAction->operating_system = $parsed['os'];
        $trackedAction->device = $parsed['device'];
    }

    /**
     * writes the browser, operating system and device read from the user agent to the tracked actions of requests that have none yet, the newest first
     * @param int $limit the most actions completed in one run
     * @return int the number of completed actions
     */
    public static function completeTrackingActions(int $limit): int
    {
        $db = DBManagerFactory::getInstance();
        $actions = "'" . implode("', '", self::REQUEST_ACTIONS) . "'";
        $result = $db->limitQuery("SELECT id, user_agent FROM emailtrackingactions WHERE device IS NULL AND deleted = 0 AND action IN ($actions) ORDER BY date_entered DESC", 0, $limit);

        # the same user agents come back for many actions, they are parsed and written once each
        $idsByUserAgent = [];
        while ($row = $db->fetchByAssoc($result)) {
            $idsByUserAgent[(string) $row['user_agent']][] = $row['id'];
        }

        $count = 0;
        foreach ($idsByUserAgent as $userAgent => $ids) {
            $parsed = self::parse($userAgent);
            $values = [];
            foreach (['browser' => $parsed['browser'], 'operating_system' => $parsed['os'], 'device' => $parsed['device']] as $column => $value) {
                $values[] = $column . ' = ' . ($value === null ? 'NULL' : "'{$db->quote($value)}'");
            }
            foreach (array_chunk($ids, 500) as $chunk) {
                $db->query('UPDATE emailtrackingactions SET ' . implode(', ', $values) . " WHERE id IN ('" . implode("', '", $chunk) . "')");
            }
            $count += count($ids);
        }

        return $count;
    }
}
