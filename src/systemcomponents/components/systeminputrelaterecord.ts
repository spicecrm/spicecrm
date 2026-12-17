/**
 * @module SystemComponents
 */
import {Component, ComponentRef, computed, DestroyRef, inject, input, signal, WritableSignal} from '@angular/core';
import {takeUntilDestroyed} from "@angular/core/rxjs-interop";
import {Observable, Subject} from "rxjs";
import {debounceTime, map, switchMap} from "rxjs/operators";
import {ngModelProvider, SystemInputGeneric} from "./systeminputgeneric";
import {modellist} from "../../services/modellist.service";
import {language} from "../../services/language.service";
import {modal} from "../../services/modal.service";
import {SystemInputRelateModuleOptionI, SystemJsonRelateValueI} from "../interfaces/systemcomponents.interfaces";
import {ObjectModalModuleLookup} from "../../objectcomponents/components/objectmodalmodulelookup";

/**
 * ngModel two way binding component - picks a record of a module by searching as the relate field does and holds it as module, id and summary text
 */
@Component({
    selector: 'system-input-relate-record',
    templateUrl: '../templates/systeminputrelaterecord.html',
    providers: [ngModelProvider(SystemInputRelateRecord), modellist],
    standalone: false
})
export class SystemInputRelateRecord extends SystemInputGeneric<SystemJsonRelateValueI | null> {

    /**
     * the modules a record can be picked from, in the order they are offered
     */
    public modules = input<string[]>([]);

    /**
     * the module offered first, the first module when none is set
     */
    public defaultModule = input<string>();

    /**
     * the module the user switched to, undefined while the default is used
     */
    public pickedModule: WritableSignal<string | undefined> = signal<string | undefined>(undefined);

    /**
     * whether the list of the module switcher is open
     */
    public isModuleListOpen: WritableSignal<boolean> = signal<boolean>(false);

    /**
     * the module records are searched in
     */
    public readonly module = computed<string>(() => {
        const modules = this.modules() ?? [];
        const picked = this.pickedModule();
        if (picked && modules.includes(picked)) return picked;

        return modules.includes(this.defaultModule()) ? this.defaultModule() : modules[0];
    });

    /**
     * the translated name of the module records are searched in, for the module switcher
     */
    public readonly moduleDisplay = computed<string>(() => this.module() ? this.language.getModuleName(this.module()) : '');

    /**
     * the modules for the module switcher with their translated names, empty when there is only one module
     */
    public readonly moduleOptions = computed<SystemInputRelateModuleOptionI[]>(() =>
        (this.modules() ?? []).length > 1 ? this.modules().map(module => ({module, display: this.language.getModuleName(module)})) : []
    );

    /**
     * the term typed into the search input
     */
    public searchTerm: WritableSignal<string> = signal<string>('');

    /**
     * the records found for the search term
     */
    public results: WritableSignal<SystemJsonRelateValueI[]> = signal<SystemJsonRelateValueI[]>([]);

    /**
     * whether the search input has the focus
     */
    public isFocused: WritableSignal<boolean> = signal<boolean>(false);

    /**
     * whether the list of found records is shown
     */
    public readonly isOpen = computed<boolean>(() => this.isFocused() && this.searchTerm().length > 0);

    /**
     * the placeholder of the search input naming the module
     */
    public readonly placeholder = computed<string>(() => this.module() ? this.language.getModuleCombinedLabel('LBL_SEARCH', this.module()) : '');

    /**
     * searches the records of the module
     */
    private modellist = inject(modellist);

    /**
     * the placeholder text
     */
    private language = inject(language);

    /**
     * opens the lookup modal
     */
    private modal = inject(modal);

    /**
     * ends the search and lookup subscriptions with the component
     */
    private destroyRef = inject(DestroyRef);

    /**
     * the terms typed into the search input, debounced before they are searched
     */
    private searchTerms = new Subject<string>();

    /**
     * the module the record list is initialized for
     */
    private initializedModule: string;

    constructor() {
        super();
        this.searchTerms.pipe(
            debounceTime(300),
            switchMap(term => this.loadRecords(term)),
            takeUntilDestroyed(this.destroyRef)
        ).subscribe(records => this.results.set(records));
    }

    /**
     * opens or closes the list of the module switcher
     */
    public toggleModuleList(): void {
        if (!this.disabled()) this.isModuleListOpen.update(isOpen => !isOpen);
    }

    /**
     * switches the module records are searched in, closing the module list and dropping the found records of the previous module
     * @param module
     */
    public switchModule(module: string): void {
        this.isModuleListOpen.set(false);
        this.pickedModule.set(module);
        this.results.set([]);
        if (this.searchTerm()) this.searchTerms.next(this.searchTerm());
    }

    /**
     * takes over the typed term and searches the module for it
     * @param term
     */
    public search(term: string): void {
        this.searchTerm.set(term ?? '');
        if (term) this.searchTerms.next(term);
    }

    /**
     * takes a found record over as the value
     * @param record
     */
    public selectRecord(record: SystemJsonRelateValueI): void {
        this.searchTerm.set('');
        this.results.set([]);
        this.setValue(record);
    }

    /**
     * removes the picked record
     */
    public clear(): void {
        this.setValue(null);
    }

    /**
     * opens the lookup modal of the module and takes the record picked there over as the value
     */
    public searchWithModal(): void {
        this.modal.openModal('ObjectModalModuleLookup').pipe(
            switchMap((lookupModal: ComponentRef<ObjectModalModuleLookup>) => {
                lookupModal.instance.module = this.module();
                lookupModal.instance.multiselect = false;
                return lookupModal.instance.selectedItems as Observable<{id: string, summary_text: string}[]>;
            }),
            takeUntilDestroyed(this.destroyRef)
        ).subscribe(items => {
            if (items.length) this.selectRecord({module: this.module(), id: items[0].id, summary_text: items[0].summary_text});
        });
    }

    /**
     * the first records of the module matching the search term
     * @param term
     */
    private loadRecords(term: string): Observable<SystemJsonRelateValueI[]> {
        if (this.initializedModule != this.module()) {
            this.modellist.initialize(this.module());
            this.modellist.loadlimit = 5;
            this.initializedModule = this.module();
        }

        this.modellist.searchTerm = term;
        return this.modellist.getListData().pipe(
            map(() => this.modellist.listData.list.map(record => ({module: this.module(), id: record.id, summary_text: record.summary_text})))
        );
    }
}
