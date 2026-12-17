/**
 * @module ModuleGenerativeAIAssistant
 */
import {Component, input} from '@angular/core';
import {GenerativeAIAssistantChatMessageI} from '../interfaces/generativeaiassistant.interfaces';

/**
 * the core of an answer in an assistant chat: its steps, a spinner while it is pending, then its label, the questions note or its answer blocks, and its time
 */
@Component({
    selector: 'generative-ai-assistant-message-text',
    host: {
        'class': 'slds-show'
    },
    templateUrl: '../templates/generativeaiassistantmessagetext.html',
    standalone: false
})
export class GenerativeAIAssistantMessageText {

    /**
     * the answer of the agent
     */
    public message = input.required<GenerativeAIAssistantChatMessageI>();

    /**
     * label shown next to the spinner while the answer is pending
     */
    public pendingLabel = input<string>('LBL_AI_ASSISTANT_THINKING');
}
