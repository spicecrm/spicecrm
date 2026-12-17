/**
 * @module GlobalComponents
 */
import {Component, ChangeDetectionStrategy} from '@angular/core';
import {metadata} from '../../services/metadata.service';
import {layout} from '../../services/layout.service';

@Component({
    selector: 'global-header-trial-bar',
    templateUrl: '../templates/globalheadertrialbar.html',
    changeDetection: ChangeDetectionStrategy.Eager,
    standalone: false
})
export class GlobalHeaderTrialBar {

    constructor(public metadata: metadata,public layout: layout) {

    }
}
