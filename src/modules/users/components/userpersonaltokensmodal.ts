import {ChangeDetectionStrategy, Component, ComponentRef, inject, signal, WritableSignal} from '@angular/core';
import {EMPTY} from 'rxjs';
import {catchError, exhaustMap, switchMap, tap} from 'rxjs/operators';
import {HttpErrorResponse} from '@angular/common/http';
import {outputToObservable} from '@angular/core/rxjs-interop';
import {backend} from '../../../services/backend.service';
import {modal} from '../../../services/modal.service';
import {language} from '../../../services/language.service';
import {modelutilities} from '../../../services/modelutilities.service';
import {userpreferences} from '../../../services/userpreferences.service';
import {GlobalReAuthModal} from '../../../globalcomponents/components/globalreauthmodal';
import {personalTokenI} from '../interfaces/users.interfaces';

declare var moment: any;

/**
 * lists the personal tokens of the current user and lets them create or delete one, a token is handed over to an api user that may impersonate the user with it
 */
@Component({
    selector: 'user-personal-tokens-modal',
    templateUrl: '../templates/userpersonaltokensmodal.html',
    standalone: false
})
export class UserPersonalTokensModal {
    /**
     * personal tokens, shared by reference with the caller so changes here reflect back
     */
    public personalTokens: WritableSignal<personalTokenI[]> = signal<personalTokenI[]>([]);
    /**
     * reference to this modal instance
     */
    public self: ComponentRef<this>;
    /**
     * whether a new token is currently being entered
     */
    public isAdding = signal<boolean>(false);
    /**
     * name of the token being entered
     */
    public newTokenName = signal<string>('');
    /**
     * validity of the token being entered in months, never for a token without expiry
     */
    public newTokenValidForMonths = signal<string>('3');

    /**
     * id of the token being entered
     */
    private newTokenId: string;
    /**
     * sends the requests to the backend
     */
    private backend = inject(backend);
    /**
     * opens the confirmation, re-authentication and info modals
     */
    private modal = inject(modal);
    /**
     * resolves the translated labels
     */
    private language = inject(language);
    /**
     * generates the id of a new token
     */
    private modelutilities = inject(modelutilities);
    /**
     * formats the dates of a token
     */
    private userPreferences = inject(userpreferences);

    /**
     * close the modal
     */
    public close(): void {
        this.self.destroy();
    }

    /**
     * start entering a new token
     */
    public startAdding(): void {
        this.newTokenId = this.modelutilities.generateGuid();
        this.newTokenName.set('');
        this.newTokenValidForMonths.set('3');
        this.isAdding.set(true);
    }

    /**
     * cancel entering a new token
     */
    public cancelAdding(): void {
        this.isAdding.set(false);
    }

    /**
     * create the new token after re-authentication, then copy its value to the clipboard and show it, the value can not be retrieved again
     */
    public saveNewToken(): void {
        const months = this.newTokenValidForMonths();
        const payload = {
            name: this.newTokenName(),
            expire_on: months == 'never' ? null : moment().add(months, 'months').utc().format('YYYY-MM-DD HH:mm:ss')
        };

        this.modal.openStaticModal(GlobalReAuthModal, true).pipe(
            switchMap(ref => outputToObservable(ref.instance.credentialsSubmitted$).pipe(
                exhaustMap(reAuthHeaders => this.backend.postRequest(`authentication/personaltokens/${this.newTokenId}`, {}, payload, undefined, reAuthHeaders).pipe(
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
        ).subscribe((token: personalTokenI) => this.handleTokenCreated(token));
    }

    /**
     * delete a token after confirmation, api keys can not impersonate the user with it anymore
     * @param token
     */
    public deleteToken(token: personalTokenI): void {
        this.modal.confirmDeleteRecord().pipe(
            switchMap(confirmed => confirmed ? this.backend.deleteRequest(`authentication/personaltokens/${token.id}`) : EMPTY)
        ).subscribe({
            next: () => this.personalTokens.set(this.personalTokens().filter(t => t.id != token.id)),
            error: () => this.modal.toast.sendToast('ERR_FAILED_TO_EXECUTE', 'error')
        });
    }

    /**
     * add the created token to the list, copy its value to the clipboard and show it once
     * @param token
     */
    private handleTokenCreated(token: personalTokenI): void {
        const value = token.value;

        navigator.clipboard.writeText(value);
        this.modal.toast.sendToast('LBL_COPIED_TO_CLIPBOARD', 'info');
        this.modal.info(`${this.language.getLabel('MSG_PERSONAL_TOKEN_CREATED_DESC', null, 'long')} \n\r ${value}`, 'LBL_PERSONAL_TOKEN_CREATED');

        delete token.value;
        token.date_entered = this.userPreferences.formatDateTime(token.date_entered);
        if (!!token.expire_on) {
            token.expire_on = this.userPreferences.formatDateTime(token.expire_on);
        }

        this.personalTokens.set([...this.personalTokens(), token]);
        this.isAdding.set(false);
    }
}
