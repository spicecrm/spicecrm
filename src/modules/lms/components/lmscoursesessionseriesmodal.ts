/**
 * @module ModuleLMS
 */
import {Component, ComponentRef, computed, inject, OnInit, output, Signal, signal, WritableSignal} from '@angular/core';
import {from, Observable} from 'rxjs';
import {concatMap, toArray} from 'rxjs/operators';
import {backend} from '../../../services/backend.service';
import {broadcast} from '../../../services/broadcast.service';
import {language} from '../../../services/language.service';
import {modelutilities} from '../../../services/modelutilities.service';
import {session} from '../../../services/session.service';
import {toast} from '../../../services/toast.service';
import {LMSClassroomUnitI, LMSRecordT, LMSSessionSeriesI} from '../interfaces/lms.interfaces';

declare var moment: any;

/**
 * creates a series of sessions of a classroom unit of a course: the first day and time, the length, the number of sessions and the days between them
 */
@Component({
    selector: 'lms-course-session-series-modal',
    templateUrl: '../templates/lmscoursesessionseriesmodal.html',
    standalone: false
})
export class LMSCourseSessionSeriesModal implements OnInit {

    /**
     * emits the number of created sessions once the modal is closed
     */
    public response = output<number>();

    /**
     * the id of the course, set by the caller
     */
    public courseId: string;

    /**
     * the classroom units of the course
     */
    public units: WritableSignal<LMSClassroomUnitI[]> = signal<LMSClassroomUnitI[]>([]);

    /**
     * the entries of the series
     */
    public series: WritableSignal<LMSSessionSeriesI> = signal<LMSSessionSeriesI>({unitId: '', firstDate: undefined, startTime: undefined, duration: 120, count: 1, interval: 7, location: '', capacity: 10});

    /**
     * true while the sessions are created
     */
    public isSaving: WritableSignal<boolean> = signal<boolean>(false);

    /**
     * true when every entry needed for the series is filled
     */
    public isComplete: Signal<boolean> = computed(() => {
        const series = this.series();
        return !!series.unitId && !!series.firstDate?.isValid() && !!series.startTime?.isValid() && series.duration > 0 && series.count > 0 && series.interval >= 0;
    });

    /**
     * the reference of the modal, set by the modal service
     */
    public self: ComponentRef<this>;

    /**
     * loads the units and saves the sessions
     */
    private backend = inject(backend);

    /**
     * tells the related lists to reload
     */
    private broadcast = inject(broadcast);

    /**
     * the labels of the toast
     */
    private language = inject(language);

    /**
     * creates the ids of the sessions and the series
     */
    private modelutilities = inject(modelutilities);

    /**
     * the time zone of the user
     */
    private session = inject(session);

    /**
     * reports sessions that could not be created
     */
    private toast = inject(toast);

    /**
     * loads the classroom units of the course
     */
    public ngOnInit(): void {
        this.backend.getRequest(`module/LMSCourses/${this.courseId}/related/lmscourseunits`).subscribe((rows: LMSRecordT[]) => {
            const units = Object.values(rows ?? {}).filter(unit => unit.delivery == 'classroom')
                .map(unit => ({id: unit.id as string, name: unit.name as string, capacity: Number(unit.default_capacity) || 10}));
            this.units.set(units);
            if (units.length == 1) this.selectUnit(units[0].id);
        });
    }

    /**
     * changes one entry of the series
     * @param field
     * @param value
     */
    public setEntry<K extends keyof LMSSessionSeriesI>(field: K, value: LMSSessionSeriesI[K]): void {
        this.series.update(series => ({...series, [field]: value}));
    }

    /**
     * selects the unit and takes over its default seats
     * @param unitId
     */
    public selectUnit(unitId: string): void {
        const unit = this.units().find(candidate => candidate.id == unitId);
        this.series.update(series => ({...series, unitId, capacity: unit?.capacity ?? series.capacity}));
    }

    /**
     * creates the sessions of the series one after the other, then closes the modal
     */
    public create(): void {
        this.isSaving.set(true);
        from(this.buildSessions()).pipe(
            concatMap(record => this.backend.postRequest(`module/LMSCourseSessions/${record.id}`, {}, record) as Observable<LMSRecordT>),
            toArray()
        ).subscribe({
            next: (sessions: LMSRecordT[]) => {
                this.broadcast.broadcastMessage('relatedmodels.reload', {module: 'LMSCourseSessions'});
                this.toast.sendToast(this.language.getLabelFormatted('MSG_LMS_SERIES_CREATED', [sessions.length]), 'success');
                this.close(sessions.length);
            },
            error: () => {
                this.isSaving.set(false);
                this.toast.sendToast('ERR_FAILED_TO_EXECUTE', 'error');
            }
        });
    }

    /**
     * closes the modal
     * @param created the number of created sessions
     */
    public close(created: number = 0): void {
        this.response.emit(created);
        this.self.destroy();
    }

    /**
     * the records of the sessions of the series, the times converted from the time zone of the user to UTC
     */
    private buildSessions(): LMSRecordT[] {
        const series = this.series();
        const timeZone: string = this.session.getSessionData('timezone') || moment.tz.guess(true);
        const first = moment.tz(`${series.firstDate.format('YYYY-MM-DD')} ${series.startTime.format('HH:mm')}`, 'YYYY-MM-DD HH:mm', timeZone);
        const seriesId: string = this.modelutilities.generateGuid();
        return Array.from({length: series.count}, (_, index) => {
            const start = first.clone().add(index * series.interval, 'days');
            return {
                id: this.modelutilities.generateGuid(),
                lmscourseunit_id: series.unitId,
                date_start: start.clone().utc().format('YYYY-MM-DD HH:mm:ss'),
                date_end: start.clone().add(series.duration, 'minutes').utc().format('YYYY-MM-DD HH:mm:ss'),
                location: series.location,
                capacity: series.capacity,
                status: 'planned',
                series_id: series.count > 1 ? seriesId : null
            };
        });
    }
}
