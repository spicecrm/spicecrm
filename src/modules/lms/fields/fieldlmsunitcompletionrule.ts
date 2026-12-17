/**
 * @module ModuleLMS
 */
import {Component, computed, Signal} from '@angular/core';
import {toSignal} from '@angular/core/rxjs-interop';
import {map} from 'rxjs/operators';
import {fieldGeneric} from '../../../objectfields/components/fieldgeneric';
import {LMSRecordT} from '../interfaces/lms.interfaces';

/**
 * shows what completes a course unit, derived from its delivery and its settings, e.g. 2 sessions attended or 4 of 5 answers right
 */
@Component({
    selector: 'field-lms-unit-completion-rule',
    templateUrl: '../templates/fieldlmsunitcompletionrule.html',
    standalone: false
})
export class fieldLMSUnitCompletionRule extends fieldGeneric {

    /**
     * the data of the unit as a copy per change, so the rule follows its changes although the model emits the same object
     */
    private unitData: Signal<LMSRecordT> = toSignal(this.model.data$.pipe(map(data => ({...data}))));

    /**
     * the completion rule of the unit as text
     */
    public rule: Signal<string> = computed(() => {
        const unit = this.unitData() ?? {};
        switch (unit.delivery) {
            case 'online_lti':
                return unit.ltiminscore ? this.language.getLabelFormatted('LBL_LMS_RULE_LTI_SCORE', [unit.ltiminscore]) : this.language.getLabel('LBL_LMS_RULE_LTI');
            case 'classroom':
                return this.language.getLabelFormatted('LBL_LMS_RULE_SESSIONS', [Number(unit.required_sessions) || 1]);
            case 'self_study':
                return this.language.getLabel('LBL_LMS_RULE_DOCUMENTS');
            case 'skill_assessment':
                return this.language.getLabelFormatted('LBL_LMS_RULE_ASSESSMENT', [unit.assessmentpassmark ?? '', unit.assessmentquestions ?? '']);
            case 'questionnaire':
                return this.language.getLabelFormatted('LBL_LMS_RULE_QUESTIONNAIRE', [unit.questionnairepassscore ?? '']);
            default:
                return '';
        }
    });
}
