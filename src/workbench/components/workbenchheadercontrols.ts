/**
 * @module WorkbenchModule
 */
import {
  Component,
  ChangeDetectionStrategy
} from '@angular/core';

/**
 * a generic component that renders a header over workbench element
 */
@Component({
    selector: 'workbench-header-controls',
    templateUrl: '../templates/workbenchheadercontrols.html',
    changeDetection: ChangeDetectionStrategy.Eager,
    standalone: false
})
export class WorkbenchHeaderControls {

}
