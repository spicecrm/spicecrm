/**
 * @module ObjectFields
 */
import {Component, ChangeDetectionStrategy, OnInit} from '@angular/core';
import {model} from '../../services/model.service';
import {view} from '../../services/view.service';
import {language} from '../../services/language.service';
import {metadata} from '../../services/metadata.service';
import {Router} from '@angular/router';
import {fieldGeneric} from "./fieldgeneric";

/**
 * the shared empty object of a json field without value, a stable reference so the ngModel binding does not see a new value on every change detection
 */
const EMPTY_OBJECT_VALUE: {[property: string]: unknown} = Object.freeze({});

/**
 * renders a json field as formatted json, or with system-json-object as inputs per property of the object json schema configured in fieldconfig.schema_id
 */
@Component({
    selector: 'field-json',
    templateUrl: '../templates/fieldjson.html',
    changeDetection: ChangeDetectionStrategy.Eager,
    standalone: false
})
export class fieldJson extends fieldGeneric implements OnInit {

    /**
     * the configured object json schema, undefined when no schema or no object schema is configured
     */
    public schemaDefinition: {type: string, properties: {[property: string]: {[keyword: string]: unknown}}};

    constructor(public model: model, public view: view, public language: language, public metadata: metadata, public router: Router) {
        super(model, view, language, metadata, router);
    }

    /**
     * load the configured json schema
     */
    public ngOnInit(): void {
        super.ngOnInit();
        this.schemaDefinition = this.configurationService.getObjectJsonSchemaDefinition(this.fieldconfig.schema_id);
    }

    /**
     * a getter for the value bound top the model
     */
    get value(): string {
        const fromModel: string | object = this.model.getField(this.fieldname);
        if (fromModel === null || fromModel === undefined) return '';
        if (typeof fromModel !== 'string') return JSON.stringify(fromModel, null, '\t');
        try {
            return JSON.stringify(JSON.parse(fromModel), null, '\t');
        } catch (e) {
            return fromModel;
        }
    }

    /**
     * a setter that returns the value to the model and triggers the validation
     *
     * @param val the new value
     */
    set value(val) {
        let error = false;
        try {
            const jsonString = JSON.stringify( val );
        } catch(e)
        {
            error = true;
            this.setValid(false);
        }
        if ( !error ) {
            this.model.setField(this.fieldname, val);
        }
    }

    /**
     * the json object of the field held by the model, the shared empty object while the field is not set
     */
    get objectValue(): {[property: string]: unknown} {
        const fromModel: unknown = this.model.getField(this.fieldname);
        return fromModel && typeof fromModel == 'object' ? fromModel as {[property: string]: unknown} : EMPTY_OBJECT_VALUE;
    }

    /**
     * set the json object edited by system-json-object on the model
     * @param objectValue
     */
    public setObjectValue(objectValue: {[property: string]: unknown}): void {
        this.model.setField(this.fieldname, objectValue);
    }

    /**
     * sets an error message on the field
     *
     * @param msg the message
     */
    public setFieldError(msg): boolean {
        return this.model.setFieldMessage('error', msg, this.fieldname, this.fieldid);
    }

    /**
     * clear the field error status
     */
    public clearFieldError(): boolean {
        return this.model.resetFieldMessages(this.fieldname, 'error', this.fieldid);
    }

    /**
     * set the field to invalid, tied to the emitter on the system-date
     *
     * @param valid
     */
    public setValid(valid){
        if(!valid){
            this.setFieldError(this.language.getLabel('LBL_INPUT_INVALID'));
        } else {
            this.clearFieldError();
        }
    }
}
