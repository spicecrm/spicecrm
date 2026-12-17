/**
 * @module ModuleEmails
 */
import {Component, computed, DestroyRef, inject, NgZone, OnInit, Signal, signal, WritableSignal} from '@angular/core';
import {takeUntilDestroyed} from '@angular/core/rxjs-interop';
import {model} from '../../../services/model.service';
import {view} from '../../../services/view.service';
import {EmailAssignmentListConfigI, EmailComposerActionT, EmailViewConfigI, EmailViewTabT} from '../interfaces/emails.interfaces';

/**
 * view of an email split in two: header, attachments and text on the left, a draft being edited in the composer instead; a side panel with the assignments and the tracking on the right
 */
@Component({
    selector: 'email-view',
    templateUrl: '../templates/emailview.html',
    providers: [view],
    host: {
        '(window:resize)': 'onWindowResize()'
    },
    standalone: false
})
export class EmailView implements OnInit {

    /**
     * the assignment settings, set by the componentset
     */
    public componentconfig: EmailViewConfigI = {};

    /**
     * the open tab of the side panel
     */
    public activeTab: WritableSignal<EmailViewTabT> = signal<EmailViewTabT>('crm');

    /**
     * true while the email is a draft
     */
    public isDraft: WritableSignal<boolean> = signal<boolean>(false);

    /**
     * true while the email is edited, a draft is shown in the composer then
     */
    public isEditing: WritableSignal<boolean> = signal<boolean>(false);

    /**
     * true while a draft is edited in the composer
     */
    public isComposing: Signal<boolean> = computed(() => this.isDraft() && this.isEditing());

    /**
     * the attachments shown as tiles with preview and download, the first row only until expanded, hidden when there are none
     */
    public readonly attachmentsConfig = {tiles: true, hideWhenEmpty: true, collapsedTileCount: 3};

    /**
     * the assignment settings of the CRM tab, empty when not configured
     */
    public get assignmentsConfig(): EmailAssignmentListConfigI {
        return this.componentconfig.assignments ?? EmailView.NO_ASSIGNMENTS_CONFIG;
    }

    /**
     * the assignment settings without modules, one instance so the binding keeps its reference
     */
    private static readonly NO_ASSIGNMENTS_CONFIG: EmailAssignmentListConfigI = {};

    /**
     * the email shown
     */
    private model = inject(model);

    /**
     * the edit or display mode of the fields of this view
     */
    private view = inject(view);

    /**
     * ends the subscriptions with the component
     */
    private destroyRef = inject(DestroyRef);

    /**
     * the zone to read the email outside of
     */
    private ngZone = inject(NgZone);

    /**
     * follows the status of the email
     */
    public ngOnInit(): void {
        this.model.data$.pipe(takeUntilDestroyed(this.destroyRef)).subscribe(() => this.scheduleReadStatus());
        this.model.mode$.pipe(takeUntilDestroyed(this.destroyRef)).subscribe(mode => this.setEditing(mode == 'edit'));
        this.scheduleReadStatus();
    }

    /**
     * opens the draft in the composer
     */
    public editDraft(): void {
        this.model.startEdit();
    }

    /**
     * the view is checked on a window resize, so its height follows the window to the bottom
     */
    public onWindowResize(): void {
        // the host listener marks the view for check, system-to-bottom recalculates the height there
    }

    /**
     * opens a tab of the side panel
     * @param tab
     */
    public setActiveTab(tab: EmailViewTabT): void {
        this.activeTab.set(tab);
    }

    /**
     * handles the end of the composer: a cancel drops the changes, a saved draft is shown read only, a sent email is reloaded and shown as sent
     * @param action
     */
    public handleComposerAction(action: EmailComposerActionT): void {
        switch (action) {
            case 'cancel':
                this.model.cancelEdit();
                break;
            case 'emaildraftsaved':
                if (this.model.isEditing) this.model.endEdit();
                break;
            case 'emailsent':
                if (this.model.isEditing) this.model.endEdit();
                this.model.getData().subscribe();
                break;
        }
    }

    /**
     * reads the status of the email once the current render is done
     */
    private scheduleReadStatus(): void {
        // fields write to the email while they render: reading it right away would write signals during the render
        this.ngZone.runOutsideAngular(() => queueMicrotask(() => this.setDraftMode(['draft', 'created'].includes(this.model.getField('status')))));
    }

    /**
     * takes the status of the email, a draft is shown read only until it is edited
     * @param isDraft
     */
    private setDraftMode(isDraft: boolean): void {
        if (isDraft == this.isDraft()) return;

        this.isDraft.set(isDraft);
        this.setEditing(this.model.isEditing);
    }

    /**
     * follows the edit mode of the email, only a draft gets editable fields
     * @param isEditing
     */
    private setEditing(isEditing: boolean): void {
        this.isEditing.set(isEditing);
        this.view.isEditable = this.isDraft() && isEditing;
        if (this.view.isEditable) {
            this.view.setEditMode();
        } else {
            this.view.setViewMode();
        }
    }
}
