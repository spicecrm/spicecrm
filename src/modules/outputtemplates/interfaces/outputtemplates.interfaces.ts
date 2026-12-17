/**
 * @module ModuleOutputTemplates
 */
import {OutputRef, Signal} from '@angular/core';

/**
 * the PDF of an output revision handed to the signature form, its id is the id of the output revision
 */
export interface OutputRevisionSignatureDocumentI {
    /**
     * the id of the output revision
     */
    id: string;
    /**
     * the file name of the PDF
     */
    filename: string;
    /**
     * the mime type of the PDF
     */
    file_mime_type: string;
}

/**
 * the part of the status of a pending signature request of the e-signature extension the PDF tab uses, it is rendered by name and not imported
 */
export interface OutputRevisionsSignatureStatusI {
    /**
     * emits the new status of the request once it is no longer out for signature
     */
    statusChange$: OutputRef<string>;
}

/**
 * the part of the signature form of the e-signature extension the PDF tab uses, it is rendered by name and not imported
 */
export interface OutputRevisionsSignatureFormI {
    /**
     * true if everything the signature request needs is there
     */
    canSend: Signal<boolean>;
    /**
     * emits once the signature request was sent
     */
    sent$: OutputRef<unknown>;
    /**
     * sends the signature request
     */
    send(): void;
}

/**
 * an output revision of the record as the output tab lists it
 */
export interface OutputRevisionListItemI {
    /**
     * the id of the output revision
     */
    id: string;
    /**
     * the output template the pdf was generated with
     */
    outputtemplate_id: string;
    /**
     * the name of the output template
     */
    outputtemplate_name: string;
    /**
     * when the pdf was generated, as moment
     */
    date_entered: unknown;
    /**
     * the user name of the user who generated it
     */
    created_by: string;
    /**
     * the text entered when it was generated
     */
    description: string;
}

/**
 * a generated pdf handed to the email composer as attachment
 */
export interface OutputEmailUploadFileI {
    /**
     * the file name
     */
    name: string;
    /**
     * the mime type of the file
     */
    type: string;
    /**
     * the size of the file in bytes
     */
    size: number;
    /**
     * the content of the file base64 encoded
     */
    filecontent: string;
}

/**
 * the email composer of the emails module as the output tab uses it, loaded by name
 */
export interface OutputEmailComposerI {
    /**
     * true when the email has everything it needs to be sent
     */
    isSendable: Signal<boolean>;
    /**
     * true while the email is sent or saved
     */
    isBusy: Signal<boolean>;
    /**
     * emits when the composer is done: cancelled, sent, saved as draft or the draft discarded
     */
    action$: OutputRef<string>;
    /**
     * sends the email
     */
    send: () => void;
}
