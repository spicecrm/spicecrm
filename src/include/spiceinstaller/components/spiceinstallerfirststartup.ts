/**
 * @module SpiceInstallerModule
 */
import {ChangeDetectionStrategy, Component, inject, Injector, OnInit} from '@angular/core';
import {modal} from '../../../services/modal.service';
import {SpiceInstallerFirstStartupModal} from './spiceinstallerfirststartupmodal';

/**
 * shown instead of the router outlet while the system is in install mode; reproduces the static startup loader from index.html and opens the first-startup modal
 */
@Component({
    selector: 'spice-installer-first-startup',
    templateUrl: '../templates/spiceinstallerfirststartup.html',
    changeDetection: ChangeDetectionStrategy.OnPush,
    standalone: false
})
export class SpiceInstallerFirstStartup implements OnInit {
    /**
     * reference to the modal service
     * @private
     */
    private modal = inject(modal);
    /**
     * reference to the injector service
     * @private
     */
    private injector = inject(Injector);

    /**
     * opens the first-startup modal once, right after this startup screen is displayed
     */
    public ngOnInit(): void {
        this.modal.openStaticModal(SpiceInstallerFirstStartupModal, false, this.injector, true);
    }
}
