/**
 * @module WorkbenchModule
 */
import { Component, ChangeDetectionStrategy } from '@angular/core';
import {language} from '../../services/language.service';
import {view} from '../../services/view.service';

@Component({
    selector: 'workbench-config-option-fieldset',
    templateUrl: '../templates/workbenchconfigoptionfieldset.html',
    changeDetection: ChangeDetectionStrategy.Eager,
    standalone: false
})
export class WorkbenchConfigOptionFieldset {

    public option: any = {};
    public configValues = {};

    constructor(public language: language, public view: view) {
    }
}
