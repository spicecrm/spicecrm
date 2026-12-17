/**
 * @module ModuleGenerativeAIAssistant
 */
import {Component, signal} from '@angular/core';
import {GenerativeAIAssistantDashletConfigI} from '../interfaces/generativeaiassistant.interfaces';

/**
 * dashlet rendering the AI assistant for the agent prompt named in its componentconfig or dashletconfig
 */
@Component({
    selector: 'generative-ai-assistant-dashlet',
    host: {
        'class': 'slds-show slds-height_full'
    },
    templateUrl: '../templates/generativeaiassistantdashlet.html',
    standalone: false
})
export class GenerativeAIAssistantDashlet {

    /**
     * agent prompt of dashlets placed before the prompt name was configurable, their stored componentconfig is empty
     */
    private static readonly DEFAULT_PROMPT_NAME = 'crm_assistant';

    /**
     * the entry agent prompt name from the dashlet configuration
     */
    public promptName = signal<string>(GenerativeAIAssistantDashlet.DEFAULT_PROMPT_NAME);

    /**
     * sets the componentconfig of the dashlet, assigned by the dashboard
     * @param config
     */
    set componentconfig(config: GenerativeAIAssistantDashletConfigI) {
        if (config?.promptName) this.promptName.set(config.promptName);
    }

    /**
     * sets the dashletconfig of the dashlet, assigned by the dashboard, it overrides the componentconfig
     * @param config
     */
    set dashletconfig(config: GenerativeAIAssistantDashletConfigI) {
        if (config?.promptName) this.promptName.set(config.promptName);
    }
}
