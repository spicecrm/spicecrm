/**
 * @module GlobalComponents
 */
import {Component, ComponentRef, DestroyRef, inject, signal, viewChild} from '@angular/core';
import {takeUntilDestroyed} from '@angular/core/rxjs-interop';
import {filter, switchMap, take, tap} from 'rxjs/operators';
import {Router} from '@angular/router';
import {loginService} from '../../services/login.service';
import {toast} from '../../services/toast.service';
import {session} from '../../services/session.service';
import {broadcast} from '../../services/broadcast.service';
import {LoginCredentialsI, LoginErrorI} from '../interfaces/globalcomponents.interfaces';
import {GlobalLoginForm} from './globalloginform';

/**
 * logs the user in from a modal and keeps the current page, e.g. on a public page, showing the loading progress of the user interface until it is loaded; a login that needs more than a 2FA code (expired password, 2FA setup) continues on the login page
 */
@Component({
    selector: 'global-login-modal',
    templateUrl: '../templates/globalloginmodal.html',
    standalone: false
})
export class GlobalLoginModal {
    /**
     * reference to the modal itself
     */
    public self: ComponentRef<this>;

    /**
     * true while the login runs
     */
    public isLoggingIn = signal<boolean>(false);

    /**
     * true while the user interface of the logged in user loads, the progress replaces the form
     */
    public isLoadingUserData = signal<boolean>(false);

    /**
     * the login service
     */
    private loginService = inject(loginService);

    /**
     * the toast service
     */
    private toast = inject(toast);

    /**
     * the session service
     */
    private session = inject(session);

    /**
     * the angular router
     */
    private router = inject(Router);

    /**
     * the broadcast service, tells when the user interface is loaded
     */
    private broadcast = inject(broadcast);

    /**
     * ends the wait for the loaded user interface when the modal is closed
     */
    private destroyRef = inject(DestroyRef);

    /**
     * the login form
     */
    private loginForm = viewChild(GlobalLoginForm);

    /**
     * logs in with the credentials of the form, shows the loading progress and closes the modal once the user interface is loaded; the user stays on the current page
     * @param credentials
     */
    public login(credentials: LoginCredentialsI): void {
        this.isLoggingIn.set(true);
        this.toast.clearAll();
        this.loginService.redirectUrl = this.router.url;

        this.loginService.loginWithCredentials(credentials).pipe(
            tap(() => this.isLoadingUserData.set(true)),
            switchMap(() => this.broadcast.message$.pipe(filter(message => message.messagetype === 'login.loaded'), take(1))),
            takeUntilDestroyed(this.destroyRef)
        ).subscribe({
            next: () => this.close(),
            error: (error: LoginErrorI) => this.handleError(error)
        });
    }

    /**
     * shows why the login failed, asks for the 2FA code, or continues on the login page for an expired password or a 2FA setup
     * @param error
     */
    private handleError(error: LoginErrorI): void {
        this.isLoggingIn.set(false);
        this.session.endSession();

        switch (error?.errorCode) {
            case 1:
                this.toast.sendToast('error logging on with username and password', 'error');
                break;
            case 3:
                this.toast.sendToast('invalid token', 'error');
                break;
            case 4:
                this.toast.sendToast(error.message, 'success');
                this.loginForm()?.requireTwoFactorCode(error.details?.optional2FAMethods);
                break;
            case 2:
            case 7:
            case 12:
                this.close();
                this.router.navigate(['/login']);
                break;
            default:
                this.toast.sendToast('error logging on', 'error', error?.message);
        }
    }

    /**
     * closes the modal
     */
    public close(): void {
        this.self.destroy();
    }
}
