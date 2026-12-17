/**
 * @module ModuleLMS
 */
import {Component, ComponentRef, inject, OnInit, output, signal, WritableSignal} from '@angular/core';
import {forkJoin} from 'rxjs';
import {backend} from '../../../services/backend.service';
import {language} from '../../../services/language.service';
import {session} from '../../../services/session.service';
import {toast} from '../../../services/toast.service';
import {userpreferences} from '../../../services/userpreferences.service';
import {LMSRecordT, LMSUnitSessionI} from '../interfaces/lms.interfaces';

declare var moment: any;

/**
 * lists the sessions of a classroom unit open for enrollment and still to come with their free seats, and books one for the enrollment
 */
@Component({
    selector: 'lms-unit-sessions-modal',
    templateUrl: '../templates/lmsunitsessionsmodal.html',
    standalone: false
})
export class LMSUnitSessionsModal implements OnInit {

    /**
     * emits true once a session is booked, false when the modal is closed without
     */
    public response = output<boolean>();

    /**
     * the id of the classroom unit, set by the caller
     */
    public unitId: string;

    /**
     * the id of the enrollment the seat is booked for, set by the caller
     */
    public enrollmentId: string;

    /**
     * the sessions that can be booked
     */
    public sessions: WritableSignal<LMSUnitSessionI[]> = signal<LMSUnitSessionI[]>([]);

    /**
     * true while the sessions are loaded
     */
    public isLoading: WritableSignal<boolean> = signal<boolean>(true);

    /**
     * true while a booking is sent
     */
    public isBooking: WritableSignal<boolean> = signal<boolean>(false);

    /**
     * the reference of the modal, set by the modal service
     */
    public self: ComponentRef<this>;

    /**
     * loads the sessions and books the seat
     */
    private backend = inject(backend);

    /**
     * the labels of the seats and the toasts
     */
    private language = inject(language);

    /**
     * the time zone of the user
     */
    private session = inject(session);

    /**
     * confirms the booking or reports why it failed
     */
    private toast = inject(toast);

    /**
     * formats the dates of the sessions in the format of the user
     */
    private userpreferences = inject(userpreferences);

    /**
     * loads the sessions of the unit and the attendances of the enrollment
     */
    public ngOnInit(): void {
        forkJoin([
            this.backend.getRequest(`module/LMSCourseUnits/${this.unitId}/related/lmscoursesessions`, {limit: 200}),
            this.backend.getRequest(`module/LMSEnrollments/${this.enrollmentId}/related/lmssessionattendances`, {limit: 200})
        ]).subscribe(([sessions, attendances]: [LMSRecordT[], LMSRecordT[]]) => {
            this.sessions.set(this.toSessions(Object.values(sessions ?? {}), Object.values(attendances ?? {})));
            this.isLoading.set(false);
        });
    }

    /**
     * books a seat of a session and closes the modal
     * @param unitSession
     */
    public book(unitSession: LMSUnitSessionI): void {
        this.isBooking.set(true);
        this.backend.postRequest(`module/LMSCourseSessions/${unitSession.id}/booking`, {}, {enrollmentId: this.enrollmentId}).subscribe({
            next: () => {
                this.toast.sendToast(this.language.getLabel('MSG_LMS_BOOKED'), 'success');
                this.close(true);
            },
            error: (error: {error?: {error?: {message?: string}}}) => {
                this.isBooking.set(false);
                this.toast.sendToast(error.error?.error?.message ?? this.language.getLabel('ERR_FAILED_TO_EXECUTE'), 'error');
            }
        });
    }

    /**
     * closes the modal
     * @param isBooked
     */
    public close(isBooked: boolean = false): void {
        this.response.emit(isBooked);
        this.self.destroy();
    }

    /**
     * the sessions open for enrollment that have not ended, in their order, with the seats left and whether the enrollment holds one
     * @param sessionRows
     * @param attendanceRows
     */
    private toSessions(sessionRows: LMSRecordT[], attendanceRows: LMSRecordT[]): LMSUnitSessionI[] {
        const heldSessions = new Set(attendanceRows.filter(attendance => ['booked', 'attended', 'completed'].includes(attendance.status as string)).map(attendance => attendance.lmscoursesession_id));
        const now = moment.utc();
        return sessionRows
            .filter(row => row.status == 'open_for_enrollment' && moment.utc(row.date_end).isAfter(now))
            .sort((a, b) => String(a.date_start).localeCompare(String(b.date_start)))
            .map(row => {
                const freeSeats = Math.max(0, Number(row.capacity) - Number(row.booked));
                const isBooked = heldSessions.has(row.id);
                return {
                    id: row.id as string,
                    label: [this.formatSessionDate(row), row.location].filter(part => !!part).join(' · '),
                    seatsLabel: freeSeats > 0 ? this.language.getLabelFormatted('LBL_LMS_FREE_SEATS', [freeSeats]) : this.language.getLabel('LBL_LMS_FULL'),
                    isBooked,
                    canBook: !isBooked && freeSeats > 0
                };
            });
    }

    /**
     * the start and the end time of a session in the time zone and format of the user
     * @param row
     */
    private formatSessionDate(row: LMSRecordT): string {
        const timeZone: string = this.session.getSessionData('timezone') || moment.tz.guess(true);
        const start = moment.utc(row.date_start).tz(timeZone);
        const end = moment.utc(row.date_end).tz(timeZone);
        return `${this.userpreferences.formatDateTime(start)} – ${end.format(this.userpreferences.getTimeFormat())}`;
    }
}
