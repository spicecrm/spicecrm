/**
 * @module WorkbenchModule
 */
import {
  Component,
  Input,
  ChangeDetectionStrategy
} from '@angular/core';

@Component({
    templateUrl: '../templates/workbenchconfiglabel.html',
    selector: 'workbench-config-label',
    changeDetection: ChangeDetectionStrategy.Eager,
    standalone: false
})

export class WorkbenchConfigLabel {
    @Input() public option: string = '';
    @Input() public description: string = '';
    public showInfo = false;
}
