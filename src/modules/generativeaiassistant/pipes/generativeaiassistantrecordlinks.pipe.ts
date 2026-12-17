/**
 * @module ModuleGenerativeAIAssistant
 */
import {inject, Pipe, PipeTransform} from '@angular/core';
import {GenerativeAIAssistantService} from '../services/generativeaiassistant.service';
import {GenerativeAIAssistantRecordRefI} from '../interfaces/generativeaiassistant.interfaces';

/**
 * returns the records the record links of an answer refer to, for the record cards below the answer; links the user may not open are left out
 */
@Pipe({
    name: 'generativeAIAssistantRecordLinks',
    standalone: false
})
export class GenerativeAIAssistantRecordLinksPipe implements PipeTransform {

    /**
     * the assistant service, parses and checks the record links
     */
    private assistantService = inject(GenerativeAIAssistantService);

    /**
     * extracts the linked records of the text
     * @param text the answer of the agent
     */
    public transform(text: string | null | undefined): GenerativeAIAssistantRecordRefI[] {
        return this.assistantService.getRecordLinks(text);
    }
}
