/**
 * @module SystemComponents
 */

// from https://github.com/kolkov/angular-editor
import {
  Component,
  ComponentRef,
  effect,
  inject,
  input,
  signal,
  WritableSignal,
  ElementRef,
  EventEmitter,
  forwardRef,
  Inject,
  Input,
  OnDestroy,
  OnInit,
  Optional,
  Output,
  Renderer2,
  ViewChild,
  ViewContainerRef,
  ChangeDetectionStrategy
} from '@angular/core';
import {ControlValueAccessor, NG_VALUE_ACCESSOR} from "@angular/forms";
import {DOCUMENT} from "@angular/common";
import {RichTextToolbarGroupI} from "../interfaces/systemcomponents.interfaces";
import {SystemDropdownTriggerDirective} from "../../directives/directives/systemdropdowntrigger";

import {modal} from "../../services/modal.service";
import {systemrichtextservice} from "../services/systemrichtext.service";
import {language} from "../../services/language.service";
import {take} from "rxjs/operators";
import {metadata} from "../../services/metadata.service";
import {model} from '../../services/model.service';
import {helper} from '../../services/helper.service';
import {configurationService} from "../../services/configuration.service";
import {SystemRichTextLink} from "./systemrichtextlink";
import { backend } from '../../services/backend.service';
import {DomSanitizer, SafeResourceUrl} from "@angular/platform-browser";

@Component({
    selector: "system-html-editor",
    templateUrl: "../templates/systemhtmleditor.html",
    providers: [
        {
            provide: NG_VALUE_ACCESSOR,
            useExisting: forwardRef(() => SystemHtmlEditor),
            multi: true
        }, systemrichtextservice
    ],
    changeDetection: ChangeDetectionStrategy.Eager,
    standalone: false
})
export class SystemHtmlEditor implements OnInit, OnDestroy, ControlValueAccessor {

    /**
     * the editor container
     */
    @ViewChild('htmleditor', {read: ViewContainerRef, static: true}) public htmlEditor: ViewContainerRef;

    /**
     * set to true to have all options
     */
    @Input() public extendedmode: boolean = true;

    /**
     * an input to set the inner height of the editor window set in pixel
     * @private
     */
    @Input() public innerheight: string;

    /**
     * set the ediotor to resizable or not
     */
    @Input() public resizeable: boolean = true;

    /**
     * enable/disable using the media file module
     * @private
     */
    @Input() public useMedialFile: boolean = false;

    /**
     * shows the content without editing it, the toolbar stays visible with all its tools disabled
     */
    public readOnly = input<boolean>(false);

    /**
     * true to offer a save button in the toolbar that emits save$
     */
    public showSave = input<boolean>(false);

    /**
     * css applied to the content, scoped to the content area
     */
    public css = input<string>('');

    /**
     * the scoped css as stylesheet url for the content area
     */
    public cssContent: WritableSignal<SafeResourceUrl | undefined> = signal<SafeResourceUrl | undefined>(undefined);

    /**
     * marks the scoped css url as trusted
     */
    private sanitizer = inject(DomSanitizer);

    /**
     * scopes the css to the content area whenever it changes
     */
    private cssEffect = effect(() => {
        const css = this.css();
        if (!css) {
            this.cssContent.set(undefined);
            return;
        }
        this.editorService.scopeEditorCss(css).then(url => this.cssContent.set(this.sanitizer.bypassSecurityTrustResourceUrl(url)));
    });
    // for the value accessor
    public onChange: (value: string) => void;
    public onTouched: () => void;
    public _html: string = '';
    public isActive: boolean = false;
    public clickListener: any;
    public keydownListener: any;
    public modalOpen: boolean = false;
    public isExpanded: boolean = false;
    public block: string = 'default';
    public fontName: string = 'Tilium Web';
    public fontSize: string = '5';
    public tagMap = {
        BLOCKQUOTE: "indent",
        A: "link"
    };
    @Output() public save$: EventEmitter<string> = new EventEmitter<string>();
    public select = ["H1", "H2", "H3", "H4", "H5", "H6", "P", "PRE", "DIV"];
    public isLoading = false;

    constructor(public modal: modal,
                public renderer: Renderer2,
                public metadata: metadata,
                public editorService: systemrichtextservice,
                @Inject(DOCUMENT) public _document: any,
                public elementRef: ElementRef,
                public language: language,
                public viewContainerRef: ViewContainerRef,
                public configurationService: configurationService,
                @Optional() public model: model,
                public helper: helper,
                public backend: backend ) {
    }

    get useTemplateVariableHelper() {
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
    get useTextSnippet(): boolean {
        return this.metadata.checkModuleAcl('TextSnippets', 'list') && this.metadata.checkModuleAcl('TextSnippets', 'view');
    }

    get expandIcon() {
        return this.isExpanded ? 'contract_alt' : 'expand_alt';
    }

    /**
     * returns the inner height .. and if not set sets it to a default of 250
     */
    get innerHeight() {
        return this.innerheight ? this.innerheight : '250';
    }

    get richTextStyle() {
        return this.isExpanded ? {
            height: '100vh',
            resize: 'none',
            position: 'fixed',
            'z-index': 9999
        } : {
            // a plain number is the height of the text area, any other css length (%, calc(), vh) the height of the whole editor
            height: /^\d+$/.test(this.innerHeight) ? (+this.innerHeight + 50) + 'px' : this.innerheight,
            resize: this.resizeable ? 'vertical' : 'none'
        };
    }

    /**
     * the action groups of the toolbar in their order
     */
    public toolbarGroups: WritableSignal<RichTextToolbarGroupI[]> = signal<RichTextToolbarGroupI[]>([]);

    /**
     * the active state of the editor commands at the cursor, marks the matching toolbar actions
     */
    public activeCommands: WritableSignal<Record<string, boolean>> = signal<Record<string, boolean>>({});

    public ngOnInit() {
        this.toolbarGroups.set(this.buildToolbarGroups());
        this.handleKeyboardShortcuts();
        this.editorService.editorContainer = this.htmlEditor.element.nativeElement;
    }

    public ngOnDestroy() {
        if (this.clickListener) {
            this.clickListener();
        }
        if (this.keydownListener) {
            this.keydownListener();
        }
    }

    /**
     * Set the function to be called
     * when the control receives a change event.
     *
     * @param fn a function
     */
    public registerOnChange(fn: any): void {
        this.onChange = fn;
    }

    /**
     * Set the function to be called
     * when the control receives a touch event.
     *
     * @param fn a function
     */
    public registerOnTouched(fn: any): void {
        this.onTouched = fn;
    }

    /**
     * Write a new value to the element.
     *
     * @param value value to be executed when there is a change in contenteditable
     */
    public writeValue(value: any): void {
        this._html = value ? value : '';
        this.renderer.setProperty(this.htmlEditor.element.nativeElement, 'innerHTML', this._html);
    }

    /**
     * Executed command from editor header buttons
     * @param command string from triggerCommand
     */
    public executeCommand(command: string) {
        switch (command) {
            case 'openSourceEditor':
                this.openSourceEditor();
                break;
            case 'toggleFullscreen':
                this.isExpanded = !this.isExpanded;
                this.toolbarGroups.set(this.buildToolbarGroups());
                break;
            case 'openMediaFilePicker':
                this.openMediaFilePicker();
                break;
            case 'insertImage':
                this.insertImage();
                break;
            case 'openTemplateVariableHelper':
                this.openTemplateVariableHelper();
                break;
            default:
                if (this.isActive && command != '') {
                    this.editorService.executeCommand(command);
                }
                this.exec();
                break;
        }
        return;
    }

    /**
     *  focus the text area when the editor is focussed
     */
    public onEditorClick(e) {
        this.activateEditor();
        SystemDropdownTriggerDirective.handleStoppedClick(e);
        e.stopPropagation();
    }

    /**
     * the action groups of the toolbar for the current settings and permissions
     */
    private buildToolbarGroups(): RichTextToolbarGroupI[] {
        const groups: RichTextToolbarGroupI[] = [];

        if (this.extendedmode) {
            groups.push({id: 'history', items: [
                ...(this.showSave() ? [{icon: 'save', label: 'LBL_SAVE', execute: () => this.save$.emit(this._html)}] : []),
                {icon: 'undo', label: 'LBL_UNDO', execute: () => this.executeCommand('undo')},
                {icon: 'redo', label: 'LBL_REDO', execute: () => this.executeCommand('redo')}
            ]});
        }

        groups.push(
            {id: 'format', items: [
                {icon: 'bold', label: 'LBL_BOLD', activeCommand: 'bold', execute: () => this.executeCommand('bold')},
                {icon: 'italic', label: 'LBL_ITALIC', activeCommand: 'italic', execute: () => this.executeCommand('italic')},
                {icon: 'underline', label: 'LBL_UNDERLINE', activeCommand: 'underline', execute: () => this.executeCommand('underline')},
                {icon: 'strikethrough', label: 'LBL_STRIKETHROUGH', activeCommand: 'strikethrough', execute: () => this.executeCommand('strikethrough')}
            ]},
            {id: 'lists', items: [
                {icon: 'richtextbulletedlist', label: 'LBL_BULLETED_LIST', activeCommand: 'insertUnorderedList', execute: () => this.executeCommand('insertUnorderedList')},
                {icon: 'richtextnumberedlist', label: 'LBL_NUMBERED_LIST', activeCommand: 'insertOrderedList', execute: () => this.executeCommand('insertOrderedList')}
            ]},
            {id: 'indent', items: [
                {icon: 'richtextindent', label: 'LBL_TEXT_INDENT', activeCommand: 'indent', execute: () => this.executeCommand('indent')},
                {icon: 'richtextoutdent', label: 'LBL_TEXT_OUTDENT', activeCommand: 'outdent', execute: () => this.executeCommand('outdent')}
            ]},
            {id: 'align', items: [
                {icon: 'left_align_text', label: 'LBL_LEFT_ALIGN', activeCommand: 'justifyLeft', execute: () => this.executeCommand('justifyLeft')},
                {icon: 'center_align_text', label: 'LBL_CENTER_ALIGN', activeCommand: 'justifyCenter', execute: () => this.executeCommand('justifyCenter')},
                {icon: 'right_align_text', label: 'LBL_RIGHT_ALIGN', activeCommand: 'justifyRight', execute: () => this.executeCommand('justifyRight')},
                {icon: 'justify_text', label: 'LBL_ALIGN_TEXT', activeCommand: 'justifyFull', execute: () => this.executeCommand('justifyFull')}
            ]},
            {id: 'link', items: [
                {icon: 'link', label: 'LBL_LINK', execute: () => this.insertAnchor()},
                {icon: 'remove_link', label: 'LBL_REMOVE_LINK', execute: () => this.removeAnchor()}
            ]}
        );

        if (this.extendedmode) {
            groups.push({id: 'media', items: [
                {icon: 'image', label: 'LBL_NEW_IMAGE', execute: () => this.executeCommand('insertImage')},
                ...(this.useMedialFile ? [{icon: 'ad_set', label: 'LBL_NEW_IMAGE', execute: () => this.executeCommand('openMediaFilePicker')}] : []),
                {icon: 'snippet', label: 'LBL_ADD_CODE_SNIPPET', execute: () => this.addCodeSnippet()}
            ]});
        }

        groups.push(
            {id: 'insert', items: [
                ...(this.useTemplateVariableHelper ? [{icon: 'variable', label: 'LBL_TEMPLATE_VARIABLE_HELPER', execute: () => this.executeCommand('openTemplateVariableHelper')}] : []),
                ...(this.useTextSnippet ? [{icon: 'quick_text', label: 'LBL_INSERT_TEXT_SNIPPET', execute: () => this.openTextSnippetModal()}] : []),
                {icon: 'unmuted', label: 'LBL_SPEECH_RECOGNITION', execute: () => this.speechRecognitionStart()}
            ]},
            {id: 'clear', items: [{icon: 'remove_formatting', label: 'LBL_REMOVE_FORMATTING', execute: () => this.executeCommand('removeFormat')}]},
            {id: 'view', items: [
                {icon: 'insert_tag_field', label: 'LBL_SOURCE_EDITOR', execute: () => this.executeCommand('openSourceEditor')},
                {icon: this.expandIcon, label: 'LBL_EXPAND', execute: () => this.executeCommand('toggleFullscreen')}
            ]}
        );

        return groups;
    }

    /**
     * reads which commands are active at the cursor for the toolbar
     */
    private updateActiveCommands(): void {
        const activeCommands: Record<string, boolean> = {};
        for (const group of this.toolbarGroups()) {
            for (const item of group.items) {
                if (item.activeCommand) activeCommands[item.activeCommand] = this.commandIsActive(item.activeCommand);
            }
        }
        this.activeCommands.set(activeCommands);
    }

    /**
     * activates and focuses the editor and listens for clicks outside of it, does nothing while it is active already
     */
    private activateEditor(): void {
        if (this.isActive) return;

        this.isActive = true;
        this.focusEditor();

        // listen to the click event if it is ousoide of the current elements scope
        this.clickListener = this.renderer.listen('document', 'click', (event) => this.onDocumentClick(event));
    }

    /**
     * whether the current selection lies inside the editor content
     */
    private isCursorInEditor(): boolean {
        const anchorNode = this._document.getSelection()?.anchorNode;
        return !!anchorNode && this.htmlEditor.element.nativeElement.contains(anchorNode);
    }

    /**
     * places the cursor at the end of the editor content
     */
    private placeCursorAtEnd(): void {
        const range = this._document.createRange();
        range.selectNodeContents(this.htmlEditor.element.nativeElement);
        range.collapse(false);

        const selection = this._document.getSelection();
        selection.removeAllRanges();
        selection.addRange(range);
    }

    /**
     * deactivates the editor on a click outside of it, ignoring the click on a modal button that closed the modal and is already removed
     * @param event
     */
    public onDocumentClick(event: MouseEvent): void {
        if (!(event.target as Node)?.isConnected) return;

        if (!this.modalOpen && !this.elementRef.nativeElement.contains(event.target)) {
            this.isActive = false;
            this.clickListener();
        }
    }

    /**
     * Executed from the contenteditable section while the input property changes
     * @param html html string from contenteditable
     */
    public onContentChange(html: string): void {

        if (typeof this.onChange === 'function') {
            this.onChange(html);
        }

        this._html = html;
        return;
    }

    /**
     * toggles editor buttons when cursor moved or positioning
     *
     * Send a node array from the contentEditable of the editor
     */
    public exec() {
        let userSelection;
        if (window.getSelection) {
            userSelection = window.getSelection();
        }

        let a = userSelection.focusNode;
        const els = [];
        while (a && a.id !== 'editor') {
            els.unshift(a);
            a = a.parentNode;
        }

        // this.editorToolbar.triggerBlocks(els);
        this.triggerBlocks(els);
        this.updateActiveCommands();
    }

    /**
     * handle inserting image from media file if active or from url directly
     */
    public insertImage() {
        this.editorService.saveSelection();
        this.modal.input(this.language.getLabel('LBL_IMAGE_LINK', this.language.getLabel('LBL_IMAGE')))
            .pipe(take(1))
            .subscribe(url => {
                if (!url) return;
                this.focusEditor();
                this.editorService.restoreSelection();
                this.editorService.insertImage(url, this.htmlEditor.element.nativeElement);
                this.onContentChange(this.htmlEditor.element.nativeElement.innerHTML);
            });
    }

    public openMediaFilePicker() {

        this.editorService.saveSelection();
        this.modalOpen = true;
        this.modal.openModal('MediaFilePicker')
            .pipe(take(1))
            .subscribe(componentRef => {
                componentRef.instance.answer.subscribe(image => {
                    if (!image) {
                        return;
                    }
                    if (image.upload) {
                        this.modal.openModal('MediaFileUploader').subscribe(uploadComponentRef => {
                            uploadComponentRef.instance.answer.subscribe(uploadimage => {
                                if (uploadimage) {
                                    const mediaFileConfig: {
                                        public_url: string
                                    } = this.configurationService.getCapabilityConfig('mediafiles');
                                    this.focusEditor();
                                    this.editorService.restoreSelection();
                                    this.editorService.insertImage(mediaFileConfig.public_url + uploadimage, this.htmlEditor.element.nativeElement);
                                    this.onContentChange(this.htmlEditor.element.nativeElement.innerHTML);
                                }
                                this.modalOpen = false;
                            });
                        });
                    } else {
                        if (image.id) {
                            const mediaFileConfig: {
                                public_url: string
                            } = this.configurationService.getCapabilityConfig('mediafiles');
                            this.focusEditor();
                            this.editorService.restoreSelection();
                            this.editorService.insertImage(mediaFileConfig.public_url + image.id, this.htmlEditor.element.nativeElement);
                            this.onContentChange(this.htmlEditor.element.nativeElement.innerHTML);
                        }
                        this.modalOpen = false;
                    }
                });
            });
    }

    public openSourceEditor() {
        this.modal.openModal('SystemRichTextSourceModal', true, this.viewContainerRef.injector)
            .pipe(take(1))
            .subscribe(componentRef => {
                componentRef.instance.sourceCode = this._html;
                componentRef.instance.sourceCode$.subscribe(newHtml => {
                    // update our internal value
                    this._html = newHtml;

                    // set the model value
                    if (typeof this.onChange === 'function') {
                        this.onChange(newHtml);
                    }

                    // set the value to the editor
                    this.renderer.setProperty(this.htmlEditor.element.nativeElement, 'innerHTML', this._html);
                });
            });
    }

    /*
     * for the toolbar
     */
    public commandIsActive(commandState) {
        // check the state
        return this.isActive && this._document.queryCommandState(commandState);
    }

    /**
     * trigger highlight editor buttons when cursor moved or positioning in block
     */
    public triggerBlocks(nodes: Node[]) {
        if (!this.isActive) {
            return;
        }

        let found = false;
        this.select.forEach(y => {
            const node = nodes.find(x => x.nodeName === y);
            if (node !== undefined && (y === node.nodeName || node.nodeName == 'code')) {
                if (found === false) {
                    this.block = node.nodeName.toLowerCase();
                    found = true;
                }
            } else if (found === false) {
                this.block = 'default';
            }
        });

        found = false;
    }

    /**
     * Insert or edit anchor (link)
     */
    public insertAnchor() {
        this.editorService.selectedText = this.getSelectedText();
        this.editorService.saveSelection();
        let aTag: HTMLAnchorElement = null;
        if (this.editorService.savedSelectionParentElement.nodeName === 'A') aTag = (this.editorService.savedSelectionParentElement as HTMLAnchorElement);
        else aTag = this.editorService.savedSelectionParentElement.closest('a');
        this.modal.openModal('SystemRichTextLink', true)
            .subscribe((modalRef: ComponentRef<SystemRichTextLink>) => {
                modalRef.instance.text = aTag?.text ?? this.editorService.selectedText;
                modalRef.instance.parent = this.model;
                modalRef.instance.editorService = this.editorService;
                if (aTag) {
                    modalRef.instance.alterMode = true;
                    modalRef.instance.url = aTag.href;
                    modalRef.instance.trackingId = aTag.dataset.trackinglink;
                    modalRef.instance.trackByMethod = !!aTag.dataset.trackinglink ? 'id' : ('trackinglink' in aTag.dataset) ? 'url' : undefined;
                    modalRef.instance.marketingAction = aTag.dataset.marketingaction;
                }
                modalRef.instance.response
                    .subscribe({
                        next: anchorData => {
                            if (anchorData) {
                                if (aTag) {
                                    aTag.href = anchorData.url;
                                    if (anchorData.linkType === 'conv' && !!anchorData.trackByMethod) aTag.dataset.trackinglink = anchorData.trackingId;
                                    else delete aTag.dataset.trackinglink;
                                    if (anchorData.marketingAction) aTag.dataset.marketingaction = anchorData.marketingAction;
                                    else delete aTag.dataset.marketingaction;
                                    if (anchorData.emailAction) aTag.dataset.emailaction = anchorData.emailAction;
                                    else delete aTag.dataset.emailaction;
                                } else {
                                    if (!anchorData.text) anchorData.text = anchorData.url;
                                    this.editorService.restoreSelection();
                                    let linkContent = anchorData.text;
                                    if (this.editorService.selectedText === anchorData.text) linkContent = this.editorService.selectedHtml;
                                    let dataAttributes: any = {};
                                    if (anchorData.linkType === 'conv' && !!anchorData.trackByMethod) dataAttributes.trackinglink = anchorData.trackingId;
                                    if (anchorData.linkType === 'mark') dataAttributes.marketingaction = anchorData.marketingAction;
                                    if (anchorData.linkType === 'email') dataAttributes.emailaction = anchorData.emailAction;
                                    this.editorService.insertAnchor(anchorData.url, linkContent, dataAttributes);
                                }
                                this.onContentChange(this.htmlEditor.element.nativeElement.innerHTML);
                            }
                        }
                    });
            });
    }

    /**
     * Remove anchor (link)
     */
    public removeAnchor() {
        this.editorService.selectedText = this.getSelectedText();
        this.editorService.saveSelection();
        let aTag: HTMLAnchorElement;
        if (this.editorService.savedSelectionParentElement.nodeName === 'A') aTag = (this.editorService.savedSelectionParentElement as HTMLAnchorElement);
        else aTag = this.editorService.savedSelectionParentElement.closest('a');
        if (aTag) {
            aTag.outerHTML = aTag.innerHTML;
            this.onContentChange(this.htmlEditor.element.nativeElement.innerHTML);
        }
    }

    /**
     * @deprecated
     */
    public addVideo() {
        if (!this.isActive) {
            return;
        }
        this.editorService.saveSelection();
        this.modal.input('Add Video', 'Insert Video URL')
            .pipe(take(1))
            .subscribe((url: string) => {
                if (!url || url.length == 0) return;
                this.focusEditor();
                this.editorService.restoreSelection();
                let vimeoReg = /https?:\/\/(?:www\.)?vimeo.com\/(?:channels\/(?:\w+\/)?|groups\/([^\/]*)\/videos\/|album\/(\d+)\/video\/|)(\d+)(?:$|\/|\?)/;
                let youtubeReg = /^.*((youtu.be\/)|(v\/)|(\/u\/\w\/)|(embed\/)|(watch\?))\??v?=?([^#\&\?]*).*/;
                if (url.match(vimeoReg)) {
                    url = 'https://player.vimeo.com/video/' + url.match(vimeoReg)[3];
                }
                if (url.match(youtubeReg)) {
                    url = 'https://www.youtube.com/embed/' + url.match(youtubeReg)[7];
                }
                let html = `<iframe src="${url}" frameborder="0" allow="encrypted-media" allowfullscreen></iframe>`;
                this._document.execCommand('insertHTML', false, html);
            });
    }

    public getSelectedText(): string {
        if (window.getSelection) {
            return window.getSelection().toString();
        } else if (this._document.selection && this._document.selection.type != "Control") {
            return this._document.selection.createRange().text;
        }
    }

    /** insert color */
    public insertColor(color: string, where: string) {
        this.editorService.insertColor(color, where);
        // this.execute.emit("");
    }

    /**
     * set font Name/family
     * @param fontName string
     */
    public setFontName(fontName: string): void {
        this.editorService.setFontName(fontName);
        // this.execute.emit("");
    }

    /**
     * set font Size
     * @param fontSize string
     *  */
    public setFontSize(fontSize: string): void {
        this.editorService.setFontSize(fontSize);
        // this.execute.emit("");
    }

    /**
     * Upload image when file is selected
     */
    public onFileChanged(event) {
        // to be implemented
    }

    public setCustomClass(classId: number) {
        // this.editorService.createCustomClass(this.customClasses[classId]);
    }

    public encodeHtml(value: string): string {
        return String(value)
            .replace(/&/g, '&amp;')
            .replace(/</g, '&lt;')
            .replace(/>/g, '&gt;')
            .replace(/"/g, '&quot;');
    }

    public addCodeSnippet(): void {
        if (!this.isActive) {
            return;
        }
        let value = this.encodeHtml(this.getSelectedText()) || '&nbsp;';
        let html = `<br><pre style="background-color: #eee;border-radius: .2rem; border:1px solid #ccc; padding: .5rem"><code>${value}</code></pre><br>`;
        this._document.execCommand('insertHTML', false, html);
    }

    /**
     * paste a plain text when the caret is in a code tag.
     */
    public onPaste(e) {
        if (e.target.nodeName == 'CODE') {
            e.preventDefault();
            let text = (e.originalEvent || e).clipboardData.getData('text/plain');
            document.execCommand("insertHTML", false, this.encodeHtml(text));
        }
    }

    public handleKeyboardShortcuts() {
        this.keydownListener = this.renderer.listen('document', 'keydown', (e) => {
            if ((window.navigator.platform.match("Mac") ? e.metaKey : e.ctrlKey) && e.key.toLowerCase() == 's') {
                e.preventDefault();
                this.save$.emit(this._html);
            }
        });
    }

    public focusEditor() {
        this.htmlEditor.element.nativeElement.focus();
    }

    public openTemplateVariableHelper() {
        if (!this.isActive) {
            return;
        }
        this.editorService.saveSelection();
        this.modalOpen = true;
        this.modal.openModal('OutputTemplatesVariableHelper', null, this.viewContainerRef.injector)
            .pipe(take(1))
            .subscribe(modal => {
                modal.instance.response
                    .pipe(take(1))
                    .subscribe(text => {
                        this.focusEditor();
                        this.editorService.restoreSelection();
                        this._document.execCommand('insertText', false, '{' + text + '}');
                        this.modalOpen = false;
                    });
            });
    }

    /**
     * open the text snippet picker and insert the compiled snippet html at the cursor, appended to the text when the cursor is not in the editor
     */
    public openTextSnippetModal(): void {
        // without a cursor in the text, e.g. before the editor was clicked into, the snippet is appended
        this.activateEditor();
        if (!this.isCursorInEditor()) this.placeCursorAtEnd();

        const moduleFilter = this.metadata.getComponentConfig('SystemHtmlEditor', 'TextSnippets')?.textSnippetsModuleFilter;

        this.editorService.saveSelection();
        this.modalOpen = true;
        this.helper.addTextSnippet('HTML', moduleFilter, this.modal, this.model, this.viewContainerRef.injector).subscribe({
            next: snippet => {
                this.modalOpen = false;
                if (snippet === undefined) return;

                this.focusEditor();
                this.editorService.restoreSelection();
                this._document.execCommand('insertHTML', false, snippet);
            },
            error: () => {
                this.model.toast.sendToast('ERR_FAILED_TO_EXECUTE', 'error');
                this.modalOpen = false;
            }
        });
    }


    public getHtmlFromSelection() {
        let range;
        let userSelection = window.getSelection();
        // Get the range:
        if (userSelection.getRangeAt) range = userSelection.getRangeAt(0);
        else {
            range = document.createRange();
            range.setStart(userSelection.anchorNode, userSelection.anchorOffset);
            range.setEnd(userSelection.focusNode, userSelection.focusOffset);
        }
        // And the HTML:
        let clonedSelection = range.cloneContents();
        let div = document.createElement('div');
        div.appendChild(clonedSelection);
        return div.innerHTML;
    }

    public speechRecognitionStart() {
        this.modal.openModal('SpeechRecognition', false).subscribe(modal => {
            modal.instance.textfield = this.htmlEditor;
            modal.instance.typeOfField = 'html';
            modal.instance.divElementValue.subscribe({
                next: (newHtml) => {
                    this._html = newHtml;

                    // set the model value
                    if (typeof this.onChange === 'function') {
                        this.onChange(newHtml);
                    }

                    // set the value to the editor
                    this.renderer.setProperty(this.htmlEditor.element.nativeElement, 'innerHTML', this._html);
                }
            })
        });
    }

}
