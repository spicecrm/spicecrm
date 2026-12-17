/**
 * @module GlobalComponents
 */
import {ChangeDetectorRef, Component, Injector, OnDestroy, ChangeDetectionStrategy, viewChild} from '@angular/core';
import {loginService} from '../../services/login.service';
import {configurationService} from '../../services/configuration.service';
import {session} from '../../services/session.service';
import {broadcast} from '../../services/broadcast.service';
import {toast} from '../../services/toast.service';
import {HttpClient} from "@angular/common/http";
import {DomSanitizer, SafeResourceUrl} from '@angular/platform-browser';
import {LoginCredentialsI, LoginPasswordCredentialsI, Optional2FAMethodsI} from "../interfaces/globalcomponents.interfaces";
import {modal} from "../../services/modal.service";
import {language} from "../../services/language.service";
import {Subscription} from "rxjs";
import {GlobalLoginChangePassword} from "./globalloginchangepassword";
import {GlobalLogin2FAMethodSelectModal} from "./globallogin2famethodselectmodal";
import {
    TOTPAuthenticationGenerateModal
} from "../../include/totpauthentication/components/totpauthenticationgeneratemodal";
import {backend} from "../../services/backend.service";
import {GlobalLoginForm} from "./globalloginform";


/**
 * @ignore
 */
declare var _: any;

/**
 * the login component that is rendered on the login screen and prompts for username and password resp offers alternative login methods
 */
@Component({
    selector: 'global-login',
    templateUrl: '../templates/globallogin.html',
    host: {
        '(window:resize)': 'handleResize()'
    },
    changeDetection: ChangeDetectionStrategy.Eager,
    standalone: false
})
export class GlobalLogin implements OnDestroy {

    /**
     * the login form component
     */
    private loginForm = viewChild(GlobalLoginForm);

    /**
     * holds the prompt user boolean
     */
    protected _promptUser: boolean = false;

    /**
     * the last password credentials emitted by the login form
     */
    private lastCredentials: LoginPasswordCredentialsI;

    /**
     * the username to prompt the passkey for on init if the last login was done by passkey
     */
    public passkeyAutoPromptUsername: string;

    /**
     * determine if the forgotten password is open or not
     */
    public showForgotPass: boolean = false;

    /**
     * variable to hold if per config the external side bar should be shown
     * ToDo: move to separate component
     */
    public externalSidebarUrl: SafeResourceUrl = null;
    /**
     * the id of the last message if a toast was sent
     *
     * @private
     */
    public messageId: string;
    /**
     * indicates that we are in the login process
     */
    public loggingIn: boolean = false;
    /**
     * holds the rxjs subscription to unsubscribe on destroy
     * @private
     */
    protected subscriptions = new Subscription();
    constructor(public loginService: loginService,
                public http: HttpClient,
                public configuration: configurationService,
                public session: session,
                public toast: toast,
                public broadcast: broadcast,
                public sanitizer: DomSanitizer,
                public changeDetectorRef: ChangeDetectorRef,
                private modal: modal,
                private injector: Injector,
                private language: language,
                private backend: backend
    ) {
        this.subscriptions.add(
            this.configuration.loaded$.subscribe(loaded => {
                if (loaded) this.afterSysInfoLoad()
            })
        );

        // try to log in with the stored token
        this.loginService.restoreSession().subscribe({
            next: isRestored => {
                if (isRestored) {
                    this.broadcast.broadcastMessage('login');
                } else {
                    this.promptUser = true;
                }
            },
            error: (err) => {
                this.handleError(err);
                this.promptUser = true;
            }
        });

        this.initializeNecessaryLanguageData();

        // auto prompt for passkey
        if (this.promptUser && !this.loginService.loggedOut && localStorage.getItem('OAuth-Issuer') == 'Passkey') {
            this.passkeyAutoPromptUsername = localStorage.getItem('OAuth-Username') ?? undefined;
        }
    }

    get promptUser(): boolean {
        return this._promptUser;
    }

    set promptUser(value: boolean) {
        this._promptUser = value;
    }

    /**
     * unsubscribe from subscriptions
     */
    public ngOnDestroy() {
        this.subscriptions.unsubscribe();
    }

    /**
     * handle after sys info load
     */
    public afterSysInfoLoad() {
        this.initializeNecessaryLanguageData();
    }

    /**
     * initialize the provided language service on the login component scope with the necessary data initially loaded with the GET sysinfo request
     * @private
     */
    private initializeNecessaryLanguageData() {

        if (!this.configuration.data.languages || !window._.isEmpty(this.language.languagedata?.applang)) return;

        this.language.languagedata.applang = {};

        Object.keys(this.configuration.data.languages.required_labels).forEach(label => {
            this.language.languagedata.applang[label] = this.configuration.data.languages.required_labels[label];
        });
    }

    /**
     * a helper functions that returns if the sidebar in teh login screen should be shown or not
     */
    get showSidebar() {
        return this.configuration.data.displayloginsidebar !== false && window.innerWidth >= 1024;
    }

    /**
     * a helper to return if the content of the sidebar shoudl be rendered as default or if the extenrla sidebar shoudl be shown.
     *
     * an external sidebar can be added if in the config fot the site the property loginSidebarUrl is set and points to a URL. that url is loaded in teh sidebar in an iframe
     */
    get showExternalSidebar() {
        try {
            let ret = !_.isEmpty(this.configuration.data.loginSidebarUrl);
            if (ret && this.externalSidebarUrl === null) {
                this.externalSidebarUrl = this.sanitizer.bypassSecurityTrustResourceUrl(this.configuration.data.loginSidebarUrl);
            }
            return ret;
        } catch (e) {
            return false;
        }
    }

    get showNewsfeed() {
        try {
            if (!this.configuration.initialized) {
                return false;
            }
            return _.isEmpty(this.configuration.data.loginSidebarUrl);
        } catch (e) {
            return false;
        }
    }

    get showProgressBar() {
        return this.configuration.data.loginProgressBar;
    }

    /**
     * register to the resize event that handles if the news feed should be shown or not
     */
    public handleResize() {
        this.changeDetectorRef.detectChanges();
    }

    /**
     * log in with the credentials emitted by the login form
     * @param credentials
     */
    public login(credentials: LoginCredentialsI): void {

        if (this.messageId) this.toast.clearToast(this.messageId);

        this.toast.clearAll();

        this.loggingIn = true;

        if (credentials.type != 'token') this.lastCredentials = credentials;

        this.loginService.loginWithCredentials(credentials).subscribe({
            next: () => {
                this.toast.clearAll();
                this.loggingIn = false;
            },
            error: (error) => {
                this.handleError(error);
                this.loggingIn = false;
            }
        });
    }

    /**
     * log in with the last entered credentials and the given new password
     * @param password
     */
    public loginWithNewPassword(password: string): void {
        this.login({...this.lastCredentials, password});
    }

    /**
     * submit the last entered credentials again with the given 2FA code
     * @param code
     */
    public submitTwoFactorCode(code: string): void {
        this.loginForm()?.submitTwoFactorCode(code);
    }

    /**
     * toggles the forgotten password screen elements
     */
    public showForgotPassword() {
        this.showForgotPass = !this.showForgotPass;
    }

    /**
     * handle error
     * @param error
     * @private
     */
    private handleError(error: { errorCode: number, details?: { userId: string, optional2FAMethods?: Optional2FAMethodsI, methods: { value: string, label: string, address: string }[] }, message: string }) {
        switch (error.errorCode) {
            // invalid password/user
            case 1:
                this.messageId = this.toast.sendToast('error logging on with username and password', 'error');
                break;
            // password expired
            case 2:
                this.modal.openStaticModal(GlobalLoginChangePassword, true, this.injector).subscribe(ref => {
                    ref.instance.username = this.lastCredentials?.username;
                    ref.instance.password = this.lastCredentials?.password;
                    ref.instance.oldPasswordUserInputEnabled = false;
                });
                break;
                // invalid token
            case 3:
                this.messageId = this.toast.sendToast('invalid token', "error");
                break;
                // required 2FA code
            case 4:
                this.messageId = this.toast.sendToast(error.message, "success");
                this.loginForm()?.requireTwoFactorCode(error.details?.optional2FAMethods);
                break;
            // no 2fa method selected
            case 7:
                this.modal.openStaticModal(GlobalLogin2FAMethodSelectModal, true, this.injector).subscribe(ref => {
                    ref.instance.methods = error.details?.methods;
                    ref.instance.credentials = {username: this.lastCredentials?.username, password: this.lastCredentials?.password};
                });
                break;
            // TOTP authentication required
            case 12:
                this.modal.openStaticModal(TOTPAuthenticationGenerateModal, true, this.injector).subscribe(ref => {
                    ref.instance.credentials = {username: this.lastCredentials?.username, password: this.lastCredentials?.password};
                    ref.instance.onValidationSuccess.subscribe(() => this.submitTwoFactorCode(ref.instance.code));
                });
                break;
            default:
                this.messageId = this.toast.sendToast('error logging on', 'error', error.message);
                break;
        }

        this.session.endSession();
    }
}
