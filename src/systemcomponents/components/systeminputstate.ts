/**
 * @module WorkbenchModule
 */
import {
  Component, EventEmitter, forwardRef, Input, OnChanges, OnInit, Output,
  ChangeDetectionStrategy
} from '@angular/core';
import {configurationService} from '../../services/configuration.service';
import {metadata} from '../../services/metadata.service';
import {language} from '../../services/language.service';
import {ControlValueAccessor, NG_VALUE_ACCESSOR} from "@angular/forms";

@Component({
    selector: 'system-input-state',
    templateUrl: '../templates/systeminputstate.html',
    providers: [
        {
            provide: NG_VALUE_ACCESSOR,
            useExisting: forwardRef(() => SystemInputState),
            multi: true
        }
    ],
    changeDetection: ChangeDetectionStrategy.Eager,
    standalone: false
})
export class SystemInputState implements OnChanges, ControlValueAccessor {

    /**
     * the country for the state
     */
    @Input() public country: string;
    /**
     * holds the passed disabled boolean
     */
    @Input() public disabled: boolean = false;

    /**
     * the options from the enum
     */
    public states: any[] = [];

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

    /**
     * on changes load the states for the country
     */
    public ngOnChanges(): void {
        if(this.strict) {
            this.getStates();
        }
    }

    /**
     * get teh states filtered by the country
     */
    public getStates() {
        this.states = [];
        if (this.country) {
            let states = this.configuration.getData('countries');
            if (states.states) {
                this.states = states.states.filter(s => s.cc == this.country);
                this.states.sort((a, b) => this.language.getLabel(a.label).localeCompare(this.language.getLabel(b.label)));
            }
        }
    }

}
