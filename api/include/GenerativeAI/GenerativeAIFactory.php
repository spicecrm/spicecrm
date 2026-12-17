<?php

namespace SpiceCRM\includes\GenerativeAI;

use SpiceCRM\includes\GenerativeAI\handlers\GeminiHandler;
use SpiceCRM\includes\GenerativeAI\handlers\GenerativeAIHandlerBase;
use SpiceCRM\includes\GenerativeAI\handlers\OpenAIHandler;
use SpiceCRM\includes\ErrorHandlers\Exception;
use SpiceCRM\includes\ErrorHandlers\NotFoundException;
use SpiceCRM\includes\SpiceCache\SpiceCache;
use SpiceCRM\includes\SpiceDictionary\database\DBManagerFactory;
use SpiceCRM\includes\utils\SecurityUtils;

class GenerativeAIFactory
{
    /**
     * @var GeminiHandler|OpenAIHandler|mixed service handler instance
     */
    protected ?GenerativeAIHandlerBase $defaultHandlerInstance = null;
    /**
     * service handler instances
     * @var array{GenerativeAIHandlerBase}
     */
    protected array $handlerInstances = [];
    /**
     * @var array stores the ai handlers data
     */
    private array $handlerDefinitions = [];
    /**
     * @var array stores the mcp servers attached to ai handlers, keyed by nothing in particular - filtered by handler_id when building a handler's config
     */
    private array $mcpServerDefinitions = [];
    /**
     * stores the singleton instance of self
     * @var GenerativeAIFactory
     */
    private static self $instance;

    /**
     * initialize a generative AI handler instance
     * @throws Exception
     */
    public static function getInstance(?string $id = null): GenerativeAIHandlerBase
    {
        if (!isset(self::$instance)) {
            self::$instance = new self();
        }

        if (!$id) {
            return self::$instance->defaultHandlerInstance;
        }

        if (!self::$instance->handlerInstances[$id]) {

            $definition = self::$instance->getHandler($id);

            # an assignment to a handler that no longer exists keeps working on the default handler
            if (!$definition) return self::$instance->defaultHandlerInstance;

            self::$instance->handlerInstances[$id] = self::$instance->initHandlerInstance($definition);
        }

        return self::$instance->handlerInstances[$id];
    }

    /**
     * initialize the system default handler or throw an exception if there is no handler defined
     * @throws \Exception
     */
    public function __construct()
    {
        $this->retrieveHandlers();
        $this->retrieveMcpServers();
        $this->defaultHandlerInstance = $this->initDefaultHandlerInstance();
    }

    /**
     * retrieve the handlers from db
     * @return void
     * @throws \Exception
     */
    private function retrieveHandlers(): void
    {
        $handlers = SpiceCache::get('sysaihandlers');

        if ($handlers) {
            $this->handlerDefinitions = $handlers;
            return;
        }

        $db = DBManagerFactory::getInstance();

        $this->handlerDefinitions = $db->fetchAll("SELECT * FROM sysaihandlers") ?: [];

        SpiceCache::set('sysaihandlers', $this->handlerDefinitions);
    }

    /**
     * retrieve the mcp servers attached to ai handlers from db
     * @return void
     * @throws \Exception
     */
    private function retrieveMcpServers(): void
    {
        $mcpServers = SpiceCache::get('sysaimcpservers');

        if ($mcpServers) {
            $this->mcpServerDefinitions = $mcpServers;
            return;
        }

        $db = DBManagerFactory::getInstance();

        $this->mcpServerDefinitions = $db->fetchAll("SELECT * FROM sysaimcpservers") ?: [];

        SpiceCache::set('sysaimcpservers', $this->mcpServerDefinitions);
    }

    /**
     * get the mcp servers attached to a handler; sysaimcpservers itself is handler-agnostic, but this currently shapes rows for the Claude API's mcp_servers field specifically, since ClaudeHandler is the only handler that reads config->mcp_servers today - OpenAI/Gemini/Mistral each need their own incompatible shape (and, for Mistral, a separate connector-registration step) before they could consume these rows too
     * @param string $handlerId
     * @return array
     */
    private function getMcpServersForHandler(string $handlerId): array
    {
        $mcpServers = [];

        foreach ($this->mcpServerDefinitions as $mcpServer) {
            if ($mcpServer['handler_id'] !== $handlerId) continue;

            $mcpServers[] = [
                'type' => $mcpServer['type'],
                'url' => $mcpServer['url'],
                'name' => $mcpServer['name'],
                'authorization_token' => !empty($mcpServer['authorization_token']) ? SecurityUtils::decrypt($mcpServer['authorization_token']) : $mcpServer['authorization_token'],
            ];
        }

        return $mcpServers;
    }

    /**
     * get the handler record with the given id, or the default handler when no id is given
     * @param string|null $id
     * @return array|null
     */
    private function getHandler(?string $id = null): ?array
    {
        foreach ($this->handlerDefinitions as $handler) {
            if ($id ? $handler['id'] == $id : $handler['is_default'] == 1) {
                return $handler;
            }
        }

        return null;
    }

    /**
     * check if the handle class can initialize a default handler instance
     * @return bool
     */
    public static function isActive(): bool
    {
        try {
            self::getInstance();
            return true;
        } catch (\Throwable $_) {
            return false;
        }
    }

    /**
     * initialize the default handler instance for singleton
     * @return GenerativeAIHandlerBase
     * @throws Exception
     * @throws NotFoundException
     */
    private function initDefaultHandlerInstance(): GenerativeAIHandlerBase
    {
        if ($this->defaultHandlerInstance) {
            return $this->defaultHandlerInstance;
        }

        $definition = $this->getHandler();

        if (!$definition) {
            throw new NotFoundException("Generative AI Handler: default handler was not Found");
        }

        return $this->initHandlerInstance($definition);
    }

    /**
     * create a new instance of the handler class
     * @param array $definition
     * @return GenerativeAIHandlerBase
     * @throws Exception
     */
    private function initHandlerInstance(array $definition): GenerativeAIHandlerBase
    {
        $config = json_decode($definition['handler_config']) ?? (object) [];
        # the request log names the handler record a request went through and follows its log mode
        $config->handler_id = $definition['id'];
        $config->log_mode = !empty($definition['log_mode']) ? $definition['log_mode'] : AIRequestLog::LOG_MODE_ALL;
        # pass the api key to the config
        $config->api_key = !empty($definition['api_key']) ? SecurityUtils::decrypt($definition['api_key']) : $definition['api_key'];

        # an empty url keeps the default url of the handler class
        if (!empty($definition['url'])) {
            $config->url = $definition['url'];
        }

        $mcpServers = $this->getMcpServersForHandler($definition['id']);
        if ($mcpServers) {
            $config->mcp_servers = $mcpServers;
        }

        $namespace = "SpiceCRM\\includes\\GenerativeAI\handlers\\{$definition['handler_class']}" ;

        if (!class_exists($namespace)) {
            $namespace = "SpiceCRM\\custom\\includes\\GenerativeAI\handlers\\{$definition['handler_class']}";
        }

        if (!class_exists($namespace)) {
            throw new Exception('Generative AI Misconfiguration.');
        }

        return new $namespace($config);
    }

}