import {Component, ComponentRef, computed, inject, signal} from '@angular/core';
import {CdkDragDrop} from '@angular/cdk/drag-drop';
import {GenerativeAIService} from '../services/generativeai.service';
import {AIPrompt, AIPromptLinkI} from '../interfaces/generativeai.interfaces';

/**
 * links prompts to the selected prompt: the available subagent and skill prompts on the left, filtered by a search term, are dragged into the linked prompts on the right, which are sorted by drag and drop; every change applies to the selected prompt immediately
 */
@Component({
    selector: 'generative-ai-manager-link-prompts-modal',
    templateUrl: '../templates/generativeaimanagerlinkpromptsmodal.html',
    standalone: false
})
export class GenerativeAIManagerLinkPromptsModal {

    /**
     * reference to the modal wrapper, set by the modal service, enables destroying the modal
     */
    public self: ComponentRef<this>;

    /**
     * the GenAI manager service holding the selected prompt and its links
     */
    public aIService = inject(GenerativeAIService);

    /**
     * the translated name per prompt type
     */
    public readonly typeNames = this.aIService.typeNames;

    /**
     * rejects drops into the list of available prompts
     */
    public readonly denyDrop = (): boolean => false;

    /**
     * filters the available prompts by name and description
     */
    public searchTerm = signal<string>('');

    /**
     * the linked prompts with their display name and type label
     */
    public linkRows = this.aIService.currentLinkRows;

    /**
     * the prompts that can still be linked, filtered by the search term
     */
    public availablePrompts = computed<AIPrompt[]>(() => {
        const term = this.searchTerm().trim().toLowerCase();
        const prompts = this.aIService.linkablePrompts();
        if (!term) return prompts;
        return prompts.filter(prompt => `${prompt.name} ${prompt.description ?? ''}`.toLowerCase().includes(term));
    });

    /**
     * handles a drop on the linked prompts: a linked prompt is moved, an available prompt is linked at the drop position
     * @param event
     */
    public dropLink(event: CdkDragDrop<unknown, unknown, AIPrompt | AIPromptLinkI>): void {
        if (event.previousContainer === event.container) {
            this.aIService.moveLink(event.previousIndex, event.currentIndex);
        } else {
            this.aIService.addLink(event.item.data.id, event.currentIndex);
        }
    }

    /**
     * removes a linked prompt
     * @param link
     */
    public removeLink(link: AIPromptLinkI): void {
        this.aIService.removeLink(link);
    }

    /**
     * closes the modal
     */
    public close(): void {
        this.self.destroy();
    }
}
