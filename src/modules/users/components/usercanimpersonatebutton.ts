import {Component, ChangeDetectionStrategy, computed, inject, Signal} from '@angular/core';
import {toSignal} from '@angular/core/rxjs-interop';
import {ObjectActionSetItemBase} from "../../../objectcomponents/interfaces/objectactionsetitembase";
import {backend} from "../../../services/backend.service";
import {modal} from "../../../services/modal.service";
import {session} from "../../../services/session.service";
import {toast} from "../../../services/toast.service";

/**
 * actionset button that lets an admin enable or disable a user's ability to be impersonated
 */
@Component({
    selector: 'user-can-impersonate-button',
    templateUrl: '../templates/usercanimpersonatebutton.html',
    changeDetection: ChangeDetectionStrategy.OnPush,
    standalone: false
})
export class UserCanImpersonateButton extends ObjectActionSetItemBase {
    /**
     * reference to backend service
     * @private
     */
    private backend = inject(backend);
    /**
     * reference to modal service
     * @private
     */
    private modal = inject(modal);
    /**
     * reference to session service
     * @private
     */
    private session = inject(session);
    /**
     * reference to toast service
     * @private
     */
    private toast = inject(toast);
    /**
     * model data as a signal, kept in sync whenever the model reloads or a field changes
     * @private
     */
    private data: Signal<any> = toSignal(this.model.data$, {initialValue: this.model.data, equal: () => false});
    /**
     * whether the user currently may be impersonated
     */
    public canImpersonate = computed(() => !!this.data()?.can_impersonate);

    /**
     * hidden unless the current user is an admin
     */
    get hidden(): boolean {
        return super.hidden || !this.session.isAdmin;
    }

    /**
     * label reflecting the action that executing the button will perform
     */
    get actionLabel(): string {
        return this.canImpersonate() ? 'LBL_DISABLE_CAN_IMPERSONATE' : 'LBL_ENABLE_CAN_IMPERSONATE';
    }

    /**
     * toggle the can_impersonate flag on the user
     */
    public execute(): void {
        const enabling = !this.canImpersonate();
        const spinner = this.modal.await(this.actionLabel);

        const request$ = enabling ?
            this.backend.putRequest(`module/Users/${this.model.id}/canimpersonate`) :
            this.backend.deleteRequest(`module/Users/${this.model.id}/canimpersonate`);

        request$.subscribe({
            next: () => {
                this.model.setField('can_impersonate', enabling ? 1 : 0);
                spinner.next(true);
                spinner.complete();
            },
            error: () => {
                spinner.next(true);
                spinner.complete();
                this.toast.sendToast('ERR_FAILED_TO_EXECUTE', 'error');
            }
        });
    }
}
