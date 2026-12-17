/**
 * @module ModuleEmails
 */
import {ChangeDetectorRef, Component, ComponentRef, computed, DestroyRef, ElementRef, inject, OnDestroy, OnInit, Signal, signal, viewChild, WritableSignal} from '@angular/core';
import {takeUntilDestroyed} from '@angular/core/rxjs-interop';
import {DomSanitizer, SafeResourceUrl} from '@angular/platform-browser';
import {merge, of, Subject} from 'rxjs';
import {catchError, map, switchMap} from 'rxjs/operators';
import {model} from '../../../services/model.service';
import {modellist} from '../../../services/modellist.service';
import {view} from '../../../services/view.service';
import {EmailTemplatesService} from '../../../services/emailtemplates.service';
import {EmailTemplateI, EmailTemplateTargetFieldsI, ParsedEmailTemplateI} from '../../../services/interfaces.service';
import {ObjectListFilterI, ObjectModalLookupSwitchableFilterI} from '../../../objectcomponents/interfaces/objectcomponents.interfaces';

/**
 * search modal for the email templates with a preview of the selected template parsed for the related record of the email, writes the previewed template to the email on use
 */
@Component({
    selector: 'email-composer-template-picker-modal',
    templateUrl: '../templates/emailcomposertemplatepickermodal.html',
    providers: [view, modellist, model],
    standalone: false
})
export class EmailComposerTemplatePickerModal implements OnInit, OnDestroy {

    /**
     * reference to the modal, set by the modal service
     */
    public self: ComponentRef<this>;

    /**
     * the email the template is written to, set by the component opening the modal
     */
    public email: model;

    /**
     * the fields of the email the template is written to and whether it is parsed for the related record, set by the component opening the modal
     */
    public targetFields: EmailTemplateTargetFieldsI;

    /**
     * the filter limiting the list to the templates for every module and for the module of the related record, switchable in the header
     */
    public switchableFilter: ObjectModalLookupSwitchableFilterI;

    /**
     * true while the module filter is applied
     */
    public isSwitchableFilterActive: WritableSignal<boolean> = signal<boolean>(true);

    /**
     * the id of the selected template
     */
    public selectedId: WritableSignal<string> = signal<string>(undefined);

    /**
     * the selected template as it is written to the email, undefined until it is loaded
     */
    public preview: WritableSignal<ParsedEmailTemplateI> = signal<ParsedEmailTemplateI>(undefined);

    /**
     * the address of the previewed body for the preview frame
     */
    public previewUrl: WritableSignal<SafeResourceUrl> = signal<SafeResourceUrl>(undefined);

    /**
     * true while the selected template is loaded
     */
    public isLoadingPreview: WritableSignal<boolean> = signal<boolean>(false);

    /**
     * true when the previewed template can be used
     */
    public canUse: Signal<boolean> = computed(() => !!this.selectedId() && !this.isLoadingPreview() && this.preview() !== undefined);

    /**
     * the list service loading the templates
     */
    public modellist = inject(modellist);

    /**
     * the scrollable list, loads more templates when scrolled to its end
     */
    private listContent = viewChild<ElementRef<HTMLElement>>('listcontent');

    /**
     * loads and writes the templates
     */
    private emailTemplates = inject(EmailTemplatesService);

    /**
     * trusts the object url of the preview for the frame
     */
    private sanitizer = inject(DomSanitizer);

    /**
     * the change detector, the list service changes the list outside of signals
     */
    private changeDetectorRef = inject(ChangeDetectorRef);

    /**
     * ends the subscriptions with the modal
     */
    private destroyRef = inject(DestroyRef);

    /**
     * the loaded templates by id, so selecting a template again does not load it again
     */
    private loadedTemplates = new Map<string, ParsedEmailTemplateI>();

    /**
     * the ids of the templates to load, only the last one requested is loaded to the end
     */
    private previewRequests$ = new Subject<string>();

    /**
     * the object url of the previewed body, revoked when it is replaced
     */
    private objectUrl: string;

    /**
     * loads the requested templates and shows the latest one, and repaints when the list service loaded the list
     */
    constructor() {
        merge(this.modellist.listDataChanged$, this.modellist.listfield$).pipe(
            takeUntilDestroyed(this.destroyRef)
        ).subscribe(() => {
            this.keepSelectionInList();
            this.changeDetectorRef.markForCheck();
        });

        this.previewRequests$.pipe(
            switchMap(id => this.emailTemplates.loadTemplateContent(this.email, id, this.targetFields.isParsed ?? true).pipe(
                map(template => ({id, template})),
                catchError(() => of({id, template: undefined as ParsedEmailTemplateI}))
            )),
            takeUntilDestroyed(this.destroyRef)
        ).subscribe(({id, template}) => {
            if (template) this.loadedTemplates.set(id, template);
            if (id == this.selectedId()) this.showPreview(template);
        });
    }

    /**
     * sets the filters on the list service and loads the email templates
     */
    public ngOnInit(): void {
        this.switchableFilter = this.buildModuleFilter(this.email.getField('parent_type'));

        this.modellist.filter.set(this.buildListFilter());
        this.modellist.useCache = false;
        this.modellist.initialize('EmailTemplates', 'EmailComposerTemplatePickerModal');
        // the aggregates pinned in the list view slide over the modal instead of being docked
        this.modellist.aggregatesPinned = false;
        this.modellist.getListData();
    }

    /**
     * revokes the object url of the preview
     */
    public ngOnDestroy(): void {
        if (this.objectUrl) URL.revokeObjectURL(this.objectUrl);
    }

    /**
     * switches the module filter on or off and reloads the list
     * @param isActive
     */
    public toggleSwitchableFilter(isActive: boolean): void {
        this.isSwitchableFilterActive.set(isActive);
        this.modellist.filter.set(this.buildListFilter());
        this.modellist.getListData();
    }

    /**
     * loads more templates when the list is scrolled to its end
     */
    public onScroll(): void {
        const element: HTMLElement = this.listContent()?.nativeElement;
        if (element && element.scrollTop + element.clientHeight + 50 > element.scrollHeight) this.modellist.loadMoreList();
    }

    /**
     * selects a template and loads it for the preview
     * @param id
     */
    public selectTemplate(id: string): void {
        this.selectedId.set(id);

        if (!id || this.loadedTemplates.has(id)) {
            this.showPreview(id ? this.loadedTemplates.get(id) : undefined);
            return;
        }

        this.isLoadingPreview.set(true);
        this.previewRequests$.next(id);
    }

    /**
     * writes the previewed template to the email and closes the modal
     */
    public use(): void {
        if (!this.canUse()) return;

        this.emailTemplates.writeTemplateContent(this.email, this.preview(), this.targetFields).subscribe();
        this.close();
    }

    /**
     * closes the modal without using a template
     */
    public close(): void {
        this.self.destroy();
    }

    /**
     * shows a loaded template in the preview, none for undefined
     * @param template
     */
    private showPreview(template: ParsedEmailTemplateI): void {
        if (this.objectUrl) URL.revokeObjectURL(this.objectUrl);
        this.objectUrl = template ? URL.createObjectURL(new Blob([template.body_html ?? ''], {type: 'text/html'})) : undefined;

        this.preview.set(template);
        this.previewUrl.set(this.objectUrl ? this.sanitizer.bypassSecurityTrustResourceUrl(this.objectUrl) : undefined);
        this.isLoadingPreview.set(false);
    }

    /**
     * selects the first template listed when the selected one is not in the loaded list
     */
    private keepSelectionInList(): void {
        const list: EmailTemplateI[] = this.modellist.listData.list ?? [];
        if (list.some(item => item.id == this.selectedId())) return;
        this.selectTemplate(list[0]?.id);
    }

    /**
     * the filter of the list: the email templates, and while it is on the module filter
     */
    private buildListFilter(): ObjectListFilterI {
        const conditions: ObjectListFilterI['conditions'] = [{field: 'type', operator: 'equals', filtervalue: 'email'}];
        if (this.isSwitchableFilterActive() && this.switchableFilter) {
            conditions.push({logicaloperator: this.switchableFilter.filter.logicaloperator, conditions: this.switchableFilter.filter.conditions});
        }

        return {logicaloperator: 'and', groupscope: 'all', conditions};
    }

    /**
     * the filter the user can switch off: the templates for every module and for the module of the related record, none without a related record
     * @param parentType
     */
    private buildModuleFilter(parentType: string): ObjectModalLookupSwitchableFilterI {
        if (!parentType) return undefined;

        return {
            label: 'LBL_FOR_MODULE',
            module: parentType,
            filter: {
                logicaloperator: 'or',
                groupscope: 'all',
                conditions: [
                    {field: 'for_bean', operator: 'equals', filtervalue: '*'},
                    {field: 'for_bean', operator: 'equals', filtervalue: parentType}
                ]
            }
        };
    }
}
