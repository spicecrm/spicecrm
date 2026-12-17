/**
 * @module ObjectFields
 */
import {Component, Input, ChangeDetectionStrategy} from '@angular/core';

@Component({
    selector: 'field',
    templateUrl: '../templates/field.html',
    host: {
        '[class.slds-form-element]': 'true'
    },
    changeDetection: ChangeDetectionStrategy.Eager,
    standalone: false
})
export class field{
    @Input() public field: any = {};
}
