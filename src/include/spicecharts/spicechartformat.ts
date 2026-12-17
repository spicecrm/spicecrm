/**
 * @module SpiceCharts
 */
import {SpiceChartNumberFormatI} from './interfaces/spicecharts.interfaces';

/**
 * a number with the given decimals, its thousands grouped, written with the given separators
 * @param value
 * @param decimals
 * @param groupSeparator
 * @param decimalSeparator
 */
export function formatSpiceNumber(value: number, decimals: number, groupSeparator: string, decimalSeparator: string): string {
    const pattern = '\\d(?=(\\d{3})+' + (decimals > 0 ? '\\D' : '$') + ')';
    const fixed = value.toFixed(Math.max(0, Math.trunc(decimals)));

    return fixed.replace('.', decimalSeparator).replace(new RegExp(pattern, 'g'), '$&' + groupSeparator);
}

/**
 * a large number shortened to thousands, millions or billions with the decimals that keep it short, the postfix is undefined for a number that is not shortened
 * @param value
 * @param format writes the shortened number with the given decimals
 */
export function shortenSpiceNumber(value: number, format: (value: number, decimals: number) => string): {value?: string, postfix?: 'K' | 'M' | 'B'} {
    const units: [number, 'K' | 'M' | 'B'][] = [[1000000000, 'B'], [1000000, 'M'], [10000, 'K']];
    const unit = units.find(([threshold]) => Math.abs(value) > threshold);
    if (!unit) return {};

    const shortened = value / (unit[1] == 'K' ? 1000 : unit[0]);
    const decimals = Math.abs(shortened) > 100 ? 0 : Math.abs(shortened) > 10 ? 1 : 2;

    return {value: format(shortened, decimals), postfix: unit[1]};
}

/**
 * formats the values and axis ticks of the spice charts the way spice displays numbers: with the separators of the user, a currency symbol and shortened large numbers
 */
export class SpiceChartFormatter {

    /**
     * @param numberFormat the separators, decimals, postfixes and currency symbols the numbers are written with
     */
    constructor(private numberFormat: SpiceChartNumberFormatI) {
    }

    /**
     * a value as written into a chart and its tooltip, with the currency symbol in front and the unit behind
     * @param value
     * @param precision the decimals, the default decimals of the format when undefined
     * @param currencyId the currency the value is in, none for a plain number
     * @param unit
     */
    public formatValue(value: number, precision?: number, currencyId?: string, unit: string = ''): string {
        const symbol = currencyId ? this.numberFormat.currencySymbol(currencyId) : '';

        return `${symbol ? `${symbol} ` : ''}${this.formatNumber(value, precision ?? this.numberFormat.defaultPrecision)}${unit}`;
    }

    /**
     * a value shortened to thousands, millions or billions with the postfix of the format, the currency symbol in front and the unit behind; a value too small to shorten is written as formatValue writes it
     * @param value
     * @param precision the decimals of a value too small to shorten, the default decimals of the format when undefined
     * @param currencyId the currency the value is in, none for a plain number
     * @param unit
     */
    public formatShortValue(value: number, precision?: number, currencyId?: string, unit: string = ''): string {
        const shortened = shortenSpiceNumber(value, (number, decimals) => this.formatNumber(number, decimals));
        if (!shortened.postfix) return this.formatValue(value, precision, currencyId, unit);

        const symbol = currencyId ? this.numberFormat.currencySymbol(currencyId) : '';

        return `${symbol ? `${symbol} ` : ''}${shortened.value} ${this.numberFormat.postfixes[shortened.postfix]}${unit}`;
    }

    /**
     * the label of a tick of a value axis, large values shortened to thousands, millions and billions, the others with the decimals the step of the scale needs
     * @param value
     * @param step
     */
    public tickLabel(value: number, step: number): string {
        const shortened = shortenSpiceNumber(value, (number, decimals) => this.formatNumber(number, decimals));
        if (shortened.postfix) return `${shortened.value} ${this.numberFormat.postfixes[shortened.postfix]}`;

        return this.formatNumber(value, Math.min(Math.max(Math.ceil(-Math.log10(step)), 0), 4));
    }

    /**
     * a number with the given decimals and the separators of the format
     * @param value
     * @param decimals
     */
    private formatNumber(value: number, decimals: number): string {
        return formatSpiceNumber(value, decimals, this.numberFormat.groupSeparator, this.numberFormat.decimalSeparator);
    }
}
