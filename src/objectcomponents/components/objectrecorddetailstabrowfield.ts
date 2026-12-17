/**
 * @module ObjectComponents
 */

import {Component, Input, ChangeDetectionStrategy} from '@angular/core';

@Component({
    selector: 'object-record-details-tab-row-field',
    templateUrl: '../templates/objectrecorddetailstabrowfield.html',
    changeDetection: ChangeDetectionStrategy.Eager,
    standalone: false
})
export class ObjectRecordDetailsTabRowField {

    @Input() field: any = {};

    constructor() {

    }
}
