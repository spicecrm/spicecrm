/**
 * @module SystemComponents
 */
import {Component, Input, ChangeDetectionStrategy} from '@angular/core';

@Component({
    selector: 'system-card-header',
    templateUrl: '../templates/systemcardheader.html',
    changeDetection: ChangeDetectionStrategy.Eager,
    standalone: false
})
export class SystemCardHeader {
    @Input() public icon: string;
    @Input() public module: string;
    @Input() public cardtitel: string;
}
