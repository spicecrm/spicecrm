import {Component, ComponentRef, EventEmitter, Injector, signal, WritableSignal, ChangeDetectionStrategy} from '@angular/core';
import {ModalComponentI} from "../../../objectcomponents/interfaces/objectcomponents.interfaces";
import {session} from "../../../services/session.service";
import {configurationService} from "../../../services/configuration.service";
import {GlobalLoginChangePassword} from "../../../globalcomponents/components/globalloginchangepassword";
import {GlobalLoginPasskeyModal} from "../../../globalcomponents/components/globalloginpasskeymodal";
import {modal} from "../../../services/modal.service";
import {
    TOTPAuthenticationGenerateModal
} from "../../../include/totpauthentication/components/totpauthenticationgeneratemodal";
import {model} from "../../../services/model.service";
import {backend} from "../../../services/backend.service";
import {firstValueFrom} from "rxjs";
import {language} from "../../../services/language.service";
import {AuthServiceI, Config2FAI} from "../../../globalcomponents/interfaces/globalcomponents.interfaces";
import {apiKeyI, passkeyI, personalTokenI, userScopeI} from "../interfaces/users.interfaces";
import {UserAPIKeysModal} from "./userapikeysmodal";
import {UserScopesModal} from "./userscopesmodal";
import {UserSecurityPasskeysModal} from "./usersecuritypasskeysmodal";
import {UserPersonalTokensModal} from "./userpersonaltokensmodal";

@Component({
    selector: 'user-security-settings-modal',
    templateUrl: '../templates/usersecuritysettingsmodal.html',
    changeDetection: ChangeDetectionStrategy.Eager,
    standalone: false
})

export class UserSecuritySettingsModal implements ModalComponentI {
    /**
     * reference of this component
     */
    public self: ComponentRef<UserSecuritySettingsModal>;
    /**
     * user active login methods
     */
    public activeMethods: {
        externalAuthOnly: false,
        change_pass: { disabled: boolean, metadata?: { last_changed: string } };
        one_time_password: { active: boolean; canDeactivate: boolean, metadata?: { name: string, icon_light: string } };
        sms?: { active: boolean; metadata?: any };
        email?: { active: boolean; metadata?: any }
    };
    /**
     * system default method
     */
    public systemDefaultMethod: 'user_defined' | 'one_time_password' | 'email' | 'sms';
    /**
     * holds the preferred login metadata
     */
    public readonly preferredLoginMetadata: {[key: string]: {icon: {type: 'img' | 'icon', data: string}}} = {};
    /**
     * whether the current browser supports registering a passkey at all, controlling the passkey row's visibility
     */
    public passkeySupported: boolean = false;
    /**
     * api keys array
     */
    public apiKeys: WritableSignal<apiKeyI[]> = signal([]);
    /**
     * registered passkeys array
     */
    public passkeys: WritableSignal<passkeyI[]> = signal([]);
    /**
     * personal tokens array
     */
    public personalTokens: WritableSignal<personalTokenI[]> = signal([]);
    /**
     * granted user scopes array
     */
    public userScopes: WritableSignal<userScopeI[]> = signal([]);

    constructor(public session: session,
                private modal: modal,
                public model: model,
                private language: language,
                private backend: backend,
                private injector: Injector,
                private config: configurationService) {
        this.loadPreferredLoginMetadata();
        this.initializeActiveMethods();
        this.loadPasskeys();
        this.checkOneTimePasswordRegistration();
        this.loadAPIKeys();
        if (this.canManagePersonalTokens) this.loadPersonalTokens();
        this.loadUserScopes();
    }

    /**
     * @return string preferred login username cached in the local storage
     */
    get preferredLoginUsername(): string {
        return localStorage.getItem('OAuth-Username');
    }

    /**
     * @return string preferred login issuer cached in the local storage
     */
    get preferredLoginIssuer(): string {
        return localStorage.getItem('OAuth-Issuer');
    }

    /**
     * load oauth2 service metadata
     * @private
     */
    private loadPreferredLoginMetadata() {

        this.preferredLoginMetadata['Passkey'] = {icon: {type: 'icon', data: 'touch_action'}};

        const services: AuthServiceI[] = this.config.getCapabilityConfig('oauth2');

        if (!Array.isArray(services)) return;

        services.forEach((service) => {
            this.preferredLoginMetadata[service.issuer] = {icon: {type: 'img', data: service.icon}};
        });
    }

    /**
     * true when the modal shows the logged in user and that user is not an API user, only then personal tokens can be managed
     */
    get canManagePersonalTokens(): boolean {
        return this.model.id == this.session.authData.userId && !this.session.authData.is_api_user;
    }

    /**
     * true while impersonated, the credentials and 2FA methods can not be changed then
     */
    get isImpersonated(): boolean {
        return this.session.isImpersonated;
    }

    /**
     * toggle default method
     * @param method
     */
    public toggleDefaultMethod(method: 'email' | 'sms' | 'one_time_password') {
        this.model.startEdit();
        if (!this.model.data.user_2fa_method || method != this.model.data.user_2fa_method) {
            this.model.data.user_2fa_method = method;
        } else {
            this.model.data.user_2fa_method = '';
        }
        this.model.save();
    }

    /**
     * initialize active methods
     */
    private initializeActiveMethods() {
        let config: { twofactor: Config2FAI } = this.config.getCapabilityConfig('login');
        this.systemDefaultMethod = !config.twofactor.onlogin?.enforced ? null : config.twofactor.onlogin?.method;

        this.activeMethods = {
            externalAuthOnly: this.session.authData.user.external_auth_only,
            one_time_password: {
                active: false,
                canDeactivate: this.systemDefaultMethod != 'one_time_password' && this.session.authData.canchangepassword,
                metadata: {
                    icon_light: 'data:image/svg+xml;base64,PD94bWwgdmVyc2lvbj0iMS4wIiBlbmNvZGluZz0idXRmLTgiPz4NCjwhLS0gR2VuZXJhdG9yOiBBZG9iZSBJbGx1c3RyYXRvciAyNy40LjEsIFNWRyBFeHBvcnQgUGx1Zy1JbiAuIFNWRyBWZXJzaW9uOiA2LjAwIEJ1aWxkIDApICAtLT4NCjxzdmcgdmVyc2lvbj0iMS4xIiBiYXNlUHJvZmlsZT0iYmFzaWMiIGlkPSJMYXllcl8xIg0KCSB4bWxucz0iaHR0cDovL3d3dy53My5vcmcvMjAwMC9zdmciIHhtbG5zOnhsaW5rPSJodHRwOi8vd3d3LnczLm9yZy8xOTk5L3hsaW5rIiB4PSIwcHgiIHk9IjBweCIgdmlld0JveD0iMCAwIDUxMiA1MTIiDQoJIHhtbDpzcGFjZT0icHJlc2VydmUiPg0KPHBhdGggZmlsbD0iIzFBNzNFOCIgZD0iTTQ0MCwyNTUuOTk5OTd2MC4wMDAwNkM0NDAsMjczLjEyMDg1LDQyNi4xMjA4NSwyODcsNDA5LjAwMDAzLDI4N0gzMDJsLTQ2LTkzLjAxMDAxbDQ5LjY1MDctODUuOTk1MQ0KCWM4LjU2MDIxLTE0LjgyNjI5LDI3LjUxODM0LTE5LjkwNjUsNDIuMzQ1MTgtMTEuMzQ3MjRsMC4wMDU4NiwwLjAwMzRjMTQuODI3NzYsOC41NTk3OSwxOS45MDg3NSwyNy41MTkyOCwxMS4zNDg1Nyw0Mi4zNDY4Mg0KCUwzMDkuNzAwMDEsMjI1aDk5LjMwMDAyQzQyNi4xMjA4NSwyMjUsNDQwLDIzOC44NzkxNyw0NDAsMjU1Ljk5OTk3eiIvPg0KPHBhdGggZmlsbD0iI0VBNDMzNSIgZD0iTTM0OC4wMDE3NCw0MTUuMzQ4OTdsLTAuMDA1ODYsMC4wMDMzOWMtMTQuODI2ODQsOC41NTkyNy0zMy43ODQ5NywzLjQ3OTAzLTQyLjM0NTE4LTExLjM0NzIzTDI1NiwzMTguMDEwMDENCglsLTQ5LjY1MDY1LDg1Ljk5NTA5Yy04LjU2MDIsMTQuODI2MjktMjcuNTE4MzQsMTkuOTA2NTItNDIuMzQ1MTcsMTEuMzQ3MjlsLTAuMDA1OTEtMC4wMDM0Mg0KCWMtMTQuODI3NzctOC41NTk3OC0xOS45MDg3NS0yNy41MTkyOS0xMS4zNDg1OS00Mi4zNDY4M0wyMDIuMjk5OTksMjg3TDI1NiwyODVsNTMuNzAwMDEsMmw0OS42NTAzLDg2LjAwMjE0DQoJQzM2Ny45MTA0OSwzODcuODI5NjgsMzYyLjgyOTUsNDA2Ljc4OTE4LDM0OC4wMDE3NCw0MTUuMzQ4OTd6Ii8+DQo8cGF0aCBmaWxsPSIjRkJCQzA0IiBkPSJNMjU2LDE5My45ODk5OUwyNDIsMjMybC0zOS43MDAwMS03bC00OS42NTAzLTg2LjAwMjEyDQoJYy04LjU2MDE3LTE0LjgyNzU1LTMuNDc5MTktMzMuNzg3MDUsMTEuMzQ4NTktNDIuMzQ2ODRsMC4wMDU5MS0wLjAwMzQxYzE0LjgyNjgzLTguNTU5MjUsMzMuNzg0OTctMy40NzkwMyw0Mi4zNDUxNywxMS4zNDcyNg0KCUwyNTYsMTkzLjk4OTk5eiIvPg0KPHBhdGggZmlsbD0iIzM0QTg1MyIgZD0iTTI0OCwyMjVsLTM2LDYySDEwMi45OTk5N0M4NS44NzkxNiwyODcsNzIsMjczLjEyMDg1LDcyLDI1Ni4wMDAwM3YtMC4wMDAwNg0KCUM3MiwyMzguODc5MTcsODUuODc5MTYsMjI1LDEwMi45OTk5NywyMjVIMjQ4eiIvPg0KPHBvbHlnb24gZmlsbD0iIzE4NURCNyIgcG9pbnRzPSIzMDkuNzAwMDEsMjg3IDIwMi4yOTk5OSwyODcgMjU2LDE5My45ODk5OSAiLz4NCjwvc3ZnPg0K',
                    name: 'Mobile Authenticator'
                }
            },
            change_pass: {
                disabled: !this.session.authData.canchangepassword,
                metadata: {
                    last_changed: `${this.language.getLabel('LBL_CHANGED')} ${this.model.userpreferences.formatDate(this.model.data.pwd_last_changed)}`
                }
            }
        };

        this.passkeySupported = !!(navigator.credentials && navigator.credentials.create);

        if (config.twofactor.email) {
            this.activeMethods.email = {active: config.twofactor.email && !!this.model.data.email1};
            if (!this.model.data.email1) {
                this.activeMethods.email.metadata = this.language.getLabel('MSG_MOBILE_PHONE_REQUIRED');
            }
        }

        if (config.twofactor.sms) {
            this.activeMethods.sms = {active: config.twofactor.sms && !!this.model.data.phone_mobile};
            if (!this.model.data.phone_mobile) {
                this.activeMethods.sms.metadata = this.model.data.phone_mobile;
                this.activeMethods.sms.metadata = this.language.getLabel('MSG_EMAIL_ADDRESS_REQUIRED');
            }
        }
    }

    /**
     * check if one time password is already registered
     * @private
     */
    private checkOneTimePasswordRegistration() {

        const loadingModal = this.modal.await('LBL_LOADING');

        this.backend.getRequest(`authentication/totp`).subscribe({
            next: res => {
                loadingModal.next(true);
                loadingModal.complete();
                this.activeMethods.one_time_password.active = res.active;
            },
            error: () => {
                loadingModal.next(true);
                loadingModal.complete();
            }
        });
    }

    /**
     * load the registered passkeys
     * @private
     */
    private loadPasskeys() {
        this.backend.getRequest(`authentication/passkey/${this.session.authData.userId}/list`, {rpId: window.location.hostname}).subscribe({
            next: (res: passkeyI[]) => this.passkeys.set(res),
            error: () => {},
        });
    }

    /**
     * open change password modal
     */
    public openChangePasswordModal() {
        this.modal.openStaticModal(GlobalLoginChangePassword, true);
    }

    /**
     * activate method
     */
    public activate(method: 'one_time_password') {
        switch (method) {
            case 'one_time_password':
                this.modal.openStaticModal(TOTPAuthenticationGenerateModal, true).subscribe(modalRef => {
                    modalRef.instance.onBehalfUserId = this.model.id;
                    modalRef.instance.onValidationSuccess.subscribe(() =>
                        this.activeMethods.one_time_password.active = true
                    );
                });
                break;
        }
    }

    /**
     * deactivate method
     * @param method
     */
    public async deactivate(method: 'one_time_password') {

        const confirm = await firstValueFrom(this.modal.confirmDeleteRecord());

        if (!confirm) return;

        const loadingModal = this.modal.await('LBL_DELETING');

        switch (method) {
            case 'one_time_password':
                this.deleteOneTimePassword(loadingModal);
                break;
        }

    }

    /**
     * delete one time password settings
     * @private
     */
    private deleteOneTimePassword(loadingModal: EventEmitter<boolean>){
        this.modal.prompt('input', 'MSG_ENTER_FA_TOKEN','MSG_ENTER_FA_TOKEN').subscribe({
            next: (token) => {
                if(!token) {
                    loadingModal.next(true);
                    loadingModal.complete();
                    return;
                }
                this.backend.deleteRequest(`authentication/2fa/one_time_password/${token}`).subscribe({
                    next: (res) => {
                        loadingModal.next(true);
                        loadingModal.complete();
                        if (res.success) {
                            this.activeMethods.one_time_password.active = false;
                            this.session.authData.user.user_2fa_method = undefined;
                        } else {
                            this.deleteOneTimePassword(loadingModal);
                        }
                    },
                    error: () => {
                        loadingModal.next(true);
                        loadingModal.complete();
                        this.deleteOneTimePassword(loadingModal);
                    }
                });
            }
        })
    }

    /**
     * validate 2fa code
     * @param method
     */
    public validate2FARegistrationCode(method: 'email' | 'sms'){
        this.modal.prompt('input', 'MSG_ENTER_FA_TOKEN','MSG_ENTER_FA_TOKEN').subscribe({
            next: (token) => {
                if(!token) return;
                let awaitModal = this.modal.await('LBL_VALIDATING');
                this.backend.putRequest(`authentication/2fa/${method}/${token}`).subscribe({
                    next: (res) => {
                        awaitModal.next(true);
                        awaitModal.complete();
                        if (res.success) {
                            this.activeMethods[method].active = true;
                            this.session.authData.user.user_2fa_method = method;
                        } else {
                            this.validate2FARegistrationCode(method);
                        }
                    },
                    error: () => {
                        awaitModal.next(true);
                        awaitModal.complete();
                        this.validate2FARegistrationCode(method);
                    }
                });
            }
        })
    }


    /**
     * close the modal
     */
    public close() {
        this.self.destroy();
    }

    /**
     * remove preferred login username
     */
    public removePreferredLogin() {
        localStorage.removeItem('OAuth-Issuer');
        localStorage.removeItem('OAuth-Username');
    }

    /**
     * load the api keys
     */
    public loadAPIKeys() {
        this.backend.getRequest(`authentication/apiKeys/${this.model.id}`).subscribe({
            next: (res) => {

                res.forEach((key: apiKeyI) => {
                    key.date_entered = this.model.userpreferences.formatDateTime(key.date_entered);
                    if (!!key.expire_on) {
                        key.expire_on = this.model.userpreferences.formatDateTime(key.expire_on);
                    }
                });

                this.apiKeys.set(res);
            },
        })
    }

    /**
     * open the api keys modal
     */
    public openAPIKeysModal() {
        this.modal.openStaticModal(UserAPIKeysModal, true, this.injector).subscribe(modalRef => {
            modalRef.instance.apiKeys = this.apiKeys;
        });
    }

    /**
     * open the passkeys modal
     */
    public openPasskeysModal() {
        this.modal.openStaticModal(UserSecurityPasskeysModal, true, this.injector).subscribe(modalRef => {
            modalRef.instance.userId = this.session.authData.userId;
            modalRef.instance.passkeys = this.passkeys;
        });
    }

    /**
     * register the first passkey directly, skipping the passkeys list modal since there's nothing to list yet
     */
    public addFirstPasskey() {
        this.modal.openStaticModal(GlobalLoginPasskeyModal, true).subscribe(modalRef => {
            modalRef.instance.onSuccess$.subscribe(passkey => {
                this.passkeys.set([...this.passkeys(), passkey]);
            });
        });
    }

    /**
     * load the personal tokens of the current user
     */
    public loadPersonalTokens() {
        this.backend.getRequest('authentication/personaltokens').subscribe({
            next: (res: personalTokenI[]) => {

                res.forEach((token: personalTokenI) => {
                    token.date_entered = this.model.userpreferences.formatDateTime(token.date_entered);
                    if (!!token.expire_on) {
                        token.expire_on = this.model.userpreferences.formatDateTime(token.expire_on);
                    }
                });

                this.personalTokens.set(res);
            },
            error: () => {},
        });
    }

    /**
     * open the personal tokens modal, directly prompting for a new token when the user has none yet
     */
    public openPersonalTokensModal() {
        this.modal.openStaticModal(UserPersonalTokensModal, true, this.injector).subscribe(modalRef => {
            modalRef.instance.personalTokens = this.personalTokens;

            if (this.personalTokens().length == 0) modalRef.instance.startAdding();
        });
    }

    /**
     * load the granted user scopes
     */
    public loadUserScopes() {
        this.backend.getRequest(`authentication/scopes/${this.model.id}`).subscribe({
            next: (res) => this.userScopes.set(res),
            error: () => {},
        });
    }

    /**
     * open the user scopes modal
     */
    public openUserScopesModal() {
        this.modal.openStaticModal(UserScopesModal, true, this.injector).subscribe(modalRef => {
            modalRef.instance.userId = this.model.id;
            modalRef.instance.userScopes = this.userScopes;
        });
    }
}