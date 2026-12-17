/**
 * @module ModuleGenerativeAIAssistant
 */
import {Component, input} from '@angular/core';
import {GenerativeAIAssistantExecuteResultI} from '../interfaces/generativeaiassistant.interfaces';

/**
 * the outcomes of an executed plan, one result per executed change
 */
@Component({
    selector: 'generative-ai-assistant-results',
    templateUrl: '../templates/generativeaiassistantresults.html',
    standalone: false
})
export class GenerativeAIAssistantResults {

    /**
     * the results of the executed changes
     */
    public results = input.required<GenerativeAIAssistantExecuteResultI[]>();
}
