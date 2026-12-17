import {computed, DestroyRef, Directive, inject, Injector, signal} from '@angular/core';
import {Observable, of} from 'rxjs';
import {catchError, filter, switchMap, tap} from 'rxjs/operators';
import {backend} from '../../../services/backend.service';
import {language} from '../../../services/language.service';
import {metadata} from '../../../services/metadata.service';
import {model} from '../../../services/model.service';
import {modal} from '../../../services/modal.service';
import {SecretsCryptoService} from '../../../services/secretscrypto.service';
import {session} from '../../../services/session.service';
import {toast} from '../../../services/toast.service';
import {SpiceSecretsShareModal} from './spicesecretssharemodal';
import {ObjectListFilterI} from '../../../objectcomponents/interfaces/objectcomponents.interfaces';
import {SecretGrantableUserI, SecretListItemI} from '../interfaces/spicesecrets.interfaces';

/**
 * shared base of the secrets lists - holds the list and the passkey-gated reveal, copy, share and delete of its items
 */
@Directive()
export abstract class SpiceSecretsListBase {
    /**
     * how long a revealed value stays visible before it is automatically hidden again
     */
    private static readonly REVEAL_AUTO_HIDE_MS = 30000;

    /**
     * resolves module ACL for the view/edit/delete gates
     */
    public metadata = inject(metadata);

    /**
     * issues the reveal/copy HTTP requests
     */
    protected backend = inject(backend);
    /**
     * formats the copied-to-clipboard countdown message
     */
    protected language = inject(language);
    /**
     * the current user, used for ownership/decrypt-grant checks
     */
    protected session = inject(session);
    /**
     * runs the passkey ceremony and performs the client-side envelope encryption
     */
    protected crypto = inject(SecretsCryptoService);
    /**
     * opens the delete-confirm prompt and the create/share modals
     */
    protected modal = inject(modal);
    /**
     * shows success/error toasts
     */
    protected toast = inject(toast);
    /**
     * cleans up pending reveal/copy timeouts on destroy
     */
    protected destroyRef = inject(DestroyRef);
    /**
     * parent injector passed to modals opened from this list
     */
    protected injector = inject(Injector);

    /**
     * the secrets shown in the list
     */
    public items = signal<SecretListItemI[]>([]);
    /**
     * true while the secrets list is loading
     */
    public isLoading = signal<boolean>(false);
    /**
     * id of the secret currently running its reveal ceremony, if any
     */
    public revealingId = signal<string>(null);
    /**
     * decrypted plaintext values currently shown, keyed by secret id
     */
    public revealedValues = signal<Record<string, string>>({});
    /**
     * id of the secret currently being deleted, if any
     */
    public deletingId = signal<string>(null);
    /**
     * ids of every user eligible to be granted decrypt access, fetched once here and passed down to
     * the create/share modals' user lookup rather than each fetching it independently
     */
    public grantableUserIds = signal<string[]>([]);
    /**
     * filter restricting the create/share modals' user lookup to grantableUserIds
     */
    public userLookupFilter = computed<ObjectListFilterI>(() => ({
        logicaloperator: 'and',
        groupscope: 'all',
        conditions: [
            {field: 'id', operator: 'oneof', filtervalue: this.grantableUserIds()}
        ],
    }));

    /**
     * pending auto-hide timeouts, keyed by secret id
     */
    private revealTimeouts: Record<string, ReturnType<typeof setTimeout>> = {};
    /**
     * pending clipboard-clear timeouts, keyed by secret id - run their own independent 30 second
     * countdown from the moment of copying, separate from the reveal's own auto-hide countdown
     */
    private copyTimeouts: Record<string, ReturnType<typeof setTimeout>> = {};

    /**
     * loads the users eligible for a grant and clears every pending timeout on destroy
     */
    constructor() {
        this.crypto.getGrantableUserIds().then(userIds => this.grantableUserIds.set(userIds));
        this.destroyRef.onDestroy(() => {
            Object.values(this.revealTimeouts).forEach(timeout => clearTimeout(timeout));
            Object.values(this.copyTimeouts).forEach(timeout => clearTimeout(timeout));
        });
    }

    /**
     * true if the current user may add secrets
     */
    get aclCreate(): boolean {
        return this.metadata.checkModuleAcl('Secrets', 'create');
    }

    /**
     * true if the current user may share secrets
     */
    get aclEdit(): boolean {
        return this.metadata.checkModuleAcl('Secrets', 'edit');
    }

    /**
     * true if the current user has delete access to the Secrets module
     */
    get aclDelete(): boolean {
        return this.metadata.checkModuleAcl('Secrets', 'delete');
    }

    /**
     * true if the current user holds a decrypt grant for this secret, per its own default-loaded
     * "users" relationship data
     * @param secretItem
     */
    public canDecrypt(secretItem: SecretListItemI): boolean {
        return !!secretItem.users?.beans?.[this.session.authData.userId];
    }

    /**
     * true if the current user created this secret, and may therefore share or delete it
     * @param secretItem
     */
    public isOwner(secretItem: SecretListItemI): boolean {
        return secretItem.created_by === this.session.authData.userId;
    }

    /**
     * confirm and permanently delete a secret record, via a fresh model instance scoped to it, then
     * remove it from the list on success
     * @param secretItem
     */
    public deleteSecret(secretItem: SecretListItemI): void {
        this.modal.confirmDeleteRecord().pipe(
            filter(answer => !!answer),
            switchMap(() => {
                this.deletingId.set(secretItem.id);
                const itemModel = Injector.create({providers: [{provide: model}], parent: this.injector}).get(model);
                itemModel.module = 'Secrets';
                itemModel.id = secretItem.id;
                return itemModel.delete();
            }),
            catchError(error => {
                this.toast.sendToast('ERR_FAILED_TO_EXECUTE', 'error', this.crypto.describeError(error));
                return of(false);
            })
        ).subscribe(success => {
            this.deletingId.set(null);
            if (!success) {
                return;
            }
            this.items.update(items => items.filter(item => item.id !== secretItem.id));
            this.toast.sendToast('LBL_SUCCESS', 'success');
        });
    }

    /**
     * true while a decrypted value is currently shown for this secret
     * @param secretId
     */
    public isRevealed(secretId: string): boolean {
        return !!this.revealedValues()[secretId];
    }

    /**
     * copy the secret's value to the clipboard without showing it - if already revealed, copies the
     * shown value directly; otherwise runs the same passkey ceremony as the preview button but decrypts
     * "quietly", without displaying the value in the list
     * @param secretItem
     * @param force bypass the local canDecrypt check - triggered by a shift+click, for a break glass
     * holder who has no personal grant but whose reveal the backend may still accept
     */
    public copy(secretItem: SecretListItemI, force: boolean = false): void {
        if (this.isRevealed(secretItem.id)) {
            this.copyToClipboard(secretItem.id, this.revealedValues()[secretItem.id]);
            return;
        }
        this.decrypt(secretItem, false, force).subscribe(plaintext => {
            if (plaintext !== null) {
                this.copyToClipboard(secretItem.id, plaintext);
            }
        });
    }

    /**
     * hide an already-revealed value immediately and cancel its auto-hide timeout
     * @param secretId
     */
    public hide(secretId: string): void {
        clearTimeout(this.revealTimeouts[secretId]);
        delete this.revealTimeouts[secretId];
        this.revealedValues.update(values => {
            const next = {...values};
            delete next[secretId];
            return next;
        });
    }

    /**
     * run the passkey ceremony and decrypt one secret's value, auto-hiding it again after 30 seconds
     * @param secretItem
     * @param force bypass the local canDecrypt check - triggered by a shift+click, for a break glass
     * holder who has no personal grant but whose reveal the backend may still accept
     */
    public reveal(secretItem: SecretListItemI, force: boolean = false): void {
        if (this.isRevealed(secretItem.id)) {
            return this.hide(secretItem.id);
        }
        this.decrypt(secretItem, true, force).subscribe();
    }

    /**
     * open the share modal for one secret to grant additional users decrypt access, passing along the
     * users already granted from the secret's own default-loaded relationship data - no extra fetch;
     * keeps this item's own "users" relationship data in sync as the modal shares or revokes grants
     * @param secretItem
     */
    public openShareModal(secretItem: SecretListItemI): void {
        this.modal.openStaticModal(SpiceSecretsShareModal, true, this.injector).subscribe(ref => {
            ref.instance.secretId = secretItem.id;
            ref.instance.secretName = secretItem.name;
            ref.instance.initialGrantedUsers = Object.values(secretItem.users?.beans ?? {}) as SecretGrantableUserI[];
            ref.instance.userLookupFilter = this.userLookupFilter();
            ref.instance.response.subscribe(grantedUsers => this.updateSecretUsers(secretItem.id, grantedUsers));
        });
    }

    /**
     * copy a value to the clipboard, clearing it again after its own 30 second countdown - independent
     * of the reveal's own auto-hide countdown
     * @param secretId
     * @param value
     */
    private copyToClipboard(secretId: string, value: string): void {
        navigator.clipboard.writeText(value);
        clearTimeout(this.copyTimeouts[secretId]);
        this.copyTimeouts[secretId] = setTimeout(() => this.clearClipboard(secretId), SpiceSecretsListBase.REVEAL_AUTO_HIDE_MS);
        const seconds = SpiceSecretsListBase.REVEAL_AUTO_HIDE_MS / 1000;
        this.toast.sendToast(this.language.getLabelFormatted('MSG_COPIED_TO_CLIPBOARD_FOR_SECONDS', [seconds]), 'success');
    }

    /**
     * clear the clipboard once a copied value's own countdown expires
     * @param secretId
     */
    private clearClipboard(secretId: string): void {
        delete this.copyTimeouts[secretId];
        navigator.clipboard.writeText('').catch(() => {});
    }

    /**
     * run the passkey ceremony and decrypt one secret's value, emitting the plaintext (or null if
     * decryption failed, access is missing, or a reveal is already running for another secret)
     * @param secretItem
     * @param reveal whether to also store the value and show it in the list with its auto-hide timeout
     * @param force bypass the local canDecrypt check, run the passkey ceremony against the break glass
     * credential instead of the caller's own, and ask the backend for this secret's break glass grant
     * specifically (rather than the caller's own personal grant)
     */
    private decrypt(secretItem: SecretListItemI, reveal: boolean = true, force: boolean = false): Observable<string> {
        const secretId = secretItem.id;
        if (this.revealingId() || (!force && !this.canDecrypt(secretItem))) {
            return of(null);
        }

        this.revealingId.set(secretId);
        const awaitModal = this.modal.await('LBL_LOADING');

        return this.crypto.unlock(this.session.authData.userName, force).pipe(
            switchMap(keyPair => this.backend.getRequest(`secrets/${secretId}/reveal`, force ? {breakGlass: '1'} : {}).pipe(
                switchMap(response => this.crypto.unwrapDek(keyPair.privateKey, response.wrappedDek, response.dekIv, response.ephemeralPublicKey)
                    .then(dek => this.crypto.decryptWithDek(dek, response.ciphertext, response.iv)))
            )),
            catchError(error => {
                this.toast.sendToast('ERR_FAILED_TO_EXECUTE', 'error', this.crypto.describeError(error));
                return of(null);
            }),
            tap(plaintext => {
                this.revealingId.set(null);
                awaitModal.emit(true);
                if (plaintext !== null && reveal) {
                    this.revealedValues.update(values => ({...values, [secretId]: plaintext}));
                    this.revealTimeouts[secretId] = setTimeout(() => this.hide(secretId), SpiceSecretsListBase.REVEAL_AUTO_HIDE_MS);
                }
            })
        );
    }

    /**
     * replace one secret's "users" relationship data with a freshly granted-users list, keeping this
     * list's own view of who can decrypt it in sync with the share modal
     * @param secretId
     * @param grantedUsers
     */
    private updateSecretUsers(secretId: string, grantedUsers: SecretGrantableUserI[]): void {
        const beans = Object.fromEntries(grantedUsers.map(user => [user.id, user]));
        this.items.update(items => items.map(item => item.id === secretId ? {...item, users: {...item.users, beans}} : item));
    }
}
