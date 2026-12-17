/**
 * @module ObjectComponents
 */
import {Component, Input, ChangeDetectionStrategy} from '@angular/core';

@Component({
    selector: '[object-page-header-detail-row-field]',
    templateUrl: '../templates/objectpageheaderdetailrowfield.html',
    changeDetection: ChangeDetectionStrategy.Eager,
    standalone: false
})
export class ObjectPageHeaderDetailRowField{
    @Input() moduleName: any = '';
    @Input() field: any = {};
}
