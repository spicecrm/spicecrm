/**
 * @module AdminComponentsModule
 */
import {Component, EventEmitter, inject, OnInit, signal, ChangeDetectionStrategy} from '@angular/core';
import {metadata} from '../../services/metadata.service';
import {language} from '../../services/language.service';
import {backend} from '../../services/backend.service';
import {modal} from '../../services/modal.service';
import {toast} from "../../services/toast.service";
import {currency} from "../../services/currency.service";
import {catchError, debounceTime, EMPTY, exhaustMap, firstValueFrom, from, Observable, of, Subject, switchMap, tap, throwError} from "rxjs";
import {HttpErrorResponse} from "@angular/common/http";
import {SecretsCryptoService} from '../../services/secretscrypto.service';
import {outputToObservable} from '@angular/core/rxjs-interop';
import {PasskeyCreateArgsI, SecretsKeyPairI} from '../../globalcomponents/interfaces/globalcomponents.interfaces';
import {BreakGlassMetadataI} from '../interfaces/admincomponents.interfaces';
import {GlobalReAuthModal} from '../../globalcomponents/components/globalreauthmodal';

declare var _;

@Component({
    selector: 'administration-general-setting',
    templateUrl: '../templates/administrationgeneralsettings.html',
    changeDetection: ChangeDetectionStrategy.Eager,
    standalone: false
})

export class AdministrationGeneralSettings implements OnInit {
    /**
     * array to catch the settings
     */
    public settings: any = {
        system: {
            name: '',
            site_url: '',
            unique_key: '',
            startup_mode: 'normal',
            edit_mode: 'none',
            proxy: ''
        },
        advanced: {
            stack_trace_errors: 0,
            dump_slow_queries: false,
            slow_query_time_msec: 0,
            upload_maxsize: 0,
            file_types: {},
            international_email_addresses: 0,
            translatable_fields: 0,
            encryption_passphrase: undefined,
            gateway_server_api_key: undefined,
            gateway_server_domain: undefined,
        },
        cache: {
            class: 'SpiceCacheFile',
            external_cache_disabled: false,
            redis_host: 'localhost',
            redis_port: 6379,
            memcached_host: 'localhost',
            memcached_port: 11211
        },
        logger: {
            level: '',
            file_name: 'spicecrm',
            file_ext: '',
            file_maxlogs: 10,
            file_maxsize: '10MB',
            file_suffix: ''
        },
        session: {
            class: '',
            redis_host: 'localhost',
            redis_port: 6379,
            gc_maxlifetime: 3600
        },
        validation: {
            guid: ''
        }
    };

    /**
     * action to perform (file types)
     */
    public actionToPerform: string;

    /**
     * file types to include/exclude
     */
    public fileTypes: any;

    /**
     *
     */
    public fileTypeChange$: Subject<string> = new Subject<string>();

    /**
     * available options from backend
     */
    public options: any = [];

    /**
     * currencies
     */

    public currencies: any = [];
    /**
     * loading boolean
     */
    public loading: boolean = true;

    /**
     * true if a system-wide secrets vault break glass recovery key is currently registered
     */
    public breakGlassActive = signal<boolean>(false);
    /**
     * the break glass key's authenticator name/icon, shown once registered
     */
    public breakGlassMetadata = signal<BreakGlassMetadataI>(null);

    /**
     * derives the break glass key's secrets-vault keypair from its passkey's own prf output
     */
    private secretsCrypto = inject(SecretsCryptoService);

    constructor(
        public metadata: metadata,
        public language: language,
        public backend: backend,
        public modal: modal,
        public toast: toast,
        public currency: currency,
    ) {
        this.fileTypeChange$
            .pipe(debounceTime(1000))
            .subscribe(() => this.buildFileTypeObject());
    }

    /**
     * backend get request for the contents of the config table, loads the currencies
     */
    public ngOnInit() {
        this.modal.openModal('SystemLoadingModal').subscribe(modalRef => {
            this.backend.getRequest('configuration/settings').subscribe(data => {

                this.settings = data;
                this.applyBreakGlassStatus(data.advanced);

                // switch stack_trace_errors
                switch (this.settings.advanced.international_email_addresses){
                    case true:
                        this.settings.advanced.stack_trace_errors = '2';
                        break;
                    case false:
                        this.settings.advanced.stack_trace_errors = '0';
                        break;
                }

                try {
                    const fileTypesString = data?.advanced?.file_types;
                    const parsedFileType = JSON.parse(fileTypesString);

                    if (parsedFileType && typeof parsedFileType === 'object' && !Array.isArray(parsedFileType)) {
                        const [key, value] = Object.entries(parsedFileType)[0] || [];
                        this.actionToPerform = key;
                        this.fileTypes = value;
                    }
                } catch (e) {
                    this.settings.advanced.file_types = {};
                }


                this._loglevels = this.settings.logger.level.split(',');
                this.loading = false;
                modalRef.instance.self.destroy();
            });
        });
    }

    public onFileTypesChange(value: string): void {
        this.fileTypeChange$.next(value);
    }

    /**
     * derive the break glass display signals from the loaded settings, then strip its raw fields back
     * out of the round-tripped settings object so an unrelated save never resends the masked public key
     * (or the untouched metadata/credential id) and overwrites the stored values with stale display data
     * @param advanced
     */
    private applyBreakGlassStatus(advanced: any): void {
        this.breakGlassActive.set(!!advanced.break_glass_public_key);
        this.breakGlassMetadata.set(advanced.break_glass_metadata ? JSON.parse(advanced.break_glass_metadata) : null);
        delete advanced.break_glass_public_key;
        delete advanced.break_glass_metadata;
        delete advanced.break_glass_credential_id;
    }

    /**
     * prompt the admin to log in again and run a passkey creation ceremony to register a new system-wide break glass recovery key, via the
     * same generic passkey endpoints a personal login passkey uses - but scoped to a freshly generated
     * owner id (systemOwned) rather than the current admin's own account, so the credential belongs to
     * no Users record and can never be used to log in as anyone; its secrets-vault keypair is derived
     * client-side from the credential's own prf output, so its private key never reaches the backend -
     * only the derived public key does, saved immediately via the existing settings save API rather than
     * waiting for the page's own Save button
     */
    public registerBreakGlassKey(): void {
        if (!navigator.credentials || !navigator.credentials.create) {
            this.toast.sendToast('ERR_FAILED_TO_EXECUTE', 'error');
            return;
        }

        const rpId = window.location.hostname;
        let loadingModal: EventEmitter<boolean>;

        this.modal.openStaticModal(GlobalReAuthModal, true).pipe(
            switchMap(ref => outputToObservable(ref.instance.credentialsSubmitted$).pipe(
                exhaustMap(reAuthHeaders => this.backend.postRequest('authentication/passkey/createArgs', {}, {rpId, systemOwned: true}, undefined, reAuthHeaders).pipe(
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
            tap(() => loadingModal = this.modal.await('LBL_PROCESSING')),
            switchMap((createArgs: PasskeyCreateArgsI) => this.createBreakGlassCredential(createArgs, rpId).pipe(catchError(() => of(null))))
        ).subscribe(res => {
            loadingModal.next(true);
            loadingModal.complete();
            if (!res) {
                this.toast.sendToast('ERR_FAILED_TO_EXECUTE', 'error');
                return;
            }
            this.settings.advanced.break_glass_public_key = res.publicKeyBase64;
            this.settings.advanced.break_glass_metadata = JSON.stringify(res.metadata);
            this.settings.advanced.break_glass_credential_id = res.credentialId;
            this.save();
            this.breakGlassActive.set(true);
            this.breakGlassMetadata.set(res.metadata);
        });
    }

    /**
     * run the create() ceremony against the given create args, derive the secrets-vault public key from
     * its own prf output (falling back to a second get() ceremony for authenticators that can't evaluate
     * prf during create()), and store that key against the break glass credential's own row in
     * authentication_passkeys - the canonical place a passkey's derived public key lives, same as for a
     * personal passkey; the config table copy saved by the caller afterwards is only a fast lookup used
     * by the create-secret flow
     * @param createArgs
     * @param rpId
     */
    private createBreakGlassCredential(createArgs: PasskeyCreateArgsI, rpId: string): Observable<{publicKeyBase64: string, metadata: BreakGlassMetadataI, credentialId: string}> {
        const secret = createArgs.secret;
        const publicKeyOptions = _.omit(createArgs, ['secret']);
        this.secretsCrypto.recursiveBase64StrToArrayBuffer(publicKeyOptions);

        return from(navigator.credentials.create(publicKeyOptions) as Promise<PublicKeyCredential>).pipe(
            switchMap(credential => {
                const prfOutput = this.secretsCrypto.extractPrfOutput(credential);
                const response = credential.response as AuthenticatorAttestationResponse;

                return this.backend.postRequest('authentication/passkey/processCreate', {}, {
                    rpId,
                    secret,
                    clientDataJSON: this.secretsCrypto.arrayBufferToBase64(response.clientDataJSON),
                    attestationObject: this.secretsCrypto.arrayBufferToBase64(response.attestationObject),
                }).pipe(
                    switchMap(processCreateResult => this.deriveBreakGlassKeyPair(prfOutput).pipe(
                        switchMap(keyPair => this.backend.postRequest('authentication/passkey/encryptionpublickey', {}, {
                            rpId,
                            systemOwned: true,
                            encryptionPublicKey: keyPair.publicKeyBase64,
                        }).pipe(
                            switchMap(() => of({
                                publicKeyBase64: keyPair.publicKeyBase64,
                                metadata: processCreateResult.metadata,
                                credentialId: processCreateResult.credentialId,
                            }))
                        ))
                    ))
                );
            })
        );
    }

    /**
     * derive the break glass keypair from the create() ceremony's own prf output when the authenticator
     * provided one, otherwise confirm and run a second, unscoped get() ceremony to obtain it - unscoped
     * (no username) rather than tied to the admin's own account, since the credential just registered
     * belongs to no Users record; breakGlass is set so the ceremony offers it even though it isn't yet
     * saved to config (the config save only happens once this whole registration succeeds)
     * @param prfOutput
     */
    private deriveBreakGlassKeyPair(prfOutput: ArrayBuffer | undefined): Observable<SecretsKeyPairI> {
        if (prfOutput) {
            return from(this.secretsCrypto.deriveKeyPairFromPrf(prfOutput));
        }

        return this.modal.confirm(
            this.language.getLabel('LBL_PASSKEY_VAULT_SETUP_CONFIRM', '', 'long'),
            this.language.getLabel('LBL_PASSKEY_VAULT_SETUP_CONFIRM')
        ).pipe(
            switchMap(confirmed => confirmed
                ? this.secretsCrypto.unlock('', true)
                : throwError(() => new Error('Break glass vault key setup declined.')))
        );
    }

    /**
     * confirm and clear the currently registered break glass recovery key by saving empty values for its
     * 3 settings fields immediately via the existing settings save API, exactly as registering it does;
     * warns with an error-themed dialog first if any secret currently carries a break glass grant
     */
    public removeBreakGlassKey(): void {
        this.confirmBreakGlassRemoval().then(confirmed => {
            if (!confirmed) {
                return;
            }
            this.settings.advanced.break_glass_public_key = '';
            this.settings.advanced.break_glass_metadata = '';
            this.settings.advanced.break_glass_credential_id = '';
            this.save();
            this.breakGlassActive.set(false);
            this.breakGlassMetadata.set(null);
        });
    }

    /**
     * confirm removing the break glass key, warning with an error-themed dialog first if any secret
     * currently carries a break glass grant - removing it permanently prevents that recovery path for
     * those secrets; falls back to the generic delete-confirm if the check itself fails
     */
    private async confirmBreakGlassRemoval(): Promise<boolean> {
        const loadingModal = this.modal.await('LBL_LOADING');

        const hasGrants = await firstValueFrom(this.backend.getRequest('secrets/breakglass/hasgrants').pipe(
            catchError(() => of(false))
        ));

        loadingModal.next(true);
        loadingModal.complete();

        if (hasGrants) {
            return firstValueFrom(this.modal.confirm(
                this.language.getLabel('MSG_BREAK_GLASS_REMOVE_HAS_GRANTS_CONFIRM', '', 'long'),
                this.language.getLabel('MSG_BREAK_GLASS_REMOVE_HAS_GRANTS_CONFIRM'),
                'error'
            ));
        }

        return firstValueFrom(this.modal.confirmDeleteRecord());
    }

    /**
     * build the file type object, example {"exclude": ".msg, .eml"}
     */
    public buildFileTypeObject(): void {
        if (this.actionToPerform && this.fileTypes) {
            const fileTypeConfig = { [this.actionToPerform]: this.fileTypes };
            this.settings.advanced.file_types = JSON.stringify(fileTypeConfig);
        } else {
            this.settings.advanced.file_types = {};
        }
    }

    /**
     * save the settings
     */
    public save() {
        this.modal.openModal('SystemLoadingModal').subscribe(modalRef => {
            this.backend.postRequest('configuration/settings', {}, this.settings).subscribe(response => {
                if (response.status) {
                    this.toast.sendToast(this.language.getLabel('LBL_SUCCESS'), 'success');
                } else {
                    this.toast.sendToast(this.language.getLabel('LBL_ERROR'), 'error');
                }
            });
            modalRef.instance.self.destroy();
        });
    }

    public _loglevels = [];

    get loglevels() {
        return this._loglevels;
    }

    set loglevels(levels) {
        this._loglevels = levels;
        this.settings.logger.level = levels.join(',');
    }

    /**
     * getter to strip the MB from the max size
     */
    get loggerMaxSize(){
        return (this.settings.logger.file_maxsize ?? '').replace('MB', '');
    }

    /**
     *setter to add the MB to the max size
     *
     * @param maxSize
     */
    set loggerMaxSize(maxSize){
        this.settings.logger.file_maxsize = maxSize + 'MB';
    }

    /**
     * getter/setter to expose validation.guid as a boolean for the short GUIDs checkbox
     */
    get shortGuid(): boolean {
        return this.settings.validation?.guid === 'short';
    }

    set shortGuid(value: boolean) {
        this.settings.validation.guid = value ? 'short' : '';
    }
}
