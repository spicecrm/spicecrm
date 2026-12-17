/**
 * @module ModuleLMS
 */
import {Component, inject, Injector, OnInit, signal, WritableSignal} from '@angular/core';
import {Router} from '@angular/router';
import {language} from '../../../services/language.service';
import {toast} from '../../../services/toast.service';
import {LMSLearningService, LMSMyCoursesSelectionService, LMSStepsService} from '../services/lms.service';
import {LMSTrainingRowI} from '../interfaces/lms.interfaces';

/**
 * dashlet of the open enrollments of the current user, each with the unit worked on, its progress and the next step as one click; sessions to book as chips
 */
@Component({
    selector: 'lms-my-trainings-dashlet',
    templateUrl: '../templates/lmsmytrainingsdashlet.html',
    providers: [LMSLearningService, LMSStepsService],
    styles: [':host {display: block; width: 100%; height: 100%;}'],
    standalone: false
})
export class LMSMyTrainingsDashlet implements OnInit {

    /**
     * true while the trainings are loaded
     */
    public isLoading: WritableSignal<boolean> = signal<boolean>(true);

    /**
     * the open enrollments as rows
     */
    public rows: WritableSignal<LMSTrainingRowI[]> = signal<LMSTrainingRowI[]>([]);

    /**
     * the number of overdue enrollments
     */
    public overdue: WritableSignal<number> = signal<number>(0);

    /**
     * loads the trainings and builds the rows
     */
    private learning = inject(LMSLearningService);

    /**
     * runs the steps
     */
    private steps = inject(LMSStepsService);

    /**
     * the labels of the error toast
     */
    private language = inject(language);

    /**
     * reports a step that did not work
     */
    private toast = inject(toast);

    /**
     * opens the page of the own courses
     */
    private router = inject(Router);

    /**
     * hands the chosen enrollment over to the page of the own courses
     */
    private selection = inject(LMSMyCoursesSelectionService);

    /**
     * the injector, so the modals of the steps are created in the context of the dashlet
     */
    private injector = inject(Injector);

    /**
     * loads the trainings
     */
    public ngOnInit(): void {
        this.load();
    }

    /**
     * loads the open enrollments of the current user
     */
    public load(): void {
        this.isLoading.set(true);
        this.learning.load().subscribe({
            next: trainings => {
                const enrollments = trainings.enrollments.filter(enrollment => ['enrolled', 'in_progress'].includes(enrollment.status));
                this.rows.set(enrollments.map(enrollment => this.learning.toRow(enrollment)));
                this.overdue.set(enrollments.filter(enrollment => enrollment.isOverdue).length);
                this.isLoading.set(false);
            },
            error: () => this.isLoading.set(false)
        });
    }

    /**
     * runs the next step of a row, or books the chosen session, and reloads the trainings
     * @param row
     * @param sessionId the session of a chip
     */
    public runStep(row: LMSTrainingRowI, sessionId?: string): void {
        this.steps.run(this.learning.toStep(row.enrollment, sessionId), this.injector).subscribe({
            next: () => this.load(),
            error: (error: {error?: {error?: {message?: string}}}) => this.toast.sendToast(error.error?.error?.message ?? this.language.getLabel('ERR_FAILED_TO_EXECUTE'), 'error')
        });
    }

    /**
     * opens the page of the own courses with the enrollment of a row selected
     * @param row
     */
    public openLearning(row: LMSTrainingRowI): void {
        this.selection.enrollmentId.set(row.enrollment.id);
        this.router.navigate(['/module/LMSCourses/my/courses']);
    }

    /**
     * opens the page of the own courses
     */
    public showAll(): void {
        this.router.navigate(['/module/LMSCourses/my/courses']);
    }
}
