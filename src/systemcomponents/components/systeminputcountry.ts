/**
 * @module WorkbenchModule
 */
import {
  Component, EventEmitter, forwardRef, Input, OnInit, Output,
  ChangeDetectionStrategy
} from '@angular/core';
import {configurationService} from '../../services/configuration.service';
import {metadata} from '../../services/metadata.service';
import {language} from '../../services/language.service';
import {ControlValueAccessor, NG_VALUE_ACCESSOR} from "@angular/forms";

@Component({
    selector: 'system-input-country',
    templateUrl: '../templates/systeminputcountry.html',
    providers: [
        {
            provide: NG_VALUE_ACCESSOR,
            useExisting: forwardRef(() => SystemInputCountry),
            multi: true
        }
    ],
    changeDetection: ChangeDetectionStrategy.Eager,
    standalone: false
})
export class SystemInputCountry implements OnInit, ControlValueAccessor {
    /**
     * holds the passed disabled boolean
     */
    @Input() public disabled: boolean = false;
    /**
     * the options from the enum
     */
    public countries: any[] = [];

    /**
     * for the value accessor
     */
    public onChange: (value: string) => void;
    public onTouched: () => void;

    /**
     * the value
     */
    public _value: string;

    /**
     * set to true if the address inpout shoudl be strict according to the dropdown values
     */
    public strict: boolean = true;
    @Input('system-input-country-strict') set setStrict(value) {
        this.strict = true;
    }
    @Input('system-input-country-lazy') set setLazy(value) {
        this.strict = false;
    }

    constructor(
        public metadata: metadata,
        public language: language,
        public configuration: configurationService
    ) {
        if (this.configuration.getCapabilityConfig('address_format').lazy) this.strict = false;
    }

    get value() {
        return this._value;
    }

    set value(value) {
        if (value != this._value) {
            this._value = value;
            this.onChange(value);
        }
    }

    /**
     * Set the function to be called
     * when the control receives a change event.
     *
     * @param fn a function
     */
    public registerOnChange(fn: any): void {
        this.onChange = fn;
    }

    /**
     * Set the function to be called
     * when the control receives a touch event.
     *
     * @param fn a function
     */
    public registerOnTouched(fn: any): void {
        this.onTouched = fn;
    }

    /**
     * Write a new value to the element.
     *
     * @param value value to be executed when there is a change in contenteditable
     */
    public writeValue(value: any): void {
        this._value = value;
    }

    public ngOnInit(): void {
        if(this.strict) {
            this.getCountries();
        }
    }

    /**
     * the countries of the configuration with flag and translated name as option text, sorted by name
     */
    public getCountries(): void {
        const countries: {cc: string, label: string}[] = this.configuration.getData('countries')?.countries ?? [];
        this.countries = countries
            .map(country => ({cc: country.cc, name: this.language.getLabel(country.label)}))
            .sort((a, b) => a.name.localeCompare(b.name))
            .map(country => ({cc: country.cc, display: [this.language.getFlag(country.cc), country.name].filter(part => !!part).join(' ')}));
    }

}
