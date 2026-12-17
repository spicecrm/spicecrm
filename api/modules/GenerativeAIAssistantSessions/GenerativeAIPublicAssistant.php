<?php
/***** SPICE-HEADER-SPACEHOLDER *****/

namespace SpiceCRM\modules\GenerativeAIAssistantSessions;

use Psr\Http\Message\ServerRequestInterface as Request;
use SpiceCRM\includes\GenerativeAI\agents\AILabels;
use SpiceCRM\includes\GenerativeAI\agents\AIOrchestrator;
use SpiceCRM\includes\GenerativeAI\agents\AIPromptRepository;
use SpiceCRM\includes\GenerativeAI\agents\AIStreamWriter;
use SpiceCRM\includes\GenerativeAI\agents\AIToolGuard;
use SpiceCRM\includes\GenerativeAI\GenerativeAIFactory;
use SpiceCRM\includes\GenerativeAI\handlers\GenerativeAIHandlerBase;
use SpiceCRM\includes\authentication\AuthenticationController;
use SpiceCRM\includes\ErrorHandlers\BadRequestException;
use SpiceCRM\includes\ErrorHandlers\Exception;
use SpiceCRM\includes\ErrorHandlers\ForbiddenException;
use SpiceCRM\includes\ErrorHandlers\NotFoundException;
use SpiceCRM\includes\ErrorHandlers\TooManyRequestsException;
use SpiceCRM\includes\SpiceBeans\BeanFactory;
use SpiceCRM\includes\Logger\LoggerManager;
use SpiceCRM\includes\Middleware\TransactionMiddleware;
use SpiceCRM\includes\SpiceProofOfWork\SpiceProofOfWork;
use SpiceCRM\includes\SugarObjects\SpiceConfig;
use SpiceCRM\includes\SpiceDictionary\database\DBManagerFactory;
use SpiceCRM\includes\TimeDate;
use SpiceCRM\includes\utils\SpiceUtils;
use SpiceCRM\modules\Emails\Email;
use SpiceCRM\modules\Mailboxes\Mailbox;
use SpiceCRM\modules\SpiceACL\SpiceACL;
use SpiceCRM\modules\Users\User;
use Throwable;
use DateInterval;

/**
 * runs the agents of public assistant prompts for anonymous visitors: as the configured public user, so its ACL decides what the agents can read, in a read only request whose changes are all discarded, so nothing a visitor does is saved; the sessions of a visitor, the hourly counters and the blocks are kept in the store syspublicaistore, which a cache reset does not touch
 */
class GenerativeAIPublicAssistant
{
    /**
     * the config category of the public assistant
     */
    private const CONFIG = 'public_ai_assistant';

    /**
     * seconds a visitor token and the sessions of the visitor live
     */
    private const VISITOR_TTL = 43200;

    /**
     * seconds of the window the message limits count in
     */
    private const LIMIT_WINDOW = 3600;

    /**
     * the ACL actions the public user needs on every allowed module, the agents search (list) and read (view) its records
     */
    private const READ_ACTIONS = ['list', 'view'];

    /**
     * the message of a misconfigured public assistant, the error code tells the cause without exposing the configuration to visitors
     */
    private const MISCONFIGURED_MESSAGE = 'The public assistant is not configured correctly.';

    /**
     * the purpose a visitor token is signed for, so no other signature passes as one
     */
    private const VISITOR_TOKEN_PURPOSE = 'publicaiassistant_visitor';

    /**
     * the owner of the store entries that belong to all visitors, e.g. the total counters
     */
    private const ALL_VISITORS = ['visitor_id' => '*', 'network_key' => '*'];

    /**
     * the store type of the conversation of a visitor
     */
    private const TYPE_SESSION = 'session';

    /**
     * the store type of the hourly message counters
     */
    private const TYPE_MESSAGES = 'messages';

    /**
     * the store type of the hourly token counters
     */
    private const TYPE_TOKENS = 'tokens';

    /**
     * the store type of the marks of the agent runs in progress
     */
    private const TYPE_RUN = 'run';

    /**
     * the store type of a blocked network
     */
    private const TYPE_BAN = 'ban';

    /**
     * the prefix of the store types of the marks of the alerts sent this hour, followed by what is alerted, e.g. alert_ban
     */
    private const ALERT_TYPE_PREFIX = 'alert_';

    /**
     * true if anonymous visitors can use the public assistant: a public user, public prompts and the modules they may use are configured, the system has an encryption passphrase to sign the visitor tokens, and an AI handler exists
     * @return bool
     */
    public static function isActive(): bool
    {
        return self::hasPublicUser()
            && SpiceProofOfWork::hasSecret()
            && !empty(self::getAllowedPrompts())
            && !empty(self::getAllowedModules())
            && GenerativeAIFactory::isActive();
    }

    /**
     * true if a public user is configured (public_ai_assistant.user_name), without one the public assistant api does not exist
     * @return bool
     */
    public static function hasPublicUser(): bool
    {
        return !empty(SpiceConfig::getInstance()->get(self::CONFIG . '.user_name'));
    }

    /**
     * the names of the agent prompts anonymous visitors may use
     * @return string[]
     */
    public static function getAllowedPrompts(): array
    {
        return self::getConfigList('allowed_prompts');
    }

    /**
     * the modules the agents of a public assistant may search and read; nothing is allowed when none are configured
     * @return string[]
     */
    public static function getAllowedModules(): array
    {
        return self::getConfigList('allowed_modules');
    }

    /**
     * a comma separated value of the public assistant config as list
     * @param string $name
     * @return string[]
     */
    private static function getConfigList(string $name): array
    {
        $value = (string)SpiceConfig::getInstance()->get(self::CONFIG . '.' . $name, '');

        return array_values(array_filter(array_map('trim', explode(',', $value))));
    }

    /**
     * a proof of work challenge the visitor solves to get a visitor token, harder for a network that verified often this hour and while all visitors use most of the hourly messages
     * @return array{salt: string, difficulty: int, expires: int, signature: string}
     * @throws \Random\RandomException when no random salt can be generated
     * @throws Exception when the system has no valid encryption passphrase
     * @throws TooManyRequestsException when the network requested too many challenges this hour
     */
    public static function createChallenge(): array
    {
        return SpiceProofOfWork::createChallenge(self::getChallengeDifficulty(self::countChallengeRequest()));
    }

    /**
     * the leading zero bits of a new challenge: public_ai_assistant.pow_difficulty, one more for every 10 challenges and verifications of the network this hour (at most 4 more), and 2 more while all visitors used 80% of public_ai_assistant.max_messages_total this hour
     * @param int $networkRequests the challenges and verifications of the network this hour
     * @return int
     */
    private static function getChallengeDifficulty(int $networkRequests): int
    {
        $config = SpiceConfig::getInstance();
        # a visitor verifies once a day, so a network that verifies often pays twice the work for every further step
        $difficulty = (int)$config->get(self::CONFIG . '.pow_difficulty', 20) + min(4, intdiv($networkRequests, 10));
        $totalMessages = GenerativeAIPublicStore::getCounter(['type' => self::TYPE_MESSAGES] + self::ALL_VISITORS);

        if ($totalMessages >= 0.8 * (int)$config->get(self::CONFIG . '.max_messages_total', 1000)) {
            $difficulty += 2;
        }

        return $difficulty;
    }

    /**
     * a signed token that identifies a new visitor, issued for a solved proof of work challenge
     * @param array{salt?: string, difficulty?: int|string, expires?: int|string, signature?: string} $challenge
     * @param string $nonce
     * @return array{token: string, expires: int}
     * @throws ForbiddenException when the challenge is not solved or was used already
     * @throws Exception when the system has no valid encryption passphrase
     * @throws TooManyRequestsException when the network requested too many verifications this hour
     * @throws \Exception
     */
    public static function issueVisitorToken(array $challenge, string $nonce): array
    {
        self::countChallengeRequest();

        # a solved challenge counts once for all visitors, also when parallel requests or other networks send it
        $isSolved = SpiceProofOfWork::verify($challenge, $nonce) && GenerativeAIPublicStore::addOnce(['type' => 'challenge', 'key' => (string)($challenge['salt'] ?? '')] + self::ALL_VISITORS, SpiceProofOfWork::CHALLENGE_TTL);

        if (!$isSolved) {
            self::recordSuspiciousRequest();
            throw new ForbiddenException('The verification failed, please try again.');
        }

        $payload = ['visitor' => SpiceUtils::createGuid(), 'expires' => time() + self::VISITOR_TTL];
        $encodedPayload = rtrim(strtr(base64_encode(json_encode($payload)), '+/', '-_'), '=');

        return ['token' => $encodedPayload . '.' . SpiceProofOfWork::sign($payload, self::VISITOR_TOKEN_PURPOSE), 'expires' => $payload['expires']];
    }

    /**
     * the visitor id of a valid visitor token
     * @param string $token
     * @return string
     * @throws ForbiddenException when the token is missing, invalid or expired
     * @throws Exception when the system has no valid encryption passphrase
     * @throws \Exception
     */
    public static function getVisitorId(string $token): string
    {
        [$encodedPayload, $signature] = array_pad(explode('.', $token, 2), 2, '');
        $payload = json_decode((string)base64_decode(strtr($encodedPayload, '-_', '+/')), true);

        $isValid = is_array($payload)
            && hash_equals(SpiceProofOfWork::sign($payload, self::VISITOR_TOKEN_PURPOSE), $signature)
            && (int)($payload['expires'] ?? 0) >= time()
            && preg_match('/^[0-9a-f]{8}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{12}$/i', (string)($payload['visitor'] ?? ''));

        if (!$isValid) {
            self::recordSuspiciousRequest();
            throw (new ForbiddenException('The visitor verification expired, please verify again.'))->setErrorCode('invalidVisitorToken');
        }

        return (string)$payload['visitor'];
    }

    /**
     * the entry agent prompt of a public assistant
     * @param string $promptName
     * @return array the prompt row, see AIPromptRepository::get()
     * @throws ForbiddenException when the prompt is not public
     * @throws BadRequestException when the prompt is no agent
     * @throws NotFoundException when the prompt does not exist
     */
    public static function getPublicPrompt(string $promptName): array
    {
        if (!in_array($promptName, self::getAllowedPrompts(), true)) {
            throw new ForbiddenException("The assistant '$promptName' is not public.");
        }

        $prompt = AIPromptRepository::get($promptName);

        if ($prompt['type'] !== AIPromptRepository::TYPE_AGENT) {
            throw new BadRequestException("The prompt '$promptName' is not an agent.");
        }

        return $prompt;
    }

    /**
     * counts a request of the visitor against the hourly limits of messages of the visitor, of its network and of all visitors, and checks the hourly token limits of the visitor and of all visitors; the public user is alerted by email the first time a limit of all visitors is reached in an hour
     * @param string $visitorId
     * @return void
     * @throws TooManyRequestsException when a limit is reached
     * @throws \Exception
     */
    public static function countMessage(string $visitorId): void
    {
        $config = SpiceConfig::getInstance();
        $visitor = ['visitor_id' => $visitorId];
        # the token limits come first, so a request they refuse is not counted as a message
        $limits = [
            [['type' => self::TYPE_TOKENS] + $visitor, (int)$config->get(self::CONFIG . '.max_tokens_per_visitor', 300000)],
            [['type' => self::TYPE_TOKENS] + self::ALL_VISITORS, (int)$config->get(self::CONFIG . '.max_tokens_total', 5000000)],
            [['type' => self::TYPE_MESSAGES] + $visitor, (int)$config->get(self::CONFIG . '.max_messages_per_visitor', 20)],
            [['type' => self::TYPE_MESSAGES] + self::getNetworkOwner(), (int)$config->get(self::CONFIG . '.max_messages_per_ip', 60)],
            [['type' => self::TYPE_MESSAGES] + self::ALL_VISITORS, (int)$config->get(self::CONFIG . '.max_messages_total', 1000)],
        ];

        foreach ($limits as [$counter, $limit]) {
            # the tokens are counted after the run, when its usage is known; a message is counted before it is compared, so parallel requests can not all pass the last free place
            $isOverLimit = $counter['type'] === self::TYPE_TOKENS
                ? GenerativeAIPublicStore::getCounter($counter) >= $limit
                : GenerativeAIPublicStore::addToCounter($counter, 1, self::getSecondsToHourEnd()) > $limit;

            if ($isOverLimit) {
                self::refuseOverLimit($counter, $limit);
            }
        }
    }

    /**
     * refuses a request over a limit: counts it as suspicious for the network and alerts the public user when the limit of all visitors is reached
     * @param array{type: string, visitor_id?: string, network_key?: string} $counter the counter that reached its limit
     * @param int $limit
     * @return never
     * @throws TooManyRequestsException always
     * @throws \Exception
     */
    private static function refuseOverLimit(array $counter, int $limit): never
    {
        self::recordSuspiciousRequest();

        if (($counter['visitor_id'] ?? null) === self::ALL_VISITORS['visitor_id']) {
            $limitName = 'public_ai_assistant.max_' . $counter['type'] . '_total';
            self::sendAlert(['type' => self::ALERT_TYPE_PREFIX . $counter['type']] + self::ALL_VISITORS, "hourly limit $limitName reached", "<p>The public AI assistant reached its hourly limit <b>$limitName</b> of $limit. Visitors are refused until the next hour.</p><p>If this is unexpected, it may be an attack: check the system log and the limits public_ai_assistant.max_messages_total and public_ai_assistant.max_tokens_total.</p>");
        }

        throw (new TooManyRequestsException('You reached the limit of questions for this hour, please try again later.'))->setRetryAfter(self::getSecondsToHourEnd());
    }

    /**
     * counts a challenge or verification request of the network against its hourly limit (public_ai_assistant.max_challenges_per_ip) and returns the requests of the network this hour
     * @return int
     * @throws TooManyRequestsException when the network reached the limit
     * @throws \Exception
     */
    private static function countChallengeRequest(): int
    {
        $limit = (int)SpiceConfig::getInstance()->get(self::CONFIG . '.max_challenges_per_ip', 30);
        $requests = GenerativeAIPublicStore::addToCounter(['type' => 'verifications'] + self::getNetworkOwner(), 1, self::getSecondsToHourEnd());

        if ($requests > $limit) {
            self::recordSuspiciousRequest();
            throw (new TooManyRequestsException('Too many verifications from your network, please try again later.'))->setRetryAfter(self::getSecondsToHourEnd());
        }

        return $requests;
    }

    /**
     * refuses every request of a blocked network, before any other work; deletes the expired entries of the store for every request that is not refused
     * @return void
     * @throws TooManyRequestsException when the network of the visitor is blocked
     * @throws \Exception
     */
    public static function checkNotBlocked(): void
    {
        if (GenerativeAIPublicStore::has(['type' => self::TYPE_BAN] + self::getNetworkOwner())) {
            throw (new TooManyRequestsException('Too many invalid requests from your network, please try again later.'))->setRetryAfter(self::getBanDuration());
        }

        GenerativeAIPublicStore::deleteExpired();
    }

    /**
     * refuses a request a browser sends from a page outside the CRM frontend, so other websites can not offer the assistant on its budget; requests without an Origin header, e.g. of scripts, pass and are limited by the proof of work
     * @param Request $req
     * @return void
     * @throws ForbiddenException when the origin is not public_ai_assistant.allowed_origins, by default the origin of frontend_url
     */
    public static function checkOrigin(Request $req): void
    {
        $origin = self::toOrigin($req->getHeaderLine('Origin'));
        $allowedOrigins = array_filter(array_map(fn(string $url): string => self::toOrigin($url), self::getConfigList('allowed_origins') ?: [(string)SpiceConfig::getInstance()->get('frontend_url', '')]));

        if ($req->getHeaderLine('Origin') === '' || empty($allowedOrigins) || in_array($origin, $allowedOrigins, true)) return;

        LoggerManager::getLogger()->warn("public AI assistant refused a request from the origin $origin");
        throw (new ForbiddenException('The assistant is not available on this website.'))->setErrorCode('originNotAllowed');
    }

    /**
     * the origin of a URL in lower case, e.g. https://www.example.com:8443; an empty string for a URL without scheme or host
     * @param string $url
     * @return string
     */
    private static function toOrigin(string $url): string
    {
        $parts = parse_url(strtolower(trim($url)));
        if (empty($parts['scheme']) || empty($parts['host'])) return '';

        return $parts['scheme'] . '://' . $parts['host'] . (isset($parts['port']) ? ':' . $parts['port'] : '');
    }

    /**
     * marks an agent run in progress until the end of the request, so the runs of a network (public_ai_assistant.max_running_per_ip) and of all visitors (public_ai_assistant.max_running_total) at the same time are limited and can not occupy every PHP worker
     * @param int $maxSeconds the longest a run can take, a run whose request ends without releasing its mark is no longer counted after it
     * @return void
     * @throws TooManyRequestsException when the network or all visitors have the maximum of runs in progress
     * @throws \Exception
     */
    public static function startRun(int $maxSeconds): void
    {
        $config = SpiceConfig::getInstance();
        $run = ['type' => self::TYPE_RUN, 'key' => SpiceUtils::createGuid()] + self::getNetworkOwner();
        GenerativeAIPublicStore::addOnce($run, $maxSeconds);
        # the mark is counted with the others, so parallel requests can not all take the last free place
        $isNetworkBusy = GenerativeAIPublicStore::countEntries(self::TYPE_RUN, self::getNetworkOwner()) > (int)$config->get(self::CONFIG . '.max_running_per_ip', 2);
        $isSystemBusy = !$isNetworkBusy && GenerativeAIPublicStore::countEntries(self::TYPE_RUN) > (int)$config->get(self::CONFIG . '.max_running_total', 10);

        if (!$isNetworkBusy && !$isSystemBusy) {
            # also released when the request is aborted or fails fatally
            register_shutdown_function(fn() => GenerativeAIPublicStore::delete($run));
            return;
        }

        GenerativeAIPublicStore::delete($run);
        if ($isNetworkBusy) self::recordSuspiciousRequest();

        throw (new TooManyRequestsException('The assistant is busy, please try again in a moment.'))->setRetryAfter(30);
    }

    /**
     * counts a suspicious request of the network of the visitor (an invalid token, a failed verification, a request over a limit); at public_ai_assistant.ban_threshold in an hour the network is blocked for public_ai_assistant.ban_duration seconds and the public user is alerted
     * @return void
     * @throws \Exception
     */
    private static function recordSuspiciousRequest(): void
    {
        $network = self::getNetworkOwner();
        $threshold = (int)SpiceConfig::getInstance()->get(self::CONFIG . '.ban_threshold', 30);

        if (GenerativeAIPublicStore::addToCounter(['type' => 'suspicious'] + $network, 1, self::getSecondsToHourEnd()) < $threshold) return;

        if (GenerativeAIPublicStore::addOnce(['type' => self::TYPE_BAN] + $network, self::getBanDuration())) {
            $address = self::getVisitorNetwork();
            $hours = round(self::getBanDuration() / 3600, 1);
            self::sendAlert(['type' => self::ALERT_TYPE_PREFIX . self::TYPE_BAN] + $network, "network $address blocked", "<p>The public AI assistant blocked the network <b>$address</b> for $hours hours: it sent $threshold invalid or refused requests within an hour.</p><p>This usually means an attack or a misbehaving client. Check the system log; if visitors behind a proxy are blocked together, set public_ai_assistant.trusted_proxies.</p>");
        }
    }

    /**
     * seconds a network stays blocked (public_ai_assistant.ban_duration)
     * @return int
     */
    private static function getBanDuration(): int
    {
        return (int)SpiceConfig::getInstance()->get(self::CONFIG . '.ban_duration', 21600);
    }

    /**
     * the network of the visitor as owner of store entries, its address hashed
     * @return array{network_key: string}
     */
    private static function getNetworkOwner(): array
    {
        return ['network_key' => md5(self::getVisitorNetwork())];
    }

    /**
     * adds the tokens a run used to the hourly token counters of the visitor and of all visitors
     * @param string $visitorId
     * @param array{input?: int, output?: int} $usage the token usage of the turn
     * @return void
     */
    private static function countTokens(string $visitorId, array $usage): void
    {
        $tokens = (int)($usage['input'] ?? 0) + (int)($usage['output'] ?? 0);
        if ($tokens <= 0) return;

        GenerativeAIPublicStore::addToCounter(['type' => self::TYPE_TOKENS, 'visitor_id' => $visitorId], $tokens, self::getSecondsToHourEnd());
        GenerativeAIPublicStore::addToCounter(['type' => self::TYPE_TOKENS] + self::ALL_VISITORS, $tokens, self::getSecondsToHourEnd());
    }

    /**
     * the seconds until the end of the current hour, when the hourly counters and alerts expire and the limits start again
     * @return int
     */
    private static function getSecondsToHourEnd(): int
    {
        return self::LIMIT_WINDOW - time() % self::LIMIT_WINDOW;
    }

    /**
     * writes an alert to the log and emails it to the public user, once an hour per alert; a failing email is only logged
     * @param array{type: string, visitor_id?: string, network_key?: string} $alert the store entry that marks the alert as sent, e.g. the ban alert of a network
     * @param string $subject
     * @param string $body HTML text of the email
     * @return void
     */
    private static function sendAlert(array $alert, string $subject, string $body): void
    {
        if (!GenerativeAIPublicStore::addOnce($alert, self::getSecondsToHourEnd())) return;

        LoggerManager::getLogger()->fatal("public AI assistant: $subject");

        try {
            $user = self::getPublicUser();
            $address = (string)($user->email1 ?: $user->user_email);

            if ($address === '') {
                LoggerManager::getLogger()->fatal('public AI assistant: no alert sent, the public user has no email address');
                return;
            }

            $mailbox = Mailbox::getDefaultMailbox();
            /** @var Email $email */
            $email = BeanFactory::getBean('Emails');
            $email->mailbox_id = $mailbox->id;
            $email->name = "Public AI assistant: $subject";
            $email->body = $body;
            $email->addEmailAddress('to', $address);
            $email->addEmailAddress('from', $mailbox->getEmailAddress());
            # sent directly by the mailbox, so the rollback of the read only request does not discard it
            $result = $email->sendEmail();

            if (isset($result['errors'])) {
                LoggerManager::getLogger()->fatal('public AI assistant: the alert could not be sent: ' . json_encode($result['errors']));
            }
        } catch (Throwable $e) {
            LoggerManager::getLogger()->fatal('public AI assistant: the alert could not be sent: ' . $e->getMessage());
        }
    }

    /**
     * the network of the visitor the IP limit counts for: its IPv4 address, or the /64 prefix of its IPv6 address, since one IPv6 connection usually owns a whole /64 block
     * @return string
     */
    private static function getVisitorNetwork(): string
    {
        $address = self::getVisitorIP();

        if (!filter_var($address, FILTER_VALIDATE_IP, FILTER_FLAG_IPV6)) return $address;

        return bin2hex(substr((string)inet_pton($address), 0, 8)) . '::/64';
    }

    /**
     * the IP address of the visitor: the connecting address, or the last forwarded one when the request comes through a trusted proxy (public_ai_assistant.trusted_proxies), so a visitor can not choose its address by a header
     * @return string
     */
    private static function getVisitorIP(): string
    {
        $remoteAddress = (string)($_SERVER['REMOTE_ADDR'] ?? '');
        $forwardedAddresses = array_filter(array_map('trim', explode(',', (string)($_SERVER['HTTP_X_FORWARDED_FOR'] ?? ''))));

        if (empty($forwardedAddresses) || !in_array($remoteAddress, self::getConfigList('trusted_proxies'), true)) {
            return $remoteAddress;
        }

        return (string)end($forwardedAddresses);
    }

    /**
     * switches the request to the public user in read only mode: the ACL of the public user applies and every change of the request is discarded at its end
     * @return void
     * @throws ForbiddenException when the public user does not exist, is inactive or an administrator
     */
    private static function switchToPublicUser(): void
    {
        AuthenticationController::getInstance()->setCurrentUser(self::getPublicUser());
        TransactionMiddleware::setReadOnly();
    }

    /**
     * starts a public agent run: switches to the public user in read only mode, refuses a public user that may change data, restricts the agents to the allowed modules, starts a new session in the language of the browser of the visitor and shortens the waiting for a busy AI provider (public_ai_assistant.max_retry_wait)
     * @param string $language the language of the browser of the visitor, e.g. de-DE or de, a value that is no language code is ignored
     * @return void
     * @throws ForbiddenException when the public user does not exist, is inactive, an administrator, can not read an allowed module or may change its records
     * @throws \Exception when the translations can not be read
     */
    public static function startPublicRequest(string $language): void
    {
        self::switchToPublicUser();
        $systemLanguage = AILabels::resolveLanguage($language);
        if ($systemLanguage !== null) AILabels::setRequestLanguage($systemLanguage);
        self::checkPublicUserRights();
        AIToolGuard::restrictModules(self::getAllowedModules());
        GenerativeAIHandlerBase::limitRetryWait((int)SpiceConfig::getInstance()->get(self::CONFIG . '.max_retry_wait', 30));
    }

    /**
     * ensures the public user can list and view every allowed module but change none of them, so a role granted by mistake neither exposes a write to anonymous visitors nor makes every search silently empty; checked on every request, so a fixed role counts at once
     * @return void
     * @throws ForbiddenException when the public user can not list or view an allowed module (errorCode publicUserNoReadAccess) or may create, edit, delete, import or mass update records of one (errorCode publicUserNotReadOnly)
     */
    private static function checkPublicUserRights(): void
    {
        $unreadableModules = self::getAllowedModulesWhere(fn(array $access): bool => self::countGrantedActions($access, self::READ_ACTIONS) < count(self::READ_ACTIONS));

        if (!empty($unreadableModules)) {
            LoggerManager::getLogger()->fatal('public AI assistant refused: the public user can not list or view ' . implode(', ', $unreadableModules));
            throw (new ForbiddenException(self::MISCONFIGURED_MESSAGE))->setErrorCode('publicUserNoReadAccess');
        }

        $writableModules = self::getAllowedModulesWhere(fn(array $access): bool => self::countGrantedActions($access, ['create', 'edit', 'delete', 'import', 'massupdate']) > 0);

        if (!empty($writableModules)) {
            LoggerManager::getLogger()->fatal('public AI assistant refused: the public user may change records of ' . implode(', ', $writableModules));
            throw (new ForbiddenException(self::MISCONFIGURED_MESSAGE))->setErrorCode('publicUserNotReadOnly');
        }
    }

    /**
     * the allowed modules whose ACL rights of the current user match the condition; the agents can not reach other modules
     * @param callable(array<string, bool>): bool $isMatching gets the rights of a module by ACL action
     * @return string[]
     */
    private static function getAllowedModulesWhere(callable $isMatching): array
    {
        return array_values(array_filter(self::getAllowedModules(), fn(string $module): bool => $isMatching(SpiceACL::getInstance()->getModuleAccess($module))));
    }

    /**
     * how many of the actions the rights grant
     * @param array<string, bool> $access the rights of a module by ACL action
     * @param string[] $actions
     * @return int
     */
    private static function countGrantedActions(array $access, array $actions): int
    {
        return count(array_filter($actions, fn(string $action): bool => !empty($access[$action])));
    }

    /**
     * answers a message of a visitor with the agents of the prompt and keeps the conversation of the visitor, the first answer of a new session deletes the older sessions of the visitor with the prompt; an error is returned as a general message that hides provider and system details
     * @param array{visitorId: string, sessionId: string, promptId: string, messageId: string, message: string} $turn
     * @param Request $req
     * @param AIStreamWriter|null $writer streams the steps when given
     * @return array the answer of the agents, see AIOrchestrator::handleMessage()
     * @throws BadRequestException when the session belongs to another assistant
     * @throws ForbiddenException|NotFoundException|TooManyRequestsException when the request is refused
     * @throws Exception when the agent run fails, with a general message
     */
    public static function answerMessage(array $turn, Request $req, ?AIStreamWriter $writer): array
    {
        try {
            $isNewSession = !GenerativeAIPublicStore::has(self::getSessionEntry($turn['visitorId'], $turn['sessionId']));
            $session = self::loadSession($turn['visitorId'], $turn['sessionId'], $turn['promptId']);
            $savedAt = $session->date_modified;
            $response = (new AIOrchestrator($session, $req, $writer))->handleMessage($turn['messageId'], $turn['message']);
            self::countTokens($turn['visitorId'], (array)($response['usage']['turn'] ?? []));

            # a stopped turn is not saved by the orchestrator, the stop request keeps the conversation instead
            if ($session->date_modified !== $savedAt) {
                self::saveSession($turn['visitorId'], $session);

                # deactivated once the new session is saved, so a failed first answer keeps the previous conversation active
                if ($isNewSession) {
                    self::deactivateOtherSessions($turn['visitorId'], $turn['sessionId'], $turn['promptId']);
                }
            }

            return $response;
        } catch (Throwable $e) {
            throw self::toVisitorError($e);
        }
    }

    /**
     * stops the agents working on a message of a visitor and keeps the message in the conversation; an error is returned as a general message
     * @param array{visitorId: string, sessionId: string, messageId: string, message: string} $turn
     * @param Request $req
     * @return void
     * @throws NotFoundException when the visitor has no such session
     * @throws ForbiddenException|BadRequestException|TooManyRequestsException when the request is refused
     * @throws Exception when the stop fails, with a general message
     */
    public static function stopTurn(array $turn, Request $req): void
    {
        try {
            $session = self::findSession($turn['visitorId'], $turn['sessionId']);

            if (!$session) {
                throw new NotFoundException('The assistant session does not exist.');
            }

            (new AIOrchestrator($session, $req))->stopTurnOf($turn['messageId'], $turn['message']);
            self::saveSession($turn['visitorId'], $session);
        } catch (Throwable $e) {
            throw self::toVisitorError($e);
        }
    }

    /**
     * the error a visitor may see: refusals of the request are kept, any other error is logged and replaced by a general message, so provider and system details stay hidden
     * @param Throwable $error
     * @return Throwable
     */
    private static function toVisitorError(Throwable $error): Throwable
    {
        $isRefusal = $error instanceof ForbiddenException || $error instanceof BadRequestException
            || $error instanceof NotFoundException || $error instanceof TooManyRequestsException;

        if ($isRefusal) return $error;

        LoggerManager::getLogger()->fatal('public AI assistant run failed: ' . $error->getMessage());

        return new Exception('The assistant can not answer at the moment, please try again in a minute.');
    }

    /**
     * the public session the visitor is linked to, a new public session of the public user for the prompt when the visitor has none with this id; it saves through the connection of the store, outside the rolled back transaction of the request
     * @param string $visitorId
     * @param string $sessionId
     * @param string $promptId
     * @return GenerativeAIAssistantSession
     * @throws BadRequestException when the session belongs to another assistant or the id is taken by another session
     * @throws \Exception when the session can not be read
     */
    public static function loadSession(string $visitorId, string $sessionId, string $promptId): GenerativeAIAssistantSession
    {
        $link = GenerativeAIPublicStore::getData(self::getSessionEntry($visitorId, $sessionId));
        if ($link && ($link['prompt_id'] ?? null) !== $promptId) {
            throw new BadRequestException('The session belongs to another assistant.');
        }

        $session = self::retrieveSession($sessionId);
        if ($session && (!$link || empty($session->is_public))) {
            throw new BadRequestException('The session belongs to another assistant.');
        }

        return $session ?? self::createSession($sessionId, $promptId);
    }

    /**
     * the session record with the id through the connection of the store, so it is saved there; null when there is none
     * @param string $sessionId
     * @return GenerativeAIAssistantSession|null
     * @throws \Exception when the session can not be read
     */
    private static function retrieveSession(string $sessionId): ?GenerativeAIAssistantSession
    {
        /** @var GenerativeAIAssistantSession $session */
        $session = BeanFactory::newBean('GenerativeAIAssistantSessions');
        $session->db = GenerativeAIPublicStore::getConnection();

        return $session->retrieve($sessionId) ? $session : null;
    }

    /**
     * a new public session of the public user for the prompt in the language of the visitor, saved through the connection of the store
     * @param string $sessionId
     * @param string $promptId
     * @return GenerativeAIAssistantSession
     * @throws \Exception
     */
    private static function createSession(string $sessionId, string $promptId): GenerativeAIAssistantSession
    {
        /** @var GenerativeAIAssistantSession $session */
        $session = BeanFactory::newBean('GenerativeAIAssistantSessions');
        $session->db = GenerativeAIPublicStore::getConnection();
        $session->id = $sessionId;
        $session->new_with_id = true;
        $session->is_public = 1;
        $session->prompt_id = $promptId;
        $session->assigned_user_id = AuthenticationController::getInstance()->getCurrentUser()->id;
        $session->activesession = 1;
        $session->language = AILabels::getUserLanguage();

        return $session;
    }

    /**
     * the active session of the visitor with the prompt and its conversation as the agents stored it, e.g. to show it again after the page was reloaded; a visitor has one conversation per assistant
     * @param string $visitorId
     * @param string $promptId
     * @return array{sessionId: ?string, messages: array[]} no session id and no messages when the visitor has none
     * @throws \Exception when the store or the session can not be read
     */
    public static function getLatestSession(string $visitorId, string $promptId): array
    {
        foreach (GenerativeAIPublicStore::getDataList(self::TYPE_SESSION, ['visitor_id' => $visitorId]) as $link) {
            if (($link['prompt_id'] ?? null) !== $promptId || empty($link['id'])) continue;

            $session = self::retrieveSession((string)$link['id']);
            if (!$session || empty($session->activesession)) continue;

            $conversation = json_decode(html_entity_decode((string)$session->conversation), true);

            return ['sessionId' => $session->id, 'messages' => is_array($conversation) ? $conversation : []];
        }

        return ['sessionId' => null, 'messages' => []];
    }

    /**
     * deactivates the sessions of the visitor with the prompt other than the given one and removes the links of the visitor to them, a visitor has one active conversation per assistant; the sessions stay until the job deletes them
     * @param string $visitorId
     * @param string $sessionId the session that stays active
     * @param string $promptId
     * @return void
     * @throws \Exception when the store or a session can not be read or saved
     */
    private static function deactivateOtherSessions(string $visitorId, string $sessionId, string $promptId): void
    {
        foreach (GenerativeAIPublicStore::getDataList(self::TYPE_SESSION, ['visitor_id' => $visitorId]) as $link) {
            if (($link['prompt_id'] ?? null) !== $promptId || empty($link['id']) || $link['id'] === $sessionId) continue;

            $session = self::retrieveSession((string)$link['id']);
            if ($session && !empty($session->activesession)) {
                $session->activesession = 0;
                $session->save();
            }

            GenerativeAIPublicStore::delete(self::getSessionEntry($visitorId, (string)$link['id']));
        }
    }

    /**
     * the session the visitor is linked to, null when the visitor has none with this id
     * @param string $visitorId
     * @param string $sessionId
     * @return GenerativeAIAssistantSession|null
     * @throws BadRequestException when the id is taken by another session
     * @throws \Exception when the session can not be read
     */
    public static function findSession(string $visitorId, string $sessionId): ?GenerativeAIAssistantSession
    {
        $link = GenerativeAIPublicStore::getData(self::getSessionEntry($visitorId, $sessionId));
        if (empty($link['prompt_id'])) return null;

        return self::loadSession($visitorId, $sessionId, $link['prompt_id']);
    }

    /**
     * saves the session through the connection of the store and links the visitor to it for the time a visitor token is valid
     * @param string $visitorId
     * @param GenerativeAIAssistantSession $session
     * @return void
     * @throws \Exception when the session can not be saved
     */
    public static function saveSession(string $visitorId, GenerativeAIAssistantSession $session): void
    {
        $session->save();
        GenerativeAIPublicStore::setData(self::getSessionEntry($visitorId, $session->id), ['id' => $session->id, 'prompt_id' => $session->prompt_id], self::VISITOR_TTL);
    }

    /**
     * deletes the public sessions not changed for public_ai_assistant.session_retention_days (default 30), only the scheduler job task deletes public sessions
     * @return void
     * @throws \Exception when the sessions can not be deleted
     */
    public static function deleteExpiredSessions(): void
    {
        $retentionDays = max(1, (int)SpiceConfig::getInstance()->get(self::CONFIG . '.session_retention_days', 30));
        $expiredBefore = TimeDate::getInstance()->getNow()->sub(new DateInterval("P{$retentionDays}D"));
        $db = DBManagerFactory::getInstance();

        $db->query('DELETE FROM generativeaiassistantsessions WHERE is_public = 1 AND date_modified < ' . $db->quoted(TimeDate::getInstance()->asDb($expiredBefore)));
    }

    /**
     * the configured public user
     * @return User
     * @throws ForbiddenException when the user does not exist or is inactive (errorCode publicUserInvalid) or is an administrator (errorCode publicUserIsAdmin)
     */
    private static function getPublicUser(): User
    {
        /** @var User $user */
        $user = BeanFactory::newBean('Users');
        $user = $user->retrieve_by_string_fields(['user_name' => (string)SpiceConfig::getInstance()->get(self::CONFIG . '.user_name')]);

        if (!$user || $user->status !== 'Active') {
            throw (new ForbiddenException(self::MISCONFIGURED_MESSAGE))->setErrorCode('publicUserInvalid');
        }

        # an administrator would bypass the ACL that limits what visitors can read
        if ($user->is_admin) {
            throw (new ForbiddenException(self::MISCONFIGURED_MESSAGE))->setErrorCode('publicUserIsAdmin');
        }

        return $user;
    }

    /**
     * the store entry that links a visitor to a session; owned by the visitor, so another visitor with the same session id never gets it
     * @param string $visitorId
     * @param string $sessionId
     * @return array{type: string, key: string, visitor_id: string}
     */
    private static function getSessionEntry(string $visitorId, string $sessionId): array
    {
        return ['type' => self::TYPE_SESSION, 'key' => $sessionId, 'visitor_id' => $visitorId];
    }
}
