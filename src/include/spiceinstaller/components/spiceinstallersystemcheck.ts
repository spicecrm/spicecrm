/**
 * @module SpiceInstaller
 */

import { Component, Input, ChangeDetectionStrategy } from '@angular/core';
import {HttpClient} from "@angular/common/http";
import {toast} from '../../../services/toast.service';
import { spiceinstaller, stepObject } from "../services/spiceinstaller.service";

@Component({
    selector: 'spice-installer-systemcheck',
    templateUrl: '../templates/spiceinstallersystemcheck.html',
    changeDetection: ChangeDetectionStrategy.Eager,
    standalone: false
})
export class SpiceInstallerSystemCheck {

    @Input() public selfStep: stepObject;
    public loading: boolean = false;
    public requirements: any = [];
    public optional: any = [];

    constructor(
        public toast: toast,
        public http: HttpClient,
        public spiceinstaller: spiceinstaller
    ) {
        this.spiceinstaller.jumpSubject.subscribe( fromTo => {
            if ( !fromTo.to ) return;
            if ( fromTo.from === this.selfStep ) {
                if( this.selfStep.completed || fromTo.to?.pos < this.selfStep.pos ) this.spiceinstaller.jump( fromTo.to );
            }
        });
        this.checkSystem();
    }

    get checkFailed(){

        for(let req of Object.values(this.requirements)){
            if(!req) return true;
        }

        return false;
    }

    /**
     * whether any of the optional extensions is missing
     */
    get optionalMissing(): boolean {
        return Object.values(this.optional).some(optionalReq => !optionalReq);
    }

    /**
     * leaves this step without user interaction, continuing in the direction the wizard was last navigated in
     */
    public skipStep(): void {
        const goingBack = this.spiceinstaller.previousStep?.pos > this.selfStep.pos;
        const destination = goingBack ? this.selfStep.prev : this.selfStep.next;
        if (destination) this.spiceinstaller.jumpSubject.next({from: this.selfStep, to: destination});
    }

    public checkSystem() {
        this.loading = true;
        this.http.get(`${this.spiceinstaller.systemurl}/install/check`).subscribe((response: any) => {
            this.loading = false;
            let result = response;
            this.requirements = result.requirements;
            this.optional = result.optional;
            if (result.success) {
                this.selfStep.completed = true;
                this.spiceinstaller.dbdrivers = this.requirements.dbdrivers;
                this.spiceinstaller.dbdriveravailability = this.requirements.dbdriveravailability ?? {};
                if (!this.optionalMissing) this.skipStep();
            } else {
                this.toast.sendToast('error, missing requirements', "error");
            }
        },(err: any) => {
            this.loading = false;
            switch (err.status) {
                case 500:
                    this.toast.sendAlert(err.message, 'error');
                    break;
            }
        });
    }

}
