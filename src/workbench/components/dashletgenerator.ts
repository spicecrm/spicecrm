/**
 * @module WorkbenchModule
 */
import {
  Component,
  ChangeDetectionStrategy
} from '@angular/core';

@Component({
    templateUrl: '../templates/dashletgenerator.html',
    changeDetection: ChangeDetectionStrategy.Eager,
    standalone: false
})
export class DashletGenerator {
    public dashlet: any;
}
