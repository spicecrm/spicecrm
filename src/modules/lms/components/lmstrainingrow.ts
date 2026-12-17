/**
 * @module ModuleLMS
 */
import {Component, input, output} from '@angular/core';
import {LMSRowFieldsetsI, LMSRowModelProviderI, LMSTrainingRowI} from '../interfaces/lms.interfaces';

/**
 * an open enrollment of the current user as row: course avatar and badge, the unit worked on, its progress, the next step and the sessions to book
 */
@Component({
    selector: 'lms-training-row',
    templateUrl: '../templates/lmstrainingrow.html',
    standalone: false
})
export class LMSTrainingRow {

    /**
     * the row
     */
    public row = input.required<LMSTrainingRowI>();

    /**
     * true when the row is the selected one
     */
    public isSelected = input<boolean>(false);

    /**
     * true to show the badge of the unit, the button of the next step and the sessions to book; false shows the progress alone
     */
    public showActions = input<boolean>(true);

    /**
     * the fieldsets rendered for the enrollment in place of the course name and the line, when the record is given as well
     */
    public fieldsets = input<LMSRowFieldsetsI>();

    /**
     * the enrollment record the fieldsets render, undefined while it loads
     */
    public modelProvider = input<LMSRowModelProviderI>();

    /**
     * emits to run the next step, with the session id when a session was chosen
     */
    public step$ = output<string | undefined>();

    /**
     * emits when the course is clicked
     */
    public open$ = output<void>();
}
