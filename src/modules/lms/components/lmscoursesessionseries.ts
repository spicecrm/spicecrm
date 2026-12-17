/**
 * @module ModuleLMS
 */
import {Component, inject, Injector} from '@angular/core';
import {ObjectActionSetItemBase} from '../../../objectcomponents/interfaces/objectactionsetitembase';
import {modal} from '../../../services/modal.service';
import {LMSCourseSessionSeriesModal} from './lmscoursesessionseriesmodal';

/**
 * action of the sessions of a course: opens the creation of a series of sessions of one of its classroom units
 */
@Component({
    selector: 'lms-course-session-series',
    templateUrl: '../templates/lmscoursesessionseries.html',
    standalone: false
})
export class LMSCourseSessionSeries extends ObjectActionSetItemBase {

    /**
     * creating sessions needs the right to edit the course
     */
    public aclAction: string = 'edit';

    /**
     * opens the series modal
     */
    private modal = inject(modal);

    /**
     * the injector, so the modal shares the model of the course
     */
    private injector = inject(Injector);

    /**
     * opens the modal that creates a series of sessions for the course
     */
    public execute(): void {
        this.modal.openStaticModal(LMSCourseSessionSeriesModal, false, this.injector).subscribe(modalRef => {
            modalRef.instance.courseId = this.model.id;
        });
    }
}
