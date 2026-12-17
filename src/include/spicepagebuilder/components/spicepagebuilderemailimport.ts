/**
 * @module ModuleSpicePageBuilder
 */
import {
    ChangeDetectionStrategy,
    ChangeDetectorRef,
    Component,
    EventEmitter,
    inject,
    Injector,
    Input,
    Optional,
    Output
} from '@angular/core';
import {Observable, of} from "rxjs";
import {switchMap} from "rxjs/operators";
import {outputToObservable} from "@angular/core/rxjs-interop";
import {metadata} from "../../../services/metadata.service";
import {backend} from "../../../services/backend.service";
import {configurationService} from "../../../services/configuration.service";
import {modal} from "../../../services/modal.service";
import {toast} from "../../../services/toast.service";
import {SpicePageBuilderService} from "../services/spicepagebuilder.service";
import {SpicePageBuilderHtmlService} from "../services/spicepagebuilderhtml.service";
import {SpicePageBuilderEmailImportModal} from "./spicepagebuilderemailimportmodal";
import {EmailImportHtmlI, EmailImportResultI, TagElementI} from "../interfaces/spicepagebuilder.interfaces";

/**
 * a button that opens the email import dialog, where the user drops the email that shall be turned
 * into a page builder template
 *
 * what happens on create depends on what the dialog was given: with an email loaded its html goes to
 * the generative AI agent and the generated structure is published, without one the component only
 * emits open$ so the host can open an empty page builder
 *
 * the dialog is only offered when the generative_ai extension reports itself active in the sysinfo
 * capabilities - with it switched off the button falls back to emitting open$ right away
 *
 * the generated structure is loaded straight into the builder when the component sits inside one,
 * and emitted through import$ for hosts that have to store it themselves
 */
@Component({
    selector: 'spice-page-builder-email-import',
    templateUrl: '../templates/spicepagebuilderemailimport.html',
    changeDetection: ChangeDetectionStrategy.OnPush,
    standalone: false
})
export class SpicePageBuilderEmailImport {
    /**
     * the label of the button
     */
    @Input() public label: string = 'LBL_AI_EMAIL_IMPORT';
    /**
     * emitted when the dialog was confirmed without an email, so the host can open an empty page builder
     */
    @Output() public open$ = new EventEmitter<void>();
    /**
     * emitted with the generated structure and its compiled html whenever an email was converted
     */
    @Output() public import$ = new EventEmitter<EmailImportResultI & {page: TagElementI, html: string}>();
    /**
     * true while the email is being analysed
     */
    public isLoading: boolean = false;
    /**
     * name, subject and remarks the agent returned for the last imported email
     */
    public importResult: EmailImportResultI;

    /**
     * tells whether the agent task modal is available
     */
    private metadata = inject(metadata);

    constructor(@Optional() public spicePageBuilderService: SpicePageBuilderService,
                private htmlService: SpicePageBuilderHtmlService,
                private backend: backend,
                private configurationService: configurationService,
                private injector: Injector,
                private modal: modal,
                private toast: toast,
                private cdRef: ChangeDetectorRef) {
    }

    /**
     * true when the generative AI extension is switched on in the backend, since the import dialog
     * only leads to an AI call that would fail without it
     */
    get isGenerativeAIActive(): boolean {
        return !!this.configurationService.getCapabilityConfig('generative_ai')?.isActive;
    }

    /**
     * open the import dialog and act on what it answers, unless the generative AI is switched off -
     * then the button keeps the plain behaviour of opening an empty page builder
     */
    public openImportModal() {

        if (this.isLoading) return;

        // without the generative AI there is nothing to import, so stay on the old direct flow
        if (!this.isGenerativeAIActive) {
            this.open$.emit();
            return;
        }

        this.modal.openStaticModal(SpicePageBuilderEmailImportModal, true, this.injector).subscribe(modalRef => {
            modalRef.instance.answer.subscribe(res => {

                // no html loaded: the dialog was only used to open an empty page builder
                if (!res?.html) {
                    this.open$.emit();
                    return;
                }

                this.handleImport(res);
            });
        });
    }

    /**
     * ask where the generated content shall go and start the conversion
     * @param source
     */
    private handleImport(source: EmailImportHtmlI) {

        if (this.isLoading) return;

        this.isLoading = true;
        this.cdRef.detectChanges();

        this.determineTarget().subscribe(target => {

            if (!target) {
                this.isLoading = false;
                this.cdRef.detectChanges();
                return;
            }

            this.generateFromHtml(source, target);
        });
    }

    /**
     * ask the user whether the generated content shall replace or extend the current page, as long
     * as there is a builder open with content that could be lost
     */
    private determineTarget(): Observable<'replace' | 'append' | undefined> {

        const body = this.spicePageBuilderService?.page?.children?.find(child => child.tagName == 'body');

        if (!body?.children?.length) return of('replace');

        return this.modal.prompt(
            'input',
            'MSG_PAGE_BUILDER_EMAIL_IMPORT_TARGET',
            'LBL_AI_EMAIL_IMPORT',
            'shade',
            null,
            [
                {value: 'replace', display: 'LBL_REPLACE_CONTENT'},
                {value: 'append', display: 'LBL_APPEND_CONTENT'},
                {value: '', display: 'LBL_CANCEL'}
            ],
            'button'
        );
    }

    /**
     * lets the agent turn the email html into a page builder template in the agent task modal, where it shows its progress and may ask the user, then has the backend build the template from its answer; falls back to a single request when no agent prompt is configured (componentconfig promptName) or the modal is not available
     * @param source
     * @param target
     */
    private generateFromHtml(source: EmailImportHtmlI, target: 'replace' | 'append') {
        const promptName: string | undefined = this.metadata.getComponentConfig('SpicePageBuilderEmailImport')?.promptName;
        if (!promptName || !this.metadata.checkComponent('GenerativeAIAssistantTaskModal')) {
            this.generateFromHtmlRequest(source, target);
            return;
        }

        this.modal.openModal('GenerativeAIAssistantTaskModal', true, this.injector).pipe(
            switchMap(modalRef => {
                modalRef.instance.run({
                    promptName,
                    titleLabel: this.label,
                    message: source.subject ? `SUBJECT: ${source.subject}` : '',
                    files: [{filename: 'email.html', mimetype: 'text/html', content: this.encodeBase64(source.html ?? '')}]
                });

                return outputToObservable<{message?: string}>(modalRef.instance.response);
            }),
            // the agent answers with the generated structure, the backend turns it into the template as it does for a single request
            switchMap(answer => this.backend.postRequest('common/PageBuilder/generateFromHTML', null, {...source, generated: answer.message}))
        ).subscribe({
            next: res => {
                this.isLoading = false;
                this.applyGeneratedPage(res, target);
            },
            error: () => {
                this.isLoading = false;
                this.cdRef.detectChanges();
            }
        });
    }

    /**
     * sends the email html to the backend in a single request behind an await modal and publishes the generated structure
     * @param source
     * @param target
     */
    private generateFromHtmlRequest(source: EmailImportHtmlI, target: 'replace' | 'append') {

        const loading = this.modal.await('LBL_ANALYSING_HTML');

        this.backend.postRequest('common/PageBuilder/generateFromHTML', null, source).subscribe({
            next: res => {

                loading.next(true);
                loading.complete();
                this.isLoading = false;
                this.applyGeneratedPage(res, target);
            },
            error: () => {
                loading.next(false);
                loading.complete();
                this.isLoading = false;
                this.cdRef.detectChanges();
            }
        });
    }

    /**
     * publishes a generated template and keeps its name, subject and notes, an empty result is reported as an error
     * @param res
     * @param target
     */
    private applyGeneratedPage(res: EmailImportResultI & {page: TagElementI}, target: 'replace' | 'append'): void {
        if (!res?.page) {
            this.toast.sendToast('ERR_FAILED_TO_EXECUTE', 'error');
            this.cdRef.detectChanges();
            return;
        }

        this.publishGeneratedPage(res, target);
        this.importResult = {name: res.name, subject: res.subject, notes: res.notes};

        this.toast.sendToast('LBL_TEMPLATE_GENERATED', 'success');
        this.cdRef.detectChanges();
    }

    /**
     * encodes a text as utf-8 into base64, the encoding of uploaded files
     * @param text
     */
    private encodeBase64(text: string): string {
        const bytes = new TextEncoder().encode(text);
        let binary = '';
        for (let index = 0; index < bytes.length; index += 0x8000) {
            binary += String.fromCharCode(...bytes.subarray(index, index + 0x8000));
        }

        return btoa(binary);
    }

    /**
     * loads the generated structure into the open page builder when there is one, and emits it
     * together with its compiled html for hosts that have to store it themselves
     * @param res
     * @param target
     */
    private async publishGeneratedPage(res: EmailImportResultI & {page: TagElementI}, target: 'replace' | 'append'): Promise<void> {

        this.registerStylesheet(res.stylesheet);

        if (this.spicePageBuilderService) {
            if (target == 'append') {
                this.spicePageBuilderService.appendPageSections(res.page, res.stylesheet?.id);
            } else {
                this.spicePageBuilderService.replacePage(res.page, res.stylesheet?.id);
            }
        }

        const html = await this.htmlService.generateHtml(res.page);

        if (!html.html) {
            console.error('mjml', html.errors);
        }

        this.import$.emit({...res, html: html.html});
    }

    /**
     * adds a stylesheet the backend created during this import to the loaded html styles, so it can
     * be applied straight away - html styles are fetched once by a load task at login, which leaves
     * a stylesheet created mid-session unknown to the metadata service until the next reload
     * @param stylesheet
     */
    private registerStylesheet(stylesheet: EmailImportResultI['stylesheet']) {

        if (!stylesheet?.id) return;

        const htmlStyles = this.configurationService.getData('htmlstyles') || {};

        htmlStyles.stylesheets = htmlStyles.stylesheets ?? {};
        htmlStyles.stylesheets[stylesheet.id] = {...stylesheet, formats: []};

        this.configurationService.setData('htmlstyles', htmlStyles);
    }
}
