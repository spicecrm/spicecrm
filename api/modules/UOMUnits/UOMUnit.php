<?php
/***** SPICE-HEADER-SPACEHOLDER *****/
namespace SpiceCRM\modules\UOMUnits;

use Exception;
use SpiceCRM\includes\SpiceBeans\BeanFactory;
use SpiceCRM\includes\SpiceBeans\SpiceBean;
use SpiceCRM\includes\SpiceDictionary\database\DBManagerFactory;
use SpiceCRM\includes\SpiceLanguages\SpiceLanguageManager;

class UOMUnit extends SpiceBean {

    public function get_summary_text(){
        return $this->label;
    }

    /**
     * loads the most common units of measure (based on UN/CEFACT Recommendation 20) into the uomunits table,
     * skipping every unit whose iso or unece code is already in use, so a unit maintained by hand stays untouched.
     *
     * @return array{created: int, skipped: int, total: int} summary with counts of created/skipped units
     * @throws Exception
     */
    public static function loadDefaultUnits(): array
    {
        $units = [
            // quantities
            ['label' => 'LBL_UOM_EA', 'name' => 'Each', 'iso' => 'EA', 'unece' => 'C62', 'dimensions' => 'QTY', 'main_unit' => 1, 'nominator' => 1, 'denominator' => 1],
            ['label' => 'LBL_UOM_PCE', 'name' => 'Piece', 'iso' => 'PCE', 'unece' => 'H87', 'dimensions' => 'QTY', 'main_unit' => 0, 'nominator' => 1, 'denominator' => 1],
            ['label' => 'LBL_UOM_BX', 'name' => 'Box', 'iso' => 'BX', 'unece' => 'BX', 'dimensions' => 'QTY', 'main_unit' => 0, 'nominator' => 1, 'denominator' => 1],
            ['label' => 'LBL_UOM_CT', 'name' => 'Carton', 'iso' => 'CT', 'unece' => 'CT', 'dimensions' => 'QTY', 'main_unit' => 0, 'nominator' => 1, 'denominator' => 1],

            // length
            ['label' => 'LBL_UOM_M', 'name' => 'Meter', 'iso' => 'M', 'unece' => 'MTR', 'dimensions' => 'LEN', 'main_unit' => 1, 'nominator' => 1, 'denominator' => 1],
            ['label' => 'LBL_UOM_CM', 'name' => 'Centimeter', 'iso' => 'CM', 'unece' => 'CMT', 'dimensions' => 'LEN', 'main_unit' => 0, 'nominator' => 1, 'denominator' => 100],
            ['label' => 'LBL_UOM_MM', 'name' => 'Millimeter', 'iso' => 'MM', 'unece' => 'MMT', 'dimensions' => 'LEN', 'main_unit' => 0, 'nominator' => 1, 'denominator' => 1000],
            ['label' => 'LBL_UOM_KM', 'name' => 'Kilometer', 'iso' => 'KM', 'unece' => 'KMT', 'dimensions' => 'LEN', 'main_unit' => 0, 'nominator' => 1000, 'denominator' => 1],
            ['label' => 'LBL_UOM_IN', 'name' => 'Inch', 'iso' => 'IN', 'unece' => 'INH', 'dimensions' => 'LEN', 'main_unit' => 0, 'nominator' => 0.0254, 'denominator' => 1],
            ['label' => 'LBL_UOM_FT', 'name' => 'Foot', 'iso' => 'FT', 'unece' => 'FOT', 'dimensions' => 'LEN', 'main_unit' => 0, 'nominator' => 0.3048, 'denominator' => 1],
            ['label' => 'LBL_UOM_YD', 'name' => 'Yard', 'iso' => 'YD', 'unece' => 'YRD', 'dimensions' => 'LEN', 'main_unit' => 0, 'nominator' => 0.9144, 'denominator' => 1],
            ['label' => 'LBL_UOM_MI', 'name' => 'Mile', 'iso' => 'MI', 'unece' => 'SMI', 'dimensions' => 'LEN', 'main_unit' => 0, 'nominator' => 1609.344, 'denominator' => 1],

            // mass
            ['label' => 'LBL_UOM_KG', 'name' => 'Kilogram', 'iso' => 'KG', 'unece' => 'KGM', 'dimensions' => 'MASS', 'main_unit' => 1, 'nominator' => 1, 'denominator' => 1],
            ['label' => 'LBL_UOM_G', 'name' => 'Gram', 'iso' => 'G', 'unece' => 'GRM', 'dimensions' => 'MASS', 'main_unit' => 0, 'nominator' => 1, 'denominator' => 1000],
            ['label' => 'LBL_UOM_MG', 'name' => 'Milligram', 'iso' => 'MG', 'unece' => 'MGM', 'dimensions' => 'MASS', 'main_unit' => 0, 'nominator' => 1, 'denominator' => 1000000],
            ['label' => 'LBL_UOM_T', 'name' => 'Tonne', 'iso' => 'T', 'unece' => 'TNE', 'dimensions' => 'MASS', 'main_unit' => 0, 'nominator' => 1000, 'denominator' => 1],
            ['label' => 'LBL_UOM_LB', 'name' => 'Pound', 'iso' => 'LB', 'unece' => 'LBR', 'dimensions' => 'MASS', 'main_unit' => 0, 'nominator' => 0.45359237, 'denominator' => 1],
            ['label' => 'LBL_UOM_OZ', 'name' => 'Ounce', 'iso' => 'OZ', 'unece' => 'ONZ', 'dimensions' => 'MASS', 'main_unit' => 0, 'nominator' => 0.028349523125, 'denominator' => 1],

            // volume
            ['label' => 'LBL_UOM_L', 'name' => 'Liter', 'iso' => 'L', 'unece' => 'LTR', 'dimensions' => 'VOL', 'main_unit' => 1, 'nominator' => 1, 'denominator' => 1],
            ['label' => 'LBL_UOM_ML', 'name' => 'Milliliter', 'iso' => 'ML', 'unece' => 'MLT', 'dimensions' => 'VOL', 'main_unit' => 0, 'nominator' => 1, 'denominator' => 1000],
            ['label' => 'LBL_UOM_CL', 'name' => 'Centiliter', 'iso' => 'CL', 'unece' => 'CLT', 'dimensions' => 'VOL', 'main_unit' => 0, 'nominator' => 1, 'denominator' => 100],
            ['label' => 'LBL_UOM_HL', 'name' => 'Hectoliter', 'iso' => 'HL', 'unece' => 'HLT', 'dimensions' => 'VOL', 'main_unit' => 0, 'nominator' => 100, 'denominator' => 1],
            ['label' => 'LBL_UOM_M3', 'name' => 'Cubic Meter', 'iso' => 'M3', 'unece' => 'MTQ', 'dimensions' => 'VOL', 'main_unit' => 0, 'nominator' => 1000, 'denominator' => 1],
            ['label' => 'LBL_UOM_FT3', 'name' => 'Cubic Foot', 'iso' => 'FT3', 'unece' => 'FTQ', 'dimensions' => 'VOL', 'main_unit' => 0, 'nominator' => 28.316846592, 'denominator' => 1],
            ['label' => 'LBL_UOM_GAL', 'name' => 'Gallon (US)', 'iso' => 'GAL', 'unece' => 'GLL', 'dimensions' => 'VOL', 'main_unit' => 0, 'nominator' => 3.785411784, 'denominator' => 1],

            // area
            ['label' => 'LBL_UOM_M2', 'name' => 'Square Meter', 'iso' => 'M2', 'unece' => 'MTK', 'dimensions' => 'AREA', 'main_unit' => 1, 'nominator' => 1, 'denominator' => 1],
            ['label' => 'LBL_UOM_CM2', 'name' => 'Square Centimeter', 'iso' => 'CM2', 'unece' => 'CMK', 'dimensions' => 'AREA', 'main_unit' => 0, 'nominator' => 1, 'denominator' => 10000],
            ['label' => 'LBL_UOM_KM2', 'name' => 'Square Kilometer', 'iso' => 'KM2', 'unece' => 'KMK', 'dimensions' => 'AREA', 'main_unit' => 0, 'nominator' => 1000000, 'denominator' => 1],
            ['label' => 'LBL_UOM_HA', 'name' => 'Hectare', 'iso' => 'HA', 'unece' => 'HAR', 'dimensions' => 'AREA', 'main_unit' => 0, 'nominator' => 10000, 'denominator' => 1],
            ['label' => 'LBL_UOM_FT2', 'name' => 'Square Foot', 'iso' => 'FT2', 'unece' => 'FTK', 'dimensions' => 'AREA', 'main_unit' => 0, 'nominator' => 0.09290304, 'denominator' => 1],

            // time
            ['label' => 'LBL_UOM_S', 'name' => 'Second', 'iso' => 'S', 'unece' => 'SEC', 'dimensions' => 'TIME', 'main_unit' => 1, 'nominator' => 1, 'denominator' => 1],
            ['label' => 'LBL_UOM_MIN', 'name' => 'Minute', 'iso' => 'MIN', 'unece' => 'MIN', 'dimensions' => 'TIME', 'main_unit' => 0, 'nominator' => 60, 'denominator' => 1],
            ['label' => 'LBL_UOM_H', 'name' => 'Hour', 'iso' => 'H', 'unece' => 'HUR', 'dimensions' => 'TIME', 'main_unit' => 0, 'nominator' => 3600, 'denominator' => 1],
            ['label' => 'LBL_UOM_DAY', 'name' => 'Day', 'iso' => 'DAY', 'unece' => 'DAY', 'dimensions' => 'TIME', 'main_unit' => 0, 'nominator' => 86400, 'denominator' => 1],
        ];

        $created = 0;
        $skipped = 0;

        $usedCodes = self::getUsedUnitCodes();

        foreach ($units as $unit) {
            # a unit that is already there keeps whatever it was maintained with, only missing ones are added
            if (in_array(strtoupper($unit['iso']), $usedCodes['iso'])
                || (!empty($unit['unece']) && in_array(strtoupper($unit['unece']), $usedCodes['unece']))) {
                $skipped++;
                continue;
            }

            /** @var UOMUnit $bean */
            $bean = BeanFactory::newBean('UOMUnits');

            $bean->label = $unit['label'];
            $bean->name = $unit['name'];
            $bean->iso = $unit['iso'];
            $bean->unece = $unit['unece'];
            $bean->dimensions = $unit['dimensions'];
            $bean->main_unit = $unit['main_unit'];
            $bean->nominator = $unit['nominator'];
            $bean->denominator = $unit['denominator'];
            $bean->save();

            # the codes of the new unit block any further unit carrying them
            $usedCodes['iso'][] = strtoupper($unit['iso']);
            if (!empty($unit['unece'])) $usedCodes['unece'][] = strtoupper($unit['unece']);

            $created++;
        }

        return ['created' => $created, 'skipped' => $skipped, 'total' => count($units)];
    }

    /**
     * the iso and the unece codes the existing units of measure occupy, upper cased because a unit
     * entered by hand can carry its code in any case
     *
     * @return array{iso: string[], unece: string[]}
     * @throws Exception
     */
    private static function getUsedUnitCodes(): array
    {
        $codes = ['iso' => [], 'unece' => []];

        # fetchAll answers an empty table with false, not with an empty array
        $rows = DBManagerFactory::getInstance()->fetchAll("SELECT iso, unece FROM uomunits WHERE deleted = 0") ?: [];

        foreach ($rows as $row) {
            if (!empty($row['iso'])) $codes['iso'][] = strtoupper($row['iso']);
            if (!empty($row['unece'])) $codes['unece'][] = strtoupper($row['unece']);
        }

        return $codes;
    }

    /**
     * returns the trabslation for the unit of measure
     * @param $uom_id
     * @param $language
     * @return mixed
     * @throws Exception
     */
    public static function getUOMtranslated($uom_id, $language = null){
        global $current_language;
        if(empty($language)) $language = $current_language;
        $uomRecord = DBManagerFactory::getInstance()->fetchOne("SELECT label FROM uomunits WHERE id = '{$uom_id}'");
        return SpiceLanguageManager::getInstance()->getLabel($uomRecord['label'], $language);
    }
}
