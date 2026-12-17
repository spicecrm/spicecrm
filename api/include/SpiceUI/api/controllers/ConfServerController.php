<?php
namespace SpiceCRM\includes\SpiceUI\api\controllers;

use Psr\Http\Message\ServerRequestInterface as Request;
use SpiceCRM\includes\ErrorHandlers\Exception;
use SpiceCRM\includes\SpiceDictionary\database\DBManagerFactory;
use SpiceCRM\includes\SpiceSlim\SpiceResponse as Response;
use SpiceCRM\includes\SpiceUI\SpiceUIPackageValidator;

class ConfServerController
{
    /**
     * @param Request $req
     * @param Response $res
     * @param array $args
     * @return Response
     * @throws \Exception
     */
    static function getAvailable(Request $req, Response $res, array $args): Response {
        $db = DBManagerFactory::getInstance();
        $refData = [
            'versions' => [],
            'packages' => [],
            'languages' => [],
        ];

        $records = $db->query("SELECT * FROM systemdeploymentpackages WHERE deleted = 0");
        while ($record = $db->fetchByAssoc($records)) {
            $refData['packages'][] = [
                'package' => $record['package'],
                'type' => $record['rptype'],
                'name' => $record['name'],
                'description' => $record['description'],
                'extensions' => $record['extensions'],
                'packages' => $record['packages']
            ];
        }

        $records = $db->query("SELECT name FROM systemdeploymentreleases WHERE deleted = 0");
        while ($record = $db->fetchByAssoc($records)) {
            $refData['versions'][] = [
                'version' => $record['name']
            ];
        }

        $records = $db->query("SELECT language_code, language_name FROM syslangs WHERE system_language = '1'");
        while ($record = $db->fetchByAssoc($records)) {
            $refData['languages'][] = [
                'language_code' => $record['language_code'],
                'language_name' => $record['language_name']
            ];
        }

        return $res->withJson($refData);
    }

    /**
     * retrieves the repository items for the build process
     *
     * @param Request $req
     * @param Response $res
     * @param array $args
     * @return Response
     * @throws \Exception
     */
    static function getRepositoryItems(Request $req, Response $res, array $args): Response {
        $db = DBManagerFactory::getInstance();
        $repitems = [];
        $records = $db->query("SELECT item FROM (SELECT component item FROM sysuiobjectrepository  UNION SELECT module item FROM sysuimodulerepository) objects ORDER BY item");
        while ($record = $db->fetchByAssoc($records)) {
            $repitems[] = $record['item'];
        }
        return $res->withJson($repitems);
    }

    /**
     * retrieves the repository modules for the build process
     *
     * @param Request $req
     * @param Response $res
     * @param array $args
     * @return Response
     * @throws \Exception
     */
    static function getRepositoryModules(Request $req, Response $res, array $args): Response {
        $db = DBManagerFactory::getInstance();
        $repitems = [];
        $records = $db->query("SELECT module, path FROM sysuimodulerepository ORDER BY module");
        while ($record = $db->fetchByAssoc($records)) {
            $repitems[] = $record;
        }
        return $res->withJson($repitems);
    }

    /**
     * @param Request $req
     * @param Response $res
     * @param array $args
     * @return Response
     * @throws \Exception
     */
    static function getConfig(Request $req, Response $res, array $args): Response {
        $db = DBManagerFactory::getInstance();

        $tables = [
            'spiceaclstandardactions',
            'spiceaclmodulefields',
            'spiceaclmodulelinks',
            'spiceaclmodulereferences',
            'spiceaclmoduleactions',
            'sysdictionarydefinitions',
            'sysdictionaryindexes',
            'sysdictionaryindexitems',
            'sysdictionaryitems',
            'sysdictionaryrelationshipfields',
            'sysdictionaryrelationshippolymorphs',
            'sysdictionaryrelationships',
            'sysdictionaryrelationshiptypes',
            'sysdomaindefinitions',
            'sysdomainfields',
            'sysdomainfieldvalidations',
            'sysdomainfieldvalidationvalues',
            'sysexchangemappingsegments',
            'sysexchangemappingsegmentitems',
            'sysexchangemappingmodules',
            'syshooks',
            'sysmailboxtransports',
            'sysmodulefilters',
            'sysmodulelists',
            'sysmodulemenus',
            'sysmodules',
            'systemplatefunctions',
            'sysuiactionsets',
            'sysuiactionsetitems',
            'sysuiadmingroups',
            'sysuiadmincomponents',
            'sysuicomponentdefaultconf',
            'sysuicomponentmoduleconf',
            'sysuimodulerepository',
            'sysuiobjectrepository',
            'sysuicomponentsets',
            'sysuicomponentsetscomponents',
            'sysuicopyrules',
            'sysuidashboarddashlets',
            'sysuifieldsets',
            'sysuifieldsetsitems',
            'sysuifieldtypemapping',
            'sysuihtmlformats',
            'sysuihtmlstylesheets',
            'sysuilibs',
            'sysuiloadtaskitems',
            'sysuiloadtasks',
            'sysuimodulerepository',
            'sysuiobjectrepository',
            'sysuirolemodules',
            'sysuiroles',
            'sysuiroutes',
            'workflowtasktypes',
            'sysprocessmgmtsystemclausetemplates',
            'sysprocessmgmtsystemscopetemplates',
            'syshazardousmaterialimages',
            'spicebeanguides',
            'spicebeanguidestages',
            'sysaiprompts',
            'sysaiprompts_links',
            'sysaipromptinputmethods',
            'sysaipromptmetatools',
            'sysjsonschemas'
        ];

        $tableArray = [];

        $packages = explode(',', $args['packages']);
        $packageWhere = " package IN ('" . implode("','", $db->arrayQuote($packages)) . "')";
        $version = $args['version'];


        // handle version is sent as *
        if($args['version'] == '*'){
            $versionRecord = $db->query("SELECT max(name) version FROM systemdeploymentreleases");
            $versionRecord = $db->fetchByAssoc($versionRecord);
            $version = $versionRecord['version'];
        }

        foreach ($tables as $table) {
            //$records = $db->query("SELECT * FROM $table WHERE version='$version'");
            $records = $db->query("SELECT * FROM $table WHERE $packageWhere AND version <= " . $db->quoted($version));

            if (!$records)
                continue;

            while ($record = $db->fetchByAssoc($records)) {
                $tmpRec = [];
                foreach ($record as $field => $value) {
                    $tmpRec[$field] = html_entity_decode(mb_check_encoding($value, 'UTF-8') ? $value : mb_convert_encoding($value, 'UTF-8', 'ISO-8859-1'));
                }
                $tableArray[$table][$record['id']] = base64_encode(json_encode($tmpRec));
            }
        }

        // load the additonal entries
        $refRecords = $db->query("SELECT tablename, tablekey FROM systemdeploymentrpdbentrys, systemdeploymentpackages WHERE systemdeploymentrpdbentrys.systemdeploymentrp_id = systemdeploymentpackages.id AND version <= " . $db->quoted($version) . " AND $packageWhere");
        while ($refRecord = $db->fetchByAssoc($refRecords)) {

            $refRecordEntry = $db->query("SELECT * FROM {$refRecord['tablename']} WHERE id='{$refRecord['tablekey']}'");
            $refRecordEntry = $db->fetchByAssoc($refRecordEntry);
            if($refRecordEntry) {
                $tmpRec = [];
                foreach ($refRecordEntry as $field => $value) {
                    $tmpRec[$field] = html_entity_decode(mb_check_encoding($value, 'UTF-8') ? $value : mb_convert_encoding($value, 'UTF-8', 'ISO-8859-1'));
                }
                $tableArray[$refRecord['tablename']][$refRecord['tablekey']] = base64_encode(json_encode($tmpRec));
            }
        }

        return $res->withJson($tableArray);
    }

    /**
     * retirves the language labels
     *
     * @param Request $req
     * @param Response $res
     * @param array $args
     * @return Response
     * @throws \Exception
     */
    static function getLanguageLabels(Request $req, Response $res, array $args): Response {
        $db = DBManagerFactory::getInstance();

        $langArray = [];
        $tableArray = [];

        // handle multiple languages passed in
        $langs = explode(',', $args['language']);

        //$records = $db->query("SELECT * FROM $table WHERE version='$version'");
        $records = $db->query("SELECT ll.id, ll.name, lt.syslanguage, lt.translation_default, lt.translation_short, lt.translation_long, lt.id translation_id FROM syslanguagelabels ll, syslanguagetranslations lt WHERE ll.id = lt.syslanguagelabel_id AND lt.syslanguage in ('" . implode("','", $db->arrayQuote($langs)) . "')");
        if (!$records) {
            return $langArray;
        }

        //$records = $db->query("SELECT * FROM $table");
        while ($record = $db->fetchByAssoc($records)) {
            $tmpRec = [];
            foreach ($record as $field => $value) {
                $tmpRec[$field] = html_entity_decode(($value));
            }
            $json = json_encode($tmpRec, JSON_UNESCAPED_UNICODE);
            $tableArray[] = $json;
        }

        return $res->withJson($tableArray);
    }

    /**
     * Validate package entries. Checking if they exist and if the package declaration
     * corresponds between the entries
     *
     * @param Request $req
     * @param Response $res
     * @param array $args
     * @return Response
     * @throws Exception
     * @throws Exception
     */
    public function validatePackages(Request $req, Response $res, array $args): Response
    {
        $packageValidator = new SpiceUIPackageValidator();
        return $res->withJson($packageValidator->validate());
    }

}
