/**
 * @module ModuleSpicePageBuilder
 */
import {ChangeDetectorRef, Component, ComponentRef, ElementRef, OnDestroy, ViewChild, ChangeDetectionStrategy} from '@angular/core';
import {DomSanitizer, SafeResourceUrl} from '@angular/platform-browser';
import {Subject} from "rxjs";
import {backend} from "../../../services/backend.service";
import {configurationService} from "../../../services/configuration.service";
import {helper} from "../../../services/helper.service";
import {language} from "../../../services/language.service";
import {toast} from "../../../services/toast.service";
import {EmailImportHtmlI} from "../interfaces/spicepagebuilder.interfaces";

/**
 * lets the user drop the email that shall be turned into a page builder template and shows what was
 * read from it before an AI call is spent on it
 *
 * a plain .html file is read in the browser, while an .eml / .msg goes to the backend, which parses
 * the mail and hands back the html body it carried - either way the preview shows the html that the
 * create action submits for conversion
 */
@Component({
    selector: 'spice-page-builder-email-import-modal',
    templateUrl: '../templates/spicepagebuilderemailimportmodal.html',
    changeDetection: ChangeDetectionStrategy.Eager,
    standalone: false
})
export class SpicePageBuilderEmailImportModal implements OnDestroy {
    /**
     * emits the html to convert when the user creates, and completes without a value when the user
     * cancels - creating without a loaded file emits an empty object, since that is the signal to
     * open an empty page builder instead
     */
    public answer = new Subject<EmailImportHtmlI>();
    /**
     * reference of this component to be destroyed
     */
    public self: ComponentRef<SpicePageBuilderEmailImportModal>;
    /**
     * the reference to the file input field
     */
    @ViewChild('fileselector', {static: false}) public fileSelector: ElementRef;
    /**
     * the html read from the dropped file, undefined until a file was loaded
     */
    public html: string;
    /**
     * the html of the preview iframe
     */
    public previewUrl: SafeResourceUrl;
    /**
     * subject of the dropped mail, used to name the generated template
     */
    public subject: string;
    /**
     * name of the dropped file
     */
    public fileName: string;
    /**
     * true while a dropped email is being read by the backend
     */
    public isLoading: boolean = false;
    /**
     * the file formats that can be dropped, by the way they are read
     */
    public readonly htmlExtensions: string[] = ['html', 'htm'];
    public readonly emailExtensions: string[] = ['eml', 'msg'];

    constructor(private backend: backend,
                private configurationService: configurationService,
                private helper: helper,
                public language: language,
                private sanitizer: DomSanitizer,
                private toast: toast,
                private cdRef: ChangeDetectorRef) {
    }

    public ngOnDestroy() {
        this.answer.complete();
    }

    /**
     * the accept attribute for the file input field
     */
    get fileSelectorAccept(): string {
        return [...this.htmlExtensions, ...this.emailExtensions].map(extension => `.${extension}`).join(',');
    }

    /**
     * handle the dropped files, only the first one is read
     * @param files
     */
    public onDrop(files: FileList) {
        if (files?.length > 0) this.handleFile(files[0]);
    }

    /**
     * trigger the file selection dialog of the operating system / web browser
     */
    public triggerFileSelectionDialog() {
        if (this.isLoading) return;
        this.fileSelector.nativeElement.dispatchEvent(new MouseEvent('click', {bubbles: true}));
    }

    /**
     * the handler when a file has been selected from the file selection dialog
     */
    public fileSelectionChange(): boolean {

        if (this.fileSelector.nativeElement.files.length === 1) {
            this.handleFile(this.fileSelector.nativeElement.files[0]);
        }

        this.fileSelector.nativeElement.value = null;

        return false;
    }

    /**
     * read the dropped file, in the browser when it is plain html and on the backend when it is a
     * mail that has to be parsed first
     * @param file
     */
    private async handleFile(file: File) {

        if (this.isLoading || !this.validateFile(file)) return;

        const extension = this.getExtension(file);

        // claim the modal before the first async step, so a repeated drop cannot load two files
        this.isLoading = true;
        this.cdRef.detectChanges();

        if (this.htmlExtensions.includes(extension)) {
            this.loadHtmlFile(file);
        } else {
            this.loadEmailFile(file);
        }
    }

    /**
     * check the file format and size before reading it
     * @param file
     */
    private validateFile(file: File): boolean {

        if (!this.getExtension(file)) {
            this.toast.sendToast('ERR_UNSUPPORTED_EMAIL_FILE', 'error');
            return false;
        }

        const maxSize = this.configurationService.getSystemParamater('upload_maxsize');

        if (maxSize && file.size > maxSize) {
            this.toast.sendToast(
                this.language.getLabelFormatted('LBL_EXCEEDS_MAX_UPLOADFILESIZE', [file.name, this.helper.humanFileSize(maxSize)]),
                'error'
            );
            return false;
        }

        return true;
    }

    /**
     * the extension of the file when it is one we can read, undefined otherwise
     * @param file
     */
    private getExtension(file: File): string {

        const extension = file.name.split('.').pop().toLowerCase();

        return [...this.htmlExtensions, ...this.emailExtensions].includes(extension) ? extension : undefined;
    }

    /**
     * a plain html file needs no backend round trip - it is the html to convert as it stands
     * @param file
     */
    private loadHtmlFile(file: File) {

        const reader = new FileReader();

        reader.onload = () => {
            this.setPreview(reader.result.toString(), '', file.name);
        };

        reader.onerror = () => {
            this.isLoading = false;
            this.toast.sendToast('ERR_FAILED_TO_EXECUTE', 'error');
            this.cdRef.detectChanges();
        };

        reader.readAsText(file);
    }

    /**
     * an .eml / .msg has to be parsed by the backend, which hands back the html body it carried
     * @param file
     */
    private async loadEmailFile(file: File) {

        const body = {
            file: await this.readFileAsBase64(file),
            filename: file.name,
            filemimetype: file.type
        };

        this.backend.postRequest('common/PageBuilder/parseEmail', null, body).subscribe({
            next: res => {
                this.setPreview(res?.html, res?.subject, file.name);
            },
            error: () => {
                this.isLoading = false;
                this.cdRef.detectChanges();
            }
        });
    }

    /**
     * show the html that was read in the preview
     * @param html
     * @param subject
     * @param fileName
     */
    private setPreview(html: string, subject: string, fileName: string) {

        this.isLoading = false;

        if (!html?.trim()) {
            this.toast.sendToast('ERR_NO_HTML_IN_FILE', 'error');
            this.cdRef.detectChanges();
            return;
        }

        this.html = html;
        this.subject = subject;
        this.fileName = fileName;
        this.previewUrl = this.sanitizer.bypassSecurityTrustResourceUrl('data:text/html;charset=UTF-8,' + encodeURIComponent(html));

        this.cdRef.detectChanges();
    }

    /**
     * drop the loaded file so another one can be dropped
     */
    public clear() {
        this.html = undefined;
        this.subject = undefined;
        this.fileName = undefined;
        this.previewUrl = undefined;
        this.cdRef.detectChanges();
    }

    /**
     * hand the loaded html over for conversion - without a loaded file this still answers, since
     * creating an empty template is a valid outcome of the dialog
     */
    public create() {
        this.answer.next(!this.html ? {} : {html: this.html, subject: this.subject});
        this.answer.complete();
        this.self.destroy();
    }

    /**
     * close without answering
     */
    public cancel() {
        this.answer.complete();
        this.self.destroy();
    }

    /**
     * read the file and return its base64 encoded content without the data url prefix
     * @param file
     */
    private readFileAsBase64(file: File): Promise<string> {
        return new Promise((resolve, reject) => {
            const reader = new FileReader();
            reader.onload = () => {
                const result = reader.result.toString();
                resolve(result.substring(result.indexOf('base64,') + 7));
            };
            reader.onerror = reject;
            reader.readAsDataURL(file);
        });
    }
}
