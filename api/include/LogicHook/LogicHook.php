<?php

/*********************************************************************************
* SugarCRM Community Edition is a customer relationship management program developed by
* SugarCRM, Inc. Copyright (C) 2004-2013 SugarCRM Inc.
*
* This program is free software; you can redistribute it and/or modify it under
* the terms of the GNU Affero General Public License version 3 as published by the
* Free Software Foundation with the addition of the following permission added
* to Section 15 as permitted in Section 7(a): FOR ANY PART OF THE COVERED WORK
* IN WHICH THE COPYRIGHT IS OWNED BY SUGARCRM, SUGARCRM DISCLAIMS THE WARRANTY
* OF NON INFRINGEMENT OF THIRD PARTY RIGHTS.
*
* This program is distributed in the hope that it will be useful, but WITHOUT
* ANY WARRANTY; without even the implied warranty of MERCHANTABILITY or FITNESS
* FOR A PARTICULAR PURPOSE.  See the GNU Affero General Public License for more
* details.
*
* You should have received a copy of the GNU Affero General Public License along with
* this program; if not, see http://www.gnu.org/licenses or write to the Free
* Software Foundation, Inc., 51 Franklin Street, Fifth Floor, Boston, MA
* 02110-1301 USA.
*
* You can contact SugarCRM, Inc. headquarters at 10050 North Wolfe Road,
* SW2-130, Cupertino, CA 95014, USA. or at email address contact@sugarcrm.com.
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
********************************************************************************/


/**
 * Predefined logic hooks
 * after_ui_frame
 * after_ui_footer
 * after_save
 * before_save
 * before_retrieve
 * after_retrieve
 * process_record
 * before_delete
 * after_delete
 * before_restore
 * after_restore
 * server_roundtrip
 * before_logout
 * after_logout
 * before_login
 * after_login
 * login_failed
 * after_session_start
 * after_entry_point
 *
 * @api
 */

namespace SpiceCRM\includes\LogicHook;

use SpiceCRM\extensions\includes\SpiceCRMExchange\Exceptions\EwsConnectionException;
use SpiceCRM\extensions\includes\SpiceCRMExchange\Exceptions\MissingEwsCredentialsException;
use SpiceCRM\includes\ErrorHandlers\Exception;
use SpiceCRM\includes\Logger\LoggerManager;
use SpiceCRM\includes\SpiceCache\SpiceCache;
use SpiceCRM\includes\SpiceDictionary\database\DBManagerFactory;
use SpiceCRM\includes\SugarObjects\SpiceConfig;
use Throwable;

class LogicHook
{
    /**
     * the instance for the singleton pattern
     *
     * @var null
     */
    private static $_instance = null;


    /**
     * the cache object name
     */
    protected static $cacheName = 'logichooks';


    /**
     * the hooks we have to process
     *
     * @var
     */
    protected $hooks;

    private $hookTables = ['syshooks', 'syscustomhooks'];

    private function __construct() {
        $this->initializeHooks();
    }

    private function __clone() {
    }
    /**
     * Returns an instance of the LogicHook singleton.
     *
     * @return LogicHook|null
     */
    public static function getInstance(): ?LogicHook {
        if (!is_object(self::$_instance)) {
            self::$_instance = new LogicHook();
        }
        return self::$_instance;
    }


    private function initializeHooks(){
        $this->hooks = SpiceCache::get(self::$cacheName);
        if(!$this->hooks){
            $this->hooks = $this->loadHooksFromDB();
            SpiceCache::set(self::$cacheName, $this->hooks);
        }
    }

    /**
     * loads every row of a hooks table (syshooks/syscustomhooks), with no module filter, and
     * stores the complete result set in the cache so getSpiceHooks() only has to hit the database
     * once per table rather than once per module lookup
     *
     * @param string $table
     * @return array all rows from $table, keyed by event+hook_class+hook_method hash
     */
    private function loadHooksFromDB(): array {
        $db = DBManagerFactory::getInstance();
        $rows = [];
        $moduleKeys = [];

        if (isset($db) && !SpiceConfig::getInstance()->installing) {
            foreach ($this->hookTables as $table) {
                $hooks = $db->fetchAll("SELECT event, hook_index, hook_class, hook_method, hook_active, module FROM {$table} WHERE hook_active = 1");
                foreach ($hooks as $row) {
                    if (!class_exists($row['hook_class'])) {
                        LoggerManager::getLogger()->fatal("Hook class {$row['hook_class']} does not exist.");
                    } elseif (!method_exists($row['hook_class'], $row['hook_method'])) {
                        LoggerManager::getLogger()->fatal("Hook method {$row['hook_method']} does not exist for class {$row['hook_class']}.");
                    } else {
                        $rows[$row['module']][$row['event']][] = $row;
                    }
                }
            }

            // sort each module/event bucket by hook_index, so hooks run in the configured order
            foreach (array_keys($moduleKeys) as $module) {
                foreach ($rows[$module] as $event => $eventRows) {
                    usort($rows[$module][$event], fn($a, $b) => $a['hook_index'] <=> $b['hook_index']);
                }
            }
        }

        return $rows;
    }


    /**
     * Provide a means for developers to create upgrade safe business logic hooks.
     * If the bean is null, then we assume this call was not made from a SpiceBean Object and
     * therefore we do not pass it to the method call.
     *
     * @param string $moduleDir
     * @param string $event
     * @param null $arguments
     * @throws Exception
     */
	public function call_custom_logic(string $moduleDir, $bean, string $event, $arguments = null): void {
        if (LoggerManager::getLogger()) {
            LoggerManager::getLogger()->debug('hook', "Hook called: $moduleDir::$event");
        }

        $allHooks = array_merge($this->hooks[$moduleDir][$event] ?: [], $this->hooks['*'][$event] ?: [] );

		if (!empty($allHooks)) {
		    $this->processHooks($allHooks, $bean, $event, $arguments);
		}
	}

    /**
     * This is called from call_custom_logic and actually performs the action as defined in the
     * logic hook. If the bean is null, then we assume this call was not made from a SpiceBean Object and
     * therefore we do not pass it to the method call.
     *
     * @param array $hookArray
     * @param string $event
     * @param array $arguments
     * @throws Exception
     */
	private function processHooks(array $hooks, $bean, $event, $arguments): void {
        foreach ($hooks as $hook) {
            $hookClass    = $hook['hook_class'];
            $hookMethod = $hook['hook_method'];

            if (LoggerManager::getLogger()) {
                LoggerManager::getLogger()->debug("Creating new instance of hook class {$hookClass} without parameters");
            }

            try {
                $class = new $hookClass();
                if (!is_null($bean)) {
                    $class->$hookMethod($bean, $event, $arguments);
                } else {
                    $class->$hookMethod($event, $arguments);
                }
            } catch (Throwable $e) {
                LoggerManager::getLogger()->error("Creating new instance of hook class {$hookClass} without parameters");
            }
        }
    }
}
