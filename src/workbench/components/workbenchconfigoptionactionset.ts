/**
 * @module WorkbenchModule
 */
import {Component, ChangeDetectionStrategy} from "@angular/core";
import {language} from "../../services/language.service";
import {view} from "../../services/view.service";

@Component({
    selector: "workbench-config-option-actionset",
    templateUrl: "../templates/workbenchconfigoptionactionset.html",
    changeDetection: ChangeDetectionStrategy.Eager,
    standalone: false
})
export class WorkbenchConfigOptionActionset {

    public configValues: any = [];
    public option: any = {};

    constructor(public language: language, public view: view) {
    }
}
