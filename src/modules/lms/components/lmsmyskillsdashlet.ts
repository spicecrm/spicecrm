/**
 * @module ModuleLMS
 */
import {Component, inject, OnInit, signal, WritableSignal} from '@angular/core';
import {LMSLearningService} from '../services/lms.service';
import {LMSMySkillRowI} from '../interfaces/lms.interfaces';

/**
 * dashlet of the skills of the current user with level and expiry, the ones expiring first first
 */
@Component({
    selector: 'lms-my-skills-dashlet',
    templateUrl: '../templates/lmsmyskillsdashlet.html',
    providers: [LMSLearningService],
    styles: [':host {display: block; width: 100%; height: 100%;}'],
    standalone: false
})
export class LMSMySkillsDashlet implements OnInit {

    /**
     * true while the skills are loaded
     */
    public isLoading: WritableSignal<boolean> = signal<boolean>(true);

    /**
     * the skills as rows
     */
    public rows: WritableSignal<LMSMySkillRowI[]> = signal<LMSMySkillRowI[]>([]);

    /**
     * loads the skills and builds the rows
     */
    private learning = inject(LMSLearningService);

    /**
     * loads the skills
     */
    public ngOnInit(): void {
        this.learning.load().subscribe({
            next: trainings => {
                this.rows.set(this.learning.toSkillRows(trainings.skills));
                this.isLoading.set(false);
            },
            error: () => this.isLoading.set(false)
        });
    }
}
