<?php
/***** SPICE-HEADER-SPACEHOLDER *****/
namespace SpiceCRM\modules\UOMUnits;

use SpiceCRM\includes\SpiceDictionary\database\DBManagerFactory;

class UOMLoader{
    public function loadUnitsOfMeasure(){
        $db = DBManagerFactory::getInstance();

        $retArray = [];
        $types = $db->fetchAll("SELECT id, iso, label, dimensions, main_unit, nominator, denominator  FROM uomunits WHERE deleted = 0");
        foreach ($types as $type) {
            $retArray[] = $type;
        }
        return $retArray;

    }
}
