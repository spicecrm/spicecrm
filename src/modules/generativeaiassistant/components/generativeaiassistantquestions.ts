/**
 * @module ModuleGenerativeAIAssistant
 */
import {Component, computed, input, output, signal} from '@angular/core';
import {GenerativeAIAssistantQuestionI, GenerativeAIAssistantQuestionRowI} from '../interfaces/generativeaiassistant.interfaces';

/**
 * card with the questions of an agent: each question with selectable answers and a free text other answer, submitted together as one reply
 */
@Component({
    selector: 'generative-ai-assistant-questions',
    templateUrl: '../templates/generativeaiassistantquestions.html',
    standalone: false
})
export class GenerativeAIAssistantQuestions {

    /**
     * the questions of the agent
     */
    public questions = input.required<GenerativeAIAssistantQuestionI[]>();

    /**
     * true when the questions can not be answered (anymore)
     */
    public disabled = input<boolean>(false);

    /**
     * emits the reply with the answers to all questions
     */
    public answers$ = output<string>();

    /**
     * the selected option labels per question index
     */
    private selections = signal<Record<number, string[]>>({});

    /**
     * the other answer text per question index
     */
    private otherTexts = signal<Record<number, string>>({});

    /**
     * the indexes of the questions whose other answer is chosen
     */
    private otherSelections = signal<Record<number, boolean>>({});

    /**
     * the questions with their answer state
     */
    public rows = computed<GenerativeAIAssistantQuestionRowI[]>(() => this.questions().map((question, index) => ({
        question,
        options: (question.options ?? []).map(option => ({...option, selected: (this.selections()[index] ?? []).includes(option.label)})),
        otherSelected: this.isOtherChosen(index, question),
        otherText: this.otherTexts()[index] ?? ''
    })));

    /**
     * true when every question has an answer
     */
    public canSubmit = computed<boolean>(() => !this.disabled() && this.rows().every(row => this.answerOf(row) !== ''));

    /**
     * selects an option; a single choice question replaces the previous answer, a multiple choice question toggles it
     * @param index
     * @param label
     */
    public toggleOption(index: number, label: string): void {
        if (this.disabled()) return;

        const question = this.questions()[index];
        const current = this.selections()[index] ?? [];
        const next = question.multiSelect
            ? (current.includes(label) ? current.filter(selected => selected !== label) : [...current, label])
            : [label];

        this.selections.update(selections => ({...selections, [index]: next}));
        if (!question.multiSelect) this.otherSelections.update(others => ({...others, [index]: false}));
    }

    /**
     * chooses the other answer of a question; for a single choice question this deselects the options
     * @param index
     */
    public chooseOther(index: number): void {
        if (this.disabled()) return;

        this.otherSelections.update(others => ({...others, [index]: true}));
        if (!this.questions()[index].multiSelect) this.selections.update(selections => ({...selections, [index]: []}));
    }

    /**
     * sets the other answer text of a question and chooses it
     * @param index
     * @param text
     */
    public setOtherText(index: number, text: string): void {
        this.otherTexts.update(texts => ({...texts, [index]: text}));
        if (text) this.chooseOther(index);
    }

    /**
     * emits the answers as one reply, one line per question
     */
    public submit(): void {
        if (!this.canSubmit()) return;

        this.answers$.emit(this.rows().map(row => `${row.question.question}\n→ ${this.answerOf(row)}`).join('\n\n'));
    }

    /**
     * true if the other answer is chosen, which is always the case for a question without options
     * @param index
     * @param question
     */
    private isOtherChosen(index: number, question: GenerativeAIAssistantQuestionI): boolean {
        return !question.options?.length || !!this.otherSelections()[index];
    }

    /**
     * the answer of a question: the selected options and the other answer text
     * @param row
     */
    private answerOf(row: GenerativeAIAssistantQuestionRowI): string {
        const answers = row.options.filter(option => option.selected).map(option => option.label);
        if (row.otherSelected && row.otherText.trim()) answers.push(row.otherText.trim());

        return answers.join(', ');
    }
}
