/**
 * @module WorkbenchModule
 */
import {Component, ChangeDetectionStrategy} from "@angular/core";
import {view} from "../../services/view.service";

/**
 * workbench config option to select a module filter
 */
@Component({
    selector: "workbench-config-option-module-filter",
    templateUrl: "../templates/workbenchconfigoptionmodulefilter.html",
    changeDetection: ChangeDetectionStrategy.Eager,
    standalone: false
})
export class WorkbenchConfigOptionModulefilter {

    /**
     * the config values holding the selected module filter id, set by the workbench config
     */
    public configValues: any = [];

    /**
     * the config option definition, set by the workbench config
     */
    public option: any = {};

    constructor(
        public view: view
    ) {
    }
}
