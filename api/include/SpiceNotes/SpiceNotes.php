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
namespace SpiceCRM\includes\SpiceNotes;

use SpiceCRM\includes\authentication\AuthenticationController;
use SpiceCRM\includes\ErrorHandlers\ForbiddenException;
use SpiceCRM\includes\ErrorHandlers\NotFoundException;
use SpiceCRM\includes\SpiceBeans\BeanFactory;
use SpiceCRM\includes\SpiceDictionary\database\DBManagerFactory;
use SpiceCRM\includes\TimeDate;
use SpiceCRM\includes\utils\SpiceUtils;

/**
 * Class SpiceNotes
 *
 * manages user notes attached to beans, a note can be answered by replies one level deep
 *
 * @package SpiceCRM\includes\SpiceNotes
 */
class SpiceNotes {

    /**
     * returns the latest top level notes of a bean the current user may see, each with its replies
     *
     * @param string $beanName
     * @param string $beanId
     * @param int $lastN
     * @return array[]
     */
    public static function getQuickNotesForBean(string $beanName, string $beanId, int $lastN = 10): array {
        $current_user = AuthenticationController::getInstance()->getCurrentUser();
        $db = DBManagerFactory::getInstance();
        $beanName = $db->quote($beanName);
        $beanId = $db->quote($beanId);

        $sql = "SELECT qn.*, u.user_name, u.first_name user_first_name, u.last_name user_last_name, u.user_image, u.parent_type user_parent_type, u.parent_id user_parent_id FROM spicenotes qn LEFT JOIN users u ON u.id = qn.user_id
                WHERE qn.bean_id = '$beanId' AND qn.bean_type = '$beanName' AND qn.deleted = 0
                  AND (qn.parent_id IS NULL OR qn.parent_id = '')
                  AND (qn.user_id = '{$current_user->id}' OR qn.trglobal = 1)
                ORDER BY qn.trdate DESC";

        $notes = [];
        $result = $db->limitQuery($sql, 0, $lastN);
        while ($row = $db->fetchByAssoc($result)) {
            $notes[$row['id']] = self::mapNote($row);
        }

        if (empty($notes)) return [];

        foreach (self::getReplies(array_keys($notes)) as $reply) {
            $notes[$reply['parent_id']]['replies'][] = $reply;
        }

        return array_values($notes);
    }

    /**
     * returns the replies of the given top level notes, oldest first
     *
     * @param string[] $parentIds
     * @return array[]
     */
    private static function getReplies(array $parentIds): array {
        $db = DBManagerFactory::getInstance();
        $idList = implode("','", array_map([$db, 'quote'], $parentIds));

        $result = $db->query("SELECT qn.*, u.user_name, u.first_name user_first_name, u.last_name user_last_name, u.user_image, u.parent_type user_parent_type, u.parent_id user_parent_id FROM spicenotes qn LEFT JOIN users u ON u.id = qn.user_id
                WHERE qn.parent_id IN ('$idList') AND qn.deleted = 0 ORDER BY qn.trdate ASC");

        $replies = [];
        while ($row = $db->fetchByAssoc($result)) {
            $replies[] = self::mapNote($row);
        }

        return $replies;
    }

    /**
     * maps a spicenotes row joined with its user to what the client receives
     *
     * @param array $row
     * @return array
     */
    private static function mapNote(array $row): array {
        $current_user = AuthenticationController::getInstance()->getCurrentUser();

        return [
            'id' => $row['id'],
            'parent_id' => !empty($row['parent_id']) ? $row['parent_id'] : null,
            'user_id' => $row['user_id'],
            'user_name' => self::getUserDisplayName($row),
            'user_image' => self::getUserImage($row),
            'own' => ($row['user_id'] == $current_user->id || $current_user->is_admin) ? '1' : '0',
            'date' => $row['trdate'],
            'text' => html_entity_decode($row['text'] ?? '', ENT_QUOTES),
            'global' => (bool) $row['trglobal'],
            'replies' => []
        ];
    }

    /**
     * the name shown for the author of a note: first and last name, the user name for a user without them
     *
     * @param array{user_name: ?string, user_first_name: ?string, user_last_name: ?string} $row
     * @return string
     */
    private static function getUserDisplayName(array $row): string {
        $fullName = trim(($row['user_first_name'] ?? '') . ' ' . ($row['user_last_name'] ?? ''));

        return $fullName ?: ($row['user_name'] ?? '');
    }

    /**
     * the image shown for the author of a note: the one of the record behind the user, e.g. their employee, else the user image
     *
     * @param array{user_id: string, user_image: ?string, user_parent_type: ?string, user_parent_id: ?string} $row
     * @return string|null
     */
    private static function getUserImage(array $row): ?string {
        static $images = [];

        if (array_key_exists($row['user_id'], $images)) return $images[$row['user_id']];

        $image = null;
        if (!empty($row['user_parent_type']) && !empty($row['user_parent_id'])) {
            # a cached bean comes without its image, the login loads the parent the same way
            $parent = BeanFactory::getBean($row['user_parent_type'], $row['user_parent_id'], ['forceRetrieve' => true, 'relationships' => false, 'encode' => false]);
            $image = $parent && !empty($parent->image) ? $parent->image : null;
        }

        return $images[$row['user_id']] = $image ?: ($row['user_image'] ?: null);
    }

    /**
     * returns the count
     *
     * @param $beanName
     * @param $beanId
     * @param int $lastN
     * @return mixed
     */
	public static function getQuickNotesCount($beanName, $beanId,$lastN = 10){
        $current_user = AuthenticationController::getInstance()->getCurrentUser();
        $db = DBManagerFactory::getInstance();
        $quicknotesRec = $db->fetchByAssoc($db->query("SELECT count(*) AS noteCount FROM spicenotes WHERE bean_id='{$beanId}' AND bean_type='{$beanName}'  AND (user_id = '".$current_user->id."' OR trglobal = '1') AND deleted = 0"));

        return $quicknotesRec['noteCount'];
	}

    /**
     * adds a new note, or a reply when a parent is given: a reply always hangs on the top level note of the thread and
     * takes over its visibility
     *
     * @param string $beanName
     * @param string $beanId
     * @param array{text: string, global: bool, parent_id?: string} $data
     * @return array[] the saved note, as a one element list
     * @throws NotFoundException
     */
    public static function saveQuickNote(string $beanName, string $beanId, array $data): array {
        $current_user = AuthenticationController::getInstance()->getCurrentUser();
        $db = DBManagerFactory::getInstance();

        $parent = !empty($data['parent_id']) ? self::getThreadParent($beanName, $beanId, $data['parent_id']) : null;
        $now = TimeDate::getInstance()->nowDb();

        $row = [
            'id' => SpiceUtils::createGuid(),
            'bean_type' => $beanName,
            'bean_id' => $beanId,
            'user_id' => $current_user->id,
            'parent_id' => $parent ? $parent['id'] : null,
            'trdate' => $now,
            'trglobal' => $parent ? (int) $parent['trglobal'] : ($data['global'] ? 1 : 0),
            'text' => $data['text'],
            'deleted' => 0
        ];
        $db->insertQuery('spicenotes', $row);

        return [self::mapNote(array_merge($row, [
            'user_name' => $current_user->user_name,
            'user_first_name' => $current_user->first_name,
            'user_last_name' => $current_user->last_name,
            'user_image' => $current_user->user_image,
            'user_parent_type' => $current_user->parent_type,
            'user_parent_id' => $current_user->parent_id
        ]))];
    }

    /**
     * returns the top level note of the thread the given note belongs to, which has to be a visible note of the bean
     *
     * @param string $beanName
     * @param string $beanId
     * @param string $noteId
     * @return array the spicenotes row of the top level note
     * @throws NotFoundException
     */
    private static function getThreadParent(string $beanName, string $beanId, string $noteId): array {
        $note = self::getVisibleNote($beanName, $beanId, $noteId);
        if (empty($note['parent_id'])) return $note;

        return self::getVisibleNote($beanName, $beanId, $note['parent_id']);
    }

    /**
     * returns a note of the bean the current user may see
     *
     * @param string $beanName
     * @param string $beanId
     * @param string $noteId
     * @return array the spicenotes row
     * @throws NotFoundException
     */
    private static function getVisibleNote(string $beanName, string $beanId, string $noteId): array {
        $current_user = AuthenticationController::getInstance()->getCurrentUser();
        $db = DBManagerFactory::getInstance();

        $note = $db->fetchOne("SELECT * FROM spicenotes WHERE id = '{$db->quote($noteId)}' AND bean_type = '{$db->quote($beanName)}'
                AND bean_id = '{$db->quote($beanId)}' AND deleted = 0");

        if (!$note || ($note['user_id'] != $current_user->id && !$note['trglobal'] && !$current_user->is_admin)) {
            throw new NotFoundException('note not found');
        }

        return $note;
    }

    /**
     * returns a note of the bean the current user may change, which is one they wrote unless they are an admin
     *
     * @param string $beanName
     * @param string $beanId
     * @param string $noteId
     * @return array the spicenotes row
     * @throws NotFoundException
     * @throws ForbiddenException
     */
    private static function getOwnNote(string $beanName, string $beanId, string $noteId): array {
        $current_user = AuthenticationController::getInstance()->getCurrentUser();
        $note = self::getVisibleNote($beanName, $beanId, $noteId);

        if ($note['user_id'] != $current_user->id && !$current_user->is_admin) {
            throw new ForbiddenException('not allowed to change this note');
        }

        return $note;
    }

    /**
     * updates the text of a note; the visibility is only taken from a top level note and passed on to its replies
     *
     * @param string $beanName
     * @param string $beanId
     * @param string $noteId
     * @param array{text: string, global: bool} $data
     * @return bool
     * @throws NotFoundException
     * @throws ForbiddenException
     */
    public static function editQuickNote(string $beanName, string $beanId, string $noteId, array $data): bool {
        $db = DBManagerFactory::getInstance();
        $note = self::getOwnNote($beanName, $beanId, $noteId);
        $text = $db->quote($data['text']);

        if (!empty($note['parent_id'])) {
            $db->query("UPDATE spicenotes SET text = '$text' WHERE id = '{$note['id']}'");
            return true;
        }

        $global = $data['global'] ? 1 : 0;
        $db->query("UPDATE spicenotes SET text = '$text', trglobal = $global WHERE id = '{$note['id']}'");
        $db->query("UPDATE spicenotes SET trglobal = $global WHERE parent_id = '{$note['id']}'");

        return true;
    }

    /**
     * deletes a note, a top level note together with its replies
     *
     * @param string $beanName
     * @param string $beanId
     * @param string $noteId
     * @return array{status: string}
     * @throws NotFoundException
     * @throws ForbiddenException
     */
    public static function deleteQuickNote(string $beanName, string $beanId, string $noteId): array {
        $db = DBManagerFactory::getInstance();
        $note = self::getOwnNote($beanName, $beanId, $noteId);

        $db->query("UPDATE spicenotes SET deleted = 1 WHERE id = '{$note['id']}' OR parent_id = '{$note['id']}'");

        return ['status' => 'success'];
    }

    /**
     * merges SpiceNotes with the Master Bean merged
     * @param string $mergeBeanType (_module)
     * @param string $masterBeanId (id of the Master Bean - bean to be kept)
     * @param string $delBeanId (id of the deleted Bean)
     * @return void
     * @throws Exception
     */
    public static function mergeSpiceNotes(string $mergeBeanType, string $masterBeanId, string $delBeanId): void {
        // get SpiceNote to be merged
        $db = DBManagerFactory::getInstance();

        $spiceNoteIds = $db->query("SELECT id FROM spicenotes WHERE bean_type = '$mergeBeanType' and bean_id = '$delBeanId'");
        while($spiceNoteId = $db->fetchByAssoc($spiceNoteIds) ) {
            if (isset($spiceNoteId['id'])) {
                $db = DBManagerFactory::getInstance();

                // overwrite bean_id with the ID of the merged Bean
                $sql = "UPDATE spicenotes SET bean_id='{$masterBeanId}' WHERE  id='{$spiceNoteId['id']}'";
                $db->query($sql);
            }
        }
    }

}
