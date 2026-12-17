/**
 * @module ModuleLMS
 */
import {Component, ComponentRef, computed, inject, OnInit, output, Signal, signal, WritableSignal} from '@angular/core';
import {backend} from '../../../services/backend.service';
import {language} from '../../../services/language.service';
import {LMSAssessmentI, LMSAssessmentQuestionI, LMSAssessmentResultI, LMSAssessmentStepT} from '../interfaces/lms.interfaces';

/**
 * the skill assessment of a unit: shows the multiple choice questions the AI agent wrote on the course one at a time, submits the answers and shows whether the unit is completed
 */
@Component({
    selector: 'lms-unit-assessment-modal',
    templateUrl: '../templates/lmsunitassessmentmodal.html',
    standalone: false
})
export class LMSUnitAssessmentModal implements OnInit {

    /**
     * emits true when the assessment was passed and the unit is completed
     */
    public response = output<boolean>();

    /**
     * the id of the unit progress the assessment is taken for, set by the caller
     */
    public progressId: string;

    /**
     * the reference of the modal, set by the modal service
     */
    public self: ComponentRef<this>;

    /**
     * the step the modal shows
     */
    public step: WritableSignal<LMSAssessmentStepT> = signal<LMSAssessmentStepT>('loading');

    /**
     * the open assessment
     */
    public assessment: WritableSignal<LMSAssessmentI> = signal<LMSAssessmentI>(undefined);

    /**
     * the index of the chosen option per question, undefined while not answered
     */
    public answers: WritableSignal<number[]> = signal<number[]>([]);

    /**
     * the result of the submitted answers
     */
    public result: WritableSignal<LMSAssessmentResultI> = signal<LMSAssessmentResultI>(undefined);

    /**
     * the index of the question shown
     */
    public questionIndex: WritableSignal<number> = signal<number>(0);

    /**
     * the backend service
     */
    private backend = inject(backend);

    /**
     * the language service, for the formatted messages
     */
    private language = inject(language);

    /**
     * the question shown
     */
    public question: Signal<LMSAssessmentQuestionI> = computed(() => this.assessment()?.questions[this.questionIndex()]);

    /**
     * true while the last question is shown
     */
    public isLastQuestion: Signal<boolean> = computed(() => !!this.assessment() && this.questionIndex() == this.assessment().questions.length - 1);

    /**
     * the position of the question shown, e.g. Question 2 of 5
     */
    public position: Signal<string> = computed(() => this.assessment() ? this.language.getLabelFormatted('LBL_ASSESSMENT_QUESTION_OF', [this.questionIndex() + 1, this.assessment().questions.length]) : '');

    /**
     * true once every question has an answer
     */
    public isComplete: Signal<boolean> = computed(() => !!this.assessment() && this.assessment().questions.every((question, index) => this.answers()[index] !== undefined));

    /**
     * the line above the questions with the pass mark
     */
    public intro: Signal<string> = computed(() => this.assessment() ? this.language.getLabelFormatted('MSG_ASSESSMENT_INTRO', [this.assessment().passMark, this.assessment().questions.length]) : '');

    /**
     * true when a new attempt can follow: the assessment failed or could not be loaded
     */
    public canRetry: Signal<boolean> = computed(() => this.step() == 'error' || (this.step() == 'result' && !this.result()?.passed));

    /**
     * the message of the result
     */
    public resultMessage: Signal<string> = computed(() => {
        const result = this.result();
        if (!result) return '';
        return result.passed
            ? this.language.getLabelFormatted('MSG_ASSESSMENT_PASSED', [result.correct, result.total])
            : this.language.getLabelFormatted('MSG_ASSESSMENT_FAILED', [result.correct, result.total, result.passMark]);
    });

    /**
     * starts the assessment once the caller has set the unit progress
     */
    public ngOnInit(): void {
        this.startAssessment();
    }

    /**
     * has the backend write new questions, telling it the language the user works in
     */
    public startAssessment(): void {
        this.step.set('loading');
        this.result.set(undefined);
        this.answers.set([]);
        this.questionIndex.set(0);
        this.backend.postRequest(`module/LMSUnitProgress/${this.progressId}/assessment`, {}, {language: this.language.currentlanguage}).subscribe({
            next: (assessment: LMSAssessmentI) => {
                this.assessment.set(assessment);
                this.step.set('questions');
            },
            error: () => this.step.set('error')
        });
    }

    /**
     * chooses an option for a question
     * @param questionIndex
     * @param optionIndex
     */
    public choose(questionIndex: number, optionIndex: number): void {
        this.answers.update(answers => {
            const chosen = [...answers];
            chosen[questionIndex] = optionIndex;
            return chosen;
        });
    }

    /**
     * moves to the next or the previous question
     * @param step 1 for the next, -1 for the previous question
     */
    public move(step: number): void {
        this.questionIndex.update(index => Math.min(Math.max(index + step, 0), this.assessment().questions.length - 1));
    }

    /**
     * submits the answers and shows the result
     */
    public submitAnswers(): void {
        this.step.set('submitting');
        this.backend.postRequest(`module/LMSUnitProgress/${this.progressId}/assessment/answers`, {}, {answers: this.answers()}).subscribe({
            next: (result: LMSAssessmentResultI) => {
                this.result.set(result);
                this.step.set('result');
            },
            error: () => this.step.set('error')
        });
    }

    /**
     * closes the modal and tells the caller whether the unit is completed
     */
    public close(): void {
        this.response.emit(!!this.result()?.passed);
        this.self.destroy();
    }
}
