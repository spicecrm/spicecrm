/**
 * @module SystemComponents
 */
import {Component, Input, ChangeDetectionStrategy} from '@angular/core';


@Component({
    selector: 'system-card-stencil',
    templateUrl: '../templates/systemcardstencil.html',
    changeDetection: ChangeDetectionStrategy.Eager,
    standalone: false
})
export class SystemCardStencil {

    /**
     * set to not render the card header
     */
    @Input('system-card-stencil-no-header') public noHeader: boolean = false;

}
