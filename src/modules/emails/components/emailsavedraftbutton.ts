/**
 * @module ModuleEmails
 */

import {Component, EventEmitter, inject, Output, ChangeDetectionStrategy} from "@angular/core";
import {model} from "../../../services/model.service";
import {metadata} from "../../../services/metadata.service";
import {modal} from "../../../services/modal.service";
import {toast} from "../../../services/toast.service";
import {language} from "../../../services/language.service";
import {configurationService} from "../../../services/configuration.service";
import {modelattachments} from "../../../services/modelattachments.service";
import {emailsService} from "../services/emails.service";

@Component({
    selector: "email-save-draft-button",
    templateUrl: "../templates/emailsavedraftbutton.html",
    providers: [emailsService, modelattachments],
    changeDetection: ChangeDetectionStrategy.Eager,
    standalone: false
})
export class EmailSaveDraftButton {
    public actionconfig;
    @Output() public actionemitter = new EventEmitter();

    public saving: boolean = false;

    /**
     * saves the email as draft
     */
    private emails = inject(emailsService);

    constructor(
        public model: model,
        public metadata: metadata,
        public modal: modal,
        public toast: toast,
        public language: language,
    ) {
    }

    /**
     * hidden unless a draft is edited
     */
    get hidden(): boolean {
        const isDraft: boolean = ['draft', 'created'].includes(this.model.getField('status'));
        return !isDraft || !this.model.isEditing;
    }

    public execute() {
        this.saving = true;
        this.emails.saveDraft(this.model, !this.actionconfig?.noLoadingModal).subscribe({
            next: () => this.actionemitter.emit('emaildraftsaved'),
            error: () => this.saving = false
        });
    }
}