/**
 * @module ModuleEmails
 */
import {Component, ComponentRef, inject, OnInit, output, signal, viewChild, WritableSignal} from '@angular/core';
import {Observable} from 'rxjs';
import {map, take} from 'rxjs/operators';
import {model} from '../../../services/model.service';
import {view} from '../../../services/view.service';
import {dockedComposer} from '../../../services/dockedcomposer.service';
import {modelattachments} from '../../../services/modelattachments.service';
import {EmailRecipientI} from '../../../services/interfaces.service';
import {emailsService} from '../services/emails.service';
import {EmailComposerPanel} from './emailcomposerpanel';
import {EmailComposerActionT, EmailReplyModeT, EmailReplyTextsI} from '../interfaces/emails.interfaces';

/**
 * modal to reply to an email in the email composer, with the sender as recipient, the others in cc for reply all, and the quoted history
 */
@Component({
    selector: 'email-reply-modal',
    templateUrl: '../templates/emailreplymodal.html',
    providers: [view, model, emailsService, modelattachments],
    standalone: false
})
export class EmailReplyModal implements OnInit {

    /**
     * emits true once the email has been sent, the modal closes then
     */
    public mailsent = output<boolean>();

    /**
     * reference to the modal window
     */
    public self: ComponentRef<this>;

    /**
     * the title of the modal
     */
    public titlelabel: string = 'LBL_EMAIL_REPLY';

    /**
     * reply to the sender only or to all recipients, set by the opening action
     */
    public mode: EmailReplyModeT = 'reply';

    /**
     * true once the email is prepared, the composer is shown then
     */
    public isReady: WritableSignal<boolean> = signal<boolean>(false);

    /**
     * the composer, its footer is shown in the modal footer
     */
    public composer = viewChild(EmailComposerPanel);

    /**
     * the new email
     */
    protected model = inject(model, {self: true});

    /**
     * the email replied to or forwarded
     */
    protected parent = inject(model, {skipSelf: true});

    /**
     * composes the quoted history and clones attachments
     */
    protected emailsService = inject(emailsService, {self: true});

    /**
     * the edit mode of the email fields
     */
    private view = inject(view, {self: true});

    /**
     * takes the email to the docked composer
     */
    private dockedcomposer = inject(dockedComposer);

    /**
     * sets up the new email from the original one in edit mode and shows the composer once it is prepared
     */
    public ngOnInit(): void {
        this.view.isEditable = true;
        this.view.setEditMode();
        this.model.module = 'Emails';
        this.model.initializeModel(this.parent);
        this.model.startEdit(false);
        this.prepareEmail().subscribe(() => this.isReady.set(true));
    }

    /**
     * closes the modal
     */
    public close(): void {
        this.self.destroy();
    }

    /**
     * takes the email to the docked composer and closes the modal
     */
    public dock(): void {
        this.dockedcomposer.addComposer(this.model.module, this.model);
        this.close();
    }

    /**
     * closes the modal when the composer is done, reporting a sent email
     * @param action
     */
    public handleComposerAction(action: EmailComposerActionT): void {
        if (action == 'emailsent') this.mailsent.emit(true);
        this.close();
    }

    /**
     * sets the recipients and then subject and text with the quoted history
     */
    protected prepareEmail(): Observable<void> {
        this.model.setFields({recipient_addresses: this.buildReplyRecipients(), reference_id: this.parent.id});
        return this.emailsService.composeReplyContent(this.parent, 'reply').pipe(
            take(1),
            map((texts: EmailReplyTextsI) => this.model.setFields({name: texts.name, body: texts.body, from_addr: ''}))
        );
    }

    /**
     * the sender of the original email as to, and for reply all its to and cc recipients as cc
     */
    private buildReplyRecipients(): EmailRecipientI[] {
        const addresses: EmailRecipientI[] = this.parent.getField('recipient_addresses') ?? [];
        return addresses
            .filter(address => address.address_type == 'from' || (this.mode == 'replyall' && ['to', 'cc'].includes(address.address_type)))
            .map(address => ({...address, address_type: address.address_type == 'from' ? 'to' : 'cc', id: this.model.generateGuid()}));
    }
}
