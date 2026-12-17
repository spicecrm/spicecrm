/**
 * @module ModuleReports
 */
import {
  Component,
  ChangeDetectionStrategy
} from '@angular/core';
import {language} from '../../../services/language.service';

@Component({
    templateUrl: '../templates/reporterintegrationexportmask.html',
    changeDetection: ChangeDetectionStrategy.Eager,
    standalone: false
})
export class ReporterIntegrationExportMask {
    constructor(public language: language) {
    }
}
