<?php
/***** SPICE-SUGAR-HEADER-SPACEHOLDER *****/

namespace SpiceCRM\includes\SpiceDictionary;

use SpiceCRM\includes\Logger\LoggerManager;
use SpiceCRM\includes\SpiceBeans\BeanFactory;
use SpiceCRM\includes\SpiceBeans\SpiceBean;
use SpiceCRM\includes\SpiceDictionary\database\DBManagerFactory;
use SpiceCRM\includes\SpiceDictionary\relationships\RelationshipFactory;

/*********************************************************************************

 * Description:  Represents a relationship from a single bean's perspective.
 * Does not actively do work but is used by spicebean to manipulate relationships.
 * Work is deferred to the relationship classes.
 *
 * Portions created by SugarCRM are Copyright (C) SugarCRM, Inc.
 * All Rights Reserved.
 * Contributor(s): ______________________________________..
 ********************************************************************************/


/**
 * Represents a relationship from a single beans perspective.
 * @api
 */
class SpiceDictionaryLink
{

    protected $relationship; //relationship object this link is tied to.
    protected $focus;  //SpiceBean this link uses as the context for its calls.
    protected $def;  //Field def for this link
    protected $name;  //Field name for this link
    protected $beans;  //beans on the other side of the link
    protected $rows;   //any additional fields on the relationship
    protected $loaded; //true if this link has been loaded from the database
    protected $relationship_fields = [];
    //Used to store unsaved beans on this relationship that will be combined with the ones pulled from the DB if getBeans() is called.
    protected $tempBeans = [];

    public $ignoreACL = false;

    /**
     * @param  $linkName String name of a link field in the module's vardefs
     * @param  $bean SpiceBean focus bean for this link (one half of a relationship)
     * @throws \Exception
     */
    function __construct($linkName, $bean)
    {
        $this->focus = $bean;
        $this->def = $bean->field_defs[$linkName];
        $this->name = $linkName;

        # Instantiate the relationship for this link.
        $this->relationship = RelationshipFactory::getInstance()->getRelationship($this->def['relationship'], $this);
        $this->relationship_fields = $this->def['rel_fields'] ?? [];

        if (!$this->loadedSuccesfully()) {
            LoggerManager::getLogger()->debug("{$this->name} for {$this->def['relationship']} failed to load\n");
        }
    }

    public function __debugInfo()
    {
        return ['name' => $this->name, 'relationship' => $this->relationship];
    }

    /**
     * the name of the link field
     * @return string
     */
    public function getName(): string
    {
        return $this->name;
    }

    /**
     * Returns false if no relationship was found for this link
     * @return bool
     */
    public function loadedSuccesfully()
    {
        return !empty($this->relationship);
    }

    /**
     *  Forces the link to load the relationship rows.
     * Will be called internally when the $rows property is accessed or get() is called
     * @return void
     */
    public function load($params = [])
    {
        $data = $this->loadRelatedRecords($params);
        $this->rows = $data['rows'];
        $this->beans = null;
        $this->loaded = true;
    }

    /**
     *  Perform a query on this relationship.
     *
     * @param array $params An array that can contain the following parameters:<br/>
     * <ul><li><b>where:</b> An array with 3 key/value pairs.
     *  lhs_field: The name of the field to check search.
     *  operator: The operator to use in the search.
     *  rhs_value: The value to search for.<br/>
     *  Example:<pre>
     *  'where' => array(
     * 'lhs_field' => 'source',
     * 'operator' => '=',
     * 'rhs_value' => 'external'
     * )</pre>
     *  </li>
     * <li><b>limit:</b> The maximum number of rows</li>
     * <li><b>deleted:</b> If deleted is set to 1, only deleted records related to the current record will be returned.</li></ul>
     */
    public function loadRelatedRecords($params)
    {
        return $this->relationship->load($this, $params);
    }

    /**
     * @return array ids of records related through this link
     */
    public function get($role = false)
    {
        if (!$this->loaded) {
            // added sort option for link
            $params = [];
            if ($this->def['sort']) {
                $params['sort'] = $this->def['sort'];
            }

            $this->load($params);
        }

        return array_keys($this->rows);
    }

    /**
     * @return string the name of the module on the other side of this link
     */
    public function getRelatedModuleName()
    {
        if (!$this->relationship) return false;

        if ($this->getSide() == REL_LHS) {
            return $this->relationship->getRHSModule();
        } else {
            return $this->relationship->getLHSModule();
        }
    }

    /**
     * @return string the name of the link field used on the other side of the rel
     */
    public function getRelatedModuleLinkName()
    {
        if (!$this->relationship) return false;

        if ($this->getSide() == REL_LHS) {
            return $this->relationship->getRHSLink();
        } else {
            return $this->relationship->getLHSLink();
        }
    }

    /**
     *
     * @return string "many" if multiple records can be related through this link
     * or "one" if at most, one record can be related.
     */
    public function getType()
    {
        switch ($this->relationship->type) {
            case REL_MANY_MANY:
                return "many";
            case REL_ONE_ONE:
                return "one";
            case REL_ONE_MANY:
                return $this->getSide() == REL_LHS ? "many" : "one";
        }
        return "many";
    }

    /**
     * @return SpiceBean The parent Bean this link references
     */
    public function getFocus()
    {
        return $this->focus;
    }

    /**
     * @return list of fields that exist only on the relationship
     * @deprecated
     */
    public function getRelatedFields()
    {
        return $this->relationship_fields;
    }

    /**
     * @param $name
     * @return The value for the relationship field $name
     */
    public function getRelatedField($name)
    {
        if (!empty($this->relationship_fields) && !empty($this->relationship_fields[$name]))
            return $this->relationship_fields[$name];
        else
            return null; //For now return null. Later try the relationship object directly.
    }

    /**
     * @return \SpiceCRM\includes\SpiceDictionary\relationships\Relationship the relationship object this link references
     */
    public function getRelationshipObject()
    {
        return $this->relationship;
    }

    /**
     * returns the sql condition restricting the records of the focus module to those linked to a record through this link, null if the link storage cannot be resolved
     * @param string $tableName the table or alias of the focus module the condition addresses
     * @param string $linkedId the id of the record the records have to be linked to
     * @param array<string, string[]> $fieldFilter values per field of the join table a link has to carry, ignored without a join table
     * @return string|null
     */
    public function getLinkedRecordsCondition(string $tableName, string $linkedId, array $fieldFilter = []): ?string
    {
        $storage = $this->relationship?->getLinkStorage((string)$this->getSide());
        if (!$storage) return null;

        $db = DBManagerFactory::getInstance();
        $linkedId = $db->quote($linkedId);

        # the record holds the key of the linked record itself, no lookup in another table is needed
        if (!$storage['isJoinTable'] && $storage['beanKey'] == 'id' && empty($storage['roleColumn'])) {
            return "$tableName.{$storage['targetKey']} = '$linkedId'";
        }

        $conditions = $this->getLinkStorageConditions($storage, $fieldFilter);
        $conditions[] = "{$storage['table']}.{$storage['targetKey']} = '$linkedId'";

        return "$tableName.id IN (SELECT {$storage['table']}.{$storage['beanKey']} FROM {$storage['table']} WHERE " . implode(' AND ', $conditions) . ")";
    }

    /**
     * returns the ids of the records the focus bean is linked to through this link, restricted by the acl of the linked module unless ignoreACL is set
     * @param array<string, string[]> $fieldFilter values per field of the join table a link has to carry, ignored without a join table
     * @return string[]
     */
    public function getLinkedIds(array $fieldFilter = []): array
    {
        $storage = $this->relationship?->getLinkStorage((string)$this->getSide());
        if (!$storage || empty($this->focus->id)) return [];

        # the focus bean holds the key of the linked record itself, the relationship has no query for this side
        if (!$storage['isJoinTable'] && $storage['beanKey'] == 'id') {
            $linkedId = $this->focus->{$storage['targetKey']};
            return empty($linkedId) ? [] : [$linkedId];
        }

        $query = $this->relationship->getQuery($this, ['relationship_filter' => $fieldFilter]);
        if (empty($query)) return [];

        $db = DBManagerFactory::getInstance();

        $ids = [];
        $rows = $db->query($query);
        while ($row = $db->fetchByAssoc($rows)) {
            $ids[] = $row['id'];
        }

        return array_values(array_unique($ids));
    }

    /**
     * builds the conditions every lookup on the link storage carries: not deleted, the relationship role and the field filter of a join table
     * @param array $storage the link storage as returned by the relationship's getLinkStorage
     * @param array<string, string[]> $fieldFilter values per field of the join table a link has to carry
     * @return string[]
     */
    protected function getLinkStorageConditions(array $storage, array $fieldFilter): array
    {
        $db = DBManagerFactory::getInstance();
        $table = $storage['table'];

        $conditions = ["$table.deleted = 0"];

        if (!empty($storage['roleColumn'])) {
            $conditions[] = "$table.{$storage['roleColumn']} = '{$db->quote((string)$storage['roleValue'])}'";
        }

        if (!$storage['isJoinTable']) return $conditions;

        $filterWhere = $this->relationship->getRelationshipFilterWhere($table, $fieldFilter);
        if ($filterWhere !== '') {
            $conditions[] = substr($filterWhere, strlen(' AND '));
        }

        return $conditions;
    }

    /**
     * @return string "LHS" or "RHS" depending on the side of the relationship this link represents
     */
    public function getSide()
    {
        //first try the vardef
        if (!empty($this->def['side'])) {
            if ((strtolower($this->def['side']) == 'left' || $this->def['side'] == REL_LHS)
                //Some relationships make have left in the vardef erroneously if generated by module builder
                && (empty($this->relationship->def['join_key_lhs']) || $this->name != $this->relationship->def['join_key_lhs'])) {
                return REL_LHS;
            } else {
                return REL_RHS;
            }
        }

        //Next try the relationship
        if ($this->relationship->getLHSLink() == $this->name &&
            ($this->relationship->getLHSModule() == $this->focus->_module)
        ) {
            return REL_LHS;
        }

        if ($this->relationship->getRHSLink() == $this->name &&
            ($this->relationship->getRHSModule() == $this->focus->_module)
        ) {
            return REL_RHS;
        }

        //Next try using the id_name and relationship join keys
        else if (!empty($this->def['id_name'])) {
            if (isset($this->relationship->def['join_key_lhs']) && $this->def['id_name'] == $this->relationship->def['join_key_lhs'])
                return REL_RHS;
            else if (isset($this->relationship->def['join_key_rhs']) && $this->def['id_name'] == $this->relationship->def['join_key_rhs'])
                return REL_LHS;
        }

        LoggerManager::getLogger()->developer("Unable to get proper side for link {$this->name} in {$this->focus->_module}");
    }

    /**
     * @return bool true if this link represents a relationship where the parent could be one of multiple modules. (ex. Activities parent)
     */
    public function isParentRelationship()
    {
        return $this->relationship->isParentRelationship();
    }

    /**
     * @param $params array of parameters. Possible parameters include:
     * 'join_table_link_alias': alias the relationship join table in the query (for M2M relationships),
     * 'join_table_alias': alias for the final table to be joined against (usually a module main table)
     * @param bool $return_array if true the query is returned as a array broken up into
     * select, join, where, type, rel_key, and joined_tables
     * @return string/array join query for this link
     */
    function getJoin($params, $return_array = false)
    {
        return $this->relationship->getJoin($this, $params, $return_array);
    }

    /**
     * @param array $params optional parameters. Possible Values;
     * 'return_as_array': returns the query broken into
     * @return String/Array query to grab just ids for this relationship
     */
    function getQuery($params = [])
    {
        return $this->relationship->getQuery($this, $params);
    }

    /**
     * Use with caution as if you have a large list of beans in the relationship,
     * it can cause the app to timeout or run out of memory.
     *
     * @param array $params An array that can contain the following parameters:<br/>
     * <ul><li><b>where:</b> An array with 3 key/value pairs.
     *  lhs_field: The name of the field to check search.
     *  operator: The operator to use in the search.
     *  rhs_value: The value to search for.<br/>
     *  Example:<pre>
     *  'where' => array(
     * 'lhs_field' => 'source',
     * 'operator' => '=',
     * 'rhs_value' => 'external'
     * )</pre>
     *  </li>
     * <li><b>limit:</b> The maximum number of beans to load.</li>
     * <li><b>deleted:</b> If deleted is set to 1, only deleted records related to the current record will be returned.</li></ul>
     * @return array of SpiceBeans related through this link.
     */
    function getBeans($params = [])
    {
        //Some depricated code attempts to pass in the old format to getBeans with a large number of useless paramters.
        //reset the parameters if they are not in the new array format.
        if (!is_array($params))
            $params = [];

        // add a default sort if not set
        if ($this->def['sort'] && (!isset($params['sort']) || !is_array($params['sort']) || count($params['sort']) == 0)) {
            $params['sort'] = $this->def['sort'];
        }

        if (!$this->loaded && empty($params)) {
            $this->load($params);
        }

        if (count($this->relationship_fields) > 0) {
            $params['relationship_fields'] = $this->relationship_fields;
        }

        $rows = $this->rows;
        //If params is set, we are doing a query rather than a complete load of the relationship
        if (!empty($params)) {
            $data = $this->loadRelatedRecords($params);
            $rows = $data['rows'];
        }

        $result = [];
        if (!$this->beansAreLoaded() || !empty($params)) {
            if (!is_array($this->beans))
                $this->beans = [];

            $rel_module = $this->getRelatedModuleName();

            //First swap in the temp loaded beans, only if we are doing a complete load (no params)
            if (empty($params) || (count($params) == 1 && isset($params['relationship_fields']) )) {
                $result = $this->tempBeans;
                $this->tempBeans = [];
            }

            //now load from the rows
            foreach ($rows as $id => $vals) {
                if (empty($this->beans[$id])) {

                    //mod for deviating id in relationship
                    $idField = 'id';
                    if (in_array($this->relationship->def['relationship_type'], ['many-to-many', 'email-address', 'many-to-many-prospectlists'])) {
                        $idField = $this->relationship->def['rhs_module'] == $rel_module ? $this->relationship->def['rhs_key'] : $this->relationship->def['lhs_key'];
                    }

                    if (!empty($idField) && $idField != 'id') {
                        $tmpBean = BeanFactory::getBean($rel_module);
                        $tmpBean->retrieve_by_string_fields([$idField => $id]);
                    } else {

                        // retrieve linked Bean, if it is deleted
                        if($params && isset($params['deleted']) && $params['deleted'] == true) {
                            // set deleted to false in order to retrieve a deleted Bean in SpiceBean Class
                            $tmpBean = BeanFactory::getBean($rel_module, $id, ['forceRetrieve' => true], false);
                        } else {
                            // if deleted is not false, only not-deleted Bean will be retrieved per default
                            $tmpBean = BeanFactory::getBean($rel_module, $vals['id'], ['forceRetrieve' => true]);
                        }
                    }

                    if ($tmpBean !== false) {
                        $result[$id] = $tmpBean;
                    }

                } else {
                    $result[$id] = $this->beans[$id];
                }
                //20reasons .. add the relid
                if ($result[$id] instanceof SpiceBean && @$vals['relid'])
                    $result[$id]->relid = $vals['relid'];

                foreach ($this->relationship_fields as $field => $data) {
                    if (isset($data['map']) && $data['map'] && $result[$id]) { //check on $result[$id] in case no bean was found
                        $result[$id]->{$data['map']} = $vals[$field];
                    }
                }
            }

            //If we did a compelte load, cache the result in $this->beans
            if (empty($params))
                $this->beans = $result;
        } else {
            $result = $this->beans;
        }

        // CR1000382 process sort hook
        $this->processSortHook($result, $params);

        return $result;
    }


    /**
     * CR1000382
     * sort bean list after it has been retrieved
     * might be interesting to sort on a specific property field (sortfield)
     * This field will be a non-db field
     * @param $results Array the current list of retrieved beans
     * @param $params Array the one passed to getBeans()
     */
    function processSortHook(&$result, $params)
    {
        if (isset($params['sort']['sorthook']) && is_array($params['sort']['sorthook'])) {
            $hooksortfield = $params['sort']['sorthook']['sortfield'];
            $hooksortdirection = ($params['sort']['sorthook']['sortdirection'] ? strtolower($params['sort']['sorthook']['sortdirection']) : 'asc');
            if (isset($hooksortfield)) {
                usort($result, function ($a, $b) use ($hooksortfield, $hooksortdirection) {
                    if ($a->$hooksortfield == $b->$hooksortfield) {
                        return 0;
                    }
                    $cmp = $a->$hooksortfield <=> $b->$hooksortfield;
                    return $hooksortdirection === 'asc' ? $cmp : -$cmp;
                });
            }
        }
    }

    function getBeanCount($params = [])
    {
        //Some depricated code attempts to pass in the old format to getBeans with a large number of useless paramters.
        //reset the parameters if they are not in the new array format.
        if (!is_array($params))
            $params = array();

        if (!$this->loaded && empty($params)) {
            $this->load();
        }
        return $this->relationship->getCount($this, $params);
    }

    /**
     * @return bool true if this link has initialized its related beans.
     */
    public function beansAreLoaded()
    {
        if (!is_array($this->beans)) {
            return false;
        }

        if ($this->loaded && count($this->beans) > 0) {
            return true;
        }

        return is_array($this->rows) && count($this->beans) == count($this->rows);
    }

    /**
     * use this function to create link between 2 objects
     * 1:1 will be treated like 1 to many.
     *
     * the function also allows for setting of values for additional field in the table being
     * updated to save the relationship, in case of many-to-many relationships this would be the join table.
     *
     * @param array $rel_keys array of ids or SpiceBean objects. If you have the bean in memory, pass it in.
     * @param array $additional_values the values should be passed as key value pairs with column name as the key name and column value as key value.
     *
     * @return boolean|array          Return true if all relationships were added.  Return an array with the failed keys if any of them failed.
     */
    function add($rel_keys, $additional_values = [])
    {
        if (!is_array($rel_keys))
            $rel_keys = [$rel_keys];

        $failures = [];

        foreach ($rel_keys as $key) {
            //We must use beans for LogicHooks and other business logic to fire correctly
            if (!($key instanceof SpiceBean)) {
                $key = $this->getRelatedBean($key);
                if (!($key instanceof SpiceBean)) {
                    LoggerManager::getLogger()->error("Unable to load related bean by id");
                    return false;
                }
            }

            if (empty($key->id) || empty($this->focus->id))
                return false;

            if ($this->getSide() == REL_LHS) {
                $success = $this->relationship->add($this->focus, $key, $additional_values);
            } else {
                $success = $this->relationship->add($key, $this->focus, $additional_values);
            }

            if ($success == false) {
                $failures[] = $key->id;
            }
        }

        if (!empty($failures)) {
            return $failures;
        }

        return true;
    }


    /**
     * Marks the relationship delted for this given record pair.
     * @param $id id of the Parent/Focus SpiceBean
     * @param string $related_id id or SpiceBean to unrelate. Pass a SpiceBean if you have it.
     * @return boolean          true if delete was successful or false if it was not
     */
    function delete($id, $related_id = '', ?string $relId = null)
    {
        if (empty($this->focus->id))
            $this->focus = BeanFactory::getBean($this->focus->_module, $id);
        if (!empty($related_id)) {
            if (!($related_id instanceof SpiceBean)) {
                $related_id = $this->getRelatedBean($related_id);
            }
            if ($this->getSide() == REL_LHS) {
                return $this->relationship->remove($this->focus, $related_id, $relId);
            } else {
                return $this->relationship->remove($related_id, $this->focus, $relId);
            }
        } else {
            return $this->relationship->removeAll($this);
        }
    }

    /**
     * Returns a SpiceBean with the given ID from the related module.
     * @param bool $id id of related record to retrieve
     * @return SpiceBean
     */
    protected function getRelatedBean($id = false)
    {
        $params = ['encode' => true, 'deleted' => true];
        return BeanFactory::getBean($this->getRelatedModuleName(), $id, $params);
    }

    public function &__get($name)
    {
        switch ($name) {
            case "relationship_type":
                return $this->relationship->type;
            case "_relationship":
                return $this->relationship;
            case "beans":
                if (!is_array($this->beans))
                    $this->getBeans();
                return $this->beans;
            case "rows":
                if (!is_array($this->rows))
                    $this->load();
                return $this->rows;
        }
        return $this->$name;
    }

    public function __set($name, $val)
    {
        if ($name == "beans")
            $this->beans = $val;

    }

    /**
     * Add a bean object to the list of beans currently loaded to this relationship.
     * This for the most part should not need to be called except by the relatipnship implementation classes.
     * @param SpiceBean $bean
     * @return void
     */
    public function addBean($bean)
    {
        if (!is_array($this->beans)) {
            $this->tempBeans[$bean->id] = $bean;
        } else {
            $this->beans[$bean->id] = $bean;
        }

    }

    /**
     * set to loaded as override
     * use only if you really know what you are doing
     *
     * @return void
     */
    public function setLoaded(){
        $this->loaded = true;
    }

    /**
     * Remove a bean object from the list of beans currently loaded to this relationship.
     * This for the most part should not need to be called except by the relatipnship implementation classes.
     *
     * @param SpiceBean $bean
     * @return void
     */
    public function removeBean($bean)
    {
        if (!is_array($this->beans) && isset($this->tempBeans[$bean->id])) {
            unset($this->tempBeans[$bean->id]);
        } else {
            unset($this->beans[$bean->id]);
            unset($this->rows[$bean->id]);
        }
    }


    /**
     * Directly queries the databse for set of values. The relationship classes and not link should handle this.
     * @param $table_name string relationship table
     * @param $join_key_values array of key=>values to identify this relationship by
     * @return bool true if the given join key set exists in the relationship table
     * @deprecated
     */
    public function relationship_exists($table_name, $join_key_values)
    {

        //find the key values for the table.
        $dup_keys = $this->_get_alternate_key_fields($table_name);
        if (empty($dup_keys)) {
            LoggerManager::getLogger()->debug("No alternate key define, skipping duplicate check..");
            return false;
        }

        $delimiter = '';
        $this->_duplicate_where = ' WHERE ';
        foreach ($dup_keys as $field) {
            //look for key in  $join_key_values, if found add to filter criteria else abort duplicate checking.
            if (isset($join_key_values[$field])) {

                $this->_duplicate_where .= $delimiter . ' ' . $field . "='" . $join_key_values[$field] . "'";
                $delimiter = 'AND';
            } else {
                LoggerManager::getLogger()->error('Duplicate checking aborted, Please supply a value for this column ' . $field);
                return false;
            }
        }
        //add deleted check.
        $this->_duplicate_where .= $delimiter . ' deleted=0';

        $query = 'SELECT id FROM ' . $table_name . $this->_duplicate_where;

        LoggerManager::getLogger()->debug("relationship_exists query(" . $query . ')');

        $result = $this->_db->query($query, true);
        $row = $this->_db->fetchByAssoc($result);

        if ($row == null) {
            return false;
        } else {
            $this->_duplicate_key = $row['id'];
            return true;
        }
    }

    //Below are functions not used directly and exist for backwards compatibility with customizations, will be removed in a later version

    /* returns array of keys for duplicate checking, first check for an index of type alternate_key, if not found searches for
     * primary key.
     *
     */
    public function _get_alternate_key_fields($table_name)
    {
        $indices = Link::_get_link_table_definition($table_name, 'indices');
        if (!empty($indices)) {
            foreach ($indices as $index) {
                if (isset($index['type']) && $index['type'] == 'alternate_key') {
                    return $index['fields'];
                }
            }
        }
        //bug 32623, when the relationship is built in old version, there is no alternate_key. we have to use join_key_lhs and join_key_lhs.
        $relDef = $this->relationship->def;
        if (!empty($relDef['join_key_lhs']) && !empty($relDef['join_key_rhs']))
            return [$relDef['join_key_lhs'], $relDef['join_key_rhs']];
    }

}
