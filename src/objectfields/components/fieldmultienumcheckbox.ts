/**
 * @module ObjectFields
 */
import {Component, inject, input, ChangeDetectionStrategy} from '@angular/core';
import {model} from '../../services/model.service';
import {view} from '../../services/view.service';
import {language} from '../../services/language.service';
import {metadata} from '../../services/metadata.service';

/**
 * renders one checkbox for a single option of a multienum field and toggles that option in the field value
 */
@Component({
    selector: 'field-multienum-checkbox',
    templateUrl: '../templates/fieldmultienumcheckbox.html',
    changeDetection: ChangeDetectionStrategy.Eager,
    standalone: false
})
export class fieldMultienumCheckBox {

    /**
     * the name of the multienum field this checkbox writes to
     */
    public fieldname = input<string>('');

    /**
     * the option this checkbox represents
     */
    public option = input<{value: string, display: string}>({value: '', display: ''});

    /**
     * renders the checkbox read only
     */
    public disabled = input<boolean>(false);

    /**
     * the model holding the record with the multienum field
     */
    public model = inject(model);

    /**
     * the view the field is rendered in
     */
    public view = inject(view);

    /**
     * resolves the domain validation options of the field
     */
    public language = inject(language);

    /**
     * the metadata service
     */
    public metadata = inject(metadata);

    /**
     * the values currently set in the field, decoded from the multienum ^value^,^value^ format
     */
    public getValueArray(): string[] {
        let value: string = this.model.getField(this.fieldname()) ?? '';

        // strip the leading and trailing ^ if there is any
        if (value.substring(0, 1) == '^') value = value.substring(1, value.length - 1);

        return value === '' ? [] : value.split('^,^'); // ''.split('^,^') would return [''], not []
    }

    /**
     * all values defined in the domain validation of the field, inactive ones included
     */
    public getValidValues(): string[] {
        return this.language.getFieldDisplayOptions(this.model.module, this.fieldname(), true, true).map(option => option.value);
    }

    /**
     * true if the option of this checkbox is contained in the field value
     */
    get checked(): boolean {
        let fieldValue: string = this.model.getField(this.fieldname());

        if (!fieldValue) return false;

        return fieldValue == this.option().value || fieldValue.indexOf('^' + this.option().value + '^') > -1;
    }

    /**
     * toggles the option of this checkbox in the field value and drops any value that is not defined in the domain validation of the field, so no undefined value gets saved
     */
    set checked(value: boolean) {

        let valArray = this.getValueArray();
        let validValues = this.getValidValues();

        // an empty list means the domain validation could not be resolved - do not wipe the value in that case
        if (validValues.length > 0) valArray = valArray.filter(val => validValues.indexOf(val) > -1);

        let valIndex = valArray.indexOf(this.option().value);
        if (valIndex === -1) {
            valArray.push(this.option().value);
        } else {
            valArray.splice(valIndex, 1);
        }

        this.model.setField(this.fieldname(), valArray.map(val => `^${val}^`).join(','));
    }
}
