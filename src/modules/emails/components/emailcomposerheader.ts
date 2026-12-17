/**
 * @module ModuleEmails
 */
import {AfterViewInit, ChangeDetectorRef, Component, computed, DestroyRef, inject, input, NgZone, OnInit, output, Signal, signal, viewChild, WritableSignal} from '@angular/core';
import {takeUntilDestroyed, toSignal} from '@angular/core/rxjs-interop';
import {Observable, of} from 'rxjs';
import {map} from 'rxjs/operators';
import {model} from '../../../services/model.service';
import {view} from '../../../services/view.service';
import {backend} from '../../../services/backend.service';
import {navigation} from '../../../services/navigation.service';
import {EmailRecipientI, EmailTemplateTargetFieldsI} from '../../../services/interfaces.service';
import {EmailComposerTemplatePicker} from './emailcomposertemplatepicker';
import {EmailComposerRecipientRow} from './emailcomposerrecipientrow';
import {EmailComposerHeaderConfigI, EmailComposerModeT} from '../interfaces/emails.interfaces';

/**
 * header of an email, one line per field: sender mailbox with its options, to, cc, bcc, reply to and subject, or only the recipient lines
 */
@Component({
    selector: 'email-composer-header',
    templateUrl: '../templates/emailcomposerheader.html',
    standalone: false
})
export class EmailComposerHeader implements OnInit, AfterViewInit {

    /**
     * true to offer discarding a saved draft, for a container that closes on draftDiscarded$
     */
    public canDiscardDraft = input<boolean>(false);

    /**
     * true to focus the to row when the email has no recipients yet
     */
    public focusRecipients = input<boolean>(false);

    /**
     * true to open the template list as soon as the related record is known, e.g. when a record is sent by email
     */
    public focusTemplates = input<boolean>(false);

    /**
     * an email with recipients, or a scheduled email with mass mailboxes, no recipients and templates kept with their placeholders
     */
    public mode = input<EmailComposerModeT>('email');

    /**
     * emits when the saved draft was deleted
     */
    public draftDiscarded$ = output<void>();

    /**
     * all recipients of the email
     */
    public recipients: WritableSignal<EmailRecipientI[]> = signal<EmailRecipientI[]>([], {equal: (previous, current) => JSON.stringify(previous) == JSON.stringify(current)});

    /**
     * the to recipients
     */
    public toRecipients: Signal<EmailRecipientI[]> = computed(() => this.recipients().filter(recipient => recipient.address_type == 'to'));

    /**
     * the cc recipients
     */
    public ccRecipients: Signal<EmailRecipientI[]> = computed(() => this.recipients().filter(recipient => recipient.address_type == 'cc'));

    /**
     * the bcc recipients
     */
    public bccRecipients: Signal<EmailRecipientI[]> = computed(() => this.recipients().filter(recipient => recipient.address_type == 'bcc'));

    /**
     * true once the user asked for the cc row
     */
    public isCcRequested: WritableSignal<boolean> = signal<boolean>(false);

    /**
     * true once the user asked for the bcc row
     */
    public isBccRequested: WritableSignal<boolean> = signal<boolean>(false);

    /**
     * true once the user asked for the reply to row
     */
    public isReplyToRequested: WritableSignal<boolean> = signal<boolean>(false);

    /**
     * true when the email has a reply to address
     */
    public hasReplyTo: WritableSignal<boolean> = signal<boolean>(false);

    /**
     * true when the cc row is shown: asked for or holding recipients
     */
    public isCcVisible: Signal<boolean> = computed(() => this.isCcRequested() || this.ccRecipients().length > 0);

    /**
     * true when the bcc row is shown: asked for or holding recipients
     */
    public isBccVisible: Signal<boolean> = computed(() => this.isBccRequested() || this.bccRecipients().length > 0);

    /**
     * true when the reply to row is shown: asked for or holding an address
     */
    public isReplyToVisible: Signal<boolean> = computed(() => this.canReplyTo() && (this.isReplyToRequested() || this.hasReplyTo()));

    /**
     * true when the reply to address can be set, false when the field config hides it
     */
    public canReplyTo: WritableSignal<boolean> = signal<boolean>(true);

    /**
     * true when only the recipient lines are shown, without sender and subject
     */
    public isRecipientsOnly: WritableSignal<boolean> = signal<boolean>(false);

    /**
     * the field config set by the field container when the header is placed in a fieldset
     */
    public fieldconfig: EmailComposerHeaderConfigI = {};

    /**
     * true when the email has a related record whose addresses can be copied
     */
    public hasParent: WritableSignal<boolean> = signal<boolean>(false);

    /**
     * the module of the related record, the templates are offered for it
     */
    public parentType: WritableSignal<string> = signal<string>('');

    /**
     * true while the email is edited, the template picker and the attachment actions are offered only then
     */
    public isEditing: Signal<boolean> = toSignal(inject(view, {optional: true})?.mode$.pipe(map(mode => mode == 'edit')) ?? of(true), {requireSync: true});

    /**
     * the field config of the sender mailbox, the options are set in the options menu; mass mailboxes for a scheduled email
     */
    public mailboxFieldConfig: {fieldtype: string, scope: string, hidelabel: boolean, hideZipCompress: boolean, hideReadReceipt: boolean, hideDownloadLink: boolean};

    /**
     * the field of the subject
     */
    public subjectField: string = 'name';

    /**
     * the fields a template is written to, kept with its placeholders for a scheduled email
     */
    public templateTargetFields: EmailTemplateTargetFieldsI;

    /**
     * true for a scheduled email: no recipient rows and no options menu
     */
    public isSchedule: boolean = false;

    /**
     * the field config of the subject and the reply to address
     */
    public readonly inlineFieldConfig = {hidelabel: true};

    /**
     * the email the header belongs to
     */
    private model = inject(model);

    /**
     * loads the related record when it is not open in a tab
     */
    private backend = inject(backend);

    /**
     * the records open in tabs, to take the address of the related record without a request
     */
    private navigation = inject(navigation);

    /**
     * ends the subscriptions with the component
     */
    private destroyRef = inject(DestroyRef);

    /**
     * marks the composer for check when the email changes
     */
    private changeDetectorRef = inject(ChangeDetectorRef);

    /**
     * the zone to read the email outside of
     */
    private ngZone = inject(NgZone);

    /**
     * the to row, the first recipient row
     */
    private toRow = viewChild(EmailComposerRecipientRow);

    /**
     * the template picker in the subject line
     */
    private templatePicker = viewChild(EmailComposerTemplatePicker);

    /**
     * true once the template list was opened for focusTemplates
     */
    private isTemplateListShown: boolean = false;

    /**
     * true while a read of the email is scheduled
     */
    private isReadModelScheduled: boolean = false;

    /**
     * follows the email
     */
    public ngOnInit(): void {
        this.setMode();
        this.canReplyTo.set(!this.fieldconfig?.hideReplyTo);
        this.isRecipientsOnly.set(!!this.fieldconfig?.recipientsOnly);
        if (!this.isSchedule) this.addParentAddress();
        this.model.data$.pipe(takeUntilDestroyed(this.destroyRef)).subscribe(() => {
            // a value written in code, e.g. by a template, reaches the fields only when the composer is checked
            this.changeDetectorRef.markForCheck();
            this.scheduleReadModel();
        });
        this.scheduleReadModel();
    }

    /**
     * focuses the to row of an email without recipients when asked to
     */
    public ngAfterViewInit(): void {
        if (this.focusRecipients() && !this.focusTemplates() && this.toRecipients().length == 0) this.toRow()?.focus();
    }

    /**
     * shows the cc, the bcc or the reply to row
     * @param row
     */
    public showRow(row: 'cc' | 'bcc' | 'replyto'): void {
        switch (row) {
            case 'cc':
                this.isCcRequested.set(true);
                break;
            case 'bcc':
                this.isBccRequested.set(true);
                break;
            case 'replyto':
                this.isReplyToRequested.set(true);
                break;
        }
    }

    /**
     * takes the fields, the mailbox scope and the template handling of the mode
     */
    private setMode(): void {
        this.isSchedule = this.mode() == 'schedule';
        this.mailboxFieldConfig = {fieldtype: 'mailbox', scope: this.isSchedule ? 'outboundmass' : 'outbound', hidelabel: true, hideZipCompress: true, hideReadReceipt: true, hideDownloadLink: true};
        this.subjectField = this.isSchedule ? 'email_subject' : 'name';
        this.templateTargetFields = this.isSchedule
            ? {subject: 'email_subject', body: 'email_body', isParsed: false}
            : {subject: 'name', body: 'body', replyTo: 'reply_to_addr'};
    }

    /**
     * starts an email without recipients with the address of its related record in the to row, unless the field config sets nodetermination
     */
    private addParentAddress(): void {
        const recipients = this.model.getField('recipient_addresses');
        const parentType: string = this.model.getField('parent_type');
        const parentId: string = this.model.getField('parent_id');
        if ((Array.isArray(recipients) && recipients.length > 0) || this.fieldconfig?.nodetermination || !parentType || !parentId) return;

        this.getParentEmailAddress(parentType, parentId).subscribe(emailAddress => {
            if (!emailAddress || this.model.getField('recipient_addresses')?.length > 0) return;

            const recipient: EmailRecipientI = {id: this.model.generateGuid(), address_type: 'to', email_address: emailAddress, parent_type: parentType, parent_id: parentId};
            this.model.setField('recipient_addresses', [recipient], false);
            this.scheduleReadModel();
        });
    }

    /**
     * the primary email address of the related record, from its open tab or else from the backend
     * @param parentType
     * @param parentId
     */
    private getParentEmailAddress(parentType: string, parentId: string): Observable<string> {
        const openParent: model = this.navigation.getRegisteredModel(parentId, parentType);
        if (openParent) return of(openParent.getField('email1'));

        return this.backend.getRequest(`module/${parentType}/${parentId}`).pipe(map((parent: {email1?: string}) => parent?.email1));
    }

    /**
     * reads the email once the current render is done
     */
    private scheduleReadModel(): void {
        if (this.isReadModelScheduled) return;

        this.isReadModelScheduled = true;
        // fields write to the email while they render: reading it right away would write signals during the render
        this.ngZone.runOutsideAngular(() => queueMicrotask(() => {
            this.isReadModelScheduled = false;
            this.readModel();
        }));
    }

    /**
     * takes recipients, reply to address and related record from the email
     */
    private readModel(): void {
        const recipients = this.model.getField('recipient_addresses');
        this.recipients.set(Array.isArray(recipients) ? [...recipients] : []);
        this.hasReplyTo.set(!!this.model.getField('reply_to_addr'));
        this.hasParent.set(!!this.model.getField('parent_type') && !!this.model.getField('parent_id'));
        this.parentType.set(this.model.getField('parent_type') ?? '');
        this.showTemplateList();
    }

    /**
     * opens the template list once when asked to and the related record is known
     */
    private showTemplateList(): void {
        if (!this.focusTemplates() || this.isTemplateListShown || !this.parentType()) return;

        this.isTemplateListShown = true;
        this.templatePicker()?.open();
    }
}
