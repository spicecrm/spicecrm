/**
 * @module WorkbenchModule
 */
import {
  Component, forwardRef, input,
  ChangeDetectionStrategy
} from '@angular/core';
import {ControlValueAccessor, NG_VALUE_ACCESSOR} from "@angular/forms";

/**
 * ngModel two way binding component - a single-line input or textarea whose value is masked by
 * default, with a button to reveal/hide it
 */
@Component({
    selector: 'system-input-password',
    templateUrl: '../templates/systeminputpassword.html',
    providers: [
        {
            provide: NG_VALUE_ACCESSOR,
            useExisting: forwardRef(() => SystemInputPassword),
            multi: true
        }
    ],
    changeDetection: ChangeDetectionStrategy.Eager,
    standalone: false
})
export class SystemInputPassword implements ControlValueAccessor {

    /**
     * set to disabled
     */
    public disabled = input<boolean>(false);

    /**
     * placeholder to be displayed when the field is empty
     */
    public placeholder = input<string>('');

    /**
     * renders a single-line input or a multi-line textarea; on a browser that cannot mask with CSS,
     * only the input variant has a native password fallback - a textarea simply shows its value in
     * clear text on those browsers, since there is no type="password" equivalent for it
     */
    public inputType = input<'input' | 'textarea'>('input');

    /**
     * maximum character length, passed through to the native input/textarea
     */
    public maxlength = input<number>();

    /**
     * number of visible text lines, used only when inputType is "textarea"
     */
    public rows = input<number>(3);

    /**
     * whether the browser can mask the characters of a plain text input with CSS. When it can, the
     * input is never rendered as a type="password" element at all - that is the only reliable way
     * to keep the browser's password manager out of it, since autocomplete hints only suppress the
     * autofill, not the "save password?" prompt. Where the CSS is unsupported (Firefox below 132)
     * we still fall back to a real password input rather than leave the value in clear text
     */
    public readonly canMaskWithCss: boolean = typeof CSS != 'undefined' && !!CSS.supports && CSS.supports('-webkit-text-security', 'disc');

    /**
     * for the value accessor
     */
    public onChange: (value: string) => void;
    /**
     * for the value accessor
     */
    public onTouched: () => void;

    /**
     * the current value
     */
    public _value: string;

    /**
     * whether the value is currently hidden. Toggled by the reveal button
     */
    public _masked: boolean = true;

    constructor() {

    }

    /**
     * true when rendering as a textarea instead of a single-line input
     */
    get isTextarea(): boolean {
        return this.inputType() === 'textarea';
    }

    /**
     * ghetter for the value
     */
    get value() {
        return this._value;
    }

    /**
     * setter for the value that also emits the new value
     * @param value
     */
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
     * if disabled always keep the value hidden
     */
    get masked(): boolean {
        return this.disabled() || this._masked;
    }

    /**
     * the type of the input element: a plain text input whose characters are masked by CSS, and
     * only on a browser that cannot do that a real password input
     */
    get inputtype(): 'text' | 'password' {
        return this.canMaskWithCss || !this.masked ? 'text' : 'password';
    }

    /**
     * whether the CSS masking class is to be applied
     */
    get cssmasked(): boolean {
        return this.canMaskWithCss && this.masked;
    }

    /**
     * toggle between the masked and the revealed value
     */
    public toggleType() {
        this._masked = !this._masked;
    }

    /**
     * getter for the icon
     */
    get toggleicon() {
        return this.masked ? 'preview' : 'hide';
    }

}
