/**
 * @module ModuleAgreements
 */

/**
 * the action config of the AgreementPdfFromTemplateButton
 */
export interface AgreementPdfFromTemplateConfigI {
    /**
     * the label of the button, defaults to LBL_CREATE_PDF_FROM_TEMPLATE
     */
    label?: string;
    /**
     * the name of a module filter limiting the Documents offered as template
     */
    modulefilter?: string;
}

/**
 * the Document picked as template in the lookup
 */
export interface AgreementTemplateDocumentI {
    /**
     * the id of the Document
     */
    id: string;
    /**
     * the name of the Document
     */
    name?: string;
}
