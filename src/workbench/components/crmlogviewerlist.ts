/**
 * @module WorkbenchModule
 */
import {
  Component,
  Input,
  Output,
  EventEmitter,
  OnInit,
  ChangeDetectionStrategy
} from '@angular/core';
import { backend } from '../../services/backend.service';
import { metadata } from '../../services/metadata.service';
import { language } from '../../services/language.service';
import { userpreferences } from '../../services/userpreferences.service';
import { modal } from '../../services/modal.service';
import { toast } from '../../services/toast.service';
import { BehaviorSubject } from 'rxjs';

/**
 * @ignore
 */
declare var moment: any;

@Component({
    selector: 'crm-log-viewer-list',
    templateUrl: '../templates/crmlogviewerlist.html',
    changeDetection: ChangeDetectionStrategy.Eager,
    standalone: false
})
export class CRMLogViewerList implements OnInit {

    @Input() public filter = { loglevel: '', subloglevel: '', pid: '', user_id: '', text: '', transaction_id: '', end: undefined, pinned: undefined };
    @Input() public period = { type: '', begin: { year: '', month: '', day: '', hour: '' }, end: { year: '', month: '', day: '', hour: '' }, duration: '' };
    @Input('load') public load$: EventEmitter<null>;
    @Input() public valuesNotClickable = false;
    @Output() public countEntries$ = new BehaviorSubject<number|false>(false);
    @Output() public countEntriesTotal$ = new BehaviorSubject<number>(0);
    @Input() public limit: number;

    @Output('valueClicked') public valueClicked$ = new EventEmitter();

    /**
     * The log data from the backend
     * @private
     */
    public entries = {};
    public entrygroups: { isOpen: boolean, count: number, hash_of_description: string }[] = [];
    public entrygroupsCreated = {};

    /**
     * toast id
     * @private
     */
    public toastId = '';

    /**
     * stati
     * @private
     */
    public isLoading = false;
    public isLoaded = false;
    public isInitialLoaded = false;

    constructor( public backend: backend, public metadata: metadata, public lang: language, public prefs: userpreferences, public modalservice: modal, public toast: toast ) { }

    public ngOnInit() {
        if ( this.load$ ) {
            this.load$.subscribe( () => {
                this.loadData();
            });
        } else this.loadData();
    }

    /**
     * Load the log entries from the backend
     * @private
     */
    public loadData() {

        if ( this.isLoading ) return;

        this.isLoaded = false;
        this.isLoading = true;

        /**
         * Build the query parameters for the request
         */
        let queryParams = {
            loglevel: this.filter.loglevel ? this.filter.loglevel : undefined,
            subloglevel: this.filter.subloglevel ? this.filter.subloglevel : undefined,
            pid: this.filter.pid ? this.filter.pid : undefined,
            user_id: this.filter.user_id ? this.filter.user_id : undefined,
            text: this.filter.text ? this.filter.text : undefined,
            transaction_id: this.filter.transaction_id ? this.filter.transaction_id : undefined,
            end: this.filter.end ? this.filter.end.utc().format( 'YYYY-MM-DD HH:mm:ss' ) : undefined,
            limit: this.limit,
            pinned: this.filter.pinned ? this.filter.pinned : undefined,
        };

        this.toast.clearToast( this.toastId );
        this.backend.getRequest( 'admin/crmlog/entries', queryParams ).subscribe(
            response => {
                this.entries = {};
                this.entrygroups = [];
                this.entrygroupsCreated = {};
                response.entries.forEach( entry => {
                    if ( !this.entries[entry.hash_of_description] ) this.entries[entry.hash_of_description] = [];
                    entry.pinned = ( entry.pinned === '1' ? true : false );
                    this.entries[entry.hash_of_description].push( entry );
                    if ( !this.entrygroupsCreated[entry.hash_of_description] ) {
                        let dummy = { count: 0, isOpen: false, hash_of_description: entry.hash_of_description };
                        this.entrygroups.push( dummy );
                        this.entrygroupsCreated[entry.hash_of_description] = dummy;
                    }
                    this.entrygroupsCreated[entry.hash_of_description].count++;
                });
                this.countEntries$.next( response.count );
                this.countEntriesTotal$.next( response.totalCount );
                this.isLoading = false;
                this.isInitialLoaded = true;
            },
            error => {
                this.toast.sendToast('Error loading log data!', 'error' );
                this.isLoading = false;
            }
        );

    }

    /**
     * Open the modal window to display a log entry with unusual long log text.
     * @param i index of entries
     * @private
     */
    public showEntryInModal( key, i) {
        this.modalservice.openModal('CRMLogViewerModal' ).subscribe( modal => {
            modal.instance.entry = this.entries[key][i];
            modal.instance.user_name = this.entries[key][i].user_name;
        });
    }

    /**
     * Toggle pin of CRM log entry.
     */
    public togglePin(entry) {
        let loadingModal = this.modalservice.await('LBL_EXECUTING');
        this.backend.postRequest('admin/crmlog/'+entry.id+'/pin', null, {"pinned": (entry.pinned ? 0:1 ) }).subscribe({
            next: ( response ) => {
                loadingModal.emit(true);
                if ( response.success === true ) entry.pinned = response.pinned;
                else this.toast.sendToast('Error changing pin', 'error');
            },
            error: () => {
                loadingModal.emit(true);
                this.toast.sendToast('Error changing pin', 'error');
            }
        });
    }

    /**
     * Collapse all entry groups.
     */
    public collapseAll() {
        this.entrygroups.forEach( entry => entry.isOpen = false );
    }

    /**
     * Is at least one entry group open?
     */
    public get notAllCollapsed() {
        return this.entrygroups.some( group => group.isOpen === true );
    }
}
