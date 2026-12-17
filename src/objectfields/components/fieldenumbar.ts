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
 * renders the value of the field's domain validation as a bar of one square per value in the order of the validation, filled up to the value in the color of the value, a click on a square in edit mode sets its value
 */
@Component({
    selector: 'field-enum-bar',
    templateUrl: '../templates/fieldenumbar.html',
    standalone: false
})
export class fieldEnumBar extends fieldGeneric {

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
     * the position of the current value in the validation, -1 without value
     */
    get valueIndex(): number {
        const fieldvalue = this.model.getField(this.fieldname);
        return this.options.findIndex(option => option.value == fieldvalue);
    }

    /**
     * the color of the bar: fieldconfig.barcolor when set, else the color of the current value, the brand color for a value without color, neutral without value
     */
    get barColor(): string {
        const index = this.valueIndex;
        if (index < 0) return 'var(--slds-g-color-neutral-base-80, #c9c9c9)';
        return this.fieldconfig?.barcolor || this.options[index].color || 'var(--brand-primary)';
    }

    /**
     * sets the value of the clicked square, a click on the square of the current value clears it
     * @param index
     */
    public setValue(index: number): void {
        this.model.setField(this.fieldname, index == this.valueIndex ? null : this.options[index].value);
    }
}
