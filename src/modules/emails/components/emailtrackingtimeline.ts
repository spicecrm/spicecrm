/**
 * @module ModuleEmails
 */
import {Component, inject, OnInit, signal, WritableSignal} from '@angular/core';
import {model} from '../../../services/model.service';
import {backend} from '../../../services/backend.service';
import {language} from '../../../services/language.service';
import {userpreferences} from '../../../services/userpreferences.service';
import {EmailTrackingActionI, EmailTrackingItemI} from '../interfaces/emails.interfaces';

/**
 * the tracking actions of an email as timeline, newest first, without icons and colors
 */
@Component({
    selector: 'email-tracking-timeline',
    templateUrl: '../templates/emailtrackingtimeline.html',
    standalone: false
})
export class EmailTrackingTimeline implements OnInit {

    /**
     * the tracking actions of the email
     */
    public items: WritableSignal<EmailTrackingItemI[]> = signal<EmailTrackingItemI[]>([]);

    /**
     * true while the tracking actions are loaded
     */
    public isLoading: WritableSignal<boolean> = signal<boolean>(true);

    /**
     * the email the tracking actions belong to
     */
    private model = inject(model);

    /**
     * loads the tracking actions
     */
    private backend = inject(backend);

    /**
     * translates the actions
     */
    private language = inject(language);

    /**
     * the date and time format of the user
     */
    private userpreferences = inject(userpreferences);

    /**
     * loads the tracking actions of the email
     */
    public ngOnInit(): void {
        const params = {module: 'EmailTrackingActions', limit: 200, sort: JSON.stringify({sortfield: 'date_entered', sortdirection: 'DESC'})};
        this.backend.getRequest(`module/Emails/${this.model.id}/related/emailtrackingactions`, params).subscribe({
            next: (actions: EmailTrackingActionI[]) => {
                this.items.set((Array.isArray(actions) ? actions : []).map(action => this.buildItem(action)));
                this.isLoading.set(false);
            },
            error: () => this.isLoading.set(false)
        });
    }

    /**
     * the timeline entry of a tracking action
     * @param action
     */
    private buildItem(action: EmailTrackingActionI): EmailTrackingItemI {
        return {
            id: action.id,
            actionText: this.language.getFieldDisplayOptionValue('EmailTrackingActions', 'action', action.action) || action.action,
            dateText: action.date_entered ? this.userpreferences.formatDateTime(action.date_entered) : '',
            detailText: [action.trackinglink_name, action.mail_client, action.device].filter(part => !!part).join(' · ')
        };
    }
}
