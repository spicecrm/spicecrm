/**
 * @module GlobalComponents
 */
import {Router} from '@angular/router';
import {
    Component,
    ElementRef,
    HostListener,
    EventEmitter,
    Output,
    Renderer2,
    ChangeDetectionStrategy, signal
} from '@angular/core';
import {loginService} from '../../services/login.service';
import {session} from '../../services/session.service';
import {userpreferences} from '../../services/userpreferences.service';
import {configurationService} from "../../services/configuration.service";

@Component({
    selector: 'global-user',
    templateUrl: '../templates/globaluser.html',
    changeDetection: ChangeDetectionStrategy.Eager,
    standalone: false
})
export class GlobalUser {

   public clickListener: any;
   public hideUserDetails = signal<boolean>(true);

    // The user preferences service is not needed in this component, but it has to get started (if not already elsewhere done).
    constructor(public loginService: loginService,
                public router: Router,
                public elementRef: ElementRef,
                public renderer: Renderer2,
                public session: session,
                public configurationService: configurationService,
                public userpreferences: userpreferences) {

    }

   public toggleUserDetails() {
        this.hideUserDetails.update(v => !v);

        if (!this.hideUserDetails()) {
            this.clickListener = this.renderer.listen('document', 'click', (event) => this.onClick(event));
        } else if (this.clickListener) {
            this.clickListener();
        }
    }

    /**
     * closes the popup
     */
   public closepopup() {
        this.hideUserDetails.set(true);
    }

    public onClick(event: MouseEvent): void {

        const clickedInside = this.elementRef.nativeElement.contains(event.target);
        if (!clickedInside) {
            this.hideUserDetails.set(true);
            this.clickListener();
        }
    }

    /**
     * red border around the user icon while the current user is impersonated
     */
    get impersonationBorder(): string {
        return this.session.isImpersonated ? '0 0 0 2px var(--slds-g-color-error-base-40, #ba0517)' : null;
    }

    get userimage() {
        return this.session.authData.parent?.image ?? this.session.authData.user.user_image;
    }
}
