/**
 * @module AdminComponentsModule
 */
import {Component, OnInit, ChangeDetectionStrategy} from '@angular/core';
import {backend} from '../../services/backend.service';
import {modal} from '../../services/modal.service';
import {toast} from '../../services/toast.service';

@Component({
    templateUrl: '../templates/administrationratelimiterblocks.html',
    changeDetection: ChangeDetectionStrategy.Eager,
    standalone: false
})
export class AdministrationRateLimiterBlocks implements OnInit {

    /**
     * indicates that we are loading
     * @private
     */
    public isLoading = false;

    /**
     * tracks the keys currently being deleted, to disable/spin their delete button
     * @private
     */
    public isDeleting: { [key: string]: boolean } = {};

    /**
     * the blocked entries retrieved
     * @private
     */
    public entries: any[] = [];

    constructor(public backend: backend, public modal: modal, public toast: toast) {
    }

    public ngOnInit() {
        this.loadData();
    }

    // Load the currently blocked allocations from the backend.
    public loadData() {
        if (this.isLoading) return;

        this.isLoading = true;
        this.backend.getRequest('admin/spiceratelimiter/blocked').subscribe(
            response => {
                this.entries = response;
                this.isLoading = false;
            },
            error => {
                this.toast.sendToast('Error loading rate limiter blocks!', 'error');
                this.isLoading = false;
            }
        );
    }

    public deleteBlock(entry) {
        this.modal.confirm('MSG_DELETE_RECORD', 'MSG_DELETE_RECORD').subscribe(confirmed => {
            if (!confirmed) return;

            this.isDeleting[entry.key] = true;
            this.backend.deleteRequest('admin/spiceratelimiter/blocked/' + encodeURIComponent(entry.key)).subscribe(
                () => {
                    delete this.isDeleting[entry.key];
                    this.entries = this.entries.filter(e => e.key !== entry.key);
                    this.toast.sendToast('Block for ' + entry.allocationidentifier + ' successfully removed.', 'success');
                },
                error => {
                    delete this.isDeleting[entry.key];
                    this.toast.sendToast('Error removing block for ' + entry.allocationidentifier + '.', 'error');
                }
            );
        });
    }

}
