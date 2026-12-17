<?php
/***** SPICE-KREPORTER-HEADER-SPACEHOLDER *****/

namespace SpiceCRM\modules\KReports;

/*
 * separate class that handles formatting fd field bnased on the fieldrenderer and the record
 * renderes are returned from getXtyperenderer and are the sames as in the userinterface in Sencha
 */
use SpiceCRM\includes\authentication\AuthenticationController;
use SpiceCRM\includes\SpiceDictionary\database\DBManagerFactory;
use SpiceCRM\includes\TimeDate;
use SpiceCRM\includes\utils\SpiceUtils;

class KReportRenderer
{

    var $report = null;

    public function __construct($thisReport = null)
    {
        $this->report = $thisReport;
    }

    public static function kcurrencyRenderer($fieldData, $record)
    {
        self::checkFiedData($fieldData);

        if ($record[$fieldData['fieldid']] == '' || $record[$fieldData['fieldid']] == 0)
            return '';
        // 2014-02-25 .. set teh default system currency .. otherwise sugar might take the default users currency
        if (empty($record[$fieldData['fieldid'] . '_curid']))
            $record [$fieldData['fieldid'] . '_curid'] = '-99';
        return SpiceUtils::currencyFormatNumber($record[$fieldData['fieldid']], ['currency_id' => $record[$fieldData['fieldid'] . '_curid'], 'currency_symbol' => true]);
    }

    public static function kcurrencyintRenderer($fieldData, $record)
    {
        self::checkFiedData($fieldData);

        if ($record[$fieldData['fieldid']] == '' || $record[$fieldData['fieldid']] == 0)
            return '';
        // 2014-02-25 .. set teh default system currency .. otherwise sugar might take the default users currency
        if (empty($record [$fieldData['fieldid'] . '_curid']))
            $record [$fieldData['fieldid'] . '_curid'] = '-99';
        return SpiceUtils::currencyFormatNumber($record[$fieldData['fieldid']], ['round' => 0, 'decimals'=> 0, 'currency_id' => $record [$fieldData['fieldid'] . '_curid'], 'currency_symbol' => true]);
    }

    public function kenumRenderer($fieldData, $record)
    {
        self::checkFiedData($fieldData);
        global $app_list_strings;
        //2013-03-15 check if we have a group concat then translate the individual values
        if (in_array($this->report->fieldNameMap[$fieldData['fieldid']]['sqlFunction'], ['GROUP_CONCAT', 'GROUP_CONASC', 'GROUP_CONDSC'])) {
            $valArray = explode(',', $record[$fieldData['fieldid']]);
            $fieldValue = '';
            foreach ($valArray as $thisValue) {
                if ($fieldValue != '')
                    $fieldValue .= ', ';
                if (trim($thisValue) != '' && isset($this->report->kQueryArray->queryArray [(isset($record ['unionid']) ? $record ['unionid'] : 'root')] ['kQuery']->fieldNameMap [$fieldData['fieldid']]['fields_name_map_entry'] ['options'])) {
                    if (is_array($this->report->fieldNameMap[$fieldData['fieldid']]['fields_name_map_entry']['function']) && isset($this->report->fieldNameMap[$fieldData['fieldid']]['fields_name_map_entry']['function']['include'])) {
                        $fielName = $this->report->fieldNameMap[$fieldData['fieldid']]['fields_name_map_entry']['function']['include'];
                        require_once($fielName);
                        $functionName = $this->report->fieldNameMap[$fieldData['fieldid']]['fields_name_map_entry']['function']['name'];
                        $fieldValue = $functionName(null, $this->report->fieldNameMap [$fieldData['fieldid']]['fieldname'], $record[$thisValue]);
                    } else
                        $fieldValue .= $app_list_strings [$this->report->kQueryArray->queryArray [(isset($record ['unionid']) ? $record ['unionid'] : 'root')]['kQuery']->fieldNameMap[$fieldData['fieldid']]['fields_name_map_entry']['options']][trim($thisValue)];
                }
            }
        } else {
            if (is_array($this->report->fieldNameMap[$fieldData['fieldid']]['fields_name_map_entry']['function']) && isset($this->report->fieldNameMap[$fieldData['fieldid']]['fields_name_map_entry']['function']['include'])) {
                $fielName = $this->report->fieldNameMap [$fieldData['fieldid']]['fields_name_map_entry'] ['function']['include'];
                require_once($fielName);
                $functionName = $this->report->fieldNameMap [$fieldData['fieldid']]['fields_name_map_entry'] ['function']['name'];
                $fieldValue = $functionName(null, $this->report->fieldNameMap[$fieldData['fieldid']]['fieldname'], $record[$fieldData['fieldid']]);
            } else
                $fieldValue = $app_list_strings [$this->report->kQueryArray->queryArray[(isset($record ['unionid']) ? $record ['unionid'] : 'root')] ['kQuery']->fieldNameMap[$fieldData['fieldid']]['fields_name_map_entry']['options']][$record[$fieldData['fieldid']]];
        }

        // if value is empty we return the original value
        if (empty($fieldValue))
            $fieldValue = $record [$fieldData['fieldid']];

        return $fieldValue;
    }

    public function kradioenumRenderer($fieldData, $record)
    {
        self::checkFiedData($fieldData);
        return $this->kenumRenderer($fieldData, $record);
    }

    public function kmultienumRenderer($fieldData, $record)
    {
        self::checkFiedData($fieldData);
        global $app_list_strings;
        if ($this->report->fieldNameMap[$fieldData['fieldid']]['sqlFunction'] == '') {
            $fieldArray = preg_split('/\^,\^/', $record [$fieldData['fieldid']]);
            //bugfix 2010-09-22 if only one value is selected
            if (is_array($fieldArray) && count($fieldArray) > 1) {
                $fieldValue = '';
                foreach ($fieldArray as $thisFieldValue) {
                    if ($fieldValue != '')
                        $fieldValue .= ', ';
                    $fieldValue .= $app_list_strings [$this->report->kQueryArray->queryArray [(isset($fieldArray['unionid']) ? $fieldArray ['unionid'] : 'root')] ['kQuery']->fieldNameMap[$fieldData['fieldid']]['fields_name_map_entry']['options']] [trim($thisFieldValue, '^')];
                }
            } else {
                $fieldValue = $app_list_strings [$this->report->kQueryArray->queryArray [(isset($fieldArray['unionid']) ? $fieldArray ['unionid'] : 'root')] ['kQuery']->fieldNameMap[$fieldData['fieldid']]['fields_name_map_entry']['options']] [trim($record[$fieldData['fieldid']], '^')];
            }
        }
        return $fieldValue;
    }

    public static function kpercentageRenderer($fieldData, $record)
    {
        self::checkFiedData($fieldData);
        return round($record[$fieldData['fieldid']], 2) . '%';
    }

    public static function knumberRenderer($fieldData, $record)
    {
        self::checkFiedData($fieldData);
        return round($record[$fieldData['fieldid']], 2);
//        return SpiceUtils::formatNumber($record[$fieldid], \SpiceCRM\includes\authentication\AuthenticationController::getInstance()->getCurrentUser()->getPreference('currency_significant_digits'));
    }

    public static function kintRenderer($fieldData, $record)
    {
        self::checkFiedData($fieldData);
//        return round($record[$fieldid]);
        return SpiceUtils::formatNumber($record[$fieldData['fieldid']], 0, 0);
    }

    public static function kdateRenderer($fieldData, $record)
    {
        self::checkFiedData($fieldData);
        $timedate = TimeDate::getInstance();
        // 2013-10-03 no Date TZ Conversion Bug#504
        $db = DBManagerFactory::getInstance();
        return ($record[$fieldData['fieldid']] != '' ? $timedate->asUserDate($timedate->fromDbDate($db->fromConvert($record[$fieldData['fieldid']], 'date'))) : '');
    }

    public static function kdatetimeRenderer($fieldData, $record)
    {
        self::checkFiedData($fieldData);
        $db = DBManagerFactory::getInstance();
        return ($record[$fieldData['fieldid']] != '' ? $db->fromConvert($record[$fieldData['fieldid']], 'datetime') : '');
    }

    public static function kdatetutcRenderer($fieldData, $record)
    {
        self::checkFiedData($fieldData);
        return ($record[$fieldData['fieldid']] != '' ? $record[$fieldData['fieldid']] : '');
    }

    public function kboolRenderer($fieldData, $record)
    {
        self::checkFiedData($fieldData);
        if($this->report->tocsv)
            return $record[$fieldData['fieldid']];
        global $mod_strings;
        return ($record[$fieldData['fieldid']] == '1' ? ($mod_strings['LBL_BOOL_1'] ?: 1) : ($mod_strings['LBL_BOOL_0'] ?: 0));
    }

    public static function ktextRenderer($fieldData, $record)
    {
        self::checkFiedData($fieldData);
        return $record[$fieldData['fieldid']];
    }

    /*
     * assigns the translated value of a tree leave
     */
    public static function kCategoryTreeEntryRenderer($fieldData, $record)
    {
        self::checkFiedData($fieldData);
        // $fieldName = explode(':', $fieldData['fieldname']);
        $renderedValue = SpiceUtils::renderCategoryTreeSingleValue(
            ($record[$fieldData['fieldid']] ?? $fieldData['id']),
            ($record['sugarrecordmodule'] ?? $record['module']),
            $fieldData['fieldname'],
            AuthenticationController::getInstance()->getCurrentUser()->getPreference('language')
        );
        if($renderedValue){
            return $renderedValue;
        }
        return $record[$fieldData['fieldid']];
    }

    /**
     * In pivot presentation we pass a string
     * Catch here and buld a proper array
     * @param $fieldData
     * @return void
     */
    public static function checkFiedData(&$fieldData){
        if(is_string($fieldData)){
            $fieldData = ['fieldid' => $fieldData];
        }
    }
}
