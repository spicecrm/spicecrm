/**
 * @module ModuleLMS
 */
import {Component, inject, OnInit, signal, WritableSignal} from '@angular/core';
import {Router} from '@angular/router';
import {LMSLearningService, LMSMyCoursesSelectionService} from '../services/lms.service';
import {LMSLearningFigureI, LMSMyCoursesTabT, LMSMyTrainingsI} from '../interfaces/lms.interfaces';

/**
 * dashlet of the learning of the current user as four figures: open and completed trainings, invitations and courses open for enrollment, each opening Mein Lernen on its tab
 */
@Component({
    selector: 'lms-my-learning-dashlet',
    templateUrl: '../templates/lmsmylearningdashlet.html',
    providers: [LMSLearningService],
    styles: [':host {display: block; width: 100%; height: 100%;}'],
    standalone: false
})
export class LMSMyLearningDashlet implements OnInit {

    /**
     * true while the trainings are loaded
     */
    public isLoading: WritableSignal<boolean> = signal<boolean>(true);

    /**
     * the four figures with their label and the tab of Mein Lernen they open
     */
    public figures: WritableSignal<LMSLearningFigureI[]> = signal<LMSLearningFigureI[]>([]);

    /**
     * loads the trainings of the current user
     */
    private learning = inject(LMSLearningService);

    /**
     * opens Mein Lernen
     */
    private router = inject(Router);

    /**
     * hands the tab to open over to Mein Lernen
     */
    private selection = inject(LMSMyCoursesSelectionService);

    /**
     * loads the figures
     */
    public ngOnInit(): void {
        this.load();
    }

    /**
     * loads the trainings of the current user and counts them
     */
    public load(): void {
        this.isLoading.set(true);
        this.learning.load().subscribe({
            next: trainings => {
                this.figures.set(this.buildFigures(trainings));
                this.isLoading.set(false);
            },
            error: () => this.isLoading.set(false)
        });
    }

    /**
     * opens Mein Lernen on the tab of a figure
     * @param figure
     */
    public open(figure: LMSLearningFigureI): void {
        this.openTab(figure.tab);
    }

    /**
     * opens Mein Lernen on its first tab
     */
    public showAll(): void {
        this.openTab('active');
    }

    /**
     * opens Mein Lernen on a tab
     * @param tab
     */
    private openTab(tab: LMSMyCoursesTabT): void {
        this.selection.tab.set(tab);
        this.router.navigate(['/module/LMSCourses/my/courses']);
    }

    /**
     * counts the open and the completed enrollments, the invitations and the courses the user can enroll in or request
     * @param trainings
     */
    private buildFigures(trainings: LMSMyTrainingsI): LMSLearningFigureI[] {
        const available = trainings.available ?? [];
        return [
            {label: 'LBL_LMS_TAB_ACTIVE', count: trainings.enrollments.filter(enrollment => ['enrolled', 'in_progress'].includes(enrollment.status)).length, tab: 'active'},
            {label: 'LBL_LMS_TAB_COMPLETED', count: trainings.enrollments.filter(enrollment => enrollment.status == 'completed').length, tab: 'completed'},
            {label: 'LBL_LMS_INVITATIONS', count: available.filter(course => course.state == 'accept').length, tab: 'available'},
            {label: 'LBL_LMS_TAB_AVAILABLE', count: available.filter(course => course.state == 'enroll' || course.state == 'request').length, tab: 'available'}
        ];
    }
}
