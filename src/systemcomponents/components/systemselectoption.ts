import {Component, Input, ChangeDetectionStrategy, input, InputSignal} from '@angular/core';

@Component({
    selector: 'system-select-option',
    template: '',
    changeDetection: ChangeDetectionStrategy.Eager,
    standalone: false
})

export class SystemSelectOption {
    /**
     * value of the option
     */
    @Input() public value: string;
    /**
     * value of the option
     */
    @Input() public display: string;
    /**
     * value of the option
     */
    @Input() public displayselect: string;
    /**
     * value of the option
     */
    @Input() public group: string;
    /**
     * to highlight the inactive option in the dropdown
     */
    @Input() public inactive: boolean = false;
    /**
     * the name of a utility icon shown in front of the option and on the pill of the selected option, e.g. for the type of a field
     */
    public icon: InputSignal<string | undefined> = input<string>();
    /**
     * the text shown when hovering the option and the pill of the selected option, the display text when not set
     */
    public tooltip: InputSignal<string | undefined> = input<string>();
}