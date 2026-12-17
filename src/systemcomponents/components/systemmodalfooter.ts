/**
 * @module SystemComponents
 */
import {Component, ChangeDetectionStrategy} from '@angular/core';

@Component({
    selector: 'system-modal-footer',
    templateUrl: '../templates/systemmodalfooter.html',
    changeDetection: ChangeDetectionStrategy.Eager,
    standalone: false
})
export class SystemModalFooter {}
