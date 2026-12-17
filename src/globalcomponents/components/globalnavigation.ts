/**
 * @module GlobalComponents
 */
import {
  Component,
  ChangeDetectionStrategy
} from '@angular/core';
import {metadata} from '../../services/metadata.service';

@Component({
    selector: 'global-navigation',
    templateUrl: '../templates/globalnavigation.html',
    changeDetection: ChangeDetectionStrategy.Eager,
    standalone: false
})
export class GlobalNavigation {

    constructor(public metadata: metadata) {

    }

}
