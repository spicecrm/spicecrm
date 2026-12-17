/**
 * @module ObjectFields
 */
import {
    ChangeDetectionStrategy, ChangeDetectorRef, Component, ComponentRef, inject, OnInit, viewChild,
    ViewChild, ViewContainerRef
} from '@angular/core';
import {SystemInputTextArea} from '../../systemcomponents/components/systeminputtextarea';
import {model} from '../../services/model.service';
import {view} from '../../services/view.service';
import {language} from '../../services/language.service';
import {metadata} from '../../services/metadata.service';
import {fieldGeneric} from './fieldgeneric';
import {Router} from '@angular/router';
import {modal} from '../../services/modal.service';
import {helper} from '../../services/helper.service';

@Component({
    selector: 'field-text',
    templateUrl: '../templates/fieldtext.html',
    changeDetection: ChangeDetectionStrategy.Eager,
    standalone: false
})
export class fieldText extends fieldGeneric implements OnInit {

    /**
     * if the user resizes manually
     */
    public fixedHeight: number;

    /**
     * setthe fieldlength to 0
     */
    public fieldlength = 0;

    /**
     * determines if html content shall be removed
     */
    public striphtml = false;

    /**
     * the text area the field is written in, to show and focus what a dialog wrote into it
     */
    private textArea = viewChild(SystemInputTextArea);

    /**
     * redraws the field after a dialog has written into it
     */
    private cdRef = inject(ChangeDetectorRef);
    
    get displayTemplateVariableHelper() {
        return this.model?.module in {
            OutputTemplates: true,
            EmailTemplates: true,
            CampaignTasks: true,
            LandingPages: true,
            Mailboxes: true,
            TextSnippets: true
        }
    }

    /**
     * check the acl view and list access for the text snippets to show/hide button
     */
    get displayTextSnippet(): boolean {
        return this.metadata.checkModuleAcl('TextSnippets', 'list') && this.metadata.checkModuleAcl('TextSnippets', 'view');
    }

    /**
     * reference to the system-input-textarea wrapping the text area
     */
    @ViewChild('textField', {read: ViewContainerRef, static: false}) public textField: ViewContainerRef;

    /**
     * the actual native textarea element inside the system-input-textarea
     */
    private get textareaElement(): HTMLTextAreaElement {
        return this.textField?.element?.nativeElement?.querySelector('textarea');
    }

    constructor(public model: model,
                public view: view,
                public language: language,
                public metadata: metadata,
                public router: Router,
                public modal: modal,
                public viewContainerRef: ViewContainerRef,
                public helper: helper
    ) {
        super(model, view, language, metadata, router);
    }

    /**
     * initialize and load the fieldlength
     */
    public ngOnInit() {
        super.ngOnInit();
        this.getFieldLength();
        this.setStripHtml();
    }

    /**
     * focuses the actual native textarea inside the system-input-textarea, rather than the
     * wrapping component's host element
     */
    public setFocus() {
        setTimeout(() => {
            this.textareaElement?.focus();
        });
    }

    /**
     * determines if the html Tags shall be removed
     *
     */
    public setStripHtml() {
        if (this.fieldconfig.striphtml) {
            this.striphtml = this.fieldconfig.striphtml;
        }
    }

    /**
     * determines if the field has a length set
     *
     * @private
     */
    public getFieldLength() {
        let field = this.metadata.getFieldDefs(this.model.module, this.fieldname);
        if (field.len) {
            this.fieldlength = parseInt(field.len, 10);
        }
        if (this.fieldconfig.maxlength && (!this.fieldlength || parseInt(this.fieldconfig.maxlength, 10) < this.fieldlength)) this.fieldlength = this.fieldconfig.maxlength;
    }

    /**
     * gets the max length for the field attribute
     */
    get maxLength() {
        return this.fieldlength > 0 ? this.fieldlength : 65000;
    }

    /**
     * handle the resize of the field
     *
     * @param event
     * @private
     */
    public resize(event) {
        this.fixedHeight = event.height;
    }

    public getTextAreaStyle() {

        // get min and max height and set default values
        let minheight = this.fieldconfig.minheight ? this.fieldconfig.minheight.replace('px', '') : 80;
        let maxheight = this.fieldconfig.maxheight ? this.fieldconfig.maxheight.replace('px', '') : 300;

        // generate a style object
        let styleObj = {
            'min-height': minheight + 'px',
            'max-height': maxheight + 'px',
            'height': this.fixedHeight ? this.fixedHeight + 'px' : minheight + 'px'
        };

        // check the scroll height and determine auto height
        if (!this.fixedHeight && this.textareaElement && this.fieldconfig.maxheight) {
            styleObj.height = (this.textareaElement.scrollHeight + 2 < this.fieldconfig.maxheight ? this.textareaElement.scrollHeight + 2 : this.fieldconfig.maxheight) + 'px';
        }

        return styleObj;
    }

    /**
     * use the speech API and read the text
     */
    public toSpeech() {
        let speech = new SpeechSynthesisUtterance();
        speech.text = this.value;
        speech.lang = this.getSpeechLanguage();
        speechSynthesis.speak(speech);
    }

    /**
     * get the speec api language from teh logged on language
     *
     * @private
     */
    private getSpeechLanguage() {
        let langArray = this.language.currentlanguage.split('_');
        if (langArray.length != 2) return 'en-US';
        return langArray[0] + '-' + langArray[1].toUpperCase();
    }

    /**
     * returns true if the field is to be displaxed truncated
     */
    get truncated() {
        return this.fieldconfig.truncate ? true : false;
    }

    /**
     * returns the length of the text
     */
    get textLength() {
        return this.value ? this.value.length : 0;
    }

    get currentPosition() {
        return this.textareaElement?.selectionStart ?? (this.value?.length || 0);
    }

    /**
     * open the template variable select modal and insert the parsed variable
     */

    public openTemplateVariableHelper() {
        this.helper.addTemplateVariables(this.modal, this.model, this.viewContainerRef.injector).subscribe({
            next: text => this.insert(text),
            error: () => {
                this.model.toast.sendToast('ERR_FAILED_TO_EXECUTE', 'error');
            }
        })
    }

    /**
     * open the text snippet select modal and insert the parsed snippet html
     */
    public openTextSnippetModal() {
        const moduleFilter = this.metadata.getComponentConfig('SystemRichTextEditor', 'TextSnippets')?.textSnippetsModuleFilter;

        this.helper.addTextSnippet('PLAIN', moduleFilter, this.modal, this.model, this.viewContainerRef.injector).subscribe({
            next: snippet => {
                if (snippet === undefined) return;

                this.insert(snippet);
            },
            error: () => {
                this.model.toast.sendToast('ERR_FAILED_TO_EXECUTE', 'error');
            }
        })
    }

    /**
     * writes text into the field where the cursor was, shows it and leaves the cursor after it
     *
     * The dialog it comes from answers outside a change detection cycle, so until this the field
     * redrew on the next thing the user did - which was a click into it to find out whether the
     * snippet had arrived at all.
     * @param text
     */
    private insert(text: string): void {
        const held = this.value ?? '';
        const at = this.currentPosition;
        const written = held.substring(0, at) + text + held.substring(at);

        // a snippet that resolved to nothing writes the word 'undefined' into the field, which is
        // worse than writing nothing at all
        if (written === 'undefined' || written.includes('undefined')) return;

        this.value = written;

        this.cdRef.detectChanges();
        this.textArea()?.focus(undefined, at + text.length);
    }
}
