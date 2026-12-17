/**
 * @module ModuleEmails
 */

import {Component, EventEmitter, inject, Output, ChangeDetectionStrategy} from "@angular/core";
import {model} from "../../../services/model.service";
import {modal} from "../../../services/modal.service";
import {metadata} from "../../../services/metadata.service";
import { toast } from '../../../services/toast.service';
import { language } from '../../../services/language.service';
import {configurationService} from "../../../services/configuration.service";
import {modelattachments} from "../../../services/modelattachments.service";
import {emailsService} from "../services/emails.service";

/**
 * this renders a button as part of an actionset to send an email
 *
 */
@Component({
    selector: "email-send-button",
    templateUrl: "../templates/emailsendbutton.html",
    providers: [emailsService, modelattachments],
    changeDetection: ChangeDetectionStrategy.Eager,
    standalone: false
})
export class EmailSendButton {
    // public object_module_name: string;
    public actionconfig; // can be set inside actionsets...
    @Output() public actionemitter = new EventEmitter();

    /**
     * inidcates that we are sending
     */
    public sending: boolean = false;

    /**
     * checks and sends the email
     */
    private emails = inject(emailsService);

    constructor(
        public model: model,
        public metadata: metadata,
        public modal: modal,
        public toast: toast,
        public language: language,
        public configuration: configurationService
    ) {

    }

    get hidden() {
        return this.model.getField('status') != 'draft' && this.model.getField('status') != 'created';
    }

    /**
     * a getter that returns the disabled status. This getter checks if all data are available
     */
    get disabled() {
        return !this.emails.isSendable(this.model) || this.sending;
    }

    /**
     * the method invoed when selecting the action. It sends the email
     */
    public execute() {
        this.sending = true;
        this.emails.send(this.model, !this.actionconfig?.noLoadingModal).subscribe({
            next: () => this.actionemitter.emit('emailsent'),
            error: () => this.sending = false
        });
    }
}
