/**
 * @module SystemComponents
 */
import {Component, computed, DestroyRef, ElementRef, inject, input, output, signal, viewChild} from '@angular/core';
import {backend} from '../../services/backend.service';
import {language} from '../../services/language.service';
import {toast} from '../../services/toast.service';
import {SystemInputTagSuggestionI} from '../interfaces/systemcomponents.interfaces';

/**
 * a search field for tags that suggests the tags in use with their count, skipping the ones given as excluded; Enter, comma or semicolon add the highlighted suggestion or the typed tag, unless new tags are not allowed, and arrow keys move through the suggestions
 */
@Component({
    selector: 'system-input-tags',
    templateUrl: '../templates/systeminputtags.html',
    standalone: false
})
export class SystemInputTags {

    /**
     * the tags not to suggest, compared case insensitively, usually the ones the record already holds
     */
    public excludeTags = input<string[]>([]);

    /**
     * disables the field, e.g. while the tags are saved
     */
    public disabled = input<boolean>(false);

    /**
     * whether a typed tag no record holds yet may be added; when false only existing tags can be picked
     */
    public allowNew = input<boolean>(true);

    /**
     * emits the tag to add, spelled like the suggestion when the typed text matches one case insensitively
     */
    public add$ = output<string>();

    /**
     * emits when Escape is pressed, after the suggestions are closed
     */
    public escape$ = output<void>();

    /**
     * the text typed into the field
     */
    public queryString = signal<string>('');

    /**
     * the suggestions returned for the typed text
     */
    private suggestions = signal<SystemInputTagSuggestionI[]>([]);

    /**
     * the suggestions shown: the returned ones without the excluded tags, at most ten
     */
    public shownSuggestions = computed<SystemInputTagSuggestionI[]>(() => {
        const excluded = this.excludeTags().map(tag => tag.toLowerCase());
        return this.suggestions().filter(suggestion => !excluded.includes(suggestion.tag.toLowerCase())).slice(0, 10);
    });

    /**
     * the index of the highlighted suggestion, -1 when none is
     */
    public activeIndex = signal<number>(-1);

    /**
     * the native input, to focus it
     */
    private inputElement = viewChild<ElementRef<HTMLInputElement>>('input');

    /**
     * the backend, for the tag suggestions
     */
    private backend = inject(backend);

    /**
     * the language service, for the placeholder
     */
    public language = inject(language);

    /**
     * the toast service, to report a new tag the user may not create
     */
    private toast = inject(toast);

    /**
     * the pending delayed search, cleared when the next key is typed or the component is destroyed
     */
    private searchTimeout: number;

    constructor() {
        inject(DestroyRef).onDestroy(() => window.clearTimeout(this.searchTimeout));
    }

    /**
     * focuses the field
     */
    public focus(): void {
        this.inputElement()?.nativeElement.focus();
    }

    /**
     * handles the keys moving through the suggestions, adding a tag and closing
     * @param event
     */
    public handleKeyDown(event: KeyboardEvent): void {
        const count = this.shownSuggestions().length;

        switch (event.key) {
            case 'ArrowDown':
                event.preventDefault();
                if (count > 0) this.activeIndex.set((this.activeIndex() + 1) % count);
                break;
            case 'ArrowUp':
                event.preventDefault();
                if (count > 0) this.activeIndex.set(this.activeIndex() <= 0 ? count - 1 : this.activeIndex() - 1);
                break;
            case 'Enter':
            case ',':
            case ';':
                event.preventDefault();
                this.addCurrent();
                break;
            case 'Escape':
                this.clearSuggestions();
                this.escape$.emit();
                break;
        }
    }

    /**
     * takes over the typed text and searches for suggestions once typing pauses
     * @param value
     */
    public setQueryString(value: string): void {
        this.queryString.set(value);
        window.clearTimeout(this.searchTimeout);
        this.searchTimeout = window.setTimeout(() => this.search(), 300);
    }

    /**
     * adds the given suggestion
     * @param suggestion
     */
    public addSuggestion(suggestion: SystemInputTagSuggestionI): void {
        this.emitTag(suggestion.tag);
    }

    /**
     * adds the highlighted suggestion, or the typed text spelled like a suggestion it matches case insensitively; a typed tag matching none is reported instead when new tags are not allowed
     */
    private addCurrent(): void {
        const highlighted = this.shownSuggestions()[this.activeIndex()];
        const typed = this.queryString().replace(/[,;]/g, '').trim();
        const matching = this.suggestions().find(suggestion => suggestion.tag.toLowerCase() === typed.toLowerCase());

        const tag = highlighted?.tag ?? matching?.tag;
        if (tag) {
            this.emitTag(tag);
        } else if (typed && this.allowNew()) {
            this.emitTag(typed);
        } else if (typed) {
            this.toast.sendToast(this.language.getLabel('LBL_NO_TAG_CREATE_ACCESS', '', 'short'), 'warning');
        }
    }

    /**
     * emits a tag and resets the field
     * @param tag
     */
    private emitTag(tag: string): void {
        window.clearTimeout(this.searchTimeout);
        this.add$.emit(tag);
        this.queryString.set('');
        this.clearSuggestions();
    }

    /**
     * hides the suggestions
     */
    private clearSuggestions(): void {
        this.suggestions.set([]);
        this.activeIndex.set(-1);
    }

    /**
     * loads the suggestions for the typed text
     */
    private search(): void {
        const searchTerm = this.queryString().trim();
        if (!searchTerm) {
            this.clearSuggestions();
            return;
        }

        this.backend.postRequest('common/spicetags', {}, {search: searchTerm}).subscribe((suggestions: SystemInputTagSuggestionI[]) => {
            // a slower response for an older text must not replace the suggestions of the current one
            if (searchTerm !== this.queryString().trim()) return;
            this.suggestions.set(suggestions ?? []);
            this.activeIndex.set(-1);
        });
    }
}
