/**
 * @module ModuleGenerativeAIAssistant
 */
import {Component, inject, Injector, input} from '@angular/core';
import {modal} from '../../../services/modal.service';
import {GenerativeAIAssistantDocumentImageI} from '../interfaces/generativeaiassistant.interfaces';
import {GenerativeAIAssistantImageModal} from './generativeaiassistantimagemodal';

/**
 * a screenshot of a documentation page in an answer of the agents, opens the viewer with all screenshots of the answer on a click
 */
@Component({
    selector: 'generative-ai-assistant-image-block',
    templateUrl: '../templates/generativeaiassistantimageblock.html',
    host: {
        'class': 'slds-show'
    },
    standalone: false
})
export class GenerativeAIAssistantImageBlock {

    /**
     * the screenshot
     */
    public image = input.required<GenerativeAIAssistantDocumentImageI>();

    /**
     * all screenshots of the answer, the viewer pages through them
     */
    public images = input<GenerativeAIAssistantDocumentImageI[]>([]);

    /**
     * the modal service, opens the viewer
     */
    private modal = inject(modal);

    /**
     * the injector the viewer is created with
     */
    private injector = inject(Injector);

    /**
     * opens the viewer at this screenshot
     */
    public openViewer(): void {
        const images = this.images().includes(this.image()) ? this.images() : [this.image()];

        this.modal.openStaticModal(GenerativeAIAssistantImageModal, true, this.injector).subscribe(modalRef => {
            modalRef.instance.images.set(images);
            modalRef.instance.index.set(images.indexOf(this.image()));
        });
    }
}
