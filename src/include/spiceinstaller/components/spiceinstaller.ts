/**
 * @module SpiceInstallerModule
 */

import {Component, ChangeDetectionStrategy} from '@angular/core';
import {spiceinstaller} from "../services/spiceinstaller.service";
import {configurationService} from '../../../services/configuration.service';
import {Router} from '@angular/router';

@Component({
    selector: 'spice-installer',
    templateUrl: '../templates/spiceinstaller.html',
    providers: [spiceinstaller],
    changeDetection: ChangeDetectionStrategy.Eager,
    standalone: false
})

export class SpiceInstaller {

    constructor(
        public spiceinstaller: spiceinstaller,
        public configuration: configurationService,
        private router: Router
    ) {
        // make sure the config service made this call and the router is there
        if(!this.configuration.enableinstall){
            router.navigate(['']);
        }
    }
}
