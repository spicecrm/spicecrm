import {Component, ChangeDetectionStrategy, inject, Injector, WritableSignal, signal} from '@angular/core';
import {ObjectActionSetItemBase} from "../../../objectcomponents/interfaces/objectactionsetitembase";
import {modal} from "../../../services/modal.service";
import {UserScopesModal} from "./userscopesmodal";
import {userScopeI} from "../interfaces/users.interfaces";
import {backend} from "../../../services/backend.service";
import {session} from "../../../services/session.service";

/**
 * standalone action-set button opening the user scopes management modal, for use as a record-view action button (admin configurable)
 */
@Component({
    selector: 'user-scopes-button',
    templateUrl: '../templates/userscopesbutton.html',
    changeDetection: ChangeDetectionStrategy.OnPush,
    standalone: false
})
export class UserScopesButton extends ObjectActionSetItemBase {
    /**
     * reference to modal service
     * @private
     */
    private modal = inject(modal);
    /**
     * reference to backend service
     * @private
     */
    private backend = inject(backend);
    /**
     * reference to injector service
     * @private
     */
    private injector = inject(Injector);

    /**
     * session service
     */
    private session = inject(session);
    /**
     * disabled while impersonated
     */
    get disabled(): boolean {
        return super.disabled || this.session.isImpersonated;
    }

    /**
     * granted user scopes array
     */
    public userScopes: WritableSignal<userScopeI[]> = signal([]);

    public ngOnInit() {
        this.loadUserScopes();
    }

    get hidden(): boolean {
        return super.hidden || this.model.getField('is_api_user') != 1;
    }

    /**
     * open the user scopes modal
     */
    public execute() {
        this.modal.openStaticModal(UserScopesModal, true, this.injector).subscribe(modalRef => {
            modalRef.instance.userId = this.model.id;
            modalRef.instance.userScopes = this.userScopes;
        });
    }

    /**
     * load the granted user scopes
     */
    public loadUserScopes() {
        this.backend.getRequest(`authentication/scopes/${this.model.id}`).subscribe({
            next: (res) => this.userScopes.set(res),
        });
    }
}
