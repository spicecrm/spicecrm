/**
 * @module ModuleCurrencies
 */
import {Component, EventEmitter, Input, OnInit, Output, ChangeDetectionStrategy} from '@angular/core';
import {metadata} from '../../../services/metadata.service';
import {language} from '../../../services/language.service';
import {backend} from '../../../services/backend.service';
import {modal} from '../../../services/modal.service';
import {sysCurrency} from "../interfaces/currencies.interfaces";

@Component({
    selector: 'currency-manager-is-systemcurrency',
    templateUrl: '../templates/currencymanagerissystemcurrency.html',
    changeDetection: ChangeDetectionStrategy.Eager,
    standalone: false
})

export class CurrencyManagerIsSystemCurrency {

    /**
     * value if the mouse if over the div
     */
    public mouseOver: boolean = false;

    /**
     * the currency
     */
    @Input() public currency: sysCurrency;

    /**
     * to enable that the system currency can be set
     */
    @Input() public canSetSystemCurrency: boolean = false;

    /**
     * en emitter if the system currency changed
     */
    @Output() public systemCurrencySet: EventEmitter<string> = new EventEmitter<string>();

    constructor(
        public backend: backend,
        public modal: modal
    ) {

    }

    public setSystemCurrency() {
        this.modal.prompt('confirm', 'MSG_SET_SYSTEMCURRENCY', 'MSG_SET_SYSTEMCURRENCY').subscribe({
            next: (response) => {
                if (response) {
                    this.backend.putRequest(`system/currencies/${this.currency.id}/systemcurrency`).subscribe({
                        next: (res) => {
                            this.systemCurrencySet.emit(this.currency.id);
                        }
                    })
                }
            }
        })
    }
}
