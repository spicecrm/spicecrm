/**
 * @module ModuleLMS
 */
import {Component, DestroyRef, inject, OnInit, signal, WritableSignal} from '@angular/core';
import {takeUntilDestroyed} from '@angular/core/rxjs-interop';
import {filter, switchMap} from 'rxjs/operators';
import {backend} from '../../../services/backend.service';
import {language} from '../../../services/language.service';
import {model} from '../../../services/model.service';
import {userpreferences} from '../../../services/userpreferences.service';
import {LMSSkillPreviewEntryI, LMSSkillPreviewI, LMSSkillPreviewRowI} from '../interfaces/lms.interfaces';

declare var moment: any;

/**
 * the skills the course of an enrollment grants: before the completion what it will do to the skills of the participant, afterwards the skills as they are
 */
@Component({
    selector: 'lms-enrollment-skill-preview',
    templateUrl: '../templates/lmsenrollmentskillpreview.html',
    standalone: false
})
export class LMSEnrollmentSkillPreview implements OnInit {

    /**
     * true while the preview is loaded
     */
    public isLoading: WritableSignal<boolean> = signal<boolean>(true);

    /**
     * the preview as the backend returns it
     */
    public preview: WritableSignal<LMSSkillPreviewI> = signal<LMSSkillPreviewI>(undefined);

    /**
     * the granted skills with their labels
     */
    public rows: WritableSignal<LMSSkillPreviewRowI[]> = signal<LMSSkillPreviewRowI[]>([]);

    /**
     * the enrollment
     */
    private model = inject(model);

    /**
     * loads the preview
     */
    private backend = inject(backend);

    /**
     * the labels of the skills, levels and outcomes
     */
    private language = inject(language);

    /**
     * formats the expiry dates
     */
    private userpreferences = inject(userpreferences);

    /**
     * ends the subscription when the preview is destroyed
     */
    private destroyRef = inject(DestroyRef);

    /**
     * loads the preview and reloads it whenever the enrollment is reloaded
     */
    public ngOnInit(): void {
        this.model.data$.pipe(
            filter(() => !!this.model.id),
            switchMap(() => this.backend.getRequest(`module/LMSEnrollments/${this.model.id}/skills`)),
            takeUntilDestroyed(this.destroyRef)
        ).subscribe((preview: LMSSkillPreviewI) => {
            this.preview.set(preview);
            this.rows.set((preview?.skills ?? []).map(skill => this.toRow(skill, preview.isApplied)));
            this.isLoading.set(false);
        });
    }

    /**
     * a granted skill with its labels: before the completion the level and expiry after it, afterwards the current ones
     * @param skill
     * @param isApplied
     */
    private toRow(skill: LMSSkillPreviewEntryI, isApplied: boolean): LMSSkillPreviewRowI {
        const levels = this.language.getDisplayOptions('hcmskill_level');
        const outcomes = {new: 'LBL_LMS_SKILL_NEW', raised: 'LBL_LMS_SKILL_RAISED', kept: 'LBL_LMS_SKILL_KEPT'};
        const validUntil = isApplied ? skill.validUntil : skill.validUntilAfter;
        return {
            name: this.language.getLabel(skill.name),
            grantedLevel: levels[skill.grantedLevel] ?? skill.grantedLevel,
            currentLevel: skill.currentLevel ? levels[skill.currentLevel] ?? skill.currentLevel : '–',
            levelAfter: levels[skill.levelAfter] ?? skill.levelAfter,
            outcome: isApplied ? '' : this.language.getLabel(outcomes[skill.outcome]),
            validUntil: validUntil ? moment(validUntil).format(this.userpreferences.getDateFormat()) : '–'
        };
    }
}
