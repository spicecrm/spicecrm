/**
 * @module ModuleGenerativeAIAssistant
 */
import {Component, input} from '@angular/core';
import {GenerativeAIAssistantChatMessageI} from '../interfaces/generativeaiassistant.interfaces';

/**
 * the bubble of a message the user sent in an assistant chat, with its text or label and its time
 */
@Component({
    selector: 'generative-ai-assistant-user-message',
    templateUrl: '../templates/generativeaiassistantusermessage.html',
    standalone: false
})
export class GenerativeAIAssistantUserMessage {

    /**
     * the message of the user
     */
    public message = input.required<GenerativeAIAssistantChatMessageI>();
}
