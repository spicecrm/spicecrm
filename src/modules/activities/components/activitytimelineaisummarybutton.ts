/**
 * @module ModuleActivities
 */
import {Component, Injector, inject, input} from '@angular/core';
import {outputToObservable} from '@angular/core/rxjs-interop';
import {map, switchMap} from 'rxjs/operators';
import {model} from '../../../services/model.service';
import {configurationService} from '../../../services/configuration.service';
import {metadata} from '../../../services/metadata.service';
import {modal} from '../../../services/modal.service';
import {ActivityTimelineAISummary} from './activitytimelineaisummary';
import {ActivitiesAISummaryI} from '../interfaces/activities.interfaces';

/**
 * icon button of the activity stream that has the agent of its component config (promptName) summarize the history in the agent modal and shows the summary, or requests the summary in a single call when no agent is configured
 */
@Component({
    selector: 'activitytimeline-ai-summary-button',
    templateUrl: '../templates/activitytimelineaisummarybutton.html',
    standalone: false
})
export class ActivityTimelineAISummaryButton {

    /**
     * true when there is no history to summarize
     */
    public disabled = input<boolean>(false);

    /**
     * the record the history belongs to
     */
    private model = inject(model);

    /**
     * checks whether generative AI is available
     */
    private configuration = inject(configurationService);

    /**
     * reads the agent from the component config
     */
    private metadata = inject(metadata);

    /**
     * opens the agent and the summary modal
     */
    private modal = inject(modal);

    /**
     * injector handed to the modals
     */
    private injector = inject(Injector);

    /**
     * true when the generative AI backend extension is present and a service provider is active
     */
    get aiEnabled(): boolean {
        return this.configuration.checkCapability('generative_ai') && !!this.configuration.getCapabilityConfig('generative_ai').isActive;
    }

    /**
     * lets the configured agent summarize the history in the agent modal and shows its summary, or requests the summary in a single call when no agent is configured
     */
    public summarize(): void {
        const promptName: string | undefined = this.metadata.getComponentConfig('ActivityTimelineAISummaryButton', this.model.module)?.promptName;
        if (!promptName || !this.metadata.checkComponent('GenerativeAIAssistantTaskModal')) {
            this.openSummary(summaryModal => summaryModal.loadSummary());
            return;
        }

        this.modal.openModal('GenerativeAIAssistantTaskModal', true, this.injector).pipe(
            switchMap(modalRef => {
                modalRef.instance.run({
                    promptName,
                    titleLabel: 'LBL_AI_SUMMARY',
                    message: '',
                    contextBeanModule: this.model.module,
                    contextBeanId: this.model.id
                });

                return outputToObservable<{message?: string}>(modalRef.instance.response);
            }),
            map(answer => this.parseSummary(answer.message ?? ''))
        ).subscribe(summary => this.openSummary(summaryModal => summaryModal.showSummary(summary)));
    }

    /**
     * opens the summary modal for the record and hands it to the given callback
     * @param apply
     */
    private openSummary(apply: (summaryModal: ActivityTimelineAISummary) => void): void {
        this.modal.openStaticModal(ActivityTimelineAISummary, true, this.injector).subscribe(component => {
            component.instance.parentmodule = this.model.module;
            component.instance.parentid = this.model.id;
            apply(component.instance);
        });
    }

    /**
     * reads the summary and its counts from the answer of the agent, an answer that is no json is taken as the summary text
     * @param answer
     */
    private parseSummary(answer: string): ActivitiesAISummaryI {
        const start = answer.indexOf('{');
        const end = answer.lastIndexOf('}');

        try {
            const parsed = JSON.parse(answer.substring(start, end + 1)) as Partial<ActivitiesAISummaryI>;
            if (start >= 0 && typeof parsed.summary === 'string') {
                return {summary: parsed.summary, itemcount: Number(parsed.itemcount) || 0, totalcount: Number(parsed.totalcount) || 0};
            }
        } catch {
            // the agent answered with the plain summary text
        }

        return {summary: answer.trim(), itemcount: 0, totalcount: 0};
    }
}
