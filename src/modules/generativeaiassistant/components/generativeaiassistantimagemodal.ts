/**
 * @module ModuleGenerativeAIAssistant
 */
import {Component, ComponentRef, computed, signal} from '@angular/core';
import {GenerativeAIAssistantDocumentImageI} from '../interfaces/generativeaiassistant.interfaces';

/**
 * shows the screenshots of documentation pages of an answer large, at the actual size on a click, and pages through them
 */
@Component({
    selector: 'generative-ai-assistant-image-modal',
    templateUrl: '../templates/generativeaiassistantimagemodal.html',
    host: {
        '(document:keydown.arrowleft)': 'move(-1)',
        '(document:keydown.arrowright)': 'move(1)'
    },
    standalone: false
})
export class GenerativeAIAssistantImageModal {

    /**
     * reference to the modal wrapper, set by the modal service, enables destroying the modal
     */
    public self: ComponentRef<this>;

    /**
     * the screenshots of the answer, set by the opener
     */
    public images = signal<GenerativeAIAssistantDocumentImageI[]>([]);

    /**
     * the position of the shown screenshot in images, set by the opener
     */
    public index = signal<number>(0);

    /**
     * true shows the screenshot at its actual size with scroll bars, false fits it into the modal
     */
    public isActualSize = signal<boolean>(false);

    /**
     * the shown screenshot
     */
    public image = computed<GenerativeAIAssistantDocumentImageI | undefined>(() => this.images()[this.index()]);

    /**
     * the position of the shown screenshot as "2 / 3"
     */
    public position = computed<string>(() => `${this.index() + 1} / ${this.images().length}`);

    /**
     * shows the previous or next screenshot fitted into the modal, nothing at the first or last one
     * @param step -1 for the previous, 1 for the next screenshot
     */
    public move(step: number): void {
        const index = this.index() + step;
        if (index < 0 || index >= this.images().length) return;

        this.index.set(index);
        this.isActualSize.set(false);
    }

    /**
     * switches between the actual size and the size that fits into the modal
     */
    public toggleSize(): void {
        this.isActualSize.update(isActualSize => !isActualSize);
    }

    /**
     * closes the modal
     */
    public close(): void {
        this.self.destroy();
    }
}
