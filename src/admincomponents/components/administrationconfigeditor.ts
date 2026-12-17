/**
 * @module AdminComponentsModule
 */
import {Component, OnInit, ChangeDetectionStrategy, inject} from '@angular/core';
import {metadata} from '../../services/metadata.service';
import {language} from '../../services/language.service';
import {backend} from '../../services/backend.service';
import {modal} from '../../services/modal.service';
import { toast } from '../../services/toast.service';
import {ChangeTrackerService} from "../../workbench/services/changetracker.service";

/**
 * a simple config editor that allows editing config settings for a specific subtree
 */
@Component({
    selector: 'administration-configeditor',
    templateUrl: '../templates/administrationconfigeditor.html',
    changeDetection: ChangeDetectionStrategy.Eager,
    standalone: false,
    providers: [
        ChangeTrackerService
    ]
})
export class AdministrationConfigEditor implements OnInit {

    /**
     * the config from the admin item in the settings
     */
    public componentconfig: any = {};

    /**
     * the id of the admin component
     */
    public admincomponentid: string = null;

    /**
     * the values that are held and set
     */
    public configvalues: any = {};

    /**
     * an indicator if the config paramaters are loading
     */
    public loading: boolean = true;

    /**
     * injected change tracker service
     */
    private tracker = inject(ChangeTrackerService);

    constructor(
        public metadata: metadata,
        public language: language,
        public backend: backend,
        public modal: modal,
        public toast: toast
    ) {

    }

    /**
     * loads the config settings
     */
    public ngOnInit() {
        this.modal.openModal('SystemLoadingModal').subscribe(modalRef => {
            this.backend.getRequest('configuration/configurator/editor/' + this.admincomponentid).subscribe(data => {
                this.tracker.init('entries', [data]);
                this.configvalues = this.tracker.data('entries')()[0];
                this.loading = false;
                modalRef.instance.self.destroy();
            });
        });

    }

    /**
     * simnple getter to return the config items
     */
    get items() {
        let items = [];

        for (let field of this.componentconfig.items) {
            if (field.hidden !== true) items.push(field);
        }

        return items;
    }

    /**
     * saves only the fields that actually changed since the record's baseline, so a sensitive field the read
     * endpoint masked for display is never resubmitted unless the user actually replaced it
     */
    public save() {

        const changes = this.tracker.changes();

        if (!changes.hasAnyChanges) {
            return;
        }

        const modifiedRecord = changes.entries.modified[0];
        const payload = this.pickProperties(modifiedRecord.current, modifiedRecord.properties);

        this.loading = true;

        this.modal.openModal('SystemLoadingModal').subscribe(modalRef => {
            modalRef.instance.messagelabel = 'LBL_SAVING_DATA';
            this.backend.postRequest('configuration/configurator/editor/' + this.admincomponentid, [], { config: payload }).subscribe(data => {
                this.loading = false;
                this.tracker.commit('entries');
                modalRef.instance.self.destroy();
            });
        });
    }

    /**
     * builds a payload containing only the given properties of a record
     * @param record
     * @param properties
     */
    private pickProperties(record: any, properties: string[]): any {
        const picked: any = {};
        properties.forEach(key => picked[key] = record[key]);
        return picked;
    }

    /**
     * Has the browser the ability to paste clipboard data?
     */
    public get canCopyPaste(): boolean {
        return !!navigator.clipboard?.readText;
    }

    /**
     * Copy configuration values to clipboard.
     */
    public copyData(): void {
        let valsToCopy = {};
        for( let item of this.componentconfig.items ) valsToCopy[item.name] = ( this.configvalues.hasOwnProperty( item.name ) ? this.configvalues[item.name] : null );
        navigator.clipboard.writeText(JSON.stringify(valsToCopy));
        this.toast.sendToast( 'Data of all fields copied to clipboard.', 'success');
    }

    /**
     * Paste configuration data from clipboard.
     */
    public pasteData(): void {
        navigator.clipboard.readText().then( textData => {
            let objectData;
            let numberPasted = 0, numberEmptied = 0;
            try {
                objectData = JSON.parse( textData );
            } catch( e ) {
                this.toast.sendToast( 'No valid configuration data found in clipboard.', 'error');
                return;
            }
            for( let item of this.componentconfig.items ) {
                if( objectData.hasOwnProperty( item.name ) ) {
                    this.configvalues[item.name] = objectData[item.name];
                    numberPasted++;
                } else {
                    this.configvalues[item.name] = null;
                    numberEmptied++;
                }
            }
            let numberUnknownValues = Object.keys( objectData ).length - numberPasted;
            let comment = '';
            comment += ( numberUnknownValues ? numberUnknownValues+' unknown values ignored. ':'' );
            comment += ( numberEmptied ? numberEmptied+' fields emptied, because no data definied. ':'' );
            this.toast.sendToast('Data pasted from clipboard successfully. ' + comment + 'Don´t forget to save data.', 'success', null, 25 );
        });
    }

    /**
     * The label for the header.
     */
    public get label() {
        return this.componentconfig.label ? this.componentconfig.label : 'LBL_EDITOR';
    }

}
