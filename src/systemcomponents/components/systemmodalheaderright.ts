/**
 * @module SystemComponents
 */
import {Component, ChangeDetectionStrategy} from '@angular/core';

/**
 * a component that is simply a container as part of the system-modal-header and can hold content for the right part of the header. this is e.g. used for the duplicates indicator
 */
@Component({
    selector: 'system-modal-header-right',
    templateUrl: '../templates/systemmodalheaderright.html',
    changeDetection: ChangeDetectionStrategy.Eager,
    standalone: false
})
export class SystemModalHeaderRight {}
