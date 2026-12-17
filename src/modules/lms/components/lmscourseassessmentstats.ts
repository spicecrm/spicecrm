/**
 * @module ModuleLMS
 */
import {Component, computed, inject, OnInit, Signal} from '@angular/core';
import {toSignal} from '@angular/core/rxjs-interop';
import {Observable, of, ReplaySubject} from 'rxjs';
import {catchError, distinctUntilChanged, filter, map, switchMap} from 'rxjs/operators';
import {backend} from '../../../services/backend.service';
import {language} from '../../../services/language.service';
import {model} from '../../../services/model.service';
import {LMSAssessmentStatsConfigI, LMSAssessmentStepResultI, LMSAssessmentStepViewI} from '../interfaces/lms.interfaces';

/**
 * the results of the assessment steps of a course: per step its passed and failed attempts as bar, and the average attempts per participant
 */
@Component({
    selector: 'lms-course-assessment-stats',
    templateUrl: '../templates/lmscourseassessmentstats.html',
    standalone: false
})
export class LMSCourseAssessmentStats implements OnInit {

    /**
     * the configuration: unitonly shows the results of the unit the component is shown on instead of all assessment units of the course
     */
    public componentconfig: LMSAssessmentStatsConfigI = {};

    /**
     * the course
     */
    private model = inject(model);

    /**
     * the backend service
     */
    private backend = inject(backend);

    /**
     * the labels and the domain colours
     */
    private language = inject(language);

    /**
     * emits once the configuration is set, so the results are only loaded with it
     */
    private initialized$ = new ReplaySubject<void>(1);

    /**
     * the results of the steps, undefined while they load
     */
    private results: Signal<LMSAssessmentStepResultI[] | undefined> = toSignal(this.initialized$.pipe(
        switchMap(() => this.model.data$),
        map(data => (this.componentconfig.unitonly ? data?.lmscourse_id : data?.id) as string),
        filter(courseId => !!courseId),
        distinctUntilChanged(),
        switchMap(courseId => (this.backend.getRequest(`module/LMSCourses/${courseId}/assessments/results`) as Observable<LMSAssessmentStepResultI[]>).pipe(
            map(steps => this.componentconfig.unitonly ? steps.filter(step => step.id == this.model.id) : steps),
            catchError(() => of([]))
        ))
    ));

    /**
     * true while the results load
     */
    public isLoading: Signal<boolean> = computed(() => this.results() === undefined);

    /**
     * the steps with their bar segments and texts
     */
    public steps: Signal<LMSAssessmentStepViewI[]> = computed(() => (this.results() ?? []).map(step => {
        const attempts = step.passed + step.failed;
        const percent = (count: number): number => attempts > 0 ? Math.round(count / attempts * 100) : 0;
        return {
            ...step,
            deliveryLabel: this.language.getFieldDisplayOptionValue('LMSCourseUnits', 'delivery', step.delivery),
            deliveryColor: this.getDeliveryColor(step.delivery),
            passedPercent: percent(step.passed),
            failedPercent: percent(step.failed),
            averageLabel: this.language.getLabelFormatted('LBL_SKILLASSESSMENT_AVG_ATTEMPTS', [step.averageAttempts])
        };
    }));

    /**
     * the colour of a delivery from its domain value
     * @param delivery
     */
    private getDeliveryColor(delivery: string): string {
        try {
            return this.language.getValidationValueObject('LMSCourseUnits', 'delivery', delivery)?.color ?? '';
        } catch {
            return '';
        }
    }

    /**
     * starts loading the results once the configuration is set
     */
    public ngOnInit(): void {
        this.initialized$.next();
    }
}
