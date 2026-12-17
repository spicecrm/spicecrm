<?php
/***** SPICE-HEADER-SPACEHOLDER *****/

namespace SpiceCRM\modules\KReports;

use SpiceCRM\includes\ErrorHandlers\DatabaseException;
use SpiceCRM\includes\SpiceDictionary\database\DBManagerFactory;

/**
 * the chart colors maintained in the CI Manager, the same ones the spice charts of the frontend render their values in
 */
class KReportChartColors
{
    /**
     * the colors used as long as none are maintained in the CI Manager, the same defaults the spice charts use
     */
    const DEFAULT_COLORS = [
        '#CA1B1F', '#FCB95B', '#95AEC5', '#7DC37D', '#0079BC', '#F88962', '#34BECD', '#6A4C93',
        '#A8C256', '#C9538F', '#2E8B7A', '#8C5E3C', '#5B5BA6', '#B39DDB', '#4F5D75'
    ];

    /**
     * the colors read in this request, the asset is only queried once
     * @var string[]|null
     */
    private static ?array $colors = null;

    /**
     * returns the chart colors of the CI Manager in the order of the number their name carries, the default colors when none are maintained
     * @return string[]
     * @throws DatabaseException
     */
    public static function getCIManagerColors(): array
    {
        if (self::$colors !== null) return self::$colors;

        $db = DBManagerFactory::getInstance();
        $asset = $db->fetchOne("SELECT assetvalue FROM sysuiassets WHERE assetkey = 'chartcolors'");
        $maintainedColors = json_decode(html_entity_decode($asset['assetvalue'] ?? ''), true);
        if (!is_array($maintainedColors)) return self::$colors = self::DEFAULT_COLORS;

        # the names are chart_color_1, chart_color_2 ... and are ordered by their number, not alphabetically
        uksort($maintainedColors, fn($one, $other) => self::colorNumber($one) <=> self::colorNumber($other));
        $colors = array_values(array_filter($maintainedColors));

        return self::$colors = $colors ?: self::DEFAULT_COLORS;
    }

    /**
     * the number a chart color carries in its name
     * @param string $name
     * @return int
     */
    private static function colorNumber(string $name): int
    {
        return preg_match('/(\d+)$/', $name, $match) ? (int)$match[1] : PHP_INT_MAX;
    }
}
