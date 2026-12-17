<?php
/***** SPICE-HEADER-SPACEHOLDER *****/
namespace SpiceCRM\includes\SpiceFTSManager;

use DateTime;
use SpiceCRM\includes\SpiceBeans\SpiceModules;

/**
 * Class SpiceFTSAggregates
 * @package SpiceCRM\includes\SpiceFTSManager
 *
 * handles the aggregates for teh FTS Queries to Elastic
 */
class SpiceFTSAggregates
{

    var $module;
    var $aggregateFields = [];
    var $aggregatesFilters = [];
    var $aggregatesMetrics = [];

    function __construct($module, $indexProperties, $aggregatesFilters, $indexSettings = [])
    {

        // set the module
        $this->module = $module;

        foreach ($indexProperties as $indexProperty) {
            if (!empty($indexProperty['aggregate'])) {

                // $this->aggregateFields[$indexProperty['fieldname']] = array(
                # a runtime field carries no .agg subfield, it is aggregated and filtered on itself
                $aggregateOnField = !empty($indexProperty['runtimefield']);

                $this->aggregateFields[str_replace('->', '-', $indexProperty['indexfieldname'])] = [
                    'indexfieldname' => $indexProperty['indexfieldname'],
                    'fieldname' => $indexProperty['fieldname'],
                    'fielddetails' => SpiceFTSUtils::getDetailsForField($indexProperty['path']),
                    'runtimefield' => $aggregateOnField,
                    'aggfield' => $aggregateOnField ? $indexProperty['indexfieldname'] : $indexProperty['indexfieldname'] . '.agg',
                    'field' => $indexProperty['indexfieldname'] . '.agg',
                    'name' => $indexProperty['name'],
                    'type' => $indexProperty['aggregate'],
                    'aggregateempty' => $indexProperty['aggregateempty'],
                    'aggregatesize' => $indexProperty['aggregatesize'],
                    'aggregatepriority' => $indexProperty['aggregatepriority'],
                    'metadata' => SpiceFTSUtils::getFieldIndexParams(null, $indexProperty['path'])
                ];

                // check on sort parameters for aggregates
                if(!empty($indexProperty['aggregatesortby']) && !empty($indexProperty['aggregatesort'])){
                    $this->aggregateFields[str_replace('->', '-', $indexProperty['indexfieldname'])]['aggregatesortby'] = $indexProperty['aggregatesortby'];
                    $this->aggregateFields[str_replace('->', '-', $indexProperty['indexfieldname'])]['aggregatesort'] = $indexProperty['aggregatesort'];
                }

                // check if we have aggParams
                if ($indexProperty['aggregateaddparams']) {
                    $addParamsSting = html_entity_decode(base64_decode($indexProperty['aggregateaddparams']));
                    $addParamsSting = str_replace('$field', $aggregateOnField ? $indexProperty['indexfieldname'] : $indexProperty['indexfieldname'] . '.agg', $addParamsSting);
                    $this->aggregateFields[str_replace('->', '-', $indexProperty['indexfieldname'])]['aggParams'] = json_decode($addParamsSting, true);
                }
            }

            // add the functions
            if (($indexProperty['aggregatemetricsum'])) {
                $this->aggregatesMetrics[] = [
                    'function' => 'sum',
                    'field' => $indexProperty['indexfieldname']
                ];
            }

            if ($indexProperty['aggregatemetricavg']) {
                $this->aggregatesMetrics[] = [
                    'function' => 'avg',
                    'field' => $indexProperty['indexfieldname']
                ];
            }
            if ($indexProperty['aggregatemetricmax']) {
                $this->aggregatesMetrics[] = [
                    'function' => 'max',
                    'field' => $indexProperty['indexfieldname']
                ];
            }
            if ($indexProperty['aggregatemetricmin']) {
                $this->aggregatesMetrics[] = [
                    'function' => 'min',
                    'field' => $indexProperty['indexfieldname']
                ];
            }
        }



        $this->aggregatesFilters = $aggregatesFilters;
    }

    function buildQueryFilterFromAggregates()
    {
        $postFilter = [];
        foreach ($this->aggregatesFilters as $aggregatesFilter => $aggregatesFilterValues) {
            $postFilter['bool']['must'][] = SpiceFTSFilters::buildFiltersFromAggregate($this->aggregateFields[$aggregatesFilter]['indexfieldname'] ?: $aggregatesFilter, $aggregatesFilterValues, !empty($this->aggregateFields[$aggregatesFilter]['runtimefield']));
        }

        return count($postFilter) > 0 ? $postFilter : false;
    }

    /**
     * build the aggregate filter based on the ggregates
     *
     * @return array
     */
    function buildAggFilters(){
        $aggFilters = [];
        foreach ($this->aggregatesFilters as $aggregatesFilter => $aggregatesFilterValues) {
                $aggFilters['bool']['must'][] = SpiceFTSFilters::buildFiltersFromAggregate($this->aggregateFields[$aggregatesFilter]['indexfieldname'] ?? $aggregatesFilter, $aggregatesFilterValues, !empty($this->aggregateFields[$aggregatesFilter]['runtimefield']));
        }
        return $aggFilters;
    }

    function buildAggregates()
    {

        $aggs = [];
        foreach ($this->aggregateFields as $aggregateField => $aggregateIndexFieldData) {
            // go over all aggregate filters passed in and see if one is applicable to be added
            $aggFilters = [];

            $aggregateName = str_replace('->', '-', $aggregateIndexFieldData['indexfieldname']);

            foreach ($this->aggregatesFilters as $aggregatesFilter => $aggregatesFilterValues) {
                if ($aggregatesFilter != $aggregateIndexFieldData['indexfieldname'] && $aggregatesFilter != $aggregateField) {
                    $aggFilters['bool']['must'][] = SpiceFTSFilters::buildFiltersFromAggregate($this->aggregateFields[$aggregatesFilter]['indexfieldname'] ?? $aggregatesFilter, $aggregatesFilterValues, !empty($this->aggregateFields[$aggregatesFilter]['runtimefield']));
                }
            }

            // if we have a filter for the aggregation pass it in
            switch ($aggregateIndexFieldData['type']) {
                case 'datem':
                    $aggParams = ['date_histogram' => [
                        'field' => $aggregateIndexFieldData['aggfield'],
                        "calendar_interval" => "month",
                        "format" => 'MM/yyyy'
                    ]];
                    break;
                case 'datew':
                    $aggParams = ['date_histogram' => [
                        'field' => $aggregateIndexFieldData['aggfield'],
                        "calendar_interval" => "week",
                        "format" => 'w/yyyy'
                    ]];
                    break;
                case 'dateq':
                    $aggParams = ['date_histogram' => [
                        'field' => $aggregateIndexFieldData['aggfield'],
                        "calendar_interval" => "quarter",
                        "format" => 'MM/yyyy'
                    ]];
                    break;
                case 'datey':
                    $aggParams = ['date_histogram' => [
                        'field' => $aggregateIndexFieldData['aggfield'],
                        "calendar_interval" => "year",
                        "format" => 'yyyy'
                    ]];
                    break;
                case 'term':
                    $aggParams = ['terms' => [
                        'size' => !empty($aggregateIndexFieldData['aggregatesize']) ? (int) $aggregateIndexFieldData['aggregatesize'] : 10,
                        'field' => $aggregateIndexFieldData['aggfield']
                    ]];

                    // check if we shoudl aggregate empty values
                    if($aggregateIndexFieldData['aggregateempty']){
                        $aggParams['terms']['missing'] = '#not#set#';
                    }

                    if(!empty($aggregateIndexFieldData['aggregatesortby']) && !empty($aggregateIndexFieldData['aggregatesort'])){
                        $aggParams['terms']['order'] = [$aggregateIndexFieldData['aggregatesortby'] => $aggregateIndexFieldData['aggregatesort']];
                    }
                    break;
                case 'range':
                    if (isset($aggregateIndexFieldData['aggParams']))
                        $aggParams = $aggregateIndexFieldData['aggParams'];
                    break;
                default:
                    $aggParams = ['terms' => [
                        'field' => $aggregateIndexFieldData['aggfield']
                    ]];
                    break;
            }


            if (count($aggFilters) > 0) {
                $aggs[$aggregateName] = [
                    'filter' => $aggFilters,
                    'aggs' => [
                        $aggregateName => $aggParams
                    ]
                ];
            } else {
                $aggs[$aggregateName] = $aggParams;
            }
        }

        // add aggregate functions to all aggregates
        if(count($this->aggregatesMetrics) > 0){
            $addAggs = [];
            foreach ($this->aggregatesMetrics as $aggregatesMetric){
                $addAggs['metric_'.$aggregatesMetric['function'].'_'.$aggregatesMetric['field']] = [
                    $aggregatesMetric['function'] => [
                        'field' => $aggregatesMetric['field']
                    ]
                ];
            }

            foreach ($aggs as &$agg){
                if(isset($agg['aggs'])){
                    foreach ($agg['aggs'] as $aggName => $aggData){
                        $agg['aggs'][$aggName]['aggs'] = $addAggs;
                    }
                } else {
                    $agg['aggs'] = $addAggs;
                }

            }
        }


        # the tag counts follow the other selected aggregates, each filtered on its own field
        $aggFilters = [];
        $taggingActive = SpiceModules::getInstance()->taggingActive($this->module);
        foreach ($this->aggregatesFilters as $aggregatesFilter => $aggregatesFilterValues) {
            if ($taggingActive && $aggregatesFilter != 'tags') {
                $aggFilters['bool']['must'][] = SpiceFTSFilters::buildFiltersFromAggregate($this->aggregateFields[$aggregatesFilter]['indexfieldname'] ?? $aggregatesFilter, $aggregatesFilterValues, !empty($this->aggregateFields[$aggregatesFilter]['runtimefield']));
            }
        }

        // add tags
        if(SpiceModules::getInstance()->taggingActive($this->module)) {
            $tagAggregator = [
                'terms' => [
                    'field' => 'tags.agg',
                    'size' => 25
                ]
            ];
            if (count($aggFilters) > 0) {
                $aggs['tags'] = [
                    'filter' => $aggFilters,
                    'aggs' => [
                        'tags' => $tagAggregator
                    ]
                ];
            } else {
                $aggs['tags'] = $tagAggregator;
            }
        }


        // add the field info so we can later on enrich thje reponse
        /*
        $aggregates[$aggregateName] = array(
            'field' => $aggregateIndexFieldData['aggfield'],
            'name' => $aggregateIndexFieldData['name']
        );
        */

        return count($aggs) > 0 ? $aggs : false;

    }

    function processAggregations(&$aggregations)
    {
        // $appListStrings = return_app_list_strings_language($GLOBALS['current_language']);

        foreach ($aggregations as $aggField => $aggData) {

            $aggregations[$aggField]['aggregateindex'] = $aggField;
            $aggregations[$aggField]['aggregatepriority'] = $this->aggregateFields[$aggField]['aggregatepriority'];
            $aggregations[$aggField]['fieldname'] = $this->aggregateFields[$aggField]['fieldname'];
            $aggregations[$aggField]['fielddetails'] = $this->aggregateFields[$aggField]['fielddetails'];
            $aggregations[$aggField]['name'] = $this->aggregateFields[$aggField]['name'];
            $aggregations[$aggField]['type'] = $this->aggregateFields[$aggField]['type'];

//            $buckets = $aggregations[$aggField]['buckets'] ?: $aggregations[$aggField][$aggField]['buckets'];
            $buckets = !empty($aggregations[$aggField]['buckets']) ? $aggregations[$aggField]['buckets'] : (!empty($aggregations[$aggField][$aggField]['buckets']) ? $aggregations[$aggField][$aggField]['buckets'] : []);

            foreach ($buckets as $aggItemIndex => &$aggItemData) {


                if($aggItemData['doc_count'] == 0) {
                    unset($buckets[$aggItemIndex]);
                    //continue;
                }


                switch ($this->aggregateFields[$aggField]['type']) {
                    case 'datew':
                    case 'datem':
                    $aggItemData['displayName'] = $aggItemData['key_as_string'];
                        $keyArr = explode('/', $aggItemData['key_as_string']);
                        $fromDate = new DateTime($keyArr[1] . '-' . $keyArr[0] . '-01 00:00:00');
                        $aggItemData['from'] = $fromDate->format('Y-m-d') . ' 00:00:00';
                        $aggItemData['to'] = $fromDate->format('Y-m-t') . ' 23:59:59';
                    $aggItemData['aggdata'] = $this->getAggItemData($aggItemData);
                        break;
                    case 'datey':
                        $aggItemData['displayName'] = $aggItemData['key_as_string'];
                        $aggItemData['from'] = $aggItemData['key_as_string'] . '-01-01 00:00:00';
                        $aggItemData['to'] = $aggItemData['key_as_string'] . '-12-31 23:59:59';
                        $aggItemData['aggdata'] = $this->getAggItemData($aggItemData);
                        break;
                    case 'dateq':
                        $dateArray = explode('/', $aggItemData['key_as_string']);
                        $aggItemData['displayName'] = 'Q' . ceil($dateArray[0] / 3) . '/' . $dateArray[1];

                        switch (ceil($dateArray[0] / 3)) {
                            case 1:
                                $aggItemData['from'] = $dateArray[1] . '-01-01 00:00:00';
                                $aggItemData['to'] = $dateArray[1] . '-03-31 23:59:59';
                                break;
                            case 2:
                                $aggItemData['from'] = $dateArray[1] . '-04-01 00:00:00';
                                $aggItemData['to'] = $dateArray[1] . '-06-30 23:59:59';
                                break;
                            case 3:
                                $aggItemData['from'] = $dateArray[1] . '-07-01 00:00:00';
                                $aggItemData['to'] = $dateArray[1] . '-09-30 23:59:59';
                                break;
                            case 4:
                                $aggItemData['from'] = $dateArray[1] . '-10-01 00:00:00';
                                $aggItemData['to'] = $dateArray[1] . '-12-31 23:59:59';
                                break;
                        }
                        $aggItemData['aggdata'] = $this->getAggItemData($aggItemData);
                        break;
                    default:
                        $aggItemData['displayName'] = $aggItemData['key'];
                        $aggItemData['aggdata'] = $this->getAggItemData($aggItemData);
                        break;
                }

                // see if we need to check the box
                /*
                foreach ($this->aggregatesFilters[$aggField] as $aggregatesFilterValue) {
                    $filterData = json_decode(html_entity_decode(base64_decode($aggregatesFilterValue)), true);
                    if ($aggItemData['key'] == $filterData['key'])
                        $aggregations[$aggField]['buckets'][$aggItemIndex]['checked'] = true;
                }
                */
            }

            // nasty trick to get this array reshuffled - if not seuenced angular will not iterate over it
            // ToDo: find a nice way to handle this
            $aggregations[$aggField]['buckets'] = array_merge($buckets ?? [], []);
        }
        return $aggregations;
    }

    private function getAggItemData($aggItemData){
        $aggData = [];

        foreach($aggItemData as $key => $value){
            if($key !== 'doc_count'){
                $aggData[$key] = $value;
            }
        }
        return base64_encode(json_encode($aggData));
    }
}
