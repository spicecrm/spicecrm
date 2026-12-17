/**
 * @module GlobalComponents
 */
import {Component, ChangeDetectionStrategy, ComponentRef} from '@angular/core';


@Component({
    selector: 'global-header-reload-modal',
    templateUrl: '../templates/globalheaderreloadmodal.html',
    changeDetection: ChangeDetectionStrategy.Eager,
    standalone: false
})
export class GlobalHeaderReloadModal {
    /**
     * reference to the modal wrapper, set by the modal service
     */
    public self: ComponentRef<unknown>;
}
