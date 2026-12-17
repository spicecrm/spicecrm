<?php
/***** SPICE-HEADER-SPACEHOLDER *****/

namespace SpiceCRM\includes\GenerativeAI;

use SpiceCRM\includes\GenerativeAI\agents\AITokenUsage;
use SpiceCRM\includes\authentication\AuthenticationController;
use SpiceCRM\includes\Logger\LoggerManager;
use SpiceCRM\includes\SpiceDictionary\database\DBManagerFactory;
use SpiceCRM\includes\TimeDate;
use SpiceCRM\includes\utils\SpiceUtils;
use Throwable;

/**
 * writes one row per request to an AI provider to sysailog: the agent, the user, the model and the tokens it consumed
 */
class AIRequestLog
{
    /**
     * request type of a single prompt
     */
    public const TYPE_CONTENT = 'content';

    /**
     * request type of a model turn of an agent with tools
     */
    public const TYPE_TOOLS = 'tools';

    /**
     * status of a request the provider answered
     */
    public const STATUS_SUCCESS = 'success';

    /**
     * status of a request that failed
     */
    public const STATUS_ERROR = 'error';

    /**
     * status of a request the user stopped
     */
    public const STATUS_STOPPED = 'stopped';

    /**
     * log mode of a handler that logs every request
     */
    public const LOG_MODE_ALL = 'all';

    /**
     * log mode of a handler that logs the requests of the agents set to be logged
     */
    public const LOG_MODE_AGENT = 'agent';

    /**
     * log mode of a handler that logs no request
     */
    public const LOG_MODE_NONE = 'none';

    /**
     * whether a request is logged: always when the handler logs all requests, never when it logs none, and as set on the agent when the handler leaves it to the agent
     * @param string $logMode the log mode of the handler, one of the LOG_MODE_ constants
     * @param bool $isAgentLogged whether the agent of the request is set to be logged
     * @return bool
     */
    public static function isLogged(string $logMode, bool $isAgentLogged): bool
    {
        return match ($logMode) {
            self::LOG_MODE_NONE => false,
            self::LOG_MODE_AGENT => $isAgentLogged,
            default => true,
        };
    }

    /**
     * writes the log row of one request, a failure to log never reaches the caller
     * @param array{agent: string, handler_id: ?string, model: ?string, request_type: string, usage: AITokenUsage, runtime: int, status: string, error: ?string} $request
     * @return void
     */
    public static function write(array $request): void
    {
        try {
            # the logger connection keeps the row when the request it belongs to is rolled back
            DBManagerFactory::getInstance('spicelogger')->insertQuery('sysailog', [
                'id' => SpiceUtils::createGuid(),
                'date_entered' => TimeDate::getInstance()->nowDb(),
                'user_id' => AuthenticationController::getInstance()->getCurrentUser()?->id,
                'agent' => mb_substr($request['agent'], 0, 150),
                'handler_id' => $request['handler_id'],
                'model' => $request['model'] === null ? null : mb_substr($request['model'], 0, 100),
                'request_type' => $request['request_type'],
                'input_tokens' => $request['usage']->input,
                'output_tokens' => $request['usage']->output,
                'cache_read_tokens' => $request['usage']->cacheRead,
                'runtime' => $request['runtime'],
                'status' => $request['status'],
                'error' => $request['error'],
            ]);
        } catch (Throwable $e) {
            LoggerManager::getLogger()->error('AI request log could not be written: ' . $e->getMessage());
        }
    }
}
