/**
 * @module ModuleGenerativeAIAssistant
 */
import {Component, computed, input, output, signal} from '@angular/core';
import {GenerativeAIAssistantActionI, GenerativeAIAssistantPlanSectionI} from '../interfaces/generativeaiassistant.interfaces';

/**
 * the plan proposed by the agents, grouped by agent, where the user deselects changes, sends feedback per agent and approves or discards the plan
 */
@Component({
    selector: 'generative-ai-assistant-actions',
    host: {
        'class': 'slds-show slds-text-color_default',
        '[style.min-width]': '"0"'
    },
    templateUrl: '../templates/generativeaiassistantactions.html',
    standalone: false
})
export class GenerativeAIAssistantActions {
    /**
     * the planned changes
     */
    public actions = input.required<GenerativeAIAssistantActionI[]>();

    /**
     * true while a request is running
     */
    public busy = input<boolean>(false);

    /**
     * id of the active change request, null if none is active
     */
    public changeRequest = input<string | null>(null);

    /**
     * emits the actions after the user changed which ones are included
     */
    public actionsChange$ = output<GenerativeAIAssistantActionI[]>();

    /**
     * emits when the user approves the included changes
     */
    public confirm$ = output<void>();

    /**
     * emits when the user discards the plan
     */
    public cancel$ = output<void>();

    /**
     * emits feedback of the user on the changes of one agent
     */
    public feedback$ = output<{agentLabel: string, text: string}>();

    /**
     * the feedback text per agent name
     */
    public feedbackTexts = signal<Record<string, string>>({});

    /**
     * the planned changes grouped by the agent that planned them
     */
    public sections = computed<GenerativeAIAssistantPlanSectionI[]>(() => {
        const sections: GenerativeAIAssistantPlanSectionI[] = [];

        for (const action of this.actions()) {
            let section = sections.find(candidate => candidate.agentName === action.agentName);
            if (!section) {
                section = {agentName: action.agentName, agentLabel: action.agentLabel, actions: []};
                sections.push(section);
            }
            section.actions.push(action);
        }

        return sections;
    });

    /**
     * number of changes the latest turn added or changed
     */
    public changedActionCount = computed<number>(() => this.actions().filter(action => action.isChanged).length);

    /**
     * number of included changes
     */
    public selectedActionCount = computed<number>(() => this.actions().filter(action => action.included).length);

    /**
     * true if at least one change goes to a configuration route, which is captured by the active change request
     */
    public hasConfigurationChanges = computed<boolean>(() => this.actions().some(action => !action.module));

    /**
     * true if the plan creates a change request, which captures its configuration changes while the plan is executed
     */
    public plansChangeRequest = computed<boolean>(() => this.actions().some(action => action.module === 'SystemDeploymentCRs' && action.operation === 'create'));

    /**
     * true if configuration changes would not be captured by a change request
     */
    public showsNoChangeRequestWarning = computed<boolean>(() => this.hasConfigurationChanges() && !this.changeRequest() && !this.plansChangeRequest());

    /**
     * includes or excludes a change
     * @param actionId
     * @param included
     */
    public setIncluded(actionId: string, included: boolean): void {
        this.actionsChange$.emit(this.actions().map(action => action.id === actionId ? {...action, included} : action));
    }

    /**
     * sets the feedback text of an agent
     * @param agentName
     * @param text
     */
    public setFeedbackText(agentName: string, text: string): void {
        this.feedbackTexts.update(texts => ({...texts, [agentName]: text}));
    }

    /**
     * sends the feedback of an agent and clears it
     * @param section
     */
    public sendFeedback(section: GenerativeAIAssistantPlanSectionI): void {
        const text = (this.feedbackTexts()[section.agentName] ?? '').trim();
        if (!text) return;

        this.feedback$.emit({agentLabel: section.agentLabel, text});
        this.setFeedbackText(section.agentName, '');
    }
}
