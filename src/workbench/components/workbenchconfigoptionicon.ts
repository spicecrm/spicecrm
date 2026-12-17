/**
 * @module WorkbenchModule
 */
import {Component} from '@angular/core';

/**
 * workbench config option that picks an icon, stored as sprite:icon
 */
@Component({
    selector: 'workbench-config-option-icon',
    templateUrl: '../templates/workbenchconfigoptionicon.html',
    standalone: false
})
export class WorkbenchConfigOptionIcon {

    /**
     * the config values passed from the parent
     */
    public configValues: {[option: string]: unknown} = {};

    /**
     * the option passed from the parent
     */
    public option: {option: string, description: string} = {option: '', description: ''};
}
