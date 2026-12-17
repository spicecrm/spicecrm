<?php
/**
 * Class SpiceUILoader
 * Utility class for SpiceCRM backend
 * get records from referenced database
 * Endpoint for default values is located in SpiceCRM\modules\SystemDeploymentPackages\SystemDeploymentPackageSource
 */

namespace SpiceCRM\includes\SpiceUI;
use SpiceCRM\modules\SystemDeploymentCRs\SystemDeploymentCR ;
use SpiceCRM\includes\ErrorHandlers\Exception;
use SpiceCRM\includes\Logger\LoggerManager;
use SpiceCRM\includes\SpiceBeans\BeanFactory;
use SpiceCRM\includes\SugarObjects\SpiceConfig;
use SpiceCRM\modules\SystemDeploymentPackages\SystemDeploymentPackageSource;

class SpiceUILoader
{

    public $db;
    public $endpoint;
    public $curl;

    /**
     * SpiceUIConfLoader constructor.
     * @param null $endpoint introduced with CR1000133
     */
    public function __construct($endpoint = null)
    {


        // get database object
        /**
         * todo-uebelmar clarify:seems to be unused
         *
         *
         * $this->db = DBManagerFactory::getTypeInstance(\SpiceCRM\includes\SugarObjects\SpiceConfig::getInstance()->config['dbconfig']['db_type']);
         * if (!$this->db->connect(\SpiceCRM\includes\SugarObjects\SpiceConfig::getInstance()->config['dbconfig']))
         * die('database connection failed');
         */
        // set default endpoint
        if (empty($this->endpoint)) {
            $this->endpoint = SystemDeploymentPackageSource::getPublicSource();
        }
        // set selected endpoint
        if (!empty($endpoint)) {
            $this->endpoint = $endpoint;
            // cleanup endpoint (ending /)
            if (substr($this->endpoint, -1) != "/") {
                $this->endpoint .= "/";
            }
        }

        // catch empty endpint
        if (empty($this->endpoint) || strlen($this->endpoint) < 5) {
            LoggerManager::getLogger()->error("No endpoint defined");
        }

        // initialize curl
        $this->curl = curl_init();
    }


    /**
     * call the reference repository and return the decoded response, throwing on any failed call
     * @param string $method
     * @param string $route
     * @param array|null $getParams
     * @param array $postParams
     * @return array
     * @throws Exception
     */
    public function callMethod($method, $route, $getParams = null, $postParams = [])
    {
        if (!empty($getParams) && is_array($getParams))
            $getParams = "?" . http_build_query($getParams);
        $url = $this->endpoint . $route . $getParams;
//        file_put_contents('spicecrm.log', $url."\n", FILE_APPEND);

        curl_setopt($this->curl, CURLOPT_HTTPHEADER, ['Content-Type: application/json']);
        curl_setopt($this->curl, CURLOPT_URL, $url);
        curl_setopt($this->curl, CURLOPT_RETURNTRANSFER, true);

        // turn off ssl check
        curl_setopt($this->curl, CURLOPT_SSL_VERIFYPEER, false);
        curl_setopt($this->curl, CURLOPT_SSL_VERIFYHOST, false);
        curl_setopt($this->curl, CURLOPT_ENCODING, "UTF-8");

        # route the call through the proxy configured in config system.proxy, if any
        $proxy = SpiceConfig::getInstance()->config['system']['proxy'] ?? null;
        if (!empty($proxy)) {
            curl_setopt($this->curl, CURLOPT_PROXY, $proxy);
        }

//        //post
//        if($method=="POST"){
//            $url = $this->endpoint."/".$route;
//            curl_setopt($this->curl,CURLOPT_POST, true);
//            curl_setopt($this->curl,CURLOPT_POSTFIELDS, json_encode($postParams));
//        }
//        //DELETE
//        if($method=="DELETE"){
//            $url = $this->endpoint."/".$route;
//            curl_setopt($this->curl,CURLOPT_CUSTOMREQUEST, $method);
//            curl_setopt($this->curl,CURLOPT_POSTFIELDS, json_encode($postParams));
//        }

        $response = curl_exec($this->curl);
        $curlError = curl_error($this->curl);
        $httpStatus = (int)curl_getinfo($this->curl, CURLINFO_RESPONSE_CODE);

        # a transport level failure never carries a usable body - report the curl error itself
        if ($response === false) {
            LoggerManager::getLogger()->fatal("ERROR curl in " . __CLASS__ . $curlError);
            throw (new Exception("Reference repository $url is not reachable: $curlError", 'referenceCallFailed'))
                ->setDetails([['scope' => 'reference', 'name' => $url, 'message' => $curlError]]);
        }

        # the reference repository answers errors with a JSON envelope and a non 2xx status. without this
        # check the envelope was decoded like a regular payload and its "error" key was taken for a table name
        if ($httpStatus < 200 || $httpStatus > 299) {
            $referenceMessage = $this->extractErrorMessage($response);
            LoggerManager::getLogger()->fatal("ERROR in " . __CLASS__ . ": reference repository returned HTTP $httpStatus for $url. Response: " . print_r($response, true));
            throw (new Exception("Reference repository returned HTTP $httpStatus: $referenceMessage", 'referenceCallFailed'))
                ->setDetails([['scope' => 'reference', 'name' => $url, 'message' => $referenceMessage]]);
        }

        //catch empty response
        if (trim($response) == "[]")
            return ['nodata' => []];

        //decode reponse
        $data = json_decode($response, true);

        if (!is_array($data)) {
            LoggerManager::getLogger()->fatal('json_decode error on REST response from reference server. Response: ' . print_r($response, true) . '. URL: ' . $url . '. Please check call parameters!');
            throw (new Exception("Reference repository $url returned no readable JSON: " . json_last_error_msg(), 'referenceCallFailed'))
                ->setDetails([['scope' => 'reference', 'name' => $url, 'message' => json_last_error_msg()]]);
        }

        return $data;
    }

    /**
     * dig the message out of the error envelope the reference repository answers with
     * @param string $response
     */
    private function extractErrorMessage(string $response): string
    {
        $decoded = json_decode($response, true);

        if (!is_array($decoded)) {
            return !empty($response) ? substr($response, 0, 500) : 'no response body';
        }

        # the envelope is nested one or two levels deep depending on the handler that produced it
        $error = $decoded['error']['error'] ?? $decoded['error'] ?? $decoded;

        if (is_string($error)) return $error;

        return $error['message'] ?? substr($response, 0, 500);
    }

    /**
     * checkt if any change request log is found for a chnage request that hasn't been completed yet
     * if found abort.
     */
    public function hasOpenChangeRequest()
    {
        //if release_core only: no SystemDeploymentCR class available
        if (!class_exists('SystemDeploymentCR'))
            return false;

        /** @var SystemDeploymentCR $cr */
        $cr = BeanFactory::getBean('SystemDeploymentCRs');
        $list = $cr->getList([], 'active');

        if (count($list['list']) > 0)
            return true;
        return false;
    }
}
