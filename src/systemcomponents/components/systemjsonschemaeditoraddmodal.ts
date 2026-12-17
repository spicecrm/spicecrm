/**
 * @module SystemComponents
 */
import {Component, ComponentRef, inject, output, signal, WritableSignal} from '@angular/core';
import {SystemJsonSchemaFieldTypeOptionI, SystemJsonSchemaFieldTypeT} from "../interfaces/systemcomponents.interfaces";
import {language} from "../../services/language.service";

/**
 * the field types the json schema editor offers, in the order they are listed
 */
export const JSON_SCHEMA_FIELD_TYPES: SystemJsonSchemaFieldTypeOptionI[] = [
    {value: 'text', label: 'LBL_TEXT', icon: 'text'},
    {value: 'textarea', label: 'LBL_TEXTAREA', icon: 'textarea'},
    {value: 'html', label: 'LBL_HTML', icon: 'display_rich_text'},
    {value: 'date', label: 'LBL_DATE', icon: 'date_input'},
    {value: 'time', label: 'LBL_TIME', icon: 'clock'},
    {value: 'datetime', label: 'LBL_DATE_TIME', icon: 'date_time'},
    {value: 'dropdown', label: 'LBL_DROPDOWN', icon: 'picklist_type'},
    {value: 'multiselect', label: 'LBL_MULTISELECT', icon: 'multi_picklist'},
    {value: 'relate', label: 'LBL_RELATE', icon: 'link'},
    {value: 'address', label: 'LBL_ADDRESS', icon: 'location'},
    {value: 'foreignkey', label: 'LBL_FOREIGN_KEY', icon: 'key'},
    {value: 'decimal', label: 'LBL_DECIMAL', icon: 'number_input'},
    {value: 'integer', label: 'LBL_INTEGER', icon: 'number_input'},
    {value: 'checkbox', label: 'LBL_CHECKBOX', icon: 'check'},
    {value: 'section', label: 'LBL_SECTION', icon: 'layout'},
    {value: 'table', label: 'LBL_TABLE', icon: 'table'}
];

/**
 * prompt of the json schema editor for the type of a new field
 */
@Component({
    selector: 'system-json-schema-editor-add-modal',
    templateUrl: '../templates/systemjsonschemaeditoraddmodal.html',
    standalone: false
})
export class SystemJsonSchemaEditorAddModal {

    /**
     * emits the picked field type when the prompt is confirmed
     */
    public response = output<SystemJsonSchemaFieldTypeT>();

    /**
     * the reference of the modal, set by the modal service
     */
    public self: ComponentRef<this>;

    /**
     * the picked field type
     */
    public fieldType: WritableSignal<SystemJsonSchemaFieldTypeT> = signal<SystemJsonSchemaFieldTypeT>('text');

    /**
     * the translations of the field type names
     */
    private language = inject(language);

    /**
     * the field types with their translated names, sorted alphabetically by them
     */
    public readonly fieldTypes = JSON_SCHEMA_FIELD_TYPES.map(fieldType => ({...fieldType, display: this.language.getLabel(fieldType.label)})).sort((a, b) => a.display.localeCompare(b.display));

    /**
     * hands the picked field type back and closes the prompt
     */
    public confirm(): void {
        this.response.emit(this.fieldType());
        this.close();
    }

    /**
     * closes the prompt without adding a field
     */
    public close(): void {
        this.self.destroy();
    }
}
