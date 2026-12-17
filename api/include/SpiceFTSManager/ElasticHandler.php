<?php
/***** SPICE-HEADER-SPACEHOLDER *****/

namespace SpiceCRM\includes\SpiceFTSManager;

use Exception;
use SpiceCRM\includes\authentication\AuthenticationController;
use SpiceCRM\includes\ErrorHandlers\FTSException;
use SpiceCRM\includes\Logger\APILogEntryHandler;
use SpiceCRM\includes\Logger\LoggerManager;
use SpiceCRM\includes\SpiceBeans\BeanFactory;
use SpiceCRM\includes\SpiceBeans\SpiceModules;
use SpiceCRM\includes\SpiceCache\SpiceCache;
use SpiceCRM\includes\SpiceCurlWrapper\SpiceCurlRequest;
use SpiceCRM\includes\SpiceCurlWrapper\SpiceCurlResponse;
use SpiceCRM\includes\SpiceCurlWrapper\SpiceCurlWrapper;
use SpiceCRM\includes\SpiceDictionary\database\DBManagerFactory;
use SpiceCRM\includes\SugarObjects\SpiceConfig;
use stdClass;

class ElasticHandler
{

    var $indexPrefix;
    var $server;
    var $port;
    var $protocol;
    var $username = '';
    var $password = '';
    var $ssl_verifyhost = 0;
    var $ssl_verifypeer = 0;

    /**
     * seconds a connection attempt to the search server may take, from the fts.connect_timeout config
     */
    private int $connectTimeout = self::DEFAULT_CONNECT_TIMEOUT;

    /**
     * seconds a single request to the search server may take, from the fts.request_timeout config
     */
    private int $requestTimeout = self::DEFAULT_REQUEST_TIMEOUT;

    /**
     * unix timestamp up to which calls are skipped because the server could not be reached, 0 while it answers
     */
    private static int $unreachableUntil = 0;

    var $standardSettings = [
        "analysis" => [
            "filter" => [],
            "tokenizer" => [],
            "analyzer" => []
        ],
        'index' => [
            'max_ngram_diff' => 20,
            'number_of_shards' => 2,
            'number_of_replicas' => 1
        ]
    ];

    var $attachmentPipeline = [
        "name" => 'spiceattachment_pipeline',
        "definition" => [
            "description" => "Extracts the text of the file of a spiceattachment",
            "processors" => [
                [
                    "attachment" => [
                        "field" => SpiceFTSAttachmentsHandler::FILE_CONTENT_FIELD,
                        "target_field" => self::ATTACHMENT_EXTRACT_OBJECT,
                        "indexed_chars" => -1,
                        "ignore_missing" => true,
                        "properties" => [
                            SpiceFTSAttachmentsHandler::CONTENT_FIELD,
                            SpiceFTSAttachmentsHandler::TITLE_FIELD,
                            SpiceFTSAttachmentsHandler::AUTHOR_FIELD,
                            SpiceFTSAttachmentsHandler::CONTENT_TYPE_FIELD,
                            SpiceFTSAttachmentsHandler::CONTENT_LENGTH_FIELD,
                            SpiceFTSAttachmentsHandler::DATE_FIELD,
                            SpiceFTSAttachmentsHandler::LANGUAGE_FIELD
                        ]
                    ]
                ],
                # one document holds one file, so everything the extraction yields is lifted onto the document itself
                ['rename' => ['field' => self::ATTACHMENT_EXTRACT_OBJECT . '.' . SpiceFTSAttachmentsHandler::CONTENT_FIELD, 'target_field' => SpiceFTSAttachmentsHandler::CONTENT_FIELD, 'ignore_missing' => true]],
                ['rename' => ['field' => self::ATTACHMENT_EXTRACT_OBJECT . '.' . SpiceFTSAttachmentsHandler::TITLE_FIELD, 'target_field' => SpiceFTSAttachmentsHandler::TITLE_FIELD, 'ignore_missing' => true]],
                ['rename' => ['field' => self::ATTACHMENT_EXTRACT_OBJECT . '.' . SpiceFTSAttachmentsHandler::AUTHOR_FIELD, 'target_field' => SpiceFTSAttachmentsHandler::AUTHOR_FIELD, 'ignore_missing' => true]],
                ['rename' => ['field' => self::ATTACHMENT_EXTRACT_OBJECT . '.' . SpiceFTSAttachmentsHandler::CONTENT_TYPE_FIELD, 'target_field' => SpiceFTSAttachmentsHandler::CONTENT_TYPE_FIELD, 'ignore_missing' => true]],
                ['rename' => ['field' => self::ATTACHMENT_EXTRACT_OBJECT . '.' . SpiceFTSAttachmentsHandler::CONTENT_LENGTH_FIELD, 'target_field' => SpiceFTSAttachmentsHandler::CONTENT_LENGTH_FIELD, 'ignore_missing' => true]],
                ['rename' => ['field' => self::ATTACHMENT_EXTRACT_OBJECT . '.' . SpiceFTSAttachmentsHandler::DATE_FIELD, 'target_field' => SpiceFTSAttachmentsHandler::DATE_FIELD, 'ignore_missing' => true]],
                ['rename' => ['field' => self::ATTACHMENT_EXTRACT_OBJECT . '.' . SpiceFTSAttachmentsHandler::LANGUAGE_FIELD, 'target_field' => SpiceFTSAttachmentsHandler::LANGUAGE_FIELD, 'ignore_missing' => true]],
                # the extract object is empty once its fields are lifted out and the file itself is not stored
                ['remove' => ['field' => [self::ATTACHMENT_EXTRACT_OBJECT, SpiceFTSAttachmentsHandler::FILE_CONTENT_FIELD], 'ignore_missing' => true]]
            ]
        ]
    ];

    /**
     * the object the attachment processor extracts into before its fields are lifted onto the document
     */
    const ATTACHMENT_EXTRACT_OBJECT = 'attachment';

    private string $logTable = 'sysapilog';

    /**
     * seconds a connection attempt to the search server may take before it is given up on
     */
    const DEFAULT_CONNECT_TIMEOUT = 2;

    /**
     * seconds a single request to the search server may take before it is given up on
     */
    const DEFAULT_REQUEST_TIMEOUT = 120;

    /**
     * seconds every further call is skipped for once a connection to the server could not be established
     */
    const UNREACHABLE_BACKOFF = 60;

    /**
     * Elastic server health status options.
     */
    const ELASTIC_HEALTH_RED    = 'red';
    const ELASTIC_HEALTH_YELLOW = 'yellow';
    const ELASTIC_HEALTH_GREEN  = 'green';

    function __construct()
    {
        $this->server = SpiceConfig::getInstance()->config['fts']['server'];

        $this->port = SpiceConfig::getInstance()->config['fts']['port'];
        $this->indexPrefix = SpiceConfig::getInstance()->config['fts']['prefix'];

        if (!empty(SpiceConfig::getInstance()->get('fts.log_table'))) {
            $this->logTable = SpiceConfig::getInstance()->get('fts.log_table');
        }

        if (AuthenticationController::getInstance()->systemtenantid) {
            $this->indexPrefix .= AuthenticationController::getInstance()->systemtenantid . '_';
        }

        if (isset(SpiceConfig::getInstance()->config['fts']['protocol'])) {
            $this->protocol = SpiceConfig::getInstance()->config['fts']['protocol'];
        }

        if (SpiceConfig::getInstance()->config['fts']['https']) $this->protocol = 'https';

        if (SpiceConfig::getInstance()->config['fts']['ssl_verify']) {
            $this->ssl_verifyhost = 1;
            $this->ssl_verifypeer = 1;
        }

        if (isset(SpiceConfig::getInstance()->config['fts']['number_of_shards'])) {
            $this->standardSettings['index']['number_of_shards'] = SpiceConfig::getInstance()->config['fts']['number_of_shards'];
        }
        if (isset(SpiceConfig::getInstance()->config['fts']['number_of_replicas'])) {
            $this->standardSettings['index']['number_of_replicas'] = SpiceConfig::getInstance()->config['fts']['number_of_replicas'];
        }
        if (isset(SpiceConfig::getInstance()->config['fts']['max_ngram'])) {
            $this->standardSettings['index']['max_ngram_diff'] = SpiceConfig::getInstance()->config['fts']['max_ngram'];
        }

        $this->username = SpiceConfig::getInstance()->config['fts']['username'];
        $this->password = SpiceConfig::getInstance()->config['fts']['password'];

        if ((int)SpiceConfig::getInstance()->get('fts.connect_timeout') > 0) {
            $this->connectTimeout = (int)SpiceConfig::getInstance()->get('fts.connect_timeout');
        }

        if ((int)SpiceConfig::getInstance()->get('fts.request_timeout') > 0) {
            $this->requestTimeout = (int)SpiceConfig::getInstance()->get('fts.request_timeout');
        }

        // get the elastic version - only themajor number is important
        //$version = $this->getVersion();
        //$this->version = substr($version, 0, 1);

        $this->buildSettings();
    }

    /**
     * returns the current elastic version
     */
    function getVersion()
    {
        $cached = SpiceCache::get('elastic');
        if(!$cached ) {
            $cached = $this->query('GET', '')->getJsonResponseWithoutHeader(false);
            SpiceCache::set('elastic', $cached);
        }
        return $cached->version->number;
    }

    /**
     * runs a query and returns the decoded response, guaranteeing an array
     *
     * getJsonResponseWithoutHeader() hands back the raw body when elastic did not answer with json, which
     * every caller that indexes into the result would other wise hit as a type error
     *
     * @param string $method
     * @param string $url
     * @param array|null $params
     * @param array|null $body
     * @throws Exception
     */
    public function queryArray(string $method, string $url, ?array $params = [], ?array $body = []): array
    {
        $content = $this->query($method, $url, $params, $body)->getJsonResponseWithoutHeader();

        if (!is_array($content)) {
            LoggerManager::getLogger()->error("elastic: no json response for $method $url");
            return [];
        }

        return $content;
    }

    /**
     * returns the current status of the elastic cluster
     */
    function getStatus()
    {
        return $this->queryArray('GET', '');
    }

    /**
     * returns key facts about the search engine the handler talks to: cluster name, distribution, version and endpoint
     *
     * @return array{name: string, node: string, type: string, version: string, server: string, prefix: string}
     */
    public function getDetails(): array
    {
        $status = $this->getStatus();

        return [
            'name' => $status['cluster_name'] ?? '',
            # the root document's name field is the node that answered, not the cluster
            'node' => $status['name'] ?? '',
            # opensearch identifies itself through version.distribution, elasticsearch leaves that field out
            'type' => $status['version']['distribution'] ?? ($status ? 'elasticsearch' : ''),
            'version' => $status['version']['number'] ?? '',
            'server' => $this->server ? "{$this->protocol}://{$this->server}:{$this->port}" : '',
            'prefix' => (string) $this->indexPrefix
        ];
    }

    /**
     * returns the module for the hit, which is kept in the document source as _module
     *
     * @param $hit
     * @return mixed
     */
    function getHitModule($hit)
    {
        return $hit['_source']['_module'];
    }

    /**
     * returns the total number of hits for a query response
     *
     * @param $queryResponse Array
     * @return mixed
     */
    public function getHitsTotalValue($queryResponse)
    {
        return $queryResponse['hits']['total']['value'] ?: 0;
    }

    /**
     * builds the settings based ont eh various files defined
     */
    function buildSettings()
    {
        $elasticAnalyzers = [];
        if (file_exists('custom/include/SpiceFTSManager/analyzers/spice_analyzers.php'))
            include 'custom/include/SpiceFTSManager/analyzers/spice_analyzers.php';
        else
            include 'include/SpiceFTSManager/analyzers/spice_analyzers.php';
        $this->standardSettings['analysis']['analyzer'] = $elasticAnalyzers;

        $elasticNormalizers = [];
        if (file_exists('custom/include/SpiceFTSManager/normalizers/spice_normalizers.php'))
            include 'custom/include/SpiceFTSManager/normalizers/spice_normalizers.php';
        else
            include 'include/SpiceFTSManager/normalizers/spice_normalizers.php';
        $this->standardSettings['analysis']['normalizer'] = $elasticNormalizers;


        $elasticTokenizers = [];
        if (file_exists('custom/include/SpiceFTSManager/tokenizers/spice_tokenizers.php'))
            include 'custom/include/SpiceFTSManager/tokenizers/spice_tokenizers.php';
        else
            include 'include/SpiceFTSManager/tokenizers/spice_tokenizers.php';
        $this->standardSettings['analysis']['tokenizer'] = $elasticTokenizers;

        $elasticFilters = [];
        if (file_exists('custom/include/SpiceFTSManager/filters/spice_filters.php'))
            include 'custom/include/SpiceFTSManager/filters/spice_filters.php';
        else
            include 'include/SpiceFTSManager/filters/spice_filters.php';
        $this->standardSettings['analysis']['filter'] = $elasticFilters;

        $elasticCharFilters = [];
        if (file_exists('custom/include/SpiceFTSManager/charfilters/spice_charfilters.php'))
            include 'custom/include/SpiceFTSManager/charfilters/spice_charfilters.php';
        else
            include 'include/SpiceFTSManager/charfilters/spice_charfilters.php';
        $this->standardSettings['analysis']['char_filter'] = $elasticCharFilters;

    }

    /**
     * deletes the module indexes of the current prefix, or only those without documents, and leaves the attachments index alone
     * @param bool $emptyOnly
     * @return string[] the lowercased module names of the deleted indexes
     * @throws Exception when elastic cannot be queried
     */
    public function deleteAllIndexes(bool $emptyOnly = false): array
    {
        $deletedModules = [];
        $response = $this->queryArray('GET', $this->indexPrefix . '*');
        foreach ($response as $index => $data) {
            # the attachments index holds the extracted file content of every module, so it is not tied to
            # the module indexes being rebuilt
            if ($index == $this->indexPrefix . SpiceFTSAttachmentsHandler::INDEX_MODULE) {
                continue;
            }

            if ($emptyOnly) {
                $stats = $this->queryArray('GET', $index . '/_stats');
                if ($stats['_all']['total']['docs']['count'] > 0) {
                    continue;
                }
            }
            $this->query('DELETE', $index);
            $deletedModules[] = substr($index, strlen($this->indexPrefix));
        }
        return $deletedModules;
    }

    /**
     * Returns the stats for the index with the current prefix.
     *
     * @return array|bool|string
     * @throws Exception
     */
    function getStats()
    {
        $db = DBManagerFactory::getInstance();
        $response = $this->queryArray('GET', $this->indexPrefix . '*/_stats');
        $response['_prefix'] = $this->indexPrefix;

        // Determine the db table names
        $dbTables = [];
        foreach (SpiceModules::getInstance()->modules as $moduleName => $v) {
            $dbTables[strtolower($moduleName)] = BeanFactory::getBean($moduleName)->_tablename;
        }

        // get the indexing stats
        foreach ($response['indices'] as $index => $data) {
            # the attachments index holds files instead of the records of a module, so it has no table to count
            if ($index == $this->indexPrefix . SpiceFTSAttachmentsHandler::INDEX_MODULE) {
                continue;
            }

            $table = $dbTables[str_replace($response['_prefix'], '', $index)];
            if (!empty($table)) {
                $erroneousFixedDate = SpiceFTSHandler::ERRONEOUS_FIXED_DATE;
                $erroneous = $db->getOne("SELECT count(id) totalcount FROM $table WHERE date_indexed = '$erroneousFixedDate'");
                $count = $db->fetchOne("SELECT count(id) totalcount FROM $table WHERE deleted = 0");
                $unindexed = $db->fetchOne("SELECT count(id) totalcount FROM $table WHERE " . SpiceFTSHandler::getSelectQueryWhere());
                $response['indexed'][$index] = [
                    'count' => $count['totalcount'],
                    'unindexed' => $unindexed['totalcount'],
                    'erroneous' => $erroneous
                ];
            } else {
                LoggerManager::getLogger()->error('Trying to get status for index ' . $index . ' for which sysmodules/syscustommodules definition does not exist. Please check sysmodules/syscustommodules table and your FTS Setup.');
            }
        }

        return $response;
    }


    /**
     * returns the settings for the index with the current prefix
     *
     * @return mixed
     */
    function getSettings()
    {
        $response = $this->queryArray('GET', $this->indexPrefix . '*/_settings');
        $response['_prefix'] = $this->indexPrefix;
        return $response;
    }

    /**
     * Returns the settings for the index with the current prefix.
     *
     * @return array|bool|string
     * @throws Exception
     */
    function unblock()
    {
        $response = $this->queryArray(
            method: 'PUT',
            url: $this->indexPrefix . '*/_settings',
            body: ['index.blocks.read_only_allow_delete' => null]
        );
        $response['_prefix'] = $this->indexPrefix;
        return $response;
    }


    /**
     * Index a document - create or update.
     *
     * @param $module
     * @param $data
     * @return bool|string
     * @throws Exception
     */
    public function document_index($module, $data)
    {
        // determein if we send the wait_for param .. for activity stream
        $params = [];
        $indexSettings = SpiceFTSUtils::getBeanIndexSettings($module);
        if ($indexSettings['waitfor']) {
            $params['refresh'] = 'wait_for';
        }
        return $this->query(
            method: 'POST',
            url: $this->indexPrefix . strtolower($module) . '/_doc/' . $data['id'],
            params: $params,
            body: $data
        )->getRawResponseWithoutHeader();
    }

    /**
     * Delete a document from the index.
     *
     * @param $module
     * @param $id
     * @return bool|string
     * @throws Exception
     */
    public function document_delete($module, $id)
    {
        $params = [];
        $indexSettings = SpiceFTSUtils::getBeanIndexSettings($module);
        if ($indexSettings['waitfor']) {
            $params['refresh'] = 'wait_for';
        }

        return $this->query(
            method: 'DELETE',
            url: $this->indexPrefix . strtolower($module) . '/_doc/' . $id,
            params: $params
        )->getRawResponseWithoutHeader();
    }

    function searchModule($module, $queryParam, $size = 25, $from = 0)
    {
        $response = $this->queryArray('POST', $this->indexPrefix . strtolower($module) . '/_search', $this->searchParams([$module]), $queryParam);
        return $response;
    }

    function searchModules($modules, $queryParam, $size = 25, $from = 0)
    {
        $modString = '';
        foreach ($modules as $module) {
            if ($modString !== '') $modString .= ',';
            $modString .= $this->indexPrefix . strtolower($module);
        }

        $response = $this->queryArray('POST', $modString . '/_search', $this->searchParams($modules), $queryParam);
        return $response;
    }

    /**
     * the url parameters a search of the given modules needs. A runtime field reads the clock inside its script,
     * which elastic cannot see, so it holds such a request eligible for the shard request cache and would serve
     * yesterday's buckets for an aggregation only request. Opting those searches out keeps the level honest.
     * @param array $modules
     * @return array
     */
    private function searchParams(array $modules): array
    {
        foreach ($modules as $module) {
            if (!empty($this->getRuntimeFields($module))) return ['request_cache' => 'false'];
        }

        return [];
    }


    /**
     * returns the documents of all indexes whose field holds the value, with the module of each hit only
     * @param string $filterfield
     * @param string $filtervalue
     * @param int $size the maximum number of hits, by default the largest page elastic returns without paging
     * @return array|null
     */
    public function filter($filterfield, $filtervalue, int $size = 10000)
    {
        return $this->queryArray(
            method: 'POST',
            url: $this->indexPrefix . '*/_search',
            body: [
                # without a size elastic returns 10 hits, so a record with more dependents would reindex only some of them
                'size' => $size,
                '_source' => ['_module'],
                'query' => [
                    'bool' => [
                        'filter' => [
                            'term' => [
                                $filterfield => $filtervalue
                            ]
                        ]
                    ]
                ]
            ]
        );
    }

    function createIndex()
    {
        $response = $this->query('PUT', '', [], ['settings' => $this->standardSettings])->getRawResponseWithoutHeader();
        return $response;
    }


    /**
     * Checks the index and returns true or false if the index xists or does not exist.
     *
     * @param $module
     * @param $force
     * @return bool
     * @throws Exception
     */
    function checkIndex($module, $force = false)
    {
        $response = $this->query('GET', $this->indexPrefix . strtolower($module))->getJsonResponseWithoutHeader(false);
        return $response && !$response->error;
    }

    function deleteIndex($module)
    {
        $response = $this->query('DELETE', $this->indexPrefix . strtolower($module))->getRawResponseWithoutHeader();
        return $response;
    }


    /**
     * checks if the attachment piepline is defined and if not defines it
     *
     * @return void
     */
    public function attachmentPipelineCheck()
    {
        $exists = $this->query('GET', "_ingest/pipeline/{$this->attachmentPipeline['name']}")->getJsonResponseWithoutHeader(false);
        if ($exists && $exists->{$this->attachmentPipeline['name']}) return;
        $this->attachmnentPipelinePut();
    }

    /**
     * puts the attachment pipeline
     *
     * @return void
     */
    private function attachmnentPipelinePut()
    {
        $this->query('PUT', "_ingest/pipeline/{$this->attachmentPipeline['name']}", [], $this->attachmentPipeline['definition']);
    }

    /**
     * deletes the attachment pipeline, so a changed definition is written again on the next check
     *
     * @return void
     */
    public function attachmentPipelineDelete()
    {
        $this->query('DELETE', "_ingest/pipeline/{$this->attachmentPipeline['name']}");
    }

    /**
     * Puts the mapping for a module and creates the index.
     * contains elastic 6 compatibility .. to be removed in future version
     *
     * @param $module
     * @param $properties
     * @return bool|string
     * @throws Exception
     */
    public function putMapping($module, $properties)
    {
        $mapping = [
            # the acl object is mapped without properties, so its fields need a template to be typed correctly
            'dynamic_templates' => SpiceFTSACLHandler::getMappingDynamicTemplates(),
            'properties' => $properties
        ];

        $runtimeFields = $this->getRuntimeFields($module);

        if (!empty($runtimeFields)) $mapping['runtime'] = $runtimeFields;
        $response = $this->query('PUT', SpiceFTSUtils::getIndexNameForModule($module), [], [
                'settings' => $this->standardSettings,
                'mappings' => $mapping
            ]
        )->getRawResponseWithoutHeader();
        return $response;
    }

    /**
     * the elasticsearch runtime fields of a module, taken from the indexed fields that carry a runtimescript.
     * Such a field holds no value in the document, elastic derives it per query from the script, so it can be
     * searched, sorted, filtered and aggregated like an ordinary field while never ageing the way a stored copy
     * would. The script is maintained on the field itself, next to everything else about how it is indexed.
     * @param string $module
     * @return array
     */
    private function getRuntimeFields(string $module): array
    {
        $runtimeFields = [];

        foreach ($this->getIndexFields($module) as $indexField) {

            if (empty($indexField['runtimefield']) || empty($indexField['runtimescript'])) continue;

            $runtimeFields[$indexField['indexfieldname']] = [
                'type' => $indexField['indextype'] ?: 'keyword',
                'script' => ['source' => html_entity_decode($indexField['runtimescript'])]
            ];
        }

        return $runtimeFields;
    }

    /**
     * the indexed fields a module declares, an empty array while it has no index configuration at all
     * @param string $module
     * @return array
     */
    private function getIndexFields(string $module): array
    {
        $ftsFields = SpiceFTSHandler::getInstance()->modules[$module]['ftsfields'] ?? null;

        if (empty($ftsFields)) return [];

        $ftsFields = json_decode(html_entity_decode($ftsFields), true);

        return is_array($ftsFields) ? $ftsFields : [];
    }

    private function buildUrl($url = '', $params = [])
    {
        // build the basic URL
        $cURL = $this->protocol . '://' . $this->server . ':' . $this->port;

        // add the add url
        if (!empty($url)) $cURL .= '/' . $url;

        // build with params
        if (!empty($params)) {
            if (substr($cURL, -1) != '?')
                $cURL .= '?';
            $cURL .= http_build_query($params);
        }

        return $cURL;
    }

    /**
     * @param $method
     * @param $data
     * @param $contenttype
     * @return array
     * @deprecated
     */
    private function buildOptions($method, $data, $contenttype = 'application/json')
    {
        $curlOptions = [
            CURLOPT_CUSTOMREQUEST => $method,
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_POSTFIELDS => $data,
            CURLOPT_SSL_VERIFYHOST => $this->ssl_verifyhost,
            CURLOPT_SSL_VERIFYPEER => $this->ssl_verifypeer,
            CURLOPT_HEADER => 1,
            CURLOPT_HTTPHEADER => [
                "Content-Type: $contenttype",
                'Content-Length: ' . strlen($data)
            ]
        ];

        // if we have auth data add it to the request
        if ($this->username && $this->password) {
            $curlOptions[CURLOPT_USERPWD] = "{$this->username}:{$this->password}";
        }

        return $curlOptions;
    }

    /**
     * true while no connection to the server could be established recently, so a call returns right away instead of
     * waiting out the connect timeout again
     *
     * @return bool
     */
    private function isUnreachable(): bool
    {
        return self::$unreachableUntil > time();
    }

    /**
     * puts the handler on hold for UNREACHABLE_BACKOFF seconds when the connection could not be established at all
     *
     * a login walks every fts module to check its index, so without this each of those calls would wait out a connect
     * timeout of its own while the server is down. only a failed connection counts - a request that timed out after
     * connecting says the server is there and merely slow, which must not black out the searches that follow
     *
     * @param SpiceCurlResponse $response
     * @return void
     */
    private function trackReachability(SpiceCurlResponse $response): void
    {
        $info = $response->getInfo();
        $connectTime = is_array($info) ? (float)($info['connect_time'] ?? 0) : 0;

        if ($response->getHttpCode() > 0 || $connectTime > 0) {
            self::$unreachableUntil = 0;
            return;
        }

        self::$unreachableUntil = time() + self::UNREACHABLE_BACKOFF;

        LoggerManager::getLogger()->error(
            "elastic: no connection to {$this->protocol}://{$this->server}:{$this->port}, skipping search server calls for "
            . self::UNREACHABLE_BACKOFF . ' seconds: ' . $response->getErrors()
        );
    }

    /**
     * Executes the query on the elastic index.
     *
     * @param string $method
     * @param string $url
     * @param array|null $params null is accepted and treated as no query parameters
     * @param array|null $body null is accepted and treated as no body
     * @param bool $forceObject
     * @return SpiceCurlResponse
     * @throws Exception
     */
    public function query(string $method, string $url, ?array $params = [], ?array $body = [], bool $forceObject = false): SpiceCurlResponse
    {
        # if we have no server or port do nothing - every caller chains a getter on the result,
        # so hand back an empty response carrying the reason rather than a bare false
        if (!$this->server || !$this->port) {
            return new SpiceCurlResponse('', 'elasticsearch server or port is not configured', []);
        }

        if ($this->isUnreachable()) {
            return new SpiceCurlResponse('', 'no connection to the elasticsearch server', []);
        }

        # callers have historically passed null for either of these to mean "none"
        $params = $params ?? [];
        $body = $body ?? [];

        $logEntryHandler = new APILogEntryHandler();

        $request = SpiceCurlWrapper::newRequest($this->buildUrl($url, $params), $method)
                    ->setRouteAlias('elasticsearch')
                    ->setPostFields($body)
                    ->setRawOption(CURLOPT_SSL_VERIFYPEER, $this->ssl_verifypeer)
                    ->setRawOption(CURLOPT_SSL_VERIFYHOST, $this->ssl_verifyhost)
                    ->setRawOption(CURLOPT_HEADER, 1)
                    ->setRawOption(CURLOPT_CONNECTTIMEOUT, $this->connectTimeout)
                    ->setRawOption(CURLOPT_TIMEOUT, $this->requestTimeout)
                    ->forceContentLength()
                    ->disableLogger();

        if ($this->username && $this->password) {
            $request->setRawOption(CURLOPT_USERPWD, "{$this->username}:{$this->password}");
        }

        if ($forceObject) {
            $request->forceJsonObject();
        }

        if (in_array(SpiceConfig::getInstance()->config['fts']['loglevel'], ['1', '2'])) {
            $logEntryHandler->generateOutgoingLogEntryByRequest($request);
        }

        $response = $request->send();
        $this->trackReachability($response);

        # a non json body decodes to the raw string, which must not reach the array access below
        $content = $response->getJsonResponseWithoutHeader();
        if (!is_array($content)) $content = [];

        if (SpiceConfig::getInstance()->config['fts']['loglevel'] == '2' ||
            (SpiceConfig::getInstance()->config['fts']['loglevel'] == '1' && ($content['status'] ?? 0) > 0)) {
            $logEntryHandler->updateOutgoingLogEntryByResponse($response);
            $logEntryHandler->writeOutogingLogEntry();
        }

        return $response; // WARNING change all the usages.
    }

    /**
     * Executes bulk elastic query.
     *
     * @param array $lines
     * @param array $params
     * @return stdClass
     * @throws Exception
     */
    public function bulk(array $lines = [], array $params = []): stdClass
    {
        if ($this->isUnreachable()) {
            return new stdClass();
        }

        $logEntryHandler = new APILogEntryHandler();

        $request = SpiceCurlWrapper::postRequest($this->buildUrl('_bulk', $params))
                    ->setRouteAlias('/elasticsearch/_bulk')
                    ->setRawOption(CURLOPT_POSTFIELDS, implode("\n", $lines) . "\n")
                    ->setRawOption(CURLOPT_SSL_VERIFYPEER, $this->ssl_verifypeer)
                    ->setRawOption(CURLOPT_SSL_VERIFYHOST, $this->ssl_verifyhost)
                    ->setRawOption(CURLOPT_HEADER, 1)
                    ->setRawOption(CURLOPT_CONNECTTIMEOUT, $this->connectTimeout)
                    ->setHeaderOption(SpiceCurlRequest::HEADER_CONTENT_TYPE, 'application/x-ndjson')
                    ->forceContentLength()
                    ->disableLogger();

        // if we have auth data add it to the request
        if ($this->username && $this->password) {
            $request->setRawOption(CURLOPT_USERPWD, "{$this->username}:{$this->password}");
        }

        if (in_array(SpiceConfig::getInstance()->config['fts']['loglevel'], ['1', '2'])) {
            $logEntryHandler->generateOutgoingLogEntryByRequest($request);
        }

        $response = $request->send();
        $this->trackReachability($response);

        # a non json body decodes to the raw string, which must not reach the array access below
        $content = $response->getJsonResponseWithoutHeader();
        if (!is_array($content)) $content = [];

        if (SpiceConfig::getInstance()->config['fts']['loglevel'] == '2' ||
            (SpiceConfig::getInstance()->config['fts']['loglevel'] == '1' && (($content['status'] ?? 0) > 0 || !empty($content['errors'])))) {
            $logEntryHandler->updateOutgoingLogEntryByResponse($response);
            $logEntryHandler->writeOutogingLogEntry(true, $this->logTable);
        }

        # handleBulkResponse() and the transaction commit consume this as an object, so decode
        # non-associatively - an unreadable response yields an empty object rather than a type error
        $content = $response->getJsonResponseWithoutHeader(false);

        return $content instanceof stdClass ? $content : new stdClass();
    }

    /**
     * Checks the health of the elasticsearch server.
     *
     * Whether "yellow" counts as a failure depends on whether the cluster is
     * expected to have replicas. A single-node setup permanently reports yellow
     * due to unassignable replica shards — that's expected, not an error. A
     * multi-node cluster configured with replicas treats yellow as a real problem.
     *
     * @return void
     * @throws FTSException
     */
    public function checkHealth(): void
    {
        $errors   = [];
        $warnings = [];

        $response = $this->query('GET', '_health_report');
        $responseContent = $response->getJsonResponseWithoutHeader();
        if (!is_array($responseContent)) $responseContent = [];

        if (!empty($response->getErrors())) {
            throw new FTSException(errors: [$response->getErrors()]);
        }

        $expectsReplicas = (int)(SpiceConfig::getInstance()->config['fts']['number_of_replicas'] ?? 0) > 0;

        switch ($responseContent['status'] ?? self::ELASTIC_HEALTH_GREEN) {
            case self::ELASTIC_HEALTH_YELLOW:
                if (!$expectsReplicas) {
                    // single-node setup: unassigned replicas are expected here, not a failure
                    return;
                }
            // intentional fall-through: cluster setup, yellow is a real problem here
            case self::ELASTIC_HEALTH_RED:
                foreach ($responseContent['indicators'] as $indicator) {
                    if ($indicator['status'] == self::ELASTIC_HEALTH_RED) {
                        $errors[] = $indicator['symptom'];
                    }
                    if ($indicator['status'] == self::ELASTIC_HEALTH_YELLOW) {
                        $warnings[] = $indicator['symptom'];
                    }
                }
                break;
            case self::ELASTIC_HEALTH_GREEN:
            default:
                return;
        }

        throw new FTSException(
            errors:   $errors,
            warnings: $warnings,
        );
    }
}
