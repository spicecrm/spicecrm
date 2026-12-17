/**
 * @module ObjectComponents
 */
import {Component, computed, effect, inject, input, Signal} from '@angular/core';
import {model} from '../../services/model.service';
import {view} from '../../services/view.service';
import {metadata} from '../../services/metadata.service';
import {ObjectFieldsetFieldI, ObjectRelatedlistFlowEntryI} from '../interfaces/objectcomponents.interfaces';

/**
 * one record of an ObjectRelatedlistFlow as card: the fieldset as main line, a field with link in its fieldconfig opens the record, the sub fieldset as small line below it, the status as status network field, the actionset as menu
 */
@Component({
    selector: 'object-relatedlist-flow-item',
    templateUrl: '../templates/objectrelatedlistflowitem.html',
    providers: [model, view],
    standalone: false
})
export class ObjectRelatedlistFlowItem {

    /**
     * the record and its position in the flow
     */
    public entry = input.required<ObjectRelatedlistFlowEntryI>();

    /**
     * the module of the record
     */
    public module = input.required<string>();

    /**
     * the fieldset of the small line below the main line of the card
     */
    public subfieldset = input<string>('');

    /**
     * the fieldset of the main line of the card
     */
    public fieldset = input<string>('');

    /**
     * the actionset of the card menu
     */
    public actionset = input<string>('');

    /**
     * the status field of the record
     */
    public statusfield = input.required<string>();

    /**
     * the colour of an overdue record
     */
    public overdueColor = input<string>('');

    /**
     * the record, saved and deleted through the standard record handling
     */
    public model = inject(model);

    /**
     * reads the fieldset
     */
    private metadata = inject(metadata);

    /**
     * renders the status field with its status network, the transitions the network allows from the current status
     */
    public readonly statusFieldConfig: Record<string, unknown> = {fieldtype: 'statusNetwork'};

    /**
     * the fields of the small line below the main line that hold a value
     */
    public subFields: Signal<ObjectFieldsetFieldI[]> = computed(() => this.getFilledFields(this.subfieldset()));

    /**
     * the fields of the main line that hold a value
     */
    public mainFields: Signal<ObjectFieldsetFieldI[]> = computed(() => this.getFilledFields(this.fieldset()));

    /**
     * keeps the model in line with the entry
     */
    constructor() {
        inject(view).displayLabels = false;

        effect(() => {
            const data = this.entry().data;
            this.model.module = this.module();
            this.model.id = data.id as string;
            this.model.setData(data);
        });
    }

    /**
     * the fields of a fieldset without those the record holds empty, so no separator stands next to an empty field; a non-db field other than a relate is kept, its value is built from other fields
     * @param fieldset
     */
    private getFilledFields(fieldset: string): ObjectFieldsetFieldI[] {
        if (!fieldset) return [];
        const data = this.entry().data;
        const fieldDefs = this.metadata.fieldDefs[this.module()] ?? {};
        return this.metadata.getFieldSetFields(fieldset).filter(field => {
            const fieldDef = fieldDefs[field.field];
            if (fieldDef?.source == 'non-db' && fieldDef.type != 'relate') return true;
            return data[field.field] !== undefined && data[field.field] !== null && data[field.field] !== '';
        });
    }
}
