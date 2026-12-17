/**
 * @module ObjectFields
 */
import {Component, ChangeDetectionStrategy} from '@angular/core';
import {fieldGeneric} from './fieldgeneric';

@Component({
    selector: 'field-system-label',
    templateUrl: '../templates/fieldsystemlabel.html',
    changeDetection: ChangeDetectionStrategy.Eager,
    standalone: false
})
export class fieldSystemLabel extends fieldGeneric {
}
