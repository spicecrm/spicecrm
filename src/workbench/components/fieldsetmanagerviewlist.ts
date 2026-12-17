/**
 * @module WorkbenchModule
 */
import {ChangeDetectionStrategy, ChangeDetectorRef, Component, effect, inject, OnDestroy} from '@angular/core';
import {takeUntilDestroyed} from '@angular/core/rxjs-interop';
import {CdkDragDrop} from '@angular/cdk/drag-drop';
import {FieldsetManagerService} from '../services/fieldsetmanager.service';
import {FieldsetDisplayItemI} from '../interfaces/systemui.interfaces';
import {view} from '../../services/view.service';
import {modellist} from '../../services/modellist.service';
import {SystemInnerDropListService} from '../../systemcomponents/services/systeminnerdroplist.service';
import {merge} from "rxjs";
import {language} from "../../services/language.service";

/**
 * renders the current fieldset as a real slds table - a single header row of fields, disabled whenever the
 * fieldset contains sub-fieldsets (see FieldsetManagerService.hasSubfieldsets) since this view has no way to show
 * or edit those. the header row is horizontally reorderable by drag and never resizable. the body shows the
 * module's real records, read from FieldsetManagerService's own shared modellist - left unloaded here; it's only
 * populated once the toolbar's "record" button is clicked (fieldsetmanager.ts's openLookupModal(), which resolves
 * the module and calls loadTableModule() itself). each row's field-containers follow the same view/edit mode
 * toggle as the fieldset manager's detail view
 */
@Component({
    selector: 'fieldset-manager-view-list',
    templateUrl: '../templates/fieldsetmanagerviewlist.html',
    changeDetection: ChangeDetectionStrategy.OnPush,
    standalone: false
})
export class FieldsetManagerViewList implements OnDestroy {
    /**
     * placeholder rows rendered in the table body before any data has been loaded (see the "record" button) - a
     * plain array of dummy values, only ever used for its length by the template's @for
     */
    public emptyRows = [1, 2, 3, 4, 5];

    public fieldsetManager = inject(FieldsetManagerService);
    public innerDropListsService = inject(SystemInnerDropListService);
    public language = inject(language);
    public modellist = inject(modellist);
    private view = inject(view);
    private cdr = inject(ChangeDetectorRef);

    constructor() {
        // the view already has its own field-label per column, so the body row's field-containers shouldn't
        // render their own inline label too - mirrors ObjectListItem's own reasoning for the same assignment.
        // restored on destroy since view is shared with the tree/detail view, which still wants its labels
        this.view.displayLabels = false;

        this.modellist.loadlimit = 5;

        // keeps the list's own listfields in sync with every add/remove/reorder, once a module is known
        effect(() => {
            const fields = this.fieldsetManager.currentDisplayItems();
            if (!this.modellist.module) return;

            this.modellist.listfields = fields.map(item => ({id: item.id, field: item.name, fieldconfig: item.data.fieldconfig}));
        });

        // the view/edit toggle lives outside this subtree and only mutates the shared view service, so this
        // OnPush component is never otherwise marked dirty when it changes - mirrors FieldsetManagerViewField's
        // own reasoning for the same subscription
        merge(this.view.mode$, this.modellist.listDataChanged$).pipe(takeUntilDestroyed()).subscribe(() => this.cdr.markForCheck());

        // no data is loaded here - the shared modellist only loads once the toolbar's "record" button is clicked
        // (fieldsetmanager.ts's openLookupModal()), which resolves the module and calls loadTableModule() itself
    }

    public ngOnDestroy(): void {
        this.view.displayLabels = true;
    }

    /**
     * each field's own share of the row's width - an even split, mirroring ObjectListHeader.columnWidth's fallback
     * for a field with no explicit width configured, since fieldset items carry none and this table is never
     * resizable
     */
    public columnWidth(item: FieldsetDisplayItemI): string {
        return this.fieldsetManager.viewSize() == '320px' ? undefined :
            ((item.data.fieldconfig?.width || (100 / this.fieldsetManager.currentDisplayItems().length)) + '%');
    }

    /**
     * select the given field, or deselect it if it's already selected
     * @param item
     */
    public toggleSelectItem(item: FieldsetDisplayItemI): void {
        this.fieldsetManager.setSelectedFieldsetItem(this.fieldsetManager.selectedDisplayItem() == item ? undefined : item);
    }

    /**
     * delete the given field
     * @param item
     */
    public deleteItem(item: FieldsetDisplayItemI): void {
        this.fieldsetManager.setSelectedFieldsetItem(undefined);
        this.fieldsetManager.deleteFieldsetItem(item);
    }

    /**
     * handle the drop event for the field row
     * @param event
     */
    public handleDrop(event: CdkDragDrop<FieldsetDisplayItemI, FieldsetDisplayItemI, FieldsetDisplayItemI>): void {
        this.fieldsetManager.handleDrop(event);
    }

}
