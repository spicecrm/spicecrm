import {inject, Injectable, NgZone} from '@angular/core';
import {HttpErrorResponse} from '@angular/common/http';
import {firstValueFrom, from, Observable} from 'rxjs';
import {backend} from './backend.service';
import {language} from './language.service';
import {session} from './session.service';
import {
    SecretGrantWrapI,
    SecretsKeyPairI,
    SecretsVaultErrorCodeT,
    SecretUserGrantWrapI
} from '../globalcomponents/interfaces/globalcomponents.interfaces';

declare var _;

/**
 * a secrets-vault operation that failed in the browser for a reason the user can act on
 */
export class SecretsVaultError extends Error {
    /**
     * @param code why the operation failed
     */
    constructor(public code: SecretsVaultErrorCodeT) {
        super(code);
        this.name = 'SecretsVaultError';
    }
}

/**
 * derives a deterministic X25519 keypair from a user's passkey PRF output and performs all
 * client-side envelope encryption for the secrets vault (DEK generation, AES-GCM encrypt/decrypt,
 * ECDH wrap/unwrap of the DEK) - no plaintext secret, DEK, or private key is ever sent to the backend
 */
@Injectable({providedIn: 'root'})
export class SecretsCryptoService {

    /**
     * loads the getArgs and the stored public keys
     */
    private backend = inject(backend);
    /**
     * re-enters the Angular zone after the native passkey prompt
     */
    private ngZone = inject(NgZone);
    /**
     * translates the error reasons
     */
    private language = inject(language);
    /**
     * the current user, whose stored public key the derived key is checked against
     */
    private session = inject(session);

    /**
     * the label explaining each secrets-vault error code
     */
    private static readonly ERROR_LABELS: Record<SecretsVaultErrorCodeT, string> = {
        notSupported: 'MSG_SECRETS_NOT_SUPPORTED',
        passkeyFailed: 'MSG_SECRETS_PASSKEY_FAILED',
        noMatchingKey: 'MSG_SECRETS_NO_MATCHING_KEY',
        noAccess: 'MSG_SECRETS_NO_ACCESS',
        recipientsWithoutKey: 'MSG_SECRETS_RECIPIENTS_WITHOUT_KEY',
    };

  /**
     * HKDF info string separating this app's derived signing/encryption material from any other use
     */
    private static readonly KEYPAIR_INFO = 'secrets-vault-x25519-v1';
    /**
     * HKDF info string for the AES key derived from an ECDH shared secret
     */
    private static readonly WRAP_INFO = 'secrets-vault-wrap-v1';

    /**
     * true if this browser supports both the WebAuthn prf extension and WebCrypto X25519
     */
    public async isSupported(): Promise<boolean> {
        if (!window.PublicKeyCredential || !navigator.credentials?.get) {
            return false;
        }
        try {
            await crypto.subtle.generateKey({name: 'X25519'} as any, false, ['deriveBits']);
            return true;
        } catch {
            return false;
        }
    }

    /**
     * run a passkey ceremony to derive this user's secrets-vault keypair, failing with a SecretsVaultError
     * when the user has no registered key or the chosen passkey derives a different one (skipped for break glass)
     * @param username the current user's username, used to restrict the passkey prompt to their own credential
     * @param breakGlass also offer the system-wide break glass credential as an allowed credential -
     * only set this for the secrets vault's own break-glass unlock ceremony
     */
    public unlock(username: string, breakGlass: boolean = false): Observable<SecretsKeyPairI> {
        return from(this.unlockAsync(username, breakGlass));
    }

    /**
     * extract the prf extension output from a create()/get() credential, if the authenticator provided
     * one - some authenticators evaluate prf during passkey registration itself, letting a caller skip
     * a separate unlock() ceremony entirely
     * @param credential the credential returned by navigator.credentials.create()/get()
     */
    public extractPrfOutput(credential: PublicKeyCredential): ArrayBuffer | undefined {
        const extensionResults = credential.getClientExtensionResults() as any;
        return extensionResults?.prf?.results?.first;
    }

    /**
     * derive and register the secrets-vault keypair from a prf output already obtained elsewhere
     * (e.g. from the passkey registration ceremony itself), without running a new passkey ceremony
     * @param prfOutput
     */
    public registerPublicKeyFromPrf(prfOutput: ArrayBuffer): Observable<SecretsKeyPairI> {
        return from(this.deriveAndRegister(prfOutput));
    }

    /**
     * derive a secrets-vault keypair from a prf output already obtained elsewhere, without registering
     * it against any account - used for identities not tied to a Users record, e.g. the system-wide
     * break glass recovery key
     * @param prfOutput
     */
    public deriveKeyPairFromPrf(prfOutput: ArrayBuffer): Promise<SecretsKeyPairI> {
        return this.deriveKeyPair(prfOutput);
    }

    /**
     * run a passkey ceremony to derive and register this user's secrets-vault keypair - the fallback
     * for authenticators that can't evaluate prf during create(), so their public key still ends up
     * registered even though a second prompt was needed to obtain the prf output
     * @param username the current user's username, used to restrict the passkey prompt to their own credential
     */
    public unlockAndRegister(username: string): Observable<SecretsKeyPairI> {
        return from(this.unlockAndRegisterAsync(username));
    }

    /**
     * generate a fresh random AES-GCM data-encryption-key for one secret
     */
    public generateDek(): Promise<CryptoKey> {
        return crypto.subtle.generateKey({name: 'AES-GCM', length: 256}, true, ['encrypt', 'decrypt']);
    }

    /**
     * encrypt a secret's plaintext value with its DEK
     * @param dek
     * @param plaintext
     */
    public async encryptWithDek(dek: CryptoKey, plaintext: string): Promise<{ ciphertext: string, iv: string }> {
        const iv = crypto.getRandomValues(new Uint8Array(12));
        const ciphertextBuffer = await crypto.subtle.encrypt({name: 'AES-GCM', iv}, dek, new TextEncoder().encode(plaintext));
        return {ciphertext: this.arrayBufferToBase64(ciphertextBuffer), iv: this.arrayBufferToBase64(iv.buffer)};
    }

    /**
     * decrypt a secret's ciphertext with its DEK
     * @param dek
     * @param ciphertext
     * @param iv
     */
    public async decryptWithDek(dek: CryptoKey, ciphertext: string, iv: string): Promise<string> {
        const plaintextBuffer = await this.decryptOrFail(dek, iv, ciphertext);
        return new TextDecoder().decode(plaintextBuffer);
    }

    /**
     * wrap a DEK for one recipient using a fresh one-time ephemeral keypair (ECIES-style), so the
     * recipient can later unwrap it with only their own private key and the returned ephemeralPublicKey
     * @param dek
     * @param recipientPublicKeyBase64 the recipient's stored secrets-vault public key
     */
    public async wrapDekForRecipient(dek: CryptoKey, recipientPublicKeyBase64: string): Promise<SecretGrantWrapI> {
        const ephemeralKeyPair = await crypto.subtle.generateKey({name: 'X25519'} as any, true, ['deriveBits']) as CryptoKeyPair;
        const recipientPublicKey = await this.importPublicKey(recipientPublicKeyBase64);
        const sharedSecretBits = await crypto.subtle.deriveBits({name: 'X25519', public: recipientPublicKey} as any, ephemeralKeyPair.privateKey, 256);
        const wrappingKey = await this.deriveAesKeyFromSharedSecret(sharedSecretBits);

        const dekRaw = await crypto.subtle.exportKey('raw', dek);
        const iv = crypto.getRandomValues(new Uint8Array(12));
        const wrappedDekBuffer = await crypto.subtle.encrypt({name: 'AES-GCM', iv}, wrappingKey, dekRaw);

        const ephemeralPublicJwk = await crypto.subtle.exportKey('jwk', ephemeralKeyPair.privateKey) as JsonWebKey;

        return {
            wrappedDek: this.arrayBufferToBase64(wrappedDekBuffer),
            dekIv: this.arrayBufferToBase64(iv.buffer),
            ephemeralPublicKey: this.base64urlToBase64(ephemeralPublicJwk.x),
        };
    }

    /**
     * fetch several users' stored secrets-vault public keys in one request, so a DEK can be wrapped
     * for each of them without one request per recipient
     * @param userIds
     */
    public getRecipientPublicKeys(userIds: string[]): Promise<Record<string, string>> {
        return firstValueFrom(this.backend.postRequest('authentication/passkey/encryptionpublickeys', {}, {
            userIds,
            rpId: window.location.hostname
        }));
    }

    /**
     * fetch the ids of every user eligible to be granted decrypt access to a secret
     */
    public getGrantableUserIds(): Promise<string[]> {
        return firstValueFrom(this.backend.getRequest('authentication/passkey/grantableuserids', {rpId: window.location.hostname}));
    }

    /**
     * fetch the system-wide break glass recovery key's public key, if one is registered, so a newly
     * created secret can silently wrap a decrypt grant for it
     */
    public getBreakGlassPublicKey(): Promise<string | null> {
        return firstValueFrom(this.backend.getRequest('secrets/breakglass/publickey'));
    }

    /**
     * unwrap a grant's DEK using this user's own private key and the grant's stored ephemeralPublicKey
     * @param myPrivateKey
     * @param wrappedDek
     * @param dekIv
     * @param ephemeralPublicKeyBase64
     */
    public async unwrapDek(myPrivateKey: CryptoKey, wrappedDek: string, dekIv: string, ephemeralPublicKeyBase64: string): Promise<CryptoKey> {
        const ephemeralPublicKey = await this.importPublicKey(ephemeralPublicKeyBase64);
        const sharedSecretBits = await crypto.subtle.deriveBits({name: 'X25519', public: ephemeralPublicKey} as any, myPrivateKey, 256);
        const wrappingKey = await this.deriveAesKeyFromSharedSecret(sharedSecretBits);

        const dekRaw = await this.decryptOrFail(wrappingKey, dekIv, wrappedDek);
        return crypto.subtle.importKey('raw', dekRaw, {name: 'AES-GCM'}, true, ['encrypt', 'decrypt']);
    }

    /**
     * wrap a DEK for every given user with their stored public key, failing when one of them has none
     * @param dek
     * @param userIds
     */
    public async wrapDekForUsers(dek: CryptoKey, userIds: string[]): Promise<SecretUserGrantWrapI[]> {
        if (userIds.length === 0) return [];

        const publicKeysByUserId = await this.getRecipientPublicKeys(userIds);
        if (userIds.some(userId => !publicKeysByUserId[userId])) {
            throw new SecretsVaultError('recipientsWithoutKey');
        }

        const grants: SecretUserGrantWrapI[] = [];
        for (const userId of userIds) {
            grants.push({userId, ...await this.wrapDekForRecipient(dek, publicKeysByUserId[userId])});
        }
        return grants;
    }

    /**
     * the translated reason a secrets-vault operation failed, empty for an unexpected error so no internal detail is shown
     * @param error
     */
    public describeError(error: unknown): string {
        if (error instanceof SecretsVaultError) {
            return this.language.getLabel(SecretsCryptoService.ERROR_LABELS[error.code]);
        }
        if (error instanceof DOMException && error.name === 'NotSupportedError') {
            return this.language.getLabel(SecretsCryptoService.ERROR_LABELS.notSupported);
        }
        if (error instanceof HttpErrorResponse) {
            return this.describeBackendError(error);
        }
        return '';
    }

    /**
     * runs the passkey ceremony and derives the keypair from its prf output, without registering it
     * @param username
     * @param breakGlass also offer the system-wide break glass credential as an allowed credential
     */
    private async unlockAsync(username: string, breakGlass: boolean = false): Promise<SecretsKeyPairI> {
        if (breakGlass) {
            return this.deriveKeyPair(await this.runPrfCeremony(username, breakGlass));
        }

        const storedPublicKey = await this.getOwnStoredPublicKey();
        if (!storedPublicKey) {
            throw new SecretsVaultError('noMatchingKey');
        }
        const keyPair = await this.deriveKeyPair(await this.runPrfCeremony(username));
        if (keyPair.publicKeyBase64 !== storedPublicKey) {
            throw new SecretsVaultError('noMatchingKey');
        }
        return keyPair;
    }

    /**
     * the current user's stored secrets-vault public key for this site, null if none was registered
     */
    private getOwnStoredPublicKey(): Promise<string | null> {
        return firstValueFrom(this.backend.getRequest(`authentication/passkey/${this.session.authData.userId}/encryptionpublickey`, {rpId: window.location.hostname}));
    }

    /**
     * AES-GCM decrypt, failing with noAccess when the key does not belong to the data
     * @param key
     * @param iv base64 iv
     * @param data base64 ciphertext
     */
    private async decryptOrFail(key: CryptoKey, iv: string, data: string): Promise<ArrayBuffer> {
        try {
            return await crypto.subtle.decrypt({name: 'AES-GCM', iv: this.base64ToArrayBuffer(iv)}, key, this.base64ToArrayBuffer(data));
        } catch (error) {
            throw error instanceof DOMException && error.name === 'OperationError' ? new SecretsVaultError('noAccess') : error;
        }
    }

    /**
     * the translated reason of a failed backend request - one generic no-access reason for a missing and a forbidden secret,
     * the backend's user-facing label otherwise, never its raw message
     * @param error
     */
    private describeBackendError(error: HttpErrorResponse): string {
        if (error.status === 403 || error.status === 404) return this.language.getLabel(SecretsCryptoService.ERROR_LABELS.noAccess);
        const label = error.error?.error?.lbl;
        return label ? this.language.getLabel(label) : '';
    }

    /**
     * run the native passkey prompt, mapping a cancelled, timed out or failed prompt to a vault error
     * @param publicKeyOptions
     */
    private async getAssertion(publicKeyOptions: CredentialRequestOptions): Promise<PublicKeyCredential> {
        if (!window.PublicKeyCredential || !navigator.credentials?.get) {
            throw new SecretsVaultError('notSupported');
        }
        try {
            // navigator.credentials.get() invokes native WebAuthn/platform-authenticator UI; zone.js can
            // lose track of its promise continuation, so re-enter the Angular zone explicitly - otherwise
            // everything chained after this (backend calls, signal writes) never triggers a CD tick
            return await this.ngZone.run(() => navigator.credentials.get(publicKeyOptions)) as PublicKeyCredential;
        } catch {
            throw new SecretsVaultError('passkeyFailed');
        }
    }

    /**
     * runs the passkey ceremony, derives the keypair from its prf output, and registers the public key -
     * used when create() couldn't evaluate prf itself, so registration still needs its own ceremony
     * @param username
     */
    private async unlockAndRegisterAsync(username: string): Promise<SecretsKeyPairI> {
        return this.deriveAndRegister(await this.runPrfCeremony(username));
    }

    /**
     * run a get() passkey ceremony and return its prf extension output
     * @param username the current user's username, used to restrict the passkey prompt to their own credential
     * @param breakGlass also offer the system-wide break glass credential as an allowed credential
     */
    private async runPrfCeremony(username: string, breakGlass: boolean = false): Promise<ArrayBuffer> {
        const rpId = window.location.hostname;
        const getArgs = await firstValueFrom(this.backend.postRequest('authentication/passkey/getArgs', {}, {rpId, username, breakGlass}));

        const secret = getArgs.secret;
        const publicKeyOptions = _.omit(getArgs, ['secret']);
        this.recursiveBase64StrToArrayBuffer(publicKeyOptions);

        const assertion = await this.getAssertion(publicKeyOptions);
        const prfOutput = this.extractPrfOutput(assertion);

        if (!prfOutput) {
            throw new SecretsVaultError('notSupported');
        }

        return prfOutput;
    }

    /**
     * derive the keypair from a prf output and upsert its public key on the backend
     * @param prfOutput
     */
    private async deriveAndRegister(prfOutput: ArrayBuffer): Promise<SecretsKeyPairI> {
        const keyPair = await this.deriveKeyPair(prfOutput);
        await firstValueFrom(this.backend.postRequest('authentication/passkey/encryptionpublickey', {}, {
            rpId: window.location.hostname,
            encryptionPublicKey: keyPair.publicKeyBase64
        }));

        return keyPair;
    }

    /**
     * deterministically derive the secrets-vault X25519 keypair from a passkey prf output
     * @param prfOutput
     */
    private async deriveKeyPair(prfOutput: ArrayBuffer): Promise<SecretsKeyPairI> {
        const hkdfKey = await crypto.subtle.importKey('raw', prfOutput, 'HKDF', false, ['deriveBits']);
        const rawPrivateKeyBits = await crypto.subtle.deriveBits(
            {name: 'HKDF', hash: 'SHA-256', salt: new Uint8Array(0), info: new TextEncoder().encode(SecretsCryptoService.KEYPAIR_INFO)},
            hkdfKey,
            256
        );
        const privateKey = await crypto.subtle.importKey('pkcs8', this.rawX25519PrivateKeyToPkcs8(rawPrivateKeyBits), {name: 'X25519'} as any, true, ['deriveBits']);
        const jwk = await crypto.subtle.exportKey('jwk', privateKey) as JsonWebKey;

        return {privateKey, publicKeyBase64: this.base64urlToBase64(jwk.x)};
    }

    /**
     * fixed ASN.1 prefix for a PKCS8-wrapped raw X25519 private key (32-byte scalar) - WebCrypto's
     * X25519 importKey only accepts private keys via 'pkcs8', not 'raw', unlike public keys
     */
    private static readonly X25519_PKCS8_PREFIX = new Uint8Array([
        0x30, 0x2e, 0x02, 0x01, 0x00, 0x30, 0x05, 0x06, 0x03, 0x2b, 0x65, 0x6e, 0x04, 0x22, 0x04, 0x20,
    ]);

    /**
     * wrap a raw 32-byte X25519 private scalar in the fixed PKCS8 envelope importKey requires
     * @param rawPrivateKeyBits
     */
    private rawX25519PrivateKeyToPkcs8(rawPrivateKeyBits: ArrayBuffer): ArrayBuffer {
        const pkcs8 = new Uint8Array(SecretsCryptoService.X25519_PKCS8_PREFIX.length + rawPrivateKeyBits.byteLength);
        pkcs8.set(SecretsCryptoService.X25519_PKCS8_PREFIX, 0);
        pkcs8.set(new Uint8Array(rawPrivateKeyBits), SecretsCryptoService.X25519_PKCS8_PREFIX.length);
        return pkcs8.buffer;
    }

    /**
     * import a raw X25519 public key from its base64 form
     * @param base64
     */
    private importPublicKey(base64: string): Promise<CryptoKey> {
        return crypto.subtle.importKey('raw', this.base64ToArrayBuffer(base64), {name: 'X25519'} as any, false, []);
    }

    /**
     * derive an AES-GCM wrapping key from a raw ECDH shared secret via HKDF
     * @param sharedSecretBits
     */
    private async deriveAesKeyFromSharedSecret(sharedSecretBits: ArrayBuffer): Promise<CryptoKey> {
        const hkdfKey = await crypto.subtle.importKey('raw', sharedSecretBits, 'HKDF', false, ['deriveKey']);
        return crypto.subtle.deriveKey(
            {name: 'HKDF', hash: 'SHA-256', salt: new Uint8Array(0), info: new TextEncoder().encode(SecretsCryptoService.WRAP_INFO)},
            hkdfKey,
            {name: 'AES-GCM', length: 256},
            false,
            ['encrypt', 'decrypt']
        );
    }

    /**
     * convert an ArrayBuffer to a standard base64 string
     * @param buffer
     */
    public arrayBufferToBase64(buffer: ArrayBuffer): string {
        let binary = '';
        const bytes = new Uint8Array(buffer);
        for (let i = 0; i < bytes.byteLength; i++) {
            binary += String.fromCharCode(bytes[i]);
        }
        return window.btoa(binary);
    }

    /**
     * convert a standard base64 string to an ArrayBuffer
     * @param base64
     */
    public base64ToArrayBuffer(base64: string): ArrayBuffer {
        const binary = window.atob(base64);
        const bytes = new Uint8Array(binary.length);
        for (let i = 0; i < binary.length; i++) {
            bytes[i] = binary.charCodeAt(i);
        }
        return bytes.buffer;
    }

    /**
     * convert a base64url string (as used in JWK x/d fields) to standard base64
     * @param base64url
     */
    private base64urlToBase64(base64url: string): string {
        const padded = base64url.replace(/-/g, '+').replace(/_/g, '/');
        return padded + '=='.slice(0, (4 - padded.length % 4) % 4);
    }

    /**
     * convert RFC 1342-like base64 strings returned by the backend's WebAuthn args into ArrayBuffers,
     * matching the tagging convention produced by the vendored lbuchs/webauthn PHP library
     * @param obj
     */
    public recursiveBase64StrToArrayBuffer(obj: any): void {
        const prefix = '=?BINARY?B?';
        const suffix = '?=';
        if (typeof obj === 'object') {
            for (const key in obj) {
                if (typeof obj[key] === 'string') {
                    const str = obj[key];
                    if (str.substring(0, prefix.length) === prefix && str.substring(str.length - suffix.length) === suffix) {
                        obj[key] = this.base64ToArrayBuffer(str.substring(prefix.length, str.length - suffix.length));
                    }
                } else {
                    this.recursiveBase64StrToArrayBuffer(obj[key]);
                }
            }
        }
    }
}
