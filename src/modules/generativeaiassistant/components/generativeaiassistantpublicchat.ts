/**
 * @module ModuleGenerativeAIAssistant
 */
import {Component, computed, DestroyRef, inject, input, OnInit, signal} from '@angular/core';
import {Observable, of, throwError} from 'rxjs';
import {catchError, map, switchMap} from 'rxjs/operators';
import {GenerativeAIAssistantService} from '../services/generativeaiassistant.service';
import {GenerativeAIAssistantChatBase} from './generativeaiassistantchatbase';
import {
    GenerativeAIAssistantChatMessageI,
    GenerativeAIAssistantPublicChatConfigI,
    GenerativeAIAssistantResponseI,
    GenerativeAIAssistantPublicTurnI,
    GenerativeAIAssistantStreamEventI,
    GenerativeAIAssistantVisitorTokenI
} from '../interfaces/generativeaiassistant.interfaces';

/**
 * chat of an anonymous visitor with a public assistant agent: verifies the visitor once with a proof of work, shows the steps, questions and answers; nothing is saved in the CRM, the visitor continues the conversation after a reload as long as the browser tab keeps the visitor token
 */
@Component({
    selector: 'generative-ai-assistant-public-chat',
    host: {
        'class': 'slds-show slds-height_full'
    },
    templateUrl: '../templates/generativeaiassistantpublicchat.html',
    standalone: false
})
export class GenerativeAIAssistantPublicChat extends GenerativeAIAssistantChatBase implements OnInit {

    /**
     * name of the public entry agent prompt, overrides the prompt name of the componentconfig
     */
    public promptName = input<string>();

    /**
     * the session storage key of the visitor token
     */
    private static readonly VISITOR_TOKEN_STORAGE_KEY = 'generativeAIAssistantVisitorToken';

    /**
     * the backend calls of the assistant
     */
    private assistantService = inject(GenerativeAIAssistantService);

    /**
     * true while the visitor is verified before the first message
     */
    public isVerifying = signal<boolean>(false);

    /**
     * prompt name taken from the componentconfig
     */
    private configPromptName = signal<string | undefined>(undefined);

    /**
     * the prompt name of the input or else of the componentconfig
     */
    public effectivePromptName = computed<string | undefined>(() => this.promptName() ?? this.configPromptName());

    /**
     * true if the visitor can send the message input
     */
    public canSend = computed<boolean>(() => !this.busy() && !!this.effectivePromptName() && this.inputText().trim().length > 0);

    /**
     * the id of the session of the visitor: the latest one the backend returns for the visitor, else a new one created with the first message
     */
    private sessionId: string | null = null;

    /**
     * the turn the agents are working on, null while none runs
     */
    private runningTurn: GenerativeAIAssistantPublicTurnI | null = null;

    /**
     * the destroy reference of the chat, stops a running turn when the chat is closed
     */
    private destroyRef = inject(DestroyRef);

    constructor() {
        super();
        this.destroyRef.onDestroy(() => this.runningTurn?.subscription.unsubscribe());
    }

    /**
     * shows the conversation of the session of this browser tab again, e.g. after the page was reloaded
     */
    public ngOnInit(): void {
        this.restoreConversation();
    }

    /**
     * sets the componentconfig, used when the component is rendered dynamically
     * @param config
     */
    set componentconfig(config: GenerativeAIAssistantPublicChatConfigI) {
        this.configPromptName.set(config?.promptName);
        this.configPlaceholder.set(config?.placeholder);
    }

    /**
     * starts a new conversation: stops a running answer, empties the chat and sends the next message in a new session; does nothing while the chat is empty
     */
    public startNewConversation(): void {
        if (this.noMessages()) return;

        this.stop();
        this.messages.set([]);
        this.sessionId = null;
    }

    /**
     * sends the message input to the agent
     */
    public send(): void {
        if (!this.canSend()) return;
        this.sendMessage(this.inputText().trim());
        this.inputText.set('');
    }

    /**
     * sends the answers to the questions of a chat message and marks them as answered
     * @param chatMessage
     * @param answers
     */
    public answerQuestions(chatMessage: GenerativeAIAssistantChatMessageI, answers: string): void {
        if (this.busy()) return;
        this.patchMessage(chatMessage.id, {questionsAnswered: true});
        this.sendMessage(answers);
    }

    /**
     * stops the agents working on the current message, the answer shows a stopped note
     */
    public stop(): void {
        const turn = this.runningTurn;
        if (!turn) return;

        turn.subscription.unsubscribe();
        this.runningTurn = null;
        this.patchMessage(turn.messageId, {pending: false, text: '', labelKey: 'LBL_AI_ASSISTANT_STOPPED'});
        this.busy.set(false);

        const visitorToken = this.readVisitorToken();
        if (visitorToken) this.assistantService.stopPublic(this.getSessionId(), visitorToken, turn.messageId, turn.text).subscribe({error: () => undefined});
    }

    /**
     * sends a text to the agent, verifying the visitor first when it has no valid token, and adds the user and the pending assistant message to the chat
     * @param text
     */
    private sendMessage(text: string): void {
        const userMessage = this.createMessage('user', text);
        const pendingMessage: GenerativeAIAssistantChatMessageI = {...this.createMessage('assistant', ''), pending: true};

        this.messages.update(messages => [...messages.map(message => ({...message, questionsAnswered: !!message.questions})), userMessage, pendingMessage]);
        this.busy.set(true);
        this.scrollToBottom();

        let hasResult = false;

        const subscription = this.analyze(pendingMessage.id, text, true).subscribe({
            next: event => {
                if (event.type === 'step') {
                    this.addStep(pendingMessage.id, 'steps', event);
                } else if (event.type === 'result') {
                    hasResult = true;
                    this.applyResponse(pendingMessage.id, event.data);
                    this.finishRequest();
                } else if (event.type === 'error') {
                    this.fail(pendingMessage.id, event.message);
                }
            },
            complete: () => hasResult || this.fail(pendingMessage.id),
            error: (error: unknown) => this.fail(pendingMessage.id, this.assistantService.readErrorMessage(error))
        });

        if (!subscription.closed) this.runningTurn = {subscription, messageId: pendingMessage.id, text};
    }

    /**
     * streams the answer of the agent, verifying the visitor before and once again when the backend rejects the token
     * @param messageId
     * @param text
     * @param isRetryAllowed false for the retry after a new verification
     */
    private analyze(messageId: string, text: string, isRetryAllowed: boolean): Observable<GenerativeAIAssistantStreamEventI<GenerativeAIAssistantResponseI>> {
        return this.getVisitorToken().pipe(
            switchMap(visitorToken => this.assistantService.analyzePublicStream(this.getSessionId(), {promptName: this.effectivePromptName(), visitorToken, messageId, message: text, language: this.language.getPublicLanguage() ?? navigator.language})),
            catchError((error: unknown) => {
                if (!isRetryAllowed || this.assistantService.readErrorCode(error) !== 'invalidVisitorToken') return throwError(() => error);
                this.storeVisitorToken(null);
                return this.analyze(messageId, text, false);
            })
        );
    }

    /**
     * continues the latest session of the visitor of this browser tab, e.g. after the page was reloaded, when the visitor has a valid token; a token the backend rejects is dropped
     */
    private restoreConversation(): void {
        const visitorToken = this.readVisitorToken();
        if (!visitorToken || !this.effectivePromptName()) return;

        this.assistantService.loadPublicSession(this.effectivePromptName(), visitorToken).subscribe({
            next: conversation => {
                // a message the visitor sent meanwhile started its own session
                if (!conversation.sessionId || this.sessionId) return;
                this.sessionId = conversation.sessionId;
                this.messages.set(this.toChatMessages(conversation.messages));
                this.scrollToBottom(false);
            },
            error: (error: unknown) => {
                if (this.assistantService.readErrorCode(error) === 'invalidVisitorToken') this.storeVisitorToken(null);
            }
        });
    }

    /**
     * the id of the session of the visitor, a new one when the visitor has none yet
     */
    private getSessionId(): string {
        return this.sessionId ??= this.modelutilities.generateGuid();
    }

    /**
     * the stored visitor token, or a new one after the visitor solved a proof of work challenge
     */
    private getVisitorToken(): Observable<string> {
        const storedToken = this.readVisitorToken();
        if (storedToken) return of(storedToken);

        this.isVerifying.set(true);

        return this.assistantService.verifyPublicVisitor().pipe(
            map(visitorToken => {
                this.isVerifying.set(false);
                this.storeVisitorToken(visitorToken);
                return visitorToken.token;
            }),
            catchError((error: unknown) => {
                this.isVerifying.set(false);
                return throwError(() => error);
            })
        );
    }

    /**
     * the visitor token from the session storage while it is valid, null if there is none or the storage is not available
     */
    private readVisitorToken(): string | null {
        try {
            const visitorToken: GenerativeAIAssistantVisitorTokenI = JSON.parse(sessionStorage.getItem(GenerativeAIAssistantPublicChat.VISITOR_TOKEN_STORAGE_KEY) ?? 'null');
            return visitorToken && visitorToken.expires * 1000 > Date.now() ? visitorToken.token : null;
        } catch (e) {
            return null;
        }
    }

    /**
     * keeps the visitor token in the session storage, null removes it
     * @param visitorToken
     */
    private storeVisitorToken(visitorToken: GenerativeAIAssistantVisitorTokenI | null): void {
        try {
            if (visitorToken) {
                sessionStorage.setItem(GenerativeAIAssistantPublicChat.VISITOR_TOKEN_STORAGE_KEY, JSON.stringify(visitorToken));
            } else {
                sessionStorage.removeItem(GenerativeAIAssistantPublicChat.VISITOR_TOKEN_STORAGE_KEY);
            }
        } catch (e) {
            // without session storage the visitor is verified again on the next page load
        }
    }

    /**
     * shows the answer or the questions of the agent in the pending chat message
     * @param messageId
     * @param response
     */
    private applyResponse(messageId: string, response: GenerativeAIAssistantResponseI): void {
        this.patchMessage(messageId, {
            pending: false,
            text: response.message,
            labelKey: response.labelKey,
            agentName: response.agentName,
            linkHosts: response.linkHosts,
            charts: response.charts,
            questions: response.questions?.length ? response.questions : undefined
        });
    }

    /**
     * ends a request: re-enables input and scrolls to the latest message
     */
    private finishRequest(): void {
        this.busy.set(false);
        this.runningTurn = null;
        this.scrollToBottom();
    }

    /**
     * shows the error with its reason in the pending chat message, once
     * @param messageId
     * @param reason the error message of the backend
     */
    private fail(messageId: string, reason?: string): void {
        if (!this.messages().find(message => message.id === messageId)?.pending) return;

        this.patchMessage(messageId, {pending: false, text: this.describeError(reason)});
        this.finishRequest();
    }

}
