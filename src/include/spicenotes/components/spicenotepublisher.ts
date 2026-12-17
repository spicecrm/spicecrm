/**
 * @module ModuleSpiceNotes
 */
import {AfterViewInit, Component, computed, input, OnInit, output, Signal, signal, viewChild, WritableSignal} from '@angular/core';
import {SystemInputTextArea} from '../../../systemcomponents/components/systeminputtextarea';
import {SpiceNotePublishI} from '../interfaces/spicenotes.interfaces';

/**
 * the input a note, a comment or the change of either is written or dictated in, with the visibility for a note
 */
@Component({
    selector: 'spice-note-publisher',
    templateUrl: '../templates/spicenotepublisher.html',
    standalone: false
})
export class SpiceNotePublisher implements OnInit, AfterViewInit {

    /**
     * the label shown while nothing is written
     */
    public placeholder = input<string>('LBL_CREATENOTE');

    /**
     * the text the publisher starts with, the current text when a note is changed
     */
    public text = input<string>('');

    /**
     * the visibility the publisher starts with, true for a global note
     */
    public global = input<boolean>(true);

    /**
     * true to offer switching between a private and a global note, a comment takes the visibility of its note
     */
    public showVisibility = input<boolean>(true);

    /**
     * true to put the cursor into the publisher as soon as it is shown
     */
    public autofocus = input<boolean>(false);

    /**
     * true while what was posted is saved, the publisher can not post again meanwhile
     */
    public busy = input<boolean>(false);

    /**
     * emits what the user posts
     */
    public publish$ = output<SpiceNotePublishI>();

    /**
     * emits when the user drops what they wrote
     */
    public cancel$ = output<void>();

    /**
     * the textarea with its speech input, focused when the publisher opens with autofocus
     */
    private textInput = viewChild(SystemInputTextArea);

    /**
     * what the user writes
     */
    public draft: WritableSignal<string> = signal<string>('');

    /**
     * true while the note will be visible to every user
     */
    public isGlobal: WritableSignal<boolean> = signal<boolean>(true);

    /**
     * true while the textarea has the focus
     */
    public isFocused: WritableSignal<boolean> = signal<boolean>(false);

    /**
     * true while the publisher is in use, which opens its actions
     */
    public isActive: Signal<boolean> = computed(() => this.isFocused() || !!this.draft() || this.autofocus());

    /**
     * drops the own border of the textarea, the publisher draws the frame around it; collapsed, the textarea keeps to
     * the inner height of the frame so it does not cover its bottom border
     */
    public textareaStyle: Signal<{[property: string]: string}> = computed(() => this.isActive() ? {border: 'none'} : {border: 'none', 'max-height': '1.875rem'});

    /**
     * true while there is something to post and nothing is being saved
     */
    public canPost: Signal<boolean> = computed(() => !!this.draft().trim() && !this.busy());

    /**
     * the icon of the visibility toggle
     */
    public visibilityIcon: Signal<string> = computed(() => this.isGlobal() ? 'unlock' : 'lock');

    /**
     * the tooltip of the visibility toggle
     */
    public visibilityLabel: Signal<string> = computed(() => this.isGlobal() ? 'LBL_GLOBAL' : 'LBL_PRIVATE');

    /**
     * takes over the text and the visibility the publisher starts with
     */
    public ngOnInit(): void {
        this.draft.set(this.text() ?? '');
        this.isGlobal.set(this.global());
    }

    /**
     * focuses the textarea when the publisher opens with autofocus
     */
    public ngAfterViewInit(): void {
        if (this.autofocus()) this.textInput()?.focus();
    }

    /**
     * switches between a private and a global note
     */
    public toggleVisibility(): void {
        this.isGlobal.update(isGlobal => !isGlobal);
    }

    /**
     * hands what was written over and empties the publisher
     */
    public post(): void {
        if (!this.canPost()) return;

        this.publish$.emit({text: this.draft().trim(), global: this.isGlobal()});
        this.reset();
    }

    /**
     * drops what was written
     */
    public cancel(): void {
        this.reset();
        this.cancel$.emit();
    }

    /**
     * empties the publisher and goes back to the visibility it started with
     */
    private reset(): void {
        this.draft.set('');
        this.isGlobal.set(this.global());
    }
}
