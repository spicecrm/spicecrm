/**
 * @module SystemComponents
 */
import { Component, OnDestroy, ViewChild, ViewContainerRef, ChangeDetectionStrategy, inject, NgZone } from '@angular/core';
import { modal } from '../../services/modal.service';

@Component({
    selector: 'system-modal-wrapper',
    templateUrl: '../templates/systemmodalwrapper.html',
    changeDetection: ChangeDetectionStrategy.Eager,
    standalone: false
})
export class SystemModalWrapper implements OnDestroy {

    self: any = null;
    zIndex: number;

    childComponent: any;

    escKey: boolean = true;

    @ViewChild('target', {read: ViewContainerRef, static: true}) target: ViewContainerRef;

    /**
     * the modal service the wrapper removes itself from when it is destroyed
     */
    public modalservice = inject(modal);

    /**
     * runs the removal in the angular zone, so change detection follows also when the modal is closed from outside it
     */
    private ngZone = inject(NgZone);

    closeModal() {
        this.self.destroy();
    }

    /**
     * removes the modal from the modal service, inside the angular zone because events of the web speech api close modals from outside it
     */
    public ngOnDestroy(): void {
        this.ngZone.run(() => this.modalservice.removeModal(this.self));
    }

    setEscKey( val: boolean = true ) {
        this.escKey = val;
    }

}
