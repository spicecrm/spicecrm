/**
 * @module ModuleGenerativeAIAssistant
 */
import {Component, input} from '@angular/core';
import {GenerativeAIAssistantRecordRefI} from '../interfaces/generativeaiassistant.interfaces';

/**
 * the existing records an answer of the agent refers to, one record link per record
 */
@Component({
    selector: 'generative-ai-assistant-records',
    templateUrl: '../templates/generativeaiassistantrecords.html',
    standalone: false
})
export class GenerativeAIAssistantRecords {

    /**
     * the referenced records
     */
    public records = input.required<GenerativeAIAssistantRecordRefI[]>();
}
