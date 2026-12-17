/**
 * @module ObjectFields
 */
import {Component, OnInit, signal, WritableSignal} from '@angular/core';
import {fieldGeneric} from "./fieldgeneric";
import {ObjectJsonSchemaDefinitionI} from "../../services/interfaces.service";
import {SystemJsonObject} from "../../systemcomponents/components/systemjsonobject";

/**
 * renders the data of a json_schema domain field with system-json-object, as inputs per property of the json schema whose id the record holds in the {field}_schema_id field
 */
@Component({
    selector: 'field-json-schema',
    templateUrl: '../templates/fieldjsonschema.html',
    standalone: false
})
export class fieldJSONSchema extends fieldGeneric implements OnInit {

    /**
     * the object json schema the record holds, undefined while it holds none
     */
    public schemaDefinition: WritableSignal<ObjectJsonSchemaDefinitionI | undefined> = signal<ObjectJsonSchemaDefinitionI | undefined>(undefined);

    /**
     * the data of the field as object
     */
    public data: WritableSignal<{[property: string]: unknown}> = signal<{[property: string]: unknown}>({});

    /**
     * true while the field is edited
     */
    public isEditing: WritableSignal<boolean> = signal<boolean>(false);

    /**
     * true after a validation found required properties empty, so the form marks them until the next validation
     */
    public showRequiredErrors: WritableSignal<boolean> = signal<boolean>(false);

    /**
     * the id of the json schema last resolved, so the schema is only parsed again when it changes
     */
    private schemaId: string;

    /**
     * reads the schema and the data the record holds and follows their changes
     */
    public ngOnInit(): void {
        super.ngOnInit();

        this.readRecord();
        this.isEditing.set(this.isEditMode());

        this.subscriptions.add(this.model.data$.subscribe(() => this.readRecord()));
        this.subscriptions.add(this.model.validated$.subscribe(() => this.validateRequired()));
    }

    /**
     * follows the view mode so the form switches between display and edit
     * @param mode
     */
    public handleViewModeChange(mode: string): void {
        super.handleViewModeChange(mode);
        this.isEditing.set(this.isEditMode());
        if (!this.isEditMode()) this.showRequiredErrors.set(false);
    }

    /**
     * marks the field invalid with an error message, and so the model as not valid, when required properties of the schema are empty while the record is edited
     */
    private validateRequired(): void {
        const missing: string[] = this.isEditing() && this.schemaDefinition() ? SystemJsonObject.findMissingRequired(this.schemaDefinition(), this.data()) : [];
        this.showRequiredErrors.set(missing.length > 0);
        if (!missing.length) return;

        this.model.setFieldMessage('error', this.language.getLabel('MSG_INPUT_REQUIRED') + '!', this.fieldname, 'validation');
        this.model.isValid = false;
    }

    /**
     * writes the data edited in the form to the record
     * @param data
     */
    public setData(data: {[property: string]: unknown}): void {
        this.model.setField(this.fieldname, data);
    }

    /**
     * the field holding the schema id: {field}_schema_id, or the schema_id of the fieldconfig for a field without one
     */
    private getSchemaId(): string {
        return this.model.getField(`${this.fieldname}_schema_id`) || this.fieldconfig.schema_id || '';
    }

    /**
     * takes over the schema and the data the record holds, clearing the data when the schema changes while the record is edited
     */
    private readRecord(): void {
        const schemaId = this.getSchemaId();
        if (schemaId != this.schemaId) {
            const isSchemaSwitch = this.schemaId !== undefined && this.isEditMode();
            this.schemaId = schemaId;
            this.schemaDefinition.set(this.configurationService.getObjectJsonSchemaDefinition(schemaId));

            // values of another schema do not fit the new one
            if (isSchemaSwitch && this.model.getField(this.fieldname)) this.model.setField(this.fieldname, null);
        }

        this.data.set(this.parseData(this.model.getField(this.fieldname)));
    }

    /**
     * the data as object, parsed when the record holds it as json string, an empty object while it holds none
     * @param value
     */
    private parseData(value: unknown): {[property: string]: unknown} {
        if (typeof value == 'string') {
            try {
                value = JSON.parse(value);
            } catch {
                return {};
            }
        }
        return value && typeof value == 'object' ? value as {[property: string]: unknown} : {};
    }
}
