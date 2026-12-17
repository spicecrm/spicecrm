/**
 * @module WorkbenchModule
 */
import {
  booleanAttribute, ChangeDetectionStrategy, Component, computed, EventEmitter, forwardRef,
  Input, input, OnInit, Output
} from '@angular/core';
import {backend} from '../../services/backend.service';
import {metadata} from '../../services/metadata.service';
import {language} from '../../services/language.service';
import {ControlValueAccessor, NG_VALUE_ACCESSOR} from "@angular/forms";

@Component({
    selector: 'system-input-enum',
    templateUrl: '../templates/systeminputenum.html',
    providers: [
        {
            provide: NG_VALUE_ACCESSOR,
            useExisting: forwardRef(() => SystemInputEnum),
            multi: true
        }
    ],
    changeDetection: ChangeDetectionStrategy.Eager,
    standalone: false
})
export class SystemInputEnum implements OnInit, ControlValueAccessor {

    /**
     * whether the list offers an empty entry, for a field that may hold no value at all
     *
     * Off by default: a required enum that offered one would let a user blank it. A select with no
     * empty entry shows its first value whatever the field holds, so an optional field without
     * this reads as set when it is not.
     */
    public allowempty = input<boolean>(false);

    /**
     * the same thing asked for as a bare attribute on the tag
     *
     * A name of its own rather than a second alias of allowempty, because an input has one: it is
     * spelled out so it reads unambiguously on a tag that already carries a module and a field.
     * Written bare - system-input-enum-allow-empty - it means true, which is what a flag spelled
     * out in full should mean without being handed a value as well.
     */
    public allowEmptyAttribute = input<boolean, unknown>(false,
        {alias: 'system-input-enum-allow-empty', transform: booleanAttribute});

    /**
     * whether the list offers an empty entry, however it was asked for
     */
    public offersEmpty = computed<boolean>(() => this.allowempty() || this.allowEmptyAttribute());

    /**
     * the module so the enum can be determined
     */
    @Input() public module: string;

    /**
     * the field so the enum and the values can be determined
     */
    @Input() public field: string;

    /**
     * the field so the enum and the values can be determined
     */
    @Input() public sortdirection: string;

    /**
     * the options from the enum
     */
    public options: any[] = [];

    @Input() public displayInactiveOptions: boolean = false;

    /**
     * for the value accessor
     */
    public onChange: (value: string) => void;
    public onTouched: () => void;

    /**
     * the value
     */
    public _value: string;


    constructor(public metadata: metadata, public language: language) {}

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
        this.getOptions();
    }

    public getOptions() {

        this.options = this.language.getFieldDisplayOptions(this.module, this.field, true, this.displayInactiveOptions);

        if (this.sortdirection) {
            switch (this.sortdirection.toLowerCase()) {
                case 'desc':
                    this.options.sort((a,b) => a.display.toLowerCase() < b.display.toLowerCase() ? 1 : -1);
                    break;
                case 'asc':
                    this.options.sort((a,b) => a.display.toLowerCase() > b.display.toLowerCase() ? 1 : -1);
            }
        }
    }

}
