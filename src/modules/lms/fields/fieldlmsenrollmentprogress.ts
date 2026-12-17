/**
 * @module ModuleLMS
 */
import {Component, computed, Signal} from '@angular/core';
import {toSignal} from '@angular/core/rxjs-interop';
import {fieldGeneric} from '../../../objectfields/components/fieldgeneric';
import {LMSProgressStepI, LMSRecordT} from '../interfaces/lms.interfaces';

/**
 * shows where the participant of an enrollment stands: the completed units as bar and count, and a step per unit in sequence
 */
@Component({
    selector: 'field-lms-enrollment-progress',
    templateUrl: '../templates/fieldlmsenrollmentprogress.html',
    standalone: false
})
export class fieldLMSEnrollmentProgress extends fieldGeneric {

    /**
     * the colours of a step by its state: done green, current outlined blue, todo grey
     */
    private static readonly STEP_COLORS: Record<LMSProgressStepI['state'], Pick<LMSProgressStepI, 'background' | 'border' | 'color'>> = {
        done: {background: '#2e844a', border: '#2e844a', color: '#ffffff'},
        current: {background: '#ffffff', border: '#0176d3', color: '#0176d3'},
        todo: {background: '#f3f3f3', border: '#f3f3f3', color: '#706e6b'}
    };

    /**
     * the data of the enrollment, so the indicator follows its progress
     */
    private enrollmentData: Signal<LMSRecordT> = toSignal(this.model.data$);

    /**
     * the units of the enrollment as steps, from the progress summary the completion engine keeps
     */
    public steps: Signal<LMSProgressStepI[]> = computed(() => {
        let statuses: string[] = [];
        try {
            statuses = JSON.parse((this.enrollmentData()?.[this.fieldname] as string) || '[]');
        } catch {
            statuses = [];
        }
        return statuses.map((status, index) => {
            const state: LMSProgressStepI['state'] = status == 'completed' ? 'done' : status == 'locked' ? 'todo' : 'current';
            return {number: index + 1, state, ...fieldLMSEnrollmentProgress.STEP_COLORS[state]};
        });
    });

    /**
     * the number of completed units
     */
    public completed: Signal<number> = computed(() => this.steps().filter(step => step.state == 'done').length);

    /**
     * the completed share in percent, the width of the bar
     */
    public percent: Signal<number> = computed(() => this.steps().length ? Math.round(this.completed() / this.steps().length * 100) : 0);
}
