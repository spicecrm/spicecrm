/**
 * @module ModuleGenerativeAIAssistant
 */
import {Component, input} from '@angular/core';

/**
 * a fenced code block of an answer of the agents, shown as it is in a box that scrolls sideways
 */
@Component({
    selector: 'generative-ai-assistant-code-block',
    templateUrl: '../templates/generativeaiassistantcodeblock.html',
    host: {
        'class': 'slds-show'
    },
    standalone: false
})
export class GenerativeAIAssistantCodeBlock {

    /**
     * the code, shown as text, never as markup
     */
    public code = input.required<string>();

    /**
     * the language after the opening fence, e.g. typescript, empty when there is none
     */
    public language = input<string>('');
}
