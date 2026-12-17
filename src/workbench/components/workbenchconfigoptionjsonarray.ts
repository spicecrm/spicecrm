import {ChangeDetectionStrategy, Component} from '@angular/core';

/**
 * workbench config option that renders a system-json-array driven by the schema stored in the option definition
 */
@Component({
    selector: 'workbench-config-option-jsonarray',
    templateUrl: '../templates/workbenchconfigoptionjsonarray.html',
    changeDetection: ChangeDetectionStrategy.OnPush,
    standalone: false
})
export class WorkbenchConfigOptionJsonarray {

    /**
     * the config values passed from the parent
     */
    public configValues: any = {};
    /**
     * the option passed from the parent — setting it parses option.schema immediately
     * @param val
     */
    set option(val: any) {
        this._option = val;
    }

    /**
     * returns the current option value
     */
    get option(): any {
        return this._option;
    }

    /**
     * backing field for option
     */
    private _option: any = {};
}