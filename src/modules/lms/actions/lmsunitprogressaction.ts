/**
 * @module ModuleLMS
 */
import {Component, DestroyRef, inject, Injector, OnInit, signal, WritableSignal} from '@angular/core';
import {takeUntilDestroyed} from '@angular/core/rxjs-interop';
import {forkJoin, merge, Observable, of, Subject} from 'rxjs';
import {filter, map, switchMap} from 'rxjs/operators';
import {ObjectActionSetItemBase} from '../../../objectcomponents/interfaces/objectactionsetitembase';
import {backend} from '../../../services/backend.service';
import {broadcast} from '../../../services/broadcast.service';
import {language} from '../../../services/language.service';
import {session} from '../../../services/session.service';
import {toast} from '../../../services/toast.service';
import {LMSStepsService} from '../services/lms.service';
import {LMSRecordT, LMSStepI, LMSUnitActionContextI, LMSUnitActionT} from '../interfaces/lms.interfaces';

declare var moment: any;

/**
 * the next step of a unit for its participant on the progress card: start or continue an online unit, take the assessment, fill in the questionnaire, read the documents, book a session or check in; hidden for everyone else
 */
@Component({
    selector: 'lms-unit-progress-action',
    templateUrl: '../templates/lmsunitprogressaction.html',
    providers: [LMSStepsService],
    standalone: false
})
export class LMSUnitProgressAction extends ObjectActionSetItemBase implements OnInit {

    /**
     * the participant only needs to see the progress
     */
    public aclAction: string = 'view';

    /**
     * the next step, null when there is none
     */
    public action: WritableSignal<LMSUnitActionT> = signal<LMSUnitActionT>(null);

    /**
     * the label of the step, shown as tooltip of the icon
     */
    public label: WritableSignal<string> = signal<string>('');

    /**
     * the icon of the step
     */
    public icon: WritableSignal<string> = signal<string>('');

    /**
     * what the step depends on, loaded with the progress
     */
    private context: LMSUnitActionContextI;

    /**
     * the session the participant can check in for now
     */
    private checkinSessionId: string;

    /**
     * asks for the step to be worked out again after a step that does not change the progress itself, e.g. a further booking
     */
    private refresh$: Subject<void> = new Subject<void>();

    /**
     * runs the steps
     */
    private steps = inject(LMSStepsService);

    /**
     * loads the unit, the enrollment and the sessions
     */
    private backend = inject(backend);

    /**
     * tells the progress list and the status path to reload after a step
     */
    private broadcast = inject(broadcast);

    /**
     * the labels of the toasts
     */
    private language = inject(language);

    /**
     * the current user, who must be the participant
     */
    private session = inject(session);

    /**
     * reports a step that did not work
     */
    private toast = inject(toast);

    /**
     * the injector, so the modals share the model of the progress
     */
    private injector = inject(Injector);

    /**
     * ends the subscription when the card is destroyed
     */
    private destroyRef = inject(DestroyRef);

    /**
     * hidden while there is no step
     */
    public get hidden(): boolean {
        return !this.action();
    }

    /**
     * the base class keeps a hidden flag of its own, this action derives it from the step instead
     * @param value
     */
    public set hidden(value: boolean) {
        this._hidden = value;
    }

    /**
     * works out the step whenever the progress changes
     */
    public ngOnInit(): void {
        merge(this.model.data$, this.refresh$).pipe(
            filter(() => !!this.model.getField('lmscourseunit_id')),
            switchMap(() => this.loadContext()),
            takeUntilDestroyed(this.destroyRef)
        ).subscribe(context => {
            this.context = context;
            this.action.set(this.getAction(context));
            this.label.set(this.language.getLabel(this.getLabel()));
            this.icon.set({launch: 'play', assessment: 'questions_and_answers', questionnaire: 'survey', book: 'event', checkin: 'checkin', read: 'knowledge_base'}[this.action()] ?? '');
        });
    }

    /**
     * runs the step and reloads the progress afterwards
     */
    public execute(): void {
        this.steps.run(this.getStep(), this.injector).subscribe({
            next: () => {
                this.refresh$.next();
                this.broadcast.broadcastMessage('relatedmodels.reload', {module: 'LMSUnitProgress'});
            },
            error: (error: {error?: {error?: {message?: string}}}) => this.toast.sendToast(error.error?.error?.message ?? this.language.getLabel('ERR_FAILED_TO_EXECUTE'), 'error')
        });
    }

    /**
     * the step to run, with what the steps service needs for its type
     */
    private getStep(): LMSStepI {
        return {
            type: this.action(), progressId: this.model.id, unitId: this.model.getField('lmscourseunit_id'), enrollmentId: this.model.getField('lmsenrollment_id'),
            sessionId: this.checkinSessionId, unitName: this.context.unit.name as string, isLaunchedInWindow: this.context.unit.ltilaunchmode == 'window'
        };
    }

    /**
     * the label of the button for the step and the status of the progress
     */
    private getLabel(): string {
        switch (this.action()) {
            case 'launch':
                return this.model.getField('status') == 'open' ? 'LBL_LMS_START_UNIT' : 'LBL_LMS_CONTINUE_UNIT';
            case 'assessment':
                return 'LBL_LMS_START_ASSESSMENT';
            case 'questionnaire':
                return 'LBL_LMS_FILL_IN_QUESTIONNAIRE';
            case 'book':
                return 'LBL_LMS_BOOK_SESSION';
            case 'checkin':
                return 'LBL_LMS_CHECK_IN';
            case 'read':
                return 'LBL_LMS_READ_DOCUMENTS';
            default:
                return '';
        }
    }

    /**
     * loads the unit and the enrollment, and for a classroom unit its sessions and the attendances of the enrollment
     */
    private loadContext(): Observable<LMSUnitActionContextI> {
        return forkJoin([
            this.backend.getRequest(`module/LMSCourseUnits/${this.model.getField('lmscourseunit_id')}`),
            this.backend.getRequest(`module/LMSEnrollments/${this.model.getField('lmsenrollment_id')}`)
        ]).pipe(
            switchMap(([unit, enrollment]: [LMSRecordT, LMSRecordT]) => unit.delivery != 'classroom' ? of({unit, enrollment, sessions: [], attendances: []}) : forkJoin([
                this.backend.getRequest(`module/LMSCourseUnits/${unit.id}/related/lmscoursesessions`, {limit: 200}),
                this.backend.getRequest(`module/LMSEnrollments/${enrollment.id}/related/lmssessionattendances`, {limit: 200})
            ]).pipe(map(([sessions, attendances]: [LMSRecordT[], LMSRecordT[]]) => ({unit, enrollment, sessions: Object.values(sessions ?? {}), attendances: Object.values(attendances ?? {})}))))
        );
    }

    /**
     * the step of the participant of an open enrollment on an unlocked unit that is not completed
     * @param context
     */
    private getAction(context: LMSUnitActionContextI): LMSUnitActionT {
        const status: string = this.model.getField('status');
        const isParticipant = !!context.enrollment.parent_id && context.enrollment.parent_type == this.session.authData.parent_type && context.enrollment.parent_id == this.session.authData.parent_id;
        if (!isParticipant || !['enrolled', 'in_progress'].includes(context.enrollment.status as string) || ['locked', 'completed'].includes(status)) return null;

        switch (context.unit.delivery) {
            case 'online_lti':
                return 'launch';
            case 'skill_assessment':
                return 'assessment';
            case 'questionnaire':
                return 'questionnaire';
            case 'self_study':
                return 'read';
            case 'classroom':
                return this.getClassroomAction(context);
            default:
                return null;
        }
    }

    /**
     * check in when a booked session is open for it, book while the unit needs more sessions
     * @param context
     */
    private getClassroomAction(context: LMSUnitActionContextI): LMSUnitActionT {
        const now = moment.utc();
        const seats = context.attendances.filter(attendance => ['booked', 'attended', 'completed'].includes(attendance.status as string)
            && context.sessions.some(session => session.id == attendance.lmscoursesession_id));
        const openCheckin = context.unit.checkin_mode == 'trainer_only' ? undefined : seats
            .filter(attendance => attendance.status == 'booked')
            .map(attendance => context.sessions.find(session => session.id == attendance.lmscoursesession_id))
            .find(session => !['cancelled', 'called_off'].includes(session.status as string) && now.isBetween(moment.utc(session.date_start).subtract(30, 'minutes'), moment.utc(session.date_end)));
        this.checkinSessionId = openCheckin?.id as string;
        if (openCheckin) return 'checkin';
        return seats.length < (Number(context.unit.required_sessions) || 1) ? 'book' : null;
    }
}
