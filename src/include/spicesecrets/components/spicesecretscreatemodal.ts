import {ChangeDetectionStrategy, Component, ComponentRef, inject, OnInit, output, signal} from '@angular/core';
import {from, of} from 'rxjs';
import {catchError, switchMap} from 'rxjs/operators';
import {model} from '../../../services/model.service';
import {modal} from '../../../services/modal.service';
import {SecretsCryptoService} from '../../../services/secretscrypto.service';
import {session} from '../../../services/session.service';
import {toast} from '../../../services/toast.service';
import {view} from '../../../services/view.service';
import {ObjectListFilterI} from '../../../objectcomponents/interfaces/objectcomponents.interfaces';
import {SecretsKeyPairI} from '../../../globalcomponents/interfaces/globalcomponents.interfaces';
import {SecretGrantableUserI, SecretGrantPayloadI, SecretListItemI} from '../interfaces/spicesecrets.interfaces';
import {ObjectModalModuleLookup} from "../../../objectcomponents/components/objectmodalmodulelookup";

/**
 * modal to create a new secret, encrypting its value client-side and optionally granting other users decrypt access
 */
@Component({
    templateUrl: '../templates/spicesecretscreatemodal.html',
    providers: [model, view],
    changeDetection: ChangeDetectionStrategy.OnPush,
    standalone: false,
})
export class SpiceSecretsCreateModal implements OnInit {
    /**
     * emits the newly created secret's summary fields once the save completes
     */
    public response = output<SecretListItemI>();

    /**
     * the parent record's id, set by the caller before this modal opens
     */
    public parentId: string;
    /**
     * the parent record's module name, set by the caller before this modal opens
     */
    public parentType: string;
    /**
     * fixed filter restricting the user lookup to those with a secrets-vault key, set by the caller
     */
    public userLookupFilter: ObjectListFilterI;
    /**
     * modal wrapper reference, set by the modal service after this component is created
     */
    public self: ComponentRef<this>;

    /**
     * the secret record being created
     */
    public model = inject(model);
    /**
     * tracks this modal's own edit-mode state
     */
    public view = inject(view);

    /**
     * the current user, used as the first decrypt grant and to exclude from the user lookup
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
     * users selected to receive an initial decrypt grant, picked via the generic user lookup and
     * narrowed down to those eligible (have a secrets-vault public key)
     */
    public selectedUsers = signal<SecretGrantableUserI[]>([]);
    /**
     * true while the encrypt+save request is in flight
     */
    public saving = signal(false);

    /**
     * true if the name and secret value are both filled in and no save is already in flight
     */
    get canSave(): boolean {
        return !this.saving() && !!this.model.getField('name') && !!this.model.getField('secret');
    }

    /**
     * initialize the model in edit mode with the parent record already set
     */
    public ngOnInit(): void {
        this.model.module = 'Secrets';
        this.model.initialize();
        this.model.setField('parent_id', this.parentId);
        this.model.setField('parent_type', this.parentType);
        this.view.isEditable = true;
        this.view.setEditMode();
    }

    /**
     * open the generic multiselect user lookup, restricted by userLookupFilter to users with a
     * secrets-vault key, and merge the newly picked users into the current selection
     */
    public openUserLookup(): void {
        this.modal.openStaticModal(ObjectModalModuleLookup).subscribe(ref => {
            ref.instance.module = 'Users';
            ref.instance.multiselect = true;
            ref.instance.filter.set(this.userLookupFilter);
            ref.instance.selectedItems.subscribe((items: SecretGrantableUserI[]) => {
                const excludedIds = new Set([this.session.authData.userId, ...this.selectedUsers().map(user => user.id)]);
                const pickedOthers = items.filter(item => !excludedIds.has(item.id));
                this.selectedUsers.update(current => [...current, ...pickedOthers]);
            });
        });
    }

    /**
     * remove a previously selected user
     * @param userId
     */
    public removeSelectedUser(userId: string): void {
        this.selectedUsers.update(users => users.filter(user => user.id !== userId));
    }

    /**
     * encrypt the secret value client-side, wrap the DEK for the creator and every selected user, apply
     * the result onto the model's own "secret"/"iv"/"grants" fields, then save through the model service;
     * checks name/secret directly rather than model.validate(), since "iv" and "grants" are only ever
     * populated here, immediately before save, never editable through a form field
     */
    public save(): void {
        if (!this.canSave) {
            return;
        }
        this.saving.set(true);
        const awaitModal = this.modal.await('LBL_LOADING');

        this.crypto.unlock(this.session.authData.userName).pipe(
            switchMap(keyPair => from(this.applySecretFields(keyPair))),
            switchMap(() => this.model.save()),
            catchError(error => {
                this.saving.set(false);
                awaitModal.emit(true);
                this.toast.sendToast('ERR_FAILED_TO_EXECUTE', 'error', this.crypto.describeError(error));
                return of(false);
            })
        ).subscribe(success => {
            this.saving.set(false);
            awaitModal.emit(true);
            if (!success) {
                return;
            }
            this.toast.sendToast('LBL_SUCCESS', 'success');
            this.response.emit(this.model.data);
            this.self.destroy();
        });
    }

    /**
     * close the modal without saving
     */
    public cancel(): void {
        this.self.destroy();
    }

    /**
     * encrypt the value and wrap its DEK for the creator and every selected recipient, then overwrite the
     * model's "secret" field - which up to this point holds the plaintext typed into its field-container -
     * with the ciphertext, and set "iv"/"grants" too, so the following model.save() persists all three
     * @param keyPair the creator's own derived keypair
     */
    private async applySecretFields(keyPair: SecretsKeyPairI): Promise<void> {
        const plaintext = this.model.getField('secret');
        const dek = await this.crypto.generateDek();
        const {ciphertext, iv} = await this.crypto.encryptWithDek(dek, plaintext);

        const ownWrap = await this.crypto.wrapDekForRecipient(dek, keyPair.publicKeyBase64);
        const grants: SecretGrantPayloadI[] = [
            {userId: this.session.authData.userId, ...ownWrap},
            ...await this.crypto.wrapDekForUsers(dek, this.selectedUsers().map(user => user.id)),
        ];

        this.model.setField('secret', ciphertext);
        this.model.setField('iv', iv);
        this.model.setField('grants', grants);

        await this.applyBreakGlassGrant(dek);
    }

    /**
     * silently grant the system-wide break glass recovery key decrypt access to this secret, if one is
     * registered - stored directly on the record's own break_glass_* fields rather than through the
     * "grants"/"users" relationship, since the break glass key isn't tied to any Users record; the
     * creator is never shown this grant
     * @param dek
     */
    private async applyBreakGlassGrant(dek: CryptoKey): Promise<void> {
        const breakGlassPublicKey = await this.crypto.getBreakGlassPublicKey();
        if (!breakGlassPublicKey) {
            return;
        }

        const wrap = await this.crypto.wrapDekForRecipient(dek, breakGlassPublicKey);
        this.model.setField('break_glass_wrapped_dek', wrap.wrappedDek);
        this.model.setField('break_glass_dek_iv', wrap.dekIv);
        this.model.setField('break_glass_ephemeral_public_key', wrap.ephemeralPublicKey);
    }
}
