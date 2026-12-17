/**
 * @module ModuleUsers
 */
import {Component, ChangeDetectionStrategy, inject} from "@angular/core";
import {session} from "../../../services/session.service";
import {modal} from "../../../services/modal.service";
import {model} from "../../../services/model.service";
import {language} from "../../../services/language.service";
import {GlobalLoginChangePassword} from "../../../globalcomponents/components/globalloginchangepassword";

@Component({
    selector: "user-change-password-button",
    templateUrl: "../templates/userchangepasswordbutton.html",
    changeDetection: ChangeDetectionStrategy.Eager,
    standalone: false
})
export class UserChangePasswordButton {

    /**
     * session service
     */
    private session = inject(session);

    constructor(public language: language, public modal: modal, public model: model) {

    }

    /**
     * disabled for external auth only users and while impersonated
     */
    get disabled() {
        return this.model.getFieldValue('external_auth_only') == false || this.session.isImpersonated;
    }

    public execute() {
        this.modal.openStaticModal(GlobalLoginChangePassword);
    }

}
