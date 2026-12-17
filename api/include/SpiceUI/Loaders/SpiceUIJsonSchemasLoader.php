<?php
/***** SPICE-HEADER-SPACEHOLDER *****/

namespace SpiceCRM\includes\SpiceUI\Loaders;

use SpiceCRM\includes\SpiceCache\SpiceCache;
use SpiceCRM\includes\SpiceDictionary\database\DBManagerFactory;

class SpiceUIJsonSchemasLoader
{

    /**
     * get all JSON schemas merged from sysjsonschemas (scope g) and syscustomjsonschemas (scope c)
     */
    public static function getSchemas(): array
    {
        $db = DBManagerFactory::getInstance();
        $schemas = [];

        $res = $db->query("SELECT sysjsonschemas.*, 'g' AS scope FROM sysjsonschemas");
        while ($row = $db->fetchByAssoc($res)) {
            $schemas[] = $row;
        }

        $res = $db->query("SELECT syscustomjsonschemas.*, 'c' AS scope FROM syscustomjsonschemas");
        while ($row = $db->fetchByAssoc($res)) {
            $schemas[] = $row;
        }

        return $schemas;
    }

}
