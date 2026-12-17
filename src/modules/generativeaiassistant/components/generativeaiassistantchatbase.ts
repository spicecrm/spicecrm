/**
 * @module ModuleGenerativeAIAssistant
 */
import {afterNextRender, computed, Directive, ElementRef, inject, Injector, input, signal, viewChild} from '@angular/core';
import {language} from '../../../services/language.service';
import {modelutilities} from '../../../services/modelutilities.service';
import {GenerativeAIAssistantChatMessageI, GenerativeAIAssistantStepI} from '../interfaces/generativeaiassistant.interfaces';

/**
 * shared state and message handling of the assistant chats: the chat log, the message input and scrolling; the template keeps the chat log in a #scrollcontainer element
 */
@Directive()
export abstract class GenerativeAIAssistantChatBase {

    /**
     * label of the placeholder of the message input, overrides the placeholder of the componentconfig
     */
    public placeholder = input<string>();

    /**
     * the language service
     */
    public language = inject(language);

    /**
     * model utilities for id generation
     */
    protected modelutilities = inject(modelutilities);

    /**
     * the injector of the chat, runs the scrolling after the next rendering and opens the upload modals of the chat
     */
    protected injector = inject(Injector);

    /**
     * label of the placeholder of the message input taken from the componentconfig
     */
    protected configPlaceholder = signal<string | undefined>(undefined);

    /**
     * the placeholder label of the message input: of the input, else of the componentconfig, else the default
     */
    public effectivePlaceholder = computed<string>(() => this.placeholder() ?? this.configPlaceholder() ?? 'LBL_AI_ASSISTANT_PROMPT');

    /**
     * the chat log
     */
    public messages = signal<GenerativeAIAssistantChatMessageI[]>([]);

    /**
     * true when the chat log is empty
     */
    public noMessages = computed<boolean>(() => this.messages().length === 0);

    /**
     * the text in the message input
     */
    public inputText = signal<string>('');

    /**
     * true while a message is sent or answered
     */
    public busy = signal<boolean>(false);

    /**
     * the scroll container of the chat log
     */
    protected scrollContainer = viewChild<ElementRef<HTMLElement>>('scrollcontainer');

    /**
     * the message input of the chat, the template marks it #messageinput
     */
    private messageInput = viewChild<{focus: (options?: FocusOptions) => void}>('messageinput');

    /**
     * focuses the message input once the chat is rendered, so the user can type right away; without scrolling, as the chat may still slide in
     */
    constructor() {
        afterNextRender(() => this.messageInput()?.focus({preventScroll: true}));
    }

    /**
     * focuses the message input once the chat is rendered again, e.g. after the history closed
     */
    protected focusMessageInput(): void {
        afterNextRender(() => this.messageInput()?.focus({preventScroll: true}), {injector: this.injector});
    }

    /**
     * sends the message input to the agent
     */
    public abstract send(): void;

    /**
     * sends the message input on Enter instead of adding a line break
     * @param event
     */
    public onEnterKey(event: Event): void {
        event.preventDefault();
        this.send();
    }

    /**
     * creates a chat message
     * @param role
     * @param text
     */
    protected createMessage(role: 'user' | 'assistant', text: string): GenerativeAIAssistantChatMessageI {
        return {id: this.modelutilities.generateGuid(), role, text, time: new Date()};
    }

    /**
     * replaces properties of a chat message with a new message object
     * @param messageId
     * @param patch
     */
    protected patchMessage(messageId: string, patch: Partial<GenerativeAIAssistantChatMessageI>): void {
        this.messages.update(messages => messages.map(message => message.id === messageId ? {...message, ...patch} : message));
    }

    /**
     * appends a streamed step to a step list of a chat message and keeps it in view
     * @param messageId
     * @param list the step list of the message: the steps of the answer or of the plan execution
     * @param step
     */
    protected addStep(messageId: string, list: 'steps' | 'executionSteps', step: GenerativeAIAssistantStepI): void {
        this.messages.update(messages => messages.map(message => message.id === messageId
            ? {...message, [list]: [...(message[list] ?? []), {agent: step.agent, kind: step.kind, text: step.text, isError: step.isError}]}
            : message));
        this.scrollToBottom();
    }

    /**
     * the chat messages of a conversation the backend stored, none for anything else
     * @param conversation an array, or a JSON string for sessions stored by former versions
     */
    protected toChatMessages(conversation: unknown): GenerativeAIAssistantChatMessageI[] {
        let stored: unknown = conversation;

        try {
            while (typeof stored === 'string') stored = JSON.parse(stored);
        } catch (e) {
            stored = [];
        }

        if (!Array.isArray(stored)) return [];

        return (stored as GenerativeAIAssistantChatMessageI[]).map(message => ({...message, time: new Date(message.time), pending: false, actions: undefined}));
    }

    /**
     * the error text of the chat: the generic error and the reason given by the backend
     * @param reason
     */
    protected describeError(reason?: string): string {
        const label = this.language.getLabel('LBL_AI_ASSISTANT_ERROR');
        return reason ? `${label}\n${reason}` : label;
    }

    /**
     * scrolls the chat log to the latest message once it is rendered, smoothly unless isSmooth is false, e.g. for a restored conversation that opens at its end
     * @param isSmooth
     */
    protected scrollToBottom(isSmooth: boolean = true): void {
        afterNextRender(() => {
            const container = this.scrollContainer()?.nativeElement;
            container?.scrollTo({top: container.scrollHeight, behavior: isSmooth ? 'smooth' : 'instant'});
        }, {injector: this.injector});
    }
}
