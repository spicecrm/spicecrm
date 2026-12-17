<?php
/***** SPICE-HEADER-SPACEHOLDER *****/

namespace SpiceCRM\modules\OrgCharts;

use SpiceCRM\includes\SpiceBeans\SpiceBean;
use SpiceCRM\modules\OrgUnits\OrgUnit;

/**
 * renders an org chart as self-contained html and css, the same tree the chart view shows: line units below their parent,
 * staff units dashed beside the line, siblings in their sequence and by name, user colors with an automatic text color,
 * and on every unit its remark, heads, headcount and FTE; linked org charts appear as a stacked card
 */
class OrgChartRenderer
{
    /**
     * the width of a unit in px
     */
    private const BOX_WIDTH = 150;

    /**
     * the horizontal space between two siblings in px
     */
    private const GAP = 12;

    /**
     * the background of a unit without a user color
     */
    private const DEFAULT_BACKGROUND = '#f3f3f3';

    /**
     * the length of the dashed line from the trunk to a staff unit in px
     */
    private const STAFF_INDENT = 24;

    /**
     * the units of the chart by id
     * @var OrgUnit[]
     */
    private array $units = [];

    /**
     * the org charts linked below units of the chart
     * @var SpiceBean[]
     */
    private array $linkedCharts = [];

    /**
     * renders the org chart, scaled down to the given width when it is wider
     * @param SpiceBean $orgChart
     * @param int|null $maxWidth the width in px the chart has to fit, null for its natural size
     * @return string
     * @throws \Exception when the units or their figures cannot be loaded
     */
    public function render(SpiceBean $orgChart, ?int $maxWidth = null): string
    {
        $this->load($orgChart);
        $root = $this->rootUnit();
        if (!$root) return '';

        $zoom = $maxWidth ? min(1, $maxWidth / max(1, $this->branchWidth($root->id))) : 1;
        return $this->styles() . '<div class="spice-oc" style="zoom: ' . round($zoom, 3) . '"><ul>' . $this->renderUnit($root) . '</ul></div>';
    }

    /**
     * the units of the org chart ordered as the tree reads, every unit followed by its staff units and then its sub units; each unit carries its depth in chart_level
     * @param SpiceBean $orgChart
     * @return OrgUnit[]
     * @throws \Exception when the units cannot be loaded
     */
    public function unitsInTreeOrder(SpiceBean $orgChart): array
    {
        $this->load($orgChart);
        $root = $this->rootUnit();
        return $root ? $this->collectUnits($root, 0) : [];
    }

    /**
     * the units below a unit in tree order, the unit first
     * @param OrgUnit $unit
     * @param int $level
     * @return OrgUnit[]
     */
    private function collectUnits(OrgUnit $unit, int $level): array
    {
        $unit->chart_level = $level;
        $units = [$unit];
        foreach (array_merge($this->staffUnits($unit->id), $this->lineUnits($unit->id)) as $child) {
            array_push($units, ...$this->collectUnits($child, $level + 1));
        }
        return $units;
    }

    /**
     * loads the units and linked org charts of the org chart
     * @param SpiceBean $orgChart
     * @return void
     * @throws \Exception when the units cannot be loaded
     */
    private function load(SpiceBean $orgChart): void
    {
        $this->units = [];
        foreach ($orgChart->get_linked_beans('orgunits', 'OrgUnit', [], 0, -99) as $unit) {
            $this->units[$unit->id] = $unit;
        }
        $this->linkedCharts = $orgChart->get_linked_beans('orgcharts', 'OrgChart', [], 0, -99);
    }

    /**
     * the unit at the top of the chart
     * @return OrgUnit|null
     */
    private function rootUnit(): ?OrgUnit
    {
        foreach ($this->units as $unit) {
            if (empty($unit->parent_id) || !isset($this->units[$unit->parent_id])) return $unit;
        }
        return null;
    }

    /**
     * the line units below a unit, arranged ones first in their sequence, the rest by name
     * @param string $unitId
     * @return OrgUnit[]
     */
    private function lineUnits(string $unitId): array
    {
        return $this->sortSiblings(array_filter($this->units, fn(OrgUnit $unit): bool => $unit->parent_id == $unitId && empty($unit->is_staff_unit)));
    }

    /**
     * the staff units of a unit, arranged ones first in their sequence, the rest by name
     * @param string $unitId
     * @return OrgUnit[]
     */
    private function staffUnits(string $unitId): array
    {
        return $this->sortSiblings(array_filter($this->units, fn(OrgUnit $unit): bool => $unit->parent_id == $unitId && !empty($unit->is_staff_unit)));
    }

    /**
     * the org charts linked below a unit, by name
     * @param string $unitId
     * @return SpiceBean[]
     */
    private function chartsBelow(string $unitId): array
    {
        $charts = array_filter($this->linkedCharts, fn(SpiceBean $chart): bool => $chart->orgunit_id == $unitId);
        usort($charts, fn(SpiceBean $a, SpiceBean $b): int => strcasecmp((string) $a->name, (string) $b->name));
        return $charts;
    }

    /**
     * sorts siblings by their sequence, those without one after them by name
     * @param OrgUnit[] $siblings
     * @return OrgUnit[]
     */
    private function sortSiblings(array $siblings): array
    {
        $sequence = fn(OrgUnit $unit): int => $unit->sequence === null || $unit->sequence === '' ? PHP_INT_MAX : (int) $unit->sequence;
        usort($siblings, fn(OrgUnit $a, OrgUnit $b): int => [$sequence($a), strtolower((string) $a->name)] <=> [$sequence($b), strtolower((string) $b->name)]);
        return array_values($siblings);
    }

    /**
     * the estimated width of the branch of a unit in px, to scale the chart to the page
     * @param string $unitId
     * @return int
     */
    private function branchWidth(string $unitId): int
    {
        $children = array_merge(
            array_map(fn(OrgUnit $unit): int => $this->branchWidth($unit->id), $this->lineUnits($unitId)),
            array_map(fn(): int => self::BOX_WIDTH + self::GAP, $this->chartsBelow($unitId))
        );
        $staffWidth = empty($this->staffUnits($unitId)) ? 0 : self::BOX_WIDTH + self::STAFF_INDENT;
        return max(self::BOX_WIDTH + self::GAP + 2 * $staffWidth, array_sum($children));
    }

    /**
     * one unit with its staff units and its branch, as a list item of the tree
     * @param OrgUnit $unit
     * @return string
     * @throws \Exception when the figures of the unit cannot be loaded
     */
    private function renderUnit(OrgUnit $unit): string
    {
        $children = array_map(fn(OrgUnit $child): string => $this->renderUnit($child), $this->lineUnits($unit->id));
        foreach ($this->chartsBelow($unit->id) as $chart) {
            $children[] = '<li>' . $this->renderBox(['name' => (string) $chart->name, 'class' => 'spice-oc-chart']) . '</li>';
        }

        $staff = $this->staffUnits($unit->id);
        # the staff units hang to the right of the trunk, the unit stays centered above its branch
        $html = (empty($staff) ? '<li>' : '<li style="min-width: ' . (3 * self::BOX_WIDTH + 2 * self::STAFF_INDENT) . 'px">') . $this->renderUnitBox($unit, false);
        if (!empty($staff)) {
            $html .= '<div class="spice-oc-staff' . (empty($children) ? '' : ' spice-oc-trunk') . '">';
            foreach ($staff as $staffUnit) $html .= '<div class="spice-oc-staffitem">' . $this->renderUnitBox($staffUnit, true) . '</div>';
            $html .= '</div>';
        }
        if (!empty($children)) $html .= '<ul>' . implode('', $children) . '</ul>';
        return $html . '</li>';
    }

    /**
     * the box of a unit with its remark, its first head (further heads counted) and its figures in its colors
     * @param OrgUnit $unit
     * @param bool $isStaff
     * @return string
     * @throws \Exception when the figures of the unit cannot be loaded
     */
    private function renderUnitBox(OrgUnit $unit, bool $isStaff): string
    {
        $figures = $unit->getFigures();
        $lines = [];
        if (!empty($figures['heads'])) {
            $moreHeads = count($figures['heads']) - 1;
            $lines[] = $figures['heads'][0]['summary_text'] . ($moreHeads > 0 ? " +{$moreHeads}" : '');
        }
        if ($figures['hc'] || $figures['fte']) {
            $lines[] = "HC {$figures['hc']} · FTE " . rtrim(rtrim(number_format($figures['fte'], 2, '.', ''), '0'), '.');
        }
        return $this->renderBox([
            'name' => (string) $unit->name,
            'lines' => $lines,
            'remark' => (string) $unit->remark,
            'remarkColor' => (string) $unit->color_rm,
            'class' => $isStaff ? 'spice-oc-isstaff' : '',
            'style' => $this->unitStyle($unit, $isStaff)
        ]);
    }

    /**
     * a box of the same height for every unit: the remark badge on top, the name in up to two lines, then one line each for the further lines
     * @param array{name: string, lines?: string[], remark?: string, remarkColor?: string, class?: string, style?: string} $box
     * @return string
     */
    private function renderBox(array $box): string
    {
        $style = $box['style'] ?? '';
        # the background is inline, the pdf handler makes every background in a stylesheet important, which would hide the user color
        $background = str_contains($style, 'background-color') ? '' : 'background-color: ' . self::DEFAULT_BACKGROUND . '; ';
        $html = '<div class="spice-oc-box ' . ($box['class'] ?? '') . '" style="' . $background . $style . '">';
        if (!empty($box['remark'])) {
            $remarkStyle = empty($box['remarkColor']) ? '' : ' style="' . htmlspecialchars('color: ' . $box['remarkColor'] . '; border-color: ' . $box['remarkColor']) . '"';
            $html .= '<div class="spice-oc-remark"' . $remarkStyle . '>' . htmlspecialchars($box['remark']) . '</div>';
        }
        $html .= '<div class="spice-oc-name">' . htmlspecialchars($box['name']) . '</div>';
        foreach ($box['lines'] ?? [] as $line) $html .= '<div class="spice-oc-line">' . htmlspecialchars($line) . '</div>';
        return $html . '</div>';
    }

    /**
     * the user colors of a unit as inline styles, the text color falls back to black or white by contrast when only a background is set
     * @param OrgUnit $unit
     * @param bool $isStaff
     * @return string
     */
    private function unitStyle(OrgUnit $unit, bool $isStaff): string
    {
        $style = [];
        if (!empty($unit->color_bg)) $style[] = 'background-color: ' . $unit->color_bg;
        $text = !empty($unit->color_tx) ? $unit->color_tx : (!empty($unit->color_bg) ? $this->contrastText($unit->color_bg) : null);
        if ($text) $style[] = 'color: ' . $text;
        if (!empty($unit->color_bd)) $style[] = 'border-color: ' . $unit->color_bd;
        if ($isStaff) $style[] = 'border-style: dashed';
        return htmlspecialchars(implode('; ', $style));
    }

    /**
     * black or white, whichever has the higher contrast on a hex background color, null when the color is no hex color
     * @param string $background
     * @return string|null
     */
    private function contrastText(string $background): ?string
    {
        $hex = ltrim(trim($background), '#');
        if (strlen($hex) == 3) $hex = $hex[0] . $hex[0] . $hex[1] . $hex[1] . $hex[2] . $hex[2];
        if (!preg_match('/^[0-9a-fA-F]{6}$/', $hex)) return null;

        $luminance = array_map(function (string $channel): float {
            $value = hexdec($channel) / 255;
            return $value <= 0.03928 ? $value / 12.92 : pow(($value + 0.055) / 1.055, 2.4);
        }, str_split($hex, 2));
        $relative = 0.2126 * $luminance[0] + 0.7152 * $luminance[1] + 0.0722 * $luminance[2];
        return ($relative + 0.05) / 0.05 >= 1.05 / ($relative + 0.05) ? '#000' : '#fff';
    }

    /**
     * the stylesheet of the chart: the connectors are borders of the list items, so the chart needs no script and prints as vectors
     * @return string
     */
    private function styles(): string
    {
        $box = self::BOX_WIDTH;
        $gap = self::GAP / 2;
        $indent = self::STAFF_INDENT;
        return "<style>
            .spice-oc { width: max-content; margin: 0 auto; font-family: Arial, Helvetica, sans-serif; font-size: 9px; color: #181818; -webkit-print-color-adjust: exact; print-color-adjust: exact; }
            .spice-oc ul { position: relative; display: flex; justify-content: center; margin: 0; padding: 16px 0 0 0; }
            .spice-oc > ul { padding-top: 0; }
            .spice-oc li { position: relative; list-style: none; display: flex; flex-direction: column; align-items: center; padding: 16px {$gap}px 0 {$gap}px; }
            .spice-oc > ul > li { padding-top: 0; }
            .spice-oc li::before, .spice-oc li::after { content: ''; position: absolute; top: 0; right: 50%; width: 50%; height: 16px; border-top: 1px solid #555; }
            .spice-oc li::after { right: auto; left: 50%; border-left: 1px solid #555; }
            .spice-oc li:only-child::before, .spice-oc li:only-child::after, .spice-oc > ul > li::before, .spice-oc > ul > li::after { border-top: none; }
            .spice-oc li:first-child::before, .spice-oc li:last-child::after { border-top: none; }
            .spice-oc li:last-child::before { border-right: 1px solid #555; }
            .spice-oc li:last-child:not(:only-child)::after { border-left: none; }
            .spice-oc > ul > li::after { border-left: none; }
            .spice-oc ul ul::before { content: ''; position: absolute; top: 0; left: 50%; height: 16px; border-left: 1px solid #555; }
            .spice-oc-box { position: relative; box-sizing: border-box; display: flex; flex-direction: column; justify-content: center; width: {$box}px; height: 66px; padding: 14px 6px 4px 6px; border: 1px solid #c9c9c9; border-radius: 4px; text-align: center; page-break-inside: avoid; }
            .spice-oc-name { font-weight: bold; display: -webkit-box; -webkit-line-clamp: 2; -webkit-box-orient: vertical; overflow: hidden; }
            .spice-oc-line { margin-top: 2px; overflow: hidden; white-space: nowrap; text-overflow: ellipsis; }
            .spice-oc-remark { position: absolute; top: 2px; left: 4px; max-width: 80%; overflow: hidden; white-space: nowrap; text-overflow: ellipsis; font-size: 7px; border: 1px solid currentColor; border-radius: 6px; padding: 0 4px; }
            .spice-oc-chart { box-shadow: 3px 3px 0 #f3f3f3, 3px 3px 0 1px #c9c9c9, 6px 6px 0 #f3f3f3, 6px 6px 0 1px #c9c9c9; }
            .spice-oc-staff { position: relative; align-self: stretch; display: flex; flex-direction: column; align-items: flex-start; padding: 8px 0 0 calc(50% + {$indent}px); }
            .spice-oc-trunk::after { content: ''; position: absolute; top: 0; bottom: 0; left: 50%; border-left: 1px solid #555; }
            .spice-oc-staffitem { position: relative; margin-bottom: 6px; }
            .spice-oc-staffitem::before { content: ''; position: absolute; top: 50%; left: -{$indent}px; width: {$indent}px; border-top: 1px dashed #555; }
            .spice-oc-staff:not(.spice-oc-trunk)::after { content: ''; position: absolute; top: 0; left: 50%; height: calc(100% - 28px); border-left: 1px solid #555; }
        </style>";
    }
}
