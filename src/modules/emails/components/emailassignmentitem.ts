/**
 * @module ModuleEmails
 */
import {Component, computed, DestroyRef, inject, input, NgZone, OnInit, Signal, signal, WritableSignal} from '@angular/core';
import {takeUntilDestroyed} from '@angular/core/rxjs-interop';
import {model} from '../../../services/model.service';
import {view} from '../../../services/view.service';
import {relatedmodels} from '../../../services/relatedmodels.service';
import {metadata} from '../../../services/metadata.service';
import {modelutilities} from '../../../services/modelutilities.service';
import {ObjectFieldsetFieldI} from '../../../objectcomponents/interfaces/objectcomponents.interfaces';
import {EmailAssignmentModuleI, EmailAssignmentRecordDataI} from '../interfaces/emails.interfaces';

/**
 * one record assigned to an email: module icon, linked name, a line of header fields, the detail fields and the actions of the record
 */
@Component({
    selector: 'email-assignment-item',
    templateUrl: '../templates/emailassignmentitem.html',
    providers: [model, view, relatedmodels],
    standalone: false
})
export class EmailAssignmentItem implements OnInit {

    /**
     * the module settings of the record
     */
    public moduleConfig = input.required<EmailAssignmentModuleI>();

    /**
     * the id of the record
     */
    public recordId = input.required<string>();

    /**
     * the email the record is assigned to
     */
    public emailId = input.required<string>();

    /**
     * the record as delivered by the related records route, loaded when not given
     */
    public data = input<EmailAssignmentRecordDataI>();

    /**
     * the actionset of the entry, the one of the module settings when not given
     */
    public actionset = input<string>();

    /**
     * the name of the record
     */
    public summaryText: WritableSignal<string> = signal<string>('');

    /**
     * false once the record was removed from the email
     */
    public isAssigned: WritableSignal<boolean> = signal<boolean>(true);

    /**
     * the actions of the entry
     */
    public entryActionset: Signal<string> = computed(() => this.actionset() ?? this.moduleConfig().actionset ?? '');

    /**
     * the fields shown in one line below the name
     */
    public headerFields: ObjectFieldsetFieldI[] = [];

    /**
     * the fields shown as details
     */
    public detailFields: ObjectFieldsetFieldI[] = [];

    /**
     * the record shown
     */
    public model = inject(model);

    /**
     * the display mode of the fields
     */
    private view = inject(view);

    /**
     * the link of the email to the record, used by the actions to remove the assignment
     */
    private relatedmodels = inject(relatedmodels);

    /**
     * the fieldsets of the entry
     */
    private metadata = inject(metadata);

    /**
     * converts the delivered record to model data
     */
    private modelutilities = inject(modelutilities);

    /**
     * true once the record is in the related items, so an empty list means it was removed
     */
    private isLoaded: boolean = false;

    /**
     * ends the subscriptions with the component
     */
    private destroyRef = inject(DestroyRef);

    /**
     * the zone whose stable state tells that a removal went through
     */
    private ngZone = inject(NgZone);

    /**
     * sets up the record and its link to the email
     */
    public ngOnInit(): void {
        const module: string = this.moduleConfig().module;
        this.view.displayLabels = false;
        this.model.module = module;
        this.model.id = this.recordId();

        this.headerFields = this.moduleConfig().headerfieldset ? this.metadata.getFieldSetFields(this.moduleConfig().headerfieldset) : [];
        this.detailFields = this.moduleConfig().fieldset ? this.metadata.getFieldSetFields(this.moduleConfig().fieldset) : [];

        this.relatedmodels.module = 'Emails';
        this.relatedmodels.id = this.emailId();
        this.relatedmodels.relatedModule = module;
        this.relatedmodels.linkName = this.moduleConfig().link;

        this.model.data$.pipe(takeUntilDestroyed(this.destroyRef)).subscribe(() => this.summaryText.set(this.model.getField('summary_text') ?? ''));

        if (this.data()) {
            const record = this.modelutilities.backendModel2spice(module, this.data());
            this.relatedmodels.items = [record];
            this.isLoaded = true;
            this.model.setData(record);
        } else {
            this.model.getData().subscribe(record => {
                this.relatedmodels.items = [record];
                this.isLoaded = true;
            });
        }

        // the remove action takes the record out of the related items without telling anyone
        this.ngZone.onMicrotaskEmpty.pipe(takeUntilDestroyed(this.destroyRef)).subscribe(() => {
            if (this.isLoaded && this.relatedmodels.items.length == 0 && this.isAssigned()) this.ngZone.run(() => this.isAssigned.set(false));
        });
    }
}
