import {ComponentRef, inject, Injectable} from "@angular/core";
import {language} from "../../../services/language.service";
import {userpreferences} from "../../../services/userpreferences.service";
import {session} from "../../../services/session.service";
import {modelattachments} from "../../../services/modelattachments.service";
import {backend} from "../../../services/backend.service";
import {modal} from "../../../services/modal.service";
import {toast} from "../../../services/toast.service";
import {configurationService} from "../../../services/configuration.service";
import {Observable, of, Subject} from "rxjs";
import {catchError, finalize, map, switchMap, tap} from "rxjs/operators";
import {model} from "../../../services/model.service";
import {SystemLoadingModal} from "../../../systemcomponents/components/systemloadingmodal";
import {MailboxSettingsI} from "../../../services/interfaces.service";

declare var moment: any;

/**
 * builds reply content and sends or saves emails
 */
@Injectable()
export class emailsService {

    /**
     * the outbound mailbox scopes whose cached settings are checked before sending
     */
    private static readonly OUTBOUND_SCOPES = ['outbound', 'outboundsingle', 'outboundmass'];

    /**
     * the language service
     */
    private language = inject(language);

    /**
     * the backend service
     */
    private backend = inject(backend);

    /**
     * the user preferences for date and time formats
     */
    private userpreferences = inject(userpreferences);

    /**
     * the session for the time zone
     */
    private session = inject(session);

    /**
     * the attachments of the email
     */
    private modelattachments = inject(modelattachments);

    /**
     * the modal service for the loading indicator
     */
    private modal = inject(modal);

    /**
     * the toast service for errors
     */
    private toast = inject(toast);

    /**
     * the configuration service holding the cached mailbox settings
     */
    private configuration = inject(configurationService);

    /**
     * whether the email has everything it needs to be sent: subject, body, mailbox, a to recipient and attachments within the mailbox limit
     * @param email
     */
    public isSendable(email: model): boolean {
        const recipientAddresses = email.getFieldValue('recipient_addresses');
        const mailboxId = email.getFieldValue('mailbox_id');
        const hasToRecipient = !!recipientAddresses && recipientAddresses.some(recipient => recipient.address_type == 'to');

        return !!email.getFieldValue('name') && !!email.getFieldValue('body') && !!mailboxId && hasToRecipient && !this.attachmentsTooBig(email, mailboxId);
    }

    /**
     * whether the attachments exceed the upload limit of the mailbox; never when they are zipped or sent as link
     * @param email
     * @param mailboxId
     */
    private attachmentsTooBig(email: model, mailboxId: string): boolean {
        if (email.getField('zip_compress') || email.getField('downloadlink_attachments')) return false;

        let mailboxes: MailboxSettingsI[] = [];
        emailsService.OUTBOUND_SCOPES.forEach(scope => {
            const cached = this.configuration.getData('mailboxes' + scope);
            if (cached != false) mailboxes = cached;
        });

        const mailbox = mailboxes?.find(mailboxSettings => mailboxSettings.value == mailboxId);
        const attachmentsSize = email.getFieldValue('attachments_size');

        return !!mailbox && !!attachmentsSize && attachmentsSize > mailbox.max_upload;
    }

    /**
     * marks the email to be sent and saves it, behind a loading modal unless the container shows its own; shows a toast and errors when sending fails
     * @param email
     * @param showLoadingModal
     */
    public send(email: model, showLoadingModal: boolean = true): Observable<void> {
        return this.saveWithLoadingModal(email, 'LBL_SENDING', {type: 'out', status: 'created', to_be_sent: true}, showLoadingModal).pipe(
            catchError(error => {
                const errorDetails = error.error?.error;
                this.toast.sendToast(this.language.getLabel('LBL_ERROR_SENDING_EMAIL'), 'error', errorDetails?.lbl ? this.language.getLabel(errorDetails.lbl) : errorDetails?.message);
                throw error;
            })
        );
    }

    /**
     * saves the email as draft, behind a loading modal unless the container shows its own, and confirms it with a toast; shows a toast and errors when saving fails
     * @param email
     * @param showLoadingModal
     */
    public saveDraft(email: model, showLoadingModal: boolean = true): Observable<void> {
        return this.saveWithLoadingModal(email, 'LBL_SAVING', {type: 'draft', status: 'draft', to_be_sent: false}, showLoadingModal).pipe(
            tap(() => this.toast.sendToast(this.language.getLabel('LBL_EMAIL_SAVED'), 'success')),
            catchError(error => {
                this.toast.sendToast(this.language.getLabel('LBL_ERROR_SAVING_EMAIL'), 'error');
                throw error;
            })
        );
    }

    /**
     * sets the status fields and the address strings and saves the email, while a loading modal is shown when asked for
     * @param email
     * @param messageLabel
     * @param statusFields
     * @param showLoadingModal
     */
    private saveWithLoadingModal(email: model, messageLabel: string, statusFields: {type: string, status: string, to_be_sent: boolean}, showLoadingModal: boolean): Observable<void> {
        let loadingModal: ComponentRef<SystemLoadingModal>;
        const loadingModal$: Observable<ComponentRef<SystemLoadingModal> | undefined> = showLoadingModal ? this.modal.openModal('SystemLoadingModal', false) : of(undefined);

        return loadingModal$.pipe(
            tap(modalRef => {
                loadingModal = modalRef;
                if (loadingModal) loadingModal.instance.messagelabel = messageLabel;
            }),
            switchMap(() => {
                email.setFields({
                    ...statusFields,
                    from_addr: email.getField('from_addr_name'),
                    to_addrs: email.getField('to_addrs_names'),
                    cc_addrs: email.getField('cc_addrs_names')
                });
                return email.save();
            }),
            map(() => undefined),
            finalize(() => loadingModal?.instance.self.destroy())
        );
    }

    public composeReplyContent(email, action: 'reply'|'fwd' = "reply") {
        let retSubject = new Subject<any>();
        let actionLabel = action == 'fwd' ? 'LBL_FW' : 'LBL_RE';
        this.backend.getRequest(`module/Emails/${email.id}/body/html`).subscribe({
            next: (body) => {
                // set the email-history into the body
                retSubject.next({
                    name: this.language.getLabel(actionLabel) + email.getField('name'),
                    body: '<br><br><br>' + this.buildHistoryText(email, body.html)
                });
            }, error: () => {
                retSubject.next({
                    name: this.language.getLabel(actionLabel) + email.getField('name'),
                    body: '<br><br><br>' + this.buildHistoryText(email, email.getField('body'))
                });
            }
        })
        return retSubject.asObservable();
    }

    /**
     * generate the email-history-text and return it
     */
    private buildHistoryText(email, emailbody: string) {

        let datetime = new moment.utc(email.getField('date_sent')).tz(this.session.getSessionData('timezone') || moment.tz.guess(true));
        let hdate = datetime ? datetime.format(this.userpreferences.getDateFormat()) : "";
        let htime = datetime ? datetime.format(this.userpreferences.getTimeFormat()) : "";

        let historytext = "";
        historytext += "<br><br>";
        historytext += "<div data-spice-reply-quote='' class='spicecrm_reply_quote'>";
        historytext += "<div dir='ltr' class='crm_attr'>";
        historytext += "<b>" + this.language.getLabel('LBL_FROM') + ":</b> <a href='mailto:" + email.getField('from_addr') + "'>" + email.getField('from_addr') + "</a>";
        historytext += "<br>";
        historytext += "<b>" + this.language.getLabel('LBL_DATE_SENT') + ":</b> " + hdate + " " + htime;
        historytext += "<br>";
        historytext += "<b>" + this.language.getLabel('LBL_TO') + ":</b> " + email.getField('to_addrs');
        historytext += "<br>";
        historytext += "<b>" + this.language.getLabel('LBL_SUBJECT') + ":</b> " + email.getField('name');
        historytext += "<br><br>";
        historytext += "</div>";

        historytext += '<blockquote class="crm_quote" style="margin:0px 0px 0px 0.8ex;border-left:1px solid rgb(204,204,204);padding-left:1ex">';

        const body: string = emailbody.replace('data-signature=""', '').replace('data-spice-temp-quote=""', '');

        if (this.textIsHtml(body)) {
            const containerDiv = document.createElement('html');
            containerDiv.innerHTML = body;
            const bodyTag = containerDiv.getElementsByTagName('body')[0];
            historytext += bodyTag ? bodyTag.innerHTML : body;
            containerDiv.remove();

        } else {
            historytext += body.replace(/\n\r|\r/g, '<br>');
        }

        historytext += '</blockquote>';

        historytext += '</div>';

        return historytext;
    }

    /**
     * check if you can find out that the text is html
     * it is the case when we find a body end tag
     * @param text
     */
    public textIsHtml(text) {
        if(!text) return false;

        const doc = new DOMParser().parseFromString(text, 'text/html');

        return Array.from(doc.body.childNodes).some(node => node.nodeType === 1);
    }

    /**
     * clones the attachments of the parent email to the email, without the inline images; emits once they are cloned
     * @param parent
     * @param model
     */
    public loadParentAttachments(parent: model, model: model): Observable<unknown> {
        let matchedEntries = [...parent.data.body.matchAll(new RegExp(/<img[^>]+?src="cid:([^"]+)"[^>]*>/gm))];
        let excludedFileIds = matchedEntries.map(m => m[1]);
        this.modelattachments.module = model.module;
        this.modelattachments.id = model.id;
        return this.modelattachments.cloneAttachments(parent, null, excludedFileIds);
    }
}
