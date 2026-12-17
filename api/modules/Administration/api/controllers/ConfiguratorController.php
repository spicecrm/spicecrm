<?php
namespace SpiceCRM\modules\Administration\api\controllers;

use SpiceCRM\modules\Administration\AdministrationAccess;
use Exception;
use Psr\Http\Message\ServerRequestInterface as Request;
use SpiceCRM\modules\SystemDeploymentCRs\SystemDeploymentCR ;
use SpiceCRM\includes\authentication\AuthenticationController;
use SpiceCRM\includes\ErrorHandlers\BadRequestException;
use SpiceCRM\includes\ErrorHandlers\ForbiddenException;
use SpiceCRM\includes\ErrorHandlers\NotFoundException;
use SpiceCRM\includes\SpiceBeans\BeanFactory;
use SpiceCRM\includes\SpiceCache\SpiceCache;
use SpiceCRM\includes\SpiceDictionary\database\DBManagerFactory;
use SpiceCRM\includes\SpiceDictionary\SpiceDictionary;
use SpiceCRM\includes\SpiceDictionary\SpiceDictionaryDefinitions;
use SpiceCRM\includes\SpiceDictionary\SpiceDictionaryItems;
use SpiceCRM\includes\SpiceSlim\SpiceResponse as Response;
use SpiceCRM\includes\SpiceUI\SpiceUIConfLoader;
use SpiceCRM\includes\SugarObjects\SpiceConfig;
use SpiceCRM\includes\utils\SecurityUtils;
use stdClass;

class ConfiguratorController{

    /**
     * checks if an config exists if not create an stdclass
     * @param $req RequestInterface
     * @param $res SpiceResponse
     * @param $args
     * @return mixed
     * @throws Exception
     */

    public function checkForConfig( Request $req, Response $res, $args ): Response {
        $current_user = AuthenticationController::getInstance()->getCurrentUser();
        $db = DBManagerFactory::getInstance();

        $forbiddenCategories = ['dbconfig', 'dbconfigoption', 'host_name', 'ldap', 'tenant'];

        // get the item
        $item = DBManagerFactory::getInstance()->fetchOne("SELECT aclaction, componentconfig FROM sysuiadmincomponents WHERE id='{$args['admincomponentid']}' UNION ALL SELECT aclaction, componentconfig FROM sysuicustomadmincomponents WHERE id='{$args['admincomponentid']}'");

        if(!$item){
            throw new NotFoundException('no item found with the given ID');
        }

        if (!AdministrationAccess::hasACLAccess($req, $item['aclaction'])) {
            throw (new ForbiddenException('No administration privileges.'))->setErrorCode('notAdmin');
        }

        // decode the componentConfig
        $componentconfig = json_decode(html_entity_decode($item['componentconfig']), true);

        // check for forbidden categories
        if (array_search($componentconfig['category'], $forbiddenCategories)) throw ( new ForbiddenException('Category not allowed.'));

        $configData = SpiceConfig::getInstance()->config[$componentconfig['category']];

        $retArray = [];
        foreach ($componentconfig['items'] as $configItem) {
            if(isset($configData[$configItem['name']])) {
                # a sensitive item is only masked, an encrypted one is stored encrypted and masked as well
                if (!empty($configItem['is_sensitive']) || !empty($configItem['encrypted'])) {
                    $retArray[$configItem['name']] = SecurityUtils::maskSensitiveValue($configData[$configItem['name']]);
                } else {
                    $retArray[$configItem['name']] = $configData[$configItem['name']];
                }
            }
        }

        /*
        $entries = $db->query("SELECT * FROM config WHERE category = '{$args['category']}'");
        while ($entry = $db->fetchByAssoc($entries)) {
            $retArray[$entry['name']] = $entry['value'];
        }
        */
        return $res->withJson(empty($retArray) ? (object)[] : $retArray);
    }

    /**
     * writes not forbidden categories to the database
     * @param $req
     * @param $res
     * @param $args
     * @return mixed
     * @throws Exception
     */

    public function writeConfToDb( Request $req, Response $res, $args ): Response {
        $current_user = AuthenticationController::getInstance()->getCurrentUser();
        $db = DBManagerFactory::getInstance();

        $forbiddenCategories = ['dbconfig', 'dbconfigoption', 'host_name', 'ldap'];

        // get the item
        $item = DBManagerFactory::getInstance()->fetchOne("SELECT aclaction, componentconfig FROM sysuiadmincomponents WHERE id='{$args['admincomponentid']}' UNION ALL SELECT aclaction, componentconfig FROM sysuicustomadmincomponents WHERE id='{$args['admincomponentid']}'");

        if(!$item){
            throw new NotFoundException('no item found with the given ID');
        }

        if (!AdministrationAccess::hasACLAccess($req, $item['aclaction'])) {
            throw (new ForbiddenException('No administration privileges.'))->setErrorCode('notAdmin');
        }

        // decode the componentConfig
        $componentconfig = json_decode(html_entity_decode($item['componentconfig']), true);


        // check for forbidden categories
        if (array_search($componentconfig['category'], $forbiddenCategories)) throw ( new ForbiddenException('Category not allowed.'));

        $postBody = $req->getParsedBody()['config'];

        foreach ($componentconfig['items'] as $item) {
            if(isset($postBody[$item['name']])){
                $name = $item['name'];
                $value = $postBody[$item['name']];
                // write sugar config
                SpiceConfig::getInstance()->config[$componentconfig['category']][$name] = $value;

                # an encrypted item is stored encrypted, SpiceConfig decrypts it when it reads the config table
                if (!empty($item['encrypted']) && $value !== '' && $value !== null) {
                    $value = SpiceConfig::encryptValue((string) $value);
                }

                // write to database
                $entry = $db->fetchByAssoc($db->query("SELECT * FROM config WHERE category='{$db->quote($componentconfig['category'])}' AND name='{$db->quote($name)}'"));
                if ($entry) {
                    $db->query("UPDATE config SET value='{$db->quote($value)}' WHERE category='{$db->quote($componentconfig['category'])}' AND name='{$db->quote($name)}'");
                } else {
                    $db->query("INSERT INTO config (category, name, value) VALUES('{$db->quote($componentconfig['category'])}', '{$db->quote($name)}', '{$db->quote($value)}')");
                }
            }
        }

        // clear the config cache and reload from DB
        SpiceCache::deleteByKey('dbconfig');
        SpiceConfig::getInstance()->reloadConfig(true);

        return $res->withJson($postBody);

    }

    public function checkForConfigByCategory( Request $req, Response $res, $args ): Response {
        $current_user = AuthenticationController::getInstance()->getCurrentUser();
        $db = DBManagerFactory::getInstance();

        $forbiddenCategories = ['dbconfig', 'dbconfigoption', 'host_name', 'ldap', 'tenant'];

        if (!AdministrationAccess::isAdministrator($req)) {
            throw ( new ForbiddenException('No administration privileges.'))->setErrorCode('notAdmin');
        }

        // check for forbidden categories
        if (array_search($args['category'], $forbiddenCategories)) throw ( new ForbiddenException('Category not allowed.'));

        $retArray = SpiceConfig::getInstance()->config[$args['category']] ?: new stdClass();

        return $res->withJson($retArray);
    }

    /**
     * writes not forbidden categories to the database
     * @param $req
     * @param $res
     * @param $args
     * @return mixed
     * @throws Exception
     */

    public function writeConfToDbByCategory( Request $req, Response $res, $args ): Response {
        $current_user = AuthenticationController::getInstance()->getCurrentUser();
        $db = DBManagerFactory::getInstance();

        $forbiddenCategories = ['dbconfig', 'dbconfigoption', 'host_name', 'ldap'];

        # header("Access-Control-Allow-Origin: *");
        if (!AdministrationAccess::isAdministrator($req)) {
            throw ( new ForbiddenException('No administration privileges.'))->setErrorCode('notAdmin');
        }

        // check for forbidden categories
        if (array_search($args['category'], $forbiddenCategories)) throw ( new ForbiddenException('Category not allowed.'));

        $postBody = $req->getParsedBody()['config'];

        foreach($postBody as $name => $value){
            // write sugar config
            SpiceConfig::getInstance()->config[$args['category']][$name] = $value;

            // write to database
            $entry = $db->fetchByAssoc($db->query("SELECT * FROM config WHERE category='{$db->quote($args['category'])}' AND name='{$db->quote($name)}'"));
            if($entry){
                $db->query("UPDATE config SET value='{$db->quote($value)}' WHERE category='{$db->quote($args['category'])}' AND name='{$db->quote($name)}'");
            } else {
                $db->query("INSERT INTO config (category, name, value) VALUES('{$db->quote($args['category'])}', '{$db->quote($name)}', '{$db->quote($value)}')");
            }
        }

        // clear the config cache and reload from DB
        SpiceCache::deleteByKey('dbconfig');
        SpiceConfig::getInstance()->reloadConfig(true);

        return $res->withJson($postBody);

    }

    /**
     * converts the arguments to an html decoded value
     * @param $req
     * @param $res
     * @param $args
     * @return mixed
     * @throws Exception
     */

    public function readConfig( Request $req, Response $res, $args ): Response {
        $current_user = AuthenticationController::getInstance()->getCurrentUser();
        $db = DBManagerFactory::getInstance();

        if (!AdministrationAccess::isAdministrator($req)) {
            throw ( new ForbiddenException('No administration privileges.'))->setErrorCode('notAdmin');
        }

        $retArray = [];

        // check that we have a dictionary entry
        $dictionaryDefinition = SpiceDictionaryDefinitions::getInstance()->getDefinitionByTable($args['table']);
        if(!$dictionaryDefinition){
            throw new NotFoundException('not a known table');
        }

        // check that it is a config table
        if($dictionaryDefinition['sysdictionary_contenttype'] != 'custom_config' && $dictionaryDefinition['sysdictionary_contenttype'] != 'config' && $dictionaryDefinition['sysdictionary_contenttype'] != 'local_config'){
            throw new BadRequestException('not a config table');
        }

        // check that we have admin access (general admin or via the dictionary acl
        if (!AdministrationAccess::isAdministrator($req)) {
            throw (new ForbiddenException('No administration privileges.'))->setErrorCode('notAdmin');
        }


        $entries = $db->query("SELECT * FROM {$args['table']}" . $this->buildEntriesFilter($args['table'], (string)($req->getQueryParams()['filter'] ?? '')));

        $sensitiveFields = array_column(
            array_filter(
                SpiceDictionaryItems::getInstance()->getItemsForDictionary($dictionaryDefinition['id']),
                fn($item) => $item['is_sensitive'] == 1
            ),
            'name'
        );

        while ($entry = $db->fetchByAssoc($entries)) {
            $entry = SpiceDictionary::getInstance()->decryptSensitiveFields($args['table'], $entry);
            $retArrayEntry = [];
            foreach ($entry as $key => $value) {
                if (!empty($value) && in_array($key, $sensitiveFields)) {
                    $retArrayEntry[$key] = SecurityUtils::maskSensitiveValue($value);
                } else {
                    $retArrayEntry[$key] = html_entity_decode($value ?? '');
                }
            }

            $retArray[] = $retArrayEntry;
        }

        return $res->withJson($retArray);

    }

    /**
     * builds the WHERE clause of an entries filter: a JSON object of column => value pairs combined with AND, only columns of the table's dictionary are used and values are escaped
     * @param string $table
     * @param string $filter
     * @return string
     */
    private function buildEntriesFilter(string $table, string $filter): string
    {
        $conditions = json_decode(html_entity_decode($filter), true);
        if (!is_array($conditions) || empty($conditions)) return '';

        $db = DBManagerFactory::getInstance();
        $columns = array_keys(SpiceDictionary::getInstance()->getDefsByTableName($table)['fields'] ?? []);
        $where = [];

        foreach ($conditions as $column => $value) {
            if (!in_array($column, $columns, true) || is_array($value)) continue;
            $where[] = $value === null ? "$column IS NULL" : "$column = '" . $db->quote((string)$value) . "'";
        }

        return empty($where) ? '' : ' WHERE ' . implode(' AND ', $where);
    }

    /**
     * converts the arguments to an html decoded value
     * @param $req
     * @param $res
     * @param $args
     * @return mixed
     * @throws Exception
     */
    public function readConfigById( Request $req, Response $res, $args ): Response {

        $current_user = AuthenticationController::getInstance()->getCurrentUser();
        $db = DBManagerFactory::getInstance();

        // get the adminAction
        $action = $db->fetchOne("SELECT aclaction, componentconfig FROM sysuiadmincomponents WHERE id='{$args['actionid']}' UNION ALL SELECT aclaction, componentconfig FROM sysuicustomadmincomponents WHERE id='{$args['actionid']}'");
        $config = json_decode(html_entity_decode($action['componentconfig']), true);


        $retArray = [];

        // check that we have a dictionary entry
        $dictionaryDefinition = SpiceDictionaryDefinitions::getInstance()->getDefinitionByName($config['dictionary']);
        if(!$dictionaryDefinition){
            throw new NotFoundException('not a known table');
        }

        // check that it is a config table
        if($dictionaryDefinition['sysdictionary_contenttype'] != 'custom_config' && $dictionaryDefinition['sysdictionary_contenttype'] != 'config' && $dictionaryDefinition['sysdictionary_contenttype'] != 'local_config'){
            throw new BadRequestException('not a config table');
        }

        // check that we have admin access (general admin or via the dictionary acl
        if (!AdministrationAccess::isAdministrator($req)) {
            throw (new ForbiddenException('No administration privileges.'))->setErrorCode('notAdmin');
        }

        $entries = $db->query("SELECT * FROM {$dictionaryDefinition['tablename']}");

        $sensitiveFields = array_column(
            array_filter(
                SpiceDictionaryItems::getInstance()->getItemsForDictionary($dictionaryDefinition['id']),
                fn($item) => $item['is_sensitive'] == 1
            ),
            'name'
        );

        while ($entry = $db->fetchByAssoc($entries)) {
            $retArrayEntry = [];
            $entry = SpiceDictionary::getInstance()->decryptSensitiveFields($dictionaryDefinition['tablename'], $entry);
            foreach ($entry as $key => $value) {
                if (!empty($value) && in_array($key, $sensitiveFields)) {
                    $retArrayEntry[$key] = SecurityUtils::maskSensitiveValue($value);
                } else {
                    $retArrayEntry[$key] = html_entity_decode($value ?? '');
                }
            }

            $retArray[] = $retArrayEntry;
        }

        // process foregin entries
        $foreignkeys = [];
        foreach ($config['fields'] as $field){
            if(isset($field['foreign'])){
                // in case of dictionary
                if($field['foreign']['dictionary']){
                    $selectFields = $field['foreign']['value'] . ' value';
                    if($field['foreign']['display']) $selectFields .= ', ' . $field['foreign']['display'] . ' display';
                    $foreignkeys[$field['name']] = $db->fetchAll(" SELECT {$selectFields} FROM {$field['foreign']['dictionary']}") ?: [];
                }

                //in case of module
                if($field['foreign']['module']){
                    $seed = BeanFactory::getBean($field['foreign']['module']);
                    $items = $seed->get_full_list();
                    foreach ($items as $item){
                        $foreignkeys[$field['name']][] = ['value' => $item->id, 'display' => $item->get_summary_text()];
                    }
                }
            }
        }

        return $res->withJson(['entries' => $retArray, 'foreignkeys' => $foreignkeys]);

    }

    /**
     * checks the metadata and handles them
     * @param $req
     * @param $res
     * @param $args
     * @return mixed
     * @throws Exception
     */

    public function deleteConfig(Request $req, Response $res, $args): Response
    {
        $current_user = AuthenticationController::getInstance()->getCurrentUser();
        $db = DBManagerFactory::getInstance();

        // check that we have a dictionary entry
        $dictionaryDefinition = SpiceDictionaryDefinitions::getInstance()->getDefinitionByTable($args['table']);
        if(!$dictionaryDefinition){
            throw new NotFoundException('not a known table');
        }

        // check that it is a config table
        if($dictionaryDefinition['sysdictionary_contenttype'] != 'custom_config' && $dictionaryDefinition['sysdictionary_contenttype'] != 'config' && $dictionaryDefinition['sysdictionary_contenttype'] != 'local_config'){
            throw new BadRequestException('not a config table');
        }

        // check that we have admin access (general admin or via the dictionary acl
        if (!AdministrationAccess::isAdministrator($req)) {
            throw (new ForbiddenException('No administration privileges.'))->setErrorCode('notAdmin');
        }

        SystemDeploymentCR::deleteDBEntry($args['table'], $args['id'], $args['table']);

        SpiceCache::instance()->resetFull();

        return $res->withJson(['status' => 'success']);
    }

    /**
     * writes config to database
     * @param $req
     * @param $res
     * @param $args
     * @return mixed
     * @throws Exception
     */

    public function writeConfig( Request $req, Response $res, $args ): Response {
        $current_user = AuthenticationController::getInstance()->getCurrentUser();

        // check that we have a dictionary entry
        $dictionaryDefinition = SpiceDictionaryDefinitions::getInstance()->getDefinitionByTable($args['table']);
        if(!$dictionaryDefinition){
            throw new NotFoundException('not a known table');
        }

        // check that it is a config table
        if($dictionaryDefinition['sysdictionary_contenttype'] != 'custom_config' && $dictionaryDefinition['sysdictionary_contenttype'] != 'config' && $dictionaryDefinition['sysdictionary_contenttype'] != 'local_config'){
            throw new BadRequestException('not a config table');
        }

        // check that we have admin access (general admin or via the dictionary acl
        if (!AdministrationAccess::isAdministrator($req)) {
            throw (new ForbiddenException('No administration privileges.'))->setErrorCode('notAdmin');
        }

        $postBody = $req->getParsedBody();

        // no error handling, fire and forget :)
        if (count($postBody['config']) > 0) {
            // make sure array is only 1 level
            foreach($postBody['config'] as $key => $val){
                if(is_array($val)){
                    $postBody['config'][$key] = json_encode($val);
                }
            }
            // make sure id field is there
            if(!isset($postBody['config']['id'])){
                $postBody['config']['id'] = $args['id'];
            }

            SystemDeploymentCR::writeDBEntry($args['table'], $args['id'], $postBody['config'], $args['table']);

            SpiceCache::instance()->resetFull();

        }

        return $res->withJson(['status' => 'success']);
    }

    /**
     * @throws NotFoundException
     * @throws ForbiddenException
     */
    public function writeConfigList(Request $req, Response $res, $args ): Response
    {
        $current_user = AuthenticationController::getInstance()->getCurrentUser();

        // get the dictionary Definition
        $dictionaryDefinition = SpiceDictionaryDefinitions::getInstance()->getDefinitionByTable($args['table']);
        if(!$dictionaryDefinition){
            throw new NotFoundException('not a known table');
        }

        // check that it is a config table
        if($dictionaryDefinition['sysdictionary_contenttype'] != 'custom_config' && $dictionaryDefinition['sysdictionary_contenttype'] != 'config' && $dictionaryDefinition['sysdictionary_contenttype'] != 'local_config'){
            throw new BadRequestException('not a config table');
        }

        // check that we have admin access (general admin or via the dictionary acl
        if (!AdministrationAccess::isAdministrator($req)) {
            throw (new ForbiddenException('No administration privileges.'))->setErrorCode('notAdmin');
        }

        $postBody = $req->getParsedBody();

        foreach ($postBody['config'] as $entry) {

            foreach($entry as $key => $val){
                if(!is_array($val)) continue;
                $entry[$key] = json_encode($val);
            }

            SystemDeploymentCR::writeDBEntry($args['table'], $entry['id'], $entry, $args['table']);

            SpiceCache::instance()->resetFull();
        }

        return $res->withJson(['status' => 'success']);
    }

    /**
     * loads clears the default config
     * @param $req
     * @param $res
     * @param $args
     * @return mixed
     * @throws Exception
     */

    public function loadDefaultConfig( Request $req, Response $res, $args ): Response {
        $current_user = AuthenticationController::getInstance()->getCurrentUser();
        if (!AdministrationAccess::isAdministrator($req)) {
            throw ( new ForbiddenException('No administration privileges.'))->setErrorCode('notAdmin');
        }

        $params = $req->getQueryParams();

        $loader = new SpiceUIConfLoader();
        $route = $loader->routebase;
        $packages = explode(",", $params['packages']);
        $versions = (!empty($params['versions']) ? $params['versions'] : "*");
        $endpoint = implode("/", [$route, implode(",", $packages), $versions]);
        $results = $loader->loadDefaultConf($endpoint, ['route' => $route, 'packages' => $packages, 'versions' => $versions]);
        $loader->cleanDefaultConf();
        return $res->withJson($results);
    }

    /**
     * Gets the object repository items as string, comma separated.
     * @param $req
     * @param $res
     * @param $args
     * @return mixed
     * @throws Exception
     */

    public function getObjectRepositoryItems( Request $req, Response $res, $args ): Response {
        $db = DBManagerFactory::getInstance();

        $db->query('SET SESSION group_concat_max_len = 1000000;');
        $sql = 'SELECT CONCAT("\'", group_concat(item ORDER BY item SEPARATOR "\',\'"), "\'") FROM (SELECT component item FROM sysuiobjectrepository UNION SELECT component item FROM sysuicustomobjectrepository UNION SELECT module item FROM sysuimodulerepository UNION SELECT module item FROM sysuicustommodulerepository) x;';

        $dbResult = $db->query( $sql );
        $row = $db->fetchByAssoc( $dbResult );

        return $res->withJson([ 'repostring' => array_pop( $row ) ]);
    }

    /**
     * write records for the given config tables
     * @param Request $request
     * @param Response $response
     * @param array $args
     * @return Response
     * @throws Exception
     */
    public function writeTablesRecords(Request $request, Response $response, array $args): Response
    {
        $current_user = AuthenticationController::getInstance()->getCurrentUser();

        if (!AdministrationAccess::isAdministrator($request)) {
            throw ( new ForbiddenException('No administration privileges.'))->setErrorCode('notAdmin');
        }

        $postBody = $request->getParsedBody();

        foreach ($postBody as $tableName => $records) {

            if(!SpiceDictionaryDefinitions::getInstance()->getDefinitionByTable($tableName)){
                throw new NotFoundException("not a known table $tableName");
            }

            foreach($records as $entry) {
                foreach($entry as $key => $val){
                    if(!is_array($val)) continue;
                    $entry[$key] = json_encode($val);
                }

                SystemDeploymentCR::writeDBEntry($tableName, $entry['id'], $entry, $tableName);
            }
        }

        SpiceCache::instance()->resetFull();

        return $response->withJson(['status' => 'success']);
    }

    /**
     *
     * @param Request $request
     * @param Response $response
     * @param array $args
     * @return Response
     * @throws Exception
     */
    public function deleteTablesRecords(Request $request, Response $response, array $args): Response
    {
        $current_user = AuthenticationController::getInstance()->getCurrentUser();

        if (!AdministrationAccess::isAdministrator($request)) {
            throw (new ForbiddenException('No administration privileges.'))->setErrorCode('notAdmin');
        }

        $postBody = $request->getQueryParams();

        foreach ($postBody as $tableName => $records) {

            if(!SpiceDictionaryDefinitions::getInstance()->getDefinitionByTable($tableName)){
                throw new NotFoundException("not a known table $tableName");
            }

            foreach(json_decode($records) as $id) {
                SystemDeploymentCR::deleteDBEntry($tableName, $id, $tableName);
            }
        }

        SpiceCache::instance()->resetFull();

        return $response->withJson(['status' => 'success']);
    }

    /**
     * get tables records
     * @param Request $request
     * @param Response $response
     * @param array $args
     * @return Response
     * @throws Exception
     */
    public function getTablesRecords(Request $request, Response $response, array $args): Response
    {
        $current_user = AuthenticationController::getInstance()->getCurrentUser();
        $db = DBManagerFactory::getInstance();

        if (!AdministrationAccess::isAdministrator($request)) {
            throw ( new ForbiddenException('No administration privileges.'))->setErrorCode('notAdmin');
        }

        $records = [];
        $tableNames = json_decode($request->getQueryParams()['tables']);

        foreach ($tableNames as $tableName) {

            if(!SpiceDictionaryDefinitions::getInstance()->getDefinitionByTable($tableName)){
                throw new NotFoundException("not a known table $tableName");
            }

            $records[$tableName] = [];

            $entries = $db->query("SELECT * FROM $tableName");

            while ($entry = $db->fetchByAssoc($entries)) {
                $entry = SpiceDictionary::getInstance()->decryptSensitiveFields($tableName, $entry);
                $records[$tableName][$entry['id']] = array_map('html_entity_decode', $entry);
            }
        }

        return $response->withJson($records);
    }

}