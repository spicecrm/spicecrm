/**
 * @module WorkbenchModule
 */
import {
    ChangeDetectionStrategy, Component, DestroyRef, inject, Injector, model as angularModel, computed} from '@angular/core';
import {takeUntilDestroyed} from '@angular/core/rxjs-interop';

import {backend} from '../../services/backend.service';
import {toast} from '../../services/toast.service';
import {metadata} from '../../services/metadata.service';
import {language} from '../../services/language.service';
import {modal} from '../../services/modal.service';
import {view} from "../../services/view.service";
import {FieldsetDisplayItemI} from "../interfaces/systemui.interfaces";
import {model} from "../../services/model.service";
import {ObjectModalModuleLookup} from "../../objectcomponents/components/objectmodalmodulelookup";
import {switchMap, take, tap} from "rxjs/operators";
import {of} from "rxjs";
import {
    CdkDragDrop,
} from "@angular/cdk/drag-drop";
import {layout} from "../../services/layout.service";
import {ChangeTrackerService} from "../services/changetracker.service";
import {FieldsetManagerService} from "../services/fieldsetmanager.service";
import {SystemInnerDropListService} from "../../systemcomponents/services/systeminnerdroplist.service";
import {Clipboard} from "@angular/cdk/clipboard";
import {modellist} from "../../services/modellist.service";

/**
 * admin UI for configuring a module's fieldsets and their nested fields/subfieldsets via drag-and-drop
 */
@Component({
    selector: 'fieldset-manager',
    templateUrl: '../templates/fieldsetmanager.html',
    providers: [view, model, modellist, FieldsetManagerService, ChangeTrackerService, SystemInnerDropListService],
    changeDetection: ChangeDetectionStrategy.OnPush,
    standalone: false
})
export class FieldsetManager {
    /**
     * search term for the fieldDefList
     */
    public fieldSearchTerm = angularModel<string>();

    /**
     * whether the toolbar's fieldset add/copy/edit buttons are enabled
     */
    public allowBarButtons: boolean = true;
    /**
     * the field definitions of the current module available to add to a fieldset
     */
    public fieldDefList: {id: string; name: string}[] = [];

    /**
     * computed fieldDefList filtered by search term
     */
    public filteredFieldDefList = computed(() => {
        const searchTerm = this.fieldSearchTerm();

        if (!searchTerm) return this.fieldDefList;

        return this.fieldDefList.filter(
            field => field.id.includes(this.fieldSearchTerm()) || field.name.includes(this.fieldSearchTerm())
        );
    });

    public backend = inject(backend);
    public metadata = inject(metadata);
    public language = inject(language);
    public toast = inject(toast);
    public view = inject(view);
    public modal = inject(modal);
    public model = inject(model);
    public fieldsetManagerService = inject(FieldsetManagerService);
    public tracker = inject(ChangeTrackerService);
    public layout = inject(layout);
    public innerDropListsService = inject(SystemInnerDropListService);
    private clipboard = inject(Clipboard);
    private injector = inject(Injector);
    private destroyRef = inject(DestroyRef);

    constructor() {
        this.view.displayLinks = true;
        this.view.isEditable = true;
        this.loadFieldDefList();
    }

    /**
     * @return FieldsetI the current fieldset
     */
    get currentFieldSet() {
        return this.fieldsetManagerService.currentFieldSet;
    }

    /**
     * set the current fieldset
     */
    set currentFieldSet(value) {
        this.fieldsetManagerService.currentFieldSet = value;
    }

    /**
     * @return string the current module
     */
    get currentModule() {
        return this.fieldsetManagerService.currentModule();
    }

    /**
     * set the current module and reload its field definitions
     */
    set currentModule(value) {
        this.fieldsetManagerService.currentModule.set(value);
        this.model.reset();
        this.model.module = value;
        this.loadFieldDefList();
    }

    /**
     * the fieldsets loaded from the database, keyed by id
     */
    get fieldsets() {
        return this.fieldsetManagerService.fieldsets;
    }

    /**
     * the fieldset dropdown options for the current module
     */
    get fieldsetsOptions() {
        return this.fieldsetManagerService.fieldsetsOptions();
    }

    /**
     * open the lookup modal - in table view mode this resolves the module and loads it directly into the shared
     * modellist (there's no single record to preview against a whole table, see FieldsetManagerViewList); in the
     * detail view it resolves the module then opens the record lookup itself, loading the chosen record into model
     */
    public openLookupModal(): void {

        const isTableView = this.fieldsetManagerService.tableViewMode();

        this.fieldsetManagerService.resolveModule().pipe(
            switchMap(module => isTableView ? of(module).pipe(tap(m => {
                this.fieldsetManagerService.loadTableModule(m);
                this.model.module = module;
                }
            )) : this.openRecordLookup(module)),
            takeUntilDestroyed(this.destroyRef)
        ).subscribe();
    }

    /**
     * open the record lookup modal for the given module and load the chosen record into the shared model - the
     * detail view's own preview data source
     * @param module
     */
    private openRecordLookup(module: string) {
        return this.modal.openStaticModal(ObjectModalModuleLookup).pipe(
            switchMap(modalRef => {
                modalRef.instance.module = module;

                return modalRef.instance.selectedItems.pipe(
                    take(1),
                    tap(items => {
                        this.model.id = items[0].id;
                        this.model.module = module;
                        this.model.setData(items[0]);
                    })
                );
            })
        );
    }

    /**
     * toggle show view fieldset names
     */
    public toggleShowViewFieldsetNames() {
        this.fieldsetManagerService.showViewFieldsetNames.update(v => !v);
    }

    /**
     * add a new fieldset item
     * @param parent
     * @param level
     */
    public addItem(parent = '', level: number = 0) {
        this.modal.openModal('FieldsetManagerAddDialog', true, this.injector).subscribe(modal => {
            modal.instance.module = this.currentModule;
            modal.instance.fieldsettype = this.currentFieldSet.scope;
            modal.instance.version = this.currentFieldSet.version;
            modal.instance.package = this.currentFieldSet.package;
            modal.instance.level = level;
            modal.instance.parent = parent ? parent : this.currentFieldSet.id;

            // table view mode never shows or adds sub-fieldsets - see FieldsetManagerViewList
            if (this.fieldsetManagerService.tableViewMode()) {
                modal.instance.hasFixedAddType.set(true);
                modal.instance.addType = 'field';
            }
        });
    }

    /**
     * apply an inline rename of the current fieldset's name, also updating its dropdown entry to match
     * @param name
     */
    public onFieldsetNameChange(name: string): void {
        this.currentFieldSet.name = name;

        const option = this.fieldsetsOptions[this.currentFieldSet.scope]?.find(o => o.id == this.currentFieldSet.id);
        if (option) option.name = name;
    }

    /**
     * copy the current fieldset's id to the clipboard
     */
    public copyIdToClipboard(): void {
        this.clipboard.copy(this.currentFieldSet.id);
        this.toast.sendToast('LBL_COPIED_TO_CLIPBOARD', 'info');
    }

    /**
     * persist every pending change - fieldsetManager.save() is cold and only fires its request(s) once subscribed
     */
    public save(): void {
        this.fieldsetManagerService.save().subscribe();
    }

    /**
     * confirm and delete the current fieldset and all its items
     */
    public deleteFieldset(): void {
        this.modal.confirmDeleteRecord().subscribe(confirmed => {
            if (!confirmed) return;
            this.fieldsetManagerService.deleteFieldset();
        });
    }

    /**
     * reset current selection/tracking and rebuild the fieldset dropdown options for the new module
     */
    public onModuleChange() {
        this.fieldsetManagerService.onModuleChange();
    }

    /**
     * load the field def list
     * @private
     */
    private loadFieldDefList() {

        this.tracker.reset();
        const fields = this.metadata.getModuleFields(this.currentModule);
        this.fieldDefList = Object.values(fields).map((field: any) => ({
            id: field.name,
            name: this.language.getFieldDisplayName(this.currentModule, field.name)
        }));

        this.fieldDefList.sort((a, b) => this.language.getFieldDisplayName(this.currentModule, a.name).toLowerCase() > this.language.getFieldDisplayName(this.currentModule, b.name).toLowerCase() ? 1 : -1);
    }

    /**
     * handle the drop event
     * @param event
     */
    public handleDrop(event: CdkDragDrop<FieldsetDisplayItemI, FieldsetDisplayItemI, FieldsetDisplayItemI>) {
        this.fieldsetManagerService.handleDrop(event);
    }
}
