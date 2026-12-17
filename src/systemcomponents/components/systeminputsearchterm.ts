/**
 * @module WorkbenchModule
 */
import {Component, computed, ElementRef, EventEmitter, forwardRef, inject, Input, input, model, Output, viewChild, ChangeDetectionStrategy} from '@angular/core';
import {configurationService} from '../../services/configuration.service';
import {ControlValueAccessor, NG_VALUE_ACCESSOR} from "@angular/forms";
import {fromEvent} from "rxjs";
import {take} from "rxjs/operators";
import {fts} from "../../services/fts.service";
import {language} from "../../services/language.service";
import {metadata} from "../../services/metadata.service";
import {modal} from "../../services/modal.service";
import {SystemSearchTermAttachmentsModal} from "./systemsearchtermattachmentsmodal";

@Component({
    selector: 'system-input-search-term',
    templateUrl: '../templates/systeminputsearchterm.html',
    providers: [
        {
            provide: NG_VALUE_ACCESSOR,
            useExisting: forwardRef(() => SystemInputSearchTerm),
            multi: true
        }
    ],
    changeDetection: ChangeDetectionStrategy.Eager,
    standalone: false
})
export class SystemInputSearchTerm implements ControlValueAccessor {
    /**
     * holds the search timeout id
     */
    public searchTimeoutId: number;
    /**
     * indicates if the entered search terms would provoke any error
     * dues to the min ngram restrictions and thus would certainly not find any results
     */
    public searchTermErrors: { label: string, nestedValues: string[] }[];
    /**
     * show error boolean
     */
    public showError: boolean = false;

    /**
     * the module the search is running in, needed to offer the attachment search
     */
    public module = input<string>();

    /**
     * whether the attachment search is offered at all, on top of the module having to index its attachments
     */
    public showAttachmentsSearch = input<boolean>(true);

    /**
     * disables the input, for a list that has nothing to search in
     */
    public disabled = input<boolean>(false);

    /**
     * the searchterm the attachments of the records are searched by, empty while they are not searched
     */
    public searchTermAttachments = model<string>('');

    @Input() public placeholder: string = "LBL_SEARCH";

    @Input() public timeoutSeconds: number = 1000;

    /**
     * emit when search term button clicked
     */
    @Output() public onSearchTermClear = new EventEmitter<void>();
    /**
     * emit when the input focused or blurred
     */
    @Output() public onFocusChange = new EventEmitter<boolean>();
    /**
     * emit when key enter pressed
     */
    @Output() public onEnterPress = new EventEmitter<void>();
    /**
     * emit ngModel value
     */
    public onChange: (value: string) => void;
    public onTouched: () => void;

    /**
     * true if the module in scope indexes its attachments, the attachment search is only offered then
     */
    public canSearchAttachments = computed(() => this.showAttachmentsSearch() && !!this.metadata.getModuleDefs(this.module())?.ftsattachments);

    private metadata: metadata = inject(metadata);
    private modal: modal = inject(modal);

    /**
     * the search input, focused again after a click on one of the buttons next to it
     */
    private input = viewChild<ElementRef>('input');

    constructor(public fts: fts,
                public configuration: configurationService,
                public language: language,) {
    }

    /**
     * focuses the search input
     */
    public focus(): void {
        this.input()?.nativeElement.focus();
    }

    /**
     * opens the dialog to enter and edit the searchterm the attachments are searched by, and takes the entered one
     * over unless the dialog is cancelled
     */
    public editSearchTermAttachments() {
        this.modal.openStaticModal(SystemSearchTermAttachmentsModal).subscribe(modalRef => {
            modalRef.setInput('searchTerm', this.searchTermAttachments());

            modalRef.instance.response.subscribe(searchTerm => {
                this.searchTermAttachments.set(searchTerm);
                this.focus();
            });
        });
    }

    public _searchTerm: string;

    get searchTerm() {
        return this._searchTerm;
    }

    /**
     * set and emit the search term
     * @param value
     */
    set searchTerm(value) {
        this._searchTerm = value;
        window.clearTimeout(this.searchTimeoutId);

        const errors = !value ? undefined : this.fts.checkForSearchTermErrors(value);

        if (!errors) {
            this.searchTermErrors = undefined;
            this.showError = false;
            this.searchTimeoutId = window.setTimeout(() => this.onChange(value), this.timeoutSeconds);
        } else {
            this.searchTermErrors = errors;
        }

    }

    /**
     * Set the function to be called
     * when the control receives a change event.
     *
     * @param fn a function
     */
    public registerOnChange(fn: any): void {
        this.onChange = fn;
    }

    /**
     * Set the function to be called
     * when the control receives a touch event.
     *
     * @param fn a function
     */
    public registerOnTouched(fn: any): void {
        this.onTouched = fn;
    }

    /**
     * Write a new value to the element.
     *
     * @param value value to be executed when there is a change in contenteditable
     */
    public writeValue(value: any): void {
        this._searchTerm = value;
    }

    /**
     * clear the search term
     */
    public clearSearchTerm() {
        // cancel any ongoing search
        if (this.searchTimeoutId) window.clearTimeout(this.searchTimeoutId);

        // clear the search term
        this.searchTerm = '';
        this.onSearchTermClear.emit();
    }

    /**
     * toggle show error
     * @param container
     */
    public toggleShowError(container: HTMLElement) {

        this.showError = !this.showError;

        if (!this.showError) return;

        this.handleDocumentClick(container);
    }

    /**
     * handle document click to close the error dialog
     * @param container
     */
    public handleDocumentClick(container: HTMLElement) {

        fromEvent(window, 'mousedown').pipe(take(1)).subscribe(e => {
            if (container.contains(e.target as HTMLElement)) {
                this.handleDocumentClick(container);
            } else {
                this.showError = false;
            }
        });
    }
}
