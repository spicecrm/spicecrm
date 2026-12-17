/**
 * @module ModuleOutputTemplates
 */
import {
  Component, OnDestroy, OnInit, ViewChild, ViewContainerRef,
  ChangeDetectionStrategy, ComponentRef, inject, Injector, signal
} from '@angular/core';
import {HttpErrorResponse} from "@angular/common/http";
import {model} from "../../../services/model.service";
import {backend} from "../../../services/backend.service";
import {Observable, of, Subscription} from "rxjs";
import {filter, map, switchMap} from "rxjs/operators";
import {helper} from "../../../services/helper.service";
import {modal} from "../../../services/modal.service";
import {language} from "../../../services/language.service";
import {toast} from "../../../services/toast.service";
import {animate, state, style, transition, trigger} from "@angular/animations";
import {OutputRevisionsPDFTabContainerEmail} from "./outputrevisionspdftabcontaineremail";
import {configurationService} from "../../../services/configuration.service";
import {metadata} from "../../../services/metadata.service";
import {OutputRevisionListItemI, OutputRevisionSignatureDocumentI, OutputRevisionsSignatureFormI, OutputRevisionsSignatureStatusI} from "../interfaces/outputtemplates.interfaces";
import {userpreferences} from "../../../services/userpreferences.service";
import {ObjectPdfCompareModal} from "../../../objectcomponents/components/objectpdfcomparemodal";


declare var moment: any

/**
 * a component for the tab container to preivew the PDF of a salesdoc
 */
@Component({
    selector: 'outputrevisions-pdf-tab-container',
    templateUrl: '../templates/outputrevisionspdftabcontainer.html',
    animations: [
        trigger('slideInOut', [
            state('open', style({ width: '50%' })),
            state('closed', style({ width: '100%' })),
            transition('open <=> closed', [
                animate('200ms'),
            ])
        ]),
        trigger('slideInOut2', [
            state('open', style({ width: '50%' })),
            state('closed', style({ width: '0%' })),
            transition('open <=> closed', [
                animate('200ms'),
            ])
        ]),
    ],
    changeDetection: ChangeDetectionStrategy.Eager,
    standalone: false
})
export class OutputRevisionsPDFTabContainer implements OnInit, OnDestroy {


    @ViewChild(OutputRevisionsPDFTabContainerEmail, {static: false}) public emailContainer: OutputRevisionsPDFTabContainerEmail;

    /**
     * holds file object
     */
    public file: any = {};

    /**
     * holds translated blob file value
     */
    public blobFile: string = '';

    /**
     * indicator that we are loading
     */
    public loading: boolean = false;

    /**
     * an array with the templates we have
     */
    public outputTemplates: {id:string, name:string}[] = [];

    /**
     * the selected template
     */
    public outputTemplate: string;

    public outputRevision: string = '';
    public outputRevisions: any[] = [];

    private subscriptions: Subscription = new Subscription();

    public showEmail: boolean = false;

    /**
     * true while the panel to send the PDF for signature is open
     */
    public showSignature = signal<boolean>(false);

    /**
     * the signature form of the e-signature extension, once it is rendered in the panel
     */
    public signatureForm = signal<OutputRevisionsSignatureFormI | undefined>(undefined);

    /**
     * true if a signature service is configured and the user may send the record for signature
     */
    public isSignatureAvailable: boolean = false;

    /**
     * true while the record has a signature request out for signature, no new one can be sent then
     */
    public hasPendingSignature = signal<boolean>(false);

    /**
     * true if the user may create emails and at least one mailbox is available to send from
     */
    public isEmailAvailable = signal<boolean>(false);

    /**
     * true if a print spooler is configured that processes the outputs sent to print
     */
    public isPrintAvailable: boolean = false;

    /**
     * true if the pdf diff service is configured, so two pdfs of the same template can be compared
     */
    public isPdfDiffAvailable: boolean = false;

    /**
     * formats the date of an output revision in the caption of the comparison
     */
    private userpreferences = inject(userpreferences);

    /**
     * hands the record context to the comparison dialog
     */
    private injector = inject(Injector);

    /**
     * tells whether a signature service is configured
     */
    private configurationService = inject(configurationService);

    /**
     * checks the access to the signature requests
     */
    private metadata = inject(metadata);

    constructor(
        public model: model,
        public backend: backend,
        public helper: helper,
        public modal: modal,
        public toast: toast,
        public language: language
    ) {

    }

    public ngOnInit() {
        this.isSignatureAvailable = this.checkSignatureAvailable();
        this.isPrintAvailable = !!this.configurationService.getCapabilityConfig('printspooler')?.isActive;
        this.isPdfDiffAvailable = !!this.configurationService.getCapabilityConfig('spicepdfdiff')?.isActive;
        this.loadEmailAvailable();
        this.loadPendingSignature();
        this.getOutputs();

        this.subscriptions.add(
            this.model.saved$.subscribe({
                next: () => {
                    this.getOutputs();
                }
            })
        )
    }

    public ngOnDestroy() {
        this.subscriptions.unsubscribe();
    }

    get outputtemplate(){
        return this.outputTemplate;
    }

    set outputtemplate(outputTemplate){
        this.outputTemplate = outputTemplate;
        this.outputRevision = this.outputrevisions[0].id;
        this.loadOutput();
    }

    get outputrevisions(){
        return this.outputRevisions.filter(or => or.outputtemplate_id == this.outputTemplate);
    }

    /**
     * initializes modelattachments and retrieves file from backend
     * @param routeParams
     */
    public loadOutput() {
        this.loading = true;
        this.backend.getRequest(`common/spiceattachments/module/OutputRevisions/${this.outputRevision}/byfield/file`).subscribe({
            next: (fileData) => {
                this.file = fileData;
                this.blobFile = atob(this.file.file);
                this.loading = false;
            },
            error: (e) => {
                this.loading = false;
            }
        })
    }

    /**
     * returns the description of the current seleted Output
     *
     * @constructor
     */
    get outputDescription() {
        return this.outputRevision ? this.outputRevisions.find(o => o.id == this.outputRevision).description : '';
    }

    /**
     * loads the outputs for the salesdo
     */
    public getOutputs(forceSetOutput = false, outputrevision_id?: string) {
        this.loading = true;
        this.backend.getRequest(`module/${this.model.module}/${this.model.id}/related/outputrevisions?offset=0&limit=99`).subscribe({
            next: (response) => {
                // set loading to false
                this.loading = false;
                // reset the current array
                this.outputRevisions = [];
                // sort the response
                for (let resItem of response) {
                    let item = this.model.utils.backendModel2spice('OutputRevisions', resItem);
                    this.outputRevisions.push({
                        id: item.id,
                        outputtemplate_id: item.outputtemplate_id,
                        outputtemplate_name: item.outputtemplate_name,
                        date_entered: item.date_entered,
                        created_by: item.created_by_user.user_name,
                        description: item.description
                    })

                    // add the template id
                    if(!this.outputTemplates.find(o => o.id == resItem.outputtemplate_id)){
                        this.outputTemplates.push({
                            id: resItem.outputtemplate_id,
                            name: resItem.outputtemplate_name
                        })
                    }
                }

                // sort the templates found
                this.outputTemplates.sort((a, b) => a.name.localeCompare(b.name));

                // sort the array by date entered
                this.outputRevisions.sort((a, b) => a.date_entered.isBefore(b.date_entered) ? 1 : -1);

                if(outputrevision_id){
                    let or = this.outputRevisions.find(or => or.id == outputrevision_id);
                    this.outputTemplate = or.outputtemplate_id;
                    this.outputRevision = outputrevision_id;
                    this.loadOutput();
                } else {
                    // set the default template
                    if (this.outputTemplates.length > 0) {
                        this.outputTemplate = this.outputTemplates[0].id;
                    }

                    // set the default one and laod the output
                    if (this.outputRevisions.length > 0 && (forceSetOutput || !this.outputRevision)) {
                        this.outputRevision = this.outputRevisions.filter(or => or.outputtemplate_id == this.outputTemplate)[0].id;
                        this.loadOutput();
                    }
                }
            },
            error: (e) => {
                this.loading = false;
            }
        })
    }

    /**
     * actiuon to download the current file
     */
    public downloadOutput() {
        if (this.file.file) {
            let blob = this.helper.b64toBlob(this.file.file, "application/pdf");
            let blobUrl = URL.createObjectURL(blob);
            let a = document.createElement("a");
            document.body.appendChild(a);
            a.href = blobUrl;
            a.download = this.file.filename;
            a.type = "application/pdf";
            a.click();
            a.remove();
        }
    }


    /**
     * create a new output
     */
    public createNewOutput() {
        let loadTemplatesModal = this.modal.await('LBL_LOADING_TEMPLATES');
        // module/OutputTemplates/formodule/{module}/{id}

        this.backend.getRequest(`module/OutputTemplates/formodule/${this.model.module}/${this.model.id}`).subscribe({
            next: (templates) => {
                loadTemplatesModal.emit(true);
                if(templates.length > 0){
                    if(templates.length > 1){
                        let defaultTemplate = templates.find(t => t.default == 1);
                        this.modal.prompt('input', null, 'LBL_SELECT_TEMPLATE', 'shade', defaultTemplate ? defaultTemplate.id : null, templates.map(t => { return {value: t.id, display: t.name}}), 'radio').subscribe({
                            next: (templateId) => {
                                if(templateId) this.generateOutput(templateId);
                            }
                        })
                    } else {
                        this.generateOutput(templates[0].id);
                    }
                } else {
                    this.toast.sendToast('MSG_NO_TEMPLATES_FOUNSD', 'warning');
                }
            },
            error: (e) => {
                loadTemplatesModal.emit(true);
                this.toast.sendToast('LBL_NO_TEMPLATE_FOUND', 'warning');
            }
        })
    }

    /**
     * creates a new Output file
     */
    public generateOutput(template) {
        let generatorModal = this.modal.await('LBL_GENERATING');
        this.backend.getRequest(`module/OutputRevisions/${this.model.module}/${this.model.id}/output/${template}/preview`).subscribe({
            next: (file) => {
                generatorModal.emit(true);
                this.modal.openModal('OutputRevisionsPDFTabContainerPreview').subscribe({
                    next: (modalRef) => {
                        modalRef.instance.data = atob(file.file);
                        modalRef.instance.name = file.filename;
                        modalRef.instance.type = file.file_mime_type;
                        modalRef.instance.save$.subscribe({
                            next:(save) => {
                                if(save){
                                    // if we have other than the initial printout prompt a text
                                    if(this.outputRevisions.filter(or => or.outputtemplate_id == template).length > 0) {
                                        this.modal.prompt('input_text', 'MSG_CREATE_NEW_OUTPUT', 'MSG_CREATE_NEW_OUTPUT').subscribe({
                                            next: (text) => {
                                                this.postOutput(template, text)
                                            }
                                        })
                                    } else {
                                        this.postOutput(template)
                                    }
                                }
                            }
                        })
                    }
                })
            },
            error: (error: HttpErrorResponse) => {
                generatorModal.emit(true);
                this.showError(error);
            }
        })
    }

    /**
     * post the output
     * @param template
     * @param text
     * @private
     */
    private postOutput(template, text = undefined) {
        this.loading = true;
        this.backend.postRequest(`module/OutputRevisions/${this.model.module}/${this.model.id}/output/${template}`, {}, {
            description: text
        }).subscribe({
            next: (res) => {
                this.loading = false;
                this.getOutputs(true, res.id);
            },
            error: (error: HttpErrorResponse) => {
                this.loading = false;
                this.showError(error);
            }
        })
    }

    /**
     * shows the label the backend sent with the error, or a generic error
     * @param error
     */
    private showError(error: HttpErrorResponse): void {
        const errorLabel: string = error?.error?.error?.lbl;
        this.toast.sendToast(this.language.getLabel('LBL_ERROR'), 'error', errorLabel ? this.language.getLabel(errorLabel) : '');
    }

    /**
     * send the current file to the print spooler
     */
    public printCurrent() {
        let printModal = this.modal.await('LBL_PRINTING');
        this.backend.putRequest(`module/OutputRevisions/${this.outputRevision}/print`).subscribe({
            next: (res) => {
                printModal.emit(true);
                if (res.printed) {
                    this.toast.sendToast('LBL_PRINTED', 'success');
                } else {
                    this.toast.sendToast('LBL_PRINT_ERROR', 'error');
                }
            },
            error: (e) => {
                printModal.emit(true);
                this.toast.sendToast('LBL_PRINT_ERROR', 'error', e.error.error);
            }
        })
    }

    get filelist() {
        return [{
            size: this.file.filesize,
            name: this.file.filename,
            type: this.file.file_mime_type,
            filecontent: this.file.file
        }];
    }

    /**
     * returns if we have an email content and that is not disabled
     */
    get canSend(){
        return this.emailContainer && !this.emailContainer.disabled;
    }

    public cancelSend(){
        if(this.emailContainer && !this.emailContainer.isDirty) {
            this.modal.prompt('confirm', 'MSG_CANCEL_SEND_EMAIL', 'MSG_CANCEL_SEND_EMAIL').subscribe({
                next: (res) => {
                    if (res) this.showEmail = false;
                }
            })
        } else {
            this.showEmail = false;
        }
    }

    /**
     * triggers the send email for the container
     */
    public sendEmail(){
        this.emailContainer.sendEmail().subscribe({
            next: () => {
                this.showEmail = false;
            }
        });
    }

    /**
     * true while a side panel (email or signature) is open next to the PDF
     */
    get isSidePanelOpen(): boolean {
        return this.showEmail || this.showSignature();
    }

    /**
     * true if a signature service is configured, the user may create signature requests and view the record
     */
    private checkSignatureAvailable(): boolean {
        const capability: {isActive?: boolean, providers?: string[]} = this.configurationService.getCapabilityConfig('esign') ?? {};
        const hasProviders = !!capability.isActive && (capability.providers ?? []).length > 0;
        return hasProviders && this.metadata.checkModuleAcl('ESignDocuments', 'create') && this.model.checkAccess('view');
    }

    /**
     * hands the rendered signature form the PDF of the selected output revision and closes the panel once the request was sent
     * @param formRef
     */
    public onSignatureFormCreated(formRef: ComponentRef<OutputRevisionsSignatureFormI>): void {
        const document: OutputRevisionSignatureDocumentI = {id: this.outputRevision, filename: this.file.filename, file_mime_type: this.file.file_mime_type};
        formRef.setInput('attachment', document);
        formRef.instance.sent$.subscribe(() => {
            this.closeSignature();
            this.loadPendingSignature();
        });
        this.signatureForm.set(formRef.instance);
    }

    /**
     * closes the panel once the pending signature request is no longer out for signature and reloads the revisions, which then hold the signed one
     * @param statusRef
     */
    public onSignatureStatusCreated(statusRef: ComponentRef<OutputRevisionsSignatureStatusI>): void {
        statusRef.instance.statusChange$.subscribe(() => {
            this.closeSignature();
            this.hasPendingSignature.set(false);
            this.getOutputs(true);
        });
    }

    /**
     * compares the shown pdf with another pdf of the same template, asking which one when there are more than two
     */
    public compareOutputs(): void {
        const shown: OutputRevisionListItemI = this.outputRevisions.find(revision => revision.id == this.outputRevision);

        this.selectComparedOutput().pipe(
            filter(other => !!other),
            switchMap(other => this.modal.openStaticModal(ObjectPdfCompareModal, true, this.injector).pipe(map(modalRef => ({modalRef, other}))))
        ).subscribe(({modalRef, other}) => {
            // the list is sorted newest first, so the older pdf is the one further down
            const [older, newer] = this.outputRevisions.indexOf(other) > this.outputRevisions.indexOf(shown) ? [other, shown] : [shown, other];
            modalRef.setInput('module', 'OutputRevisions');
            modalRef.setInput('recordId', newer.id);
            modalRef.setInput('compareRecordId', older.id);
            modalRef.setInput('fieldPrefix', 'file');
            modalRef.setInput('originalLabel', this.getOutputCaption(older));
            modalRef.setInput('changedLabel', this.getOutputCaption(newer));
        });
    }

    /**
     * the pdf of the same template to compare the shown one with, picked by the user when there is more than one other
     */
    private selectComparedOutput(): Observable<OutputRevisionListItemI | undefined> {
        const others: OutputRevisionListItemI[] = this.outputrevisions.filter(revision => revision.id != this.outputRevision);
        if (others.length == 1) return of(others[0]);

        const options = others.map(revision => ({value: revision.id, display: this.getOutputCaption(revision)}));
        return this.modal.prompt('input', null, 'LBL_COMPARE_REVISIONS', 'shade', others[0]?.id, options, 'radio').pipe(
            map((id: string) => others.find(revision => revision.id == id))
        );
    }

    /**
     * the caption of an output revision: when and by whom it was generated
     * @param revision
     */
    private getOutputCaption(revision: OutputRevisionListItemI): string {
        return `${this.userpreferences.formatDateTime(revision.date_entered)} (${revision.created_by})`;
    }

    /**
     * loads whether at least one mailbox is available to send from, only when the user may create emails
     */
    private loadEmailAvailable(): void {
        if (!this.metadata.checkModuleAcl('Emails', 'create')) return;

        const cachedMailboxes: unknown = this.configurationService.getData('mailboxesoutboundsingle');
        if (Array.isArray(cachedMailboxes) && cachedMailboxes.length > 0) {
            this.isEmailAvailable.set(true);
            return;
        }

        this.backend.getRequest('module/Mailboxes/scope', {scope: 'outboundsingle'}).subscribe({
            next: (mailboxes: unknown) => this.isEmailAvailable.set(Array.isArray(mailboxes) && mailboxes.length > 0),
            error: () => this.isEmailAvailable.set(false)
        });
    }

    /**
     * loads whether the record has a signature request out for signature, only when signatures are available
     */
    private loadPendingSignature(): void {
        if (!this.isSignatureAvailable) return;

        this.backend.getRequest(`module/ESignDocuments/pending/${this.model.module}/${this.model.id}`).subscribe({
            next: (pending: {id?: string} | null) => this.hasPendingSignature.set(!!pending?.id),
            error: () => this.hasPendingSignature.set(false)
        });
    }

    /**
     * closes the panel to send the PDF for signature
     */
    public closeSignature(): void {
        this.signatureForm.set(undefined);
        this.showSignature.set(false);
    }
}
