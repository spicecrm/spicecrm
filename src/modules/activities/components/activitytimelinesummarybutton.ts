/**
 * @module ModuleActivities
 */
import {ChangeDetectionStrategy, Component, inject} from '@angular/core';
import {Router} from '@angular/router';
import {model} from '../../../services/model.service';
import {activitiytimeline} from '../../../services/activitiytimeline.service';
import {navigationtab} from '../../../services/navigationtab.service';

/**
 * renders the summary buttons for the activity stream: the classic summary, that navigates to the summary view listing all activities, and the AI summary button
 */
@Component({
    selector: 'activitytimeline-summary-button',
    templateUrl: '../templates/activitytimelinesummarybutton.html',
    // the activities of the timeline service change without notifying, so the buttons are checked on every change detection
    changeDetection: ChangeDetectionStrategy.Eager,
    standalone: false
})
export class ActivityTimelineSummaryButton {

    /**
     * the record the history belongs to
     */
    private model = inject(model);

    /**
     * the activities of the record, the button is disabled without history
     */
    private activitiytimeline = inject(activitiytimeline);

    /**
     * navigates to the summary view
     */
    private router = inject(Router);

    /**
     * the navigation tab the button sits in, the summary view opens in it
     */
    private navigationtab = inject(navigationtab, {optional: true});

    /**
     * true when the record has history items, otherwise the summary makes no sense
     */
    get hasItems(): boolean {
        return this.activitiytimeline.activities.History.totalcount > 0;
    }

    /**
     * navigate to the summary for the activities
     */
    public displaySummary(): void {
        let routeprefix = '';
        if (this.navigationtab?.tabid) {
            routeprefix = '/tab/' + this.navigationtab.tabid;
        }

        this.router.navigate([routeprefix + "/module/" + this.model.module + "/historysummary/" + this.model.id]);
    }
}
