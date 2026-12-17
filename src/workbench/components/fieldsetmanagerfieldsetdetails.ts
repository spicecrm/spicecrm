/**
 * @module WorkbenchModule
 */
import {ChangeDetectionStrategy, Component, computed, inject, Signal} from '@angular/core';
import {view} from '../../services/view.service';

import {FieldsetI, FieldsetItemI} from "../interfaces/systemui.interfaces";
import {FieldsetManagerService} from "../services/fieldsetmanager.service";

/**
 * detail form for editing the currently selected sub-fieldset reference within the fieldset manager tree
 */
@Component({
    selector: 'fieldsetmanager-fieldset-details',
    templateUrl: '../templates/fieldsetmanagerfieldsetdetails.html',
    providers: [view],
    standalone: false,
    changeDetection: ChangeDetectionStrategy.OnPush
})
export class FieldsetManagerFieldsetDetails {

    public view = inject(view);
    public fieldsetManager = inject(FieldsetManagerService);

    /**
     * the item data - a live tracked record, editing any of its top-level properties is tracked automatically
     */
    public itemData: Signal<FieldsetItemI> = this.fieldsetManager.selectedItemData;

    /**
     * the fieldset the selected item belongs to - a live tracked record from the 'fieldsets' dataset.
     * uses `equal: () => false` for the same reason as selectedItemData - see FieldsetManagerService.
     */
    public fieldsetData: Signal<FieldsetI> = computed(() =>
        this.fieldsetManager.currentFieldsets.find(f => f.id == this.fieldsetManager.selectedDisplayItem().data.fieldset)
    , {equal: () => false});

    /**
     * fieldconfig as a trackable draft, since it's nested inside itemData and must be replaced wholesale on edit
     */
    public fieldConfig = computed(() => this.fieldsetManager.generateTrackableItem<any>(this.itemData(), 'fieldconfig'));
}
