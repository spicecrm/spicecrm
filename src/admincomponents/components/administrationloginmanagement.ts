/**
 * @module AdminComponentsModule
 */
import { ChangeDetectorRef, Component, OnInit, ViewChild, ChangeDetectionStrategy } from '@angular/core';
import { AdministrationLoginRestrictionIpAddresses } from './administrationloginrestrictionipaddresses';

@Component({
    templateUrl: '../templates/administrationloginmanagement.html',
    changeDetection: ChangeDetectionStrategy.Eager,
    standalone: false
})
export class AdministrationLoginManagement implements OnInit {

    @ViewChild('whiteList') public whiteListComponent: AdministrationLoginRestrictionIpAddresses;
    @ViewChild('blackList') public blackListComponent: AdministrationLoginRestrictionIpAddresses;

    constructor( public cdref: ChangeDetectorRef ) { }

    public ngOnInit() {
        // An additional change detection cycle because of sibling components LoginRestrictionIpAddresses.
        this.cdref.detectChanges();
    }

}
