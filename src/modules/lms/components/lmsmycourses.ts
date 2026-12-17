/**
 * @module ModuleLMS
 */
import {Component, computed, inject, Injector, OnInit, Signal, signal, WritableSignal} from '@angular/core';
import {forkJoin, Observable, of} from 'rxjs';
import {catchError, switchMap} from 'rxjs/operators';
import {backend} from '../../../services/backend.service';
import {language} from '../../../services/language.service';
import {metadata} from '../../../services/metadata.service';
import {navigationtab} from '../../../services/navigationtab.service';
import {session} from '../../../services/session.service';
import {toast} from '../../../services/toast.service';
import {userpreferences} from '../../../services/userpreferences.service';
import {view} from '../../../services/view.service';
import {LMSLearningService, LMSMyCoursesSelectionService, LMSStepsService} from '../services/lms.service';
import {LMSAvailableCourseI, LMSBookableSessionI, LMSMyCoursesTabT, LMSMyEnrollmentI, LMSMyLearningHeaderI, LMSMyTrainingsI, LMSMyUnitCardI, LMSRowFieldsetsI, LMSRowModelProviderI, LMSTodaySessionViewI, LMSTrainingRowI} from '../interfaces/lms.interfaces';

declare var moment: any;

/**
 * the own courses of the participant as dashboard: the open enrollments on the left, the selected one on the right with the session of today, the progress per unit and the sessions to book
 */
@Component({
    selector: 'lms-my-courses',
    templateUrl: '../templates/lmsmycourses.html',
    providers: [LMSLearningService, LMSStepsService, view],
    standalone: false
})
export class LMSMyCourses implements OnInit {

    /**
     * true while the courses are loaded
     */
    public isLoading: WritableSignal<boolean> = signal<boolean>(true);

    /**
     * the fieldsets of an enrollment row, from the configuration of the component for the enrollments
     */
    public enrollmentFieldsets: LMSRowFieldsetsI = {};

    /**
     * the fieldsets of a course offered for enrollment, from the configuration of the component for the courses
     */
    public courseFieldsets: LMSRowFieldsetsI = {};

    /**
     * the enrollment records by their id, rendered by the fieldsets of the rows
     */
    public enrollmentRecords: WritableSignal<Record<string, LMSRowModelProviderI>> = signal<Record<string, LMSRowModelProviderI>>({});

    /**
     * the records of the courses offered for enrollment by their id, rendered by the fieldsets of the rows
     */
    public courseRecords: WritableSignal<Record<string, LMSRowModelProviderI>> = signal<Record<string, LMSRowModelProviderI>>({});

    /**
     * the open enrollments as rows
     */
    public rows: WritableSignal<LMSTrainingRowI[]> = signal<LMSTrainingRowI[]>([]);

    /**
     * the tab of the list on the left: active and pending, completed, or open for enrollment
     */
    public tab: WritableSignal<LMSMyCoursesTabT> = signal<LMSMyCoursesTabT>('active');

    /**
     * the enrollments that are enrolled or in progress; invitations and requests are on the tab of the courses open for enrollment
     */
    public activeRows: Signal<LMSTrainingRowI[]> = computed(() => this.rows().filter(row => ['enrolled', 'in_progress'].includes(row.enrollment.status)));

    /**
     * the completed enrollments
     */
    public completedRows: Signal<LMSTrainingRowI[]> = computed(() => this.rows().filter(row => row.enrollment.status == 'completed'));

    /**
     * the enrollments of the tab shown
     */
    public tabRows: Signal<LMSTrainingRowI[]> = computed(() => this.tab() == 'completed' ? this.completedRows() : this.activeRows());

    /**
     * the courses the employee can enroll in, request, accept an invitation for or has requested
     */
    public available: WritableSignal<LMSAvailableCourseI[]> = signal<LMSAvailableCourseI[]>([]);

    /**
     * the id of the course an enrollment is sent for
     */
    public enrollingCourseId: WritableSignal<string | undefined> = signal<string | undefined>(undefined);

    /**
     * the id of the selected enrollment
     */
    public selectedId: WritableSignal<string | undefined> = signal<string | undefined>(undefined);

    /**
     * the row of the selected enrollment
     */
    public selected: Signal<LMSTrainingRowI | undefined> = computed(() => this.rows().find(row => row.enrollment.id == this.selectedId()) ?? this.tabRows()[0]);

    /**
     * the units of the selected enrollment as cards
     */
    public cards: Signal<LMSMyUnitCardI[]> = computed(() => this.selected() ? this.learning.toUnitCards(this.selected().enrollment) : []);

    /**
     * the sessions of the classroom unit of the selected enrollment
     */
    public sessions: Signal<LMSBookableSessionI[]> = computed(() => this.selected() ? this.learning.getBookableSessions(this.selected().enrollment) : []);

    /**
     * the texts of the session of today of the selected enrollment
     */
    public today: Signal<LMSTodaySessionViewI | undefined> = computed(() => this.selected() ? this.buildToday(this.selected().enrollment) : undefined);

    /**
     * the header texts of the selected enrollment
     */
    public header: Signal<LMSMyLearningHeaderI> = computed(() => this.buildHeader(this.selected()?.enrollment));

    /**
     * the heading of the sessions and the sessions still to book of the selected enrollment
     */
    public booking: Signal<{title: string, toBook: string}> = computed(() => this.buildBooking(this.selected()?.enrollment));

    /**
     * loads the courses and builds the views
     */
    private learning = inject(LMSLearningService);

    /**
     * runs the steps
     */
    private steps = inject(LMSStepsService);

    /**
     * the enrollment chosen before the page opened
     */
    private selection = inject(LMSMyCoursesSelectionService);

    /**
     * the labels of the texts
     */
    private language = inject(language);

    /**
     * the title of the tab
     */
    private navigationtab = inject(navigationtab);

    /**
     * the name of the current user and the time zone
     */
    private session = inject(session);

    /**
     * reports a step that did not work
     */
    private toast = inject(toast);

    /**
     * the date and time formats of the user
     */
    private userpreferences = inject(userpreferences);

    /**
     * loads the records of the rows
     */
    private backend = inject(backend);

    /**
     * the fieldsets of the rows
     */
    private metadata = inject(metadata);

    /**
     * the view of the fieldsets of the rows, shown without labels
     */
    private view = inject(view);

    /**
     * the injector, so the modals of the steps are created in the context of the page
     */
    private injector = inject(Injector);

    /**
     * reads the fieldsets of the rows, takes over the enrollment chosen before and loads the courses
     */
    public ngOnInit(): void {
        this.navigationtab.setTabInfo({displayname: this.language.getLabel('LBL_LMS_MY_LEARNING')});
        this.view.displayLabels = false;
        this.enrollmentFieldsets = this.metadata.getComponentConfig('LMSMyCourses', 'LMSEnrollments') ?? {};
        this.courseFieldsets = this.metadata.getComponentConfig('LMSMyCourses', 'LMSCourses') ?? {};
        this.selectedId.set(this.selection.enrollmentId());
        this.selection.enrollmentId.set(undefined);
        if (this.selection.tab()) this.tab.set(this.selection.tab());
        this.selection.tab.set(undefined);
        this.learning.load().subscribe({
            next: trainings => this.setTrainings(trainings),
            error: () => this.isLoading.set(false)
        });
    }

    /**
     * selects an enrollment
     * @param row
     */
    public select(row: LMSTrainingRowI): void {
        this.selectedId.set(row.enrollment.id);
    }

    /**
     * runs the next step of an enrollment or books a session, and reloads the courses
     * @param row
     * @param sessionId the session to book
     */
    public runStep(row: LMSTrainingRowI, sessionId?: string): void {
        this.selectedId.set(row.enrollment.id);
        this.steps.run(this.learning.toStep(row.enrollment, sessionId), this.injector).pipe(
            switchMap(() => this.learning.load())
        ).subscribe({
            next: trainings => this.setTrainings(trainings),
            error: (error: {error?: {error?: {message?: string}}}) => this.toast.sendToast(error.error?.error?.message ?? this.language.getLabel('ERR_FAILED_TO_EXECUTE'), 'error')
        });
    }

    /**
     * books a session for the selected enrollment
     * @param bookable
     */
    public book(bookable: LMSBookableSessionI): void {
        this.runStep(this.selected(), bookable.id);
    }

    /**
     * enrolls the employee in a course, requests it or accepts the invitation, then reloads the courses and selects the new enrollment
     * @param course
     */
    public enroll(course: LMSAvailableCourseI): void {
        this.enrollingCourseId.set(course.courseId);
        this.learning.enroll(course.courseId).pipe(
            switchMap(result => {
                if (result.status == 'requested') {
                    this.toast.sendToast(this.language.getLabel('MSG_LMS_ENROLLMENT_REQUESTED'), 'success');
                } else {
                    this.selectedId.set(result.enrollmentId);
                    this.tab.set('active');
                }
                return this.learning.load();
            })
        ).subscribe({
            next: trainings => {
                this.enrollingCourseId.set(undefined);
                this.setTrainings(trainings);
            },
            error: (error: {error?: {error?: {message?: string}}}) => {
                this.enrollingCourseId.set(undefined);
                this.toast.sendToast(error.error?.error?.message ?? this.language.getLabel('ERR_FAILED_TO_EXECUTE'), 'error');
            }
        });
    }

    /**
     * the courses as rows and the courses offered for enrollment
     * @param trainings
     */
    private setTrainings(trainings: LMSMyTrainingsI): void {
        this.rows.set(trainings.enrollments.map(enrollment => this.learning.toRow(enrollment)));
        this.available.set(trainings.available ?? []);
        this.isLoading.set(false);
        this.loadRecords('LMSEnrollments', trainings.enrollments.map(enrollment => enrollment.id), this.enrollmentFieldsets, this.enrollmentRecords);
        this.loadRecords('LMSCourses', (trainings.available ?? []).map(course => course.courseId), this.courseFieldsets, this.courseRecords);
    }

    /**
     * loads the records the fieldsets of the rows render, as long as fieldsets are configured for the module
     * @param module
     * @param ids
     * @param fieldsets
     * @param records
     */
    private loadRecords(module: string, ids: string[], fieldsets: LMSRowFieldsetsI, records: WritableSignal<Record<string, LMSRowModelProviderI>>): void {
        if (!fieldsets.fieldset || ids.length == 0) return;

        forkJoin(ids.map(id => (this.backend.getRequest(`module/${module}/${id}`) as Observable<Record<string, unknown>>).pipe(catchError(() => of(undefined)))))
            .subscribe(rows => records.set(Object.fromEntries(rows.filter(row => !!row).map(row => [row.id as string, {module, id: row.id as string, data: row}]))));
    }

    /**
     * the header texts of an enrollment: overdue, its number and the participant
     * @param enrollment
     */
    private buildHeader(enrollment: LMSMyEnrollmentI | undefined): LMSMyLearningHeaderI {
        return {
            overdue: enrollment?.isOverdue ? this.language.getLabelFormatted('LBL_LMS_OVERDUE_SINCE', [moment(enrollment.dateDue).format(this.userpreferences.getDateFormat())]) : '',
            enrollment: enrollment ? this.language.getLabelFormatted('LBL_LMS_ENROLLMENT_N', [enrollment.enrollmentNo]) : '',
            person: this.session.authData.user?.full_name ?? this.session.authData.userName
        };
    }

    /**
     * the heading of the sessions and the sessions still to book of an enrollment
     * @param enrollment
     */
    private buildBooking(enrollment: LMSMyEnrollmentI | undefined): {title: string, toBook: string} {
        const unit = enrollment ? this.learning.getClassroomUnit(enrollment) : undefined;
        const toBook = unit ? this.learning.getSessionsToBook(unit) : 0;
        return {
            title: unit ? this.language.getLabelFormatted('LBL_LMS_BOOK_SESSIONS_OF', [unit.sequence]) : '',
            toBook: toBook > 0 ? this.language.getLabelFormatted('LBL_LMS_SESSIONS_TO_BOOK', [toBook]) : ''
        };
    }

    /**
     * the texts of the booked session of today, undefined when there is none
     * @param enrollment
     */
    private buildToday(enrollment: LMSMyEnrollmentI): LMSTodaySessionViewI | undefined {
        const today = enrollment.todaySession;
        if (!today) return undefined;

        const timeZone: string = this.session.getSessionData('timezone') || moment.tz.guess(true);
        const timeFormat = this.userpreferences.getTimeFormat();
        const start = moment.utc(today.dateStart).tz(timeZone);
        const end = moment.utc(today.dateEnd).tz(timeZone);
        return {
            day: start.format('DD'),
            month: start.format('MMM'),
            heading: [this.language.getLabel('LBL_TODAY'), this.language.getLabelFormatted('LBL_LMS_UNIT_N', [today.unitSequence]),
                      this.language.getLabelFormatted('LBL_LMS_SESSION_N_OF', [today.number, today.count])].join(' · '),
            title: [today.unitName, `${start.format(timeFormat)}–${end.format(timeFormat)}`, today.location].filter(part => !!part).join(' · '),
            details: [today.trainer, this.language.getLabelFormatted('LBL_LMS_CHECKIN_FROM', [start.clone().subtract(30, 'minutes').format(timeFormat)])].filter(part => !!part).join(' · ')
        };
    }
}
