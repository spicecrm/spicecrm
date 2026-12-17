<?php
namespace SpiceCRM\includes\SpiceLanguages;

use Psr\Http\Message\ServerRequestInterface;
use SpiceCRM\modules\Administration\AdministrationAccess;
use Google\ApiCore\ApiException;
use Google\ApiCore\ValidationException;
use Google\Cloud\Translate\V3\Client\TranslationServiceClient;
use Google\Cloud\Translate\V3\DocumentInputConfig;
use Google\Cloud\Translate\V3\TranslateDocumentRequest;
use SpiceCRM\modules\SystemDeploymentCRs\SystemDeploymentCR ;
use SpiceCRM\includes\authentication\AuthenticationController;
use SpiceCRM\includes\DataStreams\StreamFactory;
use SpiceCRM\includes\ErrorHandlers\Exception;
use SpiceCRM\includes\ErrorHandlers\ForbiddenException;
use SpiceCRM\includes\ErrorHandlers\NotFoundException;
use SpiceCRM\includes\SpiceDictionary\database\DBManagerFactory;
use SpiceCRM\includes\SugarObjects\SpiceConfig;
use SpiceCRM\includes\utils\SpiceUtils;

class SpiceLanguagesRESTHandler
{
    private $db;

    function __construct()
    {
        $db = DBManagerFactory::getInstance();
        $this->db = $db;
    }

    /**
     * @throws ForbiddenException
     * @throws \Exception
     */
    public function saveLabels(array $labels, ?ServerRequestInterface $request = null)
    {
        AdministrationAccess::checkAdministrator($request);

        foreach ($labels as $label) {
            switch ($label['scope']) {
                case 'custom':
                    $table = 'syslanguagecustomlabels';
                    break;
                default:
                case 'global':
                    $table = 'syslanguagelabels';
                    break;
            }
            $data = $label;

            unset($data['scope'], $data['global_translations'], $data['custom_translations']);

            SystemDeploymentCR::writeDBEntry($table, $label['id'], $data, $data['name']);

            // TRANSLATIONs
            foreach (['global', 'custom'] as $scope) {
                if ($label[$scope . '_translations']) {
                    foreach ($label[$scope . '_translations'] as $trans) {
                        switch ($scope) {
                            case 'custom':
                                $table = 'syslanguagecustomtranslations';
                                break;
                            default:
                            case 'global':
                                $table = 'syslanguagetranslations';
                                break;
                        }
                        $data = $trans;

                        # skip inserting if the mandatory field is not filled out
                        if (!isset($data['translation_default'])) continue;

                        SystemDeploymentCR::writeDBEntry($table, $trans['id'], $data, $data['translation_default']);
                    }
                }
            }
        }
        return true;
    }

    /**
     * delete a label and its translations
     * @param string $id
     * @param string $environment global or custom
     * @return bool
     * @throws ForbiddenException when the current user is no administrator
     * @throws Exception when a delete fails
     */
    public function deleteLabel($id, $environment = 'global')
    {
        $this->checkAdmin();

        switch ($environment) {
            default:
            case 'global':
                $table = 'syslanguagelabels';
                break;
            case 'custom':
                $table = 'syslanguagecustomlabels';
                break;
        }

        $sql = "DELETE FROM $table WHERE id = {$this->db->quoted($id)}";
        $res = $this->db->query($sql);
        if (!$res) {
            throw new Exception($this->db->last_error);
        }

        switch ($environment) {
            default:
            case 'global':
                $table = 'syslanguagetranslations';
                break;
            case 'custom':
                $table = 'syslanguagecustomtranslations';
                break;
        }

        $sql = "DELETE FROM $table WHERE syslanguagelabel_id = {$this->db->quoted($id)}";
        $res = $this->db->query($sql);
        if (!$res) {
            throw new Exception($this->db->last_error);
        }

        return true;
    }

    /**
     * search labels by name or translation text
     * @param string $search_term
     * @param bool $with_translations
     * @return array
     * @throws ForbiddenException when the current user is no administrator
     * @throws Exception when the query fails
     */
    public function searchLabels($search_term, $with_translations = true)
    {
        $this->checkAdmin();
        $searchPattern = $this->db->quoted('%' . $search_term . '%');

        $ret = [];
        $sql = "SELECT lbl.id, lbl.name, 'global' scope 
                FROM syslanguagelabels lbl 
                LEFT JOIN syslanguagetranslations trans ON(lbl.id = trans.syslanguagelabel_id)
                LEFT JOIN syslanguagecustomtranslations ctrans ON(lbl.id = ctrans.syslanguagelabel_id)
                WHERE lbl.name LIKE $searchPattern OR 
                  trans.translation_default LIKE $searchPattern OR
                  trans.translation_short LIKE $searchPattern OR
                  trans.translation_long LIKE $searchPattern OR 
                  ctrans.translation_default LIKE $searchPattern OR
                  ctrans.translation_short LIKE $searchPattern OR
                  ctrans.translation_long LIKE $searchPattern
                # GROUP BY  lbl.id, lbl.name, source # needs all selected fields to be compatible with oracle, mssql etc...
                UNION (
                    SELECT lblc.id, lblc.name, 'custom' scope 
                    FROM syslanguagecustomlabels lblc 
                    LEFT JOIN syslanguagecustomtranslations transc ON(lblc.id = transc.syslanguagelabel_id)
                    WHERE lblc.name LIKE $searchPattern OR 
                      translation_default LIKE $searchPattern OR
                      translation_short LIKE $searchPattern OR
                      translation_long LIKE $searchPattern
                    # GROUP BY lblc.id, lblc.name, source # needs all selected fields to be compatible with oracle, mssql etc...
                )
                ORDER BY name ASC, scope ASC";
        //var_dump($sql);
        $res = $this->db->query($sql);
        if (!$res)
            throw new Exception($this->db->last_error);

        while ($row = $this->db->fetchByAssoc($res)) {
            if ($with_translations) {
                foreach (['global', 'custom'] as $scope) {
                    $row[$scope . '_translations'] = [];
                    if ($scope == 'global')
                        $table = 'syslanguagetranslations';
                    else
                        $table = 'syslanguagecustomtranslations';

                    $_sql = "SELECT * FROM $table WHERE syslanguagelabel_id = {$this->db->quoted($row['id'])}";
                    $_res = $this->db->query($_sql);
                    while ($_row = $this->db->fetchByAssoc($_res)) {
                        $row[$scope . '_translations'][] = $_row;
                    }
                }
            }
            $ret[] = $row;
        }
        return $ret;
    }

    /**
     * load language labels and translations from spicereference for specified language
     * @param $params
     * @return array
     */
    public function loadSysLanguages($params)
    {
        $loader = new SpiceLanguageLoader();
        $route = "referencelanguage";
        $package = '*';

        //only 1 version makes sense for now.
        if (isset($params['version'])) {
            if (is_array($params['version'])) {
                $version = $params['version'][0];
            } else {
                $version = $params['version'];
            }
        }
        if (empty($version)) $version = "*";

        $languages = $params['languages'];
        $route = implode("/", [$route, $languages, $package, $version]);
        $results = $loader->loadDefaultConf($route, ['route' => $route, 'languages' => $languages, 'package' => $package, 'version' => $version]);
        return $results;
    }

    /**
     * restrict access to admin users
     * @throws ForbiddenException
     */
    public function checkAdmin()
    {
        $current_user = AuthenticationController::getInstance()->getCurrentUser();

        if (!$current_user->is_admin)
            throw (new ForbiddenException('No administration privileges.'))->setErrorCode('notAdmin');
        # header("Access-Control-Allow-Origin: *");
    }

    public function getUntranslatedLabels($language, $scope)
    {
        $db = DBManagerFactory::getInstance();
        $language = $db->quote($language);
        $untranslatedLabels = [];
        $tableTranslations = $scope == 'global' ? 'syslanguagetranslations' : 'syslanguagecustomtranslations';
        $tableLabels = $scope == 'global' ? 'syslanguagelabels' : 'syslanguagecustomlabels';
        $query = "SELECT sl.id, sl.name FROM $tableLabels sl";
        $query .= " WHERE NOT EXISTS (SELECT id FROM $tableTranslations slt";
        $query .= " WHERE slt.syslanguagelabel_id = sl.id AND slt.syslanguage = '$language') ORDER BY sl.name;";
        return $db->fetchAll($query);
    }

    public function translateUntranslatedLabels($language, $scope, $limit = 10)
    {
        $db = DBManagerFactory::getInstance();
        $language = $db->quote($language);
        $untranslatedLabels = [];
        $tableTranslations = $scope == 'global' ? 'syslanguagetranslations' : 'syslanguagecustomtranslations';
        $tableLabels = $scope == 'global' ? 'syslanguagelabels' : 'syslanguagecustomlabels';
        $query = "SELECT sl.id, sl.name FROM $tableLabels sl";
        $query .= " WHERE NOT EXISTS (SELECT id FROM $tableTranslations slt";
        $query .= " WHERE slt.syslanguagelabel_id = sl.id AND slt.syslanguage = '$language') ORDER BY sl.name";

        $untranslatedLabels = $db->fetchLimit($query, 0, $limit);

        foreach($untranslatedLabels as $label){
            $labelDetails = $this->retrieveLabelDataByName($label['name'], 'en_US');

            // cannot have an empty default translation
            if(empty($labelDetails["{$scope}_translations"][0]['translation_default'])) continue;

            $translationValues = ['default'];
            $translationInput = [$labelDetails["{$scope}_translations"][0]['translation_default']];
            if(!empty($labelDetails["{$scope}_translations"][0]['translation_short'])){
                $translationInput[] = $labelDetails["{$scope}_translations"][0]['translation_short'];
                $translationValues[] = 'short';
            }
            if(!empty($labelDetails["{$scope}_translations"][0]['translation_long'])){
                $translationInput[] = $labelDetails["{$scope}_translations"][0]['translation_long'];
                $translationValues[] = 'long';
            }

            $translationOutput =  $this->translateLabels($translationInput, substr('en', 0, 2), substr($language, 0, 2));

            if($translationOutput && is_array($translationOutput) && count($translationOutput) == count($translationInput)){
                $newLabel = [
                    'id' => SpiceUtils::createGuid(),
                    'scope' => $scope,
                    'syslanguagelabel_id' => $label['id'],
                    'syslanguage' => $language
                ];

                foreach($translationValues as $key => $value){
                    switch($value){
                        case 'short':
                            $newLabel["translation_{$value}"] = substr($translationOutput[$key], 0, 100);
                            break;
                        case 'default':
                            $newLabel["translation_{$value}"] = substr($translationOutput[$key], 0, 250);
                            break;
                        case 'long':
                            $newLabel["translation_{$value}"] = $translationOutput[$key];
                            break;
                    }

                }

                $table = $scope == 'global' ? 'syslanguagetranslations' : 'syslanguagecustomtranslations';

                SystemDeploymentCR::writeDBEntry($table, $newLabel['id'], $newLabel, $translationInput[0]);
            }
        }

        return $untranslatedLabels;
    }

    public function transferFromFilesToDB()
    {
        return (new SpiceLanguageFilesToDB())->transferFromFilesToDB();
    }

    /**
     * translate a docx document to the given language by google translate service
     * @throws ValidationException
     * @throws ApiException
     * @throws NotFoundException
     * @throws Exception
     */
    public function translateDocument(string $content, string $from, string $to)
    {
        $keyFile = SpiceConfig::getInstance()->get('googleapi.translate_service_user_key');

        if (!$keyFile) {
            throw new NotFoundException('No Google API Key stored for translate');
        }

        $keyFile = json_decode($keyFile, true);
        $projectId = $keyFile['project_id'];

        $translationClient = new TranslationServiceClient(['credentials' => $keyFile]);

        $documentInputConfig = new DocumentInputConfig();
        $documentInputConfig->setContent($content);
        $documentInputConfig->setMimeType('application/vnd.openxmlformats-officedocument.wordprocessingml.document');

        $request = (new TranslateDocumentRequest())
            ->setParent("projects/$projectId/locations/global")
            ->setSourceLanguageCode($from)
            ->setTargetLanguageCode($to)
            ->setDocumentInputConfig($documentInputConfig);

        $response = $translationClient->translateDocument($request);
        $translationClient->close();

        $translatedDocument = $response->getDocumentTranslation();

        if ($translatedDocument) {
            return $translatedDocument->getByteStreamOutputs()[0];
        } else {
            throw new Exception('Google Translate API Service: Translated content is empty.');
        }
    }

    /**
     * translates a set of labels using the goolge translate API
     *
     * @param $labels
     * @param $from
     * @param $to
     * @return bool|string
     */
    public function translateLabels($labels, $from = 'en', $to = 'de'){
        $spice_config = SpiceConfig::getInstance()->config;

        // ensure we have a google API key
        if(empty($spice_config['googleapi']['languagekey'])){
            throw new NotFoundException('No Google API Key stored');
        }

        // build the language URL
        $url = "https://translation.googleapis.com/language/translate/v2?format=text&key=" . $spice_config['googleapi']['languagekey'];

        // build the body
        $requestBody = json_encode([
            "source" => $from,
            "target" => $to,
            "q" => $labels
        ]);

        // make the request
        $ch = curl_init();
        curl_setopt($ch, CURLOPT_URL, $url);
        curl_setopt($ch, CURLOPT_HEADER, 0);
        curl_setopt($ch, CURLOPT_POST, true);
        curl_setopt($ch, CURLOPT_RETURNTRANSFER, 1);
        curl_setopt($ch, CURLOPT_SSL_VERIFYHOST, 0);
        curl_setopt($ch, CURLOPT_SSL_VERIFYPEER, 0);
        curl_setopt($ch, CURLOPT_POSTFIELDS, $requestBody);
        curl_setopt($ch, CURLOPT_HTTPHEADER,
            array(
                'Content-Type:application/json',
                'Content-Length: ' . strlen($requestBody)
            )
        );

        // the response
        $response = json_decode(curl_exec($ch));

        // build the translations
        $translations = [];
        $search = ["&#39;"];
        $replace = ["'"];
        foreach($response->data->translations as $translation){
            $translations[] = str_replace($search, $replace, $translation->translatedText);
        }

        // return the response
        return $translations;
    }

    /**
     * retrieve label by name
     * @param string $labelName
     * @param string|null $language
     * @return array|int the label with its translations, or 0 when not found
     */
    public function retrieveLabelDataByName($labelName, $language = null)
    {
        $query = $this->db->query("SELECT syslanguagelabels.*, 'global' scope FROM syslanguagelabels WHERE name = {$this->db->quoted($labelName)}");
        $label = $this->db->fetchByAssoc($query);
        if (!$label) {
            $query = $this->db->query("SELECT syslanguagecustomlabels.*, 'custom' scope FROM syslanguagecustomlabels WHERE name = {$this->db->quoted($labelName)}");
            $label = $this->db->fetchByAssoc($query);
        }
        if (!$label) return 0;

        foreach (['global', 'custom'] as $scope) {
            $label[$scope . '_translations'] = [];
            if ($scope == 'global')
                $table = 'syslanguagetranslations';
            else
                $table = 'syslanguagecustomtranslations';

            $addWhere = '';
            if(!empty($language)){
                $addWhere.= " AND syslanguage={$this->db->quoted($language)}";
            }
            $query = "SELECT * FROM $table WHERE syslanguagelabel_id = {$this->db->quoted($label['id'])}".$addWhere;
            $result = $this->db->query($query);
            while ($translation = $this->db->fetchByAssoc($result)) {
                $label[$scope . '_translations'][] = $translation;
            }
        }
        return $label;
    }

    /**
     * get the translation of a label for specified language
     * @param $labelName
     * @param $language
     * @return mixed
     */
    public function getTranslationLabelDataByName($labelName, $language){
        $translation = $this->retrieveLabelDataByName($labelName, $language);
        if(!empty($translation['custom_translations'])){
            $translated = $translation['custom_translations'][0]['translation_default'];
        } else{
            $translated = $translation['global_translations'][0]['translation_default'] ?: $labelName;
        }
        return $this->getNestedLabel($translated, $language);
    }


    /**
     * get the id of the label by label name
     * consider the scope if passed
     * @param $labelName
     * @param $scope
     * @return mixed|null
     */
    public function getLabelIdByName($labelName, $scope = null){
        // set the ource
        switch($scope) {
            case 'global':
                $from = " syslanguagelabels labels";
                break;
            case 'custom':
                $from = " syslanguagecustomlabels labels";
                break;
            default:
                $from = "(select id, name from syslanguagelabels UNION select id, name from syslanguagecustomlabels) labels";
        }

        // build query
        if($row = $this->db->fetchOne("SELECT id FROM $from WHERE name = '$labelName'")){
            return $row['id'];
        }
        return null;
    }

    /**
     * will parse nested labels
     * @param $label
     * @param $language
     * @return array|mixed|string|string[]
     */
    public function getNestedLabel(&$label, $language)
    {
        $catch = preg_match_all('/\{LABEL\:(.*?)\}/', $label, $nestedLabels, PREG_SET_ORDER);
        if($catch){
            foreach($nestedLabels as $nestedLabel){
                $overwrite = $this->getTranslationLabelDataByName($nestedLabel[1], $language);
                $label = str_replace($nestedLabel[0], $overwrite, $label);
            }
        }
        return $label;

    }
}
