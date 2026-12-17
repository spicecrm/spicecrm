/**
 * @module ModuleLMS
 */
import {Component, computed, Signal} from '@angular/core';
import {toSignal} from '@angular/core/rxjs-interop';
import {fieldGeneric} from '../../../objectfields/components/fieldgeneric';
import {LMSAssessmentAttemptI} from '../interfaces/lms.interfaces';

declare var moment: any;

/**
 * shows submitted assessment attempts, newest first, with every question, the chosen and the right option
 */
@Component({
    selector: 'field-lms-assessment-attempts',
    templateUrl: '../templates/fieldlmsassessmentattempts.html',
    standalone: false
})
export class fieldLMSAssessmentAttempts extends fieldGeneric {

    /**
     * the data of the unit progress, so the attempts update when it is reloaded
     */
    private modelData: Signal<Record<string, unknown>> = toSignal(this.model.data$);

    /**
     * the submitted attempts, newest first, each with its date formatted for the user; the field holds a list of attempts or a single attempt, only attempts with questions are shown
     */
    public attempts: Signal<(LMSAssessmentAttemptI & { displayDate: string })[]> = computed(() => {
        let attempts: LMSAssessmentAttemptI[] = [];
        try {
            const value: unknown = JSON.parse((this.modelData()?.[this.fieldname] as string) || '[]');
            attempts = (Array.isArray(value) ? value : [value]).filter((attempt): attempt is LMSAssessmentAttemptI => Array.isArray(attempt?.questions));
        } catch {
            attempts = [];
        }
        return attempts.map(attempt => ({...attempt, displayDate: moment.utc(attempt.date).local().format('L LT')})).reverse();
    });
}
