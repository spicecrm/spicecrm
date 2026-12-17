/**
 * @module ModuleLMS
 */
import {Component, computed, inject, Signal, signal, viewChild, WritableSignal} from '@angular/core';
import {toSignal} from '@angular/core/rxjs-interop';
import {combineLatest, Observable, of} from 'rxjs';
import {catchError, distinctUntilChanged, filter, map, startWith, switchMap} from 'rxjs/operators';
import {backend} from '../../../services/backend.service';
import {broadcast} from '../../../services/broadcast.service';
import {model} from '../../../services/model.service';
import {language} from '../../../services/language.service';
import {ObjectRelatedlistFlow} from '../../../objectcomponents/components/objectrelatedlistflow';
import {ObjectRelatedlistFlowConfigI, ObjectRelatedlistFlowStatusI} from '../../../objectcomponents/interfaces/objectcomponents.interfaces';
import {LMSSessionFilterValuesI, LMSSessionUnitOptionI} from '../interfaces/lms.interfaces';

/**
 * the sessions of a course as flow, filtered in the header by unit and status; a filter offers only the values the sessions have and is disabled with less than two
 */
@Component({
    selector: 'lms-course-sessions-flow',
    templateUrl: '../templates/lmscoursesessionsflow.html',
    standalone: false
})
export class LMSCourseSessionsFlow {

    /**
     * the config of the flow, as for the object related list flow; set by the dynamic component, which assigns it directly
     */
    public componentconfig: ObjectRelatedlistFlowConfigI;

    /**
     * the id of the unit the sessions are filtered by, empty for all units
     */
    public unitId: WritableSignal<string> = signal<string>('');

    /**
     * the status the sessions are filtered by, empty for all statuses
     */
    public status: WritableSignal<string> = signal<string>('');

    /**
     * the course
     */
    private model = inject(model);

    /**
     * the backend service
     */
    private backend = inject(backend);

    /**
     * reports saved and deleted sessions, the filter values are loaded again then
     */
    private broadcast = inject(broadcast);

    /**
     * translates the labels of the options
     */
    private language = inject(language);

    /**
     * the flow showing the sessions
     */
    private flow = viewChild(ObjectRelatedlistFlow);

    /**
     * the unit and the status of every session of the course, loaded again when a session is saved or deleted
     */
    private sessions: Signal<LMSSessionFilterValuesI[]> = toSignal(combineLatest([
        this.model.data$.pipe(map(data => data?.id as string), filter(courseId => !!courseId), distinctUntilChanged()),
        this.broadcast.message$.pipe(
            filter(message => ['model.save', 'model.delete'].includes(message.messagetype) && message.messagedata?.module == 'LMSCourseSessions'),
            startWith(null)
        )
    ]).pipe(switchMap(([courseId]) => this.loadSessions(courseId))), {initialValue: []});

    /**
     * the units the sessions of the course belong to, by name
     */
    public units: Signal<LMSSessionUnitOptionI[]> = computed(() => {
        const units = new Map<string, string>();
        this.sessions().filter(session => !!session.lmscourseunit_id).forEach(session => units.set(session.lmscourseunit_id, session.lmscourseunit_name));
        return [...units].map(([id, name]) => ({id, name})).sort((a, b) => a.name.localeCompare(b.name));
    });

    /**
     * the statuses the sessions of the course have, in the sequence of their domain with their translated label
     */
    public statusOptions: Signal<ObjectRelatedlistFlowStatusI[]> = computed(() => {
        const statuses = new Set(this.sessions().map(session => session.status));
        return (this.flow()?.statusOptions ?? []).filter(option => statuses.has(option.value)).map(option => ({...option, label: this.language.getLabel(option.label)}));
    });

    /**
     * true while the sessions belong to less than two units and the unit filter has nothing to choose from
     */
    public isUnitFilterDisabled: Signal<boolean> = computed(() => this.units().length < 2 && !this.unitId());

    /**
     * true while the sessions have less than two statuses and the status filter has nothing to choose from
     */
    public isStatusFilterDisabled: Signal<boolean> = computed(() => this.statusOptions().length < 2 && !this.status());

    /**
     * the option showing the sessions of all units
     */
    public allUnitsLabel: string = `${this.language.getLabel('LBL_COURSE_UNIT')}: ${this.language.getLabel('LBL_ALL')}`;

    /**
     * the option showing the sessions of all statuses
     */
    public allStatusesLabel: string = `${this.language.getLabel('LBL_STATUS')}: ${this.language.getLabel('LBL_ALL')}`;

    /**
     * the unit and the status of every session of a course
     * @param courseId
     */
    private loadSessions(courseId: string): Observable<LMSSessionFilterValuesI[]> {
        type SessionRowsT = Record<string, LMSSessionFilterValuesI>;
        return (this.backend.getRequest(`module/LMSCourses/${courseId}/related/lmscoursesessions`, {limit: 500}) as Observable<SessionRowsT | {list: SessionRowsT}>).pipe(
            map(response => Object.values(('list' in response ? response.list : response) ?? {})
                .map(session => ({lmscourseunit_id: session.lmscourseunit_id, lmscourseunit_name: session.lmscourseunit_name, status: session.status}))),
            catchError(() => of([]))
        );
    }

    /**
     * filters the sessions by a unit and reloads them
     * @param unitId
     */
    public setUnit(unitId: string): void {
        this.unitId.set(unitId);
        this.applyFilters();
    }

    /**
     * filters the sessions by a status and reloads them
     * @param status
     */
    public setStatus(status: string): void {
        this.status.set(status);
        this.applyFilters();
    }

    /**
     * hands the chosen unit and status to the related models of the flow and reloads the sessions
     */
    private applyFilters(): void {
        const relatedmodels = this.flow()?.relatedmodels;
        if (!relatedmodels) return;

        relatedmodels.fieldfilters = {
            ...(this.unitId() ? {lmscourseunit_id: this.unitId()} : {}),
            ...(this.status() ? {status: this.status()} : {})
        };
        relatedmodels.getData();
    }
}
