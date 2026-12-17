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

namespace SpiceCRM\includes\SysModuleFilters;

use DateInterval;
use DateTime;
use DateTimeZone;
use Exception;
use SpiceCRM\includes\authentication\AuthenticationController;
use SpiceCRM\includes\ErrorHandlers\BadRequestException;
use SpiceCRM\includes\SpiceBeans\BeanFactory;
use SpiceCRM\includes\SpiceBeans\SpiceBean;
use SpiceCRM\includes\SpiceBeans\SpiceModules;
use SpiceCRM\includes\SpiceDictionary\database\DBManagerFactory;
use SpiceCRM\includes\SpiceFTSManager\SpiceFTSUtils;
use SpiceCRM\includes\SugarObjects\SpiceConfig;
use SpiceCRM\includes\TimeDate;

class SysModuleFilters
{

    /**
     * @var the id of the filter we currently naalyze
     */
    var $filterid;

    /**
     * @var the module of the filter we currently analyze
     */
    var $filtermodule;

    /**
     * @var int the minimum nGram length as set in the config
     */
    var $minNgram = 3;

    /**
     * the comntructor
     */
    public final function __construct()
    {
        // get the min ntram length
        $this->minNgram = SpiceConfig::getInstance()->get('fts.min_ngram', 3);
    }

    /**
     * static function used in the spiceui rest extension to load all module filters and return to the UI
     *
     * @return array
     */
    static function getAllModuleFilters()
    {
        $db = DBManagerFactory::getInstance();

        // load module filters list
        $moduleFilters = [];

        $filters = "SELECT 'global' As type, id, name, module, filterdefs FROM sysmodulefilters UNION ALL ";
        $filters .= "SELECT 'custom' As type, id, name, module, filterdefs FROM syscustommodulefilters";


        # the ui only ever asks for the filters of the modules it got, so the ones of the other modules are dead weight
        $userModules = SpiceModules::getInstance()->getUserModuleList();

        $filters = $db->query($filters);
        while ($filter = $db->fetchByAssoc($filters)) {
            if (!isset($userModules[$filter['module']])) continue;

            $moduleFilters[$filter['id']] = [
                'id' => $filter['id'],
                'name' => $filter['name'],
                'module' => $filter['module'],
                'type' => $filter['type'],
                'filterdefs' => $filter['filterdefs'],
            ];
        }
        return $moduleFilters;
    }

    /**
     * returns teh number of beans matching a given filter id
     *
     * @param $filterId the filter id
     * @return int the numberof matched records
     */
    public function getCountForFilterId($filterId)
    {
        $db = DBManagerFactory::getInstance();

        $filter = $db->fetchByAssoc($db->query('SELECT * FROM sysmodulefilters WHERE id=\'' . $db->quote($filterId) . '\' UNION SELECT * FROM syscustommodulefilters WHERE id=\'' . $db->quote($filterId) . '\''));
        if (!$filter) return 0;

        $seed = BeanFactory::getBean($filter['module']);
        $whereClause = $this->generateWhereClauseForFilterId($filterId);
        $result = $db->fetchByAssoc($db->query("SELECT count(*) entry_count FROM {$seed->_tablename} WHERE deleted = 0 AND $whereClause"));
        return $result['entry_count'] ?: 0;

    }

    /**
     * extracts all fields used in a filter
     *
     * @param $filterId
     * @return string
     */
    public function getFilterFields($filterId)
    {
        $db = DBManagerFactory::getInstance();
        $filter = $db->fetchByAssoc($db->query('SELECT * FROM sysmodulefilters WHERE id=\'' . $db->quote($filterId) . '\' UNION SELECT * FROM syscustommodulefilters WHERE id=\'' . $db->quote($filterId) . '\''));
        if (!$filter) return '';

        $conditions = json_decode(html_entity_decode($filter['filterdefs']));

        return $this->getFilterFieldsForGroup($conditions);
    }

    /**
     * extracts the fields for the given group
     *
     * @param $group
     */
    public function getFilterFieldsForGroup($group)
    {
        $fields = [];

        foreach ($group->conditions as $condition) {
            if ($condition->conditions) {
                $fields = array_merge($fields, $this->getFilterFieldsForGroup($condition));
            } else {
                $fields[] = $condition->field;
            }
        }
        return array_unique($fields);
    }

    /**
     * generates a where clause of a given filter id
     *
     * @param $filterId the filter id
     * @param string $tablename the name of the table. this is optiopnal. if not set the table name from teh bean will be taken
     * @return string the filter where clause
     */
    public function generateWhereClauseForFilterId($filterId, $tablename = '', $bean = null)
    {
        $db = DBManagerFactory::getInstance();

        $filter = $db->fetchByAssoc($db->query("SELECT * FROM sysmodulefilters WHERE id='" . $db->quote($filterId) . "' UNION ALL SELECT * FROM syscustommodulefilters WHERE id='" . $db->quote($filterId) . "'"));
        if (!$filter) return '';

        // set id and module
        $this->filterid = $filterId;
        $this->filtermodule = $filter['module'];

        if (!$tablename) {
            $seed = BeanFactory::getBean($filter['module']);
            $tablename = $seed->_tablename;
        }

        $conditions = json_decode(html_entity_decode($filter['filterdefs']));

        $whereClause = $this->buildSQLWhereClauseForGroup($conditions, $tablename);

        // if we have a filter method, that method shoudl return an array of IDs
        if (!empty($filter['filtermethod'])) {
            $filterMethodArray = explode('->', $filter['filtermethod']);
            $class = $filterMethodArray[0];
            $method = $filterMethodArray[1];
            if (class_exists($class)) {
                $focus = new $class();
                if (method_exists($focus, $method)) {
                    $ids = $focus->$method($bean);
                    if (is_array($ids)) {
                        // if ids array empty return false
                        $whereClause = count($ids) == 0 ? false : (!empty($whereClause) ? "($whereClause) AND " : "") . " ($tablename.id IN ('" . implode("','", $ids) . "'))";
                    } else if($ids){
                        $whereClause = (!empty($whereClause) ? "($whereClause) AND " : "") . " ({$ids})";
                    }
                }
            }
        }

        return $whereClause;

    }

    /**
     * builds the filter query for one group in the condition, the module also serves as filter module when none is set
     *
     * @param object $group
     * @param string $tablename
     * @param string|null $module
     * @return string
     * @throws BadRequestException when a condition's field is not a database field of the filter module
     * @throws Exception when a date value or an amount of days, months or years in a condition cannot be parsed
     */
    public function buildSQLWhereClauseForGroup($group, $tablename, $module = null)
    {
        $current_user = AuthenticationController::getInstance()->getCurrentUser();
        $filterConditionArray = [];
        if (empty($this->filtermodule) && !empty($module)) $this->filtermodule = $module;

        foreach ($group->conditions as $condition) {
            if ($condition->conditions) {
                $filterConditionArray[] = $this->buildSQLWhereClauseForGroup($condition, $tablename, $module);
            } else {
                $filterConditionArray[] = $this->bildSQLWhereStatementForCondition($condition, $tablename);
            }
        }

        // get also users we represent
        $absence = BeanFactory::getBean('UserAbsences');
        $userIds = array_merge([$current_user->id], $absence->getSubstituteIDs());
        $userIds = "'" . join("','", $userIds) . "'";

        $filterCondition = "";

        // build where clause for groupscope and/or groupstate
        if(!empty($module)) $filteredListCondition = $this->buildSQLWhereClauseForLists($group, $tablename, $module, $current_user->id);

        // if we get a condition in teh response use it
        if(!empty($filteredListCondition)) $filterCondition .= " $filteredListCondition ";

        if (!empty($filterConditionArray)) {

            // a group condition which we might have at this stage is always to be used with an AND statement
           if(!empty($filterCondition)) $filterCondition .= " AND ";

            $filterCondition .= ' (' . implode(' ' . $this->getGroupLogicalOperator($group) . ' ', $filterConditionArray) . ')';
            if ($group->groupscope == 'own') {
                $userIds = array_merge([$current_user->id], $absence->getSubstituteIDs());
                $userIds = "'" . join("','", $userIds) . "'";
                $filterCondition = "({$tablename}.assigned_user_id IN ({$userIds}) AND ($filterCondition))";
            }

            if ($group->groupscope == 'ownorgunit') {
                $orgunitIds = array_merge([$current_user->orgunit_id], $absence->getSubstituteOrgUnitIDs());
                $orgunitIds = "'" . join("','", $orgunitIds) . "'";
                $filterCondition = "({$tablename}.assigned_orgunit_id IN ({$orgunitIds}) AND ($filterCondition))";
            }

            // added an option for the creator
            if ($group->groupscope == 'creator') {
                $userIds = array_merge([$current_user->id], $absence->getSubstituteIDs());
                $userIds = "'" . join("','", $userIds) . "'";
                $filterCondition = "({$tablename}.created_by IN ({$userIds}) AND ($filterCondition))";
            }
        }

        // handle geo Data
        if ($group->geography && $group->geography->radius && $module) {
            // ToDo: make the geo search nicer .. relying on the fts settings might not be the best approiach and lead to issues
            $settings = SpiceFTSUtils::getBeanIndexSettings($module);
            $lat = (float) $group->geography->lat;
            $lng = (float) $group->geography->lng;
            $radius = (float) $group->geography->radius;
            $geocondition = "(6371*acos(cos(radians( {$lat}))*cos(radians({$tablename}.{$settings['geolat']}))*cos(radians({$tablename}.{$settings['geolng']})-radians({$lng}))+sin(radians({$lat}))*sin(radians({$tablename}.{$settings['geolat']})))) < {$radius}";
            $filterCondition = "($filterCondition) AND ($geocondition)";
        }

        // check if we shoudl select deleted records
        if($group->deleted) {
            $filterCondition = "($filterCondition) AND ({$tablename}.deleted = 1)";
        }

        return $filterCondition;
    }

    /**
     * special handling for filtered lists by groupscope & groupstate
     * filter list by
     * groupscope: all/own/creator
     * groupstate: active/inactive/activeAndInactive
     *
     * @param $group
     * @param string $tablename
     * @param string $module
     * @param $currentUserId
     * @return string
     */
    private function buildSQLWhereClauseForLists($group, string $tablename, string $module, $currentUserId): string {

        $filteredListCondition = "";

        // special handling for filtered lists by groupscope
        if(property_exists($group, 'groupscope')) {
            if($group->groupscope == 'all' || $group->groupscope == 'own' || $group->groupscope == 'creator') {
                switch ($group->groupscope) {
                    case 'all':
                        // build query also for 'all' to avoid errors
                        break;
                    case 'own':
                        $filteredListCondition .= " ({$tablename}.assigned_user_id = '{$currentUserId}') ";
                        break;
                    case 'creator':
                        $filteredListCondition .= " ({$tablename}.created_by = '{$currentUserId}') ";
                        break;
                }
            }
        }

        // special handling for filtered lists by groupstate
        if(property_exists($group, 'groupstate')) {
            $bean = BeanFactory::getBean($module);
            if(property_exists($bean, 'is_inactive') && ($group->groupstate == 'active' || $group->groupstate == 'inactive' || $group->groupstate == 'activeAndInactive')) {
                if(!empty($filteredListCondition)) $filteredListCondition .= " {$this->getGroupLogicalOperator($group)} ";

                switch ($group->groupstate) {
                    case 'active':
                        $filteredListCondition .= " ({$tablename}.is_inactive = '0') ";
                        break;
                    case 'inactive':
                        $filteredListCondition .= " ({$tablename}.is_inactive = 1) ";
                        break;
                    case 'activeAndInactive':
                        $filteredListCondition .= " ({$tablename}.is_inactive = 0 OR {$tablename}.is_inactive = 1) ";
                        break;
                }
            }
        }

        return $filteredListCondition;
    }

    /**
     * the operators whose field is a relate field and that compare its id field
     */
    private const RELATE_OPERATORS = ['emptyr', 'notemptyr', 'equalr', 'startsr', 'notequalr', 'equalrcu', 'notequalrcu'];

    /**
     * the field definitions of the filter module, empty when no filter module is set
     * @return array
     */
    private function getFilterFieldDefs(): array
    {
        if (empty($this->filtermodule)) return [];
        $seed = BeanFactory::getBean($this->filtermodule);
        return $seed && is_array($seed->field_defs) ? $seed->field_defs : [];
    }

    /**
     * checks that the given name is a database column of the filter module
     * @param mixed $fieldName
     * @return bool
     */
    private function isFilterDbField($fieldName): bool
    {
        if (!is_string($fieldName) || !preg_match('/^\w+$/', $fieldName)) return false;
        $fieldDef = $this->getFilterFieldDefs()[$fieldName] ?? null;
        return is_array($fieldDef) && (empty($fieldDef['source']) || $fieldDef['source'] == 'db');
    }

    /**
     * the qualified column a condition compares, the relate field's id field for the relate operators
     * @param object $condition
     * @param string $tablename
     * @return string
     * @throws BadRequestException when the field is not a database field (or relate field with a database id field) of the filter module
     */
    private function getConditionColumn(object $condition, string $tablename): string
    {
        $fieldName = $condition->field;
        if (in_array($condition->operator, self::RELATE_OPERATORS)) {
            $fieldName = is_string($condition->field) ? ($this->getFilterFieldDefs()[$condition->field]['id_name'] ?? null) : null;
        }
        if (!$this->isFilterDbField($fieldName)) {
            throw new BadRequestException('invalid filter field ' . (is_string($condition->field) ? $condition->field : ''));
        }
        return "{$tablename}.{$fieldName}";
    }

    /**
     * the condition value escaped for use inside a quoted SQL string literal
     * @param mixed $value
     * @return string
     */
    private function escapeFilterValue($value): string
    {
        return DBManagerFactory::getInstance()->quote(is_scalar($value) ? (string) $value : '');
    }

    /**
     * the logical operator of a group, OR when the group asks for it, AND otherwise
     * @param object $group
     * @return string
     */
    private function getGroupLogicalOperator(object $group): string
    {
        return strtoupper((string) ($group->logicaloperator ?? '')) == 'OR' ? 'OR' : 'AND';
    }

    /**
     * the SQL where statement for a condition on a field behind one or more links, stored as parent:Module::link:Module:link::field:name; true when one of the related records matches, false when there is none
     * @param object $condition
     * @param string $tablename
     * @return string|null
     * @throws BadRequestException when a link does not exist or the field is not a database field of the module the links lead to
     * @throws Exception when a date value or an amount of days, months or years cannot be parsed
     */
    private function buildSQLWhereStatementForLinkedCondition(object $condition, string $tablename): ?string
    {
        $module = $this->filtermodule;
        $seed = BeanFactory::getBean($module);
        if (!$seed) {
            throw new BadRequestException('invalid filter field ' . $condition->field);
        }

        $startAlias = 'lnk0';
        $alias = $startAlias;
        $joins = '';
        $fieldName = '';

        foreach (explode('::', $condition->field) as $index => $segment) {
            $parts = explode(':', $segment);
            if ($parts[0] == 'field') $fieldName = $parts[1] ?? '';
            if ($parts[0] != 'link') continue;

            $linkName = $parts[2] ?? '';
            if (!preg_match('/^\w+$/', $linkName) || !$seed->load_relationship($linkName)) {
                throw new BadRequestException('invalid filter field ' . $condition->field);
            }

            $nextAlias = 'lnk' . ($index + 1);
            $joins .= $seed->$linkName->getJoin([
                'join_type' => ' INNER JOIN ',
                'left_join_table_alias' => $alias,
                'right_join_table_alias' => $alias,
                'join_table_alias' => $nextAlias,
                'join_table_link_alias' => $nextAlias . 'r',
            ]);
            $alias = $nextAlias;
            $module = $seed->$linkName->getRelatedModuleName();
            $seed = BeanFactory::getBean($module);
            if (!$seed) {
                throw new BadRequestException('invalid filter field ' . $condition->field);
            }
        }

        if (empty($fieldName) || $alias == $startAlias) {
            throw new BadRequestException('invalid filter field ' . $condition->field);
        }

        # the field is checked against the module the links lead to
        $linkedFilter = new SysModuleFilters();
        $linkedFilter->filtermodule = $module;
        $linkedCondition = clone $condition;
        $linkedCondition->field = $fieldName;
        $linkedStatement = $linkedFilter->bildSQLWhereStatementForCondition($linkedCondition, $alias);
        if ($linkedStatement === null) return null;

        return "EXISTS (SELECT {$startAlias}.id FROM {$tablename} {$startAlias} {$joins} WHERE {$startAlias}.id = {$tablename}.id AND {$startAlias}.deleted = 0 AND {$linkedStatement})";
    }

    /**
     * generates the SQL where statement for a single condition, null for an unknown operator or a relate operator without filter module
     *
     * @param object $condition
     * @param string $tablename
     * @return string|null
     * @throws BadRequestException when the condition's field is not a database field of the filter module
     * @throws Exception when a date value or an amount of days, months or years cannot be parsed
     */
    public function bildSQLWhereStatementForCondition($condition, $tablename)
    {
        # a field behind one or more links is checked on the records the links lead to
        if (str_contains((string) $condition->field, '::')) {
            return $this->buildSQLWhereStatementForLinkedCondition($condition, $tablename);
        }

        if (in_array($condition->operator, self::RELATE_OPERATORS) && !$this->filtermodule) return null;

        $column = $this->getConditionColumn($condition, $tablename);
        $value = $this->escapeFilterValue($condition->filtervalue ?? '');
        $amount = (int) ($condition->filtervalue ?? 0);

        switch ($condition->operator) {
            case 'empty':
            case 'emptyr':
                return "{$column} IS NULL";
            case 'notempty':
            case 'notemptyr':
                # specific treatment for Oracle
                if (DBManagerFactory::getInstance()->dbType == 'oci8') {
                    return "{$column} IS NOT NULL";
                }
                return "({$column} IS NOT NULL AND {$column} <> '')";
            case 'equals':
                if ($this->isMultiEnumCondition($condition)) {
                    return "{$column} LIKE '%{$value}%'";
                }
                return "{$column} = '{$value}'";
            case 'notequals':
                return "{$column} <> '{$value}'";
            case 'equalr':
                return "{$column} = '" . $this->escapeFilterValue(explode('::', (string) $condition->filtervalue)[0]) . "'";
            case 'startsr':
                return "{$column} LIKE '" . $this->escapeFilterValue(explode('::', (string) $condition->filtervalue)[0]) . "%'";
            case 'notequalr':
                return "{$column} <> '" . $this->escapeFilterValue(explode('::', (string) $condition->filtervalue)[0]) . "'";
            case 'equalrcu':
                $currentUser = AuthenticationController::getInstance()->getCurrentUser();
                return "{$column} = '" . $this->escapeFilterValue($currentUser->id) . "'";
            case 'notequalrcu':
                $currentUser = AuthenticationController::getInstance()->getCurrentUser();
                return "{$column} <> '" . $this->escapeFilterValue($currentUser->id) . "'";
            case 'oneof':
                $valArray = $this->getEscapedFilterValueList($condition->filtervalue);
                if ($this->isMultiEnumCondition($condition)) {
                    return '(' . implode(' OR ', array_map(fn($item) => "{$column} LIKE '%{$item}%'", $valArray)) . ')';
                }
                return "{$column} IN ('" . implode("','", $valArray) . "')";
            case 'notoneof':
                $valArray = $this->getEscapedFilterValueList($condition->filtervalue);
                if ($this->isMultiEnumCondition($condition)) {
                    return '(' . implode(' AND ', array_map(fn($item) => "{$column} NOT LIKE '%{$item}%'", $valArray)) . ')';
                }
                return "{$column} NOT IN ('" . implode("','", $valArray) . "')";
            case 'true':
                return "{$column} = 1";
            case 'false':
                return "{$column} = 0";
            case 'starts':
                return "{$column} LIKE '{$value}%'";
            case 'contains':
                return "{$column} LIKE '%{$value}%'";
            case 'ncontains':
                return "{$column} NOT LIKE '%{$value}%'";
            case 'greater':
                return "{$column} > '{$value}'";
            case 'gequal':
                return "{$column} >= '{$value}'";
            case 'less':
                return "{$column} < '{$value}'";
            case 'lequal':
                return "{$column} <= '{$value}'";
            case 'between':
                return "({$column} >= '{$value}' AND {$column} <= '" . $this->escapeFilterValue($condition->filtervalueto ?? '') . "')";
            case 'betweend':
                $currentUser = AuthenticationController::getInstance()->getCurrentUser();
                $timeZone = $currentUser->getPreference('timezone');
                $start =  date_create_from_format(TimeDate::DB_DATETIME_FORMAT, $condition->filtervalue . ' 00:00:00', new DateTimeZone($timeZone))->setTimezone(new DateTimeZone('UTC'))->format(TimeDate::DB_DATETIME_FORMAT);
                $end =  date_create_from_format(TimeDate::DB_DATETIME_FORMAT, $condition->filtervalueto . ' 23:59:59', new DateTimeZone($timeZone))->setTimezone(new DateTimeZone('UTC'))->format(TimeDate::DB_DATETIME_FORMAT);
                return "({$column} >= '{$start}' AND {$column} <= '{$end}')";
            case 'today':
                $today = date_format(new DateTime(), 'Y-m-d');
                $currentUser = AuthenticationController::getInstance()->getCurrentUser();
                $timeZone = $currentUser->getPreference('timezone');
                $start =  date_create_from_format(TimeDate::DB_DATETIME_FORMAT, $today . ' 00:00:00', new DateTimeZone($timeZone))->setTimezone(new DateTimeZone('UTC'))->format(TimeDate::DB_DATETIME_FORMAT);
                $end =  date_create_from_format(TimeDate::DB_DATETIME_FORMAT, $today . ' 23:59:59', new DateTimeZone($timeZone))->setTimezone(new DateTimeZone('UTC'))->format(TimeDate::DB_DATETIME_FORMAT);

                return "({$column} >= '{$start}' AND {$column} <= '{$end}')";
            case 'past':
                $now = date_format(new DateTime('now', new DateTimeZone('UTC')), TimeDate::DB_DATETIME_FORMAT);
                return "{$column} < '$now'";
            case 'future':
                $now = date_format(new DateTime('now', new DateTimeZone('UTC')), TimeDate::DB_DATETIME_FORMAT);
                return "{$column} > '$now'";
            case 'thismonth':
                $currentUser = AuthenticationController::getInstance()->getCurrentUser();
                $timeZone = $currentUser->getPreference('timezone');
                $from = date_create_from_format(TimeDate::DB_DATETIME_FORMAT, date_format(new DateTime('now', new DateTimeZone($timeZone)), 'Y-m-01 00:00:00'), new DateTimeZone($timeZone))->setTimezone(new DateTimeZone('UTC'))->format(TimeDate::DB_DATETIME_FORMAT);
                $to = date_create_from_format(TimeDate::DB_DATETIME_FORMAT, date_format(new DateTime('now', new DateTimeZone($timeZone)), 'Y-m-t 23:59:59'), new DateTimeZone($timeZone))->setTimezone(new DateTimeZone('UTC'))->format(TimeDate::DB_DATETIME_FORMAT);
                return "({$column} > '{$from}' AND {$column} <= '{$to}')";
            case 'nextmonth':
                $currentUser = AuthenticationController::getInstance()->getCurrentUser();
                $timeZone = $currentUser->getPreference('timezone');
                $date = new DateTime('now', new DateTimeZone($timeZone));
                $date->add(new DateInterval('P1M'));
                $from = date_create_from_format(TimeDate::DB_DATETIME_FORMAT, date_format($date, 'Y-m-01 00:00:00'), new DateTimeZone($timeZone))->setTimezone(new DateTimeZone('UTC'))->format(TimeDate::DB_DATETIME_FORMAT);
                $to = date_create_from_format(TimeDate::DB_DATETIME_FORMAT, date_format($date, 'Y-m-t 23:59:59'), new DateTimeZone($timeZone))->setTimezone(new DateTimeZone('UTC'))->format(TimeDate::DB_DATETIME_FORMAT);
                return "({$column} >= '{$from}' AND {$column} <= '{$to}')";
            case 'thisyear':
                $currentUser = AuthenticationController::getInstance()->getCurrentUser();
                $timeZone = $currentUser->getPreference('timezone');
                $date = new DateTime('now', new DateTimeZone($timeZone));
                $from = date_create_from_format(TimeDate::DB_DATETIME_FORMAT, date_format($date, 'Y-01-01 00:00:00'), new DateTimeZone($timeZone))->setTimezone(new DateTimeZone('UTC'))->format(TimeDate::DB_DATETIME_FORMAT);
                $to = date_create_from_format(TimeDate::DB_DATETIME_FORMAT, date_format($date, 'Y-12-31 23:59:59'), new DateTimeZone($timeZone))->setTimezone(new DateTimeZone('UTC'))->format(TimeDate::DB_DATETIME_FORMAT);
                return "({$column} >= '{$from}' AND {$column} <= '{$to}')";
            case 'nextyear':
                $currentUser = AuthenticationController::getInstance()->getCurrentUser();
                $timeZone = $currentUser->getPreference('timezone');
                $date = new DateTime('now', new DateTimeZone($timeZone));
                $date->add(new DateInterval('P1Y'));
                $from = date_create_from_format(TimeDate::DB_DATETIME_FORMAT, date_format($date, 'Y-01-01 00:00:00'), new DateTimeZone($timeZone))->setTimezone(new DateTimeZone('UTC'))->format(TimeDate::DB_DATETIME_FORMAT);
                $to = date_create_from_format(TimeDate::DB_DATETIME_FORMAT, date_format($date, 'Y-12-31 23:59:59'), new DateTimeZone($timeZone))->setTimezone(new DateTimeZone('UTC'))->format(TimeDate::DB_DATETIME_FORMAT);
                return "({$column} >= '{$from}' AND {$column} <= '{$to}')";
            case 'inndays':
                $currentUser = AuthenticationController::getInstance()->getCurrentUser();
                $timeZone = $currentUser->getPreference('timezone');
                $date = new DateTime('now', new DateTimeZone($timeZone));
                $date->add(new DateInterval("P{$amount}D"));
                $from = date_create_from_format(TimeDate::DB_DATETIME_FORMAT, date_format($date, TimeDate::DB_DATE_FORMAT . ' 00:00:00'), new DateTimeZone($timeZone))->setTimezone(new DateTimeZone('UTC'))->format(TimeDate::DB_DATETIME_FORMAT);
                $to = date_create_from_format(TimeDate::DB_DATETIME_FORMAT, date_format($date, TimeDate::DB_DATE_FORMAT . ' 23:59:59'), new DateTimeZone($timeZone))->setTimezone(new DateTimeZone('UTC'))->format(TimeDate::DB_DATETIME_FORMAT);
                return "({$column} >= '{$from}' AND {$column} <= '{$to}')";
            case 'thisday':
                $date = new DateTime(null, new DateTimeZone('UTC'));
                return "(DAY({$column}) = '{$date->format('d')}' AND MONTH({$column}) = '{$date->format('m')}')";
            case 'ndaysago':
                $currentUser = AuthenticationController::getInstance()->getCurrentUser();
                $timeZone = $currentUser->getPreference('timezone');
                $date = new DateTime('now', new DateTimeZone($timeZone));
                $date->sub(new DateInterval("P{$amount}D"));
                $from = date_create_from_format(TimeDate::DB_DATETIME_FORMAT, date_format($date, TimeDate::DB_DATE_FORMAT . ' 00:00:00'), new DateTimeZone($timeZone))->setTimezone(new DateTimeZone('UTC'))->format(TimeDate::DB_DATETIME_FORMAT);
                $to = date_create_from_format(TimeDate::DB_DATETIME_FORMAT, date_format($date, TimeDate::DB_DATE_FORMAT . ' 23:59:59'), new DateTimeZone($timeZone))->setTimezone(new DateTimeZone('UTC'))->format(TimeDate::DB_DATETIME_FORMAT);
                return "({$column} >= '{$from}' AND {$column} <= '{$to}')";
            case 'inlessthanndays':
            case 'inlessthandays':
                $date = new DateTime(null, new DateTimeZone('UTC'));
                $date->sub(new DateInterval("P{$amount}D"));
                return "{$column} <= '" . $date->format(TimeDate::DB_DATE_FORMAT) . " 23:59:59'";
            case 'inmorethanndays':
                $date = new DateTime(null, new DateTimeZone('UTC'));
                $date->add(new DateInterval("P{$amount}D"));
                return "{$column} >= '" . $date->format(TimeDate::DB_DATE_FORMAT) . " 23:59:59'";
            case 'inlastndays':
                $currentUser = AuthenticationController::getInstance()->getCurrentUser();
                $timeZone = $currentUser->getPreference('timezone');
                $date = new DateTime('now', new DateTimeZone($timeZone));
                $date->sub(new DateInterval("P{$amount}D"));
                $to = date_create_from_format(TimeDate::DB_DATETIME_FORMAT, date_format($date, TimeDate::DB_DATE_FORMAT . ' 23:59:59'), new DateTimeZone($timeZone))->setTimezone(new DateTimeZone('UTC'))->format(TimeDate::DB_DATETIME_FORMAT);
                return "{$column} >= '{$to}'";
            case 'lastndays':
                $currentUser = AuthenticationController::getInstance()->getCurrentUser();
                $timeZone = $currentUser->getPreference('timezone');
                $date = new DateTime('now', new DateTimeZone($timeZone));
                $date->sub(new DateInterval("P{$amount}D"));
                $to = date_create_from_format(TimeDate::DB_DATETIME_FORMAT, date_format($date, TimeDate::DB_DATE_FORMAT . ' 23:59:59'), new DateTimeZone($timeZone))->setTimezone(new DateTimeZone('UTC'))->format(TimeDate::DB_DATETIME_FORMAT);
                return "{$column} >= '$to'";
            case 'lastnmonths':
                $currentUser = AuthenticationController::getInstance()->getCurrentUser();
                $timeZone = $currentUser->getPreference('timezone');
                $date = new DateTime('now', new DateTimeZone($timeZone));
                $date->sub(new DateInterval("P{$amount}M"));
                $to = date_create_from_format(TimeDate::DB_DATETIME_FORMAT, date_format($date, TimeDate::DB_DATE_FORMAT . ' 23:59:59'), new DateTimeZone($timeZone))->setTimezone(new DateTimeZone('UTC'))->format(TimeDate::DB_DATETIME_FORMAT);
                return "{$column} >= '$to'";
            case 'untilyesterday':
                $currentUser = AuthenticationController::getInstance()->getCurrentUser();
                $timeZone = $currentUser->getPreference('timezone');
                $date = new DateTime('now', new DateTimeZone($timeZone));
                $from = date_create_from_format(TimeDate::DB_DATETIME_FORMAT, date_format($date, TimeDate::DB_DATE_FORMAT . ' 00:00:00'), new DateTimeZone($timeZone))->setTimezone(new DateTimeZone('UTC'))->format(TimeDate::DB_DATETIME_FORMAT);
                return "({$column} < '$from')";
            case 'fromtomorrow':
                $currentUser = AuthenticationController::getInstance()->getCurrentUser();
                $timeZone = $currentUser->getPreference('timezone');
                $date = new DateTime('now', new DateTimeZone($timeZone));
                $to = date_create_from_format(TimeDate::DB_DATETIME_FORMAT, date_format($date, TimeDate::DB_DATE_FORMAT . ' 23:59:59'), new DateTimeZone($timeZone))->setTimezone(new DateTimeZone('UTC'))->format(TimeDate::DB_DATETIME_FORMAT);
                return "({$column} > '$to')";
            case 'nyearsago':
                $seed = BeanFactory::getBean($this->filtermodule);
                $currentUser = AuthenticationController::getInstance()->getCurrentUser();
                $timeZone = $currentUser->getPreference('timezone');
                $dateToday = new DateTime('now', new DateTimeZone($timeZone));
                $dateToday->sub(new DateInterval("P{$amount}Y"));
                if ( $seed->field_defs[$condition->field]['type'] === 'date') {
                    $sql = "({$column} = '{$dateToday->format( TimeDate::DB_DATE_FORMAT )}')";
                } else {
                    $from = date_create_from_format(TimeDate::DB_DATETIME_FORMAT, date_format($dateToday, TimeDate::DB_DATE_FORMAT . ' 00:00:00'), new DateTimeZone($timeZone))->setTimezone(new DateTimeZone('UTC'))->format(TimeDate::DB_DATETIME_FORMAT);
                    $to = date_create_from_format(TimeDate::DB_DATETIME_FORMAT, date_format($dateToday, TimeDate::DB_DATE_FORMAT . ' 23:59:59'), new DateTimeZone($timeZone))->setTimezone(new DateTimeZone('UTC'))->format(TimeDate::DB_DATETIME_FORMAT);
                    $sql = "({$column} >= '{$from}' AND {$column} <= '{$to}')";
                }
                return $sql;
        }
    }

    /**
     * checks whether the condition's field is a multienum field of the filter module
     * @param object $condition
     * @return bool
     */
    private function isMultiEnumCondition(object $condition): bool
    {
        return ($this->getFilterFieldDefs()[$condition->field]['type'] ?? null) == 'multienum';
    }

    /**
     * the values of a list condition (array or comma separated string), each escaped for a quoted SQL string literal
     * @param mixed $filterValue
     * @return string[]
     */
    private function getEscapedFilterValueList($filterValue): array
    {
        $valArray = is_array($filterValue) ? $filterValue : explode(',', (string) $filterValue);
        return array_map(fn($item) => $this->escapeFilterValue($item), $valArray);
    }

    /**
     * @deprecated since 2024.02.001
     * @param $filterId
     * @param $bean
     * @return mixed
     */
    public function generareElasticFilterForFilterId($filterId, $bean = null){
        return generateElasticFilterForFilterId($filterId, $bean);
    }

    /**
     * generates the elastic filter for a given filterid
     *
     * @param $filterId
     * @return array|string
     */
    public function generateElasticFilterForFilterId($filterId, $bean = null)
    {
        $db = DBManagerFactory::getInstance();

        $dbfilter = $db->fetchByAssoc($db->query('SELECT * FROM sysmodulefilters WHERE id=\'' . $db->quote($filterId) . '\' UNION SELECT * FROM syscustommodulefilters WHERE id=\'' . $db->quote($filterId) . '\''));
        if (!$dbfilter) return '';

        $conditions = json_decode(html_entity_decode($dbfilter['filterdefs']));

        // set id and module
        $this->filterid = $filterId;
        $this->filtermodule = $dbfilter['module'];

        $filter = $this->buildElasticFilterForGroup($conditions);

        // if we have a filter method, that method shoudl return an array of IDs
        if (!empty($dbfilter['filtermethod'])) {
            $filterMethodArray = explode('->', $dbfilter['filtermethod']);
            $class = $filterMethodArray[0];
            $method = $filterMethodArray[1];
            if (class_exists($class)) {
                $focus = new $class();
                if (method_exists($focus, $method)) {
                    $ids = $focus->$method($bean);
                    if (count($ids) > 0) {
                        $filter['bool']['must'][] = ["terms" => ['id' => $ids]];
                    }
                }
            }
        }

        return $filter;
    }


    /**
     * builds an elastic filter for a given group. Calls itself recursivley if a group has subgrups
     *
     * @param $group object the group definition
     * @return array
     */
    public function buildElasticFilterForGroup($group)
    {
        $current_user = AuthenticationController::getInstance()->getCurrentUser();
        $filterConditionArray = [];
        $filterCondition = [];
        if ($group->conditions) {
            foreach ($group->conditions as $condition) {
                if ($condition->conditions) {
                    $filterConditionArray[] = $this->buildElasticFilterForGroup($condition);
                } else {
                    $filterConditionArray[] = $this->buildElasticFilterForCondition($condition);
                }
            }

            switch ($group->logicaloperator) {
                case 'and':
                    $filterCondition['must'] = $filterConditionArray;
                    break;
                default:
                    $filterCondition['should'] = $filterConditionArray;
                    $filterCondition['minimum_should_match'] = 1;
                    break;
            }
        }

        // handle group scope
        if($group->groupscope == 'own' || $group->groupscope == 'ownorgunit' || $group->groupscope == 'creator') {
            // get also users we represent
            $absence = BeanFactory::getBean('UserAbsences');

            switch ($group->groupscope) {
                case 'own':
                    $filterCondition['must'][] = ["terms" => ["assigned_user_id" => array_merge([$current_user->id], $absence->getSubstituteIDs())]];
                    break;
                case 'ownorgunit':
                    $filterCondition['must'][] = ["terms" => ["assigned_orgunit_id" => array_merge([$current_user->orgunit_id], $absence->getSubstituteOrgUnitIDs())]];
                    break;
                case 'creator':
                    $filterCondition['must'][] = ["terms" => ["created_by" => array_merge([$current_user->id], $absence->getSubstituteIDs())]];
                    break;
            }
        }

        if($group->groupstate == 'active' || $group->groupstate == 'inactive' || $group->groupstate == 'activeAndInactive') {
            switch ($group->groupstate) {
                case 'active':
                    $filterCondition['must'][] = ["terms" => ["is_inactive" => ['0']]];
                    break;
                case 'inactive':
                    $filterCondition['must'][] = ["terms" => ["is_inactive" => ['1']]];
                    break;
                case 'activeAndInactive':
                    $filterCondition['must'][] = ["terms" => ["is_inactive" => ['1', '0']]];
                    break;
            }
        }

        // handle geo Data
        if ($group->geography && $group->geography->radius) {
            $filterCondition['must'][] = [
                "geo_distance" => [
                    "distance" => $group->geography->radius . "km",
                    "_location" => [
                        "lat" => $group->geography->lat,
                        "lon" => $group->geography->lng,
                    ]
                ]
            ];
        }

        return count($filterCondition) > 0 ? ['bool' => $filterCondition] : [];
    }

    private function checkMinNGramLength($searchvalue){
        if(strlen($searchvalue) < $this->minNgram){
            throw new BadRequestException("Minimum NGram Length ({$this->minNgram}) not matched in query");
        }
    }

    /**
     * builds the filter for a single condition
     *
     * @param $condition
     * @return array
     * @throws Exception
     */
    public function buildElasticFilterForCondition($condition)
    {
        switch ($condition->operator) {
            case 'empty':
                return ['bool' => ['must_not' => [['exists' => ["field" => $condition->field]]]]];
            case 'emptyr':
                if ($this->filtermodule) {
                    $seed = BeanFactory::getBean($this->filtermodule);
                    $relatedField = $seed->field_defs[$condition->field]['id_name'];
                    return ['bool' => ['must_not' => [['exists' => ["field" => $relatedField]]]]];
                }
                break;
            case 'notemptyr':
                if ($this->filtermodule) {
                    $seed = BeanFactory::getBean($this->filtermodule);
                    $relatedField = $seed->field_defs[$condition->field]['id_name'];
                    return ['exists' => ["field" => $relatedField]];
                }
                break;
            case 'notempty':
                return ['exists' => ["field" => $condition->field]];
            case 'equals':
                $seed = BeanFactory::getBean($this->filtermodule);
                $isMultiEnum = $seed->field_defs[$condition->field]['type'] == 'multienum';
                if ($isMultiEnum) {
                    return ['match' => [$condition->field => $condition->filtervalue]];
                } else {
                    return ['term' => [$condition->field . '.raw' => $condition->filtervalue]];
                }
            case 'notequals':
                return ['bool' => ['must_not' => ['term' => [$condition->field . '.raw' => $condition->filtervalue]]]];
            case 'equalr':
                if ($this->filtermodule) {
                    $seed = BeanFactory::getBean($this->filtermodule);
                    $relatedField = $seed->field_defs[$condition->field]['id_name'];
                    $filtervalues = explode('::', $condition->filtervalue);
                    return ['term' => [$relatedField => $filtervalues['0']]];
                }
                break;
            case 'notequalr':
                if ($this->filtermodule) {
                    $seed = BeanFactory::getBean($this->filtermodule);
                    $relatedField = $seed->field_defs[$condition->field]['id_name'];
                    $filtervalues = explode('::', $condition->filtervalue);
                    return ['bool' => ['must_not' => ['term' => [$relatedField . '.raw' => $filtervalues['0']]]]];
                }
                break;
            case 'equalrcu':
                if ($this->filtermodule) {
                    $currentUser = AuthenticationController::getInstance()->getCurrentUser();
                    $seed = BeanFactory::getBean($this->filtermodule);
                    $relatedField = $seed->field_defs[$condition->field]['id_name'];
                    return ['term' => [$relatedField => $currentUser->id]];
                }
                break;
            case 'notequalrcu':
                if ($this->filtermodule) {
                    $currentUser = AuthenticationController::getInstance()->getCurrentUser();
                    $seed = BeanFactory::getBean($this->filtermodule);
                    $relatedField = $seed->field_defs[$condition->field]['id_name'];
                    return ['bool' => ['must_not' => ['term' => [$relatedField . '.raw' => $currentUser->id]]]];
                }
                break;
            case 'startsr':
                if ($this->filtermodule) {
                    //$seed = BeanFactory::getBean($this->filtermodule);
                    //$relatedField = $seed->field_defs[$condition->field]['id_name'];
                    $filtervalues = explode('::', $condition->filtervalue);
                    return ['wildcard' => [$condition->field . '.raw' => $filtervalues['0'] . '*']];
                }
                break;
            case 'oneof':
                if (is_array($condition->filtervalue)) {
                    $valArray = $condition->filtervalue;
                } else {
                    $valArray = explode(',', $condition->filtervalue);
                }

                $seed = BeanFactory::getBean($this->filtermodule);
                $isMultiEnum = $seed->field_defs[$condition->field]['type'] == 'multienum';
                if ($isMultiEnum) {
                    $matchArray = array_map(function ($item) use ($condition) {return ['match' => [$condition->field => $item]]; }, $valArray);
                    return ['bool' => ['should' => $matchArray]];
                } else {
                    return ['terms' => [$condition->field . '.raw' => $valArray]];
                }
            case 'notoneof':
                if (is_array($condition->filtervalue)) {
                    $valArray = $condition->filtervalue;
                } else {
                    $valArray = explode(',', $condition->filtervalue);
                }

                $seed = BeanFactory::getBean($this->filtermodule);
                $isMultiEnum = $seed->field_defs[$condition->field]['type'] == 'multienum';
                if ($isMultiEnum) {
                    $matchArray = array_map(function ($item) use ($condition) {return ['match' => [$condition->field => $item]]; }, $valArray);
                    return ['bool' => ['must_not' => $matchArray]];
                } else {
                    return ['bool' => ['must_not' => ['terms' =>  [$condition->field . '.raw' => $valArray]]]];
                }
            case 'true':
                return ['term' => [$condition->field . '.raw' => 1]];
            case 'false':
                return ['term' => [$condition->field . '.raw' => 0]];
            case 'starts':
                $this->checkMinNGramLength($condition->filtervalue);
                return ['wildcard' => [$condition->field . '.raw' => $condition->filtervalue . '*']];
            case 'contains':
                $this->checkMinNGramLength($condition->filtervalue);
                return ['match' => [$condition->field => $condition->filtervalue]];
            case 'ncontains':
                $this->checkMinNGramLength($condition->filtervalue);
                return ['bool' => ['must_not' => [['match' => [$condition->field => $condition->filtervalue]]]]];
            case 'greater':
                return ['range' => [$condition->field . '.raw' => ['gt' => $condition->filtervalue]]];
            case 'gequal':
                return ['range' => [$condition->field . '.raw' => ['gte' => $condition->filtervalue]]];
            case 'less':
                return ['range' => [$condition->field . '.raw' => ['lt' => $condition->filtervalue]]];
            case 'lequal':
                return ['range' => [$condition->field . '.raw' => ['lte' => $condition->filtervalue]]];
            case 'between':
                return ['range' => [$condition->field . '.raw' => ['gte' => $condition->filtervalue, 'lte' => $condition->filtervalueto]]];
            case 'betweend':
                $currentUser = AuthenticationController::getInstance()->getCurrentUser();
                $timeZone = $currentUser->getPreference('timezone');
                $start =  date_create_from_format(TimeDate::DB_DATETIME_FORMAT, $condition->filtervalue . ' 00:00:00', new DateTimeZone($timeZone))->setTimezone(new DateTimeZone('UTC'))->format(TimeDate::DB_DATETIME_FORMAT);
                $end =  date_create_from_format(TimeDate::DB_DATETIME_FORMAT, $condition->filtervalueto . ' 23:59:59', new DateTimeZone($timeZone))->setTimezone(new DateTimeZone('UTC'))->format(TimeDate::DB_DATETIME_FORMAT);
                return ['range' => [$condition->field => ['gte' => $start, 'lte' => $end]]];
            case 'today':
                $today = date_format(new DateTime(), 'Y-m-d');
                $currentUser = AuthenticationController::getInstance()->getCurrentUser();
                $timeZone = $currentUser->getPreference('timezone');
                $start =  date_create_from_format(TimeDate::DB_DATETIME_FORMAT, $today . ' 00:00:00', new DateTimeZone($timeZone))->setTimezone(new DateTimeZone('UTC'))->format(TimeDate::DB_DATETIME_FORMAT);
                $end =  date_create_from_format(TimeDate::DB_DATETIME_FORMAT, $today . ' 23:59:59', new DateTimeZone($timeZone))->setTimezone(new DateTimeZone('UTC'))->format(TimeDate::DB_DATETIME_FORMAT);
                return ['range' => [$condition->field => ['gte' => $start, "lte" => $end]]];
            case 'past':
                $now = date_format(new DateTime('now', new DateTimeZone('UTC')), TimeDate::DB_DATETIME_FORMAT);
                return ['range' => [$condition->field => ["lt" => $now]]];
            case 'future':
                $now = date_format(new DateTime('now', new DateTimeZone('UTC')), TimeDate::DB_DATETIME_FORMAT);
                return ['range' => [$condition->field => ["gt" => $now]]];
            case 'thismonth':
                $currentUser = AuthenticationController::getInstance()->getCurrentUser();
                $timeZone = $currentUser->getPreference('timezone');
                $from = date_create_from_format(TimeDate::DB_DATETIME_FORMAT, date_format(new DateTime('now', new DateTimeZone($timeZone)), 'Y-m-01 00:00:00'), new DateTimeZone($timeZone))->setTimezone(new DateTimeZone('UTC'))->format(TimeDate::DB_DATETIME_FORMAT);
                $to = date_create_from_format(TimeDate::DB_DATETIME_FORMAT, date_format(new DateTime('now', new DateTimeZone($timeZone)), 'Y-m-t 23:59:59'), new DateTimeZone($timeZone))->setTimezone(new DateTimeZone('UTC'))->format(TimeDate::DB_DATETIME_FORMAT);
                return ['range' => [$condition->field => ['gte' => $from, "lte" => $to]]];
            case 'nextmonth':
                $currentUser = AuthenticationController::getInstance()->getCurrentUser();
                $timeZone = $currentUser->getPreference('timezone');
                $date = new DateTime('now', new DateTimeZone($timeZone));
                $date->add(new DateInterval('P1M'));
                $from = date_create_from_format(TimeDate::DB_DATETIME_FORMAT, date_format($date, 'Y-m-01 00:00:00'), new DateTimeZone($timeZone))->setTimezone(new DateTimeZone('UTC'))->format(TimeDate::DB_DATETIME_FORMAT);
                $to = date_create_from_format(TimeDate::DB_DATETIME_FORMAT, date_format($date, 'Y-m-t 23:59:59'), new DateTimeZone($timeZone))->setTimezone(new DateTimeZone('UTC'))->format(TimeDate::DB_DATETIME_FORMAT);
                return ['range' => [$condition->field => ['gte' => $from, "lte" => $to]]];
            case 'thisyear':
                $currentUser = AuthenticationController::getInstance()->getCurrentUser();
                $timeZone = $currentUser->getPreference('timezone');
                $date = new DateTime('now', new DateTimeZone($timeZone));
                $from = date_create_from_format(TimeDate::DB_DATETIME_FORMAT, date_format($date, 'Y-01-01 00:00:00'), new DateTimeZone($timeZone))->setTimezone(new DateTimeZone('UTC'))->format(TimeDate::DB_DATETIME_FORMAT);
                $to = date_create_from_format(TimeDate::DB_DATETIME_FORMAT, date_format($date, 'Y-12-31 23:59:59'), new DateTimeZone($timeZone))->setTimezone(new DateTimeZone('UTC'))->format(TimeDate::DB_DATETIME_FORMAT);
                return ['range' => [$condition->field => ['gte' => $from, "lte" => $to]]];
            case 'nextyear':
                $currentUser = AuthenticationController::getInstance()->getCurrentUser();
                $timeZone = $currentUser->getPreference('timezone');
                $date = new DateTime('now', new DateTimeZone($timeZone));
                $date->add(new DateInterval('P1Y'));
                $from = date_create_from_format(TimeDate::DB_DATETIME_FORMAT, date_format($date, 'Y-01-01 00:00:00'), new DateTimeZone($timeZone))->setTimezone(new DateTimeZone('UTC'))->format(TimeDate::DB_DATETIME_FORMAT);
                $to = date_create_from_format(TimeDate::DB_DATETIME_FORMAT, date_format($date, 'Y-12-31 23:59:59'), new DateTimeZone($timeZone))->setTimezone(new DateTimeZone('UTC'))->format(TimeDate::DB_DATETIME_FORMAT);
                return ['range' => [$condition->field => ['gte' => $from, "lte" => $to]]];
            case 'inndays':
                $currentUser = AuthenticationController::getInstance()->getCurrentUser();
                $timeZone = $currentUser->getPreference('timezone');
                $date = new DateTime('now', new DateTimeZone($timeZone));
                $date->add(new DateInterval("P{$condition->filtervalue}D"));
                $from = date_create_from_format(TimeDate::DB_DATETIME_FORMAT, date_format($date, TimeDate::DB_DATE_FORMAT . ' 00:00:00'), new DateTimeZone($timeZone))->setTimezone(new DateTimeZone('UTC'))->format(TimeDate::DB_DATETIME_FORMAT);
                $to = date_create_from_format(TimeDate::DB_DATETIME_FORMAT, date_format($date, TimeDate::DB_DATE_FORMAT . ' 23:59:59'), new DateTimeZone($timeZone))->setTimezone(new DateTimeZone('UTC'))->format(TimeDate::DB_DATETIME_FORMAT);
                return ['range' => [$condition->field => ['gte' => $from, "lte" => $to]]];
            case 'thisday':
                $today = new DateTime(null, new DateTimeZone('UTC'));
                return ['script' => ['script' => "doc.{$condition->field}.date.monthOfYear == {$today->format('m')} && doc.{$condition->field}.date.dayOfMonth  == {$today->format('d')}"]];
            case 'ndaysago':
                $currentUser = AuthenticationController::getInstance()->getCurrentUser();
                $timeZone = $currentUser->getPreference('timezone');
                $date = new DateTime('now', new DateTimeZone($timeZone));
                $date->sub(new DateInterval("P{$condition->filtervalue}D"));
                $from = date_create_from_format(TimeDate::DB_DATETIME_FORMAT, date_format($date, TimeDate::DB_DATE_FORMAT . ' 00:00:00'), new DateTimeZone($timeZone))->setTimezone(new DateTimeZone('UTC'))->format(TimeDate::DB_DATETIME_FORMAT);
                $to = date_create_from_format(TimeDate::DB_DATETIME_FORMAT, date_format($date, TimeDate::DB_DATE_FORMAT . ' 23:59:59'), new DateTimeZone($timeZone))->setTimezone(new DateTimeZone('UTC'))->format(TimeDate::DB_DATETIME_FORMAT);
                return ['range' => [$condition->field => ['gte' => $from, "lte" => $to]]];
            case 'inlessthanndays':
            case 'inlessthandays':
                $date = new DateTime(null, new DateTimeZone('UTC'));
                $date->add(new DateInterval("P{$condition->filtervalue}D"));
                return ['range' => [$condition->field => ["lte" => $date->format('Y-m-d') . ' 23:59:59']]];
            case 'inmorethanndays':
                $currentUser = AuthenticationController::getInstance()->getCurrentUser();
                $timeZone = $currentUser->getPreference('timezone');
                $date = new DateTime('now', new DateTimeZone($timeZone));
                $date->add(new DateInterval("P{$condition->filtervalue}D"));
                $from = date_create_from_format(TimeDate::DB_DATETIME_FORMAT, date_format($date, TimeDate::DB_DATE_FORMAT . ' 00:00:00'), new DateTimeZone($timeZone))->setTimezone(new DateTimeZone('UTC'))->format(TimeDate::DB_DATETIME_FORMAT);
                return ['range' => [$condition->field => ["gte" => $from]]];
            case 'inlastndays':
                $currentUser = AuthenticationController::getInstance()->getCurrentUser();
                $timeZone = $currentUser->getPreference('timezone');
                $date = new DateTime('now', new DateTimeZone($timeZone));
                $date->sub(new DateInterval("P{$condition->filtervalue}D"));
                $to = date_create_from_format(TimeDate::DB_DATETIME_FORMAT, date_format($date, TimeDate::DB_DATE_FORMAT . ' 23:59:59'), new DateTimeZone($timeZone))->setTimezone(new DateTimeZone('UTC'))->format(TimeDate::DB_DATETIME_FORMAT);
                return ['range' => [$condition->field => ["gte" => $to]]];
            case 'lastndays':
                $currentUser = AuthenticationController::getInstance()->getCurrentUser();
                $timeZone = $currentUser->getPreference('timezone');
                $date = new DateTime('now', new DateTimeZone($timeZone));
                $date->sub(new DateInterval("P{$condition->filtervalue}D"));
                $to = date_create_from_format(TimeDate::DB_DATETIME_FORMAT, date_format($date, TimeDate::DB_DATE_FORMAT . ' 23:59:59'), new DateTimeZone($timeZone))->setTimezone(new DateTimeZone('UTC'))->format(TimeDate::DB_DATETIME_FORMAT);
                return ['range' => [$condition->field => ["gte" => $to]]];
            case 'lastnmonths':
                $currentUser = AuthenticationController::getInstance()->getCurrentUser();
                $timeZone = $currentUser->getPreference('timezone');
                $date = new DateTime('now', new DateTimeZone($timeZone));
                $date->sub(new DateInterval("P{$condition->filtervalue}M"));
                $to = date_create_from_format(TimeDate::DB_DATETIME_FORMAT, date_format($date, TimeDate::DB_DATE_FORMAT . ' 23:59:59'), new DateTimeZone($timeZone))->setTimezone(new DateTimeZone('UTC'))->format(TimeDate::DB_DATETIME_FORMAT);
                return ['range' => [$condition->field => ["gte" => $to]]];
            case 'untilyesterday':
                $currentUser = AuthenticationController::getInstance()->getCurrentUser();
                $timeZone = $currentUser->getPreference('timezone');
                $date = new DateTime('now', new DateTimeZone($timeZone));
                $from = date_create_from_format(TimeDate::DB_DATETIME_FORMAT, date_format($date, TimeDate::DB_DATE_FORMAT . ' 00:00:00'), new DateTimeZone($timeZone))->setTimezone(new DateTimeZone('UTC'))->format(TimeDate::DB_DATETIME_FORMAT);
                return ['range' => [$condition->field => ["lt" => $from]]];
            case 'fromtomorrow':
                $currentUser = AuthenticationController::getInstance()->getCurrentUser();
                $timeZone = $currentUser->getPreference('timezone');
                $date = new DateTime('now', new DateTimeZone($timeZone));
                $to = date_create_from_format(TimeDate::DB_DATETIME_FORMAT, date_format($date, TimeDate::DB_DATE_FORMAT . ' 23:59:59'), new DateTimeZone($timeZone))->setTimezone(new DateTimeZone('UTC'))->format(TimeDate::DB_DATETIME_FORMAT);
                return ['range' => [$condition->field => ["gt" => $to]]];
            case 'nyearsago':
                $seed = BeanFactory::getBean($this->filtermodule);
                $currentUser = AuthenticationController::getInstance()->getCurrentUser();
                $timeZone = $currentUser->getPreference('timezone');
                $dateToday = new DateTime('now', new DateTimeZone($timeZone));
                $dateToday->sub(new DateInterval("P{$condition->filtervalue}Y"));
                if ( $seed->field_defs[$condition->field]['type'] === 'date') {
                    return ['term' => [$condition->field . '.raw' => $dateToday->format( TimeDate::DB_DATE_FORMAT )]];
                } else {
                    $from = date_create_from_format(TimeDate::DB_DATETIME_FORMAT, date_format($dateToday, TimeDate::DB_DATE_FORMAT . ' 00:00:00'), new DateTimeZone($timeZone))->setTimezone(new DateTimeZone('UTC'))->format(TimeDate::DB_DATETIME_FORMAT);
                    $to = date_create_from_format(TimeDate::DB_DATETIME_FORMAT, date_format($dateToday, TimeDate::DB_DATE_FORMAT . ' 23:59:59'), new DateTimeZone($timeZone))->setTimezone(new DateTimeZone('UTC'))->format(TimeDate::DB_DATETIME_FORMAT);
                    return ['range' => [$condition->field => ['gte' => $from, "lte" => $to]]];
                }
        }
    }


    /**
     * checks is a bean matches a filter
     *
     * @param string $filterId the filter id
     * @param SpiceBean $bean the bean that shoudl be checked if the filter matches
     * @return boolean true if the criteria of the filter are matcehd
     */
    public function checkBeanForFilterIdMatch(string $filterId, SpiceBean $bean)
    {
        $db = DBManagerFactory::getInstance();

        $filter = $db->fetchByAssoc($db->query('SELECT * FROM sysmodulefilters WHERE id=\'' . $db->quote($filterId) . '\' UNION SELECT * FROM syscustommodulefilters WHERE id=\'' . $db->quote($filterId) . '\''));
        if (!$filter) return '';

        $conditions = json_decode(html_entity_decode($filter['filterdefs']));

        return $this->checkBeanForFilterMatchGroup($conditions, $bean);

    }

    public function checkBeanForFilterMatchGroup($group, $bean)
    {
        $current_user = AuthenticationController::getInstance()->getCurrentUser();
        $filterConditionArray = [];

        // get also users we represent
        $absence = BeanFactory::getBean('UserAbsences');
        $userIds = array_merge([$current_user->id], $absence->getSubstituteIDs());

        // if the criteria is won and the user does not match return false
        if ($group->groupscope == 'own' && array_search($bean->assigned_user_id, $userIds) === false) return false;

        $conditionmet = false;

        foreach ($group->conditions as $condition) {
            if ( isset( $condition->conditions )) {
                $conditionmet = $this->checkBeanForFilterMatchGroup($condition, $bean);
            } else {
                $conditionmet = $this->checkBeanForFilterMatchCondition($condition, $bean);
            }
            // in case of AND .. one negative is all negative
            // in case of OR one positive is enough
            if (strtoupper($group->logicaloperator) == 'AND' && !$conditionmet) {
                return false;
            } else if (strtoupper($group->logicaloperator) == 'OR' && $conditionmet) {
                return true;
            }
        }

        return $conditionmet;
    }

    /**
     * checks a condition on a field behind one or more links, stored as parent:Module::link:Module:link::field:name; true when one of the related beans matches
     * @param object $condition
     * @param SpiceBean $bean
     * @return bool
     * @throws Exception when a date condition cannot compute its date
     */
    private function checkLinkedBeansForFilterMatchCondition(object $condition, SpiceBean $bean): bool
    {
        $beans = [$bean];
        $fieldName = '';

        foreach (explode('::', $condition->field) as $segment) {
            $parts = explode(':', $segment);
            if ($parts[0] == 'link') $beans = $this->followLink($beans, $parts[2]);
            if ($parts[0] == 'field') $fieldName = $parts[1];
        }

        if (empty($fieldName)) return false;

        $linkedCondition = clone $condition;
        $linkedCondition->field = $fieldName;

        foreach ($beans as $linkedBean) {
            if ($this->checkBeanForFilterMatchCondition($linkedCondition, $linkedBean)) return true;
        }

        return false;
    }

    /**
     * the beans related to the given beans through the link, each related bean once
     * @param SpiceBean[] $beans
     * @param string $linkName
     * @return SpiceBean[]
     */
    private function followLink(array $beans, string $linkName): array
    {
        $relatedBeans = [];

        foreach ($beans as $bean) {
            if (!$bean->load_relationship($linkName)) continue;

            # conditions of a workflow are also checked by the scheduler, so the link is read without the current user's ACL
            foreach ($bean->get_linked_beans_ignoreacl($linkName) as $relatedBean) {
                $relatedBeans[$relatedBean->id] = $relatedBean;
            }
        }

        return array_values($relatedBeans);
    }

    private function checkBeanForFilterMatchCondition($condition, $bean)
    {
        # a field behind one or more links is checked on the records the links lead to
        if (str_contains((string) $condition->field, '::')) {
            return $this->checkLinkedBeansForFilterMatchCondition($condition, $bean);
        }

        $currentUser = AuthenticationController::getInstance()->getCurrentUser();
        $timeZone = $currentUser?->getPreference('timezone');
        $date = new DateTime('now', !$timeZone ? null : new DateTimeZone($timeZone));

        switch ($condition->operator) {
            case 'empty':
                return empty($bean->{$condition->field});
            case 'emptyr':
                $relatedField = $bean->field_defs[$condition->field]['id_name'];
                return empty($bean->{$relatedField});
            case 'notempty':
                return !empty($bean->{$condition->field});
            case 'notemptyr':
                $relatedField = $bean->field_defs[$condition->field]['id_name'];
                return !empty($bean->{$relatedField});
            case 'equals':
                return $bean->{$condition->field} == $condition->filtervalue;
            case 'notequals':
                return $bean->{$condition->field} != $condition->filtervalue;
            case 'equalr':
                $relatedField = $bean->field_defs[$condition->field]['id_name'];
                $filtervalues = explode('::', $condition->filtervalue);
                return $bean->{$relatedField} == $filtervalues['0'];
            case 'notequalr':
                $relatedField = $bean->field_defs[$condition->field]['id_name'];
                $filtervalues = explode('::', $condition->filtervalue);
                return $bean->{$relatedField} != $filtervalues['0'];
            case 'equalrcu':
                $currentUser = AuthenticationController::getInstance()->getCurrentUser();
                $relatedField = $bean->field_defs[$condition->field]['id_name'];
                $filtervalues = explode('::', $condition->filtervalue);
                return $bean->{$relatedField} == $currentUser->id;
            case 'notequalrcu':
                $currentUser = AuthenticationController::getInstance()->getCurrentUser();
                $relatedField = $bean->field_defs[$condition->field]['id_name'];
                $filtervalues = explode('::', $condition->filtervalue);
                return $bean->{$relatedField} != $currentUser->id;
            case 'oneof':
                $valArray = is_array($condition->filtervalue) ? $condition->filtervalue : explode(',', $condition->filtervalue);
                $isMultiEnum = $bean->field_defs[$condition->field]['type'] == 'multienum';
                if ($isMultiEnum) {
                    foreach ($valArray as $val) if (strpos($bean->{$condition->field}, $val) !== false) return true;
                    return false;
                } else {
                    return array_search($bean->{$condition->field}, $valArray) !== false;
                }
            case 'notoneof':
                $valArray = is_array($condition->filtervalue) ? $condition->filtervalue : explode(',', $condition->filtervalue);
                $isMultiEnum = $bean->field_defs[$condition->field]['type'] == 'multienum';
                if ($isMultiEnum) {
                    foreach ($valArray as $val) if (strpos($bean->{$condition->field}, $val) === false) return true;
                    return false;
                } else {
                    return array_search($bean->{$condition->field}, $valArray) === false;
                }
            case 'true':
                return $bean->{$condition->field};
            case 'false':
                return !$bean->{$condition->field};
            case 'starts':
                return strpos($bean->{$condition->field}, $condition->filtervalue) === 0;
            case 'contains':
                return strpos($bean->{$condition->field}, $condition->filtervalue) !== false;
            case 'ncontains':
                return strpos($bean->{$condition->field}, $condition->filtervalue) === false;
            case 'greater':
                return $bean->{$condition->field} > $condition->filtervalue;
            case 'gequal':
                return $bean->{$condition->field} >= $condition->filtervalue;
            case 'less':
                return $bean->{$condition->field} < $condition->filtervalue;
            case 'lequal':
                return $bean->{$condition->field} <= $condition->filtervalue;
            case 'today':
                $today = date_format(new DateTime(), 'Y-m-d');
                return substr($bean->{$condition->field}, 0, 10) == $today;
            case 'past':
                $beanData = new DateTime($bean->{$condition->field});
                $now = new DateTime();
                return $beanData < $now;
            case 'future':
                $beanData = new DateTime($bean->{$condition->field});
                $now = new DateTime();
                return $beanData > $now;
            case 'thismonth':
                $month = date_format(new DateTime(), 'Y-m');
                return substr($bean->{$condition->field}, 0, 7) == $month;
            case 'nextmonth':
                $date = new DateTime();
                $date->add(new DateInterval('P1M'));
                $month = date_format($date, 'Y-m');
                return substr($bean->{$condition->field}, 0, 7) == $month;
            case 'thisyear':
                $year = date_format(new DateTime(), 'Y');
                return substr($bean->{$condition->field}, 0, 4) == $year;
            case 'nextyear':
                $date = new DateTime();
                $date->add(new DateInterval('P1Y'));
                $year = date_format($date, 'Y');
                return substr($bean->{$condition->field}, 0, 4) == $year;
            case 'inndays':
                $date->add(new DateInterval("P{$condition->filtervalue}D"));
                $from = date_create_from_format(TimeDate::DB_DATETIME_FORMAT, date_format($date, TimeDate::DB_DATE_FORMAT . ' 00:00:00'), new DateTimeZone($timeZone))->setTimezone(new DateTimeZone('UTC'))->format(TimeDate::DB_DATETIME_FORMAT);
                $to = date_create_from_format(TimeDate::DB_DATETIME_FORMAT, date_format($date, TimeDate::DB_DATE_FORMAT . ' 23:59:59'), new DateTimeZone($timeZone))->setTimezone(new DateTimeZone('UTC'))->format(TimeDate::DB_DATETIME_FORMAT);
                $beanFieldValue = (TimeDate::getInstance()->fromDbDate($bean->{$condition->field}))->format(TimeDate::DB_DATETIME_FORMAT);
                return $beanFieldValue >= $from && $beanFieldValue <= $to;
            case 'thisday':
                $date = new DateTime(null, new DateTimeZone('UTC'));
                $beanFieldValue = TimeDate::getInstance()->fromDbDate($bean->{$condition->field});
                return $beanFieldValue->format('d') == $date->format('d') && $beanFieldValue->format('m') == $date->format('m');
            case 'inlessthanndays':
                $beanFieldValue = TimeDate::getInstance()->fromDbDate($bean->{$condition->field});
                $date = new DateTime(null, new DateTimeZone('UTC'));
                $date->sub(new DateInterval("P{$condition->filtervalue}D"));
                return $beanFieldValue->format(TimeDate::DB_DATETIME_FORMAT) <= $date->format(TimeDate::DB_DATE_FORMAT) . ' 23:59:59';
            case 'inlastndays':
            case 'lastndays':
                $beanFieldValue = TimeDate::getInstance()->fromDbDate($bean->{$condition->field});
                $date->sub(new DateInterval("P{$condition->filtervalue}D"));
                $to = date_create_from_format(TimeDate::DB_DATETIME_FORMAT, date_format($date, TimeDate::DB_DATE_FORMAT . ' 23:59:59'), new DateTimeZone($timeZone))->setTimezone(new DateTimeZone('UTC'))->format(TimeDate::DB_DATETIME_FORMAT);
                return $beanFieldValue->format(TimeDate::DB_DATETIME_FORMAT) >= $to;
            case 'lastnmonths':
                $beanFieldValue = TimeDate::getInstance()->fromDbDate($bean->{$condition->field});
                $date->sub(new DateInterval("P{$condition->filtervalue}M"));
                $to = date_create_from_format(TimeDate::DB_DATETIME_FORMAT, date_format($date, TimeDate::DB_DATE_FORMAT . ' 23:59:59'), new DateTimeZone($timeZone))->setTimezone(new DateTimeZone('UTC'))->format(TimeDate::DB_DATETIME_FORMAT);
                return $beanFieldValue->format(TimeDate::DB_DATETIME_FORMAT) >= $to;
            case 'between':
                return $bean->{$condition->field} >= $condition->filtervalue && $bean->{$condition->field} <= $condition->filtervalueto;
            case 'betweend':
                $beanFieldValue = (TimeDate::getInstance()->fromDbDate($bean->{$condition->field}))->format(TimeDate::DB_DATETIME_FORMAT);
                $start =  date_create_from_format(TimeDate::DB_DATETIME_FORMAT, $condition->filtervalue . ' 00:00:00', new DateTimeZone($timeZone))->setTimezone(new DateTimeZone('UTC'))->format(TimeDate::DB_DATETIME_FORMAT);
                $end =  date_create_from_format(TimeDate::DB_DATETIME_FORMAT, $condition->filtervalueto . ' 23:59:59', new DateTimeZone($timeZone))->setTimezone(new DateTimeZone('UTC'))->format(TimeDate::DB_DATETIME_FORMAT);
                return $beanFieldValue >= $start && $beanFieldValue <= $end;
            case 'ndaysago':
                $beanFieldValue = (TimeDate::getInstance()->fromDbDate($bean->{$condition->field}))->format(TimeDate::DB_DATETIME_FORMAT);
                $date->sub(new DateInterval("P{$condition->filtervalue}D"));
                $from = date_create_from_format(TimeDate::DB_DATETIME_FORMAT, date_format($date, TimeDate::DB_DATE_FORMAT . ' 00:00:00'), new DateTimeZone($timeZone))->setTimezone(new DateTimeZone('UTC'))->format(TimeDate::DB_DATETIME_FORMAT);
                $to = date_create_from_format(TimeDate::DB_DATETIME_FORMAT, date_format($date, TimeDate::DB_DATE_FORMAT . ' 23:59:59'), new DateTimeZone($timeZone))->setTimezone(new DateTimeZone('UTC'))->format(TimeDate::DB_DATETIME_FORMAT);
                return $beanFieldValue >= $from && $beanFieldValue <= $to;
            case 'inlessthandays':
                $beanFieldValue = TimeDate::getInstance()->fromDbDate($bean->{$condition->field});
                $date = new DateTime(null, new DateTimeZone('UTC'));
                $date->sub(new DateInterval("P{$condition->filtervalue}D"));
                return $beanFieldValue->format(TimeDate::DB_DATETIME_FORMAT) <= $date->format(TimeDate::DB_DATE_FORMAT) . " 23:59:59";
            case 'inmorethanndays':
                $beanFieldValue = TimeDate::getInstance()->fromDbDate($bean->{$condition->field});
                $date = new DateTime(null, new DateTimeZone('UTC'));
                $date->add(new DateInterval("P{$condition->filtervalue}D"));
                return $beanFieldValue->format(TimeDate::DB_DATETIME_FORMAT) >= $date->format(TimeDate::DB_DATE_FORMAT) . " 23:59:59";
            case 'untilyesterday':
                $beanFieldValue = TimeDate::getInstance()->fromDbDate($bean->{$condition->field});
                $from = date_create_from_format(TimeDate::DB_DATETIME_FORMAT, date_format($date, TimeDate::DB_DATE_FORMAT . ' 00:00:00'), new DateTimeZone($timeZone))->setTimezone(new DateTimeZone('UTC'))->format(TimeDate::DB_DATETIME_FORMAT);
                return $beanFieldValue->format(TimeDate::DB_DATETIME_FORMAT) < $from;
            case 'fromtomorrow':
                $beanFieldValue = TimeDate::getInstance()->fromDbDate($bean->{$condition->field});
                $to = date_create_from_format(TimeDate::DB_DATETIME_FORMAT, date_format($date, TimeDate::DB_DATE_FORMAT . ' 23:59:59'), new DateTimeZone($timeZone))->setTimezone(new DateTimeZone('UTC'))->format(TimeDate::DB_DATETIME_FORMAT);
                return $beanFieldValue->format(TimeDate::DB_DATETIME_FORMAT) > $to;
            case 'nyearsago':
                $date->sub(new DateInterval("P{$condition->filtervalue}Y"));
                if ( $bean->field_defs[$condition->field]['type'] === 'date') {
                    return $bean->{$condition->field} === $date->format( TimeDate::DB_DATE_FORMAT );
                } else {
                    $from = date_create_from_format(TimeDate::DB_DATETIME_FORMAT, date_format($date, TimeDate::DB_DATE_FORMAT . ' 00:00:00'), new DateTimeZone($timeZone))->setTimezone(new DateTimeZone('UTC'))->format(TimeDate::DB_DATETIME_FORMAT);
                    $to = date_create_from_format(TimeDate::DB_DATETIME_FORMAT, date_format($date, TimeDate::DB_DATE_FORMAT . ' 23:59:59'), new DateTimeZone($timeZone))->setTimezone(new DateTimeZone('UTC'))->format(TimeDate::DB_DATETIME_FORMAT);
                    return ( $bean->{$condition->field} >= $from and $bean->{$condition->field} <= $to );
                }
            case 'changed':
                return ( !$bean->isNew() and $bean->{$condition->field} !== $bean->fetched_row[$condition->field] );
            default:
                return false;
        }
    }

    /**
     * generate module filter condition group
     * @param string $module
     * @param string $operator
     * @return SysModuleFilterGroup
     */
    public static function generateConditionGroup(string $module, string $operator = 'and'): SysModuleFilterGroup
    {
        return new SysModuleFilterGroup($module, $operator);
    }
}
