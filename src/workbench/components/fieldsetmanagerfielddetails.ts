/**
 * @module WorkbenchModule
 */
import {ChangeDetectionStrategy, Component, computed, inject, Signal} from '@angular/core';
import {metadata} from '../../services/metadata.service';
import {view} from '../../services/view.service';
import {FieldsetItemI} from "../interfaces/systemui.interfaces";
import {FieldsetManagerService} from "../services/fieldsetmanager.service";

/**
 * detail form for editing the currently selected field within the fieldset manager tree
 */
@Component({
    selector: 'fieldsetmanager-field-details',
    templateUrl: '../templates/fieldsetmanagerfielddetails.html',
    providers: [view],
    standalone: false,
    changeDetection: ChangeDetectionStrategy.OnPush
})
export class FieldsetManagerFieldDetails {

    public metadata = inject(metadata);
    public fieldsetManager = inject(FieldsetManagerService);
    public view = inject(view);

    /**
     * the item data - a live tracked record, editing any of its top-level properties is tracked automatically
     */
    public itemData: Signal<FieldsetItemI> = this.fieldsetManager.selectedItemData;

    /**
     * the field types available for the selected field's module
     */
    public fieldtypes: string[] = [];

    /**
     * fieldconfig as a trackable draft, since it's nested inside itemData and must be replaced wholesale on edit
     */
    public fieldConfig = computed(() => this.fieldsetManager.generateTrackableItem<any>(this.itemData(), 'fieldconfig'));

    /**
     * the component selector rendering a preview of the field, resolved from its field type
     */
    public component: Signal<string> = computed(() =>
        this.metadata.getFieldTypeComponent(this.fieldConfig().fieldtype)
    );

    constructor() {
        this.view.setEditMode();
        this.fieldtypes = this.metadata.getFieldTypes();
        this.fieldtypes.sort();
        this.fieldtypes.unshift('');
    }

    /**
     * replace the field's fieldconfig wholesale with a fresh config for the newly selected field type
     * @param fieldType
     */
    public selectFieldType(fieldType: string) {
        this.itemData().fieldconfig = {fieldtype: fieldType};
    }
}
