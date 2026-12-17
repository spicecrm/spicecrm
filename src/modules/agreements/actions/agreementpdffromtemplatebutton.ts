/**
 * @module ModuleAgreements
 */
import {Component, EventEmitter, inject} from '@angular/core';
import {HttpErrorResponse} from '@angular/common/http';
import {outputToObservable} from '@angular/core/rxjs-interop';
import {Observable} from 'rxjs';
import {filter, finalize, map, switchMap, take, tap} from 'rxjs/operators';
import {metadata} from '../../../services/metadata.service';
import {model} from '../../../services/model.service';
import {modal} from '../../../services/modal.service';
import {backend} from '../../../services/backend.service';
import {toast} from '../../../services/toast.service';
import {language} from '../../../services/language.service';
import {broadcast} from '../../../services/broadcast.service';
import {ObjectActionSetItemBase} from '../../../objectcomponents/interfaces/objectactionsetitembase';
import {ObjectModalModuleLookup} from '../../../objectcomponents/components/objectmodalmodulelookup';
import {AgreementPdfFromTemplateConfigI, AgreementTemplateDocumentI} from '../interfaces/agreements.interfaces';

/**
 * action set item that lets the user pick a Document template and attaches it, rendered with the agreement, as PDF to the agreement
 */
@Component({
    selector: 'agreement-pdf-from-template-button',
    templateUrl: '../templates/agreementpdffromtemplatebutton.html',
    standalone: false
})
export class AgreementPdfFromTemplateButton extends ObjectActionSetItemBase {

    /**
     * the action set listens on this to know the action ran
     */
    public actionemitter: EventEmitter<boolean> = new EventEmitter<boolean>();

    /**
     * the config of the action set item
     */
    public actionconfig: AgreementPdfFromTemplateConfigI = {};

    /**
     * opens the document lookup and the loading indicator
     */
    private modal = inject(modal);

    /**
     * calls the backend to render the PDF
     */
    private backend = inject(backend);

    /**
     * reports the outcome to the user
     */
    private toast = inject(toast);

    /**
     * resolves the labels of the toasts
     */
    private language = inject(language);

    /**
     * tells the attachment panels of the agreement that a file was added
     */
    private broadcast = inject(broadcast);

    /**
     * binds the button to the agreement it sits on
     */
    constructor() {
        super(inject(metadata), inject(model));
    }

    /**
     * lets the user pick a Document, renders its released Word revision with the agreement and attaches the PDF to the agreement
     */
    public execute(): void {
        this.selectTemplate().pipe(
            switchMap(templateDocument => this.createPdf(templateDocument))
        ).subscribe({
            next: () => this.toast.sendToast(this.language.getLabel('MSG_AGREEMENT_PDF_CREATED'), 'success'),
            error: (error: HttpErrorResponse) => this.showError(error)
        });

        this.actionemitter.emit(true);
    }

    /**
     * opens the Document lookup and emits the picked Document once, completes without a value when the lookup is closed
     */
    private selectTemplate(): Observable<AgreementTemplateDocumentI> {
        return this.modal.openStaticModal(ObjectModalModuleLookup).pipe(
            switchMap(lookupRef => {
                lookupRef.instance.module = 'Documents';
                lookupRef.instance.multiselect = false;
                lookupRef.instance.modulefilter = this.actionconfig.modulefilter ?? '';
                return outputToObservable(lookupRef.instance.selectedItems).pipe(take(1));
            }),
            map((documents: AgreementTemplateDocumentI[]) => documents[0]),
            filter(templateDocument => !!templateDocument?.id)
        );
    }

    /**
     * renders the PDF on the backend while a loading indicator is shown, then tells the attachment panels of the agreement to reload
     * @param templateDocument
     */
    private createPdf(templateDocument: AgreementTemplateDocumentI): Observable<unknown> {
        const loadingModal = this.modal.await('LBL_GENERATING_PDF');

        return this.backend.postRequest(`module/Agreements/${this.model.id}/pdffromtemplate/${templateDocument.id}`).pipe(
            tap(() => this.broadcast.broadcastMessage('attachments.added', {module: this.model.module, id: this.model.id})),
            finalize(() => loadingModal.emit(true))
        );
    }

    /**
     * shows the label the backend sent with the error, or a generic error
     * @param error
     */
    private showError(error: HttpErrorResponse): void {
        const errorLabel: string = error?.error?.error?.lbl;
        this.toast.sendToast(this.language.getLabel('LBL_ERROR'), 'error', errorLabel ? this.language.getLabel(errorLabel) : '');
    }
}
