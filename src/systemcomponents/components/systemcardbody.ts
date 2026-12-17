/**
 * @module SystemComponents
 */
import {Component, ChangeDetectionStrategy} from '@angular/core';

@Component({
    selector: 'system-card-body',
    templateUrl: '../templates/systemcardbody.html',
    changeDetection: ChangeDetectionStrategy.Eager,
    standalone: false
})
export class SystemCardBody {
}
