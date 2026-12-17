/**
 * @module ObjectFields
 */
import {ChangeDetectorRef, Component, inject} from '@angular/core';
import {Router} from '@angular/router';
import {model} from '../../services/model.service';
import {view} from '../../services/view.service';
import {language} from '../../services/language.service';
import {metadata} from '../../services/metadata.service';
import {fieldGeneric} from './fieldgeneric';
import {FieldEnumOptionI} from '../interfaces/objectfields.interfaces';

/**
 * renders the value of the field's domain validation as a badge in the color of the value, a click in edit mode switches to the next value
 */
@Component({
    selector: 'field-enum-badge',
    templateUrl: '../templates/fieldenumbadge.html',
    standalone: false
})
export class fieldEnumBadge extends fieldGeneric {

    /**
     * marks the field for check on changes of the value or the view mode
     */
    private changedetectorref = inject(ChangeDetectorRef);

    /**
     * the values of the field's domain validation in their order
     */
    public options: FieldEnumOptionI[] = [];

    constructor(public model: model, public view: view, public language: language, public metadata: metadata, public router: Router) {
        super(model, view, language, metadata, router);
    }

    /**
     * reads the values of the domain validation and marks the field for check on value and mode changes
     */
    public ngOnInit(): void {
        super.ngOnInit();

        const validation = this.metadata.getFieldOptions(this.model.module, this.fieldname);
        this.options = (validation ? Object.values(this.metadata.getDomainValidationValues(validation) ?? {}) : [])
            .sort((one, other) => (one.sequence ?? 0) - (other.sequence ?? 0))
            .map(value => ({value: value.enumvalue, label: value.label, color: value.color || null}));

        this.subscriptions.add(this.model.observeFieldChanges(this.fieldname).subscribe(() => this.changedetectorref.markForCheck()));
        this.subscriptions.add(this.view.mode$.subscribe(() => this.changedetectorref.markForCheck()));
    }

    /**
     * the option of the current value, a boolean value matched as 1 or 0, undefined without value
     */
    get option(): FieldEnumOptionI | undefined {
        const fieldvalue = this.model.getField(this.fieldname);
        if (fieldvalue === null || fieldvalue === undefined || fieldvalue === '') return undefined;
        const optionValue = fieldvalue === true ? '1' : fieldvalue === false ? '0' : String(fieldvalue);
        return this.options.find(option => option.value == optionValue);
    }

    /**
     * sets the value following the current one, the first value after the last one
     */
    public setNextValue(): void {
        if (this.options.length == 0) return;
        const index = this.options.indexOf(this.option);
        this.model.setField(this.fieldname, this.options[(index + 1) % this.options.length].value);
    }
}
