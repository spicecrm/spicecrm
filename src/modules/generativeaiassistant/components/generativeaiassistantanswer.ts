/**
 * @module ModuleGenerativeAIAssistant
 */
import {Component, computed, inject, input} from '@angular/core';
import {GenerativeAIAssistantService} from '../services/generativeaiassistant.service';
import {GenerativeAIAssistantAnswerBlockI, GenerativeAIAssistantChartI, GenerativeAIAssistantDocumentImageI} from '../interfaces/generativeaiassistant.interfaces';

/**
 * the text of an answer of the agents split into its blocks, each rendered by its own component: text, code, diagrams, charts and documentation screenshots
 */
@Component({
    selector: 'generative-ai-assistant-answer',
    templateUrl: '../templates/generativeaiassistantanswer.html',
    host: {
        'class': 'slds-show'
    },
    standalone: false
})
export class GenerativeAIAssistantAnswer {

    /**
     * the markdown the agent wrote
     */
    public text = input.required<string>();

    /**
     * the hosts web links may point to, other web links show their text only
     */
    public linkHosts = input<string[]>([]);

    /**
     * the charts of the answer by their id, the chart blocks of the text show them; none when the answer has no charts
     */
    public charts = input<Record<string, GenerativeAIAssistantChartI> | undefined>();

    /**
     * the assistant service, splits the answer into its blocks
     */
    private assistantService = inject(GenerativeAIAssistantService);

    /**
     * the blocks of the answer, split again only when the text changes
     */
    public blocks = computed<GenerativeAIAssistantAnswerBlockI[]>(() => this.assistantService.parseAnswer(this.text(), this.charts() ?? {}));

    /**
     * the screenshots of the answer in their order, the viewer pages through them
     */
    public images = computed<GenerativeAIAssistantDocumentImageI[]>(() => this.blocks().flatMap(block => block.type === 'image' ? [block.image] : []));
}
