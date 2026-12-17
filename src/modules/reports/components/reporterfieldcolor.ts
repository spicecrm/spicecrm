/**
 * @module ModuleReports
 */
import {
  Component,
  ChangeDetectionStrategy
} from '@angular/core';

@Component({
    selector: 'reporter-field-Color',
    templateUrl: '../templates/reporterfieldcolor.html',
    changeDetection: ChangeDetectionStrategy.Eager,
    standalone: false
})
export class ReporterFieldColor {

    public record: any = {};
    public field: any = {};

}
