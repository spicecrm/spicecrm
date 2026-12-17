<?php
/***** SPICE-HEADER-SPACEHOLDER *****/

namespace SpiceCRM\includes\SpiceFTSManager;

use SpiceCRM\includes\SpiceBeans\BeanFactory;
use SpiceCRM\includes\SpiceBeans\SpiceBean;
use SpiceCRM\includes\SpiceDictionary\database\DBManagerFactory;
use SpiceCRM\modules\Users\User;

/**
 * indexes the users linked to a parent record (e.g. the employee) as _user object on the parent's document, and
 * the parent of a user as _parent_id on the user's document, so a search can be limited to records that have a
 * user or to users that have no parent
 */
class SpiceFTSUserHandler
{
    /**
     * the object on a parent's document holding its users
     */
    const USER_INDEX_OBJECT = '_user';

    /**
     * the field on a user's document holding the id of its parent
     */
    const PARENT_INDEX_FIELD = '_parent_id';

    /**
     * the mapping of an indexed user value: a keyword with a raw subfield, so module filters can query it
     */
    const KEYWORD_MAPPING = ['type' => 'keyword', 'index' => true, 'fields' => ['raw' => ['type' => 'keyword', 'index' => true]]];

    /**
     * the modules a user can have as parent, from the parent field of the users
     * @return string[]
     */
    public static function getParentModules(): array
    {
        $parentModules = BeanFactory::getBean('Users')->field_defs['parent_name']['parent_modules'] ?? [];
        return is_array($parentModules) ? $parentModules : [];
    }

    /**
     * the mapping properties the users add to the index of the module
     * @param string $module
     * @return array
     */
    public static function getMappingProperties(string $module): array
    {
        if ($module == 'Users') {
            return [self::PARENT_INDEX_FIELD => self::KEYWORD_MAPPING];
        }

        if (!in_array($module, self::getParentModules())) return [];

        return [
            self::USER_INDEX_OBJECT => [
                'type' => 'object',
                'properties' => [
                    'id' => self::KEYWORD_MAPPING,
                    'user_name' => self::KEYWORD_MAPPING,
                    'status' => self::KEYWORD_MAPPING
                ]
            ]
        ];
    }

    /**
     * the fields the users add to the indexed document of the bean: its users for a parent, its parent for a user
     * @param SpiceBean $bean
     * @return array
     */
    public static function getIndexFields(SpiceBean $bean): array
    {
        if ($bean->_module == 'Users') {
            return !empty($bean->parent_id) ? [self::PARENT_INDEX_FIELD => $bean->parent_id] : [];
        }

        if (!in_array($bean->_module, self::getParentModules())) return [];

        $users = self::getParentUsers($bean->_module, $bean->id);
        return count($users) > 0 ? [self::USER_INDEX_OBJECT => $users] : [];
    }

    /**
     * the users linked to the parent record, read without access control since every user has to be indexed
     * @param string $parentType
     * @param string $parentId
     * @return array{id: string, user_name: string, status: string}[]
     */
    private static function getParentUsers(string $parentType, string $parentId): array
    {
        $db = DBManagerFactory::getInstance();
        $result = $db->query("SELECT id, user_name, status FROM users WHERE parent_type = {$db->quoted($parentType)} AND parent_id = {$db->quoted($parentId)} AND deleted = 0");

        $users = [];
        while ($row = $db->fetchByAssoc($result)) {
            $users[] = ['id' => $row['id'], 'user_name' => $row['user_name'], 'status' => $row['status']];
        }

        return $users;
    }

    /**
     * reindexes the parents of a saved user whose parent, user name, status or deleted flag changed: the previous and the current parent
     * @param User $user
     * @param array $previousValues the values of the user before the save, its fetched row
     * @return void
     */
    public static function reindexParentsOfUser(User $user, array $previousValues): void
    {
        $indexedFields = ['parent_type', 'parent_id', 'user_name', 'status', 'deleted'];
        $hasChanged = false;
        foreach ($indexedFields as $field) {
            if (($previousValues[$field] ?? null) != $user->$field) $hasChanged = true;
        }
        if (!$hasChanged) return;

        $parents = [
            ($previousValues['parent_type'] ?? '') . '::' . ($previousValues['parent_id'] ?? '') => [$previousValues['parent_type'] ?? '', $previousValues['parent_id'] ?? ''],
            $user->parent_type . '::' . $user->parent_id => [$user->parent_type, $user->parent_id]
        ];

        foreach ($parents as [$parentType, $parentId]) {
            self::reindexParent((string) $parentType, (string) $parentId);
        }
    }

    /**
     * reindexes a parent record of users
     * @param string $parentType
     * @param string $parentId
     * @return void
     */
    private static function reindexParent(string $parentType, string $parentId): void
    {
        if (empty($parentType) || empty($parentId) || !in_array($parentType, self::getParentModules())) return;

        $parent = BeanFactory::getBean($parentType, $parentId);
        if ($parent) SpiceFTSHandler::getInstance()->indexBean($parent);
    }
}
