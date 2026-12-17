/**
 * @module SystemComponents
 */

// from https://github.com/kolkov/angular-editor
import {
  afterNextRender, ApplicationRef, booleanAttribute, DestroyRef,
  Component, createComponent, effect,
  ElementRef,
  EventEmitter,
  forwardRef,
  Inject, Injector, input,
  Input, InputSignalWithTransform,
  NgZone,
  OnDestroy,
  OnInit,
  Optional,
  Output,
  Renderer2,
  ViewChild,
  ViewContainerRef,
  DOCUMENT,
  ChangeDetectionStrategy,
  signal,
  WritableSignal
} from '@angular/core';

import {ControlValueAccessor, NG_VALUE_ACCESSOR} from "@angular/forms";

import {modal} from "../../services/modal.service";
import {systemrichtextservice} from "../services/systemrichtext.service";
import {language} from "../../services/language.service";
import {metadata} from "../../services/metadata.service";
import {model} from '../../services/model.service';
import {helper} from '../../services/helper.service';
import {DomSanitizer} from "@angular/platform-browser";
import {configurationService} from "../../services/configuration.service";
import {SystemCKEditor, SystemCKEditorMentionCustomization} from "./systemckeditor";
import {HeadingOption, MatcherObjectPattern, MentionFeedItem} from "ckeditor5";
import {fts} from "../../services/fts.service";
import {SystemRichTextEditorMentionDropdown} from "./systemrichtexteditormentiondropdown";
import {SystemGenerativeAIPromptModal} from "./systemgenerativeaipromptmodal";
import {RichTextToolbarGroupI} from "../interfaces/systemcomponents.interfaces";
import {SystemDropdownTriggerDirective} from "../../directives/directives/systemdropdowntrigger";


@Component({
    selector: "system-richtext-editor",
    templateUrl: "../templates/systemrichtexteditor.html",
    providers: [
        {
            provide: NG_VALUE_ACCESSOR,
            useExisting: forwardRef(() => SystemRichTextEditor),
            multi: true
        }, systemrichtextservice
    ],
    changeDetection: ChangeDetectionStrategy.Eager,
    standalone: false
})
export class SystemRichTextEditor implements OnInit, OnDestroy, ControlValueAccessor {

    /**
     * the editor container
     */
    @ViewChild('ckEditor', {read: ViewContainerRef, static: true}) public ckEditor: ViewContainerRef;

    /**
     * sets if the component is loading and a spinner is rendered
     */
    public isLoading: boolean = false;

    /**
     * set to true to have all options
     */
    @Input() public extendedmode: boolean = true;

    /**
     * display the editor in read only mode
     * @private
     */
    @Input() public readOnly: boolean = false;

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
     * the id of the stylesheet to apply
     * @private
     */
    @Input() private stylesheetId: string;
    /**
     * if true, hide the border in view mode
     */
    public disableReadonlyBorder: InputSignalWithTransform<boolean, unknown> = input(false, {transform: booleanAttribute});

    /**
     * shows the toolbar while read only, with all its tools disabled
     */
    public readOnlyToolbar = input<boolean>(false);

    /**
     * true to offer a save button in the toolbar that emits save$
     */
    public showSave = input<boolean>(false);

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

    // for the value accessor
    public onChange: (value: string) => void;
    public onTouched: () => void;
    public _html: string = '';

    public isActive: boolean = false;
    public isShow: boolean = false;
    public clickListener: any;
    public keydownListener: any;
    public modalOpen: boolean = false;
    public isExpanded: boolean = false;
    public selectedColumn: number;
    public selectedRow: number;

    public block: string = 'default';
    public fontName: string = 'Tilium Web';
    public fontSize: string = '5';
    public tagMap = {
        BLOCKQUOTE: "indent",
        A: "link"
    };

    @Output() public save$: EventEmitter<string> = new EventEmitter<string>();
    /**
     * stores the heading options
     */
    public readonly headings = [
        { model: 'paragraph', view: 'p', title: 'Paragraph', class: 'ck-heading_paragraph' },
        { model: 'heading1', view: 'h1', title: 'Heading 1', class: 'ck-heading_heading1' },
        { model: 'heading2', view: 'h2', title: 'Heading 2', class: 'ck-heading_heading2' },
        { model: 'heading3', view: 'h3', title: 'Heading 3', class: 'ck-heading_heading3' },
        { model: 'heading4', view: 'h4', title: 'Heading 4', class: 'ck-heading_heading4' },
        { model: 'heading5', view: 'h5', title: 'Heading 5', class: 'ck-heading_heading5' },
        { model: 'heading6', view: 'h6', title: 'Heading 6', class: 'ck-heading_heading6' }
    ];

    /**
     * the action groups of the toolbar in their order
     */
    public toolbarGroups: WritableSignal<RichTextToolbarGroupI[]> = signal<RichTextToolbarGroupI[]>([]);

    /**
     * the active state of the editor commands at the cursor, marks the matching toolbar actions
     */
    public activeCommands: WritableSignal<Record<string, boolean>> = signal<Record<string, boolean>>({});

    constructor(public modal: modal,
                public renderer: Renderer2,
                public metadata: metadata,
                public editorService: systemrichtextservice,
                @Inject(DOCUMENT) public _document: any,
                public elementRef: ElementRef,
                public language: language,
                private zone: NgZone,
                private sanitizer: DomSanitizer,
                public viewContainerRef: ViewContainerRef,
                public configurationService: configurationService,
                @Optional() public model: model,
                private appRef: ApplicationRef,
                private fts: fts,
                public helper: helper,
                private injector: Injector) {
    }

    get expandIcon() {
        return this.isExpanded ? 'contract_alt' : 'expand_alt';
    }

    /**
     * returns the inner height .. and if not set sets it to a default of 250
     * innerheight value comes from height fielconfig value. MIght be entered with px.
     * Check an d remove if necessary
     */
    get innerHeight() {
        if (this.innerheight && this.innerheight.indexOf('px') > -1) {
            return this.innerheight.substring(0, this.innerheight.indexOf('px'));
        }
        return this.innerheight ? this.innerheight : '250';
    }

    get richTextStyle() {
        return this.isExpanded ? {
            height: '100vh',
            resize: 'none',
            position: 'fixed',
            'z-index': 9999,
            border: this.readOnly && this.disableReadonlyBorder() ? 'none' : undefined
        } : {
            // a plain number (or px) is the height of the text area, any other css length (%, calc(), vh) the height of the whole editor
            height: /^\d+$/.test(this.innerHeight) ? (+this.innerHeight + (this.readOnly ? 0 : 50)) + 'px' : this.innerheight,
            resize: this.resizeable ? 'vertical' : 'none',
            border: this.readOnly && this.disableReadonlyBorder() ? 'none' : undefined
        };
    }

    /**
     * holds a reference to the ckeditor
     * @private
     */
    public editor: {
        execute: (command: string, params?: any) => void,
        setData: (data: string) => void,
        getData: (options?: {skipListItemIds?: boolean}) => string,
        model: any,
        commands: {get: (command: string) => any},
        data: any,
        ui: any,
        editing: any,
        enableReadOnlyMode: (val: string) => void
    };

    public customStyleDefinitions: { id: string, display: string, classes: string[], element: string }[] = [];

    public ngOnInit() {

        this.loadCustomStyleDefinitions();
        this.toolbarGroups.set(this.buildToolbarGroups());

        // ckeditor only starts on an element that is attached to the document, a view rendered detached is attached later
        afterNextRender(() => SystemCKEditor.whenAttached(this.ckEditor.element.nativeElement, this.injector.get(DestroyRef)).then(() => this.zone.runOutsideAngular(() => {

            SystemCKEditor.create(this.ckEditor.element.nativeElement, {
                removePlugins: ['Markdown', 'Title'],
                extraPlugins: [SystemCKEditorMentionCustomization],
                heading: {
                    options: this.headings as HeadingOption[]
                },
                mention: {
                    feeds: [
                        {
                            marker: '@',
                            feed: (term: string) => this.getMentionItems(term) as Promise<MentionFeedItem[]>,
                            minimumCharacters: 2,
                            itemRenderer: item => this.customMentionRenderer(item)
                        }
                    ]
                },
                style: {
                    definitions: this.customStyleDefinitions.map(s => ({
                        name: s.id,
                        element: s.element,
                        classes: s.classes
                    }))
                },
                image: {
                    styles: {
                        options: ['alignCenter', 'alignLeft', 'alignRight']
                    },
                    resizeOptions: [
                        {
                            name: 'resizeImage:original',
                            label: 'Original size',
                            value: null
                        },
                        {
                            name: 'resizeImage:50',
                            label: '50%',
                            value: '50'
                        },
                        {
                            name: 'resizeImage:75',
                            label: '75%',
                            value: '75'
                        }
                    ],
                    toolbar: [ // 'toggleImageCaption'
                        'imageTextAlternative', '|',
                        'imageStyle:inline', 'imageStyle:wrapText', 'imageStyle:breakText', 'imageStyle:side', '|',
                        'resizeImage'
                    ]
                },
                toolbar: [],
                htmlSupport: {
                    allow: this.generateHtmlTagsAllowAttributes(['a', 'div', 'img', 'span', 'table', 'p', 'h1', 'h2', 'h3', 'h4', 'input', 'fieldset', 'button', 'label', 'textarea', 'select', 'option', 'optgroup'])
                    // hr
                },
                autosave: {
                    save: (editor) => {
                        this.onChange(editor.getData({skipListItemIds: true}));
                        return Promise.resolve();
                    }
                },
            }).then(res => {
                this.editor = res;
                if (this.readOnly) {
                    this.editor.enableReadOnlyMode('efsjeflksjefloikjse');
                }
                this.editor.editing.view.change(writer => {
                    writer.setStyle('height', '100%', this.editor.editing.view.document.getRoot());
                });

                this.setData(this._html);

                // the toolbar shows the commands active at the cursor
                this.editor.ui.on('update', () => this.updateActiveCommands());
            });
        })), {injector: this.injector});
        this.handleKeyboardShortcuts();
    }

    /**
     * set editor data
     * @param data
     * @private
     */
    private setData(data) {
        this.editor.setData(data);
        this.syncCustomStyles();
    }

    /**
     * sync the custom styles with the editor model after setData
     * @private
     */
    private syncCustomStyles() {

        this.editor.model.change(writer => {

            const elements = this.editor.model.createRangeIn(this.editor.model.document.getRoot()).getItems();

            for (const element of elements) {

                if (!element.is('element')) continue;

                const htmlAttrs = element.getAttribute('htmlAttributes') || {};
                const currentClasses = htmlAttrs.classes ? [...htmlAttrs.classes] : [];

                // Get the "raw" class string
                const rawClassString = htmlAttrs.attributes?.class || '';

                let hasChanged = false;

                this.customStyleDefinitions.forEach(def => {

                    const modelElementName = this.headings.find(h => h.view == def.element)?.model ?? def.element;

                    if (element.name === modelElementName) {
                        def.classes.forEach(cls => {
                            // If the class is hidden in the raw string but not in the classes array
                            if (rawClassString.includes(cls) && !currentClasses.includes(cls)) {
                                currentClasses.push(cls);
                                hasChanged = true;
                            }
                        });
                    }
                });

                if (hasChanged) {
                    htmlAttrs.attributes.class = undefined;
                    writer.setAttribute('htmlAttributes', {...htmlAttrs, classes: currentClasses }, element);
                }
            }
        });
    }

    /**
     * search fts modules that enable mention search and get the results
     * @param queryText
     * @private
     */
    private getMentionItems( queryText ) {
        return new Promise( (resolve, reject) => {
            const mentionModules = this.metadata.getMentionSearchModules();

            if (mentionModules.length == 0) {
                return resolve([]);
            }

            this.fts.searchByModules({searchterm: queryText, modules: mentionModules}).subscribe({
                next: () => {
                    let items = [];
                    this.fts.moduleSearchresults.forEach(m => {
                        items = items.concat(m.data.hits.map(e => ({
                            id: `@${e._source.summary_text}`,
                            beanId: e._source.id,
                            name: e._source.summary_text,
                            module: m.module,
                            link: 'javascript:void(0)'
                        })))
                    });

                    resolve(items);
                },
                error: () => reject([])
            });
        });
    }

    /**
     * custom mention list item renderer function
     * @param item
     * @private
     */
    private customMentionRenderer( item ) {
        const itemElement = document.createElement( 'div' );

        // render the mention dropdown component to use its template
        const mentionDropdown = createComponent(SystemRichTextEditorMentionDropdown, {
            environmentInjector: this.appRef.injector,
            hostElement: itemElement
        });

        mentionDropdown.instance.name = item.name;
        mentionDropdown.instance.module = item.module;

        // apply the changes to the list component view
        mentionDropdown.changeDetectorRef.detectChanges();

        // destroy the component immediately to prevent memory leak
        mentionDropdown.destroy();

        return itemElement;
    }
    /**
     * load custom style definitions
     * @private
     */
    private loadCustomStyleDefinitions() {
        if (this.stylesheetId) {
            this.metadata.getHtmlFormats(this.stylesheetId).forEach(format => {
                this.customStyleDefinitions.push({
                    display: format.name,
                    id: format.id,
                    classes: format.classes ? format.classes.trim().split(/\s+/) : [],
                    element: format.block ? format.block : (format.inline ? format.inline : '')
                })
            });
        }
    }

    /**
     * generate html tags allow spice custom attribute
     * @param tags
     * @protected
     */
    protected generateHtmlTagsAllowAttributes(tags: string[]): MatcherObjectPattern[] {
        return tags.map(tag => {

            return {
                name: tag,
                attributes: {
                    'data-trackinglink': true,
                    'data-marketingaction': true,
                    'data-emailaction': true,
                    'data-spicefor': true,
                    'data-spiceif': true,
                    'data-spicefor-first': true,
                    'data-spicefor-last': true,
                    'data-spicefor-inner': true,
                    'data-spicefor-even': true,
                    'data-spicefor-odd': true,
                    'data-spicetemplate': true,
                    'data-signature': true,
                    'data-spice-reply-quote': true,
                    'data-spice-temp-quote': true,
                    'class': true,
                    'style': true,
                    'value': true,
                    'type': true,
                    'id': true,
                    'name': true,
                    'for': true,
                    'checked': true,
                    'selected': true,
                    'size': true,
                    'autocomplete': true,
                    'autofocus': true,
                    'placeholder': true,
                    'max': true,
                    'maxlength': true,
                    'min': true,
                    'minlength': true,
                    'multiple': true,
                    'required': true,
                    'disabled': true,
                    'form': true,
                    'step': true,
                    'readonly': true,
                    'cols': true,
                    'rows': true,
                    'wrap': true,
                    'label': true,
                    'width': true,
                    'height': true
                }
            }
        });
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
        if (this.editor) {
            this.setData(value);
        }
    }

    /**
     * Executed command from editor header buttons
     * @param command string from triggerCommand
     */
    public executeCommand(command: string) {

        if (!this.isActive || !command) return;

        this.editor.execute(command);
    }

    /**
     * toggle fullscreen
     */
    public toggleFullscreen() {
        this.isExpanded = !this.isExpanded;
        this.toolbarGroups.set(this.buildToolbarGroups());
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
                {icon: 'richtextbulletedlist', label: 'LBL_BULLETED_LIST', activeCommand: 'bulletedList', execute: () => this.executeCommand('bulletedList')},
                {icon: 'richtextnumberedlist', label: 'LBL_NUMBERED_LIST', activeCommand: 'numberedList', execute: () => this.executeCommand('numberedList')},
                {icon: 'table', label: 'LBL_TABLE', activeCommand: 'insertTable', execute: () => this.openTable()}
            ]},
            {id: 'indent', items: [
                {icon: 'richtextindent', label: 'LBL_TEXT_INDENT', activeCommand: 'indentBlock', execute: () => this.executeCommand('indent')},
                {icon: 'richtextoutdent', label: 'LBL_TEXT_OUTDENT', activeCommand: 'outdentBlock', execute: () => this.executeCommand('outdent')}
            ]},
            {id: 'align', items: [
                {icon: 'left_align_text', label: 'LBL_LEFT_ALIGN', activeCommand: 'justifyLeft', execute: () => this.alignment('left')},
                {icon: 'center_align_text', label: 'LBL_CENTER_ALIGN', activeCommand: 'justifyCenter', execute: () => this.alignment('center')},
                {icon: 'right_align_text', label: 'LBL_RIGHT_ALIGN', activeCommand: 'justifyRight', execute: () => this.alignment('right')},
                {icon: 'justify_text', label: 'LBL_ALIGN_TEXT', activeCommand: 'justifyFull', execute: () => this.alignment('justify')}
            ]},
            {id: 'link', items: [
                {icon: 'link', label: 'LBL_LINK', execute: () => this.insertLink()},
                {icon: 'remove_link', label: 'LBL_REMOVE_LINK', execute: () => this.executeCommand('unlink')}
            ]}
        );

        if (this.extendedmode) {
            groups.push({id: 'media', items: [
                {icon: 'image', label: 'LBL_NEW_IMAGE', execute: () => this.insertImage()},
                ...(this.useMedialFile ? [{icon: 'ad_set', label: 'LBL_NEW_IMAGE', execute: () => this.openMediaFilePicker()}] : []),
                {icon: 'snippet', label: 'LBL_ADD_CODE_SNIPPET', execute: () => this.addCodeSnippet()}
            ]});
        }

        const insertItems: RichTextToolbarGroupI['items'] = [
            ...(this.displayTemplateVariableHelper ? [{icon: 'variable', label: 'LBL_TEMPLATE_VARIABLE_HELPER', execute: () => this.openTemplateVariableHelper()}] : []),
            ...(this.displayTextSnippet ? [{icon: 'quick_text', label: 'LBL_INSERT_TEXT_SNIPPET', execute: () => this.openTextSnippetModal()}] : [])
        ];
        if (insertItems.length > 0) groups.push({id: 'insert', items: insertItems});

        groups.push(
            {id: 'assist', items: [
                {icon: 'unmuted', label: 'LBL_SPEECH_RECOGNITION', execute: () => this.speechRecognitionStart()},
                ...(this.configurationService.getCapabilityConfig('generative_ai')?.isActive ? [{icon: 'ai_app', label: 'LBL_AI_PROMPT', execute: () => this.openAIPrompt()}] : [])
            ]},
            {id: 'clear', items: [{icon: 'remove_formatting', label: 'LBL_REMOVE_FORMATTING', execute: () => this.executeCommand('removeFormat')}]},
            {id: 'expand', items: [{icon: this.expandIcon, label: 'LBL_EXPAND', execute: () => this.toggleFullscreen()}]}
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
     *
     * execute headings
     */
    public heading(command: string) {
        this.editor.execute('heading', {value: command});
    }

    /**
     *
     * execute custom style
     */
    public applyCustomStyle(name: string) {
        if (name) this.editor.execute('style', {styleName: name});
    }

    /**
     *
     *  table modal
     */
    public openTable() {
        this.isShow = !this.isShow;
        this.selectedColumn = this.selectedRow = 0;
    }

    /**
     *
     * selecting row and column
     */
    public selectTable(row, column) {
        this.selectedColumn = column;
        this.selectedRow = row;
    }

    /**
     * inserting table
     */
    public insertTable() {
        this.editor.execute('insertTable', {rows: this.selectedRow, columns: this.selectedColumn})
        this.isShow = false;
    }

    public cancelTable() {
        this.isShow = false;
    }

    /**
     *
     * execute alignment
     */
    public alignment(command: string) {
        this.editor.execute('alignment', {value: command});
    }

    /**
     *  focus the text area when the editor is focussed
     */
    public onEditorClick(e) {
        this.activate();
        SystemDropdownTriggerDirective.handleStoppedClick(e);
        e.stopPropagation();
    }

    /**
     * makes the editor active, on mousedown already so a toolbar or menu item clicked first acts on it, and inactive again on a click outside of it
     */
    public activate(): void {
        if (this.isActive) return;

        this.isActive = true;
        this.clickListener = this.renderer.listen('document', 'click', (event) => this.onDocumentClick(event));
    }

    public onDocumentClick(event: MouseEvent) {
        if (!this.modalOpen && !this.elementRef.nativeElement.contains(event.target)) {
            this.isActive = false;
            this.clickListener();
        }
    }

    /**
     * handle inserting image from media file if active or from url directly
     */
    public insertImage() {
        this.modal.input(this.language.getLabel('LBL_IMAGE_LINK', this.language.getLabel('LBL_IMAGE')))
            .subscribe(url => {
                if (!url) return;
                this.editor.execute('insertImage', {source: [{src: url}]});
            });
    }

    public openMediaFilePicker() {

        this.modalOpen = true;
        this.modal.openModal('MediaFilePicker')
            .subscribe(componentRef => {
                componentRef.instance.answer.subscribe(image => {

                    if (!image) return;

                    const mediaFileConfig: {
                        public_url: string
                    } = this.configurationService.getCapabilityConfig('mediafiles');

                    if (image.upload) {
                        this.modal.openModal('MediaFileUploader').subscribe(uploadComponentRef => {
                            uploadComponentRef.instance.answer.subscribe(uploadimage => {
                                if (uploadimage) {
                                    this.editor.execute('insertImage', {source: [{src: mediaFileConfig.public_url + uploadimage}]});
                                }
                                this.modalOpen = false;
                            });
                        });
                    } else {
                        if (image.id) {
                            this.editor.execute('insertImage', {source: [{src: mediaFileConfig.public_url + image.id}]});
                        }
                        this.modalOpen = false;
                    }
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
     * Insert Link
     */
    public insertLink() {
        this.modal.input('', 'LBL_ADD_LINK')
            .subscribe(linkData => {
                if (!linkData) return;

                this.editor.execute('link', linkData);
            });
    }

    /**
     * @deprecated
     * add video
     */
    public addVideo() {

        if (!this.isActive) return;

        this.modal.input('', 'LBL_ADD_VIDEO')
            .subscribe((url: string) => {

                if (!url) return;

                this.editor.execute('mediaEmbed', url);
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

    /**
     * add code snippet
     */
    public addCodeSnippet(): void {

        if (!this.isActive) return;

        const options = [
            {value: 'plaintext', display: 'Plain text'},
            {value: 'c', display: 'C'},
            {value: 'cs', display: 'C#'},
            {value: 'cpp', display: 'C++'},
            {value: 'css', display: 'CSS'},
            {value: 'diff', display: 'Diff'},
            {value: 'html', display: 'HTML'},
            {value: 'java', display: 'Java'},
            {value: 'javascript', display: 'JavaScript'},
            {value: 'php', display: 'PHP'},
            {value: 'python', display: 'Python'},
            {value: 'ruby', display: 'Ruby'},
            {value: 'typescript', display: 'TypeScript'},
            {value: 'xml', display: 'XML'}
        ];

        this.modal.prompt('input', '', 'LBL_SELECT_LANGUAGE', 'shade', undefined, options, true).subscribe(res => {
            if (!res) return;
            this.editor.execute('codeBlock', {language: res, forceValue: true});
        })

        // todo check html
        // let value = this.encodeHtml(this.getSelectedText()) || '&nbsp;';
        // let html = `<br><pre style="background-color: #eee;border-radius: .2rem; border:1px solid #ccc; padding: .5rem"><code>${value}</code></pre><br>`;

    }

    public handleKeyboardShortcuts() {
        this.keydownListener = this.renderer.listen('document', 'keydown', (e) => {
            if ((window.navigator.platform.match("Mac") ? e.metaKey : e.ctrlKey) && e.key.toLowerCase() == 's') {
                e.preventDefault();
                this.save$.emit(this._html);
            }
        });
    }


    public openTemplateVariableHelper() {
        if (!this.isActive) return;
        this.modalOpen = true;

        this.helper.addTemplateVariables(this.modal, this.model, this.viewContainerRef.injector).subscribe({
            next: text => {
                this.modalOpen = false

                this.editor.model.change(writer => {
                    this.editor.model.insertContent(writer.createText(`{${text}}`));
                });

                this.isLoading = false
            },
            error: () => {
                this.model.toast.sendToast('ERR_FAILED_TO_EXECUTE', 'error');
                this.isLoading = false
            }
        })
    }

    /**
     * open the text snippet select modal and insert the parsed snippet html
     */
    public openTextSnippetModal() {
        if (!this.isActive) return;

        const moduleFilter = this.metadata.getComponentConfig('SystemRichTextEditor', 'TextSnippets')?.textSnippetsModuleFilter;

        this.isLoading = true;

        this.helper.addTextSnippet('HTML', moduleFilter, this.modal, this.model, this.viewContainerRef.injector).subscribe({
            next: snippet => {

                // res is undefined, if the modal was closed without something selected (and no snippet rendering was triggered)
                if (snippet) {
                    this.editor.model.change(writer => {
                        const viewFragment = this.editor.data.htmlProcessor.toView(snippet);
                        const modelFragment = this.editor.data.toModel(viewFragment);
                        this.editor.model.insertContent(modelFragment);
                    });
                }

                this.isLoading = false;
            },
            error: () => {
                this.model.toast.sendToast('ERR_FAILED_TO_EXECUTE', 'error');
                this.isLoading = false;
            },
        })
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

    /**
     * emit save event with the editor data
     */
    public save() {
        this.save$.emit(this.editor.getData({skipListItemIds: true}));
    }

    /**
     * holds the css content to be applied
     */
    public cssContent;

    /**
     * set the css content from the css input to be used in a link tag
     * @param val
     */
    @Input()
    set css(val) {

        if (!val) return;
        this.editorService.scopeEditorCss(val).then(url => this.cssContent = this.sanitizer.bypassSecurityTrustResourceUrl(url));
    }

    public speechRecognitionStart() {

        // extracting the text content from the ckEditor
        let currentEditorContent = this.editor.getData({skipListItemIds: true});
        let temporaryElement = document.createElement('div');
        temporaryElement.innerHTML = currentEditorContent;
        let editorTextContent = temporaryElement.textContent || temporaryElement.innerText || "";

        this.modal.openModal('SpeechRecognition', false).subscribe(modal => {
            modal.instance.textfield = this.ckEditor;
            modal.instance.typeOfField = 'richText';
            modal.instance.richTextEditorString = editorTextContent;
            modal.instance.divElementValue.subscribe({
                next: (newHtml) => {
                    this._html = newHtml;

                    // set the model value
                    if (typeof this.onChange === 'function') {
                        this.onChange(newHtml);
                    }

                    this.setData(newHtml);
                }
            })
        });
    }

    /**
     * open  the generative api prompt and insert the response in the content
     */
    public openAIPrompt() {

        this.modal.openStaticModal(SystemGenerativeAIPromptModal).subscribe(ref => {

            effect(() => {

                const response = ref.instance.confirmedResponse();

                if (!response) return;

                this.editor.model.change(writer => {
                    const viewFragment = this.editor.data.htmlProcessor.toView(response);
                    const modelFragment = this.editor.data.toModel(viewFragment);
                    this.editor.model.insertContent(modelFragment);
                });

            }, {injector: this.injector});
        });
    }
}
