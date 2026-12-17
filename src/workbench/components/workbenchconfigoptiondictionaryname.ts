import {Component, ChangeDetectionStrategy} from '@angular/core';

@Component({
    selector: 'workbench-config-option-dictionary-name',
    templateUrl: '../templates/workbenchconfigoptiondictionaryname.html',
    changeDetection: ChangeDetectionStrategy.OnPush,
    standalone: false
})
export class WorkbenchConfigOptionDictionaryname {
    /**
     * the config values passed from parent
     */
    public configValues: any = [];
    /**
     * the option passed from parent
     */
    public option: any = {};
}