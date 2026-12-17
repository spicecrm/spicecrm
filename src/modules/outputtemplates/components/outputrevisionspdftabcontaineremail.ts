/**
 * @module ModuleSalesDocs
 */
import {Component, ComponentRef, DestroyRef, inject, input, OnInit, output, signal, WritableSignal} from '@angular/core';
import {outputToObservable, takeUntilDestroyed} from '@angular/core/rxjs-interop';
import {defer, EMPTY, merge, Observable, of} from 'rxjs';
import {filter, ignoreElements, map, take, tap} from 'rxjs/operators';
import {model} from '../../../services/model.service';
import {view} from '../../../services/view.service';
import {session} from '../../../services/session.service';
import {OutputEmailComposerI, OutputEmailUploadFileI} from '../interfaces/outputtemplates.interfaces';

/**
 * the email composer next to the pdf preview of the output tab, a new email related to the record with the pdf attached
 */
@Component({
    selector: 'outputrevisions-pdf-tab-container-email',
    templateUrl: '../templates/outputrevisionspdftabcontaineremail.html',
    providers: [view, model],
    standalone: false
})
export class OutputRevisionsPDFTabContainerEmail implements OnInit {

    /**
     * the pdf attached to the email
     */
    public filelist = input<OutputEmailUploadFileI[]>([]);

    /**
     * emits when the composer closes without sending, e.g. when the draft is discarded
     */
    public closed$ = output<void>();

    /**
     * the composer once it is rendered
     */
    public composer: WritableSignal<OutputEmailComposerI> = signal<OutputEmailComposerI>(undefined);

    /**
     * the record the output belongs to
     */
    private parent = inject(model, {skipSelf: true});

    /**
     * the email being composed
     */
    private model = inject(model, {self: true});

    /**
     * the edit mode of the email fields
     */
    private view = inject(view, {self: true});

    /**
     * the current user, assigned to the email
     */
    private session = inject(session);

    /**
     * ends the subscriptions with the component
     */
    private destroyRef = inject(DestroyRef);

    /**
     * sets up the new email related to the record in edit mode
     */
    public ngOnInit(): void {
        this.setModelData();
        this.view.isEditable = true;
        this.view.setEditMode();
    }

    /**
     * true when the email was changed
     */
    get isDirty(): boolean {
        return this.model.isDirty();
    }

    /**
     * true while the email cannot be sent: it misses something it needs or is being sent
     */
    get disabled(): boolean {
        return !this.composer()?.isSendable() || this.composer()?.isBusy();
    }

    /**
     * passes the pdf and the external footer to the composer and follows its actions
     * @param composerRef
     */
    public onComposerCreated(composerRef: ComponentRef<OutputEmailComposerI>): void {
        composerRef.setInput('hasExternalFooter', true);
        composerRef.setInput('uploadFiles', this.filelist());
        outputToObservable(composerRef.instance.action$).pipe(
            filter(action => action == 'emaildraftdiscarded' || action == 'emaildraftsaved'),
            takeUntilDestroyed(this.destroyRef)
        ).subscribe(() => this.closed$.emit());
        this.composer.set(composerRef.instance);
    }

    /**
     * sends the email, the observable emits once it is sent
     */
    public sendEmail(): Observable<void> {
        const composer: OutputEmailComposerI = this.composer();
        if (!composer) return EMPTY;

        return defer(() => merge(
            outputToObservable(composer.action$).pipe(filter(action => action == 'emailsent'), take(1), map((): void => undefined)),
            of(undefined).pipe(tap(() => composer.send()), ignoreElements())
        ));
    }

    /**
     * a new email related to the record, assigned to the current user
     */
    private setModelData(): void {
        this.model.module = 'Emails';
        this.model.initialize(this.parent);
        this.model.setFields({
            parent_type: this.parent.module,
            parent_id: this.parent.data.id,
            parent_name: this.parent.data.name,
            isNew: true,
            assigned_user_id: this.session.authData.userId,
            assigned_user_name: this.session.authData.userName,
            modified_by_id: this.session.authData.userId,
            modified_by_name: this.session.authData.userName,
            date_entered: new Date(),
            date_modified: new Date()
        });
        this.model.startEdit();
    }
}
