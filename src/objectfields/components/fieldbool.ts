/**
 * @module ObjectFields
 */
import {Component, ChangeDetectionStrategy} from '@angular/core';
import {fieldGeneric} from './fieldgeneric';

/**
 * renders a boolean field (Checkbox)
 */
@Component({
    selector: 'field-bool',
    templateUrl: '../templates/fieldbool.html',
    changeDetection: ChangeDetectionStrategy.Eager,
    standalone: false
})
export class fieldBool extends fieldGeneric {

    /**
     * hack to size the field properly in detail views
     *
     * ToDo: find a nicer way to style the systemcheckbox so it only consumes the sace needed
     */
    get fieldbooldisplayclass(){
        return this.fielddisplayclass.replace('slds-p-vertical_x-small', 'slds-p-bottom_xxx-small slds-p-top_x-small');
    }
}
