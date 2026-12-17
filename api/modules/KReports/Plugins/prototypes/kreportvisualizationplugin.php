<?php
/* * *******************************************************************************
* This file is part of KReporter. KReporter is an enhancement developed
* by SpiceCRM Flexco. All rights are (c) 2016 by SpiceCRM Flexco.
*
* This Version of the KReporter is licensed software and may only be used in
* alignment with the License Agreement received with this Software.
* This Software is copyrighted and may not be further distributed without
* witten consent of SpiceCRM Flexco.
*
* You can contact us at info@kreporter.org
******************************************************************************* */






/*
 * prototype class for a visualization item 
 * all visualization items should be based on this class and then extend the methods herein. 
 * KReporter expects these functions to be available
 */

class kreportvisualizationplugin {
    /*
     * generic function to return any additonal heade rinfos or JS files that shouldbe included
     * if a vis objkect of this type is rendered. This is only processed once per this type of plugin
     * and should be used to pass back files that are generic for this type of plugin (e.g. google js 
     * libraries for the Goolge Chart
     */
    public function getHeader() {
        return '';
    }
    
    /*
     * generic function to return any additonal heade rinfos or JS files that shouldbe included
     * if a vis objkect of this type is rendered. This is only processed once per this type of plugin
     * and should be used to pass back files that are generic for this type of plugin (e.g. google js 
     * libraries for the Goolge Chart
     */
    public function getAddVizDiv($thisDivId) {
        return '';
    }
     /*
     * return data that your visulaization object can parse the visualizationmanager on the frontend will 
     * call the update function on your vis obejct and then pass along the data you pass along here. You can 
     * return whatever you want ... you are responsible to parse it afterwards. Data is passed between here 
     * and the Frontend base64 encoded so all kind of data can be transferred
     * 
     * Paramaters: 
     * $thisReport: the report object
     * $thisParams: the Vis Obnject params extracted from the vis manager
     * $snapshotid: the id of the snapshot that has been selected (required to be passed to the report if you 
     *              want to select this properly in your visualization
     * $addReportParams: Additional Report Params passed to the Query
     */
    public function getItemUpdate($thisReport, $thisParams, $snaphotid = 0, $addReportParams = []) {
        return '';
    }
    /*
     * return any data that will be put into the container rendered by the vis manager. This is processed
     * for each vis item and thus should contain the data for each item. also make sure that this declares
     * a proper instance since the plugin might be rendere two times (e.g. two charts)
     * 
     * Paramaters: 
     * $thisDivId: the id of the dic in the container this gets rendered into
     * $thisReport: the report object
     * $thisParams: the Vis Obnject params extracted from the vis manager
     * $addReportParams: Additional Report Params passed to the Query
     */
    public function getItem($thisDivId, $thisReport, $thisParams, $addReportParams = []) {
        return '';
    }

    /**
     * the item as rendered while its data is loading, without values; null when the plugin renders no placeholder
     * @param object $thisReport the report the item belongs to
     * @param array $thisParams the item as configured in the report designer
     * @return array|null
     */
    public function getItemSettings($thisReport, $thisParams): ?array {
        return null;
    }
    
    /*
     * public function that gets handed the data the item returned from the export function (if it has one)
     * the processes this to be ina  regular format (SVG, IMG) and return either false if no processing was possible or the 
     * plugin does not support expüorting or an aray with two items: 'data' with the data and 'type' with the type
     * 
     * Types are 'SVG', 'IMG'
     */
    public function parseExportData($exportData){
        return false;
    }

    /**
     * returns the color each value of the main dimension is given by its category tree node or by the value of the field's
     * domain validation, keyed by the dimension value as the chart data delivers it; empty when no value has a color of its own
     * @param object $report the report the chart belongs to
     * @param array $dimensions the dimensions of the chart, the first one is the main dimension
     * @param array $dimensionIds the values of the main dimension as the chart data delivers them
     * @return array<string, string|null>
     * @throws Exception
     */
    protected function getDimensionValueColors($report, array $dimensions, array $dimensionIds): array
    {
        $fieldId = $dimensions[0]['fieldid'] ?? null;
        $module = $fieldId ? $report->getFieldModuleById($fieldId) : null;
        $fieldName = $fieldId ? $report->getFieldNameById($fieldId) : null;
        if (empty($module) || empty($fieldName)) return [];

        $validationColors = $this->getValidationValueColors($module, $fieldName);

        $colors = [];
        foreach ($dimensionIds as $dimensionId) {
            $colors[$dimensionId] = \SpiceCRM\includes\utils\SpiceUtils::getCategoryTreeNodeColor($dimensionId, $module, $fieldName) ?: ($validationColors[$dimensionId] ?? null);
        }

        return array_filter($colors) ? $colors : [];
    }

    /**
     * returns the color of each series of a chart with a second dimension, whose values become the series; null for a chart with a single dimension
     * @param object $report the report the chart belongs to
     * @param array $dimensions the dimensions of the chart as configured
     * @param array $seriesIds the series as the chart data delivers them, the values of the second dimension
     * @return array<string, string|null>|null
     * @throws Exception
     */
    protected function getSecondDimensionColors($report, array $dimensions, array $seriesIds): ?array
    {
        if (count($dimensions) < 2) return null;

        return $this->getDimensionValueColors($report, [$dimensions[1]], $seriesIds);
    }

    /**
     * sorts the series of a chart with a second dimension, which arrive in the order the report meets their values, into
     * the natural order of these values with the empty value last
     * @param array<string|int, array> $dataSeries the series as the chart data delivers them, keyed by the value of the second dimension
     * @return array<string|int, array>
     */
    protected function sortSecondDimensionSeries(array $dataSeries): array
    {
        uksort($dataSeries, fn($one, $other) => ((string)$one === '') <=> ((string)$other === '') ?: strnatcasecmp((string)$one, (string)$other));

        return $dataSeries;
    }

    /**
     * returns the colors the domain validation of a field defines, keyed by value and by the label the report shows for it,
     * empty when the field has no domain validation or it defines no colors; this covers enums as well as e.g. a heat score
     * @param string $module
     * @param string $fieldName
     * @return array<string, string>
     * @throws Exception
     */
    protected function getValidationValueColors(string $module, string $fieldName): array
    {
        global $app_list_strings;

        $seed = \SpiceCRM\includes\SpiceBeans\BeanFactory::newBean($module);
        $fieldDef = $seed->field_defs[$fieldName] ?? [];
        if (empty($fieldDef['options'])) return [];

        $validation = \SpiceCRM\includes\SpiceDictionary\SpiceDictionaryDomainValidations::getInstance()->domainValidationsWithValues[$fieldDef['options']] ?? [];

        $colors = [];
        foreach ($validation['validationvalues'] ?? [] as $value => $validationValue) {
            if (empty($validationValue['color'])) continue;

            $colors[$value] = $validationValue['color'];

            # the report delivers an enum dimension already translated, so the value is also found under its label
            $label = $app_list_strings[$fieldDef['options']][$value] ?? null;
            if (!empty($label)) $colors[$label] = $validationValue['color'];
        }

        return $colors;
    }

    /**
     * gives the entries without a color the colors of the scheme, in order and before the ones already taken; a list without
     * any color is returned as it is so the chart keeps coloring it by the scheme
     * @param array<int|string, string|null> $colors
     * @param string[] $schemeColors
     * @return array<int|string, string|null>
     */
    protected function fillMissingColors(array $colors, array $schemeColors): array
    {
        $usedColors = array_map('strtolower', array_filter($colors));
        if (empty($usedColors) || empty($schemeColors)) return $colors;

        $freeColors = array_values(array_filter($schemeColors, fn($color) => !in_array(strtolower($color), $usedColors)));
        $fillColors = $freeColors ?: array_values($schemeColors);

        $fillIndex = 0;
        foreach ($colors as &$color) {
            if (empty($color)) $color = $fillColors[$fillIndex++ % count($fillColors)];
        }
        unset($color);

        return $colors;
    }
}

