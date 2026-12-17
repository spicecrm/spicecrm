/**
 * @module AdminComponentsModule
 */
import {ChangeDetectionStrategy, Component, computed, input, output, signal} from '@angular/core';
import {FTSDeleteIndexesI} from '../interfaces/admincomponents.interfaces';

/**
 * confirmation for deleting the fts indexes, with the module indexes and the separate attachments index as
 * separate options
 */
@Component({
    selector: 'administration-fts-delete-indexes-modal',
    templateUrl: '../templates/administrationftsdeleteindexesmodal.html',
    changeDetection: ChangeDetectionStrategy.OnPush,
    standalone: false
})
export class AdministrationFTSDeleteIndexesModal {

    /**
     * whether only the empty module indexes are deleted
     */
    public emptyOnly = input<boolean>(false);

    /**
     * whether the separate attachments index exists, it is only offered when it does
     */
    public attachmentsIndexExists = input<boolean>(false);

    /**
     * emits which indexes are deleted, only when the deletion is confirmed
     */
    public response = output<FTSDeleteIndexesI>();

    /**
     * whether the module indexes are deleted
     */
    public deleteModuleIndexes = signal(true);

    /**
     * whether the separate attachments index is deleted
     */
    public deleteAttachmentsIndex = signal(false);

    /**
     * modal wrapper, set by the modal service when the component is created
     */
    public self: any;

    /**
     * true while at least one index is selected, nothing is deleted otherwise
     */
    public canConfirm = computed(() => this.deleteModuleIndexes() || (this.attachmentsIndexExists() && this.deleteAttachmentsIndex()));

    /**
     * confirm the deletion and close
     */
    public confirm(): void {
        if (!this.canConfirm()) return;

        this.response.emit({
            deletemoduleindexes: this.deleteModuleIndexes(),
            deleteattachmentsindex: this.attachmentsIndexExists() && this.deleteAttachmentsIndex()
        });

        this.self.destroy();
    }

    /**
     * close without deleting anything
     */
    public close(): void {
        this.self.destroy();
    }
}
