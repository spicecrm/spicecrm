<?php
/***** SPICE-HEADER-SPACEHOLDER *****/
namespace SpiceCRM\includes\SpiceFTSManager;

class SpiceFTSFilters
{
    /**
     * turns the selected buckets of an aggregate back into a query filter, a record matches any of them unless an entry {"operator": "and"} asks for all of them
     * @param string $aggregatesFilter the indexed field the aggregate runs on
     * @param array $aggregateData the selected buckets, base64 encoded json each, plus optionally the operator entry
     * @param bool $aggregateOnField true for a field that carries no .agg subfield, a runtime field among them
     * @return array
     */
    static function buildFiltersFromAggregate($aggregatesFilter, $aggregateData, bool $aggregateOnField = false)
    {
        # a runtime field is aggregated and filtered on itself, everything else on its .agg subfield
        $termsField = $aggregateOnField ? $aggregatesFilter : $aggregatesFilter . '.agg';

        // set to boolean if a key '#not#set#' is returned
        $filterNotExists = false;

        $aggregateFilterKeys = [];

        $ranges = [];

        # true when the operator entry asks for records holding all selected keys instead of any of them
        $matchAll = false;

        foreach ($aggregateData as $aggregatesFilterValue) {
            $filterData = json_decode(html_entity_decode(base64_decode($aggregatesFilterValue)), true);

            if (($filterData['operator'] ?? null) == 'and') {
                $matchAll = true;
                continue;
            }

            if ($filterData['key'] == '#not#set#') {
                $filterNotExists = true;
                continue;
            }

            # a value carries either a range or a plain term key, never both
            if (isset($filterData['from']) || isset($filterData['to'])) {
                $agg = [];
                if($filterData['to']) $agg['lt'] = $filterData['to'];
                if($filterData['from']) $agg['gte'] = $filterData['from'];
                $ranges[] = [
                    $aggregatesFilter => $agg
                ];
            } else {
                $aggregateFilterKeys[] = $filterData['key'];
            }
        }

        // build the filter - term keys and ranges can both be present, so collect the clauses and combine them
        $clauses = [];
        if (count($aggregateFilterKeys) > 0 && $matchAll) {
            $clauses[] = ['bool' => ['must' => array_map(fn(string $key): array => ['term' => [$termsField => $key]], $aggregateFilterKeys)]];
        } else if (count($aggregateFilterKeys) > 0) {
            $clauses[] = [
                'terms' => [
                    $termsField => $aggregateFilterKeys
                ]
            ];
        }
        foreach ($ranges as $range) {
            $clauses[] = ['range' => $range];
        }

        if (count($clauses) > 1) {
            $filter = ['bool' => [
                'should' => $clauses,
                'minimum_should_match' => 1
            ]];
        } else if (count($clauses) == 1) {
            $filter = reset($clauses);
        } else {
            // nothing selectable was passed in - keep the empty terms clause so the filter still matches nothing
            $filter = [
                'terms' => [
                    $termsField => []
                ]
            ];
        }

        // if we shoudl add a filter not exists clause .. add that
        if ($filterNotExists) {
            if (count($filter) > 0) {
                $filter = ['bool' => [
                    'should' => [
                        $filter,
                        ['bool' => [
                            'must_not' => [
                                'exists' => ['field' => $aggregatesFilter . '.agg']
                            ]
                        ]]
                    ]
                ]];
            } else {
                $filter = ['bool' => [
                    'must_not' => [
                        'exists' => ['field' => $aggregatesFilter . '.agg']
                    ]
                ]];
            }
        }

        return $filter;
    }
}
