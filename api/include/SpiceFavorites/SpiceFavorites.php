<?php

namespace SpiceCRM\includes\SpiceFavorites;

use SpiceCRM\includes\authentication\AuthenticationController;
use SpiceCRM\includes\SpiceBeans\api\handlers\SpiceBeanHandler;
use SpiceCRM\includes\SpiceBeans\BeanFactory;
use SpiceCRM\includes\SpiceDictionary\database\DBManagerFactory;

class SpiceFavorites
{
    /**
     * whether the current user has the given record marked as favorite
     * @param string $beanModule
     * @param string $beanId
     * @return bool
     * @throws \Exception
     */
    public static function getFavorite($beanModule, $beanId)
    {
        $current_user = AuthenticationController::getInstance()->getCurrentUser();
        $db = DBManagerFactory::getInstance();

        if ($db->fetchByAssoc($db->query("SELECT beanid FROM spicefavorites WHERE bean={$db->quoted($beanModule)} AND beanid={$db->quoted($beanId)} AND user_id={$db->quoted($current_user->id)}")))
            return true;
        else
            return false;
    }

    /**
     * mark the given record as favorite of the current user
     * @param string $beanModule
     * @param string $beanId
     * @return void
     * @throws \Exception
     */
    public static function setFavorite($beanModule, $beanId)
    {
        $current_user = AuthenticationController::getInstance()->getCurrentUser();
        $db = DBManagerFactory::getInstance();
        if (!self::getFavorite($beanModule, $beanId))
            $db->query("INSERT INTO spicefavorites (bean, beanid, user_id, date_entered) VALUES({$db->quoted($beanModule)}, {$db->quoted($beanId)}, {$db->quoted($current_user->id)}, {$db->now()})");
    }

    /**
     * remove the given record from the current user's favorites
     * @param string $beanModule
     * @param string $beanId
     * @return void
     * @throws \Exception
     */
    public static function deleteFavorite($beanModule, $beanId)
    {
        $current_user = AuthenticationController::getInstance()->getCurrentUser();
        $db = DBManagerFactory::getInstance();
        $db->query("DELETE FROM spicefavorites WHERE bean={$db->quoted($beanModule)} AND beanid={$db->quoted($beanId)} AND user_id={$db->quoted($current_user->id)}");
    }

    /**
     * called from the loadtasks to load the favorites for the user initially
     *
     * @return array
     * @throws \Exception
     */
    public static function loadFavorites(): array
    {
        return SpiceFavorites::getFavoritesRaw('', 50);
    }

    /**
     * get all favorites for current user
     *
     * @param string $beanModule
     * @param int $lastN
     * @return array
     * @throws \Exception
     */
    public static function getFavoritesRaw($beanModule = '', $lastN = 10): array
    {
        $current_user = AuthenticationController::getInstance()->getCurrentUser();
        $db = DBManagerFactory::getInstance();

        $moduleHandler = new SpiceBeanHandler();

        $favorites = [];

        $moduleWhere = '';
        if ($beanModule != '')
            $moduleWhere = " AND bean={$db->quoted($beanModule)} ";

        if ($lastN !== 0) {
            $favoritesRes = $db->limitQuery("SELECT * FROM spicefavorites WHERE user_id='$current_user->id' $moduleWhere ORDER BY date_entered DESC", 0, $lastN);
        } else {
            $favoritesRes = $db->query("SELECT * FROM spicefavorites WHERE user_id='$current_user->id' $moduleWhere ORDER BY date_entered DESC");
        }

        while ($thisFav = $db->fetchByAssoc($favoritesRes)) {
            if ($seed = BeanFactory::getBean($thisFav['bean'], $thisFav['beanid'])) {
                $favorites[] = [
                    'item_id' => $seed->id,
                    'module_name' => $seed->_module,
                    'item_summary' => $seed->get_summary_text(),
                    'item_summary_short' => mb_substr($seed->get_summary_text(), 0, 15),
                    'data' => $moduleHandler->mapBeanToArray($thisFav['bean'], $seed)
                ];
            } else {
                self::deleteFavorite($thisFav['module'], $thisFav['beanid']);
            }
        }
        return $favorites;
    }

    /**
     * @deprecated
     * @param int $lastN
     * @return mixed|string|void
     */
//    public static function getFavorites($beanModule = '', $lastN = 10)
//    {
//        $favorites = self::getFavoritesRaw($beanModule);
//        if (count($favorites) > 0) {
//            $ss = new Sugar_Smarty();
//            $ss->assign('items', $favorites);
//            $ss->assign('title', 'Favorites');
//            return $ss->fetch('modules/SpiceThemeController/tpls/SpiceGenericMenuItems.tpl');
//        }
//
//        return '';
//    }
}
