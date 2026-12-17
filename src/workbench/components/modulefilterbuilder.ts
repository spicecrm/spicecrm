/**
 * @module WorkbenchModule
 */
import {Component, ChangeDetectionStrategy} from '@angular/core';

@Component({
    templateUrl: '../templates/modulefilterbuilder.html',
    changeDetection: ChangeDetectionStrategy.Eager,
    standalone: false
})
export class ModuleFilterBuilder {
    public filter: any;
}
