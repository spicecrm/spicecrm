/**
 * @module services
 */
import {ComponentRef, inject, Injectable} from '@angular/core';
import {Observable, of} from 'rxjs';
import {finalize, map, switchMap, tap} from 'rxjs/operators';
import {backend} from './backend.service';
import {configurationService} from './configuration.service';
import {modal} from './modal.service';
import {model} from './model.service';
import {EmailTemplateI, EmailTemplateTargetFieldsI, ParsedEmailTemplateI} from './interfaces.service';
import {SystemLoadingModal} from '../systemcomponents/components/systemloadingmodal';

/**
 * loads, filters and applies email templates to an email
 */
@Injectable({
    providedIn: 'root'
})
export class EmailTemplatesService {

    /**
     * the configuration data key the loaded templates are cached under
     */
    private static readonly CACHE_KEY = 'EmailTemplates';

    /**
     * the backend service
     */
    private backend = inject(backend);

    /**
     * the configuration service holding the cached templates
     */
    private configuration = inject(configurationService);

    /**
     * the modal service for the loading indicator and the overwrite confirmation
     */
    private modal = inject(modal);

    /**
     * loads all templates, from the cache unless ignoreCache is set
     * @param ignoreCache
     */
    public getTemplates(ignoreCache: boolean = false): Observable<EmailTemplateI[]> {
        const cached: EmailTemplateI[] = this.configuration.getData(EmailTemplatesService.CACHE_KEY);
        if (cached && !ignoreCache) return of(cached);

        return this.backend.getRequest('module/EmailTemplates', {start: 0, limit: 500, listid: 'all'}).pipe(
            map((data: {list: EmailTemplateI[]}) => data.list),
            tap(templates => this.configuration.setData(EmailTemplatesService.CACHE_KEY, templates))
        );
    }

    /**
     * returns the email templates usable for a record of the module, sorted by name, optionally limited to some editor types
     * @param templates
     * @param parentType
     * @param editorTypes
     */
    public filterTemplates(templates: EmailTemplateI[], parentType: string, editorTypes: string[] = []): EmailTemplateI[] {
        return templates
            .filter(template => template.type == 'email'
                && (template.for_bean == '*' || template.for_bean == parentType)
                && (editorTypes.length == 0 || !template.editor_type || editorTypes.includes(template.editor_type)))
            .sort((a, b) => a.name.localeCompare(b.name));
    }

    /**
     * parses the template for the parent record of the email, or copies it with its placeholders, and writes subject, body and reply to address; asks before overwriting an existing subject, keeps signature and quoted reply
     * @param email
     * @param templateId
     * @param targetFields
     */
    public applyTemplate(email: model, templateId: string, targetFields: EmailTemplateTargetFieldsI): Observable<void> {
        let loadingModal: ComponentRef<SystemLoadingModal>;

        return this.modal.openModal('SystemLoadingModal', false).pipe(
            tap(modalRef => loadingModal = modalRef),
            switchMap(() => this.loadTemplateContent(email, templateId, targetFields.isParsed ?? true)),
            finalize(() => loadingModal?.instance.self.destroy()),
            switchMap((parsed: ParsedEmailTemplateI) => this.writeTemplateContent(email, parsed, targetFields))
        );
    }

    /**
     * writes an already loaded template to the email: body and reply to address, then the subject, asking before overwriting an existing one; keeps signature and quoted reply
     * @param email
     * @param parsed
     * @param targetFields
     */
    public writeTemplateContent(email: model, parsed: ParsedEmailTemplateI, targetFields: EmailTemplateTargetFieldsI): Observable<void> {
        email.setField(targetFields.body, this.buildBody(email.getFieldValue(targetFields.body), parsed.body_html));
        if (targetFields.replyTo) email.setField(targetFields.replyTo, parsed.reply_to_addr);

        return this.setSubject(email, targetFields.subject, parsed.subject);
    }

    /**
     * subject, body and reply to address of the template, parsed for the parent record of the email or with its placeholders
     * @param email
     * @param templateId
     * @param isParsed
     */
    public loadTemplateContent(email: model, templateId: string, isParsed: boolean): Observable<ParsedEmailTemplateI> {
        if (isParsed) return this.backend.getRequest(`module/EmailTemplates/${templateId}/parse/${email.getFieldValue('parent_type')}/${email.getFieldValue('parent_id')}`);

        return this.backend.getRequest(`module/EmailTemplates/${templateId}`).pipe(
            map((template: ParsedEmailTemplateI) => ({subject: template.subject, body_html: template.body_html, reply_to_addr: template.reply_to_addr}))
        );
    }

    /**
     * sets the subject, asking first when the email already has one
     * @param email
     * @param subjectField
     * @param subject
     */
    private setSubject(email: model, subjectField: string, subject: string): Observable<void> {
        const answer$: Observable<boolean> = email.getField(subjectField) ? this.modal.confirm('LBL_OVERWRITE_SUBJECT', 'LBL_OVERWRITE_SUBJECT') : of(true);

        return answer$.pipe(
            tap(answer => {
                if (answer) email.setField(subjectField, subject);
            }),
            map(() => undefined)
        );
    }

    /**
     * the body content of a template without the head elements the editor would show as text, e.g. the style blocks of a page builder template
     * @param templateHtml
     */
    private extractBodyContent(templateHtml: string): string {
        const templateDocument: Document = new DOMParser().parseFromString(templateHtml ?? '', 'text/html');
        templateDocument.querySelectorAll('style, link, meta, title, script').forEach(element => element.remove());
        return templateDocument.body.innerHTML;
    }

    /**
     * replaces the text of a previously applied template in the body and keeps the signature and the quoted reply
     * @param currentBody
     * @param templateHtml
     */
    private buildBody(currentBody: string, templateHtml: string): string {
        const virtualDocument = document.implementation.createHTMLDocument('Virtual Document');
        virtualDocument.documentElement.innerHTML = currentBody ?? '';

        return [
            '<div class="spicecrm_temp_quote">' + this.extractBodyContent(templateHtml) + '</div>',
            virtualDocument.querySelector('div[data-signature]')?.outerHTML,
            virtualDocument.querySelector('div[data-spice-reply-quote]')?.outerHTML
        ].join('<p><br></p>');
    }
}
