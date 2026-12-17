/**
 * @module GlobalComponents
 */
import {ChangeDetectionStrategy, Component, ComponentRef, output, signal, viewChild} from '@angular/core';
import {loginService} from '../../services/login.service';
import {session} from '../../services/session.service';
import {LoginCredentialsI, Optional2FAMethodsI} from "../interfaces/globalcomponents.interfaces";
import {toast} from "../../services/toast.service";
import {configurationService} from "../../services/configuration.service";
import {modal} from "../../services/modal.service";
import {backend} from "../../services/backend.service";
import {language} from "../../services/language.service";
import {GlobalLoginForm} from "./globalloginform";

/**
 * a modal to prompt the user for the password to relogin
 * this is rendered when an http request fails because the session is expired
 * it prompts the user to relogin with the current logged in user and the current login method
 */
@Component({
    selector: 'global-re-login',
    templateUrl: '../templates/globalrelogin.html',
    changeDetection: ChangeDetectionStrategy.OnPush,
    standalone: false
})
export class GlobalReLogin {

    /**
     * emits if the user logged in successfully
     */
    public loggedin = output<boolean>();

    /**
     * reference to the modal itself
     */
    public self: ComponentRef<GlobalReLogin>;

    /**
     * indicator that a relogin is running
     */
    public loggingIn = signal<boolean>(false);

    /**
     * the login form component
     */
    private loginForm = viewChild(GlobalLoginForm);

    constructor(public login: loginService,
                private toast: toast,
                public session: session,
                public modal: modal,
                private language: language,
                public backend: backend,
                public configuration: configurationService) {
    }

    /**
     * @return string the initial session issuer
     */
    get issuer(): string {
        return sessionStorage.getItem('Session-OAuth-Issuer') ?? this.login.oauthIssuer;
    }

    /**
     * relogin with the credentials emitted by the login form
     * @param credentials
     */
    public relogin(credentials: LoginCredentialsI): void {
        this.loggingIn.set(true);

        if (credentials.type == 'credentials') {
            this.login.authData.code2fa = credentials.code2fa;
            this.login.authData.rememberDevice = credentials.rememberDevice;
        }

        const relogin$ = credentials.type == 'token'
            ? this.login.relogin(null, credentials.tokenObject, credentials.issuer)
            : this.login.relogin(credentials.password, null);

        relogin$.subscribe({
            next: () => {
                this.loggedin.emit(true);
                this.close();
            },
            error: (error: { errorCode: number, message: string, details?: { optional2FAMethods?: Optional2FAMethodsI } }) => {
                if (error.errorCode == 4) { // 2FA code required
                    this.toast.sendToast(error.message, "success");
                    this.loginForm()?.requireTwoFactorCode(error.details?.optional2FAMethods);
                }
                this.loggingIn.set(false);
            }
        });
    }

    /**
     * cleans the session and renavigates to the login screen
     */
    public logout(): void {
        this.login.logout(true);
        this.close();
    }

    /**
     * closes the modal
     */
    public close(): void {
        this.self.destroy();
    }
}
