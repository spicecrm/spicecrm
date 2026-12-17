<?php
/***** SPICE-HEADER-SPACEHOLDER *****/

namespace SpiceCRM\includes\SpiceCharts;

use SpiceCRM\includes\authentication\AuthenticationController;
use SpiceCRM\includes\Localization\Localization;
use SpiceCRM\includes\SpiceCharts\handlers\SpiceChartsLocalHandler;
use SpiceCRM\includes\SpiceCharts\handlers\SpiceChartsServiceHandler;
use SpiceCRM\includes\SpiceCharts\interfaces\SpiceChartsRenderHandlerInterface;
use SpiceCRM\includes\SugarObjects\LanguageManager;
use SpiceCRM\includes\SugarObjects\SpiceConfig;
use SpiceCRM\includes\SysCurrencies\SysCurrencies;
use SpiceCRM\includes\utils\SpiceUtils;

/**
 * renders spice charts without a frontend, e.g. to put them into a pdf: locally with node or through the html-to-pdf
 * service, as spicecharts.handler configures it; the charts look the way the frontend draws them as both run the same
 * spice charts library (src/include/spicecharts)
 */
class SpiceCharts
{
    /**
     * renders a chart from its description and returns the image, the number format of the current user is added when the
     * description brings none
     * @param array $chart the chart (SpiceChartSpecI of src/include/spicecharts): renderer, chartType, width, height,
     *                     categories, series and the optional settings
     * @param string $format svg or png, a png needs the html-to-pdf service
     * @return string the svg markup or the png file content
     * @throws \Exception
     */
    public static function render(array $chart, string $format = 'svg'): string
    {
        if (empty($chart['numberFormat'])) {
            $currencyIds = array_filter(array_merge([$chart['currencyId'] ?? null], array_column($chart['series'] ?? [], 'currencyId')));
            $chart['numberFormat'] = self::getNumberFormat($currencyIds);
        }

        return self::getHandler($format)->render($chart, $format);
    }

    /**
     * renders a chart as svg markup ready to be put into html
     * @param array $chart the chart description
     * @return string
     * @throws \Exception
     */
    public static function renderSvg(array $chart): string
    {
        return self::render($chart, 'svg');
    }

    /**
     * renders a chart as png data url ready to be used as src of an img tag, needs the html-to-pdf service
     * @param array $chart the chart description
     * @return string
     * @throws \Exception
     */
    public static function renderPngDataUrl(array $chart): string
    {
        return 'data:image/png;base64,' . base64_encode(self::render($chart, 'png'));
    }

    /**
     * returns the handler rendering the charts: spicecharts.handler (local or service), by default the service when its
     * endpoint is known, otherwise node on the server; a png is always rendered by the service
     * @param string $format
     * @return SpiceChartsRenderHandlerInterface
     */
    public static function getHandler(string $format = 'svg'): SpiceChartsRenderHandlerInterface
    {
        $handler = SpiceConfig::getInstance()->get('spicecharts.handler') ?: (SpiceChartsServiceHandler::getEndpoint() ? 'service' : 'local');

        return $handler == 'local' && $format == 'svg' ? new SpiceChartsLocalHandler() : new SpiceChartsServiceHandler();
    }

    /**
     * returns the number format of the current user the way spice writes numbers: the separators, the default decimals,
     * the postfixes of shortened numbers and the symbols of the given currencies
     * @param string[] $currencyIds the currencies the chart writes values in, -99 being the system currency
     * @return array{decimalSeparator: string, groupSeparator: string, defaultPrecision: int, postfixes: array, currencySymbols: array}
     * @throws \Exception
     */
    public static function getNumberFormat(array $currencyIds = []): array
    {
        [$groupSeparator, $decimalSeparator] = SpiceUtils::getNumberSeperators();

        $currencySymbols = [];
        foreach (array_unique($currencyIds) as $currencyId) {
            $currency = $currencyId == '-99' ? SysCurrencies::getInstance()->getSystemCurrency() : SysCurrencies::getInstance()->getCurrencyByID($currencyId);
            $currencySymbols[$currencyId] = $currency ? ((object)$currency)->currency_symbol ?? '' : '';
        }

        $labels = LanguageManager::getSpecificLabels(self::getLanguage(), ['LBL_NUMBER_POSTFIX_K', 'LBL_NUMBER_POSTFIX_M', 'LBL_NUMBER_POSTFIX_B']);
        $postfix = fn(string $unit) => ($labels["LBL_NUMBER_POSTFIX_$unit"]['short'] ?? '') ?: ($labels["LBL_NUMBER_POSTFIX_$unit"]['default'] ?? $unit);

        return [
            'decimalSeparator' => $decimalSeparator,
            'groupSeparator' => $groupSeparator,
            'defaultPrecision' => (int)(new Localization())->getPrecision(),
            'postfixes' => ['K' => $postfix('K'), 'M' => $postfix('M'), 'B' => $postfix('B')],
            'currencySymbols' => $currencySymbols
        ];
    }

    /**
     * returns the language of the current user, the default language when the user has none
     * @return string
     */
    private static function getLanguage(): string
    {
        $user = AuthenticationController::getInstance()->getCurrentUser();

        return ($user ? $user->getPreference('language') : '') ?: LanguageManager::getDefaultLanguage();
    }
}
