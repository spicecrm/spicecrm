/**
 * @module ModuleGenerativeAIAssistant
 */
import {afterRenderEffect, Component, ComponentRef, computed, DestroyRef, inject, output, signal, viewChild} from '@angular/core';
import {forkJoin, Observable, of, Subscription} from 'rxjs';
import {language} from '../../../services/language.service';
import {modelattachments} from '../../../services/modelattachments.service';
import {modelutilities} from '../../../services/modelutilities.service';
import {toast} from '../../../services/toast.service';
import {SystemInputTextArea} from '../../../systemcomponents/components/systeminputtextarea';
import {GenerativeAIAssistantService} from '../services/generativeaiassistant.service';
import {
    GenerativeAIAssistantChatMessageI,
    GenerativeAIAssistantResponseI,
    GenerativeAIAssistantSessionUsageI,
    GenerativeAIAssistantTaskI,
    GenerativeAIAssistantTaskResultI
} from '../interfaces/generativeaiassistant.interfaces';

/**
 * runs one task of an agent in a modal: streams the steps of the agent, shows its questions and answers and hands the result of the task to the caller
 */
@Component({
    selector: 'generative-ai-assistant-task-modal',
    templateUrl: '../templates/generativeaiassistanttaskmodal.html',
    providers: [modelattachments],
    standalone: false
})
export class GenerativeAIAssistantTaskModal {

    /**
     * emits the result of the task once the agent produced it, the modal closes afterwards
     */
    public response = output<GenerativeAIAssistantTaskResultI>();

    /**
     * reference to the modal wrapper, set by the modal service, enables destroying the modal
     */
    public self: ComponentRef<this>;

    /**
     * the task the modal runs, set by run()
     */
    public task = signal<GenerativeAIAssistantTaskI | null>(null);

    /**
     * the answers of the agent and the replies of the user, the first message of the task is not shown
     */
    public messages = signal<GenerativeAIAssistantChatMessageI[]>([]);

    /**
     * true while the files are uploaded or the agent works on a message
     */
    public busy = signal<boolean>(false);

    /**
     * true while the files of the task are uploaded, before the agent starts
     */
    public isUploading = signal<boolean>(false);

    /**
     * the seconds the agent has been working on the task, paused while it waits for answers
     */
    public runningSeconds = signal<number>(0);

    /**
     * the text the user enters in the prompt field
     */
    public inputText = signal<string>('');

    /**
     * true when the prompt field holds a text and the agent is not working
     */
    public canSend = computed<boolean>(() => !this.busy() && this.inputText().trim().length > 0);

    /**
     * true when the task has a prompt and the agent is not working, the footer then offers to run the prompt instead of stopping
     */
    public isRunnable = computed<boolean>(() => !!this.task()?.promptPlaceholder && !this.busy());

    /**
     * the token usage of the session
     */
    public sessionUsage = signal<GenerativeAIAssistantSessionUsageI | null>(null);

    /**
     * the tokens of the session in short form, e.g. "4K Tokens"
     */
    public usageText = computed<string>(() => this.assistantService.getUsageText(this.sessionUsage()));

    /**
     * the tooltip of the token usage
     */
    public usageTitle = computed<string>(() => this.assistantService.getUsageTitle(this.sessionUsage(), null));

    /**
     * id of the assistant session the task runs in, created with the first message
     */
    private sessionId: string;

    /**
     * the running message, kept so it can be stopped
     */
    private runningTurn: {subscription: Subscription, messageId: string, text: string} | null = null;

    /**
     * the backend calls of the assistant sessions
     */
    private assistantService = inject(GenerativeAIAssistantService);

    /**
     * uploads the files of the task to the session
     */
    private modelattachments = inject(modelattachments);

    /**
     * creates the session and message ids
     */
    private modelutilities = inject(modelutilities);

    /**
     * the language service for the error texts
     */
    private language = inject(language);

    /**
     * shows the error toast of a failed message
     */
    private toast = inject(toast);

    /**
     * stops the timer when the modal closes
     */
    private destroyRef = inject(DestroyRef);

    /**
     * the prompt field, shown when the task has a prompt
     */
    private promptInput = viewChild(SystemInputTextArea);

    /**
     * focuses the prompt field whenever it is rendered and the agent waits for the user
     */
    private focusPrompt = afterRenderEffect(() => {
        if (this.isRunnable()) this.promptInput()?.focus();
    });

    /**
     * starts the task: uploads its files to a new session and sends its first message to the agent, or waits for the prompt of the user when the task has a prompt and no message
     * @param task
     */
    public run(task: GenerativeAIAssistantTaskI): void {
        this.task.set(task);
        this.startTimer();
        this.sessionId = this.modelutilities.generateGuid();
        this.modelattachments.module = 'GenerativeAIAssistantSessions';
        this.modelattachments.id = this.sessionId;

        this.busy.set(true);
        this.isUploading.set(!!task.files?.length);
        this.uploadFiles(task).subscribe({
            next: () => {
                this.isUploading.set(false);
                task.message || !task.promptPlaceholder ? this.sendMessage(task.message, false) : this.busy.set(false);
            },
            error: () => {
                this.isUploading.set(false);
                this.fail(this.addPendingMessage().id);
            }
        });
    }

    /**
     * sends the text of the prompt field to the agent
     */
    public send(): void {
        if (!this.canSend()) return;

        const text = this.inputText().trim();
        this.inputText.set('');
        this.sendMessage(text, true);
    }

    /**
     * sends the answers to the questions of an answer of the agent and marks them as answered
     * @param chatMessage
     * @param answers
     */
    public answerQuestions(chatMessage: GenerativeAIAssistantChatMessageI, answers: string): void {
        if (this.busy()) return;
        this.patchMessage(chatMessage.id, {questionsAnswered: true});
        this.sendMessage(answers, true);
    }

    /**
     * stops the agent working on the current message, the backend discards the turn
     */
    public stop(): void {
        const turn = this.runningTurn;
        if (!turn) return;

        turn.subscription.unsubscribe();
        this.runningTurn = null;
        this.patchMessage(turn.messageId, {pending: false, text: '', labelKey: 'LBL_AI_ASSISTANT_STOPPED'});
        this.busy.set(false);

        this.assistantService.stop(this.sessionId, turn.messageId, turn.text).subscribe({error: () => undefined});
    }

    /**
     * stops the agent; a task without a prompt has nothing left to do and closes
     */
    public stopTask(): void {
        if (this.task()?.promptPlaceholder) {
            this.stop();
        } else {
            this.close();
        }
    }

    /**
     * closes the modal without a result, a running message is stopped first
     */
    public close(): void {
        this.stop();
        this.self.destroy();
    }

    /**
     * counts the seconds the agent works, the interval ends with the modal
     */
    private startTimer(): void {
        const timer = setInterval(() => {
            if (this.busy()) this.runningSeconds.update(seconds => seconds + 1);
        }, 1000);

        this.destroyRef.onDestroy(() => clearInterval(timer));
    }

    /**
     * uploads the files of the task to the session, completes at once for a task without files
     * @param task
     */
    private uploadFiles(task: GenerativeAIAssistantTaskI): Observable<unknown> {
        const uploads = (task.files ?? []).map(file =>
            (this.modelattachments.uploadFileBase64(file.content, file.filename, file.mimetype) ?? of(null)) as Observable<unknown>
        );

        return uploads.length ? forkJoin(uploads) : of(null);
    }

    /**
     * sends a text to the agent and streams its steps into a pending answer
     * @param text
     * @param isShown false for the first message of the task, which is not shown
     */
    private sendMessage(text: string, isShown: boolean): void {
        if (isShown) {
            this.messages.update(messages => [...messages.map(message => ({...message, questionsAnswered: !!message.questions})), this.createMessage('user', text)]);
        }

        const pendingMessage = this.addPendingMessage();
        this.busy.set(true);

        let hasResult = false;
        const task = this.task();

        const subscription = this.assistantService.analyzeStream(this.sessionId, {
            promptName: task.promptName,
            messageId: pendingMessage.id,
            message: text,
            contextBeanModule: task.contextBeanModule,
            contextBeanId: task.contextBeanId
        }).subscribe({
            next: event => {
                if (event.type === 'step') {
                    this.patchMessage(pendingMessage.id, {steps: [...(this.findMessage(pendingMessage.id)?.steps ?? []), {agent: event.agent, kind: event.kind, text: event.text, isError: event.isError}]});
                } else if (event.type === 'usage') {
                    this.sessionUsage.set(event.usage.session);
                } else if (event.type === 'result') {
                    hasResult = true;
                    this.applyResponse(pendingMessage.id, event.data);
                } else if (event.type === 'error') {
                    this.fail(pendingMessage.id, event.message);
                }
            },
            complete: () => hasResult || this.fail(pendingMessage.id),
            error: () => this.fail(pendingMessage.id)
        });

        if (!subscription.closed) this.runningTurn = {subscription, messageId: pendingMessage.id, text};
    }

    /**
     * shows the questions of the agent; once the agent finished, its task result - or its answer as message - is handed to the caller and closes the modal
     * @param messageId
     * @param response
     */
    private applyResponse(messageId: string, response: GenerativeAIAssistantResponseI): void {
        if (response.usage) this.sessionUsage.set(response.usage.session);

        const isFinished = !response.questions?.length && response.status !== 'failed' && (!!response.taskResult || !!response.message);
        if (isFinished) {
            this.runningTurn = null;
            this.response.emit(response.taskResult ?? {message: response.message});
            this.self.destroy();
            return;
        }

        this.patchMessage(messageId, {
            pending: false,
            text: response.message,
            labelKey: response.labelKey,
            charts: response.charts,
            questions: response.questions?.length ? response.questions : undefined
        });
        this.busy.set(false);
        this.runningTurn = null;
    }

    /**
     * shows the error in the pending answer, once
     * @param messageId
     * @param reason the error message of the backend
     */
    private fail(messageId: string, reason?: string): void {
        if (!this.findMessage(messageId)?.pending) return;

        const label = this.language.getLabel('LBL_AI_ASSISTANT_ERROR');
        this.patchMessage(messageId, {pending: false, text: reason ? `${label}\n${reason}` : label});
        this.busy.set(false);
        this.runningTurn = null;
        this.toast.sendToast(label, 'error');
    }

    /**
     * adds the pending answer of the agent to the messages
     */
    private addPendingMessage(): GenerativeAIAssistantChatMessageI {
        const pendingMessage = {...this.createMessage('assistant', ''), pending: true, steps: []};
        this.messages.update(messages => [...messages, pendingMessage]);

        return pendingMessage;
    }

    /**
     * changes properties of a message
     * @param messageId
     * @param patch
     */
    private patchMessage(messageId: string, patch: Partial<GenerativeAIAssistantChatMessageI>): void {
        this.messages.update(messages => messages.map(message => message.id === messageId ? {...message, ...patch} : message));
    }

    /**
     * returns a message by its id
     * @param messageId
     */
    private findMessage(messageId: string): GenerativeAIAssistantChatMessageI | undefined {
        return this.messages().find(message => message.id === messageId);
    }

    /**
     * creates a message
     * @param role
     * @param text
     */
    private createMessage(role: 'user' | 'assistant', text: string): GenerativeAIAssistantChatMessageI {
        return {id: this.modelutilities.generateGuid(), role, text, time: new Date()};
    }
}
