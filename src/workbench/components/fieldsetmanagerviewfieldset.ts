import {ChangeDetectionStrategy, ChangeDetectorRef, Component, inject, input, Injector} from '@angular/core';
import {takeUntilDestroyed} from '@angular/core/rxjs-interop';
import {merge} from 'rxjs';
import {FieldsetDisplayItemI} from "../interfaces/systemui.interfaces";
import {
    CdkDragDrop,
} from "@angular/cdk/drag-drop";
import {FieldsetManagerService} from "../services/fieldsetmanager.service";
import {modal} from "../../services/modal.service";
import {model} from "../../services/model.service";
import {view} from "../../services/view.service";
import {SystemInnerDropListService} from "../../systemcomponents/services/systeminnerdroplist.service";

/**
 * renders a fieldset (sub-fieldset) row with its nested fields/fieldsets in the fieldset manager tree
 */
@Component({
    selector: 'fieldset-manager-view-fieldset',
    templateUrl: '../templates/fieldsetmanagerviewfieldset.html',
    standalone: false,
    changeDetection: ChangeDetectionStrategy.OnPush
})
export class FieldsetManagerViewFieldset {
    /**
     * input of the display item
     */
    public item = input<FieldsetDisplayItemI>();
    /**
     * input of the display class for the item
     */
    public itemDisplayClass = input('slds-has-divider_bottom slds-p-vertical_x-small spice-fieldminheight');
    /**
     * input of the padding for the item
     */
    public padding = input('xx-small');

    public fieldsetManager = inject(FieldsetManagerService);
    public innerDropListsService = inject(SystemInnerDropListService);
    public model = inject(model);
    private modal = inject(modal);
    private injector = inject(Injector);
    private view = inject(view);
    private cdr = inject(ChangeDetectorRef);

    constructor() {
        // the view/edit toggle and the record lookup (fieldsetmanager.ts's openLookupModal()) both live outside this
        // subtree and only mutate the shared view/model services (plain properties/BehaviorSubjects, not @Inputs),
        // so this OnPush component is never otherwise marked dirty when either changes - nested fields' field-container
        // ultimately reads view.isEditMode()/model.data with default change detection, which is unreachable if this
        // OnPush ancestor (at any recursion depth) is never marked dirty in the first place
        merge(this.view.mode$, this.model.data$).pipe(takeUntilDestroyed()).subscribe(() => this.cdr.markForCheck());
    }

    /**
     * select the fieldset
     */
    public selectItem(e: MouseEvent) {
        e.stopPropagation();
        this.fieldsetManager.setSelectedFieldsetItem(this.item());
    }

    /**
     * customize (copy) this sub-fieldset, if allowed
     */
    public duplicateSubfieldset() {
        if (this.item().isMissingFieldset) return;

        if (this.fieldsetManager.currentFieldSet.scope == 'global' || this.item().fieldsetData.scope == 'custom') {
            this.modal.toast.sendToast('LBL_NOT_ALLOWED');
        } else {
            this.fieldsetManager.duplicateSubfieldset(this.item());
        }
    }

    /**
     * add a new fieldset item
     */
    public addItem() {
        this.modal.openModal('FieldsetManagerAddDialog', true, this.injector).subscribe(modal => {
            modal.instance.module = this.fieldsetManager.currentModule();
            modal.instance.fieldsettype = this.fieldsetManager.currentFieldSet.scope;
            modal.instance.version = this.fieldsetManager.currentFieldSet.version;
            modal.instance.package = this.fieldsetManager.currentFieldSet.package;
            modal.instance.level = this.item().level;
            modal.instance.parent = this.item().data.fieldset;
        });
    }

    /**
     * handle the drop event
     * @param event
     */
    public handleDrop(event: CdkDragDrop<FieldsetDisplayItemI, FieldsetDisplayItemI, FieldsetDisplayItemI>) {
        this.fieldsetManager.handleDrop(event);
    }

    /**
     * delete the item
     * @param e
     */
    public deleteItem(e: MouseEvent) {
        e.stopPropagation();
        this.fieldsetManager.setSelectedFieldsetItem(undefined);
        this.fieldsetManager.deleteFieldsetItem(this.item());
    }
}