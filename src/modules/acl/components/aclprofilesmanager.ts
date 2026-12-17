/**
 * @module ModuleACL
 */
import {
  Component,
  ElementRef,
  ViewChild,
  ViewContainerRef,
  ChangeDetectionStrategy
} from '@angular/core';
import {modelutilities} from '../../../services/modelutilities.service';
import {backend} from '../../../services/backend.service';

@Component({
    selector: 'acl-profiles-manager',
    templateUrl: '../templates/aclprofilesmanager.html',
    changeDetection: ChangeDetectionStrategy.Eager,
    standalone: false
})
export class ACLProfilesManager {

    public activeprofileid: string = '';
    public activeprofile: any;

    constructor(public backend: backend, public modelutilities: modelutilities, public elementRef: ElementRef) {

    }

    public setProfile(profile: any) {
        this.activeprofile = profile;
        this.activeprofileid = profile.id;
    }
}
