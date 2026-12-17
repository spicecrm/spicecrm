/**
 * @module ModuleGenerativeAIAssistant
 */
import {Component, computed, input, signal} from '@angular/core';
import {GenerativeAIAssistantStepColorI, GenerativeAIAssistantStepI, GenerativeAIAssistantStepKindI, GenerativeAIAssistantStepRowI} from '../interfaces/generativeaiassistant.interfaces';

/**
 * the steps of the agents for one answer: shown live while the agents work, afterwards collapsed to a summary that expands on click
 */
@Component({
    selector: 'generative-ai-assistant-steps',
    host: {
        'class': 'slds-show'
    },
    templateUrl: '../templates/generativeaiassistantsteps.html',
    standalone: false
})
export class GenerativeAIAssistantSteps {

    /**
     * the steps reported so far
     */
    public steps = input.required<GenerativeAIAssistantStepI[]>();

    /**
     * true while the agents still work, the steps are then shown expanded
     */
    public running = input<boolean>(false);

    /**
     * utility icon per step kind
     */
    private static readonly KIND_ICONS: Record<GenerativeAIAssistantStepKindI, string> = {
        agent: 'user',
        text: 'chat',
        skill: 'knowledge_base',
        read: 'search',
        planned: 'edit',
        executed: 'success',
        question: 'question'
    };

    /**
     * true while the user expanded the finished steps
     */
    public expanded = signal<boolean>(false);

    /**
     * true when the steps are listed: always while running, otherwise when expanded
     */
    public showsSteps = computed<boolean>(() => this.running() || this.expanded());

    /**
     * the steps grouped by consecutive agent, each step with its icon
     */
    public groups = computed<{agent: string, steps: GenerativeAIAssistantStepRowI[]}[]>(() => {
        const groups: {agent: string, steps: GenerativeAIAssistantStepRowI[]}[] = [];

        const steps = this.steps();
        steps.forEach((step, index) => {
            if (groups.at(-1)?.agent !== step.agent) groups.push({agent: step.agent, steps: []});
            groups.at(-1).steps.push({
                ...step,
                icon: step.isError ? 'error' : GenerativeAIAssistantSteps.KIND_ICONS[step.kind],
                colorClass: this.getColorClass(step),
                isActive: this.running() && index === steps.length - 1
            });
        });

        return groups;
    });

    /**
     * the icon color of a step, matching the results: error for a failed step, success for an executed change
     * @param step
     */
    private getColorClass(step: GenerativeAIAssistantStepI): GenerativeAIAssistantStepColorI {
        if (step.isError) return 'slds-icon-text-error';
        return step.kind === 'executed' ? 'slds-icon-text-success' : 'slds-icon-text-default';
    }

    /**
     * expands or collapses the finished steps
     */
    public toggleExpanded(): void {
        this.expanded.update(expanded => !expanded);
    }
}
