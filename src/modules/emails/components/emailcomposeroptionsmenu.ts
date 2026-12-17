/**
 * @module ModuleEmails
 */
import {Component, computed, DestroyRef, inject, input, OnInit, output, Signal, signal, WritableSignal} from '@angular/core';
import {takeUntilDestroyed} from '@angular/core/rxjs-interop';
import {merge} from 'rxjs';
import {filter, switchMap} from 'rxjs/operators';
import {model} from '../../../services/model.service';
import {modal} from '../../../services/modal.service';
import {EmailMailboxesService} from '../../../services/emailmailboxes.service';

/**
 * button group next to the sender mailbox of an email, a button per option the mailbox defines, shown selected while the option is on: attachments as zip or as download link, read receipt, and discarding a saved draft
 */
@Component({
    selector: 'email-composer-options-menu',
    templateUrl: '../templates/emailcomposeroptionsmenu.html',
    standalone: false
})
export class EmailComposerOptionsMenu implements OnInit {

    /**
     * true to offer discarding a saved draft, for a container that closes on draftDiscarded$
     */
    public canDiscardDraft = input<boolean>(false);

    /**
     * emits when the saved draft was deleted
     */
    public draftDiscarded$ = output<void>();

    /**
     * true when a read receipt is requested
     */
    public isReadReceipt: WritableSignal<boolean> = signal<boolean>(false);

    /**
     * true when the attachments are sent as zip archive
     */
    public isZipCompress: WritableSignal<boolean> = signal<boolean>(false);

    /**
     * true when the attachments are sent as download link
     */
    public isDownloadLink: WritableSignal<boolean> = signal<boolean>(false);

    /**
     * true when the mailbox allows requesting a read receipt
     */
    public canReadReceipt: WritableSignal<boolean> = signal<boolean>(false);

    /**
     * true when the mailbox allows zipping the attachments and they are not sent as link
     */
    public canZipCompress: WritableSignal<boolean> = signal<boolean>(false);

    /**
     * true when the mailbox allows sending the attachments as download link
     */
    public canDownloadLink: WritableSignal<boolean> = signal<boolean>(false);

    /**
     * true when the mailbox allows zipping the attachments
     */
    public isZipAllowed: WritableSignal<boolean> = signal<boolean>(false);

    /**
     * true when the email is a saved draft that can be discarded
     */
    public isSavedDraft: WritableSignal<boolean> = signal<boolean>(false);

    /**
     * true when the mailbox allows at least one option
     */
    public hasMailboxOptions: Signal<boolean> = computed(() => this.canReadReceipt() || this.isZipAllowed() || this.canDownloadLink());

    /**
     * true when there is anything to choose, the button group is only shown then
     */
    public hasOptions: Signal<boolean> = computed(() => this.hasMailboxOptions() || this.isSavedDraft());

    /**
     * the email the options are set on
     */
    private model = inject(model);

    /**
     * the modal service for the confirmation
     */
    private modal = inject(modal);

    /**
     * loads the settings of the mailbox
     */
    private emailMailboxes = inject(EmailMailboxesService);

    /**
     * ends the mailbox subscription with the component
     */
    private destroyRef = inject(DestroyRef);

    /**
     * loads what the chosen mailbox allows, now and whenever another mailbox is chosen
     */
    public ngOnInit(): void {
        this.readSavedDraft();
        this.model.saved$
            .pipe(takeUntilDestroyed(this.destroyRef))
            .subscribe(() => this.readSavedDraft());
        this.loadMailboxSettings(this.model.getField('mailbox_id'));
        this.model.observeFieldChanges('mailbox_id')
            .pipe(takeUntilDestroyed(this.destroyRef))
            .subscribe(mailboxId => this.loadMailboxSettings(mailboxId));

        this.readSelectedOptions();
        merge(this.model.observeFieldChanges('send_read_receipt'), this.model.observeFieldChanges('zip_compress'), this.model.observeFieldChanges('downloadlink_attachments'))
            .pipe(takeUntilDestroyed(this.destroyRef))
            .subscribe(() => this.readSelectedOptions());
    }

    /**
     * takes from the email whether it is a saved draft that can be discarded
     */
    private readSavedDraft(): void {
        this.isSavedDraft.set(this.canDiscardDraft() && this.model.getField('status') == 'draft' && !this.model.isNew);
    }

    /**
     * takes the options switched on from the email
     */
    private readSelectedOptions(): void {
        this.isReadReceipt.set(!!+this.model.getField('send_read_receipt'));
        this.isZipCompress.set(!!+this.model.getField('zip_compress'));
        this.isDownloadLink.set(!!+this.model.getField('downloadlink_attachments'));
        this.canZipCompress.set(this.isZipAllowed() && !this.isDownloadLink());
    }

    /**
     * reads which options the mailbox allows
     * @param mailboxId
     */
    private loadMailboxSettings(mailboxId: string): void {
        this.emailMailboxes.getMailboxSettings(mailboxId).subscribe(mailbox => {
            this.isZipAllowed.set(mailbox?.zip_compress == '1');
            this.canReadReceipt.set(mailbox?.send_read_receipt == '1');
            this.canDownloadLink.set(mailbox?.downloadlink_attachments == '1');
            this.canZipCompress.set(this.isZipAllowed() && !this.isDownloadLink());
        });
    }

    /**
     * switches the read receipt on or off
     */
    public toggleReadReceipt(): void {
        if (!this.canReadReceipt()) return;

        this.isReadReceipt.update(isReadReceipt => !isReadReceipt);
        this.model.setField('send_read_receipt', this.isReadReceipt() ? 1 : 0);
    }

    /**
     * switches sending the attachments as zip archive on or off
     */
    public toggleZipCompress(): void {
        if (!this.canZipCompress()) return;

        this.isZipCompress.update(isZipCompress => !isZipCompress);
        this.model.setField('zip_compress', this.isZipCompress() ? 1 : 0);
    }

    /**
     * switches sending the attachments as download link on or off, a download link replaces the zip archive
     */
    public toggleDownloadLink(): void {
        if (!this.canDownloadLink()) return;

        this.isDownloadLink.update(isDownloadLink => !isDownloadLink);
        this.model.setField('downloadlink_attachments', this.isDownloadLink() ? 1 : 0);
        this.canZipCompress.set(this.isZipAllowed() && !this.isDownloadLink());

        if (this.isDownloadLink() && this.isZipCompress()) {
            this.isZipCompress.set(false);
            this.model.setField('zip_compress', 0);
        }
    }

    /**
     * asks for confirmation, then deletes the saved draft
     */
    public discardDraft(): void {
        this.modal.confirm('LBL_EMAIL_DISCARD_DRAFT', 'LBL_EMAIL_DISCARD_DRAFT')
            .pipe(
                filter(answer => !!answer),
                switchMap(() => this.model.delete())
            )
            .subscribe(() => this.draftDiscarded$.emit());
    }
}
