/**
 * @module ModuleLMS
 */
import {Component, DestroyRef, inject, OnInit, signal, WritableSignal} from '@angular/core';
import {takeUntilDestroyed} from '@angular/core/rxjs-interop';
import {filter, switchMap, take} from 'rxjs/operators';
import {backend} from '../../../services/backend.service';
import {language} from '../../../services/language.service';
import {navigationtab} from '../../../services/navigationtab.service';
import {LMSSessionCheckinI, LMSSessionCheckinStepT} from '../interfaces/lms.interfaces';

/**
 * the page the QR code of a session opens: checks the current user in for the session and shows the result
 */
@Component({
    selector: 'lms-session-checkin',
    templateUrl: '../templates/lmssessioncheckin.html',
    standalone: false
})
export class LMSSessionCheckin implements OnInit {

    /**
     * the step the page shows
     */
    public step: WritableSignal<LMSSessionCheckinStepT> = signal<LMSSessionCheckinStepT>('checking');

    /**
     * the message of the result
     */
    public message: WritableSignal<string> = signal<string>('');

    /**
     * sends the check-in
     */
    private backend = inject(backend);

    /**
     * formats the message of the result
     */
    private language = inject(language);

    /**
     * the route of the tab with the session id and the token
     */
    private navigationtab = inject(navigationtab);

    /**
     * ends the subscription when the page is destroyed
     */
    private destroyRef = inject(DestroyRef);

    /**
     * sends the check-in with the session and the token of the route once
     */
    public ngOnInit(): void {
        this.navigationtab.setTabInfo({displayname: this.language.getLabel('LBL_LMS_CHECK_IN')});
        this.navigationtab.activeRoute$.pipe(
            filter(route => !!route.params?.id && !!route.params?.token),
            take(1),
            switchMap(route => this.backend.postRequest(`module/LMSCourseSessions/${route.params.id}/checkin`, {}, {token: route.params.token})),
            takeUntilDestroyed(this.destroyRef)
        ).subscribe({
            next: (checkin: LMSSessionCheckinI) => {
                this.message.set(this.language.getLabelFormatted('MSG_LMS_CHECKED_IN', [checkin.session]));
                this.step.set('done');
            },
            error: (error: {error?: {error?: {message?: string}}}) => {
                this.message.set(this.language.getLabelFormatted('MSG_LMS_CHECKIN_FAILED', [error.error?.error?.message ?? '']));
                this.step.set('error');
            }
        });
    }
}
