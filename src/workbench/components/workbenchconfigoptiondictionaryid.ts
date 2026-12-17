import {Component, ChangeDetectionStrategy} from '@angular/core';

@Component({
    selector: 'workbench-config-option-dictionary-id',
    templateUrl: '../templates/workbenchconfigoptiondictionaryid.html',
    changeDetection: ChangeDetectionStrategy.OnPush,
    standalone: false
})
export class WorkbenchConfigOptionDictionaryid {
    /**
     * the config values passed from parent
     */
    public configValues: any = [];
    /**
     * the option passed from parent
     */
    public option: any = {};
}