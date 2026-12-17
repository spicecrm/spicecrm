/**
 * @module ObjectComponents
 */
import {Component, ComponentRef, DestroyRef, inject, OnInit, output, Signal, signal, TemplateRef, WritableSignal} from '@angular/core';
import {outputToObservable, takeUntilDestroyed} from '@angular/core/rxjs-interop';
import {model} from '../../services/model.service';
import {view} from '../../services/view.service';
import {ObjectEmailComposerI} from '../interfaces/objectcomponents.interfaces';

/**
 * modal to send a record by email in the email composer, related to the record and opening with the template list
 */
@Component({
    selector: 'object-action-mail-modal',
    templateUrl: '../templates/objectactionmailmodal.html',
    providers: [view, model],
    standalone: false
})
export class ObjectActionMailModal implements OnInit {

    /**
     * emits true once the email has been sent, the modal closes then
     */
    public mailsent = output<boolean>();

    /**
     * the record sent by email, set by the opening action
     */
    public parent: model = null;

    /**
     * the title of the modal
     */
    public titlelabel: string = 'LBL_BEANTOMAIL';

    /**
     * reference to the modal window
     */
    public self: ComponentRef<this>;

    /**
     * the footer of the composer, shown in the modal footer once the composer is rendered
     */
    public composerFooter: WritableSignal<Signal<TemplateRef<unknown>>> = signal<Signal<TemplateRef<unknown>>>(undefined);

    /**
     * the email being composed
     */
    private model = inject(model, {self: true});

    /**
     * the edit mode of the email fields
     */
    private view = inject(view, {self: true});

    /**
     * ends the subscriptions with the modal
     */
    private destroyRef = inject(DestroyRef);

    /**
     * sets up the new email related to the record in edit mode
     */
    public ngOnInit(): void {
        this.model.module = 'Emails';
        this.model.initializeModel(this.parent);
        this.model.setFields({
            parent_type: this.parent.module,
            parent_id: this.parent.id,
            parent_name: this.parent.data.summary_text
        });
        this.view.isEditable = true;
        this.view.setEditMode();
    }

    /**
     * opens the composer with the template list, shows its footer in the modal footer and closes the modal when the composer is done
     * @param composerRef
     */
    public onComposerCreated(composerRef: ComponentRef<ObjectEmailComposerI>): void {
        composerRef.setInput('hasExternalFooter', true);
        composerRef.setInput('focusTemplates', true);
        this.composerFooter.set(composerRef.instance.footerTemplate);
        outputToObservable(composerRef.instance.action$).pipe(takeUntilDestroyed(this.destroyRef)).subscribe(action => {
            if (action == 'emailsent') this.mailsent.emit(true);
            this.close();
        });
    }

    /**
     * closes the modal
     */
    public close(): void {
        this.self.destroy();
    }
}
