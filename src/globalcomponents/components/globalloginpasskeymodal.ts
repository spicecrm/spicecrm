import {Component, ComponentRef, EventEmitter, inject, output} from '@angular/core';
import {HttpErrorResponse} from '@angular/common/http';
import {Platform} from '@angular/cdk/platform';
import {outputToObservable} from '@angular/core/rxjs-interop';
import {backend} from "../../services/backend.service";
import {ModalComponentI} from "../../objectcomponents/interfaces/objectcomponents.interfaces";
import {toast} from "../../services/toast.service";
import {EMPTY, from, Observable, of} from "rxjs";
import {catchError, exhaustMap, map, switchMap, tap} from "rxjs/operators";
import {modal} from "../../services/modal.service";
import {SecretsCryptoService} from '../../services/secretscrypto.service';
import {session} from "../../services/session.service";
import {GlobalReAuthModal} from './globalreauthmodal';
import {PasskeyCreateArgsI, PasskeyProcessCreateResultI, PasskeyRegistrationI} from '../interfaces/globalcomponents.interfaces';

/**
 * registers a new passkey for the current user after re-authentication, including the secrets-vault keypair derived from it
 */
@Component({
    selector: 'global-login-passkey-modal',
    templateUrl: '../templates/globalloginpasskeymodal.html',
    standalone: false
})

export class GlobalLoginPasskeyModal implements ModalComponentI {
    /**
     * emits the registered passkey on success
     */
    public onSuccess$ = output<PasskeyRegistrationI>();
    /**
     * reference to self
     */
    public self: ComponentRef<this>;

    /**
     * derives and registers the secrets-vault keypair right after passkey registration succeeds
     */
    private secretsCrypto = inject(SecretsCryptoService);
    /**
     * current user session, used to scope the secrets-vault keypair derivation to this user
     */
    private session = inject(session);
    /**
     * browser/OS feature detection, used to guess a readable default name for a newly registered passkey
     */
    private platform = inject(Platform);
    /**
     * backend service
     */
    private backend = inject(backend);
    /**
     * modal service
     */
    private modal = inject(modal);
    /**
     * toast service
     */
    private toast = inject(toast);

    /**
     * create a new passkey, prompts the user to log in again first
     */
    public createRegistration(): void {

        if (!navigator.credentials || !navigator.credentials.create) {
            return console.error('Passkey authentication Browser not supported.');
        }

        let loading: EventEmitter<boolean>;

        this.modal.openStaticModal(GlobalReAuthModal, true).pipe(
            switchMap(ref => outputToObservable(ref.instance.credentialsSubmitted$).pipe(
                exhaustMap(reAuthHeaders => this.backend.postRequest('authentication/passkey/createArgs', null, {rpId: window.location.hostname}, undefined, reAuthHeaders).pipe(
                    tap(() => ref.instance.close()),
                    catchError((error: HttpErrorResponse) => {
                        if (!ref.instance.handleError(error)) {
                            this.toast.sendToast('ERR_FAILED_TO_EXECUTE', 'error');
                            ref.instance.close();
                        }
                        return EMPTY;
                    })
                ))
            )),
            tap(() => loading = this.modal.await('LBL_PROCESSING')),
            switchMap((createArgs: PasskeyCreateArgsI) => this.registerPasskey(createArgs).pipe(catchError(() => of(null))))
        ).subscribe(registration => {
            loading.next(true);
            loading.complete();

            if (registration === undefined) return;

            if (!registration) {
                this.toast.sendToast('ERR_FAILED_TO_EXECUTE', 'error');
                this.cancel();
                return;
            }

            this.toast.sendToast('LBL_SUCCESS', 'success');
            this.onSuccess$.emit({id: registration.id, name: registration.name, metadata: registration.metadata});
            this.cancel();
        });
    }

    /**
     * run the create() ceremony and register the credential with its secrets-vault key, emits undefined when the user cancels the ceremony and null when the registration failed or the vault setup was declined
     * @param createArgs
     */
    private registerPasskey(createArgs: PasskeyCreateArgsI): Observable<PasskeyProcessCreateResultI | null | undefined> {
        if (createArgs.success === false) {
            console.error('passkey create args error: ', createArgs.msg || 'unknown error occured');
            return of(null);
        }

        const publicKeyOptions = window._.omit(createArgs, ['secret']);
        this.secretsCrypto.recursiveBase64StrToArrayBuffer(publicKeyOptions);

        return from(navigator.credentials.create(publicKeyOptions) as Promise<PublicKeyCredential>).pipe(
            catchError(() => of(undefined)),
            switchMap(credential => {
                if (!credential) return of(undefined);

                const prfOutput = this.secretsCrypto.extractPrfOutput(credential);

                return this.confirmVaultSetup(prfOutput).pipe(
                    switchMap(confirmed => confirmed
                        ? this.processCreate(credential, createArgs.secret).pipe(
                            switchMap(result => result.success ? this.registerSecretsVaultKey(prfOutput).pipe(map(() => result)) : this.logProcessCreateError(result))
                        )
                        : of(null))
                );
            })
        );
    }

    /**
     * send the created credential to the backend to register it
     * @param credential
     * @param secret
     */
    private processCreate(credential: PublicKeyCredential, secret: string): Observable<PasskeyProcessCreateResultI> {
        const response = credential.response as AuthenticatorAttestationResponse;

        return this.backend.postRequest('authentication/passkey/processCreate', null, {
            transports: response.getTransports ? response.getTransports() : null,
            clientDataJSON: response.clientDataJSON ? this.secretsCrypto.arrayBufferToBase64(response.clientDataJSON) : null,
            attestationObject: response.attestationObject ? this.secretsCrypto.arrayBufferToBase64(response.attestationObject) : null,
            secret,
            rpId: window.location.hostname,
            name: this.guessDeviceName()
        });
    }

    /**
     * log the error of a failed credential registration
     * @param result
     */
    private logProcessCreateError(result: PasskeyProcessCreateResultI): Observable<null> {
        console.error('passkey create args error: ', result.msg || 'unknown error occured');
        return of(null);
    }

    /**
     * confirm the second passkey prompt of the secrets-vault setup when the authenticator did not return a prf output during create(), declining it cancels the registration
     * @param prfOutput
     */
    private confirmVaultSetup(prfOutput: ArrayBuffer | undefined): Observable<boolean> {
        if (prfOutput) return of(true);

        return this.modal.confirm('LBL_PASSKEY_VAULT_SETUP_CONFIRM', 'LBL_PASSKEY_VAULT_SETUP_CONFIRM');
    }

    /**
     * derive and register this user's secrets-vault public key from the prf output of the create() ceremony, or with a second passkey prompt when there is none; failures are swallowed so they never block the passkey registration
     * @param prfOutput
     */
    private registerSecretsVaultKey(prfOutput: ArrayBuffer | undefined): Observable<boolean> {
        const keyRegistration = prfOutput
            ? this.secretsCrypto.registerPublicKeyFromPrf(prfOutput)
            : this.secretsCrypto.unlockAndRegister(this.session.authData.userName);

        return keyRegistration.pipe(map(() => true), catchError(() => of(true)));
    }

    /**
     * close the modal
     */
    public cancel(): void {
        this.self.destroy();
    }

    /**
     * best-effort guess of a human-readable device/browser label used as the passkey's default name,
     * e.g. "Chrome on Android" - the user can rename it later
     */
    private guessDeviceName(): string {
        let device = 'Desktop';
        if (this.platform.IOS) device = 'iPhone';
        else if (this.platform.ANDROID) device = 'Android';

        let browser = 'Browser';
        if (this.platform.EDGE) browser = 'Edge';
        else if (this.platform.FIREFOX) browser = 'Firefox';
        else if (this.platform.SAFARI) browser = 'Safari';
        else if (this.platform.BLINK) browser = 'Chrome';

        return `${browser} on ${device}`;
    }
}
