/**
 * @module SystemComponents
 */
import {
    ChangeDetectionStrategy,
    Component,
    ElementRef,
    forwardRef,
    input,
    Provider,
    signal, Type,
    viewChild,
    WritableSignal
} from '@angular/core';
import {ControlValueAccessor, NG_VALUE_ACCESSOR} from '@angular/forms';

/**
 * ngModel two way binding component - base input component rendering a default text input; implements the ControlValueAccessor boilerplate, a disabled input, and a focus() method — other system-input-* components can extend it and override the template for a different input type
 */
@Component({
    selector: 'system-input-generic',
    templateUrl: '../templates/systeminputgeneric.html',
    changeDetection: ChangeDetectionStrategy.OnPush,
    providers: [{
        multi: true,
        provide: NG_VALUE_ACCESSOR,
        useExisting: forwardRef(() => SystemInputGeneric)
    }],
    standalone: false
})
export class SystemInputGeneric<T = any> implements ControlValueAccessor {

    /**
     * disables the control
     */
    public disabled = input(false);

    /**
     * holds the current value written by ngModel
     */
    public value: WritableSignal<T> = signal(undefined);

    /**
     * reference to the native focusable control — subclasses overriding the template must keep #input on their native input, select or textarea element
     */
    protected inputElement = viewChild<ElementRef>('input');

    /**
     * ngModel onChange callback registered by Angular forms
     */
    protected onChange: (value: T) => void = () => {};

    /**
     * ngModel onTouched callback registered by Angular forms
     */
    protected onTouched: () => void = () => {};

    /**
     * registers the onChange callback
     * @param fn
     */
    public registerOnChange(fn: (value: T) => void): void {
        this.onChange = fn;
    }

    /**
     * registers the onTouched callback
     * @param fn
     */
    public registerOnTouched(fn: () => void): void {
        this.onTouched = fn;
    }

    /**
     * writes an incoming ngModel value into the value signal
     * @param val
     */
    public writeValue(val: T): void {
        this.value.set(val);
    }

    /**
     * updates the internal value signal and notifies the ControlValueAccessor consumer
     * @param val
     */
    public setValue(val: T): void {
        this.value.set(val);
        this.onChange(val);
    }

    /**
     * focuses the native control referenced by #input in the template
     */
    public focus(): void {
        this.inputElement()?.nativeElement.focus();
    }
}

/**
 * factory function to generate a provider object for the extended component
 * @param type
 */
export function ngModelProvider(type: Type<any>): Provider {
    return { multi: true, provide: NG_VALUE_ACCESSOR, useExisting: forwardRef(() => type) };
}