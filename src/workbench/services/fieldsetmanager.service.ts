import {ComponentRef, computed, inject, Injectable, Injector, Signal, signal, WritableSignal} from '@angular/core';
import {outputToObservable} from '@angular/core/rxjs-interop';
import {modal} from "../../services/modal.service";
import {backend} from "../../services/backend.service";
import {metadata} from "../../services/metadata.service";
import {modellist} from "../../services/modellist.service";
import {FieldsetDisplayItemI, FieldsetI, FieldsetItemI} from "../interfaces/systemui.interfaces";
import {FieldsetManagerCopyDialog} from "../components/fieldsetmanagercopydialog";
import {FieldsetManagerCreateFieldsetModal} from "../components/fieldsetmanagercreatefieldsetmodal";
import {SystemSelectModuleModal} from "../../systemcomponents/components/systemselectmodulemodal";
import {toast} from "../../services/toast.service";
import {configurationService} from "../../services/configuration.service";
import {ChangeTrackerService} from "./changetracker.service";
import {forkJoin, Observable, of} from "rxjs";
import {catchError, filter, map, switchMap, tap} from "rxjs/operators";
import {
    CdkDragDrop,
    copyArrayItem
} from "@angular/cdk/drag-drop";
import {SystemInnerDropListService} from "../../systemcomponents/services/systeminnerdroplist.service";
import {modelutilities} from "../../services/modelutilities.service";
import {FieldsetManagerAddDialog} from "../components/fieldsetmanageradddialog";
import {ChangeReport} from "../interfaces/workbench.interfaces";

@Injectable()
export class FieldsetManagerService {
    /**
     * holds the edit mode
     */
    public editMode: 'all' | 'custom' | 'none' = 'custom';
    /**
     * flag for active change request
     */
    public crActive: boolean = false;
    /**
     * true if the system requires an active change request to edit
     */
    public isChangeRequestRequired: boolean = false;
    /**
     * current module
     */
    public currentModule = signal('*');
    /**
     * current fieldset
     */
    public _currentFieldSet: WritableSignal<FieldsetI> = signal(undefined);
    /**
     * current fieldset items
     */
    public currentDisplayItems = computed(() => {
        const allItems = this.tracker.data<FieldsetItemI>('fieldsetItems')();
        const fieldsets = this.tracker.data<FieldsetI>('fieldsets')();

        if (!fieldsets || !allItems || !this.currentFieldSet) return [];

        return this.generateDisplayItems(this.currentFieldSet.id, allItems, fieldsets, 0, this.currentFieldSet.scope);
    });
    /**
     * the root list's own display-item wrapper, in the same {id, data, items} shape every nested fieldset's own
     * display item already has (see generateDisplayItem()) - so getContainerDataFromDrop() can read every drop
     * list's cdkDropListData uniformly, root or nested, without special-casing which one is the root
     */
    public rootDisplayItem: Signal<FieldsetDisplayItemI> = computed(() => {
        if (!this.currentFieldSet) return undefined;

        return {
            id: '0',
            level: 0,
            type: 'fieldset',
            fieldset: this.currentFieldSet.id,
            name: this.currentFieldSet.name,
            data: {...this.currentFieldSet, fieldset: this.currentFieldSet.id} as any,
            fieldsetData: this.currentFieldSet,
            customModeGlobalField: false,
            items: this.currentDisplayItems()
        };
    });
    /**
     * true if the current fieldset directly contains any sub-fieldset - tableViewMode has no way to show or edit
     * those (it renders a single flat table of fields), so its toggle button is disabled while this is true
     */
    public hasSubfieldsets: Signal<boolean> = computed(() => this.currentDisplayItems().some(item => item.type == 'fieldset'));
    /**
     * the modellist backing tableViewMode's own table (see FieldsetManagerViewList) - shared with the detail
     * view's "record" button (fieldsetmanager.ts's openLookupModal()), so it can set modellist.module directly for
     * a wildcard ('*') fieldset too
     */
    public modellist = inject(modellist);
    /**
     * holds the fieldsets from the database
     */
    public fieldsets: {[key: string]: FieldsetI};
    /**
     * holds the global fieldset items from the database
     */
    public fieldsetItems: {[key: string]: FieldsetItemI};
    /**
     * selected fieldset item
     */
    public selectedDisplayItem: WritableSignal<FieldsetDisplayItemI> = signal(undefined);
    /**
     * the selected item as a live trackable record - editing any of its top-level properties is tracked
     * automatically, ready for two-way binding in the detail form.
     * uses `equal: () => false` because the tracker deliberately keeps a record's object identity stable across
     * edits (including undo/redo) - without it, an edit made elsewhere (e.g. via undo) would recompute this find()
     * to the exact same reference, and Angular would treat the output as unchanged and skip re-rendering anything
     * bound to it.
     * @private
     */
    public selectedItemData: Signal<FieldsetItemI> = computed(() => {
        const selectedDisplayItem = this.selectedDisplayItem();

        if (!selectedDisplayItem) return undefined;

        const items = this.tracker.data<FieldsetItemI>('fieldsetItems')();

        return items.find(item => item.id == selectedDisplayItem.id);
    }, {equal: () => false});
    /**
     * fieldset dropdown options
     */
    public fieldsetsOptions = signal({
        global: [],
        custom: []
    });
    /**
     * show/hide fieldset names in the view
     */
    public showViewFieldsetNames = signal(true);
    /**
     * show add panel flag
     */
    public showAddPanel = signal(false);
    /**
     * true renders the current fieldset as a flat, horizontally-reorderable row of fields (see
     * FieldsetManagerViewList) instead of the nested fieldset/field tree - sub-fieldsets are never shown or
     * addable in this mode, only fields (flattened via currentFlatFields())
     */
    public tableViewMode = signal(false);
    /**
     * set based on the edit mode scope
     */
    public canEdit = signal(false);
    /**
     * default view size is desktop
     */
    public viewSize = signal('100%');

    private modal = inject(modal);
    private backend = inject(backend);
    private metadata = inject(metadata);
    private toast = inject(toast);
    private configurationService = inject(configurationService);
    private tracker = inject(ChangeTrackerService);
    private innerDropListsService = inject(SystemInnerDropListService);
    private modelutilities = inject(modelutilities);
    private injector = inject(Injector);

    constructor() {
        this.setWorkbenchEditMode();
        this.loadFieldsets();
    }

    /**
     * the fieldsets currently tracked for the active fieldset (live tracked records)
     */
    get currentFieldsets() {
        return this.tracker.data<FieldsetI>('fieldsets')();
    }

    /**
     * set the current fieldset, tracking its own record and item subtree - inline header edits write through to the tracked copy
     * @param fieldset
     */
    set currentFieldSet(fieldset: FieldsetI) {
        this.tracker.reset();

        if (fieldset) {
            const {items, fieldsets} = this.getAllFieldsetItemsAndSubitems(fieldset.id);
            this.tracker.init('fieldsetItems', items);
            this.tracker.init('fieldsets', [...fieldsets, fieldset]);
        }

        this._currentFieldSet.set(fieldset ? this.currentFieldsets.find(f => f.id == fieldset.id) : undefined);

        this.setViewServiceEditMode();
        this.tableViewMode.set(false);
    }

    /**
     * @return FieldsetI the current fieldset
     */
    get currentFieldSet(): FieldsetI {
        return this._currentFieldSet();
    }

    /**
     * resolve the module to use: the fieldset's own module if it's concrete, otherwise prompts via the module
     * selector modal - shared by the detail view's "record" button (fieldsetmanager.ts's openLookupModal()) and
     * tableViewMode's own table (FieldsetManagerViewList) so both prompt the same way for a wildcard ('*') fieldset
     */
    public resolveModule(): Observable<string> {
        if (this.currentModule() != '*') return of(this.currentModule());

        return this.modal.openStaticModal(SystemSelectModuleModal, true, this.injector).pipe(
            switchMap(modalRef => {
                modalRef.instance.modules = this.metadata.getModules().sort();
                return modalRef.instance.module$;
            })
        );
    }

    /**
     * (re)initialize the shared modellist for the given module and load its list data - tableViewMode's own data
     * source, also reachable from the toolbar's "record" button while in table view. a no-op once modellist is
     * already initialized for that same module
     * @param module
     */
    public loadTableModule(module: string): void {
        if (!module || module == this.modellist.module) return;

        this.modellist.initialize(module);
        this.modellist.listfields = this.currentDisplayItems().map(item => ({id: item.id, field: item.name, fieldconfig: item.data.fieldconfig}));
        this.modellist.getListData().subscribe();
    }

    /**
     * open the create-fieldset modal, warning first if there are unsaved changes, then save the new fieldset and switch to it
     */
    public createFieldset(): void {
        const newFieldset: FieldsetI = {
            id: this.modelutilities.generateGuid(),
            name: '',
            scope: 'custom',
            module: this.currentModule(),
            package: '',
            version: '',
        };

        this.modal.openStaticModal(FieldsetManagerCreateFieldsetModal, true, this.injector).pipe(
            switchMap(modalRef => {
                modalRef.instance.fieldset = newFieldset;
                return outputToObservable(modalRef.instance.response);
            })
        ).subscribe((fieldset) => {
            this.notifyExistingChanges().then(() => {

                this.tracker.reset();
                this.tracker.init('fieldsetItems', []);
                this.tracker.init('fieldsets', []);
                this.tracker.addItem('fieldsets', fieldset);

                this.save().subscribe(() => this.currentFieldSet = this.fieldsets[fieldset.id]);
            });
        });
    }

    /**
     * add untracked sub fieldset with its items to the change service to be tracked from now on
     * @param id
     */
    public addUntrackedSubFieldsetWithItems(id: string) {
        const fieldset = this.fieldsets[id];
        const {items, fieldsets} = this.getAllFieldsetItemsAndSubitems(id);
        this.tracker.addUntracked('fieldsetItems', items);
        this.tracker.addUntracked('fieldsets', [...fieldsets, fieldset]);
    }

    /**
     * get all related items to the current fieldset
     * @param id
     * @private
     */
    private getAllFieldsetItemsAndSubitems(id: string) {

        const data = {items: [], fieldsets: []};

        if (!id) return data;

        Object.values(this.fieldsetItems).forEach(item => {
            if (item.fieldset_id !== id) return;

            data.items.push(item);

            if (!!item.fieldset) {
                // the sub-fieldset an item points to may have been deleted elsewhere (dangling reference) - skip
                // it rather than pushing undefined into the returned fieldsets array
                const subFieldset = this.fieldsets[item.fieldset];
                if (!subFieldset) return;

                data.fieldsets.push(subFieldset);

                const nestedData = this.getAllFieldsetItemsAndSubitems(item.fieldset);
                data.items.push(...nestedData.items);
                data.fieldsets.push(...nestedData.fieldsets);
            }

        });

        return data;
    }

    /**
     * persists every pending change across fieldsets, fieldsetItems to the backend, first warning about and
     * stripping out any item left pointing at a fieldset that no longer exists (see findDanglingFieldsetItems()).
     * returns cold - the request(s) only fire once something subscribes, and the emission signals
     * this.fieldsets/this.fieldsetItems already reflect the persisted state, so callers can chain follow-up work
     * (e.g. switching to a just-created fieldset) with subscribe() instead of passing in a callback
     */
    public save(): Observable<void> {

        const danglingItems = this.findDanglingFieldsetItems();

        if (!danglingItems.length) return this.persistChanges();

        return this.modal.confirm('MSG_FIELDSET_ITEMS_REFER_TO_DELETED_FIELDSET', 'MSG_FIELDSET_ITEMS_REFER_TO_DELETED_FIELDSET', 'warning').pipe(
            switchMap(confirmed => {
                if (!confirmed) return of(undefined);

                danglingItems.forEach(item => this.tracker.removeItem('fieldsetItems', item.id));

                return this.persistChanges();
            })
        );
    }

    /**
     * every currently tracked fieldset item whose data.fieldset points at a sub-fieldset id no longer present among
     * the currently tracked fieldsets (its sub-fieldset was deleted elsewhere in this session, or was already
     * missing when loaded - see getAllFieldsetItemsAndSubitems())
     * @private
     */
    private findDanglingFieldsetItems(): FieldsetItemI[] {
        const trackedFieldsetIds = new Set(this.tracker.data<FieldsetI>('fieldsets')().map(fieldset => fieldset.id));

        return this.tracker.data<FieldsetItemI>('fieldsetItems')()
            .filter(item => !!item.fieldset && !trackedFieldsetIds.has(item.fieldset));
    }

    /**
     * builds and sends the actual save request(s) for every pending change, then applies the result - split out of
     * save() so it can run either directly or after the user confirms dropping dangling items
     * @private
     */
    private persistChanges(): Observable<void> {

        const changes: Record<string, ChangeReport<any>> = this.tracker.changes();
        const requests: Observable<any>[] = [];

        // 'modified' entries are {original, current} pairs, 'added'/'removed' entries are plain records - normalize to the current record
        const currentOf = (entry: any) => entry.current ?? entry;

        const mapModified = (arr: any[]) => arr.map(entry => {
            const record = {...currentOf(entry)};
            delete record.scope;
            return record;
        });

        const mapDeleted = (arr: any[]) => arr.map(entry => currentOf(entry).id);

        if (changes.fieldsets.modified.length > 0 || changes.fieldsets.added.length > 0
            || changes.fieldsetItems.modified.length > 0 || changes.fieldsetItems.added.length > 0) {
            const modified = {
                'sysuifieldsets': mapModified([...changes.fieldsets.modified, ...changes.fieldsets.added].filter(entry => currentOf(entry).scope == 'global')),
                'sysuicustomfieldsets': mapModified([...changes.fieldsets.modified, ...changes.fieldsets.added].filter(entry => currentOf(entry).scope == 'custom')),
                'sysuifieldsetsitems': mapModified([...changes.fieldsetItems.modified, ...changes.fieldsetItems.added].filter(entry => currentOf(entry).scope == 'global')),
                'sysuicustomfieldsetsitems': mapModified([...changes.fieldsetItems.modified, ...changes.fieldsetItems.added].filter(entry => currentOf(entry).scope == 'custom'))
            };

            requests.push(this.backend.postRequest('configuration/configurator/records', null, modified));
        }

        if (changes.fieldsets.removed.length > 0 || changes.fieldsetItems.removed.length > 0) {

            const deleted = {
                'sysuifieldsets': mapDeleted(changes.fieldsets.removed.filter(entry => currentOf(entry).scope == 'global')),
                'sysuicustomfieldsets': mapDeleted(changes.fieldsets.removed.filter(entry => currentOf(entry).scope == 'custom')),
                'sysuifieldsetsitems': mapDeleted(changes.fieldsetItems.removed.filter(entry => currentOf(entry).scope == 'global')),
                'sysuicustomfieldsetsitems': mapDeleted(changes.fieldsetItems.removed.filter(entry => currentOf(entry).scope == 'custom'))
            };

            requests.push(this.backend.deleteRequest('configuration/configurator/records', deleted));
        }

        if (!requests.length) return of(undefined);

        const isLoading = this.modal.await('LBL_SAVING');

        return forkJoin(requests).pipe(
            tap(() => {
                this.applyAfterSaveChanges('fieldsets', changes);
                this.applyAfterSaveChanges('fieldsetItems', changes);

                this.tracker.commit();
                this.configurationService.reloadTaskData('fieldsets');
                this.toast.sendToast('LBL_DATA_SAVED', 'success');
                isLoading.next(true);
                isLoading.complete();
            }),
            map(() => undefined),
            catchError(err => {
                this.toast.sendToast('ERR_FAILED_TO_EXECUTE', 'error');
                isLoading.next(false);
                isLoading.complete();
                throw err;
            })
        );
    }

    /**
     * apply the changes made after save to the loaded db values
     * @param type
     * @param changes
     * @private
     */
    private applyAfterSaveChanges(type: 'fieldsets' | 'fieldsetItems', changes: Record<string, ChangeReport<FieldsetI | FieldsetItemI>>) {

        const currentOf = (entry: any) => entry.current ?? entry;

        changes[type].modified.forEach(entry => {
            const record = currentOf(entry);
            this[type][record.id] = {...record};
        });

        changes[type].added.forEach(entry => {
            const record = currentOf(entry);
            this[type][record.id] = {...record};

            // only the currently selected module's dropdown is populated - a fieldset added under a different
            // module (the copy dialog lets you pick any) must not show up in it. {id, name} matches the shape
            // built everywhere else (see onModuleChange()), and the list is kept in the same sorted order.
            if (type == 'fieldsets' && record.module == this.currentModule()) {
                this.fieldsetsOptions.update(options => ({
                    ...options,
                    [record.scope]: [...options[record.scope], {id: record.id, name: record.name}]
                        .sort((a, b) => a.name.localeCompare(b.name))
                }));
            }
        });

        changes[type].removed.forEach(entry => {
            delete this[type][currentOf(entry).id];
            if (type == 'fieldsets') {
                this.fieldsetsOptions.update(options => ({
                    ...options,
                    [entry.scope]: options[entry.scope].filter(f => f.id !== entry.id)
                }));
            }
        });

    }

    /**
     * delete the current fieldset, every fieldset nested inside it, and all their items from the backend, then
     * clear the current selection. mirrors save()'s delete branch - the ids of every affected record are batched
     * by table into a single call to the generic records endpoint, rather than relying on any per-table cascade
     */
    public deleteFieldset(): void {
        if (!this.currentFieldSet) return;

        const items = Object.values(this.fieldsetItems).filter(item => item.fieldset_id == this.currentFieldSet.id);
        const allFieldsets = [this.currentFieldSet];

        const deleted = {
            sysuifieldsets: allFieldsets.filter(f => f.scope == 'global').map(f => f.id),
            sysuicustomfieldsets: allFieldsets.filter(f => f.scope == 'custom').map(f => f.id),
            sysuifieldsetsitems: items.filter(i => i.scope == 'global').map(i => i.id),
            sysuicustomfieldsetsitems: items.filter(i => i.scope == 'custom').map(i => i.id)
        };

        const isLoading = this.modal.await('LBL_PROCESSING');

        this.backend.deleteRequest('configuration/configurator/records', deleted).subscribe({
            next: () => {

                delete this.fieldsets[this.currentFieldSet.id];

                items.forEach(i => {
                    delete this.fieldsetItems[i.id];
                });

                this.fieldsetsOptions.update(options => ({
                    ...options,
                    [this.currentFieldSet.scope]: options[this.currentFieldSet.scope].filter(f => f.id !== this.currentFieldSet.id)
                }));

                this.currentFieldSet = undefined;

                this.configurationService.reloadTaskData('fieldsets');
                this.toast.sendToast('LBL_SUCCESS', 'success');

                isLoading.next(true);
                isLoading.complete();
            },
            error: () => {
                this.toast.sendToast('ERR_FAILED_TO_EXECUTE', 'error');
                isLoading.next(false);
                isLoading.complete();
            }
        });
    }

    /**
     * set the selected fieldset item
     * @param value
     */
    public setSelectedFieldsetItem(value: FieldsetDisplayItemI) {
        if (value) {
            this.showAddPanel.set(false);
        }
        this.selectedDisplayItem.set(value);
    }

    /**
     * load all the fieldsets from the backend
     * @private
     */
    private loadFieldsets() {

        const isLoading = this.modal.await('LBL_LOADING');

        const tables = ['sysuifieldsets', 'sysuicustomfieldsets', 'sysuifieldsetsitems', 'sysuicustomfieldsetsitems'];

        this.backend.getRequest('configuration/configurator/records', {tables}).subscribe({
            next: res => {

                isLoading.next(true);
                isLoading.complete();

                this.fieldsets = {};
                this.fieldsetItems = {};

                Object.keys(res.sysuifieldsets).forEach(key => {
                    res.sysuifieldsets[key].scope = 'global';
                    this.fieldsets[key] = res.sysuifieldsets[key];
                });

                Object.keys(res.sysuicustomfieldsets).forEach(key => {
                    res.sysuicustomfieldsets[key].scope = 'custom';
                    this.fieldsets[key] = res.sysuicustomfieldsets[key];
                });

                const pushItems = (data, scope: 'custom' | 'global') => {
                    Object.keys(data).forEach(id => {
                        data[id].scope = scope;
                        data[id].fieldconfig = JSON.parse(data[id].fieldconfig || '{}');
                        if (Array.isArray(data[id].fieldconfig) && data[id].fieldconfig.length == 0) {
                            data[id].fieldconfig = {};
                        }
                        this.fieldsetItems[id] = data[id];
                    });
                };

                pushItems(res.sysuifieldsetsitems, 'global');
                pushItems(res.sysuicustomfieldsetsitems, 'custom');

                this.onModuleChange();
            },
            error: () => {
                isLoading.next(true);
                isLoading.complete();
            },
        });
    }

    /**
     * reset the current selection/tracking and rebuild the fieldset dropdown options for the current module
     */
    public onModuleChange() {
        this.currentFieldSet = undefined;
        this.tracker.init('fieldsetItems', []);
        this.setSelectedFieldsetItem(undefined);

        this.fieldsetsOptions.set({
            custom: Object.values(this.fieldsets)
                .filter(f => f.module == this.currentModule() && f.scope == 'custom')
                .sort((a, b) => a.module.localeCompare(b.module) || a.name.localeCompare(b.name))
                .map(f => ({id: f.id, name: f.name})),
            global: Object.values(this.fieldsets)
                .filter(f => f.module == this.currentModule() && f.scope == 'global')
                .sort((a, b) => a.module.localeCompare(b.module) || a.name.localeCompare(b.name))
                .map(f => ({id: f.id, name: f.name}))
        });
    }

    /**
     * generate fieldset items
     * @param fieldsetId
     * @param allItems
     * @param fieldsets
     * @param level
     * @param parentScope
     * @param parent
     */
    public generateDisplayItems(fieldsetId: string, allItems: FieldsetItemI[], fieldsets: FieldsetI[], level = 0, parentScope: 'global' | 'custom' = 'global', parent?: any): FieldsetDisplayItemI[] {

        const items: FieldsetDisplayItemI[] = [];

        const children = allItems.filter(item => item.fieldset_id === fieldsetId);

        children.forEach((item) => {

            const displayItem = this.generateDisplayItem(fieldsetId, fieldsets, level, parentScope, item);
            const viewItem = displayItem as any;

            if (!parent) {
                items.push(viewItem);
            } else {
                parent.items.push(viewItem);
                parent.items.sort((a, b) => a.data.sequence - b.data.sequence);
            }

            if (displayItem.type == 'fieldset') {
                viewItem.items = [];

                // a dangling reference (item.fieldset points at a fieldset that no longer exists) has no scope to
                // recurse with and no children to resolve - leave it as a childless placeholder item instead
                if (displayItem.isMissingFieldset) return;

                this.generateDisplayItems(
                    item.fieldset,
                    allItems,
                    fieldsets,
                    level + 1,
                    fieldsets.find(f => f.id == displayItem.data.fieldset).scope,
                    viewItem
                );
            }
        });

        return items.sort((a, b) => a.data.sequence - b.data.sequence);
    }

    /**
     * generate current fieldset item
     * @param fieldsetId
     * @param fieldsets
     * @param level
     * @param parentScope
     * @param item
     */
    public generateDisplayItem(fieldsetId: string, fieldsets: FieldsetI[], level = 0, parentScope: 'global' | 'custom' = 'global', item: FieldsetItemI): FieldsetDisplayItemI {

        const subFieldset = !item.fieldset ? undefined : fieldsets.find(f => f.id == item.fieldset);
        // an item pointing at a fieldset id that no longer resolves to a record (its sub-fieldset was deleted
        // elsewhere) - still rendered as a fieldset row, but flagged so the viewer shows a placeholder instead
        const isMissingFieldset = !!item.fieldset && !subFieldset;

        return {
            level: level + 1,
            type: (subFieldset || isMissingFieldset) ? 'fieldset' : 'field',
            fieldset: fieldsetId,
            id: item.id,
            name: subFieldset ? subFieldset.name : item.field,
            // item is already the tracker's own live proxy - referencing it directly (instead of cloning) means
            // editing it anywhere (e.g. via handleDrop below) is tracked automatically
            data: item,
            fieldsetData: subFieldset,
            isMissingFieldset,
            parentScope: !subFieldset ? undefined : parentScope,
            customModeGlobalField: !this.canEditScope(subFieldset?.scope ?? parentScope)
        };
    }

    /**
     * the SLDS grid size class for an item within its row, mirroring ObjectRecordFieldset.sizeClass - an item's
     * width defaults to 1 when unconfigured. the mobile preview (320px) always stacks items full-width, matching
     * ObjectRecordFieldset's view.size == 'small' check
     * @param item the item to size
     * @param siblings the items sharing the same row
     */
    public sizeClass(item: FieldsetDisplayItemI, siblings: FieldsetDisplayItemI[]): string {
        if (this.viewSize() == '320px') return 'slds-size_1-of-1';

        const width = (sibling: FieldsetDisplayItemI) => sibling.data.fieldconfig.width ? sibling.data.fieldconfig.width * 1 : 1;
        const numberOfColumns = siblings.reduce((sum, sibling) => sum + width(sibling), 0);

        return 'slds-size--' + width(item) + '-of-' + numberOfColumns;
    }

    /**
     * add a new fieldset and track its changes
     * @param id
     * @param name
     * @param module
     * @param scope
     * @param version
     * @param pkg
     */
    public addNewSubFieldset(id: string, name: string, module: string, scope: 'custom' | 'global', version: string, pkg: string) {

        const newFieldset: FieldsetI = {id, module, name, scope, version, package: pkg};
        this.tracker.addItem('fieldsets', newFieldset);

    }

    /**
     * add a new fieldset item and register the change in the change service - shifts every sibling already at or
     * past item's own sequence, within the same fieldset_id, out of the way first. Needed because the two callers
     * that give item a real (non-appended) sequence - FieldsetManagerAddDialog.add() and handleAddFieldDrop()
     * below - both resolve it via the drop anchor at drop time, well before this runs; without this, the new
     * item's sequence collides with whichever sibling was already there
     * @param item
     */
    public addNewFieldsetItem(item: FieldsetItemI): FieldsetItemI {

        this.tracker.data<FieldsetItemI>('fieldsetItems')()
            .filter(sibling => sibling.fieldset_id == item.fieldset_id && sibling.sequence >= item.sequence)
            .forEach(sibling => sibling.sequence++);

        return this.tracker.addItem('fieldsetItems', item);
    }

    /**
     * delete fieldset item and register the change in the history service
     * @param displayItem
     */
    public deleteFieldsetItem(displayItem: FieldsetDisplayItemI) {
        this.tracker.removeItem('fieldsetItems', displayItem.id);
    }

    /**
     * customize (copy) the current main fieldset into a new one, warning first if there are unsaved changes, then save and switch to it
     */
    public duplicateMainFieldset(): void {
        this.openCopyDialog(this.currentFieldSet).subscribe(({modalRef, copyDialogRes}) => {
            this.notifyExistingChanges().then(() => {
                modalRef.instance.close();
                this.currentFieldSet = this.fieldsets[this.currentFieldSet.id];

                let newFieldsetId: string;
                this.tracker.batch(() => newFieldsetId = this.customizeFieldset(copyDialogRes));

                this.save().subscribe(() => this.currentFieldSet = this.fieldsets[newFieldsetId]);
            });
        });
    }

    /**
     * customize (copy) a nested sub-fieldset into a new one and repoint the item at it as a pending change (not saved immediately)
     * @param subFieldsetDisplayItem the display item pointing at the sub-fieldset being copied
     */
    public duplicateSubfieldset(subFieldsetDisplayItem: FieldsetDisplayItemI): void {
        const fieldset = this.fieldsets[subFieldsetDisplayItem.data.fieldset];

        this.openCopyDialog(fieldset).subscribe(({modalRef, copyDialogRes}) => {
            modalRef.instance.close();

            this.tracker.batch(() => {
                subFieldsetDisplayItem.data.fieldset = this.customizeFieldset(copyDialogRes);
            });
        });
    }

    /**
     * open the copy dialog for the given fieldset and resolve with its ComponentRef and chosen settings once confirmed with a non-duplicate name; the caller must close it
     * @param fieldset the fieldset being copied
     * @private
     */
    private openCopyDialog(fieldset: FieldsetI): Observable<{modalRef: ComponentRef<FieldsetManagerCopyDialog>, copyDialogRes: {fieldset: FieldsetI, type: 'custom' | 'global', module: string, name: string}}> {
        return this.modal.openStaticModal(FieldsetManagerCopyDialog, true, this.injector).pipe(
            switchMap(modalRef => {
                modalRef.instance.fieldset = fieldset;

                return modalRef.instance.response.pipe(
                    filter(copyDialogRes => {
                        if (!copyDialogRes) return false;

                        if (this.checkExisting(copyDialogRes.module, copyDialogRes.type, copyDialogRes.name)) {
                            this.toast.sendAlert('Fieldset already exists!');
                            return false;
                        }

                        return true;
                    }),
                    map(copyDialogRes => ({modalRef, copyDialogRes}))
                );
            })
        );
    }

    /**
     * check fieldset by name and module and type
     * @param module
     * @param type
     * @param name
     * @private
     */
    private checkExisting(module: string, type: 'custom' | 'global', name: string) {
        return Object.values(this.fieldsets).some(f => f.module == module && f.scope == type && f.name == name);
    }

    /**
     * copies a fieldset and its items into a new tracked fieldset - callers must wrap this in a tracker.batch()
     * @private
     * @param copyDialogRes
     */
    private customizeFieldset(copyDialogRes): string {

        const newFieldsetId = this.modelutilities.generateGuid();

        const fieldset = {
            id: newFieldsetId,
            module: copyDialogRes.module,
            name: copyDialogRes.name,
            scope: copyDialogRes.type,
            version: copyDialogRes.version,
            package: copyDialogRes.package
        };

        this.tracker.addItem('fieldsets', fieldset);

        this.diffLoadedFromRaw(this.tracker.data<FieldsetItemI>('fieldsetItems')(), this.fieldsetItems)
            .filter(i => i.fieldset_id == copyDialogRes.fieldset.id)
            .forEach(item =>
                this.tracker.addItem<FieldsetItemI>('fieldsetItems', {
                    id: this.modelutilities.generateGuid(),
                    field: item.field,
                    fieldconfig: item.fieldconfig,
                    sequence: item.sequence,
                    fieldset_id: newFieldsetId,
                    fieldset: item.fieldset,
                    version: copyDialogRes.version,
                    package: copyDialogRes.package,
                    scope: copyDialogRes.type
                })
            );

        return newFieldsetId;
    }

    /**
     * merges the tracker's already-loaded records for a dataset (live, possibly still unsaved) with the raw
     * backend-loaded map for the same dataset - loaded records win, the raw map only fills in anything not
     * currently loaded. used by customizeFieldset() so a copy reflects pending edits made in the current session
     * instead of silently falling back to the last-saved snapshot
     * @param loaded the tracker's live records for the dataset
     * @param raw the raw backend-loaded map for the same dataset
     * @private
     */
    private diffLoadedFromRaw<T extends {id: string}>(loaded: T[], raw: {[key: string]: T}): T[] {
        const loadedIds = new Set(loaded.map(item => item.id));
        return [...loaded, ...Object.values(raw).filter(item => !loadedIds.has(item.id))];
    }

    /**
     * notify the user if there are any existing changes
     */
    public notifyExistingChanges(): Promise<boolean> {
        return new Promise((res, rej) => {

            if (!!this.currentFieldSet && this.tracker.changes().hasAnyChanges) {
                this.modal.confirm('LBL_ALL_CHANGES_WOULD_BE_DELETED', 'LBL_ARE_YOU_SURE').subscribe(answer => {
                    if (!answer) return rej();
                    res(true);
                });
            } else {
                res(true);
            }

        })
    }

    /**
     * load current fieldset data and its items
     * @param id
     */
    public loadCurrentFieldsetData(id: string) {
        this.setSelectedFieldsetItem(undefined);

        this.notifyExistingChanges().then(() => {

            this.currentFieldSet = !id ? undefined : this.fieldsets[id];

            if (!this.currentFieldSet) return;

            const allItems = [];

            const fieldsets = this.tracker.data<FieldsetI>('fieldsets')();

            this.generateDisplayItems(this.currentFieldSet.id, allItems, fieldsets, 0, this.currentFieldSet.scope);

        });
    }

    /**
     * set edit mode and active change request
     */
    public setWorkbenchEditMode() {

        this.editMode = this.configurationService.getCapabilityConfig('core').edit_mode ?? 'custom';
        this.isChangeRequestRequired = !!this.configurationService.getCapabilityConfig('systemdeployment').change_request_required;

        if (!this.isChangeRequestRequired) {
            this.setViewServiceEditMode();
            return;
        }

        this.backend.getRequest('module/SystemDeploymentCRs/active').subscribe(changeRequest => {
            this.crActive = !!changeRequest;
            if (!this.crActive) {
                this.toast.sendToast('LBL_ACTIVATE_CR_WARNING', 'warning', null, 3);
            }
            this.setViewServiceEditMode();
        });
    }

    /**
     * whether records of the given scope are editable under the current edit mode and change request state
     * @param scope
     */
    public canEditScope(scope: 'custom' | 'global'): boolean {
        if (this.editMode == 'none' || (this.isChangeRequestRequired && !this.crActive)) return false;
        return this.editMode == 'all' || scope == 'custom';
    }

    /**
     * set the view service edit mode based on the current fieldset scope
     */
    public setViewServiceEditMode() {

        if (!this.currentFieldSet) {
            this.canEdit.set(false);
            return;
        }

        this.canEdit.set(this.canEditScope(this.currentFieldSet.scope));
    }

    /**
     * save changes to the database
     */
    public saveChanges() {

        const isLoading = this.modal.await('LBL_SAVING');

        const postData = {
            fieldsets: {
                modified: this.tracker.changes().fieldsets.modified,
                deleted: this.tracker.changes().fieldsets.removed,
            },
            fieldsetItems: {
                modified: this.tracker.changes().fieldsetItems.modified,
                deleted: this.tracker.changes().fieldsetItems.removed,
            },
        };

        this.backend.postRequest('configuration/spiceui/core/fieldsets', {}, postData).subscribe({
            next: () => {
                isLoading.next(true);
                isLoading.complete();
                this.toast.sendToast('LBL_DATA_SAVED', 'success');
            },
            error: () => {
                this.toast.sendToast('LBL_FAILED_TO_EXECUTE', 'error');
                isLoading.next(false);
                isLoading.complete();
            }
        });
    }

    /**
     * wraps a nested field (e.g. a fieldsetItem's fieldconfig) in a draft proxy: ChangeTrackerService only tracks
     * top-level record properties, so a write to the draft is pushed back immediately as a wholesale replacement of
     * the field on its live tracked parent record, keeping the edit fully tracked (undo/redo, dirty-diffing)
     * without any manual synchronization
     * @param parent the live tracked record that owns the nested field
     * @param key the nested field's property name on parent
     */
    public generateTrackableItem<T extends object>(parent: any, key: string): T {
        return new Proxy({...parent[key]}, {
            set: (target, prop, value) => {
                if (typeof prop !== 'string') return Reflect.set(target, prop, value);

                Reflect.set(target, prop, value);
                parent[key] = {...target};

                return true;
            }
        });
    }

    /**
     * move the dragged item to the proper position
     * @param e
     */
    public handleDrop(e: CdkDragDrop<FieldsetDisplayItemI, FieldsetDisplayItemI, FieldsetDisplayItemI>) {

        if (!this.innerDropListsService.activeDropList()) return;

        const {containerData, previousContainerData} = this.getContainerDataFromDrop(e);

        if (e.previousContainer.id == 'fieldset-manager-add-new-item') {
            this.handleNewItemDrop(e, containerData);
        } else if (e.previousContainer.id == 'fieldset-manager-add-field') {
            this.handleAddFieldDrop(e, containerData);
        } else {
            // grouped into one undo/redo step - containerData.items' `.data` are live tracked proxies, so every
            // write below (fieldset_id reassignment, sequence renumbering) is picked up by the tracker automatically
            this.tracker.batch(() => {
                const draggedItem = e.item.data as FieldsetDisplayItemI;

                if (containerData.data.fieldset != previousContainerData?.data.fieldset) {
                    draggedItem.data.fieldset_id = containerData.data.fieldset;
                }

                // removed from its source array *before* resolving the drop anchor below, so a same-array reorder
                // and a cross-array transfer resolve identically - the anchor is always looked up against items'
                // own current state, which for a same-array move is already missing the dragged item by then, so
                // no separate shift-compensation math is needed for either case
                const sourceIndex = previousContainerData.items.indexOf(draggedItem);
                if (sourceIndex > -1) previousContainerData.items.splice(sourceIndex, 1);

                containerData.items.splice(this.resolveDropIndex(containerData.items), 0, draggedItem);

                containerData.items.forEach((item, index: number) => {
                    item.data.sequence = index;
                });
            });
        }
    }

    /**
     * resolve the inner drop list service's reference-based drop anchor into a concrete splice index within items -
     * the service itself never computes or stores array indices (see SystemInnerDropListService's class doc), so
     * this lives here, in the one place that actually knows how to mutate this feature's own data
     * @param items
     * @private
     */
    private resolveDropIndex(items: FieldsetDisplayItemI[]): number {
        const anchor = this.innerDropListsService.dropAnchor();
        if (!anchor) return 0;

        const anchorIndex = items.indexOf(anchor.item);
        return anchor.position == 'start' ? Math.max(anchorIndex, 0) : anchorIndex + 1;
    }

    /**
     * get container data from drop event either the root or the inner list
     * @param e
     * @private
     */
    private getContainerDataFromDrop(e: CdkDragDrop<FieldsetDisplayItemI>): {previousContainerData: FieldsetDisplayItemI, containerData: FieldsetDisplayItemI} {

        // every drop list - root or nested - carries a uniformly {id, data, items}-shaped FieldsetDisplayItemI as
        // its own cdkDropListData (see rootDisplayItem for the root's own wrapper), so no special-casing is needed
        // here to tell which one is the root
        return {
            previousContainerData: e.previousContainer.data,
            containerData: this.innerDropListsService.activeDropList().data
        };
    }

    /**
     * handle add field drop event
     * @param e
     * @param containerData
     * @private
     */
    private handleAddFieldDrop(e: CdkDragDrop<any>, containerData: FieldsetDisplayItemI) {
        this.tracker.batch(() => {
            const item: FieldsetItemI = {
                id: this.modelutilities.generateGuid(),
                fieldset_id: containerData.data.fieldset,
                version: containerData.data.version,
                package: containerData.data.package,
                fieldconfig: {},
                sequence: this.resolveDropIndex(containerData.items),
                field: e.item.data as any,
                scope: containerData.data.scope
            };

            const trackedItem = this.addNewFieldsetItem(item);

            const viewItem = this.generateDisplayItem(containerData.data.fieldset, this.currentFieldsets, 1, containerData.data.scope, trackedItem);
            copyArrayItem([viewItem], containerData.items, 0, item.sequence);

            containerData.items.forEach((displayItem, index: number) => {
                displayItem.data.sequence = index;
            });
        });
    }

    /**
     * handle new item drop event
     * @param e
     * @param containerData
     * @private
     */
    private handleNewItemDrop(e: CdkDragDrop<any>, containerData: FieldsetDisplayItemI) {
        // get the sequence before opening the modal to make sure this happens before the end of the drop event
        const sequence = this.resolveDropIndex(containerData.items);

        this.modal.openStaticModal(FieldsetManagerAddDialog, true, this.injector).subscribe(modal => {
            modal.instance.module = this.currentModule();
            modal.instance.hasFixedAddType.set(true);
            modal.instance.addType = 'field';
            modal.instance.fieldsettype = this.currentFieldSet.scope;
            modal.instance.version = this.currentFieldSet.version;
            modal.instance.package = this.currentFieldSet.package;
            modal.instance.level = containerData.level;
            modal.instance.parent = containerData.data.fieldset;
            modal.instance.sequence = sequence;
            modal.instance.addType = e.item.data as any == 'fieldset' ? 'fieldsetadd' : 'field';
        });
    }

    /**
     * groups every change made inside fn into one undo/redo step - see ChangeTrackerService.batch(). Exposed here
     * since tracker itself is private; used by FieldsetManagerAddDialog.add(), whose own addNewSubFieldset() +
     * addNewFieldsetItem() calls need to land as one step
     * @param fn
     */
    public batch(fn: () => void): void {
        this.tracker.batch(fn);
    }
}