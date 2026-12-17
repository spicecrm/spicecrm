/**
 * @module ObjectComponents
 */
import {
  Component,
  Input,
  ChangeDetectionStrategy
} from '@angular/core';

@Component({
    selector: 'object-record-fieldset-field',
    templateUrl: '../templates/objectrecordfieldsetfield.html',
    changeDetection: ChangeDetectionStrategy.Eager,
    standalone: false
})
export class ObjectRecordFieldsetField {

    @Input() public fieldsetitem: any;
    @Input() public fieldpadding: string = 'x-small';
    @Input() public fielddisplayclass: string = 'slds-has-divider_bottom slds-p-vertical_x-small spice-fieldminheight';


    public showLabel(fieldConfig) {
        if (fieldConfig.hidelabel === true) {
            return false;
        } else {
            return true;
        }
    }

    get padding(){
        return this.fieldpadding ? 'slds-p-around--' + this.fieldpadding : '';
    }
}
