import {ChangeDetectionStrategy, Component, computed, inject, signal} from '@angular/core';
import {GenerativeAIService} from "../services/generativeai.service";
import {language} from '../../../services/language.service';
import {modal} from '../../../services/modal.service';
import {AI_PROMPT_TYPES, AIPrompt, AIPromptTypeI} from '../interfaces/generativeai.interfaces';

@Component({
    selector: 'generative-ai-manager-prompt-list',
    templateUrl: '../templates/generativeaimanagerpromptlist.html',
    standalone: false,
    changeDetection: ChangeDetectionStrategy.OnPush
})
export class GenerativeAIManagerPromptList {

    /** Controls which tab is currently visible: 'custom' prompts or 'global' prompts. */
    public activeTab = signal<'custom' | 'global'>('global');

    /**
     * search term of the custom prompts, matched against name and description
     */
    public searchTermCustom = signal<string>('');

    /**
     * search term of the global prompts, matched against name and description
     */
    public searchTermGlobal = signal<string>('');

    /**
     * prompt type the lists are filtered by, empty for all types
     */
    public typeFilter = signal<AIPromptTypeI | ''>('');


    /**
     * the GenAI manager service
     */
    public AIService = inject(GenerativeAIService);

    /**
     * the selectable prompt types with their translated names
     */
    public readonly typeOptions = this.AIService.typeOptions;

    /**
     * the language service
     */
    public language = inject(language);

    /**
     * the modal service
     */
    public modal = inject(modal);

    /**
     * Computed list of custom prompts filtered by `searchTermCustom` and sorted
     * alphabetically by name (case-insensitive). Re-evaluates automatically when
     * either the search term or the underlying `customPrompts` signal changes.
     */
    public filteredCustomPrompts = computed(() => {
        return this.filterPrompts(this.AIService.customPrompts(), this.searchTermCustom())
            .sort((a, b) => a.name.localeCompare(b.name, undefined, {sensitivity: 'base'}));
    });

    /**
     * Computed list of global prompts filtered by `searchTermGlobal` and sorted
     * alphabetically by name (case-insensitive). Re-evaluates automatically when
     * either the search term or the underlying `globalPrompts` signal changes.
     */
    public filteredGlobalPrompts = computed(() => {
        return this.filterPrompts(this.AIService.globalPrompts(), this.searchTermGlobal())
            .sort((a, b) => a.name.localeCompare(b.name, undefined, {sensitivity: 'base'}));
    });

    /**
     * keeps the prompts of the selected type whose name or description contains the search term
     * @param prompts
     * @param searchTerm
     */
    private filterPrompts(prompts: AIPrompt[], searchTerm: string): AIPrompt[] {
        const term = searchTerm.toLowerCase();
        const type = this.typeFilter();

        return prompts
            .filter(p => !type || (p.type || AI_PROMPT_TYPES.PROMPT) === type)
            .filter(p => p.name.toLowerCase().includes(term) || (p.description ?? '').toLowerCase().includes(term));
    }

    /**
     * Sets the currently selected prompt by ID, surfacing its details
     * in the sibling detail component.
     *
     * @param id - The unique identifier of the prompt to select.
     */
    public selectPrompt(id: string): void {
        this.AIService.selectedPromptID.set(id);
    }

    /**
     * Creates a new empty prompt under the given scope and immediately selects it.
     *
     * @param scope
     */
    public add(scope: 'c' | 'g'): void {
        this.AIService.createPrompt(scope);
    }

    /**
     * Prompts the user for confirmation, then delegates deletion to the AI service.
     * If the prompt was never persisted it is removed from state outright;
     * otherwise it is marked for deletion on the next save.
     *
     * @param prompt - The prompt object to delete.
     */
    public delete(prompt: AIPrompt): void {
        this.modal.confirmDeleteRecord().subscribe((confirmed: boolean) => {
            if (!confirmed) return;
            this.AIService.deletePrompt(prompt);
        });
    }

    /**
     * Switches the visible tab and clears the current prompt selection,
     * since a selection from one scope is not meaningful in the other.
     *
     * @param tab
     */
    public switchTab(tab: 'custom' | 'global'): void {
        this.activeTab.set(tab);
        this.AIService.selectedPromptID.set(null);
    }
}