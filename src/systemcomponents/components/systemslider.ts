/**
 * @module SystemComponents
 */
import {
  Component, forwardRef, Input,
  ChangeDetectionStrategy
} from '@angular/core';
import {ControlValueAccessor, NG_VALUE_ACCESSOR} from "@angular/forms";

@Component({
    selector: 'system-slider',
    templateUrl: '../templates/systemslider.html',
    providers: [
        {
            provide: NG_VALUE_ACCESSOR,
            useExisting: forwardRef(() => SystemSlider),
            multi: true
        }
    ],
    changeDetection: ChangeDetectionStrategy.Eager,
    standalone: false
})
export class SystemSlider implements ControlValueAccessor {

    /**
     * for the value accessor
     */
    public onChange: (value: number) => void;
    public onTouched: () => void;

    @Input() public max: string | number;
    @Input() public min: string | number;
    @Input('step') set _step( value: string | number ) {
        this.step = value;
        // the step can come in as a number from a field binding as well as a string from a template literal
        const step = parseFloat(`${value ?? ''}`);
        this.precision = !step ? 0 : (step.toString(10).split('.')[1]?.length ?? 0);
    }

    @Input() public disabled: boolean = false;
    @Input() public displayValue: boolean = true;
    @Input() public theme: 'default'|'shade' = 'shade';

    public _value: number = 0;
    public step: string | number;
    public precision: number;

    constructor() {
    }

    get value() {
        return this._value;
    }

    get displayBarValue(){
        let min = this.min ? parseFloat(`${this.min}`) : 0;
        let max = this.max ? parseFloat(`${this.max}`) : 0;
        let range = max - min;
        return range ? this._value / range * 100 : 0;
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
    * disable the element
    * @param isDisabled The disabled status to set on the element
    */

    public setDisabledState(isDisabled: boolean): void {
        this.disabled = isDisabled;
    }
}
