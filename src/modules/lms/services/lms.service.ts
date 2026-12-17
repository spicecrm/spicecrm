/**
 * @module ModuleLMS
 */
import {ComponentRef, inject, Injectable, Injector, OutputRef, signal, Type, WritableSignal} from '@angular/core';
import {outputToObservable} from '@angular/core/rxjs-interop';
import {Observable, of} from 'rxjs';
import {filter, switchMap, take, tap} from 'rxjs/operators';
import {backend} from '../../../services/backend.service';
import {language} from '../../../services/language.service';
import {modal} from '../../../services/modal.service';
import {toast} from '../../../services/toast.service';
import {session} from '../../../services/session.service';
import {userpreferences} from '../../../services/userpreferences.service';
import {LMSUnitLaunchModal} from '../components/lmsunitlaunchmodal';
import {LMSUnitAssessmentModal} from '../components/lmsunitassessmentmodal';
import {LMSUnitSessionsModal} from '../components/lmsunitsessionsmodal';
import {
    LMSBookableSessionI, LMSMyEnrollmentI, LMSMySkillI, LMSMySkillRowI, LMSMyTrainingsI, LMSMyUnitCardI, LMSSelfEnrollmentResultI, LMSDocumentConfirmModalI, LMSUnitDocumentI, LMSMyUnitI, LMSQuestionnaireAttemptI, LMSQuestionnaireFillOutI,
    LMSQuestionnaireResultI, LMSSessionCheckinI, LMSStepI, LMSTrainingRowI, LMSUnitLaunchI,
    LMSMyCoursesTabT
} from '../interfaces/lms.interfaces';

declare var moment: any;

/**
 * runs the steps of a participant on a unit: launch an online unit, take the assessment, read the documents, choose or book a session, check in
 */
@Injectable()
export class LMSStepsService {

    /**
     * starts the launch, books and checks in
     */
    private backend = inject(backend);

    /**
     * the labels of the toasts
     */
    private language = inject(language);

    /**
     * opens the modals of the steps
     */
    private modal = inject(modal);

    /**
     * confirms a booking or a check-in
     */
    private toast = inject(toast);

    /**
     * runs a step and completes once it is done, e.g. when its modal is closed
     * @param step
     * @param injector the injector of the caller, so the modals share its model
     */
    public run(step: LMSStepI, injector: Injector): Observable<unknown> {
        switch (step.type) {
            case 'launch':
                return this.launch(step, injector);
            case 'assessment':
                return this.openModal(LMSUnitAssessmentModal, injector, modalRef => modalRef.instance.progressId = step.progressId);
            case 'questionnaire':
                return this.fillInQuestionnaire(step);
            case 'read':
                return this.readDocuments(step.progressId);
            case 'book':
                return step.sessionId ? this.book(step.sessionId, step.enrollmentId) : this.openModal(LMSUnitSessionsModal, injector, modalRef => {
                    modalRef.instance.unitId = step.unitId;
                    modalRef.instance.enrollmentId = step.enrollmentId;
                });
            case 'checkin':
                return this.checkIn(step.sessionId);
        }
    }

    /**
     * opens the confirmation dialog of Document Management with the documents of a self-study unit, in sequence when the unit enforces it, and updates the unit from the confirmations once it is closed
     * @param progressId
     */
    private readDocuments(progressId: string): Observable<unknown> {
        return (this.backend.getRequest(`module/LMSUnitProgress/${progressId}/documents`) as Observable<LMSUnitDocumentI[]>).pipe(
            switchMap(documents => (this.modal.openModal('DocumentRevisionsConfirmModal') as Observable<ComponentRef<LMSDocumentConfirmModalI>>).pipe(
                tap(confirmModal => {
                    confirmModal.instance.revisions = documents.filter(document => !!document.revisionId)
                        .map(document => ({revisionId: document.revisionId, name: document.name, revision: document.revision, confirmedAt: document.confirmedAt}));
                    confirmModal.instance.isSequential = documents.some(document => !document.isUnlocked);
                }),
                switchMap(confirmModal => outputToObservable(confirmModal.instance.response))
            )),
            switchMap(() => this.backend.postRequest(`module/LMSUnitProgress/${progressId}/documents`))
        );
    }

    /**
     * starts the launch of an online unit and shows it in the modal, or in a new window when the unit says so
     * @param step
     * @param injector
     */
    private launch(step: LMSStepI, injector: Injector): Observable<unknown> {
        // the window is opened before the request so the popup blocker counts it as part of the click
        const launchWindow: Window | null = step.isLaunchedInWindow ? window.open('', '_blank') : null;
        return this.backend.postRequest(`module/LMSUnitProgress/${step.progressId}/ltilaunch`).pipe(
            switchMap((launch: LMSUnitLaunchI) => {
                if (!launchWindow) {
                    return this.openModal(LMSUnitLaunchModal, injector, modalRef => {
                        modalRef.instance.title.set(step.unitName ?? '');
                        modalRef.instance.launchUrl.set(launch.url);
                        modalRef.instance.progressId = step.progressId;
                    });
                }
                launchWindow.location.href = launch.url;
                return of(true);
            })
        );
    }

    /**
     * starts a questionnaire attempt, opens the questionnaire of the questionnaires module with the attempt as parent, and evaluates the attempt once the questionnaire is completed
     * @param step
     */
    private fillInQuestionnaire(step: LMSStepI): Observable<unknown> {
        return (this.backend.postRequest(`module/LMSUnitProgress/${step.progressId}/questionnaire`) as Observable<LMSQuestionnaireAttemptI>).pipe(
            switchMap(attempt => (this.modal.openModal('QuestionnaireFillOutModal') as Observable<ComponentRef<LMSQuestionnaireFillOutI>>).pipe(
                tap(fillOut => {
                    fillOut.instance.questionnaireId = attempt.questionnaireId;
                    fillOut.instance.parentType = 'SkillAssessments';
                    fillOut.instance.parentId = attempt.skillAssessmentId;
                }),
                switchMap(fillOut => fillOut.instance.saved$),
                filter(isCompleted => isCompleted),
                take(1),
                switchMap(() => this.backend.postRequest(`module/SkillAssessments/${attempt.skillAssessmentId}/questionnaire/complete`) as Observable<LMSQuestionnaireResultI>)
            )),
            tap((result: LMSQuestionnaireResultI) => this.toast.sendToast(this.language.getLabelFormatted(result.passed ? 'MSG_QUESTIONNAIRE_PASSED' : 'MSG_QUESTIONNAIRE_FAILED', [result.points, result.passScore]), result.passed ? 'success' : 'warning'))
        );
    }

    /**
     * books a seat of a session for an enrollment
     * @param sessionId
     * @param enrollmentId
     */
    private book(sessionId: string, enrollmentId: string): Observable<unknown> {
        return this.backend.postRequest(`module/LMSCourseSessions/${sessionId}/booking`, {}, {enrollmentId}).pipe(
            tap(() => this.toast.sendToast(this.language.getLabel('MSG_LMS_BOOKED'), 'success'))
        );
    }

    /**
     * checks the participant in for a session
     * @param sessionId
     */
    private checkIn(sessionId: string): Observable<LMSSessionCheckinI> {
        return this.backend.postRequest(`module/LMSCourseSessions/${sessionId}/checkin`).pipe(
            tap((checkin: LMSSessionCheckinI) => this.toast.sendToast(this.language.getLabelFormatted('MSG_LMS_CHECKED_IN', [checkin.session]), 'success'))
        );
    }

    /**
     * opens a modal of the module and completes once it responds
     * @param component
     * @param injector
     * @param prepare sets the inputs of the modal
     */
    private openModal<T extends {response: OutputRef<unknown>}>(component: Type<T>, injector: Injector, prepare: (modalRef: ComponentRef<T>) => void): Observable<unknown> {
        return this.modal.openStaticModal(component, false, injector).pipe(
            tap((modalRef: ComponentRef<T>) => prepare(modalRef)),
            switchMap((modalRef: ComponentRef<T>) => outputToObservable(modalRef.instance.response))
        );
    }
}

/**
 * the learning of the current user: loads the open enrollments and skills, and builds the rows, unit cards, sessions and skill rows the participant views show
 */
@Injectable()
export class LMSLearningService {

    /**
     * the colours of the course avatars, one per course by its name
     */
    private static readonly AVATAR_COLORS: string[] = ['#f38303', '#0176d3', '#5867e8', '#2e844a', '#ba0517', '#06a59a'];

    /**
     * the days before the due date from which the due date is shown
     */
    private static readonly DUE_SOON_DAYS: number = 30;

    /**
     * the days before the expiry of a skill from which it is shown as expiring
     */
    private static readonly EXPIRES_SOON_DAYS: number = 90;

    /**
     * the sessions offered as chips in the dashlet
     */
    private static readonly CHIP_SESSIONS: number = 3;

    /**
     * loads the learning of the current user
     */
    private backend = inject(backend);

    /**
     * the labels of the texts
     */
    private language = inject(language);

    /**
     * the time zone of the user
     */
    private session = inject(session);

    /**
     * the date and time formats of the user
     */
    private userpreferences = inject(userpreferences);

    /**
     * the open enrollments and the skills of the current user
     */
    public load(): Observable<LMSMyTrainingsI> {
        return this.backend.getRequest('module/LMSEnrollments/my') as Observable<LMSMyTrainingsI>;
    }

    /**
     * enrolls the current employee in a course: enrolled at once, requested for approval, or the invitation accepted
     * @param courseId
     */
    public enroll(courseId: string): Observable<LMSSelfEnrollmentResultI> {
        return this.backend.postRequest(`module/LMSCourses/${courseId}/enrollment`) as Observable<LMSSelfEnrollmentResultI>;
    }

    /**
     * an open enrollment as row: avatar, badge, the unit the participant works on, its progress and the next step
     * @param enrollment
     */
    public toRow(enrollment: LMSMyEnrollmentI): LMSTrainingRowI {
        const unit = this.getFocusUnit(enrollment);
        const progress = this.getProgress(enrollment, unit);
        return {
            enrollment,
            initials: enrollment.courseName.split(/\s+/).filter(word => !!word).slice(0, 2).map(word => word[0].toUpperCase()).join(''),
            color: LMSLearningService.AVATAR_COLORS[[...enrollment.courseName].reduce((sum, char) => sum + char.charCodeAt(0), 0) % LMSLearningService.AVATAR_COLORS.length],
            ...this.getBadge(enrollment, unit),
            line: ['requested', 'invited', 'completed'].includes(enrollment.status) ? this.getStatusLine(enrollment)
                : unit ? [this.language.getLabelFormatted('LBL_LMS_UNIT_N', [unit.sequence]), unit.name, this.getUnitLine(enrollment, unit)].filter(part => !!part).join(' · ') : '',
            percent: progress.total ? Math.round(progress.done / progress.total * 100) : 0,
            progressLabel: `${progress.done} / ${progress.total} ${progress.label}`,
            actionLabel: this.getActionLabel(enrollment),
            isUrgent: enrollment.action?.type == 'checkin',
            sessions: enrollment.action?.type == 'book' ? this.getBookableSessions(enrollment).filter(session => !session.isBooked).slice(0, LMSLearningService.CHIP_SESSIONS) : []
        };
    }

    /**
     * the units of an enrollment as cards: done, the one worked on, still to do
     * @param enrollment
     */
    public toUnitCards(enrollment: LMSMyEnrollmentI): LMSMyUnitCardI[] {
        const statuses = this.language.getDisplayOptions('lmsunitprogress_statuses');
        const actionLabel = this.getActionLabel(enrollment);
        return enrollment.units.map(unit => ({
            unit,
            deliveryLabel: this.language.getFieldDisplayOptionValue('LMSCourseUnits', 'delivery', unit.delivery),
            deliveryColor: this.getDeliveryColor(unit.delivery),
            actionLabel: unit.progressId == enrollment.action?.progressId ? actionLabel : '',
            state: unit.status == 'completed' ? 'done' : unit.status == 'locked' ? 'todo' : 'current',
            detail: unit.status == 'completed' ? this.language.getLabelFormatted('LBL_LMS_COMPLETED_ON', [unit.dateCompleted ? moment(unit.dateCompleted).format(this.userpreferences.getDateFormat()) : ''])
                : unit.status == 'locked' ? statuses.locked ?? '' : this.getUnitLine(enrollment, unit) || (statuses[unit.status] ?? '')
        }));
    }

    /**
     * the sessions of the classroom unit the participant books or attends, held ones included, as rows; bookable only while the unit needs more sessions
     * @param enrollment
     */
    public getBookableSessions(enrollment: LMSMyEnrollmentI): LMSBookableSessionI[] {
        const unit = this.getClassroomUnit(enrollment);
        const needsMore = !!unit && this.getSessionsToBook(unit) > 0;
        const timeZone: string = this.session.getSessionData('timezone') || moment.tz.guess(true);
        return (unit?.sessions ?? []).map(session => {
            const start = moment.utc(session.dateStart).tz(timeZone);
            const end = moment.utc(session.dateEnd).tz(timeZone);
            const freeSeats = Math.max(0, session.capacity - session.booked);
            return {
                id: session.id,
                label: start.format('dd DD.MM. ') + start.format(this.userpreferences.getTimeFormat()),
                date: start.format('dd ' + this.userpreferences.getDateFormat()),
                time: `${start.format(this.userpreferences.getTimeFormat())} – ${end.format(this.userpreferences.getTimeFormat())}`,
                location: session.location,
                trainer: session.trainer,
                seatsLabel: freeSeats > 0 ? this.language.getLabelFormatted('LBL_LMS_FREE_SEATS', [freeSeats]) : this.language.getLabel('LBL_LMS_FULL'),
                occupancyLabel: this.language.getLabelFormatted('LBL_LMS_SEATS_TAKEN', [session.booked, session.capacity]),
                occupancy: session.capacity ? Math.round(session.booked / session.capacity * 100) : 0,
                isBooked: !!session.attendance,
                isBookable: needsMore && !session.attendance && session.isBookable,
                isFull: freeSeats == 0
            };
        });
    }

    /**
     * the classroom unit whose sessions the participant books: the unit of a booking step, else the first open classroom unit
     * @param enrollment
     */
    public getClassroomUnit(enrollment: LMSMyEnrollmentI): LMSMyUnitI | undefined {
        return enrollment.units.find(unit => unit.unitId == enrollment.action?.unitId && unit.delivery == 'classroom')
            ?? enrollment.units.find(unit => unit.delivery == 'classroom' && !['locked', 'completed'].includes(unit.status));
    }

    /**
     * the sessions the classroom unit still needs booked
     * @param unit
     */
    public getSessionsToBook(unit: LMSMyUnitI): number {
        return Math.max(0, unit.requiredSessions - unit.sessions.filter(session => !!session.attendance).length);
    }

    /**
     * the step to run for the next step of an enrollment, or for booking one of its sessions
     * @param enrollment
     * @param sessionId the session to book, when a chip was chosen
     */
    public toStep(enrollment: LMSMyEnrollmentI, sessionId?: string): LMSStepI {
        const action = enrollment.action;
        const unit = enrollment.units.find(candidate => candidate.progressId == action?.progressId);
        return {
            type: sessionId ? 'book' : action.type, progressId: action?.progressId ?? undefined, unitId: action?.unitId ?? undefined, enrollmentId: enrollment.id,
            sessionId: sessionId ?? action?.sessionId ?? undefined, unitName: unit?.name, isLaunchedInWindow: unit?.isLaunchedInWindow
        };
    }

    /**
     * the skills of the current user as rows, with their level and expiry
     * @param skills
     */
    public toSkillRows(skills: LMSMySkillI[]): LMSMySkillRowI[] {
        const levels = this.language.getDisplayOptions('hcmskill_level');
        const today = moment().format('YYYY-MM-DD');
        const soon = moment().add(LMSLearningService.EXPIRES_SOON_DAYS, 'days').format('YYYY-MM-DD');
        return skills.map(skill => {
            const expiry = skill.validUntil ? moment(skill.validUntil).format(this.userpreferences.getDateFormat()) : '';
            const theme: LMSMySkillRowI['expiryTheme'] = !skill.validUntil || skill.validUntil > soon ? 'neutral' : skill.validUntil < today ? 'error' : 'warning';
            return {
                name: this.language.getLabel(skill.name),
                levelShort: skill.levelNumber ? `L${skill.levelNumber}` : '',
                levelLabel: levels[skill.level] ?? skill.level,
                expiryLabel: !skill.validUntil ? '' : theme == 'error' ? this.language.getLabel('LBL_LMS_EXPIRED')
                    : this.language.getLabelFormatted(theme == 'warning' ? 'LBL_LMS_EXPIRES_ON' : 'LBL_LMS_VALID_UNTIL_ON', [expiry]),
                expiryTheme: theme
            };
        });
    }

    /**
     * the unit the participant works on: the unit of the next step, else the current one
     * @param enrollment
     */
    private getFocusUnit(enrollment: LMSMyEnrollmentI): LMSMyUnitI | undefined {
        if (enrollment.todaySession) return enrollment.units.find(unit => unit.sequence == enrollment.todaySession.unitSequence);
        return enrollment.units.find(unit => unit.progressId == enrollment.action?.progressId) ?? enrollment.units.find(unit => unit.progressId == enrollment.currentProgressId);
    }

    /**
     * the badge of an enrollment: today's session, overdue, due soon, else the delivery of the unit worked on
     * @param enrollment
     * @param unit
     */
    private getBadge(enrollment: LMSMyEnrollmentI, unit: LMSMyUnitI | undefined): Pick<LMSTrainingRowI, 'badge' | 'badgeTheme'> {
        if (enrollment.todaySession) {
            const timeZone: string = this.session.getSessionData('timezone') || moment.tz.guess(true);
            const start = moment.utc(enrollment.todaySession.dateStart).tz(timeZone).format(this.userpreferences.getTimeFormat());
            return {badge: this.language.getLabelFormatted('LBL_LMS_TODAY_AT', [start]), badgeTheme: 'info'};
        }
        if (enrollment.isOverdue) return {badge: this.language.getLabel('LBL_OVERDUE'), badgeTheme: 'error'};
        if (enrollment.dateDue && moment(enrollment.dateDue).diff(moment(), 'days') <= LMSLearningService.DUE_SOON_DAYS) {
            return {badge: this.language.getLabelFormatted('LBL_LMS_DUE_ON', [moment(enrollment.dateDue).format('DD.MM.')]), badgeTheme: 'warning'};
        }
        const deliveries = this.language.getDisplayOptions('lmscourseunits_deliveries');
        return {badge: unit ? deliveries[unit.delivery] ?? '' : '', badgeTheme: 'neutral'};
    }

    /**
     * where the participant stands on a unit: the session of today, the documents or the attempts
     * @param enrollment
     * @param unit
     */
    private getUnitLine(enrollment: LMSMyEnrollmentI, unit: LMSMyUnitI): string {
        switch (unit.delivery) {
            case 'classroom': {
                if (enrollment.todaySession && enrollment.todaySession.unitSequence == unit.sequence) {
                    return this.language.getLabelFormatted('LBL_LMS_SESSION_N_OF', [enrollment.todaySession.number, enrollment.todaySession.count]);
                }
                const toBook = this.getSessionsToBook(unit);
                return toBook > 0 ? this.language.getLabelFormatted('LBL_LMS_SESSIONS_TO_BOOK', [toBook])
                    : this.language.getLabelFormatted('LBL_LMS_SESSIONS_ATTENDED', [unit.sessions.filter(session => session.attendance == 'attended' || session.attendance == 'completed').length, unit.requiredSessions]);
            }
            case 'self_study': {
                const next = unit.documents.findIndex(document => !document.isConfirmed);
                return next < 0 ? this.language.getLabelFormatted('LBL_LMS_DOCUMENTS_CONFIRMED', [unit.documents.length, unit.documents.length])
                    : this.language.getLabelFormatted('LBL_LMS_DOCUMENT_OF', [next + 1, unit.documents.length, unit.documents[next].name]);
            }
            case 'skill_assessment':
            case 'questionnaire':
                return unit.attempts > 0 ? `${unit.attempts} ${this.language.getLabel('LBL_ATTEMPTS')}` : '';
            default:
                return '';
        }
    }

    /**
     * the progress shown on a row: the sessions of a classroom unit, the documents of a self-study unit, else the units of the course
     * @param enrollment
     * @param unit
     */
    private getProgress(enrollment: LMSMyEnrollmentI, unit: LMSMyUnitI | undefined): {done: number, total: number, label: string} {
        if (unit?.delivery == 'classroom') {
            return {done: unit.sessions.filter(session => session.attendance == 'completed').length, total: unit.requiredSessions, label: this.language.getLabel('LBL_LMS_SESSIONS')};
        }
        if (unit?.delivery == 'self_study') {
            return {done: unit.documents.filter(document => document.isConfirmed).length, total: unit.documents.length, label: this.language.getLabel('LBL_DOCUMENTS')};
        }
        return {done: enrollment.units.filter(candidate => candidate.status == 'completed').length, total: enrollment.units.length, label: this.language.getLabel('LBL_LMS_UNITS')};
    }

    /**
     * the status of a requested, invited or completed enrollment as line, the completion with its date
     * @param enrollment
     */
    private getStatusLine(enrollment: LMSMyEnrollmentI): string {
        if (enrollment.status == 'completed' && enrollment.dateCompleted) {
            return this.language.getLabelFormatted('LBL_LMS_COMPLETED_ON', [moment(enrollment.dateCompleted).format(this.userpreferences.getDateFormat())]);
        }
        return this.language.getDisplayOptions('lmsenrollments_statuses')[enrollment.status] ?? enrollment.status;
    }

    /**
     * the colour of a delivery of a unit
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
     * the label of the button of the next step; a booking shows sessions instead
     * @param enrollment
     */
    private getActionLabel(enrollment: LMSMyEnrollmentI): string {
        const unit = enrollment.units.find(candidate => candidate.progressId == enrollment.action?.progressId);
        switch (enrollment.action?.type) {
            case 'checkin':
                return 'LBL_LMS_CHECK_IN';
            case 'launch':
                return unit?.status == 'open' ? 'LBL_LMS_START_UNIT' : 'LBL_LMS_CONTINUE_UNIT';
            case 'read':
                return 'LBL_LMS_READ_AND_CONFIRM';
            case 'assessment':
                return 'LBL_LMS_START_ASSESSMENT';
            case 'questionnaire':
                return 'LBL_LMS_FILL_IN_QUESTIONNAIRE';
            default:
                return '';
        }
    }
}

/**
 * hands the enrollment chosen elsewhere, e.g. in the dashlet, over to the page of the own courses, since the route carries no id
 */
@Injectable({providedIn: 'root'})
export class LMSMyCoursesSelectionService {

    /**
     * the enrollment the page of the own courses selects when it opens, undefined for the first
     */
    public enrollmentId: WritableSignal<string | undefined> = signal<string | undefined>(undefined);

    /**
     * the tab the page of the own courses opens on, undefined for the first
     */
    public tab: WritableSignal<LMSMyCoursesTabT | undefined> = signal<LMSMyCoursesTabT | undefined>(undefined);
}
