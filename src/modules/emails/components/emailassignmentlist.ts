/**
 * @module ModuleEmails
 */
import {Component, ComponentRef, computed, input, DestroyRef, inject, NgZone, OnInit, Signal, signal, WritableSignal} from '@angular/core';
import {takeUntilDestroyed} from '@angular/core/rxjs-interop';
import {forkJoin, Observable, of} from 'rxjs';
import {catchError, filter, map, switchMap} from 'rxjs/operators';
import {model} from '../../../services/model.service';
import {backend} from '../../../services/backend.service';
import {modal} from '../../../services/modal.service';
import {language} from '../../../services/language.service';
import {relatedmodels} from '../../../services/relatedmodels.service';
import {view} from '../../../services/view.service';
import {EmailAssignmentListConfigI, EmailAssignmentModuleI, EmailAssignmentRecordDataI, EmailAssignmentRecordI} from '../interfaces/emails.interfaces';

/**
 * the assignments of an email: the primary assignment in a box on top, the original message file, the records of all configured modules as one list, and adding a record by choosing the module and then the record
 */
@Component({
    selector: 'email-assignment-list',
    templateUrl: '../templates/emailassignmentlist.html',
    providers: [relatedmodels, view],
    standalone: false
})
export class EmailAssignmentList implements OnInit {

    /**
     * the modules, fieldsets and actions
     */
    public componentconfig = input<EmailAssignmentListConfigI>({});

    /**
     * the records assigned to the email, without the primary assignment
     */
    public records: WritableSignal<EmailAssignmentRecordI[]> = signal<EmailAssignmentRecordI[]>([]);

    /**
     * true while the records are loaded
     */
    public isLoading: WritableSignal<boolean> = signal<boolean>(true);

    /**
     * the module of the primary assignment
     */
    public parentType: WritableSignal<string> = signal<string>('');

    /**
     * the id of the primary assignment
     */
    public parentId: WritableSignal<string> = signal<string>('');

    /**
     * true when the email keeps its original message as file
     */
    public hasOriginalFile: WritableSignal<boolean> = signal<boolean>(false);

    /**
     * the field config of the original message file, shown as tile
     */
    public readonly originalFileFieldConfig = {readonly: true, hidelabel: true, tile: true};

    /**
     * the module settings of the primary assignment, a bare one for a module that is not configured
     */
    public primaryModuleConfig: Signal<EmailAssignmentModuleI> = computed(() =>
        this.findModuleConfig(this.parentType()) ?? {module: this.parentType(), link: ''}
    );

    /**
     * the records without the primary assignment
     */
    public furtherRecords: Signal<EmailAssignmentRecordI[]> = computed(() =>
        this.records().filter(record => !(record.moduleConfig.module == this.parentType() && record.data.id == this.parentId()))
    );

    /**
     * the email the assignments belong to
     */
    public model = inject(model);

    /**
     * loads the assigned records
     */
    private backend = inject(backend);

    /**
     * opens the dialogs to add an assignment
     */
    private modal = inject(modal);

    /**
     * the module names
     */
    private language = inject(language);

    /**
     * adds the chosen records to the email
     */
    private relatedmodels = inject(relatedmodels);

    /**
     * ends the subscriptions with the component
     */
    private destroyRef = inject(DestroyRef);

    /**
     * the zone to read the email outside of
     */
    private ngZone = inject(NgZone);

    /**
     * loads the assigned records and follows the primary assignment of the email
     */
    public ngOnInit(): void {
        this.model.data$.pipe(takeUntilDestroyed(this.destroyRef)).subscribe(() => this.scheduleReadParent());
        this.scheduleReadParent();
        this.loadRecords();
    }

    /**
     * asks for the module, then opens the lookup of the module and assigns the chosen records
     */
    public addAssignment(): void {
        let moduleConfig: EmailAssignmentModuleI;

        this.modal.prompt('input', '', this.language.getLabel('LBL_SELECT_MODULE'), 'shade', null, this.buildModuleOptions(), 'radio').pipe(
            filter((module: string) => !!this.findModuleConfig(module)),
            switchMap((module: string) => {
                moduleConfig = this.findModuleConfig(module);
                return this.modal.openModal('ObjectModalModuleLookup');
            }),
            switchMap((lookupRef: ComponentRef<{module: string, multiselect: boolean, selectedItems: Observable<EmailAssignmentRecordDataI[]>}>) => {
                lookupRef.instance.module = moduleConfig.module;
                lookupRef.instance.multiselect = true;
                return lookupRef.instance.selectedItems;
            }),
            switchMap(items => this.assignRecords(moduleConfig, items))
        ).subscribe(() => this.loadRecords());
    }

    /**
     * assigns records of a module to the email
     * @param moduleConfig
     * @param items
     */
    private assignRecords(moduleConfig: EmailAssignmentModuleI, items: EmailAssignmentRecordDataI[]): Observable<unknown> {
        this.relatedmodels.module = this.model.module;
        this.relatedmodels.id = this.model.id;
        this.relatedmodels.relatedModule = moduleConfig.module;
        this.relatedmodels.linkName = moduleConfig.link;
        return this.relatedmodels.addItems(items);
    }

    /**
     * loads the records of every configured module and lists them together
     */
    private loadRecords(): void {
        const modules: EmailAssignmentModuleI[] = this.componentconfig().modules ?? [];
        if (modules.length == 0) {
            this.isLoading.set(false);
            return;
        }

        forkJoin(modules.map(moduleConfig => this.loadModuleRecords(moduleConfig))).subscribe(recordLists => {
            this.records.set(recordLists.flat());
            this.isLoading.set(false);
        });
    }

    /**
     * the records of one module assigned to the email, none when the module cannot be read
     * @param moduleConfig
     */
    private loadModuleRecords(moduleConfig: EmailAssignmentModuleI): Observable<EmailAssignmentRecordI[]> {
        return this.backend.getRequest(`module/${this.model.module}/${this.model.id}/related/${moduleConfig.link}`, {module: moduleConfig.module, limit: 50}).pipe(
            map((list: EmailAssignmentRecordDataI[]) => (Array.isArray(list) ? list : []).map(data => ({moduleConfig, data}))),
            catchError(() => of([]))
        );
    }

    /**
     * the configured modules as options of the module prompt
     */
    private buildModuleOptions(): {value: string, display: string}[] {
        return (this.componentconfig().modules ?? []).map(moduleConfig => ({value: moduleConfig.module, display: this.language.getModuleName(moduleConfig.module)}));
    }

    /**
     * the module settings of a module, undefined when it is not configured
     * @param module
     */
    private findModuleConfig(module: string): EmailAssignmentModuleI {
        return (this.componentconfig().modules ?? []).find(moduleConfig => moduleConfig.module == module);
    }

    /**
     * reads the primary assignment and the original file once the current render is done
     */
    private scheduleReadParent(): void {
        // fields write to the email while they render: reading it right away would write signals during the render
        this.ngZone.runOutsideAngular(() => queueMicrotask(() => {
            this.parentType.set(this.model.getField('parent_type') ?? '');
            this.parentId.set(this.model.getField('parent_id') ?? '');
            this.hasOriginalFile.set(!!this.model.getField('file_name'));
        }));
    }
}
