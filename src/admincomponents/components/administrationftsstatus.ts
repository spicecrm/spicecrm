/**
 * @module AdminComponentsModule
 */
import {Component, Injector, ChangeDetectionStrategy} from '@angular/core';
import {metadata} from '../../services/metadata.service';
import {language} from '../../services/language.service';
import {backend} from '../../services/backend.service';
import {modal} from "../../services/modal.service";
import {toast} from "../../services/toast.service";
import {helper} from "../../services/helper.service";
import {ftsconfiguration} from '../services/ftsconfiguration.service';
import {AdministrationFTSDeleteIndexesModal} from "./administrationftsdeleteindexesmodal";
import {SystemStatsHealthI} from "../interfaces/admincomponents.interfaces";
import {empty} from "rxjs";

/**
 * name of the separate index the extracted content of the attachments is held in, prefixed like every other index
 */
const ATTACHMENTS_INDEX_MODULE = 'spiceattachments';

@Component({
    selector: '[administration-ftsstatus]',
    templateUrl: '../templates/administrationftsstatus.html',
    providers: [ftsconfiguration],
    changeDetection: ChangeDetectionStrategy.Eager,
    standalone: false
})
export class AdministrationFTSStatus {

    /**
     * holds the stats and status retrieved from teh backend
     */
    public version: any = {};

    /**
     * holds the stats and status retrieved from teh backend
     */
    public stats: any = {
        docs: 0,
        size: 0
    };

    /**
     * indicates that we are loading the stats
     */
    public loading: boolean = false;

    /**
     * holds the information on all teh indices
     */
    public indices: any[] = [];

    /**
     * holds the health the search engine reported on the health check
     */
    public health: SystemStatsHealthI = {status: undefined, errors: [], warnings: []};

    /**
     * name of the separate attachments index, built from the prefix the backend reports
     */
    public attachmentsIndexName: string = '';

    /**
     * holds the information on the separate attachments index, kept out of the module indices since it holds files
     * instead of the records of a module
     */
    public attachmentsIndex: any = null;

    constructor(
        public metadata: metadata,
        public language: language,
        public modal: modal,
        public backend: backend,
        public helper: helper,
        public toast: toast,
        public ftsconfiguration: ftsconfiguration,
        public injector: Injector
    ) {
        this.loadstatus();
    }

    /**
     * gets the status details from teh backend
     */
    public loadstatus() {

        // set to loading
        this.loading = true;

        // reset the indices
        this.indices = [];
        this.attachmentsIndex = null;

        this.backend.getRequest('admin/elastic/status').subscribe({
                next: (response) => {
                    this.version = response.version;
                    this.health = response.health;
                    this.attachmentsIndexName = (response.stats?._prefix ?? '') + ATTACHMENTS_INDEX_MODULE;

                    // initialize
                    this.stats.tdocs = 0;
                    this.stats.pdocs = 0;
                    this.stats.tsize = 0;
                    this.stats.psize = 0;

                    if (response.stats?._all) {
                        // catch when no fts index is set yet
                        if (response.stats._all.total.docs && response.stats._all.total.docs.count) {
                            this.stats.tdocs = response.stats._all.total.docs.count;
                            this.stats.pdocs = response.stats._all.primaries.docs.count;
                        }
                        // catch when no fts index is set yet
                        if (response.stats._all.total?.store && response.stats._all.total.store.size_in_bytes) {
                            this.stats.tsize = this.helper.humanFileSize(response.stats._all.total.store.size_in_bytes);
                            this.stats.psize = this.helper.humanFileSize(response.stats._all.primaries.store.size_in_bytes);
                        }
                    }
                    for (let index in response.stats.indices) {
                        const indexDetails = {
                            name: index,
                            pdocs: response.stats.indices[index].primaries.docs.count,
                            psize: this.helper.humanFileSize(response.stats.indices[index].primaries.store.size_in_bytes),
                            tdocs: response.stats.indices[index].total.docs.count,
                            tsize: this.helper.humanFileSize(response.stats.indices[index].total.store.size_in_bytes),
                            stored: response.stats.indexed[index]?.count ? response.stats.indexed[index].count : 'error: check spicecrm.log',
                            unindexed: response.stats.indexed[index]?.unindexed ? response.stats.indexed[index].unindexed : 'error: check spicecrm.log',
                            erroneous: response.stats.indexed[index]?.erroneous ? response.stats.indexed[index].erroneous : 'error: check spicecrm.log',
                            blocked: (response.settings && response.settings[index] && response.settings[index].settings.index.blocks?.read_only_allow_delete) ? true : false
                        };

                        if (index == this.attachmentsIndexName) {
                            this.attachmentsIndex = indexDetails;
                            continue;
                        }

                        this.indices.push(indexDetails);
                    }

                    // sort the indices
                    this.indices.sort((a, b) => a.name > b.name ? 1 : -1);

                    // no longer loading
                    this.loading = false;

                }, error: () => {
                    this.loading = false;
                    this.toast.sendToast('Error loading Status', "error");
                }
            }
        );
    }

    /**
     * unlocks the complete index from a lock entry
     * @private
     */
    public unlock() {
        this.backend.putRequest('admin/elastic/unblock').subscribe(resp => {
            this.loadstatus();
        });
    }

    /**
     * chesks if at least one index is locked
     * @private
     */
    get hasLocks() {
        return this.indices.find(i => i.blocked) ? true : false;
    }

    /**
     * true if the separate attachments index is mapped on the elastic server
     */
    get hasAttachmentsIndex() {
        return !!this.attachmentsIndex;
    }

    /**
     * delete all or just the empty indexes, asking whether the attachments index goes with them
     */
    public initialize(emptyonly = false) {
        this.modal.openStaticModal(AdministrationFTSDeleteIndexesModal, true, this.injector).subscribe(modalRef => {
            modalRef.setInput('emptyOnly', emptyonly);
            modalRef.setInput('attachmentsIndexExists', this.hasAttachmentsIndex);

            modalRef.instance.response.subscribe(indexes => {
                this.ftsconfiguration.executeAction('init', {emptyonly, ...indexes});
            });
        });
    }

}

