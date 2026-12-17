<?php
/*********************************************************************************
* This file is part of SpiceCRM. SpiceCRM is an enhancement of SugarCRM Community Edition
* and is developed by SpiceCRM Flexco. All rights are (c) 2016 by SpiceCRM Flexco.
* You can contact us at info@spicecrm.io
* 
* SpiceCRM is free software: you can redistribute it and/or modify
* it under the terms of the GNU General Public License as published by
* the Free Software Foundation, either version 3 of the License, or
* (at your option) any later version
* 
* The interactive user interfaces in modified source and object code versions
* of this program must display Appropriate Legal Notices, as required under
* Section 5 of the GNU Affero General Public License version 3.
* 
* In accordance with Section 7(b) of the GNU Affero General Public License version 3,
* these Appropriate Legal Notices must retain the display of the "Powered by
* SugarCRM" logo. If the display of the logo is not reasonably feasible for
* technical reasons, the Appropriate Legal Notices must display the words
* "Powered by SugarCRM".
* 
* SpiceCRM is distributed in the hope that it will be useful,
* but WITHOUT ANY WARRANTY; without even the implied warranty of
* MERCHANTABILITY or FITNESS FOR A PARTICULAR PURPOSE.  See the
* GNU General Public License for more details.
* You should have received a copy of the GNU General Public License
* along with this program.  If not, see <http://www.gnu.org/licenses/>.
********************************************************************************/

/**
 * Class SpiceLanguageLoader
 * Utility class for SpiceCRM backend
 * get language labels and translations from reference database
 * Database credentials are located in config.php
 */

namespace SpiceCRM\includes\SpiceLanguages;
use SpiceCRM\includes\ErrorHandlers\Exception;
use SpiceCRM\includes\Logger\LoggerManager;
use SpiceCRM\includes\SpiceCache\SpiceCache;
use SpiceCRM\includes\SpiceDictionary\database\DBManagerFactory;
use SpiceCRM\includes\SpiceUI\SpiceUILoader;
use SpiceCRM\includes\SugarObjects\LanguageManager;
use SpiceCRM\includes\utils\SpiceUtils;

class SpiceLanguageLoader{

    public $loader;
    public $routebase = 'config/language'; // the common part in endpoint after domain url itself

    public function __construct($endpoint = null){
        $this->loader = new SpiceUILoader($endpoint);
    }

    /**
     * load language from referenced database
     * @param $language
     * @return array
     * @throws Exception
     */
    public function loadLanguage($language){
        $package = '*';
        $route = implode("/", [$this->routebase, $language, $package, '*']);
        return $this->loadDefaultConf($route, ['route' => $this->routebase, 'languages' => $language], false);
    }

    /**
     * delete language translations and system_language flag
     * for a given language
     * @param $language
     * @return bool
     */
    public function deleteLanguage($language){
        $db = DBManagerFactory::getInstance();

        // remove Translations
        $delWhere = ['syslanguage' => $language];
        $db->deleteQuery('syslanguagetranslations', $delWhere);

        // set as non system language
        $updateWhere = ['language_code' => $language];
        $updateFields = ['system_language' => 0, 'is_default' => 0];
        $db->updateQuery('syslangs', $updateWhere, $updateFields);

        $this->clearLanguageCache();

        return true;
    }

    /**
     * clear the cached language list and the cached labels of every language, leaving the rest of the cache untouched
     * @return void
     */
    private function clearLanguageCache(): void
    {
        # the cached list has to go first, the loop below reads the languages fresh from syslangs
        SpiceCache::clear('languages');
        # every cached /system/language answer carries the list of available languages, so all of them are cleared
        foreach (LanguageManager::getLanguages()['available'] as $language) {
            SpiceCache::clear("language{$language['language_code']}");
            SpiceCache::clear("cachedlanguage{$language['language_code']}");
            SpiceCache::clear("app_list_strings.{$language['language_code']}");
        }
    }

    /**
     * load language labels and translations from reference database
     * @param string $route
     * @param array{languages: string} $params
     * @param bool $checkopen
     * @return array
     * @throws Exception when change requests are open or the package cannot be loaded
     */
    public function loadDefaultConf($route, $params, $checkopen = true){
        $db = DBManagerFactory::getInstance();
        $insertCount = 0;
        $errors = [];
        $warnings = [];
        $syslangs = [];
        $success = false;

        if($checkopen && $this->loader->hasOpenChangeRequest()){
//            throw new Exception("Open Change Requests found! Action aborted. They would be erased...");
            throw (new Exception("Open Change Requests found! Action aborted. They would be erased...", 'packageLoadFailed'));

        }

        $response = $this->loader->callMethod("GET", $route);

        # the translations of the requested languages are deleted further down before the new ones are written,
        # so an empty or unexpected answer has to stop here - it would leave the system without any translation
        if (!is_array($response) || !$response || array_key_exists('nodata', $response) || !array_is_list($response)) {
            throw (new Exception("Failed to load language package. The reference repository returned no labels - nothing was loaded and nothing was deleted", 'packageLoadFailed'));
        }

        // reponse looks like
        //Array(
        //    [0] => {"id":"fc9701db-dacb-46b1-a10d-90e182783b39","name":"LBL_PRECONDITION","translation_default":"Voraussetzung","translation_short":"","translation_long":""}
        //    [1] => {"id":"f8ef0006-cea9-4c17-babe-38db5be5c99a","name":"MSG_INPUT_REQUIRED","translation_default":"Eingabe ist erforderlich","translation_short":"","translation_long":""}
        //)
        //id is label ID
        //name is label name
        //translation_default _short _long is tranlation for label
        //get tables information
        $tb_labels = 'syslanguagelabels';
        $tb_trans = 'syslanguagetranslations';

        //delete old translations for selected language: translations without the label since delete above
        $languages = explode(',', $params['languages']);
        $quotedLanguages = $languages;
        $db->arrayQuote($quotedLanguages);
        // ORACLE COMPATIBILITY -
        $delQ = "DELETE FROM $tb_trans WHERE $tb_trans.syslanguage IN ('".implode("','", $quotedLanguages)."')";
        $db->query($delQ);

        // get labels that are already loaded
        # keyed by id and by name so the checks in the loop below are hash lookups: a language package
        # carries tens of thousands of labels, and scanning both lists per row made this O(n squared)
        $labelIDs = [];
        $labelNames = [];
        $qL = "SELECT id, name FROM $tb_labels";
        if($resL = $db->query($qL)){
            while($rowL = $db->fetchByAssoc($resL)){
                $labelIDs[$rowL['id']] = $rowL['name'];
                $labelNames[$rowL['name']] = true;
            }
        }

        foreach($response as $index => $content) {
            $doUpdate = false;
            $decodeData = json_decode($content, true);
            # a label renamed on the reference keeps its id, so the local row has to take over the new name
            if(isset($labelIDs[$decodeData['id']]) && $labelIDs[$decodeData['id']] !== $decodeData['name']) {
                if($db->updateQuery($tb_labels, ['id' => $decodeData['id']], ['name' => $decodeData['name']])){
                    unset($labelNames[$labelIDs[$decodeData['id']]]);
                    $labelIDs[$decodeData['id']] = $decodeData['name'];
                    $labelNames[$decodeData['name']] = true;
                    $insertCount++;
                } else {
                    $errors[] = $db->lastError();
                }
            }

            //insert command label
            if(!isset($labelIDs[$decodeData['id']])) {
                // catch if we have the label under another ID
                if(isset($labelNames[$decodeData['name']])){
                    // update what we have to avoid duplicate entry error on label name
                    $doUpdate = true;
                    // update custom translation if any
                    $doUpdateActions = $this->remapLanguageLabelIdOnCustomTranslation( $decodeData);
                }

                $labelIDs[$decodeData['id']] = $decodeData['name'];
                # the name has to be registered too, otherwise a second row carrying the same name under a
                # different id is not recognised as a duplicate and hits the unique constraint on the name
                $labelNames[$decodeData['name']] = true;
                //run insert
                $entryL = [
                    'id' => $decodeData['id'],
                    'name' => $decodeData['name'],
                ];

                if(!$doUpdate){
                    if($dbRes = $db->insertQuery($tb_labels, $entryL)){
                        $insertCount++;
                    } else{
                        $errors[] = $db->lastError();
                    }
                } else {
                    // update the ID of the label
                    if($dbRes = $db->updateQuery($tb_labels, ['name' =>  $decodeData['name']], $entryL)){
                        $insertCount++;
                        // update the custom translation records
                        if(!empty($doUpdateActions)){
                            if($db->query($doUpdateActions['updateCustomTranslation'])){
                                $warnings[] = $doUpdateActions['warning'];
                            } else {
                                $errors[] = $db->lastError();
                            }
                        }
                    } else{
                        $errors[] = $db->lastError();
                    }
                }
            }

            //insert command translation
            $entryT = [
                'id' => $decodeData['translation_id'],
                'syslanguagelabel_id' => $decodeData['id'],
                'syslanguage' => $decodeData['syslanguage'],
                'translation_default' => $decodeData['translation_default'],
                'translation_short' => $decodeData['translation_short'],
                'translation_long' => $decodeData['translation_long']
            ];

            //run insert
            if($dbRes = $db->insertQuery($tb_trans, $entryT)){
                $insertCount++;
            } else{
                $errors[] = $db->lastError();
            }
        }

        //if no inserts where created => abort
        if($insertCount < 1){
            throw (new Exception("Failed to load language package", 'packageLoadFailed'))->setDetails($errors);
        }

        if(count($errors) > 1){
            LoggerManager::getLogger()->fatal(__CLASS__."::".__FUNCTION__."() Errors:".print_r($errors, true));
        }
        else {
            $success = true;
            //check if language is available
            $syslangstatus = DBManagerFactory::getInstance()->query("SELECT * from syslangs 
                  WHERE language_code IN ('".implode("','", $quotedLanguages)."') 
                  ORDER BY sort_sequence ASC");
            while($syslangrow = DBManagerFactory::getInstance()->fetchByAssoc($syslangstatus)){
                $syslangs[$syslangrow['language_code']] = $syslangrow;
            }
            for($i = 0; $i < count($languages); $i++){
                if(isset($syslangs[$languages[$i]])){
                    $updateWhere = ['language_code' => $languages[$i]];
                    $updateFields = ['system_language' => 1];
                    $db->updateQuery('syslangs', $updateWhere, $updateFields);
                    $syslangs[$languages[$i]]['system_language'] = 1;
                } else{
                    //try to find a language name
                    $appForLang = SpiceUtils::returnAppListStringsLanguage($languages[$i]);
                    $lang = [
                        'id' => SpiceUtils::createGuid(),
                        'language_code' => $languages[$i],
                        'language_name' => (!empty($appForLang['language_pack_name']) ? $appForLang['language_pack_name'] : $languages[$i]),
                        'sort_sequence' => $i+1,
                        'is_default' => ($languages[$i] == SpiceLanguageManager::getInstance()->getSystemDefaultLanguage() ? 1 : 0),
                        'system_language' => 1,
                        'communication_language' => 1
                    ];

                    if(!$db->insertQuery('syslangs', $lang)){
                        $errors[] = $db->lastError();
                    }
                    // add to syslangs array to return from the call
                    $syslangs[$languages[$i]] = $lang;
                }
            }
        }

        $this->clearLanguageCache();

        return ["success" => $success, "queries" => $insertCount, "languages" => $syslangs,  "errors" => $errors, "warnings" => $warnings];
    }

    /**
     * replace the old syslanguagelabel_id in a specific custom translation
     * @param $decodeData
     * @param $warnings
     * @return void
     * @throws \Exception
     */
    public function getLanguageLabelIdOnCustomTranslation($decodeData, &$warnings){
        $handler = new SpiceLanguagesRESTHandler();
        return $handler->getLabelIdByName($decodeData['name'], 'global');
    }

    /**
     * replace the old syslanguagelabel_id in a specific custom translation
     * @param $decodeData
     * @param $warnings
     * @return void
     * @throws \Exception
     */
    public function remapLanguageLabelIdOnCustomTranslation($decodeData){
        $db = DBManagerFactory::getInstance();
        $handler = new SpiceLanguagesRESTHandler();
        $oldId = $handler->getLabelIdByName($decodeData['name'], 'global');
        if($oldId){
            $customTranslation = $handler->retrieveLabelDataByName($decodeData['name'], $decodeData['syslanguage']);
            if(!empty($customTranslation['custom_translations'])){
                $warning = "ID for label ".$decodeData['name']. ' changed from ' .$customTranslation['custom_translations'][0]['syslanguagelabel_id'].' to '.$decodeData['id'].'. Label ID has been re-mapped in your custom translations. Please, check your corresponding custom translations.';
                // update the label ID in the custom translation entry
                $customRecordPk = ['id' => $customTranslation['custom_translations'][0]['id']];
                $updateCustomRecord = $customTranslation['custom_translations'][0];
                $updateCustomRecord['syslanguagelabel_id'] = $decodeData['id'];
                $q = $db->updateQuery('syslanguagecustomtranslations', $customRecordPk, $updateCustomRecord, false);
                return ['updateCustomTranslation' => $q, 'warning' => $warning];
            }
        }
        return [];
    }

}
