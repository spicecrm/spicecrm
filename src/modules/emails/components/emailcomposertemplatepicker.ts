/**
 * @module ModuleEmails
 */
import {Component, ComponentRef, computed, inject, Injector, input, Signal, signal, WritableSignal} from '@angular/core';
import {model} from '../../../services/model.service';
import {modal} from '../../../services/modal.service';
import {language} from '../../../services/language.service';
import {EmailTemplatesService} from '../../../services/emailtemplates.service';
import {EmailTemplateI, EmailTemplateTargetFieldsI} from '../../../services/interfaces.service';
import {EmailComposerDropdown} from './emailcomposerdropdown';
import {EmailComposerTemplatePickerModal} from './emailcomposertemplatepickermodal';
import {EmailTemplateGroupI} from '../interfaces/emails.interfaces';

/**
 * footer button of the email composer that offers the email templates for the related record, searchable and grouped, and applies the chosen one
 */
@Component({
    selector: 'email-composer-template-picker',
    templateUrl: '../templates/emailcomposertemplatepicker.html',
    standalone: false
})
export class EmailComposerTemplatePicker extends EmailComposerDropdown {

    /**
     * the module of the related record, templates are parsed for it
     */
    public parentType = input<string>();

    /**
     * true to show an icon button instead of the button with the template name, opening its list downward, e.g. at the end of the subject line
     */
    public isIconButton = input<boolean>(false);

    /**
     * true to show the icon button with a border, e.g. next to an input field
     */
    public isBordered = input<boolean>(false);

    /**
     * true to pick the template in the search modal of the templates instead of the list
     */
    public isPickedInModal = input<boolean>(false);

    /**
     * the fields of the record the template is written to and whether it is parsed for the related record
     */
    public targetFields = input<EmailTemplateTargetFieldsI>({subject: 'name', body: 'body', replyTo: 'reply_to_addr'});

    /**
     * the search text
     */
    public searchText: WritableSignal<string> = signal<string>('');

    /**
     * the templates usable for the related record
     */
    public templates: WritableSignal<EmailTemplateI[]> = signal<EmailTemplateI[]>([]);

    /**
     * true while the templates are loaded
     */
    public isLoading: WritableSignal<boolean> = signal<boolean>(false);

    /**
     * the templates matching the search, the general ones first, then grouped by the module they are meant for
     */
    public groups: Signal<EmailTemplateGroupI[]> = computed(() => {
        const searchText = this.searchText().toLowerCase();
        const groups = new Map<string, EmailTemplateI[]>();

        for (const template of this.templates()) {
            if (searchText && !template.name.toLowerCase().includes(searchText)) continue;
            if (!groups.has(template.for_bean)) groups.set(template.for_bean, []);
            groups.get(template.for_bean).push(template);
        }

        return [...groups.entries()]
            .sort(([a], [b]) => a == '*' ? -1 : b == '*' ? 1 : a.localeCompare(b))
            .map(([forBean, templates]) => ({
                label: forBean == '*' ? this.language.getLabel('LBL_GENERAL') : this.language.getModuleName(forBean),
                templates
            }));
    });

    /**
     * the email the template is applied to
     */
    private model = inject(model);

    /**
     * the language service for the group labels
     */
    private language = inject(language);

    /**
     * loads and applies the templates
     */
    private emailTemplates = inject(EmailTemplatesService);

    /**
     * opens the search modal of the templates
     */
    private modal = inject(modal);

    /**
     * the injector the search modal is opened with
     */
    private injector = inject(Injector);

    /**
     * the module the templates were loaded for
     */
    private loadedParentType: string;

    /**
     * opens the search modal of the templates or the list, and loads the templates for the module of the related record for the list
     */
    public override open(): void {
        if (this.isPickedInModal()) {
            this.openTemplateModal();
            return;
        }

        super.open();

        if (this.loadedParentType == this.parentType()) return;

        this.loadedParentType = this.parentType();
        this.isLoading.set(true);
        this.emailTemplates.getTemplates().subscribe(templates => {
            this.templates.set(this.emailTemplates.filterTemplates(templates, this.parentType()));
            this.isLoading.set(false);
        });
    }

    /**
     * applies the template to the email and remembers it as active template
     * @param template
     */
    public select(template: EmailTemplateI): void {
        this.close();
        this.emailTemplates.applyTemplate(this.model, template.id, this.targetFields()).subscribe();
    }

    /**
     * opens the template picker with its preview, which writes the chosen template to the email
     */
    private openTemplateModal(): void {
        this.modal.openStaticModal(EmailComposerTemplatePickerModal, true, this.injector).subscribe((pickerRef: ComponentRef<EmailComposerTemplatePickerModal>) => {
            pickerRef.instance.email = this.model;
            pickerRef.instance.targetFields = this.targetFields();
        });
    }
}
