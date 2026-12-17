/**
 * @module ModuleEmails
 */
import {Component, ComponentRef, DestroyRef, inject, NgZone, OnInit, signal, WritableSignal} from '@angular/core';
import {takeUntilDestroyed} from '@angular/core/rxjs-interop';
import {DomSanitizer, SafeHtml} from '@angular/platform-browser';
import {Observable, of} from 'rxjs';
import {map, tap} from 'rxjs/operators';
import {model} from '../../../services/model.service';
import {modal} from '../../../services/modal.service';
import {modellist} from '../../../services/modellist.service';
import {language} from '../../../services/language.service';
import {view} from '../../../services/view.service';
import {backend} from '../../../services/backend.service';
import {metadata} from '../../../services/metadata.service';
import {toast} from '../../../services/toast.service';
import {EmailScheduleMailboxDataI, EmailScheduleMailboxFrameI, EmailScheduleTabT} from '../interfaces/emails.interfaces';

/**
 * modal to schedule an email to the selected records of a list: the email in the composer and a preview of it in the frame of the sending mailbox
 */
@Component({
    selector: 'email-schedules-modal',
    templateUrl: '../templates/emailschedulesmodal.html',
    providers: [model, view],
    standalone: false
})
export class EmailSchedulesModal implements OnInit {

    /**
     * reference to the modal itself
     */
    public self: ComponentRef<this>;

    /**
     * the open tab
     */
    public activeTab: WritableSignal<EmailScheduleTabT> = signal<EmailScheduleTabT>('details');

    /**
     * true when mailbox, subject and text are set
     */
    public canSave: WritableSignal<boolean> = signal<boolean>(false);

    /**
     * the email text in the frame of the sending mailbox, built when the preview is opened
     */
    public previewHtml: WritableSignal<SafeHtml> = signal<SafeHtml>(undefined);

    /**
     * the scheduled email
     */
    public model = inject(model, {self: true});

    /**
     * the list the module of the records comes from
     */
    private parentModel = inject(model, {skipSelf: true});

    /**
     * the edit mode of the email fields
     */
    private view = inject(view, {self: true});

    /**
     * the labels of the toasts
     */
    private language = inject(language);

    /**
     * opens the loading modal
     */
    private modal = inject(modal);

    /**
     * the selected records the email is scheduled for
     */
    private modellist = inject(modellist);

    /**
     * schedules and test sends the email, loads the mailbox frame
     */
    private backend = inject(backend);

    /**
     * the stylesheet of the mailbox
     */
    private metadata = inject(metadata);

    /**
     * reports the result
     */
    private toast = inject(toast);

    /**
     * marks the preview html as trusted for the sandboxed frame
     */
    private sanitizer = inject(DomSanitizer);

    /**
     * the frames of the mailboxes loaded so far, by mailbox id
     */
    private mailboxFrames: Record<string, EmailScheduleMailboxFrameI> = {};

    /**
     * ends the subscriptions with the modal
     */
    private destroyRef = inject(DestroyRef);

    /**
     * the zone to read the email outside of
     */
    private ngZone = inject(NgZone);

    /**
     * sets up the scheduled email for the module of the list in edit mode
     */
    public ngOnInit(): void {
        this.view.isEditable = true;
        this.view.setEditMode();
        this.model.module = 'EmailSchedules';
        this.model.initialize(this.parentModel);
        this.model.setFields({
            parent_id: this.parentModel.id,
            parent_type: this.parentModel.module
        });
        this.model.startEdit(false);
        this.model.data$.pipe(takeUntilDestroyed(this.destroyRef)).subscribe(() => this.scheduleReadCanSave());
    }

    /**
     * reads whether the email can be saved once the current render is done
     */
    private scheduleReadCanSave(): void {
        // fields write to the email while they render: reading it right away would write signals during the render
        this.ngZone.runOutsideAngular(() => queueMicrotask(() =>
            this.canSave.set(!!this.model.getField('mailbox_id') && !!this.model.getField('email_subject') && !!this.model.getField('email_body'))
        ));
    }

    /**
     * opens a tab, the preview is rebuilt from the current text and mailbox
     * @param tab
     */
    public setActiveTab(tab: EmailScheduleTabT): void {
        this.activeTab.set(tab);
        if (tab == 'preview') this.buildPreview();
    }

    /**
     * closes the modal
     */
    public close(): void {
        this.self.destroy();
    }

    /**
     * schedules the email for the selected records of the list and closes the modal
     */
    public saveSchedule(): void {
        this.modal.openModal('SystemLoadingModal').subscribe(loadingRef => {
            loadingRef.instance.messagelabel = 'LBL_LOADING';
            const body = {
                module: this.modellist.module,
                ids: this.modellist.getSelectedIDs(),
                data: this.model.data,
                modulefilter: this.modellist.modulefilter,
                searchterm: this.modellist.searchTerm,
                aggregates: this.modellist.selectedAggregates
            };
            this.backend.postRequest(`module/EmailSchedules/${this.model.id}`, {}, body).subscribe(result => {
                loadingRef.instance.self.destroy();
                if (result.status) {
                    this.toast.sendToast(this.language.getLabel('MSG_SUCCESSFULLY_EXECUTED'), 'success');
                    this.close();
                } else {
                    this.toast.sendToast(this.language.getLabel('LBL_ERROR'), 'error');
                }
            });
        });
    }

    /**
     * sends the email as test to the current user
     */
    public sendTestEmail(): void {
        this.modal.openModal('SystemLoadingModal').subscribe(loadingRef => {
            loadingRef.instance.messagelabel = 'LBL_LOADING';
            const body = {
                parent_id: this.model.data.parent_id,
                email_subject: this.model.data.email_subject,
                email_body: this.model.data.email_body,
                mailbox_id: this.model.data.mailbox_id,
            };
            this.backend.postRequest(`module/EmailSchedules/${this.model.id}/sendtest`, {}, body).subscribe(result => {
                loadingRef.instance.self.destroy();
                if (result.success) {
                    this.toast.sendToast(this.language.getLabel('MSG_SUCCESSFULLY_EXECUTED'), 'success');
                } else {
                    this.toast.sendToast(this.language.getLabel('LBL_ERROR'), 'error');
                }
            });
        });
    }

    /**
     * builds the preview from the text in the frame of the sending mailbox
     */
    private buildPreview(): void {
        const body: string = this.model.getField('email_body') ?? '';
        this.loadMailboxFrame(this.model.getField('mailbox_id')).subscribe(frame => {
            const html: string = `<html lang="en"><head><style>${frame.stylesheet}</style></head><body><div>${frame.header}</div><div>${body}</div><div>${frame.footer}</div></body></html>`;
            this.previewHtml.set(this.sanitizer.bypassSecurityTrustHtml(html));
        });
    }

    /**
     * header, footer and stylesheet of a mailbox, loaded once; an empty frame without a mailbox
     * @param mailboxId
     */
    private loadMailboxFrame(mailboxId: string): Observable<EmailScheduleMailboxFrameI> {
        if (!mailboxId) return of({header: '', footer: '', stylesheet: ''});
        if (this.mailboxFrames[mailboxId]) return of(this.mailboxFrames[mailboxId]);

        return this.backend.get('Mailboxes', mailboxId, 'details').pipe(
            map((mailbox: EmailScheduleMailboxDataI) => ({
                header: mailbox?.mailbox_header ?? '',
                footer: mailbox?.mailbox_footer ?? '',
                stylesheet: this.metadata.getHtmlStylesheetCode(mailbox?.stylesheet) ?? ''
            })),
            tap(frame => this.mailboxFrames[mailboxId] = frame)
        );
    }
}
