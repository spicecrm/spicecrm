/**
 * @module SystemComponents
 */
import {inject, Injectable, signal} from '@angular/core';
import {takeUntilDestroyed} from '@angular/core/rxjs-interop';
import {userpreferences} from '../../services/userpreferences.service';
import {currency} from '../../services/currency.service';
import {language} from '../../services/language.service';
import {SpiceChartFormatter} from '../../include/spicecharts/spicechartformat';

/**
 * formats the values and axis ticks of the spice charts with the preferences of the user, the currencies and the postfix labels of spice
 */
@Injectable({providedIn: 'root'})
export class SystemSpiceChartFormatService extends SpiceChartFormatter {

    /**
     * counts the changes of the number format of the user, the charts read it so they are drawn anew with the changed format
     */
    public version = signal<number>(0);

    constructor() {
        const preferences = inject(userpreferences);
        const currencies = inject(currency);
        const labels = inject(language);
        const postfix = (unit: 'K' | 'M' | 'B') => labels.getLabel(`LBL_NUMBER_POSTFIX_${unit}`, '', 'short');

        // the preferences are read on every use, a change of the user takes effect right away; a visitor who is not logged in has none and gets the defaults
        super({
            get decimalSeparator() { return preferences.toUse.dec_sep ?? preferences.defaults.dec_sep; },
            get groupSeparator() { return preferences.toUse.num_grp_sep ?? preferences.defaults.num_grp_sep; },
            get defaultPrecision() { return preferences.toUse.currency_significant_digits ?? preferences.defaults.currency_significant_digits; },
            get postfixes() { return {K: postfix('K'), M: postfix('M'), B: postfix('B')}; },
            currencySymbol: currencyId => currencies.getCurrencySymbol(currencyId)
        });

        preferences.preferences$.pipe(takeUntilDestroyed()).subscribe(() => this.version.update(version => version + 1));
    }
}
