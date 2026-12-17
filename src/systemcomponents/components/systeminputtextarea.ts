/**
 * @module WorkbenchModule
 */
import {
  ChangeDetectorRef, Component, ElementRef, forwardRef, Input, OnDestroy, viewChild,
  ChangeDetectionStrategy
} from '@angular/core';
import {ControlValueAccessor, NG_VALUE_ACCESSOR} from "@angular/forms";
import {language} from "../../services/language.service";

/** @ignore */
declare var window: any;

@Component({
    selector: 'system-input-textarea',
    templateUrl: '../templates/systeminputtextarea.html',
    styles: [
        `.slds-textarea.recording {
            animation: systemInputTextareaRecordingGlow 1.4s ease-in-out infinite;
            border-color: transparent;
        }

        @keyframes systemInputTextareaRecordingGlow {
            0%, 100% {
                box-shadow: 0 0 2px 1px rgba(255, 0, 0, .35);
            }
            50% {
                box-shadow: 0 0 7px 2px rgba(255, 0, 0, .75);
            }
        }`
    ],
    providers: [
        {
            provide: NG_VALUE_ACCESSOR,
            useExisting: forwardRef(() => SystemInputTextArea),
            multi: true
        }
    ],
    changeDetection: ChangeDetectionStrategy.Eager,
    standalone: false
})
export class SystemInputTextArea implements ControlValueAccessor, OnDestroy {

    /**
     * for the value accessor
     */
    public onChange: (value: string) => void;
    public onTouched: () => void;

    /**
     * the internal value
     * @private
     */
    public _value: string;

    /**
     * optionally set disabled
     * @private
     */
    @Input() public disabled: boolean = false;

    /**
     * the placeholder string
     * @private
     */
    @Input() public placeholder: string;

    /**
     * the max length attribute
     * @private
     */
    @Input() public maxlength: number;

    /**
     * the number of visible text lines
     */
    @Input() public rows: number = 3;

    /**
     * additional classes to apply to the native textarea, alongside the fixed slds-textarea one
     */
    @Input() public textareaClass: string = '';

    /**
     * additional inline styles to apply to the native textarea, e.g. for dynamic auto-height
     */
    @Input() public textareaStyle: {[klass: string]: any} = {};

    /**
     * Enable the clear button.
     */
    @Input() public showClear = false;

    /**
     * set to false to hide the speech recognition button, e.g. when embedding this component
     * in a context that already offers its own dictation entry point
     */
    @Input() public speechRecognition: boolean = true;

    /**
     * set to enable spoken punctuation/formatting commands (e.g. "comma", "new paragraph")
     * being converted to their punctuation/formatting during speech recognition; disabled by
     * default so raw dictated text isn't unexpectedly rewritten
     */
    @Input('system-input-textarea-punctuation-enabled') public punctuationEnabled: boolean = false;

    @Input('trim') public set _trimInput( flag: boolean ) {
        this.trimInput = flag ? 'blur' : false;
    }
    public trimInput: 'blur'|boolean = false;

    /**
     * set to true to display the input with an error class
     */
    @Input() public haserror: boolean = false;

    /**
     * reference to the native textarea element, used to move keyboard focus into it imperatively
     * and as the target for the speech recognition insertion point
     */
    private textInput = viewChild<ElementRef>('textInput');

    /**
     * true while the native speech recognition is actively listening
     */
    public recognizing: boolean = false;

    /**
     * the active native speech recognition instance
     */
    private recognition: any;

    /**
     * label keys for the spoken punctuation/formatting commands, each paired with the
     * punctuation/formatting it's replaced with; the label's translation is expected to hold
     * a comma-separated list of the words/phrases recognized for that command in the current
     * language (e.g. "neuer absatz,absatz,neue zeile" for LBL_VOICECOMMAND_NEW_PARAGRAPH/de_DE)
     */
    private readonly voiceCommandLabels: [string, string][] = [
        ['LBL_VOICECOMMAND_NEW_PARAGRAPH', '\n\n'],
        ['LBL_VOICECOMMAND_PERIOD', '.'],
        ['LBL_VOICECOMMAND_COMMA', ','],
        ['LBL_VOICECOMMAND_QUESTION_MARK', '?'],
        ['LBL_VOICECOMMAND_EXCLAMATION_MARK', '!'],
        ['LBL_VOICECOMMAND_COLON', ':'],
        ['LBL_VOICECOMMAND_SEMICOLON', ';'],
        ['LBL_VOICECOMMAND_HYPHEN', '-'],
        ['LBL_VOICECOMMAND_OPEN_PARENTHESIS', '('],
        ['LBL_VOICECOMMAND_CLOSE_PARENTHESIS', ')'],
        ['LBL_VOICECOMMAND_QUOTATION_MARK', '"'],
    ];

    constructor( private elementRef: ElementRef, private language: language, private cdRef: ChangeDetectorRef ) { }

    /**
     * builds the active voice command patterns from the translated labels, for the language
     * speech recognition is currently running in
     */
    private buildVoiceCommands(): [RegExp, string][] {
        return this.voiceCommandLabels
            .map(([labelKey, replacement]): [RegExp, string] => {
                const words = (this.language.getLabel(labelKey) || '')
                    .split(',')
                    .map(word => word.trim())
                    .filter(word => word.length > 0)
                    .map(word => word.replace(/[.*+?^${}()|[\]\\]/g, '\\$&'));

                return words.length ? [new RegExp(`\\b(${words.join('|')})\\b`, 'gi'), replacement] : null;
            })
            .filter((entry): entry is [RegExp, string] => entry !== null);
    }

    /**
     * focuses the native textarea element, e.g. with {preventScroll: true} so the page does not scroll to it
     * @param options
     * @param caretAt where to leave the cursor, wherever the field was last left where not given
     * @param options
     */
    public focus(options?: FocusOptions, caretAt?: number): void {
        const textarea: HTMLTextAreaElement = this.textInput()?.nativeElement;

        if (!textarea) return;

        textarea.focus(options);

        // where the caller says where the cursor belongs, it goes there rather than wherever the
        // field was last left: text written into the middle of a line is carried on from its end
        if (caretAt !== undefined) textarea.setSelectionRange(caretAt, caretAt);
    }

    /**
     * replaces spoken punctuation/formatting commands with the punctuation/formatting they
     * name, then normalizes spacing around punctuation and capitalizes the start of new
     * sentences
     */
    private applyPunctuation(text: string, voiceCommands: [RegExp, string][]): string {
        let t = text;
        for (const [re, rep] of voiceCommands) t = t.replace(re, rep);

        return t
            .replace(/\s+([.,;:!?)])/g, '$1')
            .replace(/([.,;:!?])(?=\S)/g, '$1 ')
            .replace(/\(\s+/g, '(')
            .replace(/[ \t]{2,}/g, ' ')
            .replace(/([.!?]\s+|\n\n)(\p{Ll})/gu, (m, p, c) => p + c.toUpperCase())
            .trim();
    }

    get value() {
        return this._value;
    }

    set value(value) {
        if (value != this._value) {
            this._value = value;
            this.onChange(value);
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
        this._value = value;
    }

    public emitBlur() {
        this.elementRef.nativeElement.dispatchEvent(new Event('blur',{bubbles: true}));
    }

    /**
     * re-dispatches the native textarea's focus event on this component's own host element, the
     * same way emitBlur() does for blur, so a parent template can bind (focus) directly on the
     * <system-input-textarea> tag - plain 'focus' events do not bubble, so without this the inner
     * textarea's focus would never reach a listener on the host
     */
    public emitFocus() {
        this.elementRef.nativeElement.dispatchEvent(new Event('focus',{bubbles: true}));
    }

    /**
     * Show the clear button or not.
     */
    public showClearButton() {
        return !this.disabled && this.showClear && this.value;
    }

    /**
     * whether the browser natively supports speech recognition, and the feature isn't disabled
     */
    get speechRecognitionSupported(): boolean {
        return this.speechRecognition && !!(window.SpeechRecognition || window.webkitSpeechRecognition);
    }

    /**
     * starts native browser speech recognition, inserting the recognized text at the caret
     * position (splitting the existing value into the parts before/after the caret, the same
     * way the SpeechRecognition component does it)
     */
    public startSpeechRecognition(): void {
        if (this.recognizing || this.disabled || !this.speechRecognitionSupported) return;

        const textarea: HTMLTextAreaElement = this.textInput()?.nativeElement;
        if (!textarea) return;

        const selectionStart = textarea.selectionStart ?? (this.value?.length || 0);
        const selectionEnd = textarea.selectionEnd ?? selectionStart;
        const currentValue = this.value || '';

        const part1 = currentValue.substring(0, selectionStart);
        const part2 = currentValue.substring(selectionEnd);

        let finalText = '';
        const voiceCommands = this.punctuationEnabled ? this.buildVoiceCommands() : [];

        // same language resolution logic as the SpeechRecognition component
        const availableLanguages = this.language.getAvialableLanguages();
        const languages = availableLanguages.map(lang => ({
            id: lang.language,
            name: lang.display_label || lang.text
        }));
        const selectedLanguage = languages.findIndex(lang => lang.id === this.language.currentlanguage);

        this.recognition = new (window.SpeechRecognition || window.webkitSpeechRecognition)();

        this.recognition.continuous = true;
        this.recognition.lang = (languages[selectedLanguage]?.id || this.language.currentlanguage).replace('_', '-');
        this.recognition.interimResults = true;
        this.recognition.maxAlternatives = 1;

        this.recognition.onresult = (event: any) => {
            let interim = '';

            for (let i = event.resultIndex; i < event.results.length; i++) {
                const transcript = event.results[i][0].transcript;
                if (event.results[i].isFinal) {
                    finalText += this.punctuationEnabled ? this.applyPunctuation(transcript, voiceCommands) + ' ' : transcript;
                } else {
                    interim += transcript;
                }
            }

            this.value = part1 + finalText + interim + part2;

            const caretPosition = (part1 + finalText + interim).length;
            requestAnimationFrame(() => {
                textarea.selectionStart = textarea.selectionEnd = caretPosition;
            });

            this.cdRef.detectChanges();
        };

        this.recognition.onerror = () => {
            this.recognizing = false;
            this.cdRef.detectChanges();
        };

        this.recognition.onend = () => {
            this.recognizing = false;
            this.cdRef.detectChanges();
        };

        this.recognizing = true;
        this.recognition.start();

        // move focus back to the textarea so the mic/stop button doesn't stay focused
        this.focus();
    }

    /**
     * stops a running speech recognition when the textarea loses the focus and passes the blur on to the host
     */
    public onTextareaBlur(): void {
        if (this.recognizing) {
            this.recognition?.stop();
            this.recognizing = false;
        }

        this.emitBlur();
    }

    /**
     * stops the active speech recognition
     */
    public stopSpeechRecognition(): void {
        this.recognition?.stop();
        this.recognizing = false;

        // move focus back to the textarea so the mic/stop button doesn't stay focused
        this.focus();
    }

    /**
     * stops any active speech recognition when the component is destroyed, detaching its
     * event handlers first so none of them can fire (and touch a destroyed view) afterwards
     */
    public ngOnDestroy(): void {
        if (!this.recognition) return;

        this.recognition.onresult = null;
        this.recognition.onerror = null;
        this.recognition.onend = null;
        this.recognition.abort();
        this.recognition = null;
        this.recognizing = false;
    }

}
