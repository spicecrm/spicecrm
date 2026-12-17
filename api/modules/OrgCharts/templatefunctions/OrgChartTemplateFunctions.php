<?php
/***** SPICE-HEADER-SPACEHOLDER *****/

namespace SpiceCRM\modules\OrgCharts\templatefunctions;

use SpiceCRM\includes\SpiceBeans\SpiceBean;
use SpiceCRM\includes\SpiceTemplateCompiler\Compiler;
use SpiceCRM\includes\TimeDate;
use SpiceCRM\modules\OrgCharts\OrgChartRenderer;

/**
 * template functions for output templates of org charts: the chart itself, its units in tree order, their positions and the employees holding them
 */
class OrgChartTemplateFunctions
{
    /**
     * the org chart of the template drawn as html, scaled down to the given width
     * @param Compiler $compiler
     * @param array<string, mixed> $beans the beans in scope, bean is the org chart
     * @param int|string|null $maxWidth the width in px the chart has to fit, e.g. the printable width of the page
     * @return string
     * @throws \Exception when the units or their figures cannot be loaded
     */
    public static function orgChartHtml(Compiler $compiler, array $beans, int|string|null $maxWidth = null): string
    {
        return (new OrgChartRenderer())->render($beans['bean'], $maxWidth ? (int) $maxWidth : null);
    }

    /**
     * the units of the org chart in tree order for a data-spicefor loop, each with its depth in chart_level and a matching indent in chart_indent
     * @param Compiler $compiler
     * @param array<string, mixed> $beans the beans in scope, bean is the org chart
     * @return SpiceBean[]
     * @throws \Exception when the units cannot be loaded
     */
    public static function orgChartUnits(Compiler $compiler, array $beans): array
    {
        $units = (new OrgChartRenderer())->unitsInTreeOrder($beans['bean']);
        foreach ($units as $unit) $unit->chart_indent = ($unit->chart_level * 16) . 'px';
        return $units;
    }

    /**
     * the positions of the unit in the loop variable unit, in their sequence and by name
     * @param Compiler $compiler
     * @param array<string, mixed> $beans the beans in scope, unit is the org unit of the surrounding loop
     * @return SpiceBean[]
     * @throws \Exception when the positions cannot be loaded
     */
    public static function orgChartUnitPositions(Compiler $compiler, array $beans): array
    {
        if (empty($beans['unit'])) return [];
        $positions = $beans['unit']->get_linked_beans('hcmjobpositions', 'HCMJobPosition', [], 0, -99);
        $sequence = fn(SpiceBean $position): int => $position->sequence === null || $position->sequence === '' ? PHP_INT_MAX : (int) $position->sequence;
        usort($positions, fn(SpiceBean $a, SpiceBean $b): int => [$sequence($a), strtolower((string) $a->name)] <=> [$sequence($b), strtolower((string) $b->name)]);
        return $positions;
    }

    /**
     * the employees holding the position in the loop variable position today, by name; an assignment without start or end is open on that side
     * @param Compiler $compiler
     * @param array<string, mixed> $beans the beans in scope, position is the position of the surrounding loop
     * @return SpiceBean[]
     * @throws \Exception when the employees cannot be loaded
     */
    public static function orgChartPositionHolders(Compiler $compiler, array $beans): array
    {
        if (empty($beans['position'])) return [];
        $today = TimeDate::getInstance()->nowDbDate();
        $holders = array_values(array_filter(
            $beans['position']->get_linked_beans('employees', 'Employee', [], 0, -99),
            fn(SpiceBean $employee): bool => (empty($employee->jobposition_date_start) || substr($employee->jobposition_date_start, 0, 10) <= $today)
                && (empty($employee->jobposition_date_end) || substr($employee->jobposition_date_end, 0, 10) >= $today)
        ));
        usort($holders, fn(SpiceBean $a, SpiceBean $b): int => strcasecmp((string) $a->last_name, (string) $b->last_name));
        return $holders;
    }
}
