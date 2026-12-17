import {
    ChangeDetectionStrategy,
    Component,
    ComponentRef,
    computed,
    inject,
    OnInit,
    output,
    signal
} from '@angular/core';
import {of} from 'rxjs';
import {catchError, switchMap} from 'rxjs/operators';
import {backend} from '../../../services/backend.service';
import {modal} from '../../../services/modal.service';
import {SecretsCryptoService} from '../../../services/secretscrypto.service';
import {session} from '../../../services/session.service';
import {toast} from '../../../services/toast.service';
import {ObjectListFilterI} from '../../../objectcomponents/interfaces/objectcomponents.interfaces';
import {SecretGrantableUserI, SecretGrantPayloadI, SecretRevealResponseI} from '../interfaces/spicesecrets.interfaces';
import {ObjectModalModuleLookup} from "../../../objectcomponents/components/objectmodalmodulelookup";

/**
 * modal to grant additional users decrypt access to an existing secret, without touching its ciphertext;
 * a user picked from the lookup is granted access immediately, there is no separate save step
 */
@Component({
    templateUrl: '../templates/spicesecretssharemodal.html',
    changeDetection: ChangeDetectionStrategy.OnPush,
    standalone: false,
})
export class SpiceSecretsShareModal implements OnInit {
    /**
     * emits the current granted-users list whenever it changes (after a share or a revoke), so the
     * caller can keep its own copy of the secret's "users" relationship in sync
     */
    public response = output<SecretGrantableUserI[]>();

    /**
     * the secret's id, set by the caller before this modal opens
     */
    public secretId: string;
    /**
     * the secret's display name, set by the caller before this modal opens
     */
    public secretName: string;
    /**
     * users already granted decrypt access to this secret, set by the caller from the secret's own
     * default-loaded relationship data - this modal never fetches the secret itself
     */
    public initialGrantedUsers: SecretGrantableUserI[] = [];
    /**
     * fixed filter restricting the user lookup to those with a secrets-vault key, set by the caller
     */
    public userLookupFilter: ObjectListFilterI;
    /**
     * modal wrapper reference, set by the modal service after this component is created
     */
    public self: ComponentRef<this>;

    /**
     * issues the reveal/grant/revoke HTTP requests
     */
    private backend = inject(backend);
    /**
     * the current user, used for ownership checks and as the passkey ceremony's username hint
     */
    private session = inject(session);
    /**
     * runs the passkey ceremony and performs the client-side envelope encryption
     */
    private crypto = inject(SecretsCryptoService);
    /**
     * shows success/error toasts
     */
    private toast = inject(toast);
    /**
     * opens the generic user lookup
     */
    private modal = inject(modal);

    /**
     * users currently granted decrypt access, mutated locally as grants are added or revoked
     */
    public grantedUsers = signal<SecretGrantableUserI[]>([]);
    /**
     * grantedUsers with the current user (the owner) sorted to the top, for display
     */
    public sortedGrantedUsers = computed(() => {
        const users = this.grantedUsers();
        return [...users].sort((a, b) => (this.isCurrentUser(b.id) ? 1 : 0) - (this.isCurrentUser(a.id) ? 1 : 0));
    });
    /**
     * true while newly picked users are being granted access
     */
    public sharing = signal(false);
    /**
     * id of the user whose grant is currently being revoked, if any
     */
    public revokingUserId = signal<string>(null);

    /**
     * seed grantedUsers from the list passed in by the caller
     */
    public ngOnInit(): void {
        this.grantedUsers.set(this.initialGrantedUsers);
    }

    /**
     * open the generic multiselect user lookup, restricted by userLookupFilter to users with a
     * secrets-vault key, and immediately grant access to whichever picked users are not already granted
     */
    public openUserLookup(): void {
        this.modal.openStaticModal(ObjectModalModuleLookup).subscribe(ref => {
            ref.instance.module = 'Users';
            ref.instance.multiselect = true;
            ref.instance.filter.set(this.userLookupFilter);
            ref.instance.selectedItems.subscribe((items: SecretGrantableUserI[]) => {
                const excludedIds = new Set([this.session.authData.userId, ...this.grantedUsers().map(user => user.id)]);
                const pickedOthers = items.filter(item => !excludedIds.has(item.id));
                if (pickedOthers.length > 0) {
                    this.shareWithUsers(pickedOthers);
                }
            });
        });
    }

    /**
     * revoke a user's decrypt grant; the backend returns the secret re-retrieved with its "users"
     * relationship resolved, so grantedUsers is refreshed from that response directly
     * @param userId
     */
    public revokeGrant(userId: string): void {
        this.revokingUserId.set(userId);

        this.backend.deleteRequest(`secrets/${this.secretId}/grants/${userId}`).pipe(
            catchError(error => {
                this.toast.sendToast('ERR_FAILED_TO_EXECUTE', 'error', this.crypto.describeError(error));
                return of(null);
            })
        ).subscribe(updatedSecret => {
            this.revokingUserId.set(null);
            if (!updatedSecret) {
                return;
            }

            this.grantedUsers.set(Object.values(updatedSecret.users?.beans ?? {}) as SecretGrantableUserI[]);
            this.response.emit(this.grantedUsers());
            this.toast.sendToast('LBL_SUCCESS', 'success');
        });
    }

    /**
     * close the modal
     */
    public close(): void {
        this.self.destroy();
    }

    /**
     * true if the given granted user is the current user - the owner's own grant is never revocable
     * from this modal
     * @param userId
     */
    public isCurrentUser(userId: string): boolean {
        return userId === this.session.authData.userId;
    }

    /**
     * unlock this secret's DEK with the current user's own grant, wrap it for every given user, and grant
     * them access immediately; the backend returns the secret re-retrieved with its "users" relationship
     * resolved, so grantedUsers is refreshed from that response directly rather than assumed locally
     * @param users
     */
    private shareWithUsers(users: SecretGrantableUserI[]): void {
        this.sharing.set(true);

        this.crypto.unlock(this.session.authData.userName).pipe(
            switchMap(keyPair => this.backend.getRequest(`secrets/${this.secretId}/reveal`).pipe(
                switchMap(ownGrant => this.buildGrantsPayload(keyPair.privateKey, ownGrant, users)))),
            switchMap(grants => this.backend.postRequest(`secrets/${this.secretId}/grants`, {}, {grants})),
            catchError(error => {
                this.sharing.set(false);
                this.toast.sendToast('ERR_FAILED_TO_EXECUTE', 'error', this.crypto.describeError(error));
                return of(null);
            })
        ).subscribe(updatedSecret => {
            this.sharing.set(false);
            if (!updatedSecret) {
                return;
            }
            this.grantedUsers.set(Object.values(updatedSecret.users?.beans ?? {}) as SecretGrantableUserI[]);
            this.response.emit(this.grantedUsers());
            this.toast.sendToast('LBL_SUCCESS', 'success');
        });
    }

    /**
     * unwrap the current user's own copy of the DEK, then wrap it again for every given recipient
     * @param myPrivateKey the current user's own derived private key
     * @param ownGrant this secret's ciphertext + the current user's own wrapped DEK, from the reveal endpoint
     * @param users the users to wrap the DEK for
     */
    private async buildGrantsPayload(myPrivateKey: CryptoKey, ownGrant: SecretRevealResponseI, users: SecretGrantableUserI[]): Promise<SecretGrantPayloadI[]> {
        const dek = await this.crypto.unwrapDek(myPrivateKey, ownGrant.wrappedDek, ownGrant.dekIv, ownGrant.ephemeralPublicKey);
        return this.crypto.wrapDekForUsers(dek, users.map(user => user.id));
    }
}
