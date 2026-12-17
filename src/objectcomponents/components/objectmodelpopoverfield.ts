/**
 * @module ObjectComponents
 */
import {Component, ChangeDetectionStrategy} from '@angular/core';
import {model} from '../../services/model.service';
import {view} from '../../services/view.service';

/**
 * renders one field of the record in a popover at full width, with an optional field config such as a field type or a hidden label
 */
@Component({
    templateUrl: '../templates/objectmodelpopoverfield.html',
    providers: [view],
    changeDetection: ChangeDetectionStrategy.Eager,
    standalone: false
})
export class ObjectModelPopoverField {
    public componentconfig: any = {};

    /**
     * the field config used when the component config names none, kept as one object so the field is not rebuilt on every check
     */
    private readonly defaultFieldconfig: Record<string, unknown> = {};

    constructor(
        public model: model,
        public view: view
    ) {

    }

    get hidden() {
        return this.componentconfig.hideempty && !this.model.getFieldValue(this.componentconfig.field);
    }

    get fieldname() {
        return this.componentconfig.field ? this.componentconfig.field : '';
    }

    /**
     * the field config of the field, e.g. its field type; an empty config when the component config names none
     */
    get fieldconfig(): Record<string, unknown> {
        return this.componentconfig.fieldconfig ?? this.defaultFieldconfig;
    }
}
