/**
 * @module ModuleEmails
 */
import {Component, computed, DestroyRef, inject, input, NgZone, OnInit, output, Signal, signal, WritableSignal} from '@angular/core';
import {takeUntilDestroyed} from '@angular/core/rxjs-interop';
import {finalize} from 'rxjs/operators';
import {model} from '../../../services/model.service';
import {EmailMailboxesService} from '../../../services/emailmailboxes.service';
import {EmailRecipientI} from '../../../services/interfaces.service';
import {EmailViewAddressI, EmailViewRecipientGroupI} from '../interfaces/emails.interfaces';

/**
 * header of a sent or received email: sender with avatar, direction and date, a compact recipient line and the expandable details with the linked records
 */
@Component({
    selector: 'email-view-header',
    templateUrl: '../templates/emailviewheader.html',
    standalone: false
})
export class EmailViewHeader implements OnInit {

    /**
     * true to offer the button that opens the email for editing, for a draft
     */
    public canEdit = input<boolean>(false);

    /**
     * emits when the user wants to edit the email
     */
    public edit$ = output<void>();

    /**
     * the sender of the email
     */
    public sender: WritableSignal<EmailViewAddressI> = signal<EmailViewAddressI>(undefined);

    /**
     * all recipients of the email
     */
    public recipients: WritableSignal<EmailRecipientI[]> = signal<EmailRecipientI[]>([], {equal: (previous, current) => JSON.stringify(previous) == JSON.stringify(current)});

    /**
     * true when the email was received, false when it was sent
     */
    public isInbound: WritableSignal<boolean> = signal<boolean>(false);

    /**
     * true when the email is planned, its send date is the scheduled one then
     */
    public isPlanned: WritableSignal<boolean> = signal<boolean>(false);

    /**
     * true while the email or the address of its sending mailbox is loaded, the sender and recipients show stencils then
     */
    public isLoading: WritableSignal<boolean> = signal<boolean>(true);

    /**
     * true when the email has a send or receive date
     */
    public hasDateSent: WritableSignal<boolean> = signal<boolean>(false);

    /**
     * the field config of the direction and the date, shown without label in the sender line
     */
    public readonly inlineFieldConfig = {hidelabel: true};

    /**
     * true while the details with every sender and recipient are shown
     */
    public isDetailsOpen: WritableSignal<boolean> = signal<boolean>(false);

    /**
     * the initials of the sender for the avatar
     */
    public senderInitials: Signal<string> = computed(() => this.buildInitials(this.sender()));

    /**
     * the recipients grouped by to, cc and bcc; bcc only for sent emails
     */
    public recipientGroups: Signal<EmailViewRecipientGroupI[]> = computed(() => {
        const addressTypes: string[] = this.isInbound() ? ['to', 'cc'] : ['to', 'cc', 'bcc'];
        return addressTypes
            .map(addressType => this.buildRecipientGroup(addressType))
            .filter(group => group.recipients.length > 0);
    });

    /**
     * the email shown
     */
    private model = inject(model);

    /**
     * ends the subscriptions with the component
     */
    private destroyRef = inject(DestroyRef);

    /**
     * the zone to read the email outside of
     */
    private ngZone = inject(NgZone);

    /**
     * reads the address of the sending mailbox
     */
    private emailMailboxes = inject(EmailMailboxesService);

    /**
     * the mailbox the sender address was taken from
     */
    private senderMailboxId: string;

    /**
     * the address of the sending mailbox, empty when it has none
     */
    private mailboxSenderAddress: string = '';

    /**
     * true while a read of the email is scheduled
     */
    private isReadModelScheduled: boolean = false;

    /**
     * follows the email
     */
    public ngOnInit(): void {
        this.model.data$.pipe(takeUntilDestroyed(this.destroyRef)).subscribe(() => this.scheduleReadModel());
        this.scheduleReadModel();
    }

    /**
     * shows or hides the details with every sender and recipient
     */
    public toggleDetails(): void {
        this.isDetailsOpen.update(isOpen => !isOpen);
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
     * takes sender, recipients, direction and date from the email
     */
    private readModel(): void {
        const addresses: EmailRecipientI[] = Array.isArray(this.model.getField('recipient_addresses')) ? this.model.getField('recipient_addresses') : [];
        const from: EmailRecipientI = addresses.find(address => address.address_type == 'from');
        const fromAddress: string = from?.email_address || this.model.getField('from_addr') || '';
        this.isInbound.set(this.model.getField('type') == 'inbound');
        this.isPlanned.set(this.model.getField('status') == 'planned');
        this.sender.set(from ? this.buildAddress(from) : this.buildAddress({id: '', address_type: 'from', email_address: fromAddress}));
        this.recipients.set(addresses.filter(address => address.address_type != 'from'));
        this.hasDateSent.set(!!this.model.getField('date_sent'));
        const mailboxId: string = this.model.getField('mailbox_id');
        if (!fromAddress && !this.isInbound() && mailboxId) {
            this.loadMailboxSender(mailboxId);
        } else {
            this.isLoading.set(this.model.isLoading);
        }
    }

    /**
     * takes the address of the sending mailbox as sender of an outgoing email that has no sender address yet, loading it once per mailbox
     * @param mailboxId
     */
    private loadMailboxSender(mailboxId: string): void {
        if (mailboxId == this.senderMailboxId) {
            this.setMailboxSender();
            return;
        }

        this.senderMailboxId = mailboxId;
        this.mailboxSenderAddress = '';
        this.isLoading.set(true);
        this.emailMailboxes.getMailboxSettings(mailboxId).pipe(
            finalize(() => this.isLoading.set(this.model.isLoading))
        ).subscribe(mailbox => {
            this.mailboxSenderAddress = mailbox?.email_address ?? '';
            this.setMailboxSender();
        });
    }

    /**
     * shows the address of the sending mailbox as sender when it has one
     */
    private setMailboxSender(): void {
        if (!this.mailboxSenderAddress) return;
        this.sender.set(this.buildAddress({id: '', address_type: 'from', email_address: this.mailboxSenderAddress}));
    }

    /**
     * the recipients of one address type with the names for the compact line
     * @param addressType
     */
    private buildRecipientGroup(addressType: string): EmailViewRecipientGroupI {
        const recipients: EmailViewAddressI[] = this.recipients()
            .filter(recipient => recipient.address_type == addressType)
            .map(recipient => this.buildAddress(recipient));

        return {
            label: 'LBL_' + addressType.toUpperCase(),
            recipients,
            summary: recipients.slice(0, 2).map(recipient => recipient.name || recipient.emailAddress).join(', '),
            moreCount: Math.max(recipients.length - 2, 0)
        };
    }

    /**
     * a sender or recipient for the header, with the linked record when the address is known
     * @param address
     */
    private buildAddress(address: EmailRecipientI): EmailViewAddressI {
        const isKnown: boolean = !!address.parent_type && !!address.parent_id && !!address.parent_name;
        return {
            id: address.id,
            emailAddress: address.email_address,
            name: isKnown ? address.parent_name : '',
            module: isKnown ? address.parent_type : '',
            recordId: isKnown ? address.parent_id : ''
        };
    }

    /**
     * up to two initials from the name of the sender, or the first letter of the address
     * @param sender
     */
    private buildInitials(sender: EmailViewAddressI): string {
        if (!sender) return '';
        if (!sender.name) return sender.emailAddress.charAt(0).toUpperCase();

        return sender.name.split(/\s+/).filter(part => part.length > 0).slice(0, 2).map(part => part.charAt(0).toUpperCase()).join('');
    }
}
