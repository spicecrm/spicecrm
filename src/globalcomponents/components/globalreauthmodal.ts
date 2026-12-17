/**
 * @module GlobalComponents
 */
import {Component, ComponentRef, inject, output, signal, viewChild} from '@angular/core';
import {HttpErrorResponse} from '@angular/common/http';
import {GlobalLoginForm} from './globalloginform';
import {loginService} from '../../services/login.service';
import {session} from '../../services/session.service';
import {toast} from '../../services/toast.service';
import {LoginCredentialsI} from '../interfaces/globalcomponents.interfaces';

/**
 * prompts the current user to log in again and emits the re-authentication headers, the caller sends its request with them, passes a failed response to handleError and closes the modal on success
 */
@Component({
    selector: 'global-reauth-modal',
    templateUrl: '../templates/globalreauthmodal.html',
    standalone: false
})
export class GlobalReAuthModal {

    /**
     * emits the re-authentication headers on every submit, the modal stays open until the caller closes it
     */
    public credentialsSubmitted$ = output<Record<string, string>>();

    /**
     * the label of the modal header
     */
    public titleLabel: string = 'LBL_REAUTHENTICATE';

    /**
     * the label of the message above the login form
     */
    public messageLabel: string = 'MSG_REAUTHENTICATE';

    /**
     * the label of the submit button
     */
    public submitLabel: string = 'LBL_CONFIRM';

    /**
     * reference to the modal itself
     */
    public self: ComponentRef<this>;

    /**
     * true while the caller processes the emitted headers
     */
    public isProcessing = signal<boolean>(false);

    /**
     * the login form component
     */
    private loginForm = viewChild(GlobalLoginForm);

    /**
     * session service
     */
    public session = inject(session);

    /**
     * login service
     */
    private loginService = inject(loginService);

    /**
     * toast service
     */
    private toast = inject(toast);

    /**
     * emit the credentials as re-authentication headers
     * @param credentials
     */
    public submit(credentials: LoginCredentialsI): void {
        this.isProcessing.set(true);
        this.credentialsSubmitted$.emit(this.loginService.generateReAuthHeaders(credentials));
    }

    /**
     * handle a failed re-authentication of the caller's request: prompts for the 2FA code or notifies about the failure and keeps the modal open, false for any other error
     * @param error
     */
    public handleError(error: HttpErrorResponse): boolean {
        this.isProcessing.set(false);
        const backendError = error.error?.error;

        switch (backendError?.errorCode) {
            case 4: // 2FA code required
                this.toast.sendToast(backendError.message, 'success');
                this.loginForm()?.requireTwoFactorCode(backendError.details?.optional2FAMethods);
                return true;
            case 'invalid2FACode':
                this.toast.sendToast('MSG_INVALID_CODE', 'error');
                return true;
            case 'reAuthenticationFailed':
                this.toast.sendToast('ERR_REAUTHENTICATION_FAILED', 'error');
                return true;
            default:
                return false;
        }
    }

    /**
     * closes the modal
     */
    public close(): void {
        this.self.destroy();
    }
}
