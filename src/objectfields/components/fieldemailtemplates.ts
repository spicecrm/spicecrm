/**
 * @module ObjectFields
 */
import {Component, inject, OnInit, ChangeDetectionStrategy} from '@angular/core';
import {model} from '../../services/model.service';
import {configurationService} from '../../services/configuration.service';
import {view} from '../../services/view.service';
import {language} from '../../services/language.service';
import {metadata} from '../../services/metadata.service';
import {Router} from '@angular/router';
import {backend} from "../../services/backend.service";
import {modal} from "../../services/modal.service";
import {fieldGeneric} from "./fieldgeneric";
import {EmailTemplatesService} from "../../services/emailtemplates.service";
import {EmailTemplateI} from "../../services/interfaces.service";

@Component({
    selector: 'field-email-templates',
    templateUrl: '../templates/fieldemailtemplates.html',
    changeDetection: ChangeDetectionStrategy.Eager,
    standalone: false
})
export class fieldEmailTemplates extends fieldGeneric implements OnInit {

    public isLoaded: boolean = false;
    public availableTemplates: any[] = [];

    /**
     * loads, filters and applies the email templates
     */
    private emailTemplates = inject(EmailTemplatesService);

    constructor(
        public model: model,
        public view: view,
        public language: language,
        public metadata: metadata,
        public router: Router,
        public backend: backend,
        public modal: modal,
        public configuration: configurationService
    ) {
        super(model, view, language, metadata, router);
    }

    get subjectField() {
        return this.fieldconfig.subject ? this.fieldconfig.subject : 'name';
    }

    get bodyField() {
        return this.fieldconfig.body ? this.fieldconfig.body : 'body';
    }

    get replytoaddrField() {
        return this.fieldconfig.body ? this.fieldconfig.body : 'reply_to_addr';
    }

    get addtocurrentquote() {
        return this.fieldconfig.addtocurrentquote == true ? true : false;
    }


    get isDisabled() {
        return !this.model.getFieldValue('parent_type') || this.model.getFieldValue('parent_type') == '' || !this.isLoaded ? true : false || this.availableTemplates.length == 0;
    }

    public getValue() {
        for (let template of this.availableTemplates) {
            if (template.id == this.value) {
                return template.name;
            }
        }
    }

    /**
     * get the templates for the bean
     *
     * ToDo: swicth to separate route without the old filter style
     */
    public ngOnInit() {
        this.emailTemplates.getTemplates(!!this.fieldconfig?.ignoreCache).subscribe(templates => this.filterTemplates(templates));
    }

    /**
     * keeps the templates usable for the parent module and the configured editor types
     * @param emailTemplates
     */
    public filterTemplates(emailTemplates: EmailTemplateI[]): void {
        const allowedEditorTypes: string[] = this.fieldconfig?.editorTypes ? this.fieldconfig.editorTypes.split(',').map((editorType: string) => editorType.trim()) : [];
        this.availableTemplates = this.emailTemplates.filterTemplates(emailTemplates, this.model.getFieldValue('parent_type'), allowedEditorTypes);
        this.isLoaded = true;
    }

    /**
     * fires when the template is selected and triggers the parser
     *
     * @param event
     */
    public chooseTemplate(event) {
        if (this.value != '') {
            this.emailTemplates.applyTemplate(this.model, this.value, {subject: this.subjectField, body: this.bodyField, replyTo: this.replytoaddrField}).subscribe();
        } else {
            this.model.setField(this.bodyField, '');
        }
    }
}
