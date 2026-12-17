/**
 * @module AdminComponentsModule
 */
import { EventEmitter, inject, Injectable } from '@angular/core';
import { Subject, Observable, BehaviorSubject } from 'rxjs';

import {backend} from '../../services/backend.service';
import {modelutilities} from '../../services/modelutilities.service';
import {configurationService} from "../../services/configuration.service";
import {modal} from "../../services/modal.service";
import {toast} from "../../services/toast.service";
import {administration} from "./administration.service";
import {ChangeTrackerService} from "../../workbench/services/changetracker.service";

@Injectable()
/**
 * This service handles data retrieved from metadata dictionaries (simple config tables)
 * Data is retrieved, fields are mapped dynamically for display in workbench.
 * Please check sysuiadmincomponents component config for adjustments needed in form layout.
 */
export class administrationconfigurator {

    public set loading( v: boolean ) {
        this._loading = v;
        this.closable$.next( !( this.saving || this.loading || this.editing ));
    };
    public get loading(): boolean { return this._loading; }
    public _loading: boolean = false;

    public set saving( v: boolean ) {
        this._saving = v;
        this.closable$.next( !( this.saving || this.loading || this.editing ));
    };
    public get saving(): boolean { return this._saving; }
    public _saving = false;

    public set editing( v: boolean ) {
        this._editing = v;
        this.closable$.next( !( this.saving || this.loading || this.editing ));
    };
    public get editing(): boolean { return this._editing; }
    public _editing = false;

    public closable$: BehaviorSubject<boolean> = new BehaviorSubject<boolean>( !( this.saving || this.loading || this.editing ) );
    public dataChanged$ = new EventEmitter();

    public dictionary: string = '';
    public entries: any = [];
    public sorting: any = {
        field: '',
        direction: ''
    };
    public fielddefobj: any = {};

    public reloadTaskItems: string[] = [];

    public foreignkeys: any = {};

    /**
     * injected change tracker service
     */
    private tracker = inject(ChangeTrackerService);

    constructor(public backend: backend,
                public modelutilities: modelutilities,
                private configurationService: configurationService,
                private toast: toast,
                public modal: modal,
                public administration: administration
    ) {
    }


    /**
     * Load entries from selected dictionary
     * @param fielddefs Array
     */
    public loadEntries(fielddefs = []) {
        this.loading = true;
        this.backend.getRequest('configuration/configurator/byid/' + this.administration.opened_itemid).subscribe({
            next: (data) => {

                // set the foreign keys
                this.foreignkeys = data.foreignkeys;

                // traverse the fielddefs
                this.fielddefobj = {};
                for (let fielddef of fielddefs) {
                    this.fielddefobj[fielddef.name] = fielddef.type ? fielddef.type : '';
                }

                const mappedRecords = data.entries.map(entry => this.mapData(entry));
                this.tracker.init('entries', mappedRecords);

                this.entries = this.tracker.data<any>('entries')().map(record => {
                    return {
                        id: record.id,
                        mode: '',
                        data: record
                    }
                })

                this.loading = false;
            },
            error: () => {
                this.loading = false;
            }
        });
    }

    /**
     * @param record
     */
    public mapData(record) {
        for (let field in this.fielddefobj) {
            switch (this.fielddefobj[field]) {
                case 'bool':
                case 'boolean':
                    record[field] = record[field] == '1' ? true : false;
            }
        }
        return record;
    }

    /**
     * remaps a record's own fields (only the keys present on it, so this works for a partial diff too)
     * @param record
     */
    public remapData(record) {
        let newRecord = {};
        for (let field in record) {
            switch (this.fielddefobj[field]) {
                case 'bool':
                case 'boolean':
                    newRecord[field] = record[field]  == true ? '1' : '0';
                    break;
                default:
                    newRecord[field] = record[field];
                    break;
            }
        }
        return newRecord;
    }

    /**
     * builds a minimal save payload containing only the record's id plus the given changed properties
     * @param record
     * @param properties
     */
    private pickProperties(record: any, properties: string[]): any {
        let picked: any = {id: record.id};
        properties.forEach(key => picked[key] = record[key]);
        return picked;
    }

    /**
     */
    public addEntry() {
        let newId = this.modelutilities.generateGuid();
        let record = this.tracker.addItem('entries', {id: newId});
        this.entries.unshift({
            id: newId,
            mode: 'new',
            data: record
        });
        this.editing = this.isEditModeGeneral();
    }

    /**
     * reload the frontend cache for the related task item
     * @private
     */
    private reloadCache() {
        this.reloadTaskItems.forEach(key => {
            this.configurationService.reloadTaskData(key);
        })
    }

    /**
     * checks if a record can be saved
     *
     * @param id
     */
    public canSave(id){
        let report = this.tracker.changes()['entries'];
        if (!report) return false;
        return report.added.some((r: any) => r.id === id) || report.modified.some(m => (m.current as any).id === id);
    }

    /**
     * saves only the fields that actually changed since the record's baseline (or the whole record if it is
     * brand-new) - a sensitive field the read endpoint masked for display is never resubmitted unless the
     * user actually replaced it, so it can never overwrite the real stored value
     * @param id
     */
    public saveEntry(id) {
        let retSubject = new Subject();
        let entry = this.entries.find(e => e.id == id);
        let saveModal = this.modal.await('LBL_SAVING');

        let report = this.tracker.changes()['entries'];
        let addedRecord: any = report?.added.find((r: any) => r.id === id);
        let modifiedRecord = report?.modified.find(m => (m.current as any).id === id);

        let payload = addedRecord
            ? this.remapData(addedRecord)
            : modifiedRecord
                ? this.pickProperties(modifiedRecord.current, modifiedRecord.properties)
                : null;

        if (!payload) {
            entry.mode = '';
            this.editing = this.isEditModeGeneral();
            retSubject.next(true);
            return retSubject.asObservable();
        }

        this.backend.postRequest('configuration/configurator/' + this.dictionary + '/' + id, {}, {config: payload}).subscribe({
            next: (status) => {
                entry.mode = '';
                this.tracker.commit('entries');
                this.reloadCache();
                saveModal.emit(true);
                retSubject.next(true);
                this.editing = this.isEditModeGeneral();
                this.saving = false;
                this.dataChanged$.emit();
            }, error: (e) => {
                this.toast.sendToast('MSG_ERROR_SAVING_RECORD', 'error')
                saveModal.emit(true);
                retSubject.error(e);
                this.saving = false;
            }
        });

        return retSubject.asObservable();
    }

    /**
     * @param id
     */
    public deleteEntry(id) {
        this.entries.some((entry, index) => {
            if (entry.id === id) {
                this.backend.deleteRequest('configuration/configurator/' + this.dictionary + '/' + id).subscribe(status => {
                    this.tracker.removeItem('entries', id);
                    this.tracker.commit('entries');
                    this.entries.splice(index, 1);
                    this.reloadCache();
                    this.dataChanged$.emit();
                });
                return true;
            }
        });
    }

    /**
     * @param id
     */
    public setEditMode(id) {
        this.entries.some(entry => {
            if (entry.id === id) {
                entry.mode = 'edit';
                this.editing = true;
                return true;
            }
        });
    }

    /**
     * @param id
     */
    public cancelEditMode(id) {
        this.entries.some((entry, index) => {
            if (entry.id === id) {
                if (entry.mode === 'new') {
                    this.tracker.removeItem('entries', id);
                    this.entries.splice(index, 1);
                } else {
                    let report = this.tracker.changes()['entries'];
                    let modifiedRecord = report?.modified.find(m => (m.current as any).id === id);
                    if (modifiedRecord) {
                        this.tracker.batch(() => {
                            Object.keys(modifiedRecord.original).forEach(key => {
                                entry.data[key] = modifiedRecord.original[key];
                            });
                        });
                    }
                    entry.mode = '';
                }
                this.editing = this.isEditModeGeneral();
                return true;
            }
        });
    }

    /**
     * @param id
     */
    public isEditMode(id) {
        let editMode = false;
        this.entries.some(entry => {
            if (entry.id === id) {
                editMode = entry.mode === 'edit' || entry.mode === 'new';
                return true;
            }
        });
        return editMode;
    }

    /**
     * @param id
     */
    public copy(id) {
        this.entries.some(
            entry => {
                if (entry.id === id) {
                    let newId = this.modelutilities.generateGuid();
                    let clonedData = JSON.parse(JSON.stringify(entry.data));
                    clonedData.id = newId;
                    let record = this.tracker.addItem('entries', clonedData);
                    this.entries.unshift({
                        id: newId,
                        mode: 'new',
                        data: record
                    });
                    this.editing = true;
                    return true;
                }
            }
        );
    }

    /**
     * @param field
     */
    public sort(field) {
        if (this.sorting.field === field) {
            this.sorting.direction = this.sorting.direction == 'asc' ? 'desc' : 'asc';
        } else {
            this.sorting.field = field;
            this.sorting.direction = 'asc';
        }

        this.entries.sort((a, b) => {
            if (a.data[this.sorting.field] == b.data[this.sorting.field]) {
                return 0;
            }

            if (this.sorting.direction == 'asc') {
                return a.data[this.sorting.field] < b.data[this.sorting.field] ? -1 : 1;
            } else {
                return a.data[this.sorting.field] < b.data[this.sorting.field] ? 1 : -1;
            }
        });
    }

    public isEditModeGeneral(): boolean
    {
        return this.entries.some( entry => entry.mode === 'edit' || entry.mode === 'new' );
    }
}
