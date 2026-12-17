/**
 * @module SystemComponents
 */
import {
    ChangeDetectionStrategy,
    ChangeDetectorRef,
    OnDestroy,
    Component,
    Input,
    OnChanges,
    SimpleChanges
} from '@angular/core';

import {language} from '../../services/language.service';
import {userpreferences} from '../../services/userpreferences.service';
import {currency} from '../../services/currency.service';

/**
 * displays a number formatted as number and if a currency id is passed in with the currwency symbol
 */
@Component({
    selector: 'system-display-number',
    templateUrl: '../templates/systemdisplaynumber.html',
    changeDetection: ChangeDetectionStrategy.OnPush,
    standalone: false
})
export class SystemDisplayNumber implements OnChanges {

    /**
     * the number to be displayed
     */
    @Input() public number: any;

    /**
     * The number of digits after decimal separator
     * @param precision
     */
    @Input('precision') set onPrecisionChange(precision: number){
        this.precision = precision;
    }
    public precision: number;

    /**
     * the field
     */
    @Input() public currency_id: string;

    /**
     * set thisto ture so no values past the comma sre displayed
     *
     * @private
     */
    @Input() public noDigits: boolean = false;

    /**
     * an attribute that can be set and doies not require the value true poassed in
     * @param value
     */
    @Input('system-display-number-nodigits') set inputGrow(value) {
        if (value === false) {
            this.noDigits = false;
        } else {
            this.noDigits = true;
        }
    }

    /**
     * set thisto ture so no values past the comma sre displayed
     *
     * @private
     */
    @Input() public largeNumbers: boolean = false;

    /**
     * an attribute that can be set and doies not require the value true poassed in
     * @param value
     */
    @Input('system-display-number-large-numbers') set setLargeNumbers(value) {
        if (value === false) {
            this.largeNumbers = false;
        } else {
            this.largeNumbers = true;
        }
    }

    /**
     * a postfix for the label
     */
    public largeNumberPostfix: 'K'|'M'|'B';

    constructor(public language: language, public cdRef: ChangeDetectorRef, public currency: currency, public userpreferences: userpreferences) {

    }

    /**
     * helper to get the currency symbol
     */
    get currencySymbol(): string {
        if (!this.currency_id) return '';

        return this.currency.getCurrencySymbol(this.currency_id)
    }

    /**
     * rounds a shortened number and formats it with the decimal and group separators of the user
     * @param number
     */
    private roundedLargeNumber(number: number): string {
        if (number > 100) return this.userpreferences.formatMoney(number, 0);
        if (number > 10) return this.userpreferences.formatMoney(number, 1);
        return this.userpreferences.formatMoney(number, 2);
    }

    get largeValue(){
        if(!this.largeNumbers) return this.number;

        if(Math.abs(this.number) > 1000000000){
            this.largeNumberPostfix = 'B';
            return this.roundedLargeNumber(this.number / 1000000000);
        }


        if(Math.abs(this.number) > 1000000){
            this.largeNumberPostfix = 'M';
            return this.roundedLargeNumber(this.number / 1000000);
        }

        if(Math.abs(this.number) > 10000){
            this.largeNumberPostfix = 'K';
            return this.roundedLargeNumber(this.number / 1000);
        }

        this.largeNumberPostfix = undefined;
        return this.value;
    }


    /**
     * gets the fornmatted value
     */
    get value() {
        if ((this.number && this.number != '') || this.number === 0) {

            // check if thsi is a string and tehn try to parse to float
            if(typeof(this.number) == "string") this.number = parseFloat(this.number);
            if(this.precision === undefined){
                this.precision = this.userpreferences.toUse.currency_significant_digits;
            }
            return this.noDigits ?  this.userpreferences.formatMoney(this.number, 0) : this.userpreferences.formatMoney(this.number, this.precision);
        }
    }

    /**
     * on changes also trigger the change detection
     *
     * @param changes
     */
    public ngOnChanges(changes: SimpleChanges): void {
        this.detectChanges();
    }

    /**
     * triggers the change detection when the language is changed
     */
    public detectChanges() {
        this.cdRef.detectChanges();
    }

}
