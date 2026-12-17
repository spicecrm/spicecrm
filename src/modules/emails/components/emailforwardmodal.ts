/**
 * @module ModuleEmails
 */
import {Component} from '@angular/core';
import {forkJoin, Observable} from 'rxjs';
import {map, take} from 'rxjs/operators';
import {model} from '../../../services/model.service';
import {view} from '../../../services/view.service';
import {modelattachments} from '../../../services/modelattachments.service';
import {emailsService} from '../services/emails.service';
import {EmailReplyModal} from './emailreplymodal';
import {EmailReplyTextsI} from '../interfaces/emails.interfaces';

/**
 * modal to forward an email in the email composer, with the quoted history and the attachments of the original email
 */
@Component({
    selector: 'email-forward-modal',
    templateUrl: '../templates/emailreplymodal.html',
    providers: [view, model, modelattachments, emailsService],
    standalone: false
})
export class EmailForwardModal extends EmailReplyModal {

    /**
     * the title of the modal
     */
    public titlelabel: string = 'LBL_EMAIL_FORWARD';

    /**
     * clones the attachments of the original email and sets subject and text with the quoted history, without recipients
     */
    protected override prepareEmail(): Observable<void> {
        this.model.setFields({recipient_addresses: [], reference_id: this.parent.id});
        return forkJoin([
            this.emailsService.composeReplyContent(this.parent, 'fwd').pipe(take(1)),
            this.emailsService.loadParentAttachments(this.parent, this.model)
        ]).pipe(
            map(([texts]: [EmailReplyTextsI, unknown]) => this.model.setFields({name: texts.name, body: texts.body, from_addr: ''}))
        );
    }
}
