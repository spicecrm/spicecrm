/**
 * @module GlobalComponents
 */
import {ChangeDetectionStrategy, Component, computed, ElementRef, inject, input, OnInit, output, signal, viewChild} from '@angular/core';
import {firstValueFrom} from "rxjs";
import {configurationService} from '../../services/configuration.service';
import {modal} from "../../services/modal.service";
import {language} from "../../services/language.service";
import {backend} from "../../services/backend.service";
import {toast} from '../../services/toast.service';
import {
    Config2FAI,
    LoginCredentialsI,
    LoginTokenCredentialsI,
    Optional2FAMethodsI,
    TokenObjectI
} from "../interfaces/globalcomponents.interfaces";

/**
 * issuers authenticated with username and password
 */
const PASSWORD_ISSUERS: string[] = ['SpiceCRM', 'LDAP'];

/**
 * the passkey issuer
 */
const PASSKEY_ISSUER = 'Passkey';

/**
 * length of a 2FA code that is submitted automatically
 */
const CODE_2FA_LENGTH = 6;

/**
 * renders the login form with username/password, 2FA code, passkey and oauth2 methods and emits the entered credentials without logging in
 */
@Component({
    selector: 'global-login-form',
    templateUrl: '../templates/globalloginform.html',
    changeDetection: ChangeDetectionStrategy.OnPush,
    standalone: false
})
export class GlobalLoginForm implements OnInit {

    /**
     * a fixed username that is displayed disabled, e.g. for relogin and re-authentication
     */
    public fixedUsername = input<string>();

    /**
     * restrict the offered login methods to this issuer
     */
    public issuer = input<string>();

    /**
     * disables the form while the parent is processing the credentials
     */
    public disabled = input<boolean>(false);

    /**
     * show the keep me logged in checkbox
     */
    public showKeepMeLoggedIn = input<boolean>(false);

    /**
     * show the startup mode (recovery/maintenance) banners
     */
    public showStartupModeBanners = input<boolean>(true);

    /**
     * the label of the submit button
     */
    public submitLabel = input<string>('LBL_LOGIN');

    /**
     * prompt for the passkey of this username immediately on init
     */
    public passkeyAutoPromptUsername = input<string>();

    /**
     * emits the entered credentials
     */
    public credentials$ = output<LoginCredentialsI>();

    /**
     * the entered username
     */
    public enteredUsername = signal<string>('');

    /**
     * the username to use, the fixed username wins over the entered one
     */
    public username = computed(() => this.fixedUsername() ?? this.enteredUsername());

    /**
     * the entered password
     */
    public password = signal<string>('');

    /**
     * the entered 2FA code
     */
    public code2fa = signal<string>(undefined);

    /**
     * keep me logged in checkbox value
     */
    public keepMeLoggedIn = signal<boolean>(false);

    /**
     * remember device checkbox value
     */
    public rememberDevice = signal<boolean>(false);

    /**
     * remember device checkbox visible
     */
    public rememberDeviceVisible = signal<boolean>(false);

    /**
     * true when the 2FA code input is required
     */
    public twoFactorAuthCodeRequired = signal<boolean>(false);

    /**
     * the user's optional 2FA methods to resend the code with
     */
    public optional2FAMethods = signal<Optional2FAMethodsI>({});

    /**
     * true when a resend 2FA code method is available
     */
    public hasOptional2FAMethods = computed(() => !!this.optional2FAMethods().sms || !!this.optional2FAMethods().email);

    /**
     * true when the password login is offered
     */
    public showPassword = computed(() => !this.issuer() || PASSWORD_ISSUERS.includes(this.issuer()));

    /**
     * true when the passkey login is offered
     */
    public showPasskey = computed(() => this.isPasskeySupported && (!this.issuer() || this.issuer() == PASSKEY_ISSUER));

    /**
     * true when the oauth2 login is offered
     */
    public showOAuth2 = computed(() => !this.issuer() || (!PASSWORD_ISSUERS.includes(this.issuer()) && this.issuer() != PASSKEY_ISSUER));

    /**
     * the 2FA code input element
     */
    private twoFactorInput = viewChild<ElementRef<HTMLInputElement>>('twofactorinput');

    /**
     * true when the browser supports passkeys
     */
    public readonly isPasskeySupported: boolean = !!window.PublicKeyCredential && !!PublicKeyCredential.isConditionalMediationAvailable;

    /**
     * configuration service
     */
    public configuration = inject(configurationService);

    /**
     * modal service
     */
    private modal = inject(modal);

    /**
     * language service
     */
    private language = inject(language);

    /**
     * backend service
     */
    private backend = inject(backend);

    /**
     * toast service
     */
    private toast = inject(toast);

    /**
     * load the 2FA config and prompt for the passkey if requested
     */
    public ngOnInit(): void {
        this.load2FAConfig();

        if (this.passkeyAutoPromptUsername()) {
            this.loginWithPasskey(undefined, this.passkeyAutoPromptUsername());
        }
    }

    /**
     * show the 2FA code input and focus it
     * @param optional2FAMethods
     */
    public requireTwoFactorCode(optional2FAMethods?: Optional2FAMethodsI): void {
        this.twoFactorAuthCodeRequired.set(true);
        this.optional2FAMethods.set(optional2FAMethods ?? {});
        setTimeout(() => this.twoFactorInput()?.nativeElement.focus());
    }

    /**
     * set the 2FA code and emit the password credentials immediately
     * @param code
     */
    public submitTwoFactorCode(code: string): void {
        this.code2fa.set(code);
        this.twoFactorAuthCodeRequired.set(true);
        this.submit();
    }

    /**
     * emit the username and password credentials if both are entered
     */
    public submit(): void {
        if (!this.username() || !this.password()) return;

        this.credentials$.emit({
            type: 'credentials',
            username: this.username(),
            password: this.password(),
            code2fa: this.code2fa(),
            rememberDevice: this.rememberDevice(),
            keepMeLoggedIn: this.keepMeLoggedIn()
        });
    }

    /**
     * emit the token credentials received from an oauth2 service
     * @param token
     */
    public emitToken(token: { issuer: string, tokenObject: TokenObjectI, username?: string }): void {
        this.credentials$.emit({type: 'token', ...token} as LoginTokenCredentialsI);
    }

    /**
     * update the 2FA code and emit the credentials when the code is complete
     * @param code
     */
    public set2FACode(code: string): void {
        this.code2fa.set(code);
        if (code?.length == CODE_2FA_LENGTH) this.submit();
    }

    /**
     * load 2FA Config
     */
    private load2FAConfig(): void {
        const config: Config2FAI = this.configuration.getCapabilityConfig('login')?.twofactor;

        if (window._.isEmpty(config)) return;

        this.rememberDevice.set(config.onlogin.enforced == 'device_change');
        this.rememberDeviceVisible.set(config.onlogin.trustenabled && config.onlogin.enforced != 'always');
    }

    /**
     * prompt the passkey of the user and emit the passkey token credentials
     * @param event
     * @param username
     */
    public async loginWithPasskey(event?: MouseEvent, username?: string): Promise<void> {

        event?.preventDefault();

        if (!this.isPasskeySupported || !(await PublicKeyCredential.isConditionalMediationAvailable())) {
            return console.error('Passkey authentication Browser not supported.');
        }

        this.backend.postRequest('authentication/passkey/getArgs', null, {rpId: window.location.hostname, username}).subscribe({
            next: async getArgs => {
                if (getArgs.success === false) {
                    return console.error(getArgs.msg);
                }
                const accessToken = await this.getPasskeyAccessToken(getArgs);
                this.credentials$.emit({type: 'token', issuer: PASSKEY_ISSUER, tokenObject: {access_token: accessToken}, username});
            },
            error: () => this.toast.sendToast('ERR_FAILED_TO_EXECUTE', 'error')
        });
    }

    /**
     * check the credentials with the authenticator hardware and build the base64 access token for the server
     * @param getArgs
     */
    private async getPasskeyAccessToken(getArgs: Record<string, unknown>): Promise<string> {

        const secret = getArgs.secret;
        const credentialArgs = window._.omit(getArgs, 'secret');

        // replace binary base64 data with ArrayBuffer
        this.recursiveBase64StrToArrayBuffer(credentialArgs);

        const cred = await navigator.credentials.get(credentialArgs) as PublicKeyCredential;
        const response = cred.response as AuthenticatorAssertionResponse;

        const authenticatorAttestationResponse = {
            id: cred.rawId ? this.arrayBufferToBase64(cred.rawId) : null,
            clientDataJSON: response.clientDataJSON ? this.arrayBufferToBase64(response.clientDataJSON) : null,
            authenticatorData: response.authenticatorData ? this.arrayBufferToBase64(response.authenticatorData) : null,
            signature: response.signature ? this.arrayBufferToBase64(response.signature) : null,
            userHandle: response.userHandle ? this.arrayBufferToBase64(response.userHandle) : null,
            secret,
            rpId: window.location.hostname
        };

        return btoa(JSON.stringify(authenticatorAttestationResponse));
    }

    /**
     * convert RFC 1342-like base64 strings to array buffer
     * @param obj
     */
    private recursiveBase64StrToArrayBuffer(obj: unknown): void {
        const prefix = '=?BINARY?B?';
        const suffix = '?=';

        if (typeof obj !== 'object' || obj === null) return;

        const record = obj as Record<string, unknown>;

        for (const key in record) {
            const value = record[key];
            if (typeof value !== 'string') {
                this.recursiveBase64StrToArrayBuffer(value);
            } else if (value.startsWith(prefix) && value.endsWith(suffix)) {
                const binaryString = window.atob(value.substring(prefix.length, value.length - suffix.length));
                record[key] = Uint8Array.from(binaryString, char => char.charCodeAt(0)).buffer;
            }
        }
    }

    /**
     * Convert a ArrayBuffer to Base64
     * @param buffer
     */
    private arrayBufferToBase64(buffer: ArrayBuffer): string {
        return window.btoa(String.fromCharCode(...new Uint8Array(buffer)));
    }

    /**
     * resend the 2FA code with the given method after confirmation
     * @param method
     * @param event
     */
    public async resendAuthCode(method: 'sms' | 'email', event: MouseEvent): Promise<void> {

        // prevent processing propagated click from the enter press on the code input element
        if ((event as PointerEvent).pointerType != 'mouse') return;

        event.preventDefault();

        const confirmed = await firstValueFrom(this.modal.confirm(`${this.language.getLabel('LBL_TO')} ${this.optional2FAMethods()[method].address}`, 'MSG_RESEND_CODE_VIA_' + method.toUpperCase()));

        if (!confirmed) return;

        const sending = this.modal.await('LBL_SENDING');
        const body = {username: this.username(), password: this.password()};

        this.backend.postRequest(`authentication/2fa/${method}/send`, null, body).subscribe({
            next: () => {
                sending.next(true); sending.complete();
                this.toast.sendToast('LBL_SENT', 'success');
            },
            error: () => {
                sending.next(true); sending.complete();
                this.toast.sendToast('ERR_FAILED_TO_EXECUTE', 'error');
            }
        });
    }
}
