/**
 * @module ModuleLMS
 */
import {Component, ComponentRef, computed, inject, output, Signal, signal, WritableSignal} from '@angular/core';
import {DomSanitizer, SafeResourceUrl} from '@angular/platform-browser';
import {Observable} from 'rxjs';
import {filter, switchMap} from 'rxjs/operators';
import {backend} from '../../../services/backend.service';
import {language} from '../../../services/language.service';
import {modal} from '../../../services/modal.service';
import {toast} from '../../../services/toast.service';
import {LMSUnitProgressLaunchStateI} from '../interfaces/lms.interfaces';

/**
 * shows an online unit at the LTI tool (Moodle) in an iframe inside a modal
 */
@Component({
    selector: 'lms-unit-launch-modal',
    templateUrl: '../templates/lmsunitlaunchmodal.html',
    standalone: false
})
export class LMSUnitLaunchModal {

    /**
     * emits once the modal is closed, so the caller can reload the progress
     */
    public response = output<boolean>();

    /**
     * the login url at the tool the iframe starts the launch with
     */
    public launchUrl: WritableSignal<string> = signal<string>(undefined);

    /**
     * the name of the unit shown as title
     */
    public title: WritableSignal<string> = signal<string>('');

    /**
     * the reference of the modal, set by the modal service
     */
    public self: ComponentRef<this>;

    /**
     * the progress of the unit launched, completed with the complete button
     */
    public progressId: string;

    /**
     * true once the tool requested the authentication of the launch and so shows the content, which allows the completion
     */
    public isCourseLoaded: WritableSignal<boolean> = signal<boolean>(false);

    /**
     * true while the completion is sent
     */
    public isCompleting: WritableSignal<boolean> = signal<boolean>(false);

    /**
     * sends the completion
     */
    private backend = inject(backend);

    /**
     * asks before the completion
     */
    private modal = inject(modal);

    /**
     * reports a completion that did not work
     */
    private toast = inject(toast);

    /**
     * the labels of the messages
     */
    private language = inject(language);

    /**
     * marks the tool url as trusted for the iframe
     */
    private sanitizer = inject(DomSanitizer);

    /**
     * the launch url as trusted resource url for the iframe
     */
    public trustedLaunchUrl: Signal<SafeResourceUrl> = computed(() => this.launchUrl() ? this.sanitizer.bypassSecurityTrustResourceUrl(this.launchUrl()) : null);

    /**
     * checks on every page the iframe loads whether the tool requested the authentication of the launch, until it did
     */
    public checkCourseLoaded(): void {
        if (!this.progressId || this.isCourseLoaded()) return;

        (this.backend.getRequest(`module/LMSUnitProgress/${this.progressId}`) as Observable<LMSUnitProgressLaunchStateI>).subscribe(progress =>
            this.isCourseLoaded.set(!!progress?.date_started && !progress?.ltilaunchtoken)
        );
    }

    /**
     * completes the unit after the participant confirmed it, then closes the modal
     */
    public complete(): void {
        this.modal.confirm('MSG_LMS_COMPLETE_UNIT', 'LBL_LMS_COMPLETE_UNIT').pipe(
            filter(isConfirmed => !!isConfirmed),
            switchMap(() => {
                this.isCompleting.set(true);
                return this.backend.postRequest(`module/LMSUnitProgress/${this.progressId}/completion`);
            })
        ).subscribe({
            next: () => this.close(),
            error: (error: {error?: {error?: {message?: string}}}) => {
                this.isCompleting.set(false);
                this.toast.sendToast(error.error?.error?.message ?? this.language.getLabel('ERR_FAILED_TO_EXECUTE'), 'error');
            }
        });
    }

    /**
     * closes the modal and tells the caller
     */
    public close(): void {
        this.response.emit(true);
        this.self.destroy();
    }
}
