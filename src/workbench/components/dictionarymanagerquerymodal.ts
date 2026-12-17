/**
 * @module WorkbenchModule
 */
import {Component, ComponentRef, inject, Injector, ChangeDetectionStrategy} from '@angular/core';
import {ModalComponentI} from "../../objectcomponents/interfaces/objectcomponents.interfaces";
import {backend} from "../../services/backend.service";
import {toast} from "../../services/toast.service";
import {modal} from "../../services/modal.service";
import {dictionarymanager} from "../services/dictionarymanager.service";
import {DictionaryManagerQueryModalDetails} from "./dictionarymanagerquerymodaldetails";

@Component({
    selector: 'dictionary-manager-query-modal',
    templateUrl: '../templates/dictionarymanagerquerymodal.html',
    changeDetection: ChangeDetectionStrategy.Eager,
    standalone: false
})
export class DictionaryManagerQueryModal implements ModalComponentI {
    /**
     * reference to this component
     */
    public self: ComponentRef<this>;
    /**
     * backend service reference
     */
    private backend: backend = inject(backend);
    /**
     * toast service reference
     */
    private toast: toast = inject(toast);
    /**
     * dictionary manager service reference
     */
    private dictionaryManager: dictionarymanager = inject(dictionarymanager);
    /**
     * modal service reference
     */
    private modal: modal = inject(modal);
    /**
     * injector reference, passed on to modals opened from this component
     */
    private injector: Injector = inject(Injector);

    /**
     * the where clause entered by the user
     */
    public where: string = '';

    /**
     * the row count returned by the last executed query
     */
    public count: number = null;

    /**
     * indicates that the query is currently executing
     */
    public querying: boolean = false;

    /**
     * the sql error message returned by the backend, if the query failed
     */
    public error: string = null;

    /**
     * the encrypted where clause returned by the backend for the last successful query
     */
    public encryptedwhere: string = null;

    /**
     * indicates that the full records are currently being loaded
     */
    public loadingrecords: boolean = false;

    /**
     * the records loaded for the last executed query
     */
    public records: any[] = null;

    /**
     * the column names for the loaded records
     */
    public get recordColumns(): string[] {
        return this.records?.length ? Object.keys(this.records[0]) : [];
    }

    /**
     * only offer to load the full records if the result set is small
     */
    public get canShowRecords(): boolean {
        return this.count !== null && this.count > 0 && this.count < 25;
    }

    /**
     * executes the count(*) query for the entered where clause
     */
    public execute() {

        if (!this.where) return;

        this.querying = true;
        this.count = null;
        this.error = null;
        this.encryptedwhere = null;
        this.records = null;

        this.backend.postRequest(`dictionary/${this.dictionaryManager.currentDictionaryDefinition}/query`, {}, {where: this.where}).subscribe({
            next: (res) => {
                this.count = res.count;
                this.encryptedwhere = res.encryptedwhere;
                this.querying = false;
            },
            error: (err) => {
                this.querying = false;
                this.error = err.error?.error?.message;
                if (!this.error) this.toast.sendToast('ERR_FAILED_TO_EXECUTE', 'error');
            }
        });
    }

    /**
     * loads the full records for the last executed where clause
     */
    public loadRecords() {

        this.loadingrecords = true;
        this.records = null;

        this.backend.postRequest(`dictionary/${this.dictionaryManager.currentDictionaryDefinition}/query/records`, {}, {where: this.encryptedwhere}).subscribe({
            next: (res) => {
                this.records = res.records;
                this.loadingrecords = false;
            },
            error: (err) => {
                this.loadingrecords = false;
                this.error = err.error?.error?.message;
                if (!this.error) this.toast.sendToast('ERR_FAILED_TO_EXECUTE', 'error');
            }
        });
    }

    /**
     * open the details modal for a single record
     * @param record
     */
    public openRecordDetails(record: any) {
        this.modal.openStaticModal(DictionaryManagerQueryModalDetails, true, this.injector).subscribe(modalRef => {
            modalRef.instance.record = record;
        });
    }

    /**
     * close the modal
     */
    public close() {
        this.self.destroy();
    }
}
