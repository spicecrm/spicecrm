/**
 * @module SystemComponents
 */

import {
  Component,
  ChangeDetectionStrategy
} from '@angular/core';

/**
 * container for the spiceinstaller
 */
@Component({
    selector: 'system-installer-component',
    templateUrl: '../templates/systeminstallercomponent.html',
    changeDetection: ChangeDetectionStrategy.Eager,
    standalone: false
})

export class SystemInstallerComponent {

}
