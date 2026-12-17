import {Component, ComponentRef, computed, DestroyRef, inject, input, OnInit, signal} from '@angular/core';
import {takeUntilDestroyed} from '@angular/core/rxjs-interop';
import {DomSanitizer, SafeResourceUrl} from '@angular/platform-browser';
import {backend} from '../../services/backend.service';
import {language} from '../../services/language.service';
import {helper} from '../../services/helper.service';
import {InputRadioOptionI} from '../../systemcomponents/interfaces/systemcomponents.interfaces';
import {ObjectPdfDiffChangeI, ObjectPdfDiffChangeItemI, ObjectPdfDiffI, ObjectPdfDiffModeT} from '../interfaces/objectcomponents.interfaces';

/**
 * dialog showing the comparison of the pdf of one record with the pdf of another record of the same module, as whole document or only the changed sections, with a list of the changes
 */
@Component({
    selector: 'object-pdf-compare-modal',
    templateUrl: '../templates/objectpdfcomparemodal.html',
    standalone: false
})
export class ObjectPdfCompareModal implements OnInit {
    /**
     * the module of both records
     */
    public module = input.required<string>();
    /**
     * the id of the record holding the current pdf
     */
    public recordId = input.required<string>();
    /**
     * the id of the record holding the pdf the current one is compared with
     */
    public compareRecordId = input.required<string>();
    /**
     * the prefix of the file fields holding the pdf on both records, e.g. file for file_md5
     */
    public fieldPrefix = input.required<string>();
    /**
     * the caption of the pdf compared with
     */
    public originalLabel = input.required<string>();
    /**
     * the caption of the current pdf
     */
    public changedLabel = input.required<string>();
    /**
     * the layout of the comparison
     */
    public mode = signal<ObjectPdfDiffModeT>('full');
    /**
     * the choices of the layout
     */
    public readonly modeOptions: InputRadioOptionI[] = [
        {value: 'full', label: 'LBL_FULL_DOCUMENT'},
        {value: 'changes', label: 'LBL_ONLY_CHANGES'}
    ];
    /**
     * the comparison of both pdfs, undefined until it is compared
     */
    public diff = signal<ObjectPdfDiffI>(undefined);
    /**
     * the url the pdf view shows, with the page to jump to
     */
    public pdfUrl = signal<SafeResourceUrl>(undefined);
    /**
     * the url of the pdf view as list of at most one, so a new url creates a new viewer
     */
    public pdfUrls = computed<SafeResourceUrl[]>(() => this.pdfUrl() ? [this.pdfUrl()] : []);
    /**
     * whether the comparison is running
     */
    public isLoading = signal<boolean>(true);
    /**
     * whether the comparison failed
     */
    public hasFailed = signal<boolean>(false);
    /**
     * the label telling whether the pdfs differ
     */
    public resultLabel = computed<string>(() => this.diff()?.pages_differ > 0 ? 'LBL_PDF_PAGES_DIFFER' : 'LBL_PDF_NO_DIFFERENCES');
    /**
     * the changes prepared for the list
     */
    public changeItems = computed<ObjectPdfDiffChangeItemI[]>(() => (this.diff()?.changes ?? []).map(change => this.toChangeItem(change)));
    /**
     * whether the user keeps the list of changes open
     */
    public isChangeListOpen = signal<boolean>(true);
    /**
     * whether the list of changes is shown: open and not empty
     */
    public isChangeListShown = computed<boolean>(() => this.isChangeListOpen() && this.changeItems().length > 0);
    /**
     * the reference the modal service sets on the modal
     */
    public self: ComponentRef<this>;
    /**
     * the backend service
     */
    private backend = inject(backend);
    /**
     * the language service for the status, language and pdf texts
     */
    private language = inject(language);
    /**
     * the helper to build and download the pdf
     */
    private helper = inject(helper);
    /**
     * the sanitizer trusting the blob url of the pdf
     */
    private sanitizer = inject(DomSanitizer);
    /**
     * destroy reference for the requests and the blob url
     */
    private destroyRef = inject(DestroyRef);
    /**
     * the blob url of the comparison pdf, revoked when replaced or on destroy
     */
    private blobUrl: string;

    /**
     * compare at once and release the pdf on destroy
     */
    public ngOnInit(): void {
        this.destroyRef.onDestroy(() => this.revokeBlobUrl());
        this.compare();
    }

    /**
     * compare both pdfs in the chosen layout
     */
    public compare(): void {
        this.isLoading.set(true);
        this.hasFailed.set(false);
        this.backend.getRequest(`common/pdfdiff/module/${this.module()}/${this.recordId()}/byfield/${this.fieldPrefix()}/compare/${this.compareRecordId()}`, this.compareParams()).pipe(
            takeUntilDestroyed(this.destroyRef)
        ).subscribe({
            next: (diff: ObjectPdfDiffI) => {
                this.diff.set(diff);
                this.showPdf(diff.file);
                this.isLoading.set(false);
            },
            error: () => {
                this.hasFailed.set(true);
                this.isLoading.set(false);
            }
        });
    }

    /**
     * switch the layout and compare again when a comparison is shown
     * @param mode
     */
    public changeMode(mode: ObjectPdfDiffModeT): void {
        this.mode.set(mode);
        this.compare();
    }

    /**
     * show or hide the list of changes
     */
    public toggleChangeList(): void {
        this.isChangeListOpen.update(isOpen => !isOpen);
    }

    /**
     * show the given page of the comparison pdf
     * @param page 1 based
     */
    public goToPage(page: number): void {
        this.pdfUrl.set(this.sanitizer.bypassSecurityTrustResourceUrl(`${this.blobUrl}#page=${page}`));
    }

    /**
     * download the comparison pdf
     */
    public download(): void {
        this.helper.downloadFileInBrowser(this.diff().file, this.diff().file_mime_type, this.diff().file_name);
    }

    /**
     * close the modal
     */
    public close(): void {
        this.self.destroy();
    }

    /**
     * the query parameters of the comparison: layout, column captions and the texts of the pdf in the user's language
     */
    private compareParams(): Record<string, string> {
        const texts = {
            page: this.language.getLabel('LBL_PAGE'),
            removed: this.capitalize(this.language.getLabel('LBL_REMOVED')),
            added: this.capitalize(this.language.getLabel('LBL_ADDED')),
            replaced: this.language.getLabel('LBL_CHANGED')
        };
        return {
            mode: this.mode(),
            originalLabel: this.originalLabel(),
            changedLabel: this.changedLabel(),
            texts: JSON.stringify(texts)
        };
    }

    /**
     * the text with an upper case first letter
     * @param text
     */
    private capitalize(text: string): string {
        return text ? text.charAt(0).toUpperCase() + text.slice(1) : text;
    }

    /**
     * show the base64 encoded pdf from its first page
     * @param file
     */
    private showPdf(file: string): void {
        this.revokeBlobUrl();
        if (!file) return this.pdfUrl.set(undefined);
        this.blobUrl = URL.createObjectURL(this.helper.b64toBlob(file, 'application/pdf'));
        this.goToPage(1);
    }

    /**
     * release the blob url of the shown pdf
     */
    private revokeBlobUrl(): void {
        if (this.blobUrl) URL.revokeObjectURL(this.blobUrl);
        this.blobUrl = undefined;
    }

    /**
     * the change prepared for the list
     * @param change
     */
    private toChangeItem(change: ObjectPdfDiffChangeI): ObjectPdfDiffChangeItemI {
        const typeLabels = {removed: 'LBL_REMOVED', added: 'LBL_ADDED', replaced: 'LBL_CHANGED'};
        return {
            outputPage: change.outputPage,
            pages: `${change.originalPage ?? '–'} → ${change.changedPage ?? '–'}`,
            typeLabel: this.capitalize(this.language.getLabel(typeLabels[change.type])),
            removedText: change.originalText,
            addedText: change.changedText
        };
    }
}
