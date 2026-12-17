/**
 * @module ObjectComponents
 */
import {ChangeDetectorRef, Component, ComponentRef, computed, DestroyRef, ElementRef, inject, OnInit, output, signal, viewChild} from '@angular/core';
import {takeUntilDestroyed} from '@angular/core/rxjs-interop';
import {merge, Observable, of, Subject} from 'rxjs';
import {catchError, map, switchMap} from 'rxjs/operators';
import {backend} from '../../services/backend.service';
import {language} from '../../services/language.service';
import {metadata} from '../../services/metadata.service';
import {model} from '../../services/model.service';
import {modellist} from '../../services/modellist.service';
import {view} from '../../services/view.service';
import {ObjectEditModalConfigI, ObjectListFilterI, TextSnippetFormatT} from '../interfaces/objectcomponents.interfaces';

/**
 * lookup modal for text snippets with a preview of the selected snippet compiled with the current record, emits the compiled text on insert
 */
@Component({
    selector: 'object-text-snippet-picker-modal',
    templateUrl: '../templates/objecttextsnippetpickermodal.html',
    providers: [view, modellist, model],
    host: {
        '(keydown)': 'onKeydown($event)'
    },
    standalone: false
})
export class ObjectTextSnippetPickerModal implements OnInit {

    /**
     * emits the compiled text of the inserted snippet
     */
    public response = output<string>();

    /**
     * reference to the modal, set by the modal service
     */
    public self: ComponentRef<this>;

    /**
     * the module filter limiting the snippets to the ones for the record's module, set by the component opening the modal
     */
    public modulefilter: string = '';

    /**
     * the format the snippet is compiled to, set by the component opening the modal
     */
    public format = signal<TextSnippetFormatT>('HTML');

    /**
     * the record the snippet is compiled with and the module filter is evaluated for, set by the component opening the modal
     */
    public recordModel = signal<model>(undefined);

    /**
     * the term the snippets are searched by
     */
    public searchTerm: string = '';

    /**
     * whether the module filter is applied to the list
     */
    public isModuleFilterActive = signal<boolean>(true);

    /**
     * whether only the snippets in the user's language and those without a language are listed
     */
    public isLanguageFilterActive = signal<boolean>(true);

    /**
     * the id of the selected snippet
     */
    public selectedId = signal<string>(undefined);

    /**
     * the selected snippet compiled with the record, undefined until it is compiled
     */
    public preview = signal<string>(undefined);

    /**
     * true while the selected snippet is compiled
     */
    public isCompiling = signal<boolean>(false);

    /**
     * the translated name of the record's module, shown on the module filter
     */
    public moduleName = computed<string>(() => this.recordModel()?.module ? this.language.getModuleName(this.recordModel().module) : '');

    /**
     * whether the selected snippet is compiled and can be inserted
     */
    public canInsert = computed<boolean>(() => !!this.selectedId() && !this.isCompiling() && this.preview() !== undefined);

    /**
     * the translated name of the user's language, shown on the language filter
     */
    public languageName: string = '';

    /**
     * whether the user may create text snippets
     */
    public canCreate: boolean = false;

    /**
     * the scrollable list, loads more snippets when scrolled to its end
     */
    private listContent = viewChild<ElementRef<HTMLElement>>('listcontent');

    /**
     * the timeout delaying the search until the user stops typing
     */
    private searchTimeout: number;

    /**
     * the compiled snippets by id, so selecting a snippet again does not compile it again
     */
    private compiledSnippets = new Map<string, string>();

    /**
     * the ids of the snippets to compile, only the last one requested is compiled to the end
     */
    private compileRequests$ = new Subject<string>();

    /**
     * the list service loading the snippets
     */
    public modellist = inject(modellist);

    /**
     * the language service
     */
    public language = inject(language);

    /**
     * the backend service
     */
    private backend = inject(backend);

    /**
     * the metadata service
     */
    private metadata = inject(metadata);

    /**
     * a model of the TextSnippets module, used to create a new snippet
     */
    private snippetModel = inject(model);

    /**
     * the destroy reference of the component
     */
    private destroyRef = inject(DestroyRef);

    /**
     * the change detector, the list service changes the list outside of signals
     */
    private changeDetectorRef = inject(ChangeDetectorRef);

    /**
     * compiles the requested snippets and shows the latest one as preview, and repaints when the list service loaded the list
     */
    constructor() {
        merge(this.modellist.listDataChanged$, this.modellist.listfield$).pipe(
            takeUntilDestroyed(this.destroyRef)
        ).subscribe(() => {
            this.keepSelectionInList();
            this.changeDetectorRef.markForCheck();
        });

        this.compileRequests$.pipe(
            switchMap(id => this.compileSnippet(id).pipe(
                map(text => ({id, text})),
                catchError(() => of({id, text: undefined as string}))
            )),
            takeUntilDestroyed(this.destroyRef)
        ).subscribe(({id, text}) => {
            if (text !== undefined) this.compiledSnippets.set(id, text);
            if (id !== this.selectedId()) return;
            this.preview.set(text);
            this.isCompiling.set(false);
        });
    }

    /**
     * sets the filters on the list service and loads the snippets
     */
    public ngOnInit(): void {
        this.languageName = this.language.getLabel('LANG_' + (this.language.currentlanguage ?? '').toUpperCase());
        this.canCreate = this.metadata.checkModuleAcl('TextSnippets', 'create');
        this.snippetModel.module = 'TextSnippets';

        this.modellist.modulefilter = this.modulefilter;
        this.modellist.filtercontext = this.recordModel() ? {module: this.recordModel().module} : undefined;
        this.modellist.filter.set(this.buildLanguageFilter());
        this.modellist.useCache = false;
        this.modellist.initialize('TextSnippets', 'ObjectTextSnippetPickerModal');
        this.modellist.getListData();
    }

    /**
     * the filter limiting the list to the snippets in the user's language and those without a language, undefined while the language filter is off
     */
    private buildLanguageFilter(): ObjectListFilterI {
        if (!this.isLanguageFilterActive()) return undefined;

        return {
            logicaloperator: 'and',
            groupscope: 'all',
            conditions: [{
                logicaloperator: 'or',
                conditions: [
                    {field: 'language', operator: 'equals', filtervalue: this.language.currentlanguage},
                    {field: 'language', operator: 'empty'}
                ]
            }]
        };
    }

    /**
     * switches the module filter on or off and reloads the list
     */
    public toggleModuleFilter(): void {
        this.isModuleFilterActive.update(isActive => !isActive);
        this.modellist.modulefilter = this.isModuleFilterActive() ? this.modulefilter : '';
        this.modellist.reLoadList();
    }

    /**
     * switches the language filter on or off and reloads the list
     */
    public toggleLanguageFilter(): void {
        this.isLanguageFilterActive.update(isActive => !isActive);
        this.modellist.filter.set(this.buildLanguageFilter());
        this.modellist.reLoadList();
    }

    /**
     * searches the snippets once the user stops typing, immediately on enter
     * @param event
     */
    public triggerSearch(event: KeyboardEvent): void {
        window.clearTimeout(this.searchTimeout);
        if (this.searchTerm === (this.modellist.searchTerm ?? '')) return;

        if (event.key === 'Enter') {
            this.search();
            return;
        }

        this.searchTimeout = window.setTimeout(() => this.search(), 1000);
    }

    /**
     * loads the list for the search term
     */
    private search(): void {
        this.modellist.searchTerm = this.searchTerm;
        this.modellist.getListData();
    }

    /**
     * loads more snippets when the list is scrolled to its end
     */
    public onScroll(): void {
        const element = this.listContent()?.nativeElement;
        if (element && element.scrollTop + element.clientHeight + 50 > element.scrollHeight) {
            this.modellist.loadMoreList();
        }
    }

    /**
     * selects the first snippet listed when the selected one is not in the loaded list
     */
    private keepSelectionInList(): void {
        const list = this.modellist.listData.list ?? [];
        if (list.some(item => item.id === this.selectedId())) return;
        this.selectSnippet(list[0]?.id);
    }

    /**
     * selects a snippet and compiles it with the record for the preview
     * @param id
     */
    public selectSnippet(id: string): void {
        this.selectedId.set(id);

        if (!id || this.compiledSnippets.has(id)) {
            this.preview.set(id ? this.compiledSnippets.get(id) : undefined);
            this.isCompiling.set(false);
            return;
        }

        this.preview.set(undefined);
        this.isCompiling.set(true);
        this.compileRequests$.next(id);
    }

    /**
     * compiles a snippet with the record in the format of the editor
     * @param id
     */
    private compileSnippet(id: string): Observable<string> {
        const record = this.recordModel();
        const body = !record ? null : {
            module: record.module,
            beanData: record.utils.spiceModel2backend(record.module, record.data)
        };
        const route = this.format() === 'PLAIN' ? 'liveCompilePlainText' : 'liveCompile';

        return this.backend.postRequest(`module/TextSnippets/${id}/${route}`, null, body).pipe(
            map((result: {html: string}) => this.decodeCompiledText(result.html ?? ''))
        );
    }

    /**
     * turns the hex entities the backend json encodes characters to back into the characters
     * @param text
     */
    private decodeCompiledText(text: string): string {
        let decoded = text;
        for (const match of text.matchAll(/&#x([A-F0-9]{4});/g)) {
            decoded = decoded.replaceAll(match[0], String.fromCharCode(parseInt(match[1], 16)));
        }
        return decodeURI(decoded);
    }

    /**
     * moves the selection with the arrow keys and inserts the selected snippet with enter outside the search field
     * @param event
     */
    public onKeydown(event: KeyboardEvent): void {
        const isInSearch = (event.target as HTMLElement)?.tagName === 'INPUT';

        if (event.key === 'Enter' && !isInSearch) {
            event.preventDefault();
            this.insert();
            return;
        }

        if (event.key !== 'ArrowDown' && event.key !== 'ArrowUp') return;

        event.preventDefault();
        const list = this.modellist.listData.list ?? [];
        if (!list.length) return;

        const index = list.findIndex(item => item.id === this.selectedId());
        const nextIndex = event.key === 'ArrowDown' ? Math.min(index + 1, list.length - 1) : Math.max(index - 1, 0);
        this.selectSnippet(list[nextIndex].id);
    }

    /**
     * inserts the selected snippet and closes the modal
     */
    public insert(): void {
        if (!this.canInsert()) return;

        this.response.emit(this.preview());
        this.close();
    }

    /**
     * opens the edit dialog for a new snippet, preset with the record's module and the user's language, and selects it once saved and the list is reloaded
     */
    public createSnippet(): void {
        this.snippetModel.initialize();
        this.snippetModel.addModel('', null, {for_bean: this.recordModel()?.module ?? '', language: this.language.currentlanguage}, true, this.buildCreateModalConfig()).subscribe({
            next: (record: {id: string}) => {
                if (!record?.id) return;
                // the list service reloads the list itself for the saved record
                this.compiledSnippets.delete(record.id);
                this.selectSnippet(record.id);
            }
        });
    }

    /**
     * the config of the edit dialog for a new snippet: the one of the module, with the componentset configured for creating from the picker if there is one
     */
    private buildCreateModalConfig(): ObjectEditModalConfigI {
        const editModalConfig: ObjectEditModalConfigI = this.metadata.getComponentConfig('ObjectEditModal', 'TextSnippets') ?? {};
        const createComponentset: string = this.metadata.getComponentConfig('ObjectTextSnippetPickerModal', 'TextSnippets')?.createComponentset;

        return createComponentset ? {...editModalConfig, componentset: createComponentset} : editModalConfig;
    }

    /**
     * closes the modal without inserting a snippet
     */
    public close(): void {
        this.self.destroy();
    }
}
