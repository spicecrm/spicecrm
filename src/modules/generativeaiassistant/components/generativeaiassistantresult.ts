/**
 * @module ModuleGenerativeAIAssistant
 */
import {Component, computed, input} from '@angular/core';
import {GenerativeAIAssistantExecuteResultI} from '../interfaces/generativeaiassistant.interfaces';

/**
 * the outcome of one executed change: a link to the saved record, otherwise the summary of the change or its error
 */
@Component({
    selector: 'generative-ai-assistant-result',
    templateUrl: '../templates/generativeaiassistantresult.html',
    standalone: false
})
export class GenerativeAIAssistantResult {

    /**
     * the result of the executed change
     */
    public result = input.required<GenerativeAIAssistantExecuteResultI>();

    /**
     * true if the result links to a saved record
     */
    public showsRecord = computed<boolean>(() => this.result().success && !!this.result().id && !!this.result().module);

    /**
     * utility icon of the result: a check for a success, an error sign for a failure
     */
    public statusIcon = computed<string>(() => this.result().success ? 'success' : 'error');

    /**
     * SLDS icon color of the result
     */
    public statusColor = computed<'slds-icon-text-success' | 'slds-icon-text-error'>(() => this.result().success ? 'slds-icon-text-success' : 'slds-icon-text-error');

    /**
     * the text shown for a result without record link
     */
    public text = computed<string>(() => {
        const result = this.result();
        return result.success ? (result.summary ?? '') : `${result.description} — ${result.error}`;
    });
}
