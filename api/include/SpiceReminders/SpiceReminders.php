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

namespace SpiceCRM\includes\SpiceReminders;

use DateTime;
use SpiceCRM\includes\authentication\AuthenticationController;
use SpiceCRM\includes\ErrorHandlers\BadRequestException;
use SpiceCRM\includes\SpiceBeans\api\handlers\SpiceBeanHandler;
use SpiceCRM\includes\SpiceBeans\BeanFactory;
use SpiceCRM\includes\SpiceDictionary\database\DBManagerFactory;
use SpiceCRM\includes\TimeDate;

class SpiceReminders
{

    /**
     * set or move the current user's reminder for the given record
     * @param string $beanId
     * @param string $beanModule
     * @param string $reminderDate date as Y-m-d or Y-m-d H:i:s
     * @return bool
     * @throws BadRequestException when the reminder date cannot be parsed
     * @throws \Exception
     */
    public static function setReminderRaw($beanId, $beanModule, $reminderDate)
    {
        $current_user = AuthenticationController::getInstance()->getCurrentUser();
        $db = DBManagerFactory::getInstance();
        $parsedDate = DateTime::createFromFormat('!Y-m-d', (string) $reminderDate) ?: DateTime::createFromFormat('Y-m-d H:i:s', (string) $reminderDate);
        if (!$parsedDate) {
            throw new BadRequestException('Invalid reminder date');
        }
        $dbReminderDate = $db->quoted(strlen((string) $reminderDate) > 10 ? $parsedDate->format('Y-m-d H:i:s') : $parsedDate->format('Y-m-d'));
        $userId = $db->quoted($current_user->id);
        $beanModule = $db->quoted($beanModule);
        $beanId = $db->quoted($beanId);
        if (DBManagerFactory::getInstance()->dbType == 'mysql')
            $db->query("INSERT INTO spicereminders SET user_id = $userId, bean=$beanModule, bean_id = $beanId, reminder_date=$dbReminderDate ON DUPLICATE KEY UPDATE reminder_date=$dbReminderDate");
        else {
            $reminderRecordObj = $db->query("SELECT * FROM spicereminders WHERE user_id=$userId AND bean_id=$beanId");
            if ($reminderRecord = $db->fetchByAssoc($reminderRecordObj))
                $db->query("UPDATE spicereminders SET reminder_date=$dbReminderDate WHERE user_id=$userId AND bean_id=$beanId");
            else
                $db->query("INSERT INTO spicereminders (user_id, bean, bean_id, reminder_date) VALUES ($userId, $beanModule, $beanId, $dbReminderDate)");
        }
        return true;
    }

    /**
     * the display date of the current user's reminder for the given record, or an empty string
     * @param string $beanId
     * @return string
     * @throws \Exception
     */
    public static function getReminder($beanId)
    {
        $current_user = AuthenticationController::getInstance()->getCurrentUser();
        $db = DBManagerFactory::getInstance();
        $reminderObj = $db->query("SELECT * FROM spicereminders WHERE user_id={$db->quoted($current_user->id)} AND bean_id={$db->quoted($beanId)}");
        //if($db->getRowCount($reminderObj) > 0)
        if ($reminderRow = $db->fetchByAssoc($reminderObj)) {
            // $reminderRow = $db->fetchByAssoc($reminderObj);
            if (DBManagerFactory::getInstance()->dbType == 'mssql')
                $reminderRow['reminder_date'] = str_replace('.000', '', $reminderRow['reminder_date']);
            return  TimeDate::getInstance()->to_display_date($reminderRow['reminder_date'], false); //. SugarThemeRegistry::current()->getImage('close_inline');
        } else
            return '';
    }

    /**
     * remove the current user's reminder for the given record
     * @param string $beanId
     * @return void
     * @throws \Exception
     */
    public static function removeReminder($beanId)
    {
        $current_user = AuthenticationController::getInstance()->getCurrentUser();
        $db = DBManagerFactory::getInstance();
        $db->query("DELETE FROM spicereminders WHERE user_id={$db->quoted($current_user->id)} AND bean_id={$db->quoted($beanId)}");
    }

    public static function loadReminders()
    {
        return SpiceReminders::getRemindersRaw(50);
    }

    public static function getRemindersRaw($lastN = 10)
    {
        $current_user = AuthenticationController::getInstance()->getCurrentUser();
        $db = DBManagerFactory::getInstance();
        $favArray = [];

        $moduleHandler = new SpiceBeanHandler();

        if (!empty($lastN)) {
            $lastNObj = $db->limitQuery("SELECT * FROM spicereminders WHERE user_id='$current_user->id' ORDER BY reminder_date ASC", 0, $lastN);
        } else
            $lastNObj = $db->query("SELECT * FROM spicereminders WHERE user_id='$current_user->id' ORDER BY reminder_date ASC");


        while ($lastNRow = $db->fetchByAssoc($lastNObj)) {
            if (DBManagerFactory::getInstance()->dbType == 'mssql')
                $lastNRow['reminder_date'] = str_replace('.000', '', $lastNRow['reminder_date']);

            // try to load the bean
            $thisBean = BeanFactory::getBean($lastNRow['bean'], $lastNRow['bean_id']);

            // in case the bean cannot be loaded continue and also delete ther reminder
            if(!$thisBean){
                self::removeReminder($lastNRow['bean_id']);
                continue;
            }

            $summary = $thisBean ? $thisBean->get_summary_text() : '';
            $favArray[] = [
                'item_id' => $lastNRow['bean_id'],
                'module_name' => $lastNRow['bean'],
                'item_summary' => $summary,
                'item_summary_short' => mb_substr($summary, 0, 15),
                'reminder_date' => $lastNRow['reminder_date'],
                'data' => $moduleHandler->mapBean($thisBean, false)
            ];
            $thisBean = null;
            unset($thisBean);
        }
        return $favArray;
    }
}
