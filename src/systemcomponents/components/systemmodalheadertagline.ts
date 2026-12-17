/**
 * @module SystemComponents
 */
import {Component, ChangeDetectionStrategy} from '@angular/core';

/**
 * a component that is simply a container as part of the system-modal-header and can hold a tagline of the header.
 */
@Component({
    selector: 'system-modal-header-tagline',
    templateUrl: '../templates/systemmodalheadertagline.html',
    changeDetection: ChangeDetectionStrategy.Eager,
    standalone: false
})
export class SystemModalHeaderTagline {}
