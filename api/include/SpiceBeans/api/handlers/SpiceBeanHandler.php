<?php
/***** SPICE-HEADER-SPACEHOLDER *****/

namespace SpiceCRM\includes\SpiceBeans\api\handlers;

use SpiceCRM\includes\AddressReferences\AddressReferences;
use SpiceCRM\includes\authentication\AuthenticationController;
use SpiceCRM\includes\ErrorHandlers\BadRequestException;
use SpiceCRM\includes\ErrorHandlers\ConflictException;
use SpiceCRM\includes\ErrorHandlers\Exception;
use SpiceCRM\includes\ErrorHandlers\ForbiddenException;
use SpiceCRM\includes\ErrorHandlers\NotFoundException;
use SpiceCRM\includes\Logger\LoggerManager;
use SpiceCRM\includes\SpiceBeans\BeanFactory;
use SpiceCRM\includes\SpiceBeans\SpiceBean;
use SpiceCRM\includes\SpiceBeans\SpiceModules;
use SpiceCRM\includes\SpiceDictionary\database\DBManagerFactory;
use SpiceCRM\includes\SpiceDictionary\SpiceDictionary;
use SpiceCRM\includes\SpiceDictionary\SpiceDictionaryLink;
use SpiceCRM\includes\SpiceDictionary\SpiceDictionaryLinks;
use SpiceCRM\includes\SpiceFTSManager\ElasticHandler;
use SpiceCRM\includes\SpiceFTSManager\SpiceFTSBeanHandler;
use SpiceCRM\includes\SpiceFTSManager\SpiceFTSHandler;
use SpiceCRM\includes\SpiceFTSManager\SpiceFTSUtils;
use SpiceCRM\includes\SpiceLanguages\SpiceLanguageManager;
use SpiceCRM\includes\SpiceTags\SpiceTagsHandler;
use SpiceCRM\includes\SugarObjects\LanguageManager;
use SpiceCRM\includes\SugarObjects\SpiceConfig;
use SpiceCRM\includes\SysModuleFilters\SysModuleFilters;
use SpiceCRM\includes\TimeDate;
use SpiceCRM\includes\utils\ArrayUtils;
use SpiceCRM\includes\utils\SecurityUtils;
use SpiceCRM\includes\utils\SpiceUtils;
use SpiceCRM\modules\SpiceACL\SpiceACL;
use SpiceCRM\modules\UserPreferences\UserPreference;
use stdClass;

/*
 * This File is part of KREST is a Restful service extension for SugarCRM
 *
 * Copyright (C) 2015 SpiceCRM Flexco
 *
 * you can contat us at info@spicecrm.io
 *
 * This program is free software; you can redistribute it and/or modify it under the terms of the GNU General Public License as published by the Free Software Foundation; either version 2 of the License, or (at your option) any later version.
 *
 * This program is distributed in the hope that it will be useful, but WITHOUT ANY WARRANTY; without even the implied warranty of MERCHANTABILITY or FITNESS FOR A PARTICULAR PURPOSE. See the GNU General Public License for more details.
 *
 * You should have received a copy of the GNU General Public License along with this program; if not, write to the Free Software Foundation, Inc., 59 Temple Place, Suite 330, Boston, MA 02111-1307 USA
 */

class SpiceBeanHandler
{

    var $app = null;
    var $sessionId = null;
    var $requestParams = [];
    var $excludeAuthentication = [];
    var $spiceFavoritesClass = null;

    public function __construct($app = null)
    {
        $this->app = $app;

    }

    protected function _trackAction(string $action, string $module, SpiceBean $bean): void {
        $action = strtolower($action);
        //Skip save, tracked in SpiceBean instead
        if ($action == 'save') {
            return;
        }

        $tracker = BeanFactory::getBean('Trackers');
        $tracker->monitor_id = SpiceUtils::createGuid();
        $tracker->user_id = AuthenticationController::getInstance()->getCurrentUser()->id;
        $tracker->module_name = $module;
        $tracker->action = $action;
        $tracker->date_modified = TimeDate::getInstance()->nowDb();
        $tracker->visible = (($action == 'detailview') || ($action == 'editview')) ? 1 : 0;
        $tracker->item_id = $bean->id;
        $tracker->item_summary = $bean->get_summary_text();
        $tracker->session_id = session_id();
        $tracker->save();
    }

    /**
     * @deprecated
     * @param $modules
     * @param $lang
     * @return array
     */
    public function get_mod_language($modules, $lang)
    {
        $modLang = [];

//        foreach ($modules as $module)
//            $modLang[$module] = return_module_language($lang, $module, true);

        return $modLang;
    }

    /**
     * reads the fields parameter of a list, record, search or related request: a JSON array or a comma separated list of field names; null to return all fields, also for "*"
     * @param mixed $fields
     * @return string[]|null
     */
    public static function parseListFields(mixed $fields): ?array
    {
        if ($fields === '*') return null;
        if (is_string($fields)) {
            $decoded = json_decode(html_entity_decode($fields), true);
            $fields = is_array($decoded) ? $decoded : explode(',', $fields);
        }
        if (!is_array($fields)) return null;

        $fields = array_values(array_filter(array_map(fn($field): string => trim((string)$field), $fields)));

        return empty($fields) || in_array('*', $fields, true) ? null : $fields;
    }

    /**
     * load a saved module list definition by its id and mark it as last used now
     * @param string $listId
     * @return array|false the sysmodulelists row, false when no list has that id
     */
    private function loadModuleList(string $listId): array|false
    {
        $db = DBManagerFactory::getInstance();
        $quotedListId = $db->quoted($listId);
        $listDef = $db->fetchByAssoc($db->query("SELECT * FROM sysmodulelists WHERE id = $quotedListId"));
        $db->query("UPDATE sysmodulelists SET date_last_used = " . $db->quoted(TimeDate::getInstance()->nowDb()) . " WHERE id = $quotedListId");
        return $listDef;
    }

    /**
     * prepare filter context when the list ist retrieved within a bean context
     * @param array $searchParams
     * @return void
     */
    private function prepareFilterContext(array &$searchParams)
    {
        $searchParams['filtercontext'] = json_decode($searchParams['filtercontext']);

        if (!empty($searchParams['filtercontext']->module)) {

            if (!empty($searchParams['filtercontext']->data)) {
                $contextBean = BeanFactory::getBean($searchParams['filtercontext']->module);
                foreach ($searchParams['filtercontext']->data as $field => $value) {
                    $contextBean->$field = $value;
                }
                $searchParams['filtercontext'] = $contextBean;

            } else {
                $searchParams['filtercontext'] = BeanFactory::getBean($searchParams['filtercontext']->module, $searchParams['filtercontext']->id);
            }
        }
    }

    public function get_bean_list($beanModule, $searchParams, $addwhere = "")
    {
        $returnFields = $this->parseListFields($searchParams['fields'] ?? null);

        $this->prepareFilterContext($searchParams);

        $retArray = [];

        // acl check if user can list
        if (!SpiceACL::getInstance()->checkAccess($beanModule, 'list', true))
            throw (new ForbiddenException("Forbidden to list in module $beanModule."))->setErrorCode('noModuleList');

        // check if the bean can be instantiated
        $thisBean = BeanFactory::getBean($beanModule);
        if (!$thisBean)
            throw new NotFoundException("No Bean found for $beanModule!");

        // prepare the returning array for the beans
        $beanData = [];

        if (!empty($searchParams['listid']) && $searchParams['listid'] != 'owner' && $searchParams['listid'] != 'all') {
            $listDef = $this->loadModuleList((string) $searchParams['listid']);
        }

        if ($searchParams['limit'] == -99 or $searchParams['limit'] === 'all') {
            $searchParams['limit'] = SpiceConfig::getInstance()->config['getAllLimit'] ?: 10000;
        }

        $searchParams['start'] = $searchParams['offset']; // Temporary workaround because GET parameter "start" AND "offset" is used.

        // determine the path for the list creation
        if (@$searchParams['source'] !== 'db'
            and SpiceFTSHandler::getInstance()->checkModule($beanModule, true)
            and SpiceFTSHandler::getInstance()->checkFilterDefs($beanModule, json_decode(html_entity_decode($listDef['filterdefs'])))
            and SpiceFTSHandler::getInstance()->checkFilterDefs($beanModule, json_decode(html_entity_decode($searchParams['filter'])))
            and SpiceFTSHandler::getInstance()->checkFilterID($beanModule, $searchParams['modulefilter'])
        ) {
            //  $results = SpiceFTSHandler::getInstance()->getGlobalSearchResults([$beanModule], $searchParams['searchterm'])
            $searchParams['records'] = $searchParams['limit'];
            $result = SpiceFTSHandler::getInstance()
                ->getModuleSearchResults(
                    $beanModule,
                    $searchParams['searchterm'],
                    json_decode($searchParams['searchtags']),
                    $searchParams,
                    json_decode(html_entity_decode($searchParams['aggregates']), true),
                    json_decode($searchParams['sortfields'], true)
                        ?: []);
            $totalcount = $result['total'];
            foreach ($result['hits'] as $hit) {
                // load the Bean
                $thisBean = BeanFactory::getBean($beanModule, $hit['_id'], ['encode' => false, 'forceRetrieve' => true]);

                // if we had an error retrieving continue
                // but reduce the totalcount by one so in case this is a limited list there is no attempt to load more
                if (!$thisBean) {
                    $totalcount--;
                    continue;
                }

                // get the list details
                $thisBean->retrieveListDetails();

                // map and add to the array
                $beanData[] = $this->mapBeanToArray($beanModule, $thisBean, (isset($searchParams['resolvelinks']) ? $searchParams['resolvelinks'] : false ), true, $returnFields);
            }
            $retArray['aggregations'] = $result['aggregations'];
            $retArray['buckets'] = $result['buckets'];
            $retArray['source'] = 'fts';
        } else {

            $listData = $this->getBeanDBList($beanModule, $thisBean, $listDef, $searchParams);

            $beanData = $listData['beanData'];
            $totalcount = $listData['totalCount'];

            $retArray['buckets'] = $listData['buckets'];
            $retArray['source'] = 'db';
        }

        $retArray['totalcount'] = $totalcount;
        $retArray['list'] = $beanData;

        return $retArray;
    }


    /**
     * checks that the given name is a database column of the bean's own table
     * @param SpiceBean $bean
     * @param mixed $fieldName
     * @return bool
     */
    private function isBeanDbField(SpiceBean $bean, $fieldName): bool
    {
        if (!is_string($fieldName) || !preg_match('/^\w+$/', $fieldName)) return false;
        $fieldDef = $bean->field_defs[$fieldName] ?? null;
        return is_array($fieldDef) && (empty($fieldDef['source']) || $fieldDef['source'] == 'db');
    }

    /**
     * prepares the query for the Database Search, false when a relate filter matches no records
     *
     * @param string $beanModule
     * @param SpiceBean $thisBean
     * @param array|null $listDef
     * @param array $searchParams
     * @return array|false
     * @throws BadRequestException when a filter condition names a field that is not a database field of the module
     * @throws \Exception when a date value or an amount of days, months or years in a filter condition cannot be parsed
     */
    public function prepareBeanDBListQuery($beanModule, $thisBean, $listDef, $searchParams)
    {
        // BWC: reduce number of fields and related tables to search on
        $create_new_list_query_filter = [];

        $current_user = AuthenticationController::getInstance()->getCurrentUser();

        // initialize the where Clauses
        $whereClauses = [];

        // build the where clause if searchterm is specified
        if (!empty($searchParams['searchterm'])) {
            $searchtermArray = explode(' ', $searchParams['searchterm']);
            $db = DBManagerFactory::getInstance();
            foreach ($searchtermArray as $thisSearchterm) {
                $thisSearchterm = $db->quote($thisSearchterm);
                $searchTerms = [];
                $searchTermFields = $searchParams['searchtermfields'] ? json_decode(html_entity_decode($searchParams['searchtermfields']), true) : [];

                if ($searchTermFields) {
                    foreach ($searchTermFields as $fieldName) {
                        if (!is_string($fieldName) || !isset($thisBean->field_defs[$fieldName])) continue;
                        switch ($thisBean->field_defs[$fieldName]['type']) {
                            case 'relate':
                            case 'link':
                                break;
                            default:
                                if ($this->isBeanDbField($thisBean, $fieldName)) {
                                    $searchTerms[] = $thisBean->_tablename . '.' . $fieldName . ' like \'%' . $thisSearchterm . '%\'';
                                }
                                break;
                        }

                        // BWC: reduce number of fields and related tables to search on: those meant for unified search will do.
                        if ($thisBean->field_defs[$fieldName]['unified_search']) {
                            $create_new_list_query_filter[$fieldName] = true;
                        }
                    }
                } else {
                    foreach ($thisBean->field_defs as $fieldName => $fieldData) {
                        if ($fieldData['unified_search'] && $fieldData['source'] != 'non-db')
                            $searchTerms[] = $thisBean->_tablename . '.' . $fieldName . ' like \'%' . $thisSearchterm . '%\'';
                    }
                }

                if (count($searchTerms) > 0) {
                    $whereClauses[] = '(' . implode(' OR ', $searchTerms) . ')';
                }
            }
        }

        // get the index settings
        $settings = SpiceFTSUtils::getBeanIndexSettings($beanModule);
        // check for geotags
        if ($searchParams['searchgeo'] && $settings['geosearch']) {
            $searchParams['searchgeo'] = json_decode($searchParams['searchgeo']);
            $geoLat = (float) ($searchParams['searchgeo']->lat ?? 0);
            $geoLng = (float) ($searchParams['searchgeo']->lng ?? 0);
            $geoRadius = (float) ($searchParams['searchgeo']->radius ?? 0);
            $geoCondition = "(6371*acos(cos(radians( {$geoLat}))*cos(radians({$thisBean->_tablename}.{$settings['geolat']}))*cos(radians({$thisBean->_tablename}.{$settings['geolng']})-radians({$geoLng}))+sin(radians({$geoLat}))*sin(radians({$thisBean->_tablename}.{$settings['geolat']})))) < {$geoRadius}";
            $whereClauses[] = "({$geoCondition})";
        }


        if (!empty($searchParams['relatefilter'])) {
            $relateFilter = json_decode($searchParams['relatefilter']);
            $relateSeed = BeanFactory::getBean($relateFilter->module, $relateFilter->id);
            $relateSeed->load_relationship($relateFilter->relationship);
            $relatedBeans = $relateSeed->get_linked_beans($relateFilter->relationship, $relateSeed->field_defs[$relateFilter->relationship]['module'], [], 0, -99);

            // if we found none return false
            if (count($relatedBeans) == 0) return false;

            $relatedids = [];
            foreach ($relatedBeans as $relatedBean) {
                $relatedids[] = $relatedBean->id;
            }
            $addFilters[] = ["terms" => ["id" => $relatedids]];
            $whereClauses[] = "({$thisBean->_tablename}.id IN ('" . implode("','", $relatedids) . "'))";
        }


        $moduleFilter = new SysModuleFilters();
        $moduleFilter->filtermodule = $beanModule;
        if (!empty($searchParams['filter'])) {
            $listWhereClause = $moduleFilter->buildSQLWhereClauseForGroup(json_decode(html_entity_decode($searchParams['filter'])), $thisBean->_tablename, $beanModule);
            if ($listWhereClause) {
                $whereClauses[] = '(' . $listWhereClause . ')';
            }
        }

        // handle the listid
        if (!empty($searchParams['listid'])) {
            switch ($searchParams['listid']) {
                case 'all':
                    // show only active items
                    if(property_exists($thisBean, 'is_inactive')) {
                        $whereClauses[] = '( is_inactive = 0)';
                    }
                    break;
                case 'owner':
                    $searchParams['owner'] = true;
                    $whereClauses[] = '( assigned_user_id = \'' . $current_user->id .'\')';

                    // show only active items
                    if(property_exists($thisBean, 'is_inactive')) {
                        $whereClauses[] = '( is_inactive = 0)';
                    }
                    break;
                default:
                    $filterdefs = json_decode(html_entity_decode($listDef['filterdefs']));
                    if ($filterdefs) {

                        $listWhereClause = $moduleFilter->buildSQLWhereClauseForGroup($filterdefs, $thisBean->_tablename, $beanModule);
                        if ($listWhereClause) {
                            $whereClauses[] = '(' . $listWhereClause . ')';
                        }
                    }
                    break;
            }
        }

        if (!empty($searchParams['modulefilter'])) {
            $filterWhere = $moduleFilter->generateWhereClauseForFilterId($searchParams['modulefilter'], null, $searchParams['filtercontext']);
            if ($filterWhere) {
                $whereClauses[] = '(' . $filterWhere . ')';
            }
        }

        // add global filter if fts setings are defined so the filter is also applied here
        $indexSettings = SpiceFTSUtils::getBeanIndexSettings($beanModule);
        if (!empty($indexSettings['globalfilter'])) {
            $filterWhere = $moduleFilter->generateWhereClauseForFilterId($indexSettings['globalfilter'], null, $searchParams['filtercontext']);
            if ($filterWhere) {
                $whereClauses[] = '(' . $filterWhere . ')';
            }
        }

        $addJoins = '';

        //  add a sort criteria
        if (!empty($searchParams['sortfield'])) {
            if (!json_decode(html_entity_decode($searchParams['sortfield']))) {

                $sortfield = '';
                # Andreas Glöckl, 2018-08-22.
                # In case of a non-db field:
                # It can´t be used in the db request, so "sort_on" (and optional "sort_on2") should have been defined in vardefs.
                # The field name(s) in "sort_on" (and "sort_on2") are used instead. They are real/existing db fields.
                # Better would be an array ( "sort_fields"=>array("nameOfField1","nameOfField2",...) ), but "sort_on"/"sort_on2" is already implemented and used elsewhere, so I use it here.
                if (isset(SpiceDictionary::getInstance()->getDefs($thisBean->_objectname)['fields'][$searchParams['sortfield']]['sort_on'][0]))
                    $sortfield = SpiceDictionary::getInstance()->getDefs($thisBean->_objectname)['fields'][$searchParams['sortfield']]['sort_on'];
                if (isset(SpiceDictionary::getInstance()->getDefs($thisBean->_objectname)['fields'][$searchParams['sortfield']]['sort_on2'][0]))
                    $sortfield .= ', ' . SpiceDictionary::getInstance()->getDefs($thisBean->_objectname)['fields'][$searchParams['sortfield']]['sort_on2'];
                if (!isset($sortfield[0])) $sortfield = $searchParams['sortfield'];

                $searchParams['orderby'] = $sortfield . ' ' . ($searchParams['sortdirection'] ? strtoupper($searchParams['sortdirection']) : 'ASC');

            } else {
                $sortObject = json_decode(html_entity_decode($searchParams['sortfield']));
                $searchParams['orderby'] = ($searchParams['sortdirection'] ? strtoupper($searchParams['sortdirection']) : 'ASC');
            }
        } else if (!empty($searchParams['sortfields'])) {
            $orderbys = [];
            $sortFields = json_decode(html_entity_decode($searchParams['sortfields']), true);
            foreach ($sortFields as $sortField) {
                $sf = $sortField['sortfield'];
                if (isset(SpiceDictionary::getInstance()->getDefs($thisBean->_objectname)['fields'][$sortField['sortfield']]['sort_on'][0]))
                    $sf = SpiceDictionary::getInstance()->getDefs($thisBean->_objectname)['fields'][$sortField['sortfield']]['sort_on'];
                if (isset(SpiceDictionary::getInstance()->getDefs($thisBean->_objectname)['fields'][$sortField['sortfield']]['sort_on2'][0]))
                    $sf .= ', ' . SpiceDictionary::getInstance()->getDefs($thisBean->_objectname)['fields'][$sortField['sortfield']]['sort_on2'];

                $orderbys[] = $sf . ' ' . ($sortField['sortdirection'] ? strtoupper($sortField['sortdirection']) : 'ASC');
            }
            $searchParams['orderby'] = implode(', ', $orderbys);
        }


        // $beanList = $thisBean->get_list($searchParams['orderby'], $searchParams['whereclause'], $searchParams['offset'], $searchParams['limit']);
        $queryArray = $thisBean->create_new_list_query($searchParams['orderby'], implode(' AND ', $whereClauses), $create_new_list_query_filter, [], false, '', true, $thisBean, true);

        // any additional joins we might have gotten
        $queryArray['from'] .= ' ' . $addJoins;
        $queryArray['secondary_from'] .= ' ' . $addJoins;

        // build the query
        return ['query' => $queryArray['select'] . $queryArray['from'] . $queryArray['where'] . $queryArray['order_by'], 'addjoins' => $addJoins, 'whereclauses' => $whereClauses];
    }

    /**
     * loads the list from the Database
     *
     * @param string $beanModule
     * @param SpiceBean $thisBean
     * @param array|null $listDef
     * @param array $searchParams
     * @return array{beanData: array, totalCount: int, buckets: array}
     * @throws BadRequestException when the bucket field, the bucket total field or a filter field is not a database field of the module
     * @throws \Exception when a date value or an amount of days, months or years in a filter condition cannot be parsed
     */
    private function getBeanDBList($beanModule, $thisBean, $listDef, $searchParams)
    {
        $returnFields = $this->parseListFields($searchParams['fields'] ?? null);
        $totalcount = 0;
        $beanData = [];
        $whereClauses = [];

        // process the query
        if (empty($searchParams['start']))
            $searchParams['start'] = 0;

        if (empty($searchParams['limit']))
            $searchParams['limit'] = SpiceConfig::getInstance()->config['list_max_entries_per_page'] ?: 25;


        $queryResult = $this->prepareBeanDBListQuery($beanModule, $thisBean, $listDef, $searchParams);

        // if no query is returned return empty
        if ($queryResult === false) {
            return ['beanData' => [], 'totalCount' => 0, 'buckets' => $searchParams['buckets'] ?: []];
        }

        $query = $queryResult['query'];
        $addJoins = $queryResult['addjoins'];


        $searchParams['buckets'] = json_decode($searchParams['buckets'], true);
        if ($searchParams['buckets'] && count($searchParams['buckets']) > 0) {
            if (!$this->isBeanDbField($thisBean, $searchParams['buckets']['bucketfield'] ?? null)) {
                throw new BadRequestException('invalid bucket field');
            }
            $bucketTotalField = $searchParams['buckets']['buckettotal'][0]['name'] ?? null;
            if ($searchParams['buckets']['buckettotal'] && !$this->isBeanDbField($thisBean, $bucketTotalField)) {
                throw new BadRequestException('invalid bucket total field');
            }
            $bucketTable = $thisBean->_tablename;

            foreach ($searchParams['buckets']['bucketitems'] as &$bucketitem) {
                $bucketValue = $thisBean->db->quote(is_scalar($bucketitem['bucket']) ? (string) $bucketitem['bucket'] : '');
                $bucketWhere = ["{$bucketTable}.{$searchParams['buckets']['bucketfield']} = '{$bucketValue}'"];

                // build a query for the bucket
                $bQueryArray = $thisBean->create_new_list_query($searchParams['orderby'], implode(' AND ', array_merge($queryResult['whereclauses'], $bucketWhere)), [], [], false, '', true, $thisBean, true);
                // any additional joins we might have gotten
                $bQueryArray['from'] .= ' ' . $addJoins;
                $bQueryArray['secondary_from'] .= ' ' . $addJoins;
                // build the query
                $query = $bQueryArray['select'] . $bQueryArray['from'] . $bQueryArray['where'] . $bQueryArray['order_by'];

                $beanList = $thisBean->process_list_query($query, $bucketitem['items'] ?: 0, $searchParams['limit'], $searchParams['limit']);

                foreach ($beanList['list'] as $thisBean) {
                    // retrieve the bean
                    $thisBean->retrieve();

                    // retrieve the additonal list details
                    $thisBean->retrieveListDetails();

                    // map and add to the array
                    $beanData[] = $this->mapBeanToArray($beanModule, $thisBean, false, true, $returnFields);
                }

                $bucketitem['items'] = $bucketitem['items'] + count($beanList['list']);

                $count_query = $thisBean->create_list_count_query($query);
                if (!empty($count_query)) {
                    // add a sum query to the copunt query
                    if ($searchParams['buckets']['buckettotal']) {
                        $count_query = str_replace("count(*) c", "count(*) c, sum({$bucketTable}.{$bucketTotalField}) total", $count_query);
                    }
                    // We have a count query.  Run it and get the results.
                    $result = $thisBean->db->query($count_query);
                    $assoc = $thisBean->db->fetchByAssoc($result);
                    if (isset($assoc['c'])) {
                        $bucketitem['total'] = (int)$assoc['c'];
                        $bucketitem['value'] = (float)$assoc['total'] ?: 0;
                        $bucketitem['values']['_bucket_agg_' . $searchParams['buckets']['buckettotal'][0]['name']] = (float)$assoc['total'] ?: 0;
                        $totalcount += $assoc['c'];
                    }
                }
            }

        } else {

            $beanList = $thisBean->process_list_query($query, $searchParams['start'], $searchParams['limit'], $searchParams['limit']);

            foreach ($beanList['list'] as $thisBean) {
                // retrieve the bean
                $thisBean->retrieve();

                // retrieve the additonal list details
                $thisBean->retrieveListDetails();

                $beanData[] = $this->mapBeanToArray($beanModule, $thisBean, false, true, $returnFields);
            }

            // get the count

            if ((isset($searchParams['count']) && $searchParams['count'] === true) || (!isset($searchParams['count']) && !SpiceConfig::getInstance()->config['disable_count_query'])) {
                $count_query = $thisBean->create_list_count_query($query);
                if (!empty($count_query)) {
                    // We have a count query.  Run it and get the results.
                    $result = $thisBean->db->query($count_query);
                    $assoc = $thisBean->db->fetchByAssoc($result);
                    if (!empty($assoc['c'])) {
                        $totalcount = $assoc['c'];
                    }
                }
            }

        }


        // ToDo: handle buckets in SQL query
        /*
        $searchParams['buckets'] = json_decode($searchParams['buckets'], true);
        if (count($searchParams['buckets']) > 0) {
            $aggregate_query = $thisBean->create_list_aggregate_query($query, $searchParams['buckets']['bucketfield'], 'SUM');
            if (!empty($aggregate_query)) {
                // We have a count query.  Run it and get the results.
                $aggregates = $thisBean->db->query($aggregate_query);
                $assoc = $thisBean->db->fetchByAssoc($aggregates);

            }
        }
        */

        return ['beanData' => $beanData, 'totalCount' => $totalcount, 'buckets' => $searchParams['buckets'] ?: []];
    }

    public function export_bean_list($beanModule, $searchParams)
    {
        global  $app_list_strings, $current_language;

        $app_list_strings = SpiceUtils::returnAppListStringsLanguage($current_language);

        // whitelist currencies modules
        $aclWhitelist = [
            'Currencies'
        ];

        // acl check if user can list
        if (!SpiceACL::getInstance()->checkAccess($beanModule, 'export', true) && !in_array($beanModule, $aclWhitelist))
            throw (new ForbiddenException("Forbidden to export module $beanModule."))->setErrorCode('noModuleList');

        $thisBean = BeanFactory::getBean($beanModule);

        if (!empty($searchParams['listid']) && $searchParams['listid'] != 'owner' && $searchParams['listid'] != 'all') {
            $listDef = $this->loadModuleList((string) $searchParams['listid']);
        }

        //var_dump($searchParams['fields'], html_entity_decode($searchParams['fields']));
        if ($searchParams['fields'] == '*') {
            // get all fields...
            $returnFields = [];
            foreach ($thisBean->field_defs as $field) {
                $returnFields[] = $field['name'];
            }
        } elseif (is_array($searchParams['fields'])) {
            $returnFields = $searchParams['fields'];
        } elseif (is_array(json_decode(html_entity_decode($searchParams['fields']), true))) {
            $returnFields = json_decode(html_entity_decode($searchParams['fields']), true);
        }

        // set filter fields for the bean query
        $filterFields = [];
        foreach ($returnFields as $returnField) {
            $filterFields[$returnField] = true;
        }

        // the list of beans
        $beans = [];

        // determine if we have selected ids to export or we export all
        if (isset($searchParams['ids']) && count($searchParams['ids']) > 0) {

            $searchParams['whereclause'] = "$thisBean->_tablename.id in ('" . join("','", $searchParams['ids']) . "')";

            $queryArray = $thisBean->create_new_list_query($searchParams['orderby'], $searchParams['whereclause'], $filterFields, [], false, '', true, $thisBean, true);

            // build the query
            $query = $queryArray['select'] . $queryArray['from'] . $queryArray['where'] . $queryArray['order_by'];
            $beanList = $thisBean->process_list_query($query, 0, 1000, 1000);
            foreach ($beanList['list'] as $thisBean) {
                // retrieve the bean to get the full fields
                $beans[] = $thisBean->retrieve();
            }
        } else {

            // check if we have an ft config

            if (@$searchParams['source'] !== 'db' and SpiceFTSHandler::getInstance()->checkModule($beanModule, true) and SpiceFTSHandler::getInstance()->checkFilterDefs($beanModule, json_decode(html_entity_decode($listDef['filterdefs']))) and SpiceFTSHandler::getInstance()->checkFilterDefs($beanModule, json_decode(html_entity_decode($searchParams['filter'])))) {
                //  $results = SpiceFTSHandler::getInstance()->getGlobalSearchResults([$beanModule], $searchParams['searchterm'])
                $searchParams['records'] = SpiceConfig::getInstance()->config['getAllLimit'] ?: 10000;
                $result = SpiceFTSHandler::getInstance()->getModuleSearchResults($beanModule, $searchParams['searchterm'], json_decode($searchParams['searchtags']), $searchParams, json_decode(html_entity_decode($searchParams['aggregates']), true), json_decode($searchParams['sortfields'], true) ?: []);
                foreach ($result['hits'] as $hit) {
                    $thisBean = BeanFactory::getBean($beanModule, $hit['_id']);
                    if (!$thisBean) continue;
                    $beans[] = $thisBean;
                }
            } else {

                $queryResult = $this->prepareBeanDBListQuery($beanModule, $thisBean, $listDef, $searchParams);
                if ($queryResult !== false) {
                    $query = $queryResult['query'];
                    $addJoins = $queryResult['addjoins'];
                    $beanList = $thisBean->process_list_query($query, 0, -99);
                    foreach ($beanList['list'] as $thisBean) {
                        // retrieve the bean to get the full fields
                        $beans[] = $thisBean->retrieve();
                    }
                }
            }
        }

        // determine the delimiter
        $delimiter = UserPreference::getDefaultPreference('export_delimiter') ?: ';';
        if (!empty(AuthenticationController::getInstance()->getCurrentUser()->getPreference('export_delimiter'))) $delimiter = AuthenticationController::getInstance()->getCurrentUser()->getPreference('export_delimiter');

        // determine the charset
        $supportedCharsets = mb_list_encodings();
        # $charsetTo = UserPreference::getDefaultPreference('default_charset');
        $charsetTo = UserPreference::getDefaultPreference('export_charset');
        if (!empty($postBody['charset'])) {
            if (in_array($postBody['charset'], $supportedCharsets)) $charsetTo = $postBody['charset'];
        } else {
            # if (in_array(AuthenticationController::getInstance()->getCurrentUser()->getPreference('default_export_charset'), $supportedCharsets)) $charsetTo = AuthenticationController::getInstance()->getCurrentUser()->getPreference('default_export_charset');
            if (in_array(AuthenticationController::getInstance()->getCurrentUser()->getPreference('export_charset'), $supportedCharsets)) $charsetTo = AuthenticationController::getInstance()->getCurrentUser()->getPreference('export_charset');
        }

        // prepare the output
        $fh = fopen('php://temp', 'rw');
        fputcsv(stream: $fh, fields: $returnFields, separator: $delimiter, escape: '');
        foreach ($beans as $thisBean) {
            $entryArray = [];
            foreach ($returnFields as $returnField){
                // set default values
                $linkedBean = null;
                $entryValue = '';

                // check linked fields i.e. assigned_user, modified_vy_user, created_by_user...
                if(in_array($thisBean->field_defs[$returnField]['type'], ['linked', 'linkeduser'])){
                    $linkedBean = BeanFactory::getBean($thisBean->field_defs[$returnField]['module'], $thisBean->{$thisBean->field_defs[$returnField]['id_name']}, ['relationships' => false]);
                    if($linkedBean && $linkedBean->id){
                        $entryValue = !empty($charsetTo) ? mb_convert_encoding($linkedBean->get_summary_text(), $charsetTo) : $linkedBean->get_summary_text();
                    }
                } else{
                    $entryValue = !empty($charsetTo) ? mb_convert_encoding($thisBean->$returnField, $charsetTo) : $thisBean->$returnField;
                }

                // allocate the value
                $entryArray[] = $entryValue;
            }
            fputcsv(stream: $fh, fields: $entryArray, separator: $delimiter, escape: '');
        }
        rewind($fh);
        $csv = stream_get_contents($fh);
        fclose($fh);

        return ['charset' => $charsetTo , 'csv' => $csv];
    }

    public function merge_bean($beanModule, $beanId, $requestParams)
    {
        // acl check if user can get the detail
        if (!SpiceACL::getInstance()->checkAccess($beanModule, 'delete', true))
            throw (new ForbiddenException("Forbidden to delete in module $beanModule."))->setErrorCode('noModuleDelete');

        $thisBean = BeanFactory::getBean($beanModule, $beanId);
        $thisBean->merge($requestParams);

    }

    public function get_bean_detail($beanModule, $beanId, $requestParams)
    {
        // acl check if user can get the detail
        if (!SpiceACL::getInstance()->checkAccess($beanModule, 'view', true))
            throw (new ForbiddenException("Forbidden to view in module $beanModule."))->setErrorCode('noModuleView');

        $thisBean = BeanFactory::getBean($beanModule, $beanId, ['encode' => false, 'forceRetrieve' => true]); //set encode to false to avoid things like ' being translated to &#039;
        if (!$thisBean) throw (new NotFoundException('Record not found.'))->setLookedFor(['id' => $beanId, 'module' => $beanModule]);

        if (!$thisBean->ACLAccess('view')) {
            throw (new ForbiddenException("not allowed to view this record"))->setErrorCode('noModuleView');
        }

        // load the view details
        $thisBean->retrieveViewDetails();

        if ($requestParams['trackaction']) {
            $this->_trackAction($requestParams['trackaction'], $beanModule, $thisBean);
        }

        return $this->mapBeanToArray($beanModule, $thisBean, true, true, self::parseListFields($requestParams['fields'] ?? null));
    }

    /**
     * find bean by string fields
     * @throws NotFoundException | ForbiddenException | BadRequestException
     */
    public function find_bean_by_string_fields($beanModule, $retrieveFields): array
    {
        // acl check if user can get the detail
        if (!SpiceACL::getInstance()->checkAccess($beanModule, 'view', true))
            throw (new ForbiddenException("Forbidden to view in module $beanModule."))->setErrorCode('noModuleView');

        $thisBean = BeanFactory::newBean($beanModule);

        # check if all the provided fields are module fields
        foreach ($retrieveFields as $field => $val) {
            if (!isset($thisBean->field_defs[$field])) {
                throw new BadRequestException("Module has no $field property");
            }
        }

        $thisBean->retrieve_by_string_fields($retrieveFields);

        if (empty($thisBean->id)) throw (new NotFoundException('Record not found.'));

        if (!$thisBean->ACLAccess('view')) {
            throw (new ForbiddenException("not allowed to view this record"))->setErrorCode('noModuleView');
        }

        // load the view details
        $thisBean->retrieveViewDetails();

        if ($retrieveFields['trackaction']) {
            $this->_trackAction($retrieveFields['trackaction'], $beanModule, $thisBean);
        }

        return $this->mapBeanToArray($beanModule, $thisBean);
    }

    /**
     * retrieves a bean based on an external id passed in
     *
     * @param $beanModule
     * @param $externalId
     * @param $requestParams
     * @return array
     * @throws BadRequestException
     * @throws ForbiddenException
     * @throws NotFoundException
     */
    public function get_bean_detail_by_external_id($beanModule, $externalId, $requestParams)
    {
        // acl check if user can get the detail
        if (!SpiceACL::getInstance()->checkAccess($beanModule, 'view', true))
            throw (new ForbiddenException("Forbidden to view in module $beanModule."))->setErrorCode('noModuleView');

        $thisBean = BeanFactory::getBean($beanModule); //set encode to false to avoid things like ' being translated to &#039;

        // check that we have an external id property on the module
        if(!isset($thisBean->field_defs['ext_id'])) {
            throw new BadRequestException('Module has no ext_id property');
        }

        if (!$thisBean->retrieve_by_string_fields(['ext_id' => $externalId])) {
            throw (new NotFoundException('Record not found.'))->setLookedFor(['ext_id' => $externalId, 'module' => $beanModule]);
        }

        // if id only is requested return only the id
        if($requestParams['idonly']){
            return ['id' => $thisBean->id];
        }

        if (!$thisBean->ACLAccess('view')) {
            throw (new ForbiddenException("not allowed to view this record"))->setErrorCode('noModuleView');
        }

        // load the view details
        $thisBean->retrieveViewDetails();

        if ($requestParams['trackaction']) {
            $this->_trackAction($requestParams['trackaction'], $beanModule, $thisBean);
        }

        return $this->mapBeanToArray($beanModule, $thisBean);

    }

    public static function get_module_records_timeline($parentid, $findEnd, $startDate, $endDate = '', $searchterm = '', $own = '', $objects = []): array
    {
        $current_user = AuthenticationController::getInstance()->getCurrentUser();

        // gets the modules we have to search in for records
        $modules = SpiceFTSUtils::getTimelineModules();
        $moduleQueries = [];
        $queryModules = [];
        $totalCount = 0;
        $postFilters = [];
        if(ArrayUtils::arraySearchInsensitive('Modules', $objects) !== false) $objects = [];

        // all modules that potentially could be listed
        $candidateModules = [];

        // create an instance of the elastichandler
        $elastichandler = new ElasticHandler();



        foreach ($modules as $module => $moduleDetails) {


            // check acl access for the user as well as if a filter object is set
            //if(!SpiceACL::getInstance()->checkACLAccess($module, 'list') || ($objects && count($objects) > 0 && array_search_insensitive($module, $objects) === false)){
            if (!SpiceACL::getInstance()->checkAccess($module, 'list') || !$elastichandler->checkIndex($module)) {
                continue;
            }

            $candidateModules[] = $module;

            // if access is granted build the module query
            $beanHandler = new SpiceFTSBeanHandler($module);
            $moduleQuery = $beanHandler->getModuleSearchQuery($searchterm);

            $moduleQuery['bool']['filter']['bool']['must'][] = ['term' => ["_index" => SpiceFTSUtils::getIndexNameForModule($module)]];
            $moduleQuery['bool']['filter']['bool']['must'][] = ['match' => ["_activityparentids" => $parentid]];


            // builds a query to get the whole amount of module records which we can access
            if($findEnd) {
                $EndQuery = $moduleQuery;
                $EndQuery['bool']['filter']['bool']['must'][] = ['range' => ['_activitydate' => ['lt' => $startDate]]];
                $CountQueries[] = $EndQuery;
            }


            // build the module query depending on the given end Date
            if($endDate !== '') {
                $moduleQuery['bool']['filter']['bool']['must'][] = ['range' => ['_activitydate' => ['gte' => $endDate, 'lt' => $startDate]]];
            } else {
                $moduleQuery['bool']['filter']['bool']['must'][] = ['range' => ['_activitydate' => ['lt' => $startDate]]];
            }

            switch ($own) {
                case 'assigned':
                    $moduleQuery['bool']['filter']['bool']['must'][] = ['term' => ["assigned_user_id" => $current_user->id]];
                    break;
                case 'created':
                    $moduleQuery['bool']['filter']['bool']['must'][] = ['term' => ["created_by" => $current_user->id]];
                    break;
            }

            $moduleQueries[] = $moduleQuery;

            // collect all modules we should query for building the search URL listing the indexes
            $queryModules[] = SpiceFTSUtils::getIndexNameForModule($module);


            if ($objects && count($objects) > 0 && ArrayUtils::arraySearchInsensitive($module, $objects) === false) {
                $postFilters[] = [
                    'term' => ['_index' => SpiceFTSUtils::getIndexNameForModule($module)]
                ];
            }
        }

        // if we do not have any modules to query - return an empty response
        if(count($moduleQueries) === 0) {
            return ['records' => [], 'totalCount' => 0, 'TimelineModules' => []];
        }

        // main query
        $query = [
            "size" => 24,
            "query" => [
                'bool' => [
                    'should' => $moduleQueries
                ]
            ],
            "sort" => [['_activitydate' => ['order' => 'desc']]]
        ];

        if (count($postFilters) > 0) {
            $query['post_filter'] = [
                "bool" => [
                    "must_not" => $postFilters
                ]
            ];
        }

        // to get the number of module records we can load
        if($findEnd) {
            $countQuery = [
                "size" => 0,
                "query" => [
                    'bool' => [
                        'should' => $CountQueries
                    ]
                ]
            ];
            if (count($postFilters) > 0) {
                $countQuery['post_filter'] = [
                    "bool" => [
                        "must_not" => $postFilters
                    ]
                ];
            }
            $totalCount = $elastichandler->getHitsTotalValue($elastichandler->queryArray('POST', join(',', $queryModules) . '/_search', [], $countQuery));
        }

        $results = $elastichandler->queryArray('POST', join(',', $queryModules) . '/_search', [], $query);


        // gets the found records
        $items = [];


        foreach ($results['hits']['hits'] as &$hit) {
            if(!$seed = BeanFactory::getBean($elastichandler->getHitModule($hit), $hit['_id'])){
                LoggerManager::getLogger()->fatal('elastic', ['message' => __CLASS__. 'on line '.__LINE__.': no '.$elastichandler->getHitModule($hit).' found with id='.$hit['_id'].'. Check if bean is indexed properly', 'data' => $hit]);
                continue;
            }

            // get the email addresses
            $krestHandler = new SpiceBeanHandler();

            $items[] = [
                'id' => $seed->id,
                'module' => $elastichandler->getHitModule($hit),
                'date' => $hit['_source']['_activitydate'],
                'related_ids' => $hit['_source']['related_ids'],
                'record_Type' => 'module',
                'data' => $krestHandler->mapBeanToArray($elastichandler->getHitModule($hit), $seed, false)
            ];
        }

        $recordSearch = !$findEnd || $totalCount !== 0;
        $counts = ['modulesTook' => count($items), 'totalModules' => $totalCount, 'auditsTook' => 0, 'totalAudits' => 0];

        return ['records' => $items, 'counts' => $counts, 'TimelineModules' => $candidateModules, 'moduleSearch' => $recordSearch, 'auditSearch' => false];
    }

    public function get_timeline_records($beanModule, $beanId, $body): array
    {
        // get all essential params
        $startDate = $body['startDate'];
        $endDate = $body['endDate'];
        $moduleSearch = $body['moduleSearch'];
        $auditSearch = $body['auditSearch'];
        $searchterm = $body['searchTerm'];
        $own = $body['own'];
        $objects = json_decode($body['objects']);
        $timeRangeStart = $body['timeRangeStart'];
        $findEnd = false;


        // check if we cann access an audit_log
        $thisBean = BeanFactory::getBean($beanModule, $beanId);
        $isAudit = $thisBean->is_AuditEnabled();

        $timelineModules = [];


        foreach (SpiceFTSUtils::getTimelineModules() as $module => $moduleDetails) {
            $timelineModules[] = $module;
        }
        $modules = $isAudit? array_merge(['auditLog'], $timelineModules) : $timelineModules;

        // checks if we have a startDate
        if (!$startDate)
        {
            $findEnd = true;
            $startDate = date("Y-m-d H:i:s");
        }

        if($startDate === $timeRangeStart) {
            $findEnd = true;
        }

        // returns if searching for module and audit records is deactivated
        if(!$moduleSearch && (!$auditSearch || !$isAudit || $own === 'assigned'))
        {
            $data = ['counts' => ['totalModules' => 0, 'modulesTook' => 0, 'totalAudits' => 0, 'auditsTook' => 0], 'endDate' => $endDate, 'records' => []];
            $moduleSearch = false;
            $auditSearch = false;
            $point = 5;
        }

        // handles the search process if searching for module records is deactivated
        elseif((count($objects) === 1 && $objects[0] === 'auditLog'))
        {
            // collecting necessary data for the further search process
            $moduleSearch = false;
            $auditSearch = true;
            $point = 7;

        }

        // handles the search process if searching for audit records is not allowed or deactivated
        elseif(!$isAudit || $searchterm !== '' || $own === 'assigned' ||
            (count($objects) >= 1 && ArrayUtils::arraySearchInsensitive('auditLog', $objects) === false))
        {
            // collecting necessary data for the further search process
            $moduleSearch = true;
            $auditSearch = false;
            $point = 7;
        }

        if($moduleSearch && $auditSearch) {
            $auditOverview = self::get_auditlog_for_timeline($beanModule, $beanId, false, $startDate, '', $own, true);
            $auditSearch = $auditOverview['auditSearch'];
            $endDate = $auditOverview['endDate'];
        }

        if($moduleSearch) {
            $data = self::get_module_records_timeline($beanId, $findEnd, $startDate, $endDate, $searchterm, $own, $objects);
            if($data['counts']['modulesTook'] > 24) $endDate = end($data['records'])['date'];
            $moduleData = $data;
            $moduleSearch = $data['moduleSearch'];
        }

        if($auditSearch) {
            $endDate = $moduleSearch? $endDate : '';
            $data = self::get_auditlog_for_timeline($beanModule, $beanId, $findEnd, $startDate, $endDate, $own);

            $auditData = $data;
        }

        if($auditSearch && $moduleSearch) {
            $data = self::get_records_merged_for_timeline($moduleData, $auditData);
            $point = 1;
        }

        $endDate = !end($data['records'])['date']? '' : end($data['records'])['date'];
        $records = self::add_Date_Dividers($data['records'], $startDate, $findEnd);
        $counts = $data['counts'];

        return ['point' => $point, 'records' => $records, 'moduleSearch' => $moduleSearch, 'auditSearch' => $auditSearch, 'endDate' => $endDate, 'counts' => $counts, 'timelineModules' => $modules];
    }



    public function get_records_merged_for_timeline($moduleData, $auditData): array
    {
        $records = array_merge($moduleData['records'], $auditData['records']);

        // sorts the records by date
        usort($records, function($element1, $element2) {

            $v1 = strtotime($element1['date']);

            $v2 = strtotime($element2['date']);

            return $v2 - $v1;
        });

        $counts = ['totalModules' => $moduleData['counts']['totalModules'], 'modulesTook' => $moduleData['counts']['modulesTook'], 'totalAudits' => $auditData['counts']['totalAudits'],'auditsTook' => $auditData['counts']['auditsTook']];

        return ['records' => $records, 'counts' => $counts];
    }

    public function add_Date_Dividers($records, $startDate, $findEnd)
    {
        $dates = [];
        $lastDates = [];
        $lastDate = '';

        foreach($records as $recordIndex => $record) {

            if(!$lastDate) $lastDate = date('Y-m', strtotime($startDate));


            $date = date('Y-m', strtotime($record['date']));

            if($findEnd && $recordIndex === 0) $lastDate = '0';
            elseif ($date !== $lastDate) {
                $records[intval($recordIndex)]['divider'] = $date;
            }
            $lastDates[] = $lastDate;
            $dates[] = $date;
            $lastDate = $date;

        }

        return $records;
    }

    /**
     * the audit log entries of a record for the timeline, or only their count and the oldest date when count is set
     * @param string $beanModule
     * @param string $beanId
     * @param bool $findEnd
     * @param string|null $startDate
     * @param string $endDate
     * @param string $own
     * @param bool $count
     * @return array
     * @throws ForbiddenException when the user may not view the module
     * @throws NotFoundException when the record does not exist
     */
    public function get_auditlog_for_timeline($beanModule, $beanId, $findEnd = false, $startDate = null, $endDate = '', $own = '', $count = false)
    {

        $db = DBManagerFactory::getInstance();

        // acl check if user can get the detail
        if (!SpiceACL::getInstance()->checkAccess($beanModule, 'view', true))
            throw (new ForbiddenException("Forbidden to view in module $beanModule."))->setErrorCode('noModuleView');


        $thisBean = BeanFactory::getBean($beanModule, $beanId);
        if (!isset($thisBean->id)) throw (new NotFoundException('Record not found.'))->setLookedFor(['id' => $beanId, 'module' => $beanModule]);

        $currentUser = $db->quote(AuthenticationController::getInstance()->getCurrentUser()->id);
        $totalCount = 0;
        $beanId = $db->quote($thisBean->id);
        $startDate = $db->quote((string) $startDate);
        $endDate = $db->quote((string) $endDate);

        // define the queries
        if($own === 'created' || $own === 'assigned') {
            $CQuery = "SELECT b.id, DATE_FORMAT(b.date_created, '%Y-%m') dateCreatedMonth, b.date_created dateCreatedExact, COUNT(b.trans_id) id_count FROM (SELECT a.id, a.transaction_id trans_id, a.date_created FROM " . $thisBean->get_audit_table_name() . " a WHERE a.created_by = '$currentUser' AND a.parent_id = '$beanId' AND a.date_created < '$startDate' GROUP BY trans_id ORDER BY a.date_created ASC) b GROUP BY dateCreatedMonth ORDER BY dateCreatedMonth desc";
            $AMQuery = "SELECT al.*, au.user_name FROM " . $thisBean->get_audit_table_name() . " al LEFT JOIN users au ON al.created_by = au.id WHERE parent_id = '$beanId' AND al.created_by = '$currentUser' AND al.date_created >= '$endDate' AND al.date_created < '$startDate'";
            $AQuery = "SELECT al.*, au.user_name FROM " . $thisBean->get_audit_table_name() . " al LEFT JOIN users au ON al.created_by = au.id WHERE parent_id = '$beanId' AND al.created_by = '$currentUser' AND al.date_created < '$startDate' ORDER BY al.date_created DESC";
            $FEQuery = "SELECT COUNT(b.trans_id) totalCount FROM (SELECT a.transaction_id trans_id FROM " . $thisBean->get_audit_table_name() . " a WHERE a.created_by = '$currentUser' AND a.parent_id = '$beanId' AND a.date_created <= '$startDate' GROUP BY trans_id) b";
        } else {
            $CQuery = "SELECT b.id, DATE_FORMAT(b.date_created, '%Y-%m') dateCreatedMonth, b.date_created dateCreatedExact, COUNT(b.trans_id) id_count FROM (SELECT a.id, a.transaction_id trans_id, a.date_created FROM " . $thisBean->get_audit_table_name() . " a WHERE parent_id = '$beanId' AND a.date_created < '$startDate' GROUP BY trans_id ORDER BY a.date_created ASC) b GROUP BY dateCreatedMonth ORDER BY dateCreatedMonth desc";
            $AMQuery = "SELECT al.*, au.user_name FROM " . $thisBean->get_audit_table_name() . " al LEFT JOIN users au ON al.created_by = au.id WHERE parent_id = '$beanId' AND al.date_created >= '$endDate' AND al.date_created < '$startDate'";
            $AQuery = "SELECT al.*, au.user_name FROM " . $thisBean->get_audit_table_name() . " al LEFT JOIN users au ON al.created_by = au.id WHERE parent_id = '$beanId' AND al.date_created < '$startDate' ORDER BY al.date_created DESC";
            $FEQuery = "SELECT COUNT(b.trans_id) totalCount FROM (SELECT a.transaction_id trans_id FROM " . $thisBean->get_audit_table_name() . " a WHERE a.parent_id = '$beanId' AND a.date_created <= '$startDate' GROUP BY trans_id) b";
        }

        // calculates the whole amount of audit records we can access
        if($findEnd) {

            $auditRecords = $db->query($FEQuery);

            while ($auditRecord = $db->fetchByAssoc($auditRecords)) {
                $totalCount = intval($auditRecord['totalCount']);
            }
        }

        // loops over the records grouped by months and blocks the case of loading too many records
        // returns the amount of records and the date of the oldest one for the further module record search
        if($count) {
            $auditRecords = $db->query($CQuery);
            $records = 0;

            while ($auditRecord = $db->fetchByAssoc($auditRecords)) {

                $records += $auditRecord['id_count'];
                $date = $auditRecord['dateCreatedExact'];

                if($records >= 12) break;
            }
            $auditSearch = !$findEnd || $totalCount !== 0;
            return ['endDate' => $date, 'count' => $records, 'auditSearch' => $auditSearch];


        } elseif($endDate === '') {
            $auditRecords = $db->limitQuery($AQuery, 0, 20);
        } else {
            $auditRecords = $db->query($AMQuery);
        }

        $auditLog = [];
        $records = [];

        while ($auditRecord = $db->fetchByAssoc($auditRecords)) {
            $date = $auditRecord['date_created'];
            if (!isset($auditLog[$auditRecord['transaction_id']])) {
                $auditLog[$auditRecord['transaction_id']] = [
                    'id' => $auditRecord['transaction_id'],
                    'date' => $auditRecord['date_created'],
                    'created_by' => $auditRecord['created_by'],
                    'user_name' => $auditRecord['user_name'],
                    'record_Type' => 'audit',
                    'data' => []
                ];
            }

            // add the log record
            $auditLog[$auditRecord['transaction_id']]['data'][] = [
                'field_name' => $auditRecord['field_name'],
                'data_type' => $auditRecord['data_type'],
                'before_value_string' => $this->makeValueReadable($auditRecord['before_value_string']),
                'before_value_text' => $auditRecord['before_value_text'],
                'after_value_string' => $this->makeValueReadable($auditRecord['after_value_string']),
                'after_value_text' => $auditRecord['after_value_text'],
            ];
        }
        foreach($auditLog as $transaction_id => $audits) {
            $records[] = $audits;
        }

        $auditSearch = !$findEnd || $totalCount !== 0;
        $counts = ['modulesTook' => 0, 'totalModules' => 0, 'auditsTook' => count($records), 'totalAudits' => $totalCount];

        return ['records' => $records, 'counts' => $counts, 'endDate' => $date, 'auditSearch' => $auditSearch, 'moduleSearch' => false];
    }

    /**
     * the audit log of a record, optionally filtered by user name and field and grouped by transaction
     * @param string $beanModule
     * @param string $beanId
     * @param array{user?: string, field?: string, grouped?: bool} $params
     * @return array
     * @throws ForbiddenException when the user may not view the module
     * @throws NotFoundException when the record does not exist or its module is not audited
     */
    public function get_bean_auditlog($beanModule, $beanId, $params)
    {
        $db = DBManagerFactory::getInstance();
        $current_user = AuthenticationController::getInstance()->getCurrentUser();

        // acl check if user can get the detail
        if (!SpiceACL::getInstance()->checkAccess($beanModule, 'view', true))
            throw (new ForbiddenException("Forbidden to view in module $beanModule."))->setErrorCode('noModuleView');

        $thisBean = BeanFactory::getBean($beanModule, $beanId);
        if (!isset($thisBean->id)) throw (new NotFoundException('Record not found.'))->setLookedFor(['id' => $beanId, 'module' => $beanModule]);
        if (!$thisBean->is_AuditEnabled()) throw (new NotFoundException('Record not audit enabled.'))->setLookedFor(['id' => $beanId, 'module' => $beanModule])->setErrorCode('moduleNotAudited');

        $auditLog = [];


        // check field access and exclude all fields the user should not see
        $excludedFieldsSQL = '';
        if (!$current_user->is_admin) {
            $hiddenfields = [];
            // get the fields
            $fields = SpiceACL::getInstance()->getFieldAccess($thisBean, 'display', false);
            foreach ($fields as $field => $fieldcontrol) {
                if ($fieldcontrol == 1) {
                    $hiddenfields[] = $field;
                }
            }
            if(count($hiddenfields) > 0){
                $db->arrayQuote($hiddenfields);
                $excludedFieldsSQL = " AND field_name NOT IN ('". implode("','", $hiddenfields) ."')";
            }
        }


        $query = "SELECT al.*, au.user_name, au.first_name, au.last_name FROM " . $thisBean->get_audit_table_name() . " al LEFT JOIN users au ON al.created_by = au.id WHERE al.parent_id = '" . $db->quote($thisBean->id) . "' $excludedFieldsSQL";
        if ($params['user']) {
            $query .= " AND au.user_name like '%" . $db->quote((string) $params['user']) . "%'";
        }
        if ($params['field']) {
            $query .= " AND al.field_name = " . $db->quoted((string) $params['field']);
        }
        $query .= " ORDER BY date_created DESC";

        $auditRecords = $db->query($query);
        while ($auditRecord = $db->fetchByAssoc($auditRecords)) {
            if($params['grouped']){
                // add a record if we dont have it
                if(!isset($auditLog[$auditRecord['transaction_id']])) {
                    $auditLog[$auditRecord['transaction_id']] = [
                        'transaction_id' => $auditRecord['transaction_id'],
                        'date_created' => $auditRecord['date_created'],
                        'created_by' => $auditRecord['created_by'],
                        'user_name' => (!empty($auditRecord['first_name']) ? $auditRecord['first_name'].' ' : '').$auditRecord['last_name'].' ['.$auditRecord['user_name'].']',
                        'audit_log' => []
                    ];
                }

                // add the log record
                // map value text to value string
                if(empty(!$auditRecord['after_value_text'])){
                    $auditRecord['before_value_string'] = $auditRecord['before_value_text'];
                    $auditRecord['after_value_string'] = $auditRecord['after_value_text'];
                }
                $auditLog[$auditRecord['transaction_id']]['audit_log'][] = [
                    'field_name' => $auditRecord['field_name'],
                    'data_type' => $auditRecord['data_type'],
                    'before_value_string' => $this->makeValueReadable($auditRecord['field_name'], $auditRecord['before_value_string']),
                    'before_value_text' => $auditRecord['before_value_text'],
                    'after_value_string' => $this->makeValueReadable($auditRecord['field_name'], $auditRecord['after_value_string']),
                    'after_value_text' => $auditRecord['after_value_text'],
                ];
            } else {
                $auditLog[] = $auditRecord;
            }
        }

        return $params['grouped'] ? array_values($auditLog) : $auditLog;

    }

    /**
     * Make some field values readable
     * Do only if config['auditlog']['readable'] is set and true
     *
     * @param $value
     * @return mixed
     */
    public function makeValueReadable($field_name, $value) {
        if(!SpiceConfig::getInstance()->config['auditlog']['readable']) {
            return $value;
        }

        switch($field_name){
            case 'assigned_user_id':
                $user = BeanFactory::getBean('Users', $value, ['relationships' => false]);
                return $user->user_name;
        }
        return $value;
    }


    public function check_bean_duplicates($beanModule, $beanData)
    {
        // acl check if user can get the detail
        if (!SpiceACL::getInstance()->checkAccess($beanModule, 'view', true))
            throw (new ForbiddenException("Forbidden to view in module $beanModule."))->setErrorCode('noModuleView');

        // load the bean and populate from row
        $seed = BeanFactory::getBean($beanModule);
        $seed->populateFromRow($beanData);

        // specific handling for email addresses for duplicate check
        if(isset($beanData['email_addresses']) && count($beanData['email_addresses']['beans']) > 0) {
            $seed->load_relationship('email_addresses');
            foreach ($beanData['email_addresses']['beans'] as $emailId => $emailData) {
                $em = BeanFactory::getBean('EmailAddresses');
                $em->email_address = $emailData['email_address'];
                $em->id = $emailData['id'];
                $seed->email_addresses->addBean($em);
            }
            $seed->email_addresses->setLoaded();
        }

        $duplicates = $seed->checkForDuplicates();

        $retArray = [];
        foreach ($duplicates['records'] as $duplicate) {
            $retArray[] = $this->mapBeanToArray($beanModule, $duplicate);
        }
        return ['count' => $duplicates['count'], 'records' => $retArray];
    }

    public function get_bean_duplicates(string $beanModule, string $beanId): array {
        // acl check if user can get the detail
        if (!SpiceACL::getInstance()->checkAccess($beanModule, 'view', true))
            throw (new ForbiddenException("Forbidden to view in module $beanModule."))->setErrorCode('noModuleView');

        $thisBean = BeanFactory::getBean($beanModule, $beanId);
        if (!isset($thisBean->id)) throw (new NotFoundException('Record not found.'))->setLookedFor(['id' => $beanId, 'module' => $beanModule]);

        $acceptedDuplicates = [];
        $foundDuplicates = [];

        // get ids of accepted duplicates
        $duplicatesByStatus = $this->getDuplicatesByStatus($thisBean);

        $duplicates = $thisBean->checkForDuplicates($duplicatesByStatus['acceptedDuplicatesIds']);

        foreach ($duplicates['records'] as $duplicate) {
            if (!in_array($duplicate->id, $duplicatesByStatus['acceptedDuplicatesIds'])) {
                $foundDuplicates[] = $this->mapBeanToArray($beanModule, $duplicate);
            }
        }

        // map accepted duplicate Beans
        foreach ($duplicatesByStatus['acceptedDuplicatesIds'] as $acceptedDuplicateId) {
            $acceptedDuplBean = BeanFactory::getBean($beanModule, $acceptedDuplicateId);
            $acceptedDuplicates[] = $this->mapBeanToArray($beanModule, $acceptedDuplBean);
        }

        return ['acceptedDuplicates'=> $acceptedDuplicates, 'foundDuplicates'=> $foundDuplicates];
    }

    /**
     * selects accepted duplicates IDs and returns them for further processing
     *
     * @param SpiceBean $thisBean
     * @return array
     * @throws \Exception
     */
    private function getDuplicatesByStatus(SpiceBean $thisBean): array {
        $acceptedDuplicatesIds = [];

        $db = DBManagerFactory::getInstance();
        $sql = "SELECT * FROM sysduplicatesbeans WHERE (bean_id_left = '$thisBean->id' OR bean_id_right = '$thisBean->id') AND bean_type = '$thisBean->_module' AND duplicate_status = 'accepted' AND deleted = '0'";
        $acceptedDuplicates = $db->query($sql);

        while ($duplicate = $db->fetchByAssoc($acceptedDuplicates)) {
            if ($duplicate['bean_id_left'] == $thisBean->id) {
                $acceptedDuplicatesIds[] = $duplicate['bean_id_right'];
            } else if ($duplicate['bean_id_right'] == $thisBean->id) {
                $acceptedDuplicatesIds[] = $duplicate['bean_id_left'];
            }
        }

        $foundDuplicatesIds = $this->getFoundDuplicates($thisBean);

        return ['acceptedDuplicatesIds' => $acceptedDuplicatesIds, 'foundDuplicatesIds' => $foundDuplicatesIds];
    }

    /**
     * selects found duplicates IDs and returns them for further processing
     *
     * @param SpiceBean $thisBean
     * @return array
     * @throws \Exception
     */
    private function getFoundDuplicates(SpiceBean $thisBean): array {
        $foundDuplicatesIds = [];

        $db = DBManagerFactory::getInstance();
        $sql = "SELECT * FROM sysduplicatesbeans WHERE (bean_id_left = '$thisBean->id' OR bean_id_right = '$thisBean->id') AND bean_type = '$thisBean->_module' AND duplicate_status = 'found' AND deleted = '0'";
        $foundDuplicates = $db->query($sql);

        while ($foundDuplicate = $db->fetchByAssoc($foundDuplicates)) {
            if($foundDuplicate['bean_id_left'] == $thisBean->id) {
                $foundDuplicatesIds[] = $foundDuplicate['bean_id_right'];
            } else if($foundDuplicate['bean_id_right'] == $thisBean->id) {
                $foundDuplicatesIds[] = $foundDuplicate['bean_id_left'];
            }
        }

        return $foundDuplicatesIds;
    }

    /**
     * the records related to a bean through a link, or with additionallinks through the link and further links of the same module, each record once with relatedlinks
     * @param string $beanModule
     * @param string $beanId
     * @param string $linkName the primary link
     * @param array $params the query parameters of the related route, additionallinks a JSON array of further link names, countonly to return only the count
     * @return array a list of records, with getcount an array of count and list, or with countonly an array with only the count
     * @throws ForbiddenException when the bean or the related module may not be read
     * @throws NotFoundException when the bean does not exist
     * @throws BadRequestException when additionallinks is no list of link names, or a link cannot be loaded or combined, or points to another module, or a field filter names no database field of the related module or has no scalar value
     * @throws \Exception when a query fails
     */
    public function get_related(string $beanModule, string $beanId, string $linkName, array $params): array {
        // acl check if user can get the detail
        if (!SpiceACL::getInstance()->checkAccess($beanModule, 'view', true))
            throw (new ForbiddenException("Forbidden to view in module $beanModule."))->setErrorCode('noModuleView');

        // initialize addWhere param
        $addWhere = '';

        // get the bean
        $thisBean = BeanFactory::getBean($beanModule, $beanId);
        if ($thisBean === false) throw (new NotFoundException('Record not found.'))->setLookedFor(['id' => $beanId, 'module' => $beanModule]);

        $link = $this->loadRelatedLink($thisBean, $linkName, $this->getAdditionalLinks($params));
        if ($link) {
            $relModule = $link->getRelatedModuleName();
        } else {
            LoggerManager::getLogger()->fatal('relationships', "Error trying to load relationship using link name = " . $linkName . " in bean " . $beanModule);
        }

        if (isset($thisBean->field_defs[$linkName]['sequence_field'])) {
            $sortBySequenceField = $isSequenced = true;
            $sequenceField = $thisBean->field_defs[$linkName]['sequence_field'];
        }

        if ($params['filterown']) {
            $currentUserId = AuthenticationController::getInstance()->getCurrentUser()->id;
            $addWhere = "assigned_user_id = '$currentUserId'";
        }

        // apply module filter if one is set
        if ($params['modulefilter']) {
            $sysModuleFilters = new SysModuleFilters();
            $addWhere = $sysModuleFilters->generateWhereClauseForFilterId($params['modulefilter'], '', $thisBean);
            $sortBySequenceField = false;
        }

        // apply field filter ..
        if ($params['fieldfilters']) {
            $valuewhere = [];

            // decode the array and go for it
            $fieldFilters = json_decode($params['fieldfilters'], true);
            if (is_array($fieldFilters) && count($fieldFilters) > 0 && $relModule) {
                $relSeed = BeanFactory::getBean($relModule);
                $db = DBManagerFactory::getInstance();
                foreach ($fieldFilters as $field => $value) {
                    if (!$this->isBeanDbField($relSeed, $field) || !is_scalar($value)) {
                        throw (new BadRequestException("invalid field filter $field"))->setErrorCode('invalidFieldFilter');
                    }
                    $valuewhere[] = "{$relSeed->_tablename}.$field = " . $db->quoted((string) $value);
                }
                $valuewhere = join(' AND ', $valuewhere);
                if ($addWhere != '') {
                    $addWhere = "($addWhere) AND ($valuewhere)";
                } else {
                    $addWhere = $valuewhere;
                }
            }
        }

        $sortingDefinition = json_decode($params['sort'], true) ?: [];
        if ($sortingDefinition) $sortBySequenceField = false;

        if ($sortBySequenceField) $sortingDefinition = ['sortfield' => $sequenceField, 'sortdirection' => 'ASC'];

        if (!SpiceACL::getInstance()->checkAccess($relModule, 'list', true) && !SpiceACL::getInstance()->checkAccess($relModule, 'listrelated', true))
            throw (new ForbiddenException('Forbidden to list in module ' . $relModule . '.'))->setErrorCode('noModuleList');

        // exclude inactive
        if($params['excludeinactive']){
            $relSeed = BeanFactory::getBean($relModule);
            if($relSeed->field_defs['is_inactive']){
                if ($addWhere != '') {
                    $addWhere = "($addWhere) AND ({$relSeed->_tablename}.is_inactive <> 1 OR {$relSeed->_tablename}.is_inactive IS NULL)";
                } else {
                    $addWhere = "({$relSeed->_tablename}.is_inactive <> 1 OR {$relSeed->_tablename}.is_inactive IS NULL)";
                }
            }
        }

        # counting alone loads no records, so a related record that cannot be loaded does not hide the count
        if ($params['countonly']) {
            return ['count' => $link ? (int) $link->getBeanCount(['where' => $addWhere, 'deleted' => 0, 'searchterm' => $params['searchterm']]) : 0];
        }

        // CR1000382: a non-db sortfield is handed over as sorthook, as get_linked_beans does
        if (isset($sortingDefinition['sortfield']) && ($thisBean->field_defs[$sortingDefinition['sortfield']]['source'] ?? '') == 'non-db') {
            $sortingDefinition = ['sorthook' => $sortingDefinition];
        }

        // get related beans, through the link or through all links together
        $relBeans = !$link ? [] : array_values($link->getBeans([
            'where' => $addWhere,
            'deleted' => 0,
            'offset' => $params['offset'] ?: 0,
            'limit' => $params['limit'] ?: 5,
            'sort' => $sortingDefinition,
            'searchterm' => strtolower($params['searchterm'] ?? ''),
            'relationships' => false
        ]));

        $returnFields = self::parseListFields($params['fields'] ?? null);
        $retArray = [];
        foreach ($relBeans as $relBean) {

            $mappedRecord = $this->mapBeanToArray($relModule, $relBean, @$params['forceResolveLinks'] === '1', true, $returnFields);
            if(isset($relBean->relid)){
                $mappedRecord['relid'] = $relBean->relid;
            }
            // the links a record is related through when several links are read
            if (isset($relBean->relatedlinks)) {
                $mappedRecord['relatedlinks'] = $relBean->relatedlinks;
            }
            // add relationship fields
            if (is_array($relBean->relationhshipfields)) {
                $mappedRecord['relationhshipfields'] = $relBean->relationhshipfields;
            }

            $retArray[] = $mappedRecord;
        }

        if ($params['getcount']) {
            return [
                'count' => count($relBeans) > 0 ? $link->getBeanCount(['where' => $addWhere, 'deleted' => 0, 'searchterm' => $params['searchterm']]) : 0,
                'list' => $retArray
            ];
        } else
            return $retArray;
    }

    /**
     * the link names passed in the additionallinks parameter of the related route
     * @param array $params
     * @return string[]
     * @throws BadRequestException when additionallinks is no list of link names
     */
    private function getAdditionalLinks(array $params): array
    {
        $additionalLinks = $params['additionallinks'] ?? [];
        if (is_string($additionalLinks)) $additionalLinks = json_decode($additionalLinks, true);

        if (!is_array($additionalLinks) || array_filter($additionalLinks, fn($linkName) => !is_string($linkName) || $linkName === '')) {
            throw (new BadRequestException('additionallinks must be a list of link names.'))->setErrorCode('invalidAdditionalLinks');
        }

        return $additionalLinks;
    }

    /**
     * the link to read the related records through: the link itself, or with additional links all of them together
     * @param SpiceBean $bean
     * @param string $linkName
     * @param string[] $additionalLinks
     * @return SpiceDictionaryLink|SpiceDictionaryLinks|null null when the link cannot be loaded
     * @throws BadRequestException when an additional link cannot be loaded, or the links cannot be combined or point to different modules
     */
    private function loadRelatedLink(SpiceBean $bean, string $linkName, array $additionalLinks): SpiceDictionaryLink|SpiceDictionaryLinks|null
    {
        if (!$bean->load_relationship($linkName)) return null;
        if (empty($additionalLinks)) return $bean->$linkName;

        $links = [$bean->$linkName];
        foreach (array_diff(array_unique($additionalLinks), [$linkName]) as $additionalLink) {
            if (!$bean->load_relationship($additionalLink)) {
                throw (new BadRequestException("Link $additionalLink cannot be loaded for {$bean->_module}."))->setErrorCode('noRelationshipLoaded');
            }
            $links[] = $bean->$additionalLink;
        }

        return new SpiceDictionaryLinks($links);
    }

    public function add_related($beanModule, $beanId, $linkName, $idsOrBeansData)
    {

        if (!SpiceACL::getInstance()->checkAccess($beanModule, 'edit', true) && !SpiceACL::getInstance()->checkAccess($beanModule, 'editrelated', true))
            throw (new ForbiddenException("Forbidden to edit in module $beanModule."))->setErrorCode('noModuleEdit');

        $retArray = [];

        $thisBean = BeanFactory::getBean($beanModule, $beanId);
        if ($thisBean === false) throw (new NotFoundException('Record not found.'))->setLookedFor(['id' => $beanId, 'module' => $beanModule]);

        $this->assertRelationsChangeable($thisBean, 'editrelated');

        if(!$thisBean->load_relationship($linkName)){
            throw (new ForbiddenException('could not load relationship  ' . $linkName . ' for bean '.$beanModule.'.'))->setErrorCode('noRelationshipLoaded');
        }

        $relModule = $thisBean->{$linkName}->getRelatedModuleName();

        if (!SpiceACL::getInstance()->checkAccess($relModule, 'list', true))
            throw (new ForbiddenException('Forbidden to list in module ' . $relModule . '.'))->setErrorCode('noModuleList');

        $relFields = $thisBean->field_defs[$linkName]['rel_fields'];

        foreach ($idsOrBeansData as $idOrBeanData) {

            # if id only just update the relationship
            if (is_string($idOrBeanData)) {
                $result = $thisBean->{$linkName}->add($idOrBeanData);
                if ($result !== true) {
                    throw new Exception("Something went wrong by adding $idOrBeanData to $linkName");
                }
                $retArray[$idOrBeanData] = $thisBean->{$linkName}->relationship->relid;
            } else {
                # if bean data provided update the additional values for the m2m relationship

                $additionalValues = [];
                foreach ($relFields as $relfield => $relmapdata) {
                    if (isset($idOrBeanData[$relmapdata['map']])) {
                        $additionalValues[$relfield] = $idOrBeanData[$relmapdata['map']];
                    }
                }
                $result = $thisBean->{$linkName}->add($idOrBeanData['id'], $additionalValues);
                if ($result !== true)
                    throw new Exception("Something went wrong by adding {$idOrBeanData['id']} to $linkName");
                $retArray[$idOrBeanData['id']] = $thisBean->{$linkName}->relationship->relid;

            }
        }

        // reindex the curent bean since the added relationship might add to the indexed data

        SpiceFTSHandler::getInstance()->indexBean($thisBean);

        return $retArray;
    }

    /**
     * sets the values of the relationship fields of a link to a related record (looked up or passed as relid) and saves the related record when the user may edit it
     * @param string $beanModule
     * @param string $beanId
     * @param string $linkName
     * @param array $postparams the related record's data, its id, an optional relid and the mapped relationship field values
     * @return array|null the saved related record, null when the user may only edit the relationship
     * @throws ForbiddenException when the user may not edit the bean or the related module
     * @throws NotFoundException when the bean or the related record does not exist
     * @throws \Exception when saving the related record fails
     */
    public function set_related($beanModule, $beanId, $linkName, $postparams)
    {

        if (!SpiceACL::getInstance()->checkAccess($beanModule, 'edit', true) && !SpiceACL::getInstance()->checkAccess($beanModule, 'editrelated', true))
            throw (new ForbiddenException("Forbidden to edit in module $beanModule."))->setErrorCode('noModuleEdit');

        $retArray = [];

        $thisBean = BeanFactory::getBean($beanModule, $beanId);
        if ($thisBean === false) throw (new NotFoundException('Record not found.'))->setLookedFor(['id' => $beanId, 'module' => $beanModule]);

        $this->assertRelationsChangeable($thisBean, 'editrelated');

        $thisBean->load_relationship($linkName);
        $relModule = $thisBean->{$linkName}->getRelatedModuleName();

        if (!SpiceACL::getInstance()->checkAccess($relModule, 'list', true))
            throw (new ForbiddenException('Forbidden to list in module ' . $relModule . '.'))->setErrorCode('noModuleList');

        // set the relate module
        $relBean = BeanFactory::getBean($relModule, $postparams['id']);
        if ($relBean === false) throw (new NotFoundException('Related record not found.'))->setLookedFor(['id' => $postparams['id'], 'module' => $relModule]);

        if (!SpiceACL::getInstance()->checkAccess($relModule, 'edit', true) &&
            !SpiceACL::getInstance()->checkAccess($relModule, 'editrelated', true)) {
            throw (new ForbiddenException("Forbidden to edit in module $relModule."))->setErrorCode('noModuleEdit');
        }

        if (SpiceACL::getInstance()->checkAccess($relModule, 'edit', true)) {
            $beanResponse = $this->add_bean($relModule, $postparams['id'], $postparams);
        }

        $relFields = $thisBean->field_defs[$linkName]['rel_fields'];
        if (is_array($relFields) && count($relFields) > 0) {
            $thisBean->load_relationship($linkName);

            if (!empty($postparams['relid'])) {
                $relid = $postparams['relid'];
            } else {
                switch ($thisBean->{$linkName}->getSide()) {
                    case 'RHS':
                        $relid = $thisBean->{$linkName}->relationship->relationship_exists($relBean, $thisBean);
                        break;
                    default:
                        $relid = $thisBean->{$linkName}->relationship->relationship_exists($thisBean, $relBean);
                        break;
                }
            }

            if ($relid) {
                $relationship = $thisBean->{$linkName}->relationship;
                $relationshipFields = $relationship->getFields() ?: [];
                $relationshipFieldNames = array_merge(array_keys($relationshipFields), array_column($relationshipFields, 'name'));
                $values = [];
                foreach ($relFields as $relfield => $relmapdata) {
                    if (!isset($postparams[$relmapdata['map']]) || !is_scalar($postparams[$relmapdata['map']])) continue;
                    # only a column of the relationship table can be set
                    if (!in_array($relfield, $relationshipFieldNames, true) || !preg_match('/^\w+$/', $relfield)) continue;
                    $values[$relfield] = (string) $postparams[$relmapdata['map']];
                }

                $this->updateRelationshipRow((string) $relationship->getRelationshipTable(), (string) $relid, $values);
            }
        }

        // reindex the curent bean since the added relationship might add to the indexed data

        SpiceFTSHandler::getInstance()->indexBean($thisBean);

        return $beanResponse;
    }

    /**
     * updates the given fields of one row of a relationship table, through the dictionary when the table is defined there
     * @param string $table
     * @param string $relId
     * @param array<string, string> $values
     * @return void
     * @throws \Exception when the dictionary definition of the table cannot be built
     */
    private function updateRelationshipRow(string $table, string $relId, array $values): void
    {
        if (empty($values) || empty($table)) return;

        $db = DBManagerFactory::getInstance();
        if (SpiceDictionary::getInstance()->getDefsByTableName($table)) {
            $db->updateQuery($table, ['id' => $relId], $values);
            return;
        }

        $sets = [];
        foreach ($values as $field => $value) {
            $sets[] = "$field = " . $db->quoted($value);
        }
        $db->query("UPDATE $table SET " . implode(', ', $sets) . " WHERE id = " . $db->quoted($relId));
    }

    /**
     * removes related records from a link of the record; the user needs edit or deleterelated on the record, on the related module and on every related record removed
     * @param string $beanModule
     * @param string $beanId
     * @param string $linkName
     * @param array|null $queryParams relatedids: a json list of {beanId, relId} to remove, all related records when not set
     * @return array
     * @throws ForbiddenException when the user may not remove relations of the record, of the related module or of a related record
     * @throws NotFoundException when the record does not exist
     */
    public function delete_related(string $beanModule, string $beanId, string $linkName, ?array $queryParams): array {
        if (!SpiceACL::getInstance()->checkAccess($beanModule, 'edit', true) && !SpiceACL::getInstance()->checkAccess($beanModule, 'deleterelated', true))
            throw (new ForbiddenException("Forbidden to edit in module $beanModule."))->setErrorCode('noModuleEdit');

        $retArray = [];

        $thisBean = BeanFactory::getBean($beanModule, $beanId);
        if (!isset($thisBean->id)) throw (new NotFoundException('Record not found.'))->setLookedFor(['id' => $beanId, 'module' => $beanModule]);

        $this->assertRelationsChangeable($thisBean, 'deleterelated');

        $thisBean->load_relationship($linkName);
        $relModule = $thisBean->{$linkName}->getRelatedModuleName();

        if (!SpiceACL::getInstance()->checkAccess($relModule, 'list', true))
            throw (new ForbiddenException('Forbidden to list in module ' . $relModule . '.'))->setErrorCode('noModuleList');

        if (!SpiceACL::getInstance()->checkAccess($relModule, 'edit', true) && !SpiceACL::getInstance()->checkAccess($relModule, 'deleterelated', true)) {
            throw (new ForbiddenException("Forbidden to remove relations in module $relModule."))->setErrorCode('noModuleEdit');
        }

        $thisBean->load_relationship($linkName);

        $relatedArray = json_decode($queryParams['relatedids'], true);
        if ($relatedArray) {
            foreach ($relatedArray as $relatedData) {
                $relatedBean = BeanFactory::getBean($relModule, $relatedData['beanId']);
                if ($relatedBean) $this->assertRelationsChangeable($relatedBean, 'deleterelated');

                $thisBean->$linkName->delete($beanId, $relatedData['beanId'], $relatedData['relId']);
            }
        } else {
            $thisBean->$linkName->delete($beanId);
        }

        // reindex the curent bean since the added relationship might add to the indexed data

        SpiceFTSHandler::getInstance()->indexBean($thisBean);

        return $retArray;
    }

    /**
     * throws unless the current user may change the relationships of this record: edit on the record or the given relation action on it
     * @param SpiceBean $bean the record whose relationships are changed
     * @param string $relationAction editrelated to add relations, deleterelated to remove them
     * @return void
     * @throws ForbiddenException
     */
    private function assertRelationsChangeable(SpiceBean $bean, string $relationAction): void
    {
        $acl = SpiceACL::getInstance();
        if ($acl->checkAccess($bean, 'edit') || $acl->checkAccess($bean, $relationAction)) return;

        throw (new ForbiddenException("Forbidden to change the relationships of this {$bean->_module} record."))->setErrorCode('noRecordEdit');
    }

    public function add_mudltiple_related($beanModule, $linkName)
    {

    }

    /**
     * adds a new bean or updtes it if the bean with the id exists
     *
     * @param $beanModule
     * @param $beanId
     * @param $post_params
     * @return array
     * @throws ConflictException
     * @throws Exception
     * @throws NotFoundException
     * @throws ForbiddenException when the record may not be edited or a new tag is added without the right to create tags
     */
    public function add_bean($beanModule, $beanId, $post_params, $query_params = [])
    {
        $timedate = TimeDate::getInstance();
        $current_user = AuthenticationController::getInstance()->getCurrentUser();

        // handle the delete
        if ($post_params['deleted']) {

            if (!SpiceACL::getInstance()->checkAccess($beanModule, 'delete', true))
                throw (new ForbiddenException("Forbidden to delete in module $beanModule."))->setErrorCode('noModuleDelete');

            $this->delete_bean($beanModule, $beanId);
            return $beanId;
        }

        // get the bean and see if it is new
        $thisBean = BeanFactory::getBean($beanModule);
        if ($thisBean->retrieve($beanId)) {
            // check that we have edit rights when the bean exists, a status change may be allowed without them
            if (!$thisBean->ACLAccess('edit', 'not_set', $post_params)) {
                throw (new ForbiddenException('Forbidden to edit record.'))->setErrorCode('noRecordEdit');
            }
        } else {
            if (!SpiceACL::getInstance()->checkAccess($beanModule, 'create', true, 'module', $post_params)) {
                throw (new ForbiddenException('Forbidden to edit record.'))->setErrorCode('noRecordEdit');
            }
        }

        if (isset($query_params['templateId']) && strlen($query_params['templateId']) > 0) $thisBean->newFromTemplate = $query_params['templateId'];

        if (empty($thisBean->id) && !empty($beanId)) {
            $thisBean->new_with_id = true;
            $thisBean->id = $beanId;
        } else if (/*$thisBean->optimistic_lock && */!empty($post_params['date_modified'])) {
            // do an optimistic locking check
            $curDate = date_create_from_format($timedate->get_db_date_format() . ' H:i:s', $thisBean->date_modified);
            $inDate = date_create_from_format($timedate->get_db_date_format() . ' H:i:s', $post_params['date_modified']);
            if ($curDate > $inDate) {
                $fields = [];
                foreach ($post_params as $fieldname => $fieldValue) {
                    if ($fieldValue != $thisBean->$fieldname) {
                        $fields[] = $fieldname;
                    }
                }
                $changedFields = $thisBean->getAuditChangesAfterDate($post_params['date_modified'], $fields);
                if (count($changedFields) > 0) {
                    throw (new ConflictException('Optimistic locking conflicts detected'))->setConflicts($changedFields);
                }
            }
        }

        // get the field access details
        $fieldControl = SpiceACL::getInstance()->getFieldAccess($thisBean, $thisBean->isNew() ? 'create' : 'edit', false);

        foreach ($thisBean->field_defs as $fieldId => $fieldData) {
            if ($fieldId == 'date_entered')
                continue;

            switch ($fieldData['type']) {
                case 'link':
                    break;
                default:
                    if (isset($post_params[$fieldData['name']]) && (!isset($fieldControl[$fieldData['name']]) || (isset($fieldControl[$fieldData['name']]) && $fieldControl[$fieldData['name']] > 2)))
                        $thisBean->{$fieldData['name']} = $post_params[$fieldData['name']];
                    break;
            }
        }

        if (isset($post_params['tags']) && SpiceModules::getInstance()->taggingActive($beanModule)) {
            (new SpiceTagsHandler())->checkCreateAccess($thisBean->fetched_row['tags'] ?? null, $thisBean->tags);
        }

        // make sure we have an assigned user or Org Unit
        if (empty($thisBean->assigned_user_id) && empty($thisBean->assigned_orgunit_id)) {
            $thisBean->assigned_user_id = $current_user->id;
            $thisBean->assigned_orgunit_id = $current_user->orgunit_id;
        }


        // map from the bean
        if (method_exists($thisBean, 'mapFromRestArray')) {
            $thisBean->mapFromRestArray($post_params);
        }

        // check if notification might be applied
        # if( $thisBean->_objectname == "Meeting" || $thisBean->_objectname == "Call" || !empty($thisBean->assigned_user_id) && $thisBean->assigned_user_id != \SpiceCRM\includes\authentication\AuthenticationController::getInstance()->getCurrentUser()->id && empty(\SpiceCRM\includes\SugarObjects\SpiceConfig::getInstance()->config['exclude_notifications'][$thisBean->_module])){
        if (!empty($thisBean->assigned_user_id) && $thisBean->assigned_user_id != AuthenticationController::getInstance()->getCurrentUser()->id && empty(@SpiceConfig::getInstance()->config['exclude_notifications'][$thisBean->_module])) {
            $thisBean->notify_on_save = true;
        }

        // do not save the email1 value if the email_addresses array was passed in the body
        if (!empty($post_params['email_addresses']['beans'])) {
            $thisBean->email1 = '';
        }

        // save the bean bbut do not index .. indexing is handled later here since we might save related beans
        $thisBean->update_date_entered = true;
        $thisBean->save(!empty($thisBean->notify_on_save), false);

        // process links if sent
        foreach ($thisBean->field_defs as $fieldId => $fieldData) {

            switch ($fieldData['type']) {
                case 'link':

                    // in case of the email address we have a special handling that adds an email address non redundant
                    if ($fieldData['name'] == 'email_addresses' && isset($post_params['email_addresses'])) {
                        $post_params['email_addresses'] = $this->prepareEmailAddresses($post_params['email_addresses']);
                    }

                    if ( !empty($fieldData['module']) && isset($post_params[$fieldData['name']])) {
                        $thisBean->load_relationship($fieldId);

                        if (!$thisBean->{$fieldId}) {
                            break;
                        }

                        // CR1000357 get additional_rel_fields
                        $additional_rel_fields = [];
                        $additional_rel_fields_mapped = [];
                        if (isset($fieldData['rel_fields'])) {
                            foreach ($fieldData['rel_fields'] as $join_table_field => $joinDetails) {
                                $additional_rel_fields_mapped[] = $joinDetails['map'];
                                $additional_rel_fields[$joinDetails['map']] = $join_table_field;
                            }
                        }

                        $relModule = $thisBean->{$fieldId}->getRelatedModuleName();

                        //workaround for lookup field: delete relationships
                        $beans = $post_params[$fieldData['name']]['beans_relations_to_delete'];
                        foreach ($beans as $thisBeanId => $beanData) {
                            $seed = BeanFactory::getBean($relModule, $thisBeanId);
                            $thisBean->$fieldId->delete($thisBean, $seed);
                        }
                        //

                        $beans = $post_params[$fieldData['name']]['beans'];
                        foreach ($beans as $thisBeanId => $beanData) {
                            $seed = BeanFactory::getBean($relModule, $thisBeanId);

                            // cache for later use when retrieving related data
                            $new_with_id = false;

                            if (empty($beanData['deleted'])) {
                                // if it does not exist create new bean
                                if (!$seed) {
                                    $seed = BeanFactory::getBean($relModule);
                                    $seed->id = $thisBeanId;
                                    $seed->new_with_id = true;
                                    $new_with_id = true;
                                }

                                // populate and save and add
                                $changed = false;
                                $additional_values = [];
                                foreach ($seed->field_defs as $field => $field_value) {
                                    if (isset($beanData[$field]) && $beanData[$field] !== $seed->$field) {
                                        $seed->$field = $beanData[$field];
                                        $changed = true;

                                        // CR1000357 prepare additional values
                                        if (in_array($field, $additional_rel_fields_mapped)) {
                                            $additional_values[$additional_rel_fields[$field]] = $seed->$field;
                                        }
                                    }
                                }
                                // save if we had changes
                                if ($changed) {
                                    $seed->save();
                                }

                                // retrieve relationship fields
                                if($new_with_id) $seed->fill_in_relationship_fields();

                                // CR1000357: added $additional_values parameter
                                $thisBean->$fieldId->add($seed, $additional_values);
                            } else {
                                if ($seed) {
                                    $seed->mark_deleted($seed->id);
                                }
                            }
                        }
                    }
                    break;
            }
        }

        // check on sync_comtact for Contacts Module
        if ($thisBean->_module == 'Contacts') {
            if ($thisBean->load_relationship('user_sync', 'User')) {
                if ($thisBean->sync_contact) {
                    $thisBean->user_sync->add(AuthenticationController::getInstance()->getCurrentUser());
                } else {
                    $thisBean->user_sync->delete(AuthenticationController::getInstance()->getCurrentUser()->id);
                }
            }
        }

        // if favorite is set .. update this as well
        if (isset($post_params['favorite'])) {
            if ($post_params['favorite'])
                $this->set_favorite($beanModule, $beanId);
            else
                $this->delete_favorite($beanModule, $beanId);
        }

        // index the bean now
        SpiceFTSHandler::getInstance()->indexBean($thisBean);

        // call after save hook once again after the relationships ahve been saved as well
        $thisBean->call_custom_logic('after_save_completed', '');

        # the access checked before the save no longer holds for the saved values, e.g. edit on a record that has just been submitted
        SpiceACL::getInstance()->forgetCheckedBean($thisBean->id);

        // retrieve the bean
        $thisBean->retrieve();

        // load the view details
        $thisBean->retrieveViewDetails();

        return $this->mapBeanToArray($beanModule, $thisBean);
    }

    /**
     * handle email addresses
     * mainly checks if we know the email address already or if it has changed and now is a known or unknown address
     *
     *
     * @param array $postBodyEmailAddresses
     * @return array
     */
    private function prepareEmailAddresses(array $postBodyEmailAddresses): array {

        $emailAddresses = ['beans' => [], 'beans_relations_to_delete' => $postBodyEmailAddresses['beans_relations_to_delete'] ?? []];

        foreach ($postBodyEmailAddresses['beans'] as $id => $postBodyEmailAddress) {

            $addressById = BeanFactory::getBean('EmailAddresses', $id);

            if (!$addressById || ($addressById && $addressById->email_address !== $postBodyEmailAddress['email_address'])) {
                $addressByText = (BeanFactory::newBean('EmailAddresses'))->retrieve_by_string_fields(['email_address_caps' => strtoupper($postBodyEmailAddress['email_address'])]);
                $emailAddresses['beans_relations_to_delete'][$postBodyEmailAddress['id']] = $postBodyEmailAddress;
                $postBodyEmailAddress['id'] = $addressByText->id ?? SpiceUtils::createGuid();
            }

            $emailAddresses['beans'][$postBodyEmailAddress['id']] = $postBodyEmailAddress;
        }

        return $emailAddresses;
    }

    /**
     * deletes a bean with the given id and the module
     *
     * @param $beanModule
     * @param $beanId
     * @return bool
     * @throws Exception
     * @throws NotFoundException
     */
    public function delete_bean($beanModule, $beanId)
    {
        if (!SpiceACL::getInstance()->checkAccess($beanModule, 'delete', true))
            throw (new ForbiddenException("Forbidden to delete in module $beanModule."))->setErrorCode('noModuleDelete');

        $thisBean = BeanFactory::getBean($beanModule);
        $thisBean->retrieve($beanId);
        if (!isset($thisBean->id)) throw (new NotFoundException('Record not found.'))->setLookedFor(['id' => $beanId, 'module' => $beanModule]);

        if (!$thisBean->ACLAccess('delete'))
            throw (new ForbiddenException('Forbidden to delete record.'))->setErrorCode('noRecordDelete');

        $thisBean->mark_deleted($beanId);

        AddressReferences::getInstance()->removeReferencedId($thisBean);

        return true;
    }

    /**
     * legacy support ot have compatibility with SugarCRM for standalone installations of KREST
     *
     * @return string|null
     */
    private function getSpiceFavoritesClass()
    {
        if ($this->spiceFavoritesClass === null) {
            if (SpiceDictionary::getInstance()->getDefs('spicefavorites') && file_exists('include/SpiceFavorites/SpiceFavorites.php')) {
                // require_once 'include/SpiceFavorites/SpiceFavorites.php';
                $this->spiceFavoritesClass = '\SpiceCRM\includes\SpiceFavorites\SpiceFavorites';
            }
        }
        return $this->spiceFavoritesClass;
    }

    /**
     * checksit a record is a favorite
     *
     * @param $beanModule
     * @param $beanId
     * @return array
     */
    public function get_favorite($beanModule, $beanId)
    {
        $spiceFavoriteClass = $this->getSpiceFavoritesClass();
        if ($spiceFavoriteClass)
            return $spiceFavoriteClass::getFavorite($beanModule, $beanId);
        else
            return [];
    }

    /**
     * marks a record as favorite
     *
     * @param $beanModule
     * @param $beanId
     */
    public function set_favorite($beanModule, $beanId)
    {
        $spiceFavoriteClass = $this->getSpiceFavoritesClass();
        if ($spiceFavoriteClass)
            $spiceFavoriteClass::set_favorite($beanModule, $beanId);
    }

    /**
     * deletes a favorite
     *
     * @param $beanModule
     * @param $beanId
     * @return bool
     */
    public function delete_favorite($beanModule, $beanId)
    {
        $spiceFavoriteClass = $this->getSpiceFavoritesClass();
        if ($spiceFavoriteClass)
            $spiceFavoriteClass::delete_favorite($beanModule, $beanId);
        else
            return false;
    }

    private function get_reminder($bean)
    {
        global $current_user;
        $db = DBManagerFactory::getInstance();

        // check capability and handle old theme customers
        if (SpiceDictionary::getInstance()->getDefs('spicereminders')) {
            $spiceReminderTable = 'spicereminders';
        } else {
            return null;
        }

        $reminderObj = $db->query("SELECT * FROM $spiceReminderTable WHERE user_id='$current_user->id' AND bean_id='$bean->id' AND bean='$bean->_module'");
        if ($reminderRow = $db->fetchByAssoc($reminderObj)) {
            if (DBManagerFactory::getInstance()->dbType == 'mssql') {
                $reminderRow['reminder_date'] = str_replace('.000', '', $reminderRow['reminder_date']);
            }
            $reminderRow['summary'] = $bean->get_summary_text();
            return $reminderRow;
        } else {
            return null;
        }
    }

    private function get_quicknotes($bean)
    {
        $current_user = AuthenticationController::getInstance()->getCurrentUser();
        $db = DBManagerFactory::getInstance();

        $quicknotes = [];

        if (DBManagerFactory::getInstance()->dbType == 'mssql') {
            $quicknotesRes = $db->query("SELECT qn.*,u.user_name FROM spicenotes AS qn LEFT JOIN users AS u ON u.id=qn.user_id WHERE qn.bean_id='{$bean->id}' AND qn.bean_type='{$bean->_module}' AND (qn.user_id = '" . $current_user->id . "' OR qn.trglobal = '1') AND qn.deleted = 0 ORDER BY qn.trdate DESC");
        } else {
            $quicknotesRes = $db->query("SELECT qn.*,u.user_name FROM spicenotes AS qn LEFT JOIN users AS u ON u.id=qn.user_id WHERE qn.bean_id='{$bean->id}' AND qn.bean_type='{$bean->_module}' AND (qn.user_id = '" . $current_user->id . "' OR qn.trglobal = '1') AND qn.deleted = 0 ORDER BY qn.trdate DESC");
        }

        if (DBManagerFactory::getInstance()->dbType == 'mssql' || $db->getRowCount($quicknotesRes) > 0) {
            while ($thisQuickNote = $db->fetchByAssoc($quicknotesRes)) {
                $quicknotes[] = [
                    'id' => $thisQuickNote['id'],
                    'user_id' => $thisQuickNote['user_id'],
                    'user_name' => $thisQuickNote['user_name'],
                    'bean_id' => $bean->id,
                    'bean_type' => $bean->_module,
                    'own' => ($thisQuickNote['user_id'] == $current_user->id || $current_user->is_admin) ? '1' : '0',
                    'date' => $thisQuickNote['trdate'],
                    'text' => $thisQuickNote['text'],
                    'global' => $thisQuickNote['trglobal'] ? 1 : 0
                ];
            }
        }
        return $quicknotes;
    }

    public function get_bean_vardefs($beanModule)
    {

        $thisBean = BeanFactory::getBean($beanModule);
        return $thisBean->field_defs;
    }

    public function get_beandefs_multiple($beanModules)
    {

        $retArray = [];

        foreach ($beanModules as $thisModule) {
            $retArray[$thisModule] = $this->get_beandefs($thisModule);
        }

        return $retArray;
    }


    public function get_modules(): array {
        global $current_language;

        $app_list_strings = SpiceUtils::returnAppListStringsLanguage($current_language);
        $modArray = [];
        foreach ($app_list_strings['moduleList'] as $module => $modulename) {
            $modArray[] = [
                'module' => $module,
                'name' => $modulename
            ];
        }
        usort($modArray, function ($a, $b) {
            return $a['name'] > $b['name'] ? 1 : -1;
        });
        return $modArray;
    }


    /**
     * shorthand to map a bean without passing the module
     *
     * @param $thisBean
     * @param $resolvelinks
     * @return array
     */
    public function mapBean($thisBean, $resolvelinks = true, $resolveRelated = true){
        return $this->mapBeanToArray($thisBean->_module, $thisBean, $resolvelinks, $resolveRelated);
    }

    /**
     * maps a bean to an array for the Frontend
     *
     * @param $beanModule
     * @param $thisBean
     * @param $resolvelinks deep resolves links
     * @param $resolveRelated deep resolves related fields
     * @param string[]|null $fields only these fields are mapped (id, summary_text and the acl data always), null for all fields
     * @return array
     */
    function mapBeanToArray($beanModule, $thisBean, $resolvelinks = true, $resolveRelated = true, ?array $fields = null)
    {

        $current_user = AuthenticationController::getInstance()->getCurrentUser();

        $beanDataArray = [];
        foreach ($thisBean->field_defs as $fieldId => $fieldData) {
            if ($fields !== null && $fieldId !== 'id' && !in_array($fieldId, $fields, true)) continue;

            // no fields with sensitive data
            if($fieldData['sensitive']) continue;

            switch ($fieldData['type']) {
                case 'linked':
                case 'linkeduser':
                    if($resolveRelated && $fieldData['module'] && $fieldData['id_name'] && $thisBean->{$fieldData['id_name']}){
                        $relatedSeed = BeanFactory::getBean($fieldData['module'], $thisBean->{$fieldData['id_name']}, ['relationships' => false]);
                        if($relatedSeed) {
                            $beanDataArray[$fieldId] = $this->mapBean($relatedSeed, false, false);
                        } else {
                            $beanDataArray[$fieldId] = new stdClass();
                        }
                    } else {
                        $beanDataArray[$fieldId] = new stdClass();
                    }
                    if ($fieldData['id_name']) {
                        $beanDataArray[$fieldData['id_name']] = $thisBean->{$fieldData['id_name']};
                    }
                    break;
                case 'linkedparent':
                    if($resolveRelated && $fieldData['type_name'] && $thisBean->{$fieldData['type_name']} && $fieldData['id_name'] && $thisBean->{$fieldData['id_name']}){
                        $relatedSeed = BeanFactory::getBean($thisBean->{$fieldData['type_name']}, $thisBean->{$fieldData['id_name']}, ['relationships' => false]);
                        if($relatedSeed) {
                            $beanDataArray[$fieldId] = $this->mapBean($relatedSeed, false, false);
                        } else {
                            $beanDataArray[$fieldId] = new stdClass();
                        }
                    } else {
                        $beanDataArray[$fieldId] = new stdClass();
                    }
                    break;
                case 'parent':
                case 'relate':
                    $beanDataArray[$fieldId] = $thisBean->$fieldId;
                    if (!empty($thisBean->parent_id)) {
                        $beanDataArray['parent_id'] = $thisBean->parent_id;
                    }
                    if ($fieldData['type_name']) {
                        $beanDataArray[$fieldData['type_name']] = $thisBean->{$fieldData['type_name']};
                    } else if (!empty($thisBean->parent_type)) {
                        $beanDataArray['parent_type'] = $thisBean->parent_type;
                    }
                    break;
                case 'link':
                    if (($resolvelinks && $fieldData['default'] === true && $fieldData['module']) || $fieldData['name'] == 'email_addresses') {
                        $beanDataArray[$fieldId]['beans'] = new stdClass();

                        $loaded = $thisBean->load_relationship($fieldId);

                        if ($loaded && $thisBean->{$fieldId}) {
                            $relModule = $thisBean->{$fieldId}->getRelatedModuleName();
                            $relatedBeans = $thisBean->get_linked_beans($fieldId, $relModule);
                            foreach ($relatedBeans as $relatedBean) {
                                $beanDataArray[$fieldId]['beans']->{$relatedBean->id} = $this->mapBeanToArray($relModule, $relatedBean);
                            }
                            //workaround lookup field: define property to be used in lookup field
                            $beanDataArray[$fieldId]['beans_relations_to_delete'] = new stdClass();
                        }
                        //
                    }
                    break;
                case 'quantity':
                case 'double':
                case 'currency':
                    $beanDataArray[$fieldId] = (float) $thisBean->$fieldId;
                    break;
                default:
                    $beanDataArray[$fieldId] = $thisBean->$fieldId;
                    break;
            }

            if ($fieldData['is_sensitive'] == 1 && isset($beanDataArray[$fieldId])) {
                $beanDataArray[$fieldId] = SecurityUtils::maskSensitiveValue($beanDataArray[$fieldId]);
            }
        }

        if(!$thisBean) return null;

        // call the bean mapper if that one exists
        if ($thisBean && method_exists($thisBean, 'mapToRestArray')) {
            $beanDataArray = $thisBean->mapToRestArray($beanDataArray);
        }

        // get the summary text
        $beanDataArray['summary_text'] = $thisBean ? $thisBean->get_summary_text() : '';

        # return relationship join table record id, if the bean was retrieved by a relationship link
        if (isset($thisBean->relid)) $beanDataArray['relid'] = $thisBean->relid;

        // get the ACL Array
        $beanDataArray['acl'] = $thisBean->getACLActions();

        if (!$current_user->is_admin && SpiceACL::getInstance() && method_exists(SpiceACL::getInstance(), 'getFieldAccess')) {
            $beanDataArray['acl_fieldcontrol']['edit'] = SpiceACL::getInstance()->getFieldAccess($thisBean, 'edit', false);
            $beanDataArray['acl_fieldcontrol']['display'] = SpiceACL::getInstance()->getFieldAccess($thisBean, 'display', false);

            // remove any field that is hidden
            $controlArray = [];
            foreach ($beanDataArray['acl_fieldcontrol']['display'] as $field => $fieldcontrol) {
                if (!isset($controlArray[$field]) || (isset($controlArray[$field]) && $fieldcontrol > $controlArray[$field]))
                    $controlArray[$field] = $fieldcontrol;
            }
            foreach ($beanDataArray['acl_fieldcontrol']['edit'] as $field => $fieldcontrol) {
                if (!isset($controlArray[$field]) || (isset($controlArray[$field]) && $fieldcontrol > $controlArray[$field]))
                    $controlArray[$field] = $fieldcontrol;
            }

            foreach ($controlArray as $field => $fieldcontrol) {
                if ($fieldcontrol == 1)
                    unset($beanDataArray[$field]);
            }

            $beanDataArray['acl_fieldcontrol'] = $controlArray;
        }

        # the field access control above already removed the hidden fields
        if ($fields !== null) {
            $beanDataArray = array_intersect_key($beanDataArray, array_flip(array_merge($fields, ['id', 'summary_text', 'acl', 'acl_fieldcontrol'])));
        }

        return $beanDataArray;
    }

    private function write_spiceuitracker($module, $bean)
    {
        $timedate = TimeDate::getInstance();
        $current_user = AuthenticationController::getInstance()->getCurrentUser();
        $db = DBManagerFactory::getInstance();

        // check if the last entr from the user is the same id
        $lastRecord = $db->fetchByAssoc($db->limitQuery("SELECT record_id FROM spiceuitrackers ORDER BY date_entered DESC ", 0, 1));

        if ($lastRecord['record_id'] == $bean->id)
            return false;

        // insert a record
        $db->query("INSERT INTO spiceuitrackers (id, user_id, date_entered, record_module, record_id, record_summary) VALUES('" . SpiceUtils::createGuid() . "', '{$current_user->id}', '" . $timedate->nowDb() . "', '{$module}', '{$bean->id}', '" . $bean->get_summary_text() . "')");
    }

    public function getLanguage($modules, $language = null)
    {

        // see if we have a language passed in .. if not use the default
        if (empty($language)) $language = SpiceLanguageManager::getInstance()->getSystemDefaultLanguage();

        // grab labels from syslanguagetranslations
        $syslanguagelabels = LanguageManager::loadDatabaseLanguage($language);
        // file_put_contents("sugarcrm.log", print_r($syslanguagelabels, true), FILE_APPEND);
        $syslanguages = [];
        // var_dump($syslanguagelabels);
        // explode labels default|short|long
        if (is_array($syslanguagelabels)) {
            foreach ($syslanguagelabels as $syslanguagelbl => $syslanguagelblcfg) {
                $syslanguages[$syslanguagelbl] = [
                    'default' => $syslanguagelblcfg['default'],
                    'short' => $syslanguagelblcfg['short'],
                    'long' => $syslanguagelblcfg['long'],
                ];
                /*
                $syslanguages[$syslanguagelbl] = $syslanguagelblcfg['default'];
                if(!empty($syslanguagelblcfg['short']))
                    $syslanguages[$syslanguagelbl.'_SHORT'] = $syslanguagelblcfg['short'];
                if(!empty($syslanguagelblcfg['long']))
                    $syslanguages[$syslanguagelbl.'_LONG'] = $syslanguagelblcfg['long'];
                */
            }
        }

        $responseArray = [
            'languages' => LanguageManager::getLanguages(),
            'applang' => $syslanguages,
        ];


        $responseArray['md5'] = md5(json_encode($responseArray));

        return $responseArray;

    }

    /**
     * manages the status of the duplicate Bean
     *
     * @param string $beanModule
     * @param string $beanIdLeft - duplicate parent Bean
     * @param string $beanIdRight
     * @param bool $deleted
     * @return array
     * @throws ForbiddenException
     */
    public function acceptBeanAsDuplicate(string $beanModule, string $beanIdLeft, string $beanIdRight, $deleted = false)
    {
        // acl check if user can get the detail
        if (!SpiceACL::getInstance()->checkAccess($beanModule, 'edit'))
            throw (new ForbiddenException("Forbidden to accept as duplicate module $beanModule with ids $beanIdRight & $beanIdLeft."))->setErrorCode('noModuleEdit');

        $db = DBManagerFactory::getInstance();

        // check if we've already got an entry
        $acceptedDuplId = $db->getOne("SELECT * FROM sysduplicatesbeans WHERE bean_id_left = '{$beanIdLeft}'  AND bean_id_right = '{$beanIdRight}' AND deleted = '0'");

        // if we don't find an entry, try another side
        if (!$acceptedDuplId) $acceptedDuplId = $db->getOne("SELECT * FROM sysduplicatesbeans WHERE bean_id_left = '{$beanIdRight}' AND bean_id_right = '{$beanIdLeft}' AND deleted = '0'");

        $dateCreated = TimeDate::getInstance()->nowDb();
        $currentUserId = AuthenticationController::getInstance()->getCurrentUser()->id;

        $duplicateStatus = '';

        if ($acceptedDuplId) {
            if($deleted) {
                $updateQuery = "UPDATE sysduplicatesbeans SET duplicate_status = null, deleted = '1', date_modified = '$dateCreated', modified_by = '$currentUserId' WHERE id = '$acceptedDuplId' AND deleted = '0'";
            } else {
                $updateQuery = "UPDATE sysduplicatesbeans SET duplicate_status = 'accepted', date_modified = '$dateCreated', modified_by = '$currentUserId' WHERE id = '$acceptedDuplId' AND deleted = '0'";
                $duplicateStatus = 'accepted';
            }
            $db->query($updateQuery);
        } else if (!$acceptedDuplId) {
            $guid = SpiceUtils::createGuid();
            $insertQuery = "INSERT INTO sysduplicatesbeans (id, bean_type, bean_id_left, bean_id_right, duplicate_status, date_created, date_modified, created_by, modified_by, deleted)
                            VALUES ('$guid', '$beanModule', '$beanIdLeft', '$beanIdRight', 'accepted', '$dateCreated', '$dateCreated', '$currentUserId', '$currentUserId', '0')";
            $db->query($insertQuery);
        }

        $duplicateRightBeanData = $this->mapBeanToArray($beanModule, BeanFactory::getBean($beanModule, $beanIdRight));

        $deletededDuplicate = ['beanModule' => $beanModule, 'beanIdLeft' => $beanIdLeft, 'rightBean' => $duplicateRightBeanData, 'status' => $duplicateStatus, 'deleted'=> $deleted];

        return ['success' => true, 'checkedDuplicate' => $deletededDuplicate];
    }
}
