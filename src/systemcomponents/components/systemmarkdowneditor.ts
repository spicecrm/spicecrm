/**
 * @module SystemComponents
 */
import {afterNextRender, AfterViewInit, Component, computed, DestroyRef, effect, ElementRef, inject, Injector, NgZone, OnDestroy, Signal, signal, viewChild} from '@angular/core';
import {takeUntilDestroyed} from '@angular/core/rxjs-interop';
import {Subject} from 'rxjs';
import {debounceTime, filter} from 'rxjs/operators';
import {ngModelProvider, SystemInputGeneric} from './systeminputgeneric';
import {language} from '../../services/language.service';
import {modal} from '../../services/modal.service';
import {CKEditorI, MarkdownEditorButtonI, MarkdownEditorHeadingI, RichTextToolbarGroupI} from '../interfaces/systemcomponents.interfaces';
import {SystemCKEditor} from './systemckeditor';
import {HeadingOption} from 'ckeditor5';


/**
 * ngModel two way binding component - wysiwyg editor that reads and writes markdown, built on ckeditor with its markdown plugin and a toolbar limited to formats markdown can hold
 */
@Component({
    selector: 'system-markdown-editor',
    templateUrl: '../templates/systemmarkdowneditor.html',
    providers: [ngModelProvider(SystemMarkdownEditor)],
    host: {
        'class': 'slds-grid slds-grid_vertical'
    },
    standalone: false
})
export class SystemMarkdownEditor extends SystemInputGeneric<string> implements AfterViewInit, OnDestroy {

    /**
     * the block formats offered in the heading select
     */
    public readonly headings: MarkdownEditorHeadingI[];

    /**
     * the toolbar button groups, each rendered as one slds button group
     */
    public readonly buttonGroups: MarkdownEditorButtonI[][] = [
        [
            {command: 'undo', icon: 'undo', label: 'LBL_UNDO'},
            {command: 'redo', icon: 'redo', label: 'LBL_REDO'},
        ],
        [
            {command: 'bold', icon: 'bold', label: 'LBL_BOLD'},
            {command: 'italic', icon: 'italic', label: 'LBL_ITALIC'},
            {command: 'strikethrough', icon: 'strikethrough', label: 'LBL_STRIKETHROUGH'},
            {command: 'code', icon: 'insert_tag_field', label: 'LBL_CODE'},
            {command: 'link', icon: 'link', label: 'LBL_LINK'},
        ],
        [
            {command: 'bulletedList', icon: 'richtextbulletedlist', label: 'LBL_BULLETED_LIST'},
            {command: 'numberedList', icon: 'richtextnumberedlist', label: 'LBL_NUMBERED_LIST'},
        ],
        [
            {command: 'blockQuote', icon: 'quotation_marks', label: 'LBL_BLOCKQUOTE'},
            {command: 'codeBlock', icon: 'snippet', label: 'LBL_CODE_BLOCK'},
            {command: 'insertTable', icon: 'table', label: 'LBL_TABLE', options: {rows: 3, columns: 3}},
            {command: 'horizontalLine', icon: 'dash', label: 'LBL_HORIZONTAL_LINE'},
        ],
    ];

    /**
     * the toolbar button groups as actions of the shared toolbar
     */
    public readonly toolbarGroups: RichTextToolbarGroupI[] = this.buttonGroups.map((buttons, index) => ({
        id: String(index),
        items: buttons.map(button => ({icon: button.icon, label: button.label, activeCommand: button.command, execute: () => this.executeCommand(button)}))
    }));

    /**
     * holds per command whether it applies to the current selection, used to highlight the toolbar buttons
     */
    public activeCommands = signal<Record<string, boolean>>({});

    /**
     * holds the block format of the current selection
     */
    public currentHeading = signal<string>('paragraph');

    /**
     * true once the ckeditor instance is created
     */
    public isReady = signal<boolean>(false);

    /**
     * true while the raw markdown is edited in the source editor instead of the wysiwyg editor
     */
    public isSourceMode = signal<boolean>(false);

    /**
     * true while the toolbar actions cannot be used: the editor is not ready, disabled or shows the source
     */
    public isToolbarDisabled: Signal<boolean> = computed(() => !this.isReady() || this.disabled() || this.isSourceMode());

    /**
     * the raw markdown shown in the source editor
     */
    public sourceMarkdown = signal<string>('');

    /**
     * reference to the element ckeditor is created on
     */
    private editorElement = viewChild.required<ElementRef<HTMLElement>>('editorElement');

    /**
     * the ckeditor instance
     */
    private editor: CKEditorI;

    /**
     * emits on every content change of the editor
     */
    private dataChange$ = new Subject<void>();

    /**
     * true after the component was destroyed, an editor created afterwards is destroyed right away
     */
    private isDestroyed: boolean = false;

    /**
     * the lock id the disabled state sets the editor read only with
     */
    private readonly readOnlyLockId: string = 'system-markdown-editor';

    /**
     * language service
     */
    private language = inject(language);

    /**
     * modal service
     */
    private modal = inject(modal);

    /**
     * angular zone, ckeditor runs outside of it
     */
    private zone = inject(NgZone);

    /**
     * ties the editor creation after the first render to the lifetime of the component
     */
    private injector = inject(Injector);

    /**
     * destroy reference of the component
     */
    private destroyRef = inject(DestroyRef);

    constructor() {
        super();
        this.headings = [
            {model: 'paragraph', view: 'p', title: this.language.getLabel('LBL_PARAGRAPH'), class: 'ck-heading_paragraph'},
            ...[1, 2, 3].map(level => ({model: `heading${level}`, view: `h${level}`, title: `${this.language.getLabel('LBL_HEADING')} ${level}`, class: `ck-heading_heading${level}`}))
        ];

        this.dataChange$.pipe(
            debounceTime(300),
            takeUntilDestroyed(this.destroyRef)
        ).subscribe(() => this.zone.run(() => this.syncValue()));

        effect(() => this.applyDisabled(this.disabled()));
    }

    /**
     * creates the ckeditor instance on the editor element
     */
    public ngAfterViewInit(): void {
        // ckeditor only starts on an element that is attached to the document, a view rendered detached is attached later
        afterNextRender(() => SystemCKEditor.whenAttached(this.editorElement().nativeElement, this.destroyRef).then(() => this.zone.runOutsideAngular(() => {
            SystemCKEditor.create(this.editorElement().nativeElement, {
                removePlugins: ['Title'],
                toolbar: [],
                heading: {options: this.headings as HeadingOption[]},
            }).then((editor: SystemCKEditor) => this.initializeEditor(editor as unknown as CKEditorI));
        })), {injector: this.injector});
    }

    /**
     * destroys the ckeditor instance
     */
    public ngOnDestroy(): void {
        this.isDestroyed = true;
        this.editor?.destroy();
    }

    /**
     * writes an incoming ngModel value into the value signal and the editor
     * @param val
     */
    public override writeValue(val: string): void {
        super.writeValue(val);
        this.sourceMarkdown.set(val ?? '');
        if (this.editor && this.editor.getData() !== (val ?? '')) {
            this.editor.setData(val ?? '');
        }
    }

    /**
     * returns the current markdown, emitting it through ngModel first if a change is still pending
     */
    public getMarkdown(): string {
        this.syncValue();
        return this.value() ?? '';
    }

    /**
     * switches between the wysiwyg and the source editor, the markdown edited in the source is loaded into the wysiwyg editor when switching back
     */
    public toggleSourceMode(): void {
        if (this.isSourceMode()) {
            this.editor.setData(this.sourceMarkdown());
            this.isSourceMode.set(false);
            this.editor.editing.view.focus();
        } else {
            this.syncValue();
            this.sourceMarkdown.set(this.value() ?? '');
            this.isSourceMode.set(true);
        }
    }

    /**
     * takes the markdown typed in the source editor and emits it through ngModel
     * @param markdown
     */
    public updateSourceMarkdown(markdown: string): void {
        this.sourceMarkdown.set(markdown);
        this.setValue(markdown);
    }

    /**
     * executes a toolbar command and returns the focus to the editor, the link command prompts for the url first
     * @param button
     */
    public executeCommand(button: MarkdownEditorButtonI): void {
        if (button.command == 'link') {
            this.editLink();
            return;
        }
        this.editor.execute(button.command, button.options);
        this.editor.editing.view.focus();
    }

    /**
     * turns the current block into the given heading or paragraph
     * @param model
     */
    public applyHeading(model: string): void {
        this.editor.execute(model == 'paragraph' ? 'paragraph' : 'heading', {value: model});
        this.editor.editing.view.focus();
    }

    /**
     * prompts for the link url of the selection, an empty url removes the link
     */
    private editLink(): void {
        const currentUrl = this.editor.commands.get('link')?.value;
        this.modal.prompt('input', this.language.getLabel('LBL_URL'), this.language.getLabel('LBL_LINK'), 'shade', typeof currentUrl == 'string' ? currentUrl : '').pipe(
            filter((url: string | false) => url !== false)
        ).subscribe((url: string) => {
            this.editor.execute(url ? 'link' : 'unlink', url || undefined);
            this.editor.editing.view.focus();
        });
    }

    /**
     * keeps the created editor, loads the current value into it and starts listening to its changes
     * @param editor
     */
    private initializeEditor(editor: CKEditorI): void {
        if (this.isDestroyed) {
            editor.destroy();
            return;
        }
        this.editor = editor;
        this.editor.setData(this.value() ?? '');
        // the editable fills the whole edit area so a click anywhere below the text places the caret
        this.editor.editing.view.change(writer => writer.setStyle('min-height', '100%', this.editor.editing.view.document.getRoot()));
        this.applyDisabled(this.disabled());

        this.editor.model.document.on('change:data', () => this.dataChange$.next());
        this.editor.model.document.on('change', () => this.updateCommandStates());
        this.editor.ui.focusTracker.on('change:isFocused', (event, name, isFocused) => {
            if (!isFocused) this.onTouched();
        });

        this.updateCommandStates();
        this.isReady.set(true);
    }

    /**
     * emits the editor markdown through ngModel if it differs from the current value
     */
    private syncValue(): void {
        if (!this.editor || this.isSourceMode()) return;
        const markdown = this.editor.getData();
        if (markdown !== (this.value() ?? '')) {
            this.setValue(markdown);
        }
    }

    /**
     * reads the state of the toolbar commands for the current selection
     */
    private updateCommandStates(): void {
        const states: Record<string, boolean> = {};
        for (const button of this.buttonGroups.flat()) {
            states[button.command] = !!this.editor.commands.get(button.command)?.value;
        }
        this.activeCommands.set(states);

        const heading = this.editor.commands.get('heading')?.value;
        this.currentHeading.set(typeof heading == 'string' ? heading : 'paragraph');
    }

    /**
     * makes the editor read only while the component is disabled
     * @param isDisabled
     */
    private applyDisabled(isDisabled: boolean): void {
        if (!this.editor) return;
        if (isDisabled) {
            this.editor.enableReadOnlyMode(this.readOnlyLockId);
        } else {
            this.editor.disableReadOnlyMode(this.readOnlyLockId);
        }
    }
}
