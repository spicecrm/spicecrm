/**
 * @module ModuleEmails
 */
import {AfterViewInit, Component, ComponentRef, computed, DestroyRef, ElementRef, inject, Injector, input, NgZone, OnDestroy, OnInit, Signal, signal, viewChild, WritableSignal} from '@angular/core';
import {outputToObservable, takeUntilDestroyed, toSignal} from '@angular/core/rxjs-interop';
import {EMPTY, interval, of, Subscription} from 'rxjs';
import {map, mergeMap, switchMap, tap} from 'rxjs/operators';
import {model} from '../../../services/model.service';
import {view} from '../../../services/view.service';
import {modal} from '../../../services/modal.service';
import {language} from '../../../services/language.service';
import {configurationService} from '../../../services/configuration.service';
import {userpreferences} from '../../../services/userpreferences.service';
import {EmailMailboxesService} from '../../../services/emailmailboxes.service';
import {modelattachments} from '../../../services/modelattachments.service';
import {EmailAttachmentImageModalI, EmailAttachmentPhoneModalI, EmailAttachmentRecordModalI, EmailAttachmentsCapabilityI, EmailComposerAttachmentI, EmailComposerAttachmentItemI, EmailComposerUploadFileI} from '../interfaces/emails.interfaces';

/**
 * compact attachment bar of an email: the attached files with upload progress, the ways to add files and the total size against the limit of the sender mailbox
 */
@Component({
    selector: 'email-composer-attachments',
    templateUrl: '../templates/emailcomposerattachments.html',
    providers: [modelattachments],
    standalone: false
})
export class EmailComposerAttachments implements OnInit, AfterViewInit, OnDestroy {

    /**
     * files attached to the email once its attachments are loaded, e.g. a generated pdf
     */
    public uploadFiles = input<EmailComposerUploadFileI[]>([]);

    /**
     * the attachments of the email
     */
    public attachments: WritableSignal<EmailComposerAttachmentItemI[]> = signal<EmailComposerAttachmentItemI[]>([]);

    /**
     * true while the attachments of the email are loaded
     */
    public isLoadingAttachments: WritableSignal<boolean> = signal<boolean>(true);

    /**
     * the total size of the attachments in bytes
     */
    public attachmentsSize: WritableSignal<number> = signal<number>(0);

    /**
     * the largest total size of the attachments the sender mailbox allows in bytes, 0 when unknown
     */
    public maxUploadSize: WritableSignal<number> = signal<number>(0);

    /**
     * the readable total size of the attachments
     */
    public attachmentsSizeText: Signal<string> = computed(() => this.modelattachments.humanFileSize(this.attachmentsSize()));

    /**
     * the readable largest total size of the attachments the sender mailbox allows
     */
    public maxUploadSizeText: Signal<string> = computed(() => this.maxUploadSize() ? this.modelattachments.humanFileSize(this.maxUploadSize()) : '');

    /**
     * true when the attachments are larger than the sender mailbox allows
     */
    public isAttachmentsSizeExceeded: Signal<boolean> = computed(() => this.maxUploadSize() > 0 && this.attachmentsSize() > this.maxUploadSize() && !this.isDownloadLink());

    /**
     * true when the attachments are sent as download link, the upload limit of the mailbox does not apply then
     */
    public isDownloadLink: WritableSignal<boolean> = signal<boolean>(false);

    /**
     * true when the email has a related record whose files can be attached
     */
    public hasParent: WritableSignal<boolean> = signal<boolean>(false);

    /**
     * how many files are shown side by side, taken from the width of the bar
     */
    public columns: WritableSignal<number> = signal<number>(1);

    /**
     * true when all attachments are shown, otherwise only the first row
     */
    public isShowingAll: WritableSignal<boolean> = signal<boolean>(false);

    /**
     * the attachments shown: all of them, or only as many as fit in the first row
     */
    public visibleAttachments: Signal<EmailComposerAttachmentItemI[]> = computed(() => this.isShowingAll() ? this.attachments() : this.attachments().slice(0, this.columns()));

    /**
     * how many attachments are hidden behind the more button, 0 when all are shown
     */
    public hiddenAttachmentCount: Signal<number> = computed(() => this.attachments().length - this.visibleAttachments().length);

    /**
     * true when there are more attachments than fit in the first row, the more or less button is shown then
     */
    public canCollapse: Signal<boolean> = computed(() => this.attachments().length > this.columns());

    /**
     * true while only the first row of attachments is shown, followed by the more button in the same row
     */
    public isCollapsed: Signal<boolean> = computed(() => this.canCollapse() && !this.isShowingAll());

    /**
     * true while the email is edited, the template picker and the attachment actions are offered only then
     */
    public isEditing: Signal<boolean> = toSignal(inject(view, {optional: true})?.mode$.pipe(map(mode => mode == 'edit')) ?? of(true), {requireSync: true});

    /**
     * the attachment settings: whether files can be added from a phone and how many at once
     */
    private attachmentsConfig: EmailAttachmentsCapabilityI = inject(configurationService).getCapabilityConfig('spiceattachments') ?? {};

    /**
     * true when files can be added from a phone
     */
    public isMobileUploadEnabled: boolean = !!this.attachmentsConfig.mobileupload;

    /**
     * the email the files are attached to
     */
    private model = inject(model);

    /**
     * the modal service for the dialogs that add attachments
     */
    private modal = inject(modal);

    /**
     * the translations for the size warning
     */
    private language = inject(language);

    /**
     * the total size the size warning was last shown for, so it is shown once per new total
     */
    private warnedAttachmentsSize: number = 0;

    /**
     * the injector the attachment dialogs are opened with, so they work on the attachments of this email
     */
    private injector = inject(Injector);

    /**
     * the attachments of the email
     */
    private modelattachments = inject(modelattachments);

    /**
     * the date format of the user for the attachment dates
     */
    private userpreferences = inject(userpreferences);

    /**
     * reads the upload limit of the sender mailbox
     */
    private emailMailboxes = inject(EmailMailboxesService);

    /**
     * ends the subscriptions with the component
     */
    private destroyRef = inject(DestroyRef);

    /**
     * the zone to read the email outside of
     */
    private ngZone = inject(NgZone);

    /**
     * the bar element, its width decides how many files are shown side by side
     */
    private bar = viewChild.required<ElementRef<HTMLElement>>('bar');

    /**
     * the hidden file input behind the upload button
     */
    private fileInput = viewChild.required<ElementRef<HTMLInputElement>>('fileInput');

    /**
     * watches the width of the bar
     */
    private resizeObserver: ResizeObserver;

    /**
     * refreshes the attachment list while files are uploaded, so the progress moves
     */
    private uploadProgressSubscription: Subscription;

    /**
     * the mailbox the upload limit was loaded for
     */
    private maxUploadMailboxId: string;

    /**
     * true while a read of the email is scheduled
     */
    private isReadModelScheduled: boolean = false;

    /**
     * loads the attachments of the email and follows the email for its related record and sender mailbox
     */
    public ngOnInit(): void {
        this.modelattachments.module = this.model.module;
        this.modelattachments.id = this.model.id;
        this.modelattachments.getAttachments().subscribe(() => {
            this.isLoadingAttachments.set(false);
            this.uploadInitialFiles();
            // the attachments the email already has were warned about where they were added
            this.warnedAttachmentsSize = this.modelattachments.totalFileSize;
            this.readAttachments();
        });
        this.modelattachments.attachmentDeleted$.pipe(takeUntilDestroyed(this.destroyRef)).subscribe(() => this.readAttachments());
        this.modelattachments.loaded$.pipe(takeUntilDestroyed(this.destroyRef)).subscribe(() => this.readAttachments());

        this.model.data$.pipe(takeUntilDestroyed(this.destroyRef)).subscribe(() => this.scheduleReadModel());
        this.scheduleReadModel();
    }

    /**
     * starts watching the width of the bar
     */
    public ngAfterViewInit(): void {
        this.resizeObserver = new ResizeObserver(entries => this.setColumns(entries[0].contentRect.width));
        this.resizeObserver.observe(this.bar().nativeElement);
    }

    /**
     * stops watching the width and the uploads
     */
    public ngOnDestroy(): void {
        this.resizeObserver?.disconnect();
        this.uploadProgressSubscription?.unsubscribe();
    }

    /**
     * opens the file selection to attach files
     */
    public selectFiles(): void {
        this.fileInput().nativeElement.click();
    }

    /**
     * uploads the files chosen in the file selection as attachments
     */
    public uploadSelectedFiles(): void {
        this.uploadSelectedFileList(this.fileInput().nativeElement.files);
        this.fileInput().nativeElement.value = '';
    }

    /**
     * uploads the files dropped on the attachment bar as attachments
     * @param event
     */
    public dropFiles(event: DragEvent): void {
        event.preventDefault();
        if (!this.isEditing()) return;
        this.uploadSelectedFileList(event.dataTransfer?.files);
    }

    /**
     * opens the dialog to add an image, e.g. a screenshot from the clipboard
     */
    public addImage(): void {
        this.modal.openModal('SpiceAttachmentAddImageModal', true, this.injector).pipe(
            switchMap((modalRef: ComponentRef<EmailAttachmentImageModalI>) => modalRef.instance.responseSubject)
        ).subscribe(() => this.readAttachments());
    }

    /**
     * opens the QR code dialog and attaches every file taken or picked on the phone as it arrives
     */
    public addFromPhone(): void {
        this.modal.openModal('SpiceAttachmentAddFromPhoneModal', true, this.injector).pipe(
            tap((modalRef: ComponentRef<EmailAttachmentPhoneModalI>) => modalRef.setInput('maxFiles', this.attachmentsConfig.mobileuploadmaxfiles ?? 1)),
            switchMap((modalRef: ComponentRef<EmailAttachmentPhoneModalI>) => outputToObservable(modalRef.instance.response)),
            mergeMap(file => this.modelattachments.uploadFileBase64(file.file, file.filename, file.filemimetype) ?? EMPTY)
        ).subscribe(() => this.readAttachments());
    }

    /**
     * opens the dialog to attach files of the related record
     */
    public addFromRecord(): void {
        this.modal.openModal('SpiceAttachmentAddFromRecordModal', true, this.injector)
            .subscribe((modalRef: ComponentRef<EmailAttachmentRecordModalI>) => modalRef.instance.parent = this.model);
    }

    /**
     * shows all attachments or only the first row again
     */
    public toggleShowAll(): void {
        this.isShowingAll.update(isShowingAll => !isShowingAll);
    }

    /**
     * removes an attachment from the email
     * @param attachmentId
     */
    public removeAttachment(attachmentId: string): void {
        this.modelattachments.deleteAttachment(attachmentId);
    }

    /**
     * uploads the files given to the composer as attachments of the email
     */
    private uploadInitialFiles(): void {
        if (this.uploadFiles().length == 0) return;

        this.modelattachments.uploadAttachmentsBase64FromArray(this.uploadFiles())?.subscribe(() => this.readAttachments());
    }

    /**
     * uploads files as attachments of the email
     * @param files
     */
    private uploadSelectedFileList(files: FileList): void {
        if (!files || files.length == 0) return;

        this.modelattachments.uploadAttachmentsBase64(files)?.subscribe(() => this.readAttachments());
        this.readAttachments();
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
            this.hasParent.set(!!this.model.getField('parent_type') && !!this.model.getField('parent_id'));
            this.isDownloadLink.set(!!+this.model.getField('downloadlink_attachments'));
            this.loadMaxUploadSize(this.model.getField('mailbox_id'));
        }));
    }

    /**
     * loads the upload limit of the sender mailbox when the mailbox changed
     * @param mailboxId
     */
    private loadMaxUploadSize(mailboxId: string): void {
        if (!mailboxId || mailboxId == this.maxUploadMailboxId) return;

        this.maxUploadMailboxId = mailboxId;
        this.emailMailboxes.getMailboxSettings(mailboxId).subscribe(mailbox => {
            this.maxUploadSize.set(+mailbox?.max_upload || 0);
            this.warnAboutAttachmentsSize();
        });
    }

    /**
     * takes the attachments from the attachments service, keeps their count and total size on the email and follows running uploads
     */
    private readAttachments(): void {
        const files: EmailComposerAttachmentI[] = this.modelattachments.files.filter(file => file.file_mime_type != 'folder');
        this.attachments.set(files.map(file => this.buildAttachmentItem(file)));
        this.attachmentsSize.set(this.modelattachments.totalFileSize);
        this.model.setField('attachments_size', this.modelattachments.totalFileSize, false);
        this.model.setField('attachments_count', files.length, false);
        this.followUploadProgress(files.some(file => file.uploadprogress !== undefined));
        if (!this.uploadProgressSubscription) this.warnAboutAttachmentsSize();
    }

    /**
     * shows an error when the attachments exceed the upload limit of the sender mailbox, once for every new total size
     */
    private warnAboutAttachmentsSize(): void {
        if (!this.isAttachmentsSizeExceeded() || this.attachmentsSize() == this.warnedAttachmentsSize) return;

        this.warnedAttachmentsSize = this.attachmentsSize();
        this.modal.info(this.language.getLabelFormatted('LBL_EXCEEDS_MAX_ATTACHMENTS', [this.attachmentsSizeText(), this.maxUploadSizeText()]), 'LBL_ERROR');
    }

    /**
     * refreshes the attachment list every 200 ms while files are uploaded, stops once all are done
     * @param isUploading
     */
    private followUploadProgress(isUploading: boolean): void {
        if (!isUploading) {
            this.uploadProgressSubscription?.unsubscribe();
            this.uploadProgressSubscription = undefined;
            return;
        }

        this.uploadProgressSubscription ??= interval(200).subscribe(() => this.readAttachments());
    }

    /**
     * the list entry of an attachment
     * @param file
     */
    private buildAttachmentItem(file: EmailComposerAttachmentI): EmailComposerAttachmentItemI {
        return {
            id: file.id,
            filename: file.filename,
            fileMimeType: file.file_mime_type,
            dateText: file.date ? file.date.format(this.userpreferences.getDateFormat()) : '',
            sizeText: this.modelattachments.humanFileSize(parseInt(String(file.filesize))),
            isUploading: file.uploadprogress !== undefined,
            uploadProgress: file.uploadprogress ?? 0
        };
    }

    /**
     * sets how many files are shown side by side for the width of the bar
     * @param width
     */
    private setColumns(width: number): void {
        this.columns.set(width < 480 ? 1 : width < 900 ? 2 : 3);
    }
}
