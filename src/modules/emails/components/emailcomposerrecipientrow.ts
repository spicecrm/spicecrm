/**
 * @module ModuleEmails
 */
import {Component, ComponentRef, computed, DestroyRef, ElementRef, inject, Injector, input, OnInit, output, Signal, signal, viewChild, WritableSignal} from '@angular/core';
import {takeUntilDestroyed} from '@angular/core/rxjs-interop';
import {Subject} from 'rxjs';
import {debounceTime, distinctUntilChanged, filter, switchMap, take, tap} from 'rxjs/operators';
import {model} from '../../../services/model.service';
import {modal} from '../../../services/modal.service';
import {EmailRecipientsService} from '../../../services/emailrecipients.service';
import {EmailAddressRecordI, EmailRecipientI} from '../../../services/interfaces.service';
import {EmailComposerDropdown} from './emailcomposerdropdown';
import {EmailParentAddressesModal} from './emailparentaddressesmodal';

/**
 * one recipient row of the email composer (to, cc or bcc): the recipients as pills, an input with address search and the copy button for the addresses of the related record
 */
@Component({
    selector: 'email-composer-recipient-row',
    templateUrl: '../templates/emailcomposerrecipientrow.html',
    standalone: false
})
export class EmailComposerRecipientRow extends EmailComposerDropdown implements OnInit {

    /**
     * the address type the row holds
     */
    public addressType = input.required<'to' | 'cc' | 'bcc'>();

    /**
     * the recipients of the row
     */
    public recipients = input.required<EmailRecipientI[]>();

    /**
     * true when the email has a related record whose addresses can be copied
     */
    public canCopyFromParent = input<boolean>(false);

    /**
     * true to offer the link that shows the cc row
     */
    public showCcLink = input<boolean>(false);

    /**
     * true to offer the link that shows the bcc row
     */
    public showBccLink = input<boolean>(false);

    /**
     * true to offer the link that shows the reply to row
     */
    public showReplyToLink = input<boolean>(false);

    /**
     * emits the row the user wants to show
     */
    public showRow$ = output<'cc' | 'bcc' | 'replyto'>();

    /**
     * the text typed into the input
     */
    public inputText: WritableSignal<string> = signal<string>('');

    /**
     * the addresses found for the typed text
     */
    public searchResults: WritableSignal<EmailAddressRecordI[]> = signal<EmailAddressRecordI[]>([]);

    /**
     * true while the search runs
     */
    public isSearching: WritableSignal<boolean> = signal<boolean>(false);

    /**
     * true when the typed text is a name to search for rather than an address
     */
    public isSearchText: Signal<boolean> = computed(() => this.inputText().length > 2 && !this.inputText().includes('@'));

    /**
     * true when the typed text is a valid email address
     */
    public isValidAddress: Signal<boolean> = computed(() => this.emailRecipients.isValidEmailAddress(this.inputText()));

    /**
     * the label key of the row
     */
    public label: Signal<string> = computed(() => 'LBL_' + this.addressType().toUpperCase());

    /**
     * the email the recipients are written to
     */
    private model = inject(model);

    /**
     * validates, extracts and searches addresses
     */
    private emailRecipients = inject(EmailRecipientsService);

    /**
     * opens the modal to pick addresses of the related record
     */
    private modal = inject(modal);

    /**
     * the injector the modal is opened with, so it works on this email
     */
    private injector = inject(Injector);

    /**
     * ends the search subscription with the component
     */
    private destroyRef = inject(DestroyRef);

    /**
     * the text input of the row
     */
    private textInput = viewChild<ElementRef<HTMLInputElement>>('textInput');

    /**
     * the texts to search for
     */
    private searchText$ = new Subject<string>();

    /**
     * searches the addresses for the typed text, a second after the last key stroke
     */
    public ngOnInit(): void {
        this.searchText$.pipe(
            debounceTime(1000),
            distinctUntilChanged(),
            filter(() => this.isSearchText()),
            tap(() => this.isSearching.set(true)),
            switchMap(text => this.emailRecipients.search(text)),
            takeUntilDestroyed(this.destroyRef)
        ).subscribe(results => {
            this.searchResults.set(results);
            this.isSearching.set(false);
        });
    }

    /**
     * focuses the text input
     */
    public focus(): void {
        this.textInput()?.nativeElement.focus();
    }

    /**
     * takes the typed text, opens the dropdown and searches when the text is a name
     * @param text
     */
    public onInput(text: string): void {
        this.inputText.set(text);
        this.searchResults.set([]);

        if (text.length > 0) {
            this.open();
        } else {
            this.close();
        }

        if (this.isSearchText()) this.searchText$.next(text);
    }

    /**
     * adds the typed address on enter or comma, removes the last recipient on backspace in the empty input
     * @param event
     */
    public onKeyDown(event: KeyboardEvent): void {
        switch (event.key) {
            case 'Enter':
            case ',':
                event.preventDefault();
                this.addTypedAddress();
                break;
            case 'Backspace':
                if (this.inputText() === '' && this.recipients().length > 0) this.remove(this.recipients().at(-1).id);
                break;
        }
    }

    /**
     * adds every address found in the pasted text
     * @param event
     */
    public onPaste(event: ClipboardEvent): void {
        const addresses = this.emailRecipients.extractEmailAddresses(event.clipboardData?.getData('text') ?? '');
        if (addresses.length == 0) return;

        event.preventDefault();
        this.addRecipients(addresses.map(address => this.buildRecipient(address)));
    }

    /**
     * adds the typed text as recipient when it is a valid address
     */
    public addTypedAddress(): void {
        if (!this.isValidAddress()) return;

        this.addRecipients([this.buildRecipient(this.inputText().trim())]);
        this.resetInput();
    }

    /**
     * adds an address found by the search
     * @param address
     */
    public selectSearchResult(address: EmailAddressRecordI): void {
        this.addRecipients([this.buildRecipientFromRecord(address)]);
        this.resetInput();
        this.focus();
    }

    /**
     * removes a recipient from the email
     * @param recipientId
     */
    public remove(recipientId: string): void {
        this.writeRecipients(this.allRecipients().filter(recipient => recipient.id != recipientId));
    }

    /**
     * adds addresses of the related record to the row
     * @param addresses
     */
    public addParentAddresses(addresses: EmailAddressRecordI[]): void {
        this.addRecipients(addresses.map(address => this.buildRecipientFromRecord(address)));
    }

    /**
     * opens the modal to pick addresses of the related record and adds the chosen ones to the row
     */
    public openParentAddressesModal(): void {
        this.modal.openStaticModal(EmailParentAddressesModal, true, this.injector).pipe(
            switchMap((modalRef: ComponentRef<EmailParentAddressesModal>) => modalRef.instance.addAddresses.pipe(take(1)))
        ).subscribe((addresses: EmailAddressRecordI[]) => this.addParentAddresses(addresses));
    }

    /**
     * clears the input and closes the dropdown
     */
    public override close(): void {
        super.close();
        this.searchResults.set([]);
    }

    /**
     * empties the input
     */
    private resetInput(): void {
        this.inputText.set('');
        this.close();
    }

    /**
     * all recipients of the email, of every address type
     */
    private allRecipients(): EmailRecipientI[] {
        return this.model.getField('recipient_addresses') ?? [];
    }

    /**
     * appends recipients to the email
     * @param recipients
     */
    private addRecipients(recipients: EmailRecipientI[]): void {
        this.writeRecipients([...this.allRecipients(), ...recipients]);
    }

    /**
     * writes the recipients to the email
     * @param recipients
     */
    private writeRecipients(recipients: EmailRecipientI[]): void {
        this.model.setField('recipient_addresses', recipients);
    }

    /**
     * a recipient of the row for a typed address
     * @param emailAddress
     */
    private buildRecipient(emailAddress: string): EmailRecipientI {
        return {id: this.model.generateGuid(), address_type: this.addressType(), email_address: emailAddress};
    }

    /**
     * a recipient of the row for an address that belongs to a record
     * @param address
     */
    private buildRecipientFromRecord(address: EmailAddressRecordI): EmailRecipientI {
        return {
            ...this.buildRecipient(address.email_address.trim()),
            email_address_id: address.email_address_id,
            parent_type: address.module,
            parent_id: address.id
        };
    }
}
