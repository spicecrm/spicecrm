/**
 * @module ModuleLMS
 */
import {Component, computed, DestroyRef, inject, Signal} from '@angular/core';
import {takeUntilDestroyed, toSignal} from '@angular/core/rxjs-interop';
import {filter, map} from 'rxjs/operators';
import {broadcast} from '../../../services/broadcast.service';
import {language} from '../../../services/language.service';
import {model} from '../../../services/model.service';
import {LMSEnrollmentStageI} from '../interfaces/lms.interfaces';

/**
 * the status path of an enrollment above its tabs, set by the completion engine and not clickable
 */
@Component({
    selector: 'lms-enrollment-status-path',
    templateUrl: '../templates/lmsenrollmentstatuspath.html',
    standalone: false
})
export class LMSEnrollmentStatusPath {

    /**
     * the enrollment the path is shown for
     */
    private model = inject(model);

    /**
     * the labels of the statuses
     */
    private language = inject(language);

    /**
     * announces when the progress of the units was reloaded after a step
     */
    private broadcast = inject(broadcast);

    /**
     * ends the subscription when the path is destroyed
     */
    private destroyRef = inject(DestroyRef);

    /**
     * the status of the enrollment, updated whenever it is loaded or saved
     */
    private status: Signal<string> = toSignal(this.model.data$.pipe(map(() => this.model.getField('status') as string)), {initialValue: ''});

    /**
     * the stages of the path; a request replaces the invitation as first stage, a closing status other than completed replaces the last stage
     */
    public stages: Signal<LMSEnrollmentStageI[]> = computed(() => {
        const status = this.status();
        const isClosedOtherwise = ['failed', 'cancelled', 'expired'].includes(status);
        const statuses = [status == 'requested' ? 'requested' : 'invited', 'enrolled', 'in_progress', isClosedOtherwise ? status : 'completed'];
        const labels = this.language.getDisplayOptions('lmsenrollments_statuses');
        const current = statuses.indexOf(status);
        return statuses.map((stage, index) => ({status: stage, label: labels[stage] ?? stage, isDone: index < current, isCurrent: index == current}));
    });

    /**
     * reloads the enrollment whenever the progress of its units is reloaded, since a step can change its status
     */
    constructor() {
        this.broadcast.message$.pipe(
            filter((message: {messagetype: string, messagedata?: {module?: string}}) => message.messagetype == 'relatedmodels.reload' && message.messagedata?.module == 'LMSUnitProgress'),
            takeUntilDestroyed(this.destroyRef)
        ).subscribe(() => this.model.getData());
    }
}
