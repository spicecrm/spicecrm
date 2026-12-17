import {ChangeDetectionStrategy, Component, ComponentRef, inject, signal, WritableSignal} from '@angular/core';
import {EMPTY, firstValueFrom, of} from 'rxjs';
import {catchError, exhaustMap, switchMap, tap} from 'rxjs/operators';
import {HttpErrorResponse} from '@angular/common/http';
import {outputToObservable} from '@angular/core/rxjs-interop';
import {backend} from '../../../services/backend.service';
import {modal} from '../../../services/modal.service';
import {GlobalLoginPasskeyModal} from '../../../globalcomponents/components/globalloginpasskeymodal';
import {GlobalReAuthModal} from '../../../globalcomponents/components/globalreauthmodal';
import {passkeyI} from '../interfaces/users.interfaces';

/**
 * lists a user's registered passkeys, letting them add, rename, or delete one
 */
@Component({
    selector: 'user-security-passkeys-modal',
    templateUrl: '../templates/usersecuritypasskeysmodal.html',
    changeDetection: ChangeDetectionStrategy.OnPush,
    standalone: false
})
export class UserSecurityPasskeysModal {
    /**
     * registered passkeys, shared by reference with the caller so changes here reflect back
     */
    public passkeys: WritableSignal<passkeyI[]> = signal([]);
    /**
     * id of the user these passkeys belong to
     */
    public userId: string;
    /**
     * reference to this modal instance
     */
    public self: ComponentRef<this>;
    /**
     * id of the passkey currently being renamed, if any
     */
    public editingPasskeyId = signal<string>(null);
    /**
     * staged name value while a passkey is being renamed
     */
    public editingName = signal<string>('');

    private backend = inject(backend);
    private modal = inject(modal);

    /**
     * close the modal
     */
    public close(): void {
        this.self.destroy();
    }

    /**
     * start registering a new passkey, the registration prompts the user to log in again
     */
    public startAdding(): void {
        this.modal.openStaticModal(GlobalLoginPasskeyModal, true).subscribe(modalRef => {
            modalRef.instance.onSuccess$.subscribe(passkey => {
                this.passkeys.set([...this.passkeys(), passkey]);
            });
        });
    }

    /**
     * begin renaming a passkey inline
     * @param passkey
     */
    public startRenaming(passkey: passkeyI): void {
        this.editingPasskeyId.set(passkey.id);
        this.editingName.set(passkey.name);
    }

    /**
     * cancel an in-progress rename without saving
     */
    public cancelRenaming(): void {
        this.editingPasskeyId.set(null);
    }

    /**
     * save the renamed passkey
     * @param passkey
     */
    public saveRenaming(passkey: passkeyI): void {
        const name = this.editingName();

        this.backend.putRequest(`authentication/passkey/${this.userId}/${passkey.id}`, null, {rpId: window.location.hostname, name}).subscribe({
            next: () => {
                passkey.name = name;
                this.editingPasskeyId.set(null);
                this.passkeys.set([...this.passkeys()]);
            },
            error: () => this.modal.toast.sendToast('ERR_FAILED_TO_EXECUTE', 'error')
        });
    }

    /**
     * delete a passkey after confirmation and re-authentication, warning first if this user currently holds a decrypt grant
     * on any secret - deleting it may make an old secrets-vault keypair permanently unrecoverable
     * @param passkey
     */
    public async deletePasskey(passkey: passkeyI): Promise<void> {
        const confirmed = await this.confirmPasskeyDeletion();
        if (!confirmed) return;

        this.modal.openStaticModal(GlobalReAuthModal, true).pipe(
            switchMap(ref => outputToObservable(ref.instance.credentialsSubmitted$).pipe(
                exhaustMap(reAuthHeaders => this.backend.deleteRequest(`authentication/passkey/${this.userId}/${passkey.id}`, {rpId: window.location.hostname}, undefined, reAuthHeaders).pipe(
                    tap(() => ref.instance.close()),
                    catchError((error: HttpErrorResponse) => {
                        if (!ref.instance.handleError(error)) {
                            this.modal.toast.sendToast('ERR_FAILED_TO_EXECUTE', 'error');
                            ref.instance.close();
                        }
                        return EMPTY;
                    })
                ))
            ))
        ).subscribe(() =>
            this.passkeys.set(this.passkeys().filter(p => p.id != passkey.id))
        );
    }

    /**
     * confirm deleting a passkey, warning with an error-themed dialog first if this user currently holds
     * a decrypt grant on any secret; falls back to the generic delete-confirm if the grant check itself
     * fails, rather than blocking deletion on a network hiccup
     */
    private async confirmPasskeyDeletion(): Promise<boolean> {
        const loadingModal = this.modal.await('LBL_LOADING');

        const hasGrants = await firstValueFrom(this.backend.getRequest('secrets/grants/mine').pipe(
            catchError(() => of(false))
        ));

        loadingModal.next(true);
        loadingModal.complete();

        if (hasGrants) {
            return firstValueFrom(this.modal.confirm(
                'MSG_PASSKEY_DELETE_HAS_GRANTS_CONFIRM',
                'MSG_PASSKEY_DELETE_HAS_GRANTS_CONFIRM',
                'error'
            ));
        }

        return firstValueFrom(this.modal.confirmDeleteRecord());
    }
}
