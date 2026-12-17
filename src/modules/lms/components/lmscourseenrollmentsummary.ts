/**
 * @module ModuleLMS
 */
import {Component, DestroyRef, inject, OnInit, signal, WritableSignal} from '@angular/core';
import {takeUntilDestroyed} from '@angular/core/rxjs-interop';
import {forkJoin, Observable} from 'rxjs';
import {filter, map, switchMap} from 'rxjs/operators';
import {backend} from '../../../services/backend.service';
import {language} from '../../../services/language.service';
import {model} from '../../../services/model.service';
import {ObjectTabContainer} from '../../../objectcomponents/components/objecttabcontainer';
import {LMSEnrollmentFigureI, LMSEnrollmentSummaryConfigI, LMSRelatedCountI} from '../interfaces/lms.interfaces';

/**
 * the enrollment figures of a course: in progress, completed, overdue and invited, with a link to the tab of all enrollments
 */
@Component({
    selector: 'lms-course-enrollment-summary',
    templateUrl: '../templates/lmscourseenrollmentsummary.html',
    standalone: false
})
export class LMSCourseEnrollmentSummary implements OnInit {

    /**
     * the config of the component, set by the componentset
     */
    public componentconfig: LMSEnrollmentSummaryConfigI;

    /**
     * the figures, empty while they are loaded
     */
    public figures: WritableSignal<LMSEnrollmentFigureI[]> = signal<LMSEnrollmentFigureI[]>([]);

    /**
     * the course
     */
    private model = inject(model);

    /**
     * counts the enrollments
     */
    private backend = inject(backend);

    /**
     * the labels of the statuses
     */
    private language = inject(language);

    /**
     * the tab container of the course, to switch to the tab of all enrollments
     */
    private tabContainer = inject(ObjectTabContainer, {optional: true});

    /**
     * ends the subscription when the summary is destroyed
     */
    private destroyRef = inject(DestroyRef);

    /**
     * counts the enrollments whenever the course is loaded
     */
    public ngOnInit(): void {
        this.model.data$.pipe(
            filter(() => !!this.model.id),
            switchMap(() => this.loadFigures()),
            takeUntilDestroyed(this.destroyRef)
        ).subscribe(figures => this.figures.set(figures));
    }

    /**
     * switches to the tab that lists all enrollments of the course
     */
    public showAll(): void {
        const tab = this.tabContainer?.tabs.find(candidate => candidate.name == this.componentconfig?.tab);
        if (tab) this.tabContainer.setActiveTab(tab.tabid);
    }

    /**
     * counts the enrollments in progress, completed, overdue and invited
     */
    private loadFigures(): Observable<LMSEnrollmentFigureI[]> {
        const statuses = this.language.getDisplayOptions('lmsenrollments_statuses');
        return forkJoin([
            this.count({fieldfilters: JSON.stringify({status: 'in_progress'})}),
            this.count({fieldfilters: JSON.stringify({status: 'completed'})}),
            this.count({modulefilter: this.componentconfig?.overduefilter}),
            this.count({fieldfilters: JSON.stringify({status: 'invited'})})
        ]).pipe(map(([inProgress, completed, overdue, invited]) => [
            {label: statuses.in_progress, count: inProgress, isAlert: false},
            {label: statuses.completed, count: completed, isAlert: false},
            {label: this.language.getLabel('LBL_OVERDUE'), count: overdue, isAlert: overdue > 0},
            {label: statuses.invited, count: invited, isAlert: false}
        ]));
    }

    /**
     * the number of enrollments of the course that match a filter
     * @param params the field filters or the module filter
     */
    private count(params: Record<string, string>): Observable<number> {
        return this.backend.getRequest(`module/LMSCourses/${this.model.id}/related/lmsenrollments`, {getcount: 1, limit: 1, ...params}).pipe(
            map((result: LMSRelatedCountI) => Number(result?.count) || 0)
        );
    }
}
