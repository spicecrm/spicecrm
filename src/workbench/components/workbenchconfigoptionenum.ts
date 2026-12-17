/**
 * @module WorkbenchModule
 */
import {Component, ChangeDetectionStrategy} from '@angular/core';
import {view} from '../../services/view.service';

/**
 * workbench config option that renders a select box with the allowed values stored as a json array in the option schema
 * falls back to a plain text input if the schema does not hold a parseable array
 */
@Component({
    selector: 'workbench-config-option-enum',
    templateUrl: '../templates/workbenchconfigoptionenum.html',
    changeDetection: ChangeDetectionStrategy.Eager,
    standalone: false
})
export class WorkbenchConfigOptionEnum {

    /**
     * the config values passed from the parent
     */
    public configValues: any = {};

    /**
     * the option passed from the parent
     */
    public option: any = {};

    constructor(public view: view) {
    }

    /**
     * the allowed values from the option schema, or null if the schema is not a parseable array
     */
    get enumValues(): any[] {
        let schema = this.option.schema;
        if (typeof schema === 'string') {
            try {
                schema = JSON.parse(schema);
            } catch (e) {
                return null;
            }
        }
        return Array.isArray(schema) ? schema : null;
    }
}
