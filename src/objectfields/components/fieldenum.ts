/**
 * @module ObjectFields
 */
import {Component, ChangeDetectionStrategy} from '@angular/core';
import {model} from '../../services/model.service';
import {view} from '../../services/view.service';
import {EnumDisplayOptionArray, language} from '../../services/language.service';
import {metadata} from '../../services/metadata.service';
import {fieldGeneric} from './fieldgeneric';
import {Router} from '@angular/router';
import {DomainValidationValue} from '../../workbench/interfaces/domainmanager.interfaces';

@Component({
    selector: 'field-enum',
    templateUrl: '../templates/fieldenum.html',
    changeDetection: ChangeDetectionStrategy.Eager,
    standalone: false
})
export class fieldEnum extends fieldGeneric {

    public options: EnumDisplayOptionArray = [];

    /**
     * the value the cached validation value object has been determined for
     */
    private validationValueFor: string;

    /**
     * the cached validation value object for the current value
     */
    private cachedValidationValue: DomainValidationValue;

    constructor(public model: model, public view: view, public language: language, public metadata: metadata, public router: Router) {
        super(model, view, language, metadata, router);

        this.subscriptions.add(
            this.language.currentlanguage$.subscribe((language) => {
                this.getOptions();
            })
        );
    }

    public ngOnInit() {
        super.ngOnInit();

        this.getOptions();
    }

    /**
     * a getter for the value bound top the model
     */
    get value() {
        return this.model.getField(this.fieldname);
    }

    /**
     * a setter that returns the value to the model and triggers the validation
     *
     * @param val the new value
     */
    set value(val) {
        this.model.setField(this.fieldname, val ?? '');
    }

    /**
     * the domain validation value object for the current value, undefined if the field has no domain validation
     */
    get validationValue(): DomainValidationValue {
        if (this.validationValueFor !== this.value) {
            this.validationValueFor = this.value;
            try {
                this.cachedValidationValue = this.language.getValidationValueObject(this.model.module, this.fieldname, this.value);
            } catch (e) {
                this.cachedValidationValue = undefined;
            }
        }
        return this.cachedValidationValue;
    }

    /**
     * the side the icon is rendered on, defaults to 'left' when the value has an icon or a color defined and to 'none' otherwise
     */
    get displayIconSide(): 'left' | 'right' | 'iconOnly' | 'none' {
        if (this.fieldconfig.displayIconSide) return this.fieldconfig.displayIconSide;

        return !!this.validationValue?.icon || !!this.validationValue?.color ? 'left' : 'none';
    }

    /**
     * the icon defined for the current value with a fallback to a plain circle
     */
    get displayIcon(): string {
        return this.validationValue?.icon || 'circle';
    }

    /**
     * the color defined for the current value
     */
    get displayIconColor(): string {
        return this.validationValue?.color;
    }

    public getValue(): string {
        return this.language.getFieldDisplayOptionValue(this.model.module, this.fieldname, this.value);
    }

    public getOptions() {

        this.options = this.language.getFieldDisplayOptions(this.model.module, this.fieldname, true, this.fieldconfig.hideinactive ? false : true);

        if (this.fieldconfig.sortdirection) {
            switch (this.fieldconfig.sortdirection.toLowerCase()) {
                case 'desc':
                    this.options.sort((a,b) => a.display.toLowerCase() < b.display.toLowerCase() ? 1 : -1);
                    break;
                case 'asc':
                    this.options.sort((a,b) => a.display.toLowerCase() > b.display.toLowerCase() ? 1 : -1);
            }
        }
    }
}
