<?php
/***** SPICE-HEADER-SPACEHOLDER *****/

namespace SpiceCRM\includes\Logger;

use CURLFile;
use Exception;
use SpiceCRM\includes\authentication\AuthenticationController;
use SpiceCRM\includes\SpiceCurlWrapper\SpiceCurlRequest;
use SpiceCRM\includes\SpiceCurlWrapper\SpiceCurlResponse;
use SpiceCRM\includes\SpiceDictionary\database\DBManagerFactory;
use SpiceCRM\includes\SugarObjects\SpiceConfig;
use SpiceCRM\includes\utils\SpiceUtils;
use SpiceCRM\modules\Mailboxes\Mailbox;
use stdClass;
use Symfony\Component\Mime\Email as MimeEmail;
use Symfony\Component\Mime\RawMessage;

class APILogEntryHandler
{
    private ?stdClass $logEntry;
    private ?float $startingTime;

    /**
     * Returns the current log entry.
     *
     * @return stdClass|null
     */
    public function getLogEntry() {
        return $this->logEntry;
    }

    /**
     * Sets the log entry.
     *
     * @param stdClass $logEntry
     */
    public function setLogEntry(stdClass $logEntry): void {
        $this->logEntry = $logEntry;
    }

    private bool $responseWithHeaders = false;

    private array $logtables = [];

    const DIRECTION_INBOUND  = 'I';
    const DIRECTION_OUTBOUND = 'O';

    static function getTimestamp(){
        $thisMS = round(microtime() * 1000);
        while (strlen($thisMS) < 3) {
            $thisMS = '0' . $thisMS;
        }

        return   time() . $thisMS;
    }

    /**
 * Generates the log entry from the curl options.
     *
     * @param array $curlOptions
     * @param string $route
     * @param string|null $transactionId - optional pass a transaction ID in if you want to override the global one for the log
     * @deprecated 2026.03.13
     */
    public function generateOutgoingLogEntry(array $curlOptions, string $route, ?string $transactionId = null): void
    {
        $currentUser = AuthenticationController::getInstance()->getCurrentUser();
        $this->startingTime = microtime(true);

        $this->logEntry = new stdClass();

        $url = parse_url($curlOptions[CURLOPT_URL]);
        parse_str($url['query'], $queryParams);
        $credentialsString = !$url['user'] && !$url['pass'] ? '' : ((!$url['user'] ? '' : '*****:') . (!$url['pass'] ? '' : '*****') . '@');
        $this->logEntry->get_params = json_encode($queryParams);
        $this->logEntry->url = "{$url['scheme']}://$credentialsString{$url['host']}{$url['path']}";

        $this->logEntry->method = $this->extractRestMethod($curlOptions);
        $this->logEntry->route = $route; // it is just an arbitrary string for the outgoing requests
        $this->logEntry->ip = $_SERVER['SERVER_ADDR'];
        $this->logEntry->request_headers = self::headerArrayToJson($curlOptions[CURLOPT_HTTPHEADER]);

        // get the post body and add specific handling for instances fo CURLFile reading the file content
        $postFields = $curlOptions[CURLOPT_POSTFIELDS];
        if(is_array($postFields)) {
            $mappedFields = [];
            foreach ($curlOptions[CURLOPT_POSTFIELDS] as $name => $postField) {
                if ($postField instanceof CURLFile) {
                    $mappedFields[$name] = file_get_contents($postField->name);
                } else {
                    $mappedFields[$name] = $postField;
                }
            }
            $this->logEntry->request_body = json_encode($mappedFields);
        } else {
            $this->logEntry->request_body = $curlOptions[CURLOPT_POSTFIELDS];
        }

        $this->logEntry->date_entered = gmdate('Y-m-d H:i:s');
        $this->logEntry->date_timestamp   = self::getTimestamp();

        $this->responseWithHeaders = $curlOptions[CURLOPT_HEADER] == 1;

        $this->logEntry->user_id = $currentUser->id;
        $this->logEntry->session_id = session_id();
        $this->logEntry->transaction_id = $transactionId ?: LoggerManager::getLogger()->getTransactionId();
        $this->logEntry->direction = self::DIRECTION_OUTBOUND;
    }

    /**
     * Generates the log entry for an SMTP request.
     *
     * @param MimeEmail $message
     * @param Mailbox $mailbox
     * @param string $route
     * @param string|null $transactionId
     * @return void
     */
    public function generateSmtpLogEntry(MimeEmail $message, Mailbox $mailbox, string $route, ?string $transactionId = null ): void
    {
        $currentUser = AuthenticationController::getInstance()->getCurrentUser();
        $this->startingTime = microtime(true);

        $this->logEntry = new stdClass();
        $this->logEntry->url = $mailbox->smtp_host . ':' . $mailbox->smtp_port;
        $this->logEntry->method = 'smtp';
        $this->logEntry->route = $route; // it is just an arbitrary string for the outgoing requests
        $this->logEntry->ip = $_SERVER['SERVER_ADDR'];
        $this->logEntry->request_headers = null;
        $this->logEntry->request_body = $message->toString();
        $this->logEntry->date_entered = gmdate('Y-m-d H:i:s');
        $this->logEntry->date_timestamp   = self::getTimestamp();

        $this->responseWithHeaders = false;

        $this->logEntry->user_id = $currentUser->id;
        $this->logEntry->session_id = session_id();
        $this->logEntry->transaction_id = $transactionId ?: LoggerManager::getLogger()->getTransactionId();
        $this->logEntry->direction = self::DIRECTION_OUTBOUND;
    }

    /**
     * converts a header array to JSON
     *
     * @param $header
     */
    static function headerArrayToJson($headers){
        $retArray = [];
        foreach($headers as $header){
            $h = explode(':', $header);
            $retArray[trim($h[0])] = trim($h[1]);
        }
        return json_encode($retArray);
    }

    /**
     * Checks the config table wether or not the request should be logged.
     * And depending on the results logs the request or not.
     *
     * @param bool $force if set to true forces the entry to be written
     * @param $logtable if force is set a logtable to write to can be specified. If force is not set this is ignored
     *
     * @return void
     * @throws Exception
     */
    public function writeOutogingLogEntry(bool $force = false, $logtable = ''): void {
        $spice_config = SpiceConfig::getInstance()->config;

        if($force === true ?? $logtable){
            $this->logtables[] = $logtable;
        }

        if (!$force && ($spice_config['system']['no_table_exists_check'] === true || DBManagerFactory::getInstance('spicelogger')->tableExists('sysapilogconfig'))) {
            // build the subroute matches by exploding it, then removing the last part and building the string going forward
            $routeparts = explode('/', $this->logEntry->route);
            // pop the last entry (this is then the full route
            array_pop($routeparts);
            $routematches = ["route = '*'"];
            $routematchString = '';
            foreach ($routeparts as $routepart) {
                // we might get an empty entry
                if(empty($routepart)) continue;
                // build the string gradually
                $routematchString .= '/' . $routepart;
                $routematches[] = "route = '{$routematchString}/*'";
            }
            $routematches[] = "route = '{$this->logEntry->route}'";
            $routeWhere = '(' . implode(' OR ', $routematches) . ')';


            // check if this request has to be logged by some rules...
            $sql = "SELECT count(id) cnt, logtable FROM sysapilogconfig WHERE $routeWhere AND (method = '{$this->logEntry->method}' OR method = '*') AND (user_id = '{$this->logEntry->user_id}' OR user_id = '*') AND (ip = '{$this->logEntry->ip}' OR ip = '*') AND is_active = 1 GROUP BY logtable";
            $res = DBManagerFactory::getInstance('spicelogger')->query($sql);
            while($row = DBManagerFactory::getInstance('spicelogger')->fetchByAssoc($res)){
                if(array_search($row['logtable'] ?: 'sysapilog',$this->logtables) === false) $this->logtables[] = $row['logtable'] ?: 'sysapilog';
            }
        }

        // write the log
        if(count($this->logtables) > 0){
            $this->logging = true;
            $this->logEntry->id = SpiceUtils::createGuid();
            foreach ($this->logtables as $lt) {
                DBManagerFactory::getInstance('spicelogger')->insertQuery($lt, (array)$this->logEntry);
            }
        }
    }

    /**
     * Generates the log entry from the curl request.
     *
     * @param SpiceCurlRequest $request
     * @param string|null $transactionId optional pass a transaction ID in if you want to override the global one for the log
     * @return void
     */
    public function generateOutgoingLogEntryByRequest(SpiceCurlRequest $request, string $transactionId = null): void
    {
        $this->startingTime = microtime(true);
        $currentUser        = AuthenticationController::getInstance()->getCurrentUser();
        $options            = $request->getOptions();

        $url = parse_url($options[CURLOPT_URL]);
        # a request without a query string has no 'query' key, likewise no 'user'/'pass' without credentials
        parse_str($url['query'] ?? '', $queryParams);
        $credentialsString = empty($url['user']) && empty($url['pass']) ? '' : ((empty($url['user']) ? '' : '*****:') . (empty($url['pass']) ? '' : '*****') . '@');

        $this->logEntry                  = new stdClass();
        $this->logEntry->get_params      = json_encode($queryParams);
        $this->logEntry->url             = "{$url['scheme']}://$credentialsString{$url['host']}{$url['path']}";
        $this->logEntry->method          = $this->extractRestMethod($options);
        $this->logEntry->route           = $request->getLoggedRoute(); // it is just an arbitrary string for the outgoing requests
        $this->logEntry->ip              = $_SERVER['SERVER_ADDR'];
        $this->logEntry->request_headers = self::headerArrayToJson($options[CURLOPT_HTTPHEADER] ?? []);
        $this->logEntry->date_entered    = gmdate('Y-m-d H:i:s');
        $this->logEntry->date_timestamp  = self::getTimestamp();
        $this->logEntry->user_id         = $currentUser->id;
        $this->logEntry->session_id      = session_id();
        $this->logEntry->transaction_id  = $transactionId ?: LoggerManager::getLogger()->getTransactionId();
        $this->logEntry->direction       = self::DIRECTION_OUTBOUND;
        # GET and DELETE requests never carry post fields, so the option is not set at all
        $this->logEntry->request_body    = $this->getRequestBody($options[CURLOPT_POSTFIELDS] ?? null);

        $this->responseWithHeaders = ($options[CURLOPT_HEADER] ?? null) == 1;
    }

    /**
     * An alias for uniformity reasons.
     *
     * @param bool $force
     * @throws Exception
     */
    public function writeSmtpLogEntry(bool $force = false): void {
        $this->writeOutogingLogEntry($force);
    }

    /**
     * Updates the log entry after the response has been received.
     *
     * @param $curl
     * @param $response
     * @param string|null $transactionId optional pass a transaction ID in if you want to override the current one
     * @return void
     * @throws Exception
     * @deprecated 2026.03.13
     */
    public function updateOutgoingLogEntry($curl, $response, ?string $transactionId = null): void
    {

        $error = curl_error($curl);
        $info = curl_getinfo($curl);

        $this->logEntry->http_status_code = $info['http_code'];
        $this->logEntry->runtime = (microtime(true) - $this->startingTime)*1000;

        if($this->responseWithHeaders) {
            $header_size = curl_getinfo($curl, CURLINFO_HEADER_SIZE);
            $response_header = substr($response, 0, $header_size);
            $response_body = substr($response, $header_size);

            $this->logEntry->response_body = $response_body;
            $this->logEntry->response_headers = self::responseHeaders2Json($response_header);
        } else {
            $this->logEntry->response_body = $response;
        }

        $this->logEntry->response_error = $error;

        if ($transactionId) {
            $this->logEntry->transaction_id = $transactionId;
        }

        // update the log...
        foreach ($this->logtables as $lt) {
            DBManagerFactory::getInstance('spicelogger')->updateQuery($lt, ['id' => $this->logEntry->id], (array)$this->logEntry);
        }
    }

    /**
     * Updates the log entry after the response has been received.
     *
     * @param SpiceCurlResponse $response
     * @param string|null $transactionId optional pass a transaction ID in if you want to override the current one
     * @return void
     * @throws Exception
     */
    public function updateOutgoingLogEntryByResponse(SpiceCurlResponse $response, string $transactionId = null): void
    {
        $this->logEntry->http_status_code = $response->getHttpCode();
        $this->logEntry->runtime          = (microtime(true) - $this->startingTime) * 1000;
        $this->logEntry->response_error   = $response->getErrors();

        if ($this->responseWithHeaders) {
            $this->logEntry->response_body    = $response->getRawResponseWithoutHeader();
            $this->logEntry->response_headers = self::responseHeaders2Json($response->getRawHeader());
        } else {
            $this->logEntry->response_body = $response->getRawResponse();
        }

        if ($transactionId) {
            $this->logEntry->transaction_id = $transactionId;
        }

        // update the log...
        foreach ($this->logtables as $lt) {
            DBManagerFactory::getInstance('spicelogger')->updateQuery($lt, ['id' => $this->logEntry->id], (array)$this->logEntry);
        }
    }

    /**
     * Updates the log entry after the SMTP response has been received.
     *
     * @param $response
     * @param string|null $transactionId
     */
    public function updateSmtpLogEntry($response, ?string $transactionId = null): void {
        $this->logEntry->runtime = (microtime(true) - $this->startingTime) * 1000;

        if ($response instanceof Exception) {
            $this->logEntry->response_error   = $response->getMessage();
            $this->logEntry->http_status_code = $response->getCode();
        } else {
            $this->logEntry->response_body    = json_encode($response);
            $this->logEntry->http_status_code = null;
        }

        if ($transactionId) {
            $this->logEntry->transaction_id = $transactionId;
        }
    }

    static function responseHeaders2Json($headers){
        $headersArray = [];
        $ha = explode("\r\n", $headers);
        foreach($ha as $he){
            $h = explode(': ', $he);
            if(count($h) == 2){
                $headersArray[trim($h[0])] = trim($h[1]);
            }
        }
        return json_encode($headersArray);
    }

    /**
     * Extract the REST method out of the curl options.
     *
     * @param array $curlOptions
     * @return string
     */
    private function extractRestMethod(array $curlOptions): string {
        if (isset($curlOptions[CURLOPT_CUSTOMREQUEST])) {
            return $curlOptions[CURLOPT_CUSTOMREQUEST];
        }

        if (!empty($curlOptions[CURLOPT_POST])) {
            return 'POST';
        }

        return 'GET';
    }

    /**
     * Get the post body and add specific handling for instances fo CURLFile reading the file content.
     * Returns an empty string for requests that carry no body at all.
     *
     * @param $postFields
     * @return string
     */
    private function getRequestBody($postFields): string
    {
        if ($postFields === null) {
            return '';
        }

        if (is_array($postFields)) {
            $mappedFields = [];
            foreach ($postFields as $name => $postField) {
                if ($postField instanceof CURLFile) {
                    $mappedFields[$name] = file_get_contents($postField->name);
                } else {
                    $mappedFields[$name] = $postField;
                }
            }
            return json_encode($mappedFields);
        }

        return $postFields;
    }
}
