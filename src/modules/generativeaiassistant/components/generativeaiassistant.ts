/**
 * @module ModuleGenerativeAIAssistant
 */
import {Component, ComponentRef, computed, effect, ElementRef, inject, input, OnInit, signal, untracked, viewChild, WritableSignal} from '@angular/core';
import {outputToObservable} from '@angular/core/rxjs-interop';
import {toast} from '../../../services/toast.service';
import {modal} from '../../../services/modal.service';
import {model} from '../../../services/model.service';
import {view} from '../../../services/view.service';
import {modelattachments} from '../../../services/modelattachments.service';
import {backend} from '../../../services/backend.service';
import {broadcast} from '../../../services/broadcast.service';
import {loader} from '../../../services/loader.service';
import {configurationService} from '../../../services/configuration.service';
import {userpreferences} from '../../../services/userpreferences.service';
import {metadata} from '../../../services/metadata.service';
import {filter, mergeMap, switchMap, tap} from 'rxjs/operators';
import {EMPTY, Subscription} from 'rxjs';
import {GenerativeAIAssistantService} from '../services/generativeaiassistant.service';
import {GenerativeAIAssistantChatBase} from './generativeaiassistantchatbase';
import {
    GenerativeAIAssistantActionI,
    GenerativeAIAssistantAddFromPhoneModalI,
    GenerativeAIAssistantChatFileI,
    GenerativeAIAssistantChatFilesI,
    GenerativeAIAssistantFileDateT,
    GenerativeAIAssistantMomentI,
    GenerativeAIAssistantAnalyzeRequestI,
    GenerativeAIAssistantChatMessageI,
    GenerativeAIAssistantConfigI,
    GenerativeAIAssistantLastSessionsI,
    GenerativeAIAssistantResponseI,
    GenerativeAIAssistantRunningTurnI,
    GenerativeAIAssistantSessionI,
    GenerativeAIAssistantSessionListItemI,
    GenerativeAIAssistantSessionUsageI,
    GenerativeAIAssistantTokenUsageI
} from '../interfaces/generativeaiassistant.interfaces';
import {MobileUploadFileI} from '../../../services/interfaces.service';

declare var moment: any;

/**
 * generic chat with the agent of an assistant prompt: sends requests with uploaded files, shows answers, questions of specialists and plans that the user approves before they are executed
 */
@Component({
    selector: 'generative-ai-assistant',
    host: {
        'class': 'slds-show slds-height_full'
    },
    templateUrl: '../templates/generativeaiassistant.html',
    providers: [model, view, modelattachments],
    standalone: false
})
export class GenerativeAIAssistant extends GenerativeAIAssistantChatBase implements OnInit {

    /**
     * name of the entry agent prompt, overrides the prompt name of the componentconfig
     */
    public promptName = input<string>();

    /**
     * true to hide the header with the icon and the title, overrides the componentconfig
     */
    public isHeaderHidden = input<boolean>();

    /**
     * the module the session record is stored in
     */
    private static readonly SESSION_MODULE = 'GenerativeAIAssistantSessions';

    /**
     * the sysinfo capability the generative AI backend extension registers itself under
     */
    private static readonly AI_CAPABILITY = 'generative_ai';

    /**
     * label of the answer the user stopped
     */
    private static readonly STOPPED_LABEL = 'LBL_AI_ASSISTANT_STOPPED';

    /**
     * the width in px from which the assistant shows the history beside the chat and plan messages at half width
     */
    private static readonly MIN_WIDE_WIDTH = 768;

    /**
     * name of the user preference holding the last active session per prompt name
     */
    private static readonly LAST_SESSIONS_PREFERENCE = 'generativeAIAssistantLastSessions';

    /**
     * the configuration service
     */
    private configuration = inject(configurationService);

    /**
     * the toast service
     */
    private toast = inject(toast);

    /**
     * the modal service
     */
    private modal = inject(modal);

    /**
     * the model of the session record
     */
    public model = inject(model);

    /**
     * the record the assistant is opened on, null outside a record; the agents treat it as the context of the conversation
     */
    private contextModel = inject(model, {optional: true, skipSelf: true});

    /**
     * the view of the session record, editable while the session accepts input
     */
    public view = inject(view);

    /**
     * the attachments of the session record
     */
    public modelattachments = inject(modelattachments);

    /**
     * the backend calls of the assistant
     */
    private assistantService = inject(GenerativeAIAssistantService);

    /**
     * the backend service, for the partial update that closes a session
     */
    private backend = inject(backend);

    /**
     * the app wide event bus, asks the loader to reload the configuration after a plan changed it
     */
    private broadcast = inject(broadcast);

    /**
     * the user preferences, keep the last active session
     */
    private userpreferences = inject(userpreferences);

    /**
     * true while the chat log is wide enough to show plan and result messages at half width
     */
    public isWideChat = signal<boolean>(false);

    /**
     * the row holding the history and the chat
     */
    private contentRow = viewChild<ElementRef<HTMLElement>>('contentrow');

    /**
     * the hidden file input the add menu opens
     */
    private fileInput = viewChild<ElementRef<HTMLInputElement>>('fileinput');

    /**
     * true while the assistant is wide enough to show the history beside the chat, otherwise the open history replaces the chat
     */
    public isWideAssistant = signal<boolean>(false);

    /**
     * prompt name taken from the componentconfig
     */
    private configPromptName = signal<string | undefined>(undefined);

    /**
     * the effective entry agent prompt name
     */
    public effectivePromptName = computed<string | undefined>(() => this.promptName() ?? this.configPromptName());

    /**
     * the token usage of the active session, null for a new session
     */
    public sessionUsage = signal<GenerativeAIAssistantSessionUsageI | null>(null);

    /**
     * the token usage of the latest answer
     */
    private lastAnswerUsage = computed<GenerativeAIAssistantTokenUsageI | null>(() => [...this.messages()].reverse().find(message => !!message.usage)?.usage ?? null);

    /**
     * the tokens of the session without the input read from the cache, in short form, e.g. "4K Tokens", empty while nothing was used
     */
    public usageText = computed<string>(() => this.assistantService.getUsageText(this.sessionUsage()));

    /**
     * the tooltip of the token usage: the session and the latest answer split into input, output and cached tokens, and the size of the conversation
     */
    public usageTitle = computed<string>(() => this.assistantService.getUsageTitle(this.sessionUsage(), this.lastAnswerUsage()));

    /**
     * true while the agents work on a message, which the user can stop; the execution of a plan can not be stopped
     */
    public isAnalyzing = signal<boolean>(false);

    /**
     * the message the agents work on, kept so the user can stop it
     */
    private runningTurn: GenerativeAIAssistantRunningTurnI | null = null;

    /**
     * true while the assistant fills the viewport
     */
    public isExpanded = signal<boolean>(false);

    /**
     * true while the history of previous sessions is shown
     */
    public isHistoryOpen = signal<boolean>(false);

    /**
     * true to hide the header, taken from the componentconfig
     */
    private configHeaderHidden = signal<boolean>(false);

    /**
     * true while the header with the icon and the title is hidden: by the input, else by the componentconfig
     */
    public isAssistantHeaderHidden = computed<boolean>(() => this.isHeaderHidden() ?? this.configHeaderHidden());

    /**
     * the previous sessions of the user for this assistant, latest first
     */
    public sessions = signal<GenerativeAIAssistantSessionListItemI[]>([]);

    /**
     * true until the history of previous sessions is loaded for the first time
     */
    public isLoadingSessions = signal<boolean>(true);

    /**
     * id of the session shown in the chat
     */
    public activeSessionId = signal<string | null>(null);

    /**
     * true while a previous session selected in the history loads
     */
    public isLoadingSession = signal<boolean>(false);

    /**
     * true while a session is loading or the session can not take input
     */
    public isEditable = signal<boolean>(false);

    /**
     * id of the active change request that captures configuration changes, null if none is active
     */
    public changeRequest = signal<string | null>(null);

    /**
     * true if the user may edit the assistant sessions, which every message needs
     */
    public readonly hasSessionAccess: boolean = inject(metadata).checkModuleAcl(GenerativeAIAssistant.SESSION_MODULE, 'edit');

    /**
     * true when the generative AI backend extension is installed and switched on
     */
    public readonly aiAvailable: boolean = this.configuration.checkCapability(GenerativeAIAssistant.AI_CAPABILITY)
        && !!this.configuration.getCapabilityConfig(GenerativeAIAssistant.AI_CAPABILITY).isActive;

    /**
     * true while any dropped file is still uploading
     */
    public filesUploading = computed<boolean>(() => {
        this.modelattachments.fileActionPerformed();
        return (this.modelattachments._files || []).some(file => file.uploadprogress !== undefined);
    });

    /**
     * true when files can be taken or picked on a phone through the mobile upload landing page
     */
    public readonly isMobileUploadEnabled: boolean = !!this.configuration.getCapabilityConfig('spiceattachments')?.mobileupload;

    /**
     * the files of the session placed in the chat by the time they were added
     */
    public chatFiles = computed<GenerativeAIAssistantChatFilesI>(() => {
        this.modelattachments.fileActionPerformed();
        const files: GenerativeAIAssistantChatFileI[] = (this.modelattachments._files || []).map(file => this.toChatFile(file)).sort((a, b) => a.time - b.time);
        const beforeMessage = new Map<string, GenerativeAIAssistantChatFileI[]>();
        const trailing: GenerativeAIAssistantChatFileI[] = [];
        const messages = this.messages();
        for (const file of files) {
            const nextMessage = messages.find(message => new Date(message.time).getTime() > file.time);
            if (!nextMessage) {
                trailing.push(file);
                continue;
            }
            beforeMessage.set(nextMessage.id, [...(beforeMessage.get(nextMessage.id) ?? []), file]);
        }
        return {beforeMessage, trailing};
    });

    /**
     * true while the chat has neither messages nor files: the welcome and the input are then shown together in the middle
     */
    public isEmptyChat = computed<boolean>(() => this.noMessages() && this.aiAvailable && !this.isLoadingSession() && this.chatFiles().trailing.length === 0);

    /**
     * number of uploaded files ready to be read by the agent
     */
    private attachedFileCount = computed<number>(() => {
        this.modelattachments.fileActionPerformed();
        return (this.modelattachments.files || []).filter(file => !!file.filemd5).length;
    });

    /**
     * true when a message or uploaded files can be sent
     */
    public canSend = computed<boolean>(() => this.isEditable() && !this.busy() && !this.filesUploading() && (this.inputText().trim().length > 0 || this.attachedFileCount() > 0));

    /**
     * the icon of the expand button
     */
    public expandIcon = computed<string>(() => this.isExpanded() ? 'contract_alt' : 'expand_alt');

    /**
     * the style of the host container, docked or filling the viewport
     */
    public containerStyle = computed<Record<string, string | number>>(() => this.isExpanded()
        ? {position: 'fixed', height: '100vh', 'z-index': 9999}
        : {position: 'static', height: '100%', 'z-index': 'auto'});

    /**
     * sets the componentconfig, used when the component is rendered dynamically
     * @param config
     */
    set componentconfig(config: GenerativeAIAssistantConfigI) {
        this.configPromptName.set(config?.promptName);
        this.configPlaceholder.set(config?.placeholder);
        this.configHeaderHidden.set(!!config?.isHeaderHidden);
        this.isReloadingConfiguration = !!config?.reloadConfiguration;
        this.shouldOpenHistory = !!config?.isHistoryOpen;
        this.initialize();
    }

    /**
     * true until the history is opened once the assistant is wide enough, set by the componentconfig
     */
    private shouldOpenHistory: boolean = false;

    /**
     * true if the cached configuration is reloaded after a plan was executed, set by the componentconfig
     */
    private isReloadingConfiguration: boolean = false;

    /**
     * true once the session lookup started
     */
    private initialized = false;

    /**
     * true while the new session record is being created for an uploaded file
     */
    private savingSessionRecord = false;

    constructor() {
        super();
        this.model.module = GenerativeAIAssistant.SESSION_MODULE;
        this.view.isEditable = false;

        // a file dropped before the first message needs the session record to exist
        effect(() => {
            if (this.attachedFileCount() > 0) this.ensureSessionPersisted();
        });

        effect(onCleanup => this.observeWidth(this.scrollContainer()?.nativeElement, this.isWideChat, onCleanup));
        effect(onCleanup => this.observeWidth(this.contentRow()?.nativeElement, this.isWideAssistant, onCleanup));
        effect(() => {
            if (!this.isWideAssistant() || !this.shouldOpenHistory) return;
            this.shouldOpenHistory = false;
            untracked(() => this.isHistoryOpen.set(true));
        });
    }

    /**
     * keeps isWide in line with whether the element is at least MIN_WIDE_WIDTH wide, the observer is removed when the element or the component goes away
     * @param element
     * @param isWide
     * @param onCleanup
     */
    private observeWidth(element: HTMLElement | undefined, isWide: WritableSignal<boolean>, onCleanup: (cleanup: () => void) => void): void {
        if (!element) return;

        const observer = new ResizeObserver(entries => isWide.set(entries[0].contentRect.width >= GenerativeAIAssistant.MIN_WIDE_WIDTH));
        observer.observe(element);
        onCleanup(() => observer.disconnect());
    }

    /**
     * creates the session record if it is not saved yet
     */
    private ensureSessionPersisted(): void {
        if (!this.model.isNew || this.savingSessionRecord) return;

        this.savingSessionRecord = true;
        this.model.save(false, true).subscribe({
            next: () => {
                this.savingSessionRecord = false;
                this.model.isEditing = true;
            },
            error: () => this.savingSessionRecord = false
        });
    }

    /**
     * starts the session lookup when rendered with the promptName input
     */
    public ngOnInit(): void {
        this.initialize();
    }

    /**
     * toggles between the docked size and filling the viewport
     */
    public toggleFullscreen(): void {
        this.isExpanded.update(expanded => !expanded);
    }

    /**
     * shows or hides the history of previous sessions
     */
    public toggleHistory(): void {
        this.isHistoryOpen.update(isOpen => !isOpen);
    }

    /**
     * highlights a previous session of the history, then loads it into the chat; closes the history when it replaces the chat
     * @param sessionId
     */
    public selectSession(sessionId: string): void {
        if (!this.isWideAssistant()) this.isHistoryOpen.set(false);
        if (this.busy() || sessionId === this.activeSessionId()) return;

        const previousSessionId = this.activeSessionId();
        this.activeSessionId.set(sessionId);
        this.isEditable.set(false);
        this.isLoadingSession.set(true);
        this.assistantService.getMySession(sessionId).subscribe({
            next: session => this.loadExistingSession(session),
            error: () => {
                this.activeSessionId.set(previousSessionId);
                this.isLoadingSession.set(false);
                this.isEditable.set(true);
            }
        });
    }

    /**
     * pins a session of the history to the top or unpins it
     * @param change
     */
    public pinSession(change: {id: string, pinned: boolean}): void {
        this.patchSession(change.id, {pinned: change.pinned});
        this.assistantService.pinSession(change.id, change.pinned).subscribe({
            next: () => this.loadSessions(),
            error: () => this.loadSessions()
        });
    }

    /**
     * renames a session of the history
     * @param change
     */
    public renameSession(change: {id: string, name: string}): void {
        if (change.name) this.patchSession(change.id, {title: change.name});
        this.assistantService.renameSession(change.id, change.name).subscribe({
            next: () => this.loadSessions(),
            error: () => this.loadSessions()
        });
    }

    /**
     * asks for confirmation, then deletes a session of the history; deleting the shown session starts a new one
     * @param sessionId
     */
    public deleteSession(sessionId: string): void {
        if (this.busy()) return;

        this.modal.confirmDeleteRecord().pipe(
            filter((confirmed: boolean) => !!confirmed),
            switchMap(() => this.assistantService.deleteSession(sessionId))
        ).subscribe({
            next: () => {
                this.sessions.update(sessions => sessions.filter(session => session.id !== sessionId));
                if (sessionId !== this.activeSessionId()) return;
                this.messages.set([]);
                // the deleted record must not be saved again when the new session closes it
                this.model.isNew = true;
                this.startNewSession();
            },
            error: () => this.toast.sendToast(this.language.getLabel('ERR_FAILED_TO_EXECUTE'), 'error')
        });
    }

    /**
     * replaces properties of a session in the history until the history is reloaded
     * @param sessionId
     * @param patch
     */
    private patchSession(sessionId: string, patch: Partial<GenerativeAIAssistantSessionListItemI>): void {
        this.sessions.update(sessions => sessions.map(session => session.id === sessionId ? {...session, ...patch} : session));
    }

    /**
     * starts a new session, the previous one stays in the history, closes the history when it covers the chat and focuses the empty prompt; keeps the session while the chat is empty
     */
    public startNewConversation(): void {
        if (!this.isWideAssistant()) this.isHistoryOpen.set(false);
        this.focusMessageInput();
        if (this.noMessages()) return;

        this.messages.set([]);
        this.startNewSession();
        this.rememberSession(null);
        this.loadSessions();
    }

    /**
     * opens the file picker to upload files to the session
     */
    public selectFiles(): void {
        this.fileInput()?.nativeElement.click();
    }

    /**
     * uploads the files picked in the file picker to the session
     */
    public uploadSelectedFiles(): void {
        const input = this.fileInput()?.nativeElement;
        this.uploadFiles(input?.files);
        if (input) input.value = '';
    }

    /**
     * uploads files dropped on the chat to the session
     * @param files
     */
    public uploadFiles(files: FileList | null | undefined): void {
        if (!files?.length || !this.isEditable() || !this.aiAvailable) return;
        this.modelattachments.uploadAttachmentsBase64(files)?.subscribe();
    }

    /**
     * opens the modal to take or paste an image that is uploaded to the session
     */
    public addImage(): void {
        this.modal.openModal('SpiceAttachmentAddImageModal', true, this.injector).subscribe();
    }

    /**
     * opens the QR code modal and uploads every file taken or picked on the phone to the session
     */
    public addFromPhone(): void {
        this.modal.openModal('SpiceAttachmentAddFromPhoneModal', true, this.injector).pipe(
            tap((modalRef: ComponentRef<GenerativeAIAssistantAddFromPhoneModalI>) => modalRef.setInput('maxFiles', this.configuration.getCapabilityConfig('spiceattachments')?.mobileuploadmaxfiles ?? 1)),
            switchMap((modalRef: ComponentRef<GenerativeAIAssistantAddFromPhoneModalI>) => outputToObservable(modalRef.instance.response)),
            mergeMap((file: MobileUploadFileI) => this.modelattachments.uploadFileBase64(file.file, file.filename, file.filemimetype) ?? EMPTY)
        ).subscribe();
    }

    /**
     * opens a file of the session in a new browser tab
     * @param chatFile
     */
    public openFile(chatFile: GenerativeAIAssistantChatFileI): void {
        if (chatFile.id) this.modelattachments.openAttachment(chatFile.id, chatFile.filename);
    }

    /**
     * sends the message input (or only the uploaded files) to the agent
     */
    public send(): void {
        if (!this.canSend()) return;
        this.sendMessage(this.inputText().trim());
        this.inputText.set('');
    }

    /**
     * stops the agents working on the current message at once: the answer shows a stopped note, an open plan or question is offered again and the backend discards the turn
     */
    public stop(): void {
        const turn = this.runningTurn;
        if (!turn) return;

        turn.subscription.unsubscribe();
        this.runningTurn = null;

        const [userMessage, pendingMessage] = this.messages().filter(message => message.id === turn.userMessageId || message.id === turn.messageId);
        this.messages.set([...turn.previousMessages, userMessage, {...pendingMessage, pending: false, text: '', labelKey: GenerativeAIAssistant.STOPPED_LABEL, usage: undefined}]);
        // the backend discards the stopped turn, its tokens are not added to the session
        this.sessionUsage.set(turn.previousUsage);
        this.busy.set(false);
        this.isAnalyzing.set(false);

        this.assistantService.stop(this.model.id, turn.messageId, turn.text).subscribe({error: () => undefined});
    }

    /**
     * sends feedback on one part of the pending plan to the agent, which revises the plan
     * @param feedback
     */
    public sendPlanFeedback(feedback: {agentLabel: string, text: string}): void {
        if (this.busy()) return;
        this.sendMessage(`${feedback.agentLabel}: ${feedback.text}`);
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
     * executes the selected changes of the plan of a chat message
     * @param chatMessage
     */
    public confirmPlan(chatMessage: GenerativeAIAssistantChatMessageI): void {
        const actionIds = (chatMessage.actions ?? []).filter(action => action.included).map(action => action.id);
        if (!actionIds.length) return;

        this.busy.set(true);
        this.patchMessage(chatMessage.id, {executionSteps: []});
        let hasResult = false;

        this.assistantService.executeStream(this.model.id, actionIds).subscribe({
            next: event => {
                if (event.type === 'step') {
                    this.addStep(chatMessage.id, 'executionSteps', event);
                } else if (event.type === 'result') {
                    hasResult = true;
                    // after a failed execution the changes not applied stay pending for a retry
                    const pendingActions = (event.data.actions ?? []).map(action => ({...action, included: true}));
                    this.patchMessage(chatMessage.id, {results: event.data.results, actions: pendingActions.length ? pendingActions : undefined});
                    this.finishRequest();
                    if (this.isReloadingConfiguration && event.data.results.some(result => result.success)) {
                        this.broadcast.broadcastMessage(loader.RESET_AND_RELOAD_MESSAGE);
                    }
                } else if (event.type === 'error') {
                    this.failExecution(event.message);
                }
            },
            complete: () => hasResult || this.failExecution(),
            error: (error: unknown) => this.failExecution(this.assistantService.readErrorMessage(error))
        });
    }

    /**
     * discards the plan of a chat message on the backend
     * @param chatMessage
     */
    public cancelPlan(chatMessage: GenerativeAIAssistantChatMessageI): void {
        this.busy.set(true);
        this.assistantService.execute(this.model.id, []).subscribe({
            next: () => {
                this.patchMessage(chatMessage.id, {actions: undefined});
                this.messages.update(messages => [...messages, this.createMessage('assistant', this.language.getLabel('LBL_AI_ASSISTANT_CANCELLED'))]);
                this.finishRequest();
            },
            error: () => this.busy.set(false)
        });
    }

    /**
     * replaces the actions of a chat message, e.g. after the user changed which ones are included
     * @param chatMessage
     * @param actions
     */
    public updateActions(chatMessage: GenerativeAIAssistantChatMessageI, actions: GenerativeAIAssistantActionI[]): void {
        this.patchMessage(chatMessage.id, {actions});
    }

    /**
     * starts with a new session once the prompt name is known, loads the history in the background and then reopens the last active session of the user
     */
    private initialize(): void {
        if (this.initialized || !this.aiAvailable || !this.hasSessionAccess || !this.effectivePromptName()) return;

        this.initialized = true;
        this.startNewSession();
        this.loadSessions(true);
    }

    /**
     * loads the previous sessions of the user for the history
     * @param isRestoringLastSession true to reopen the last active session from the user preferences once loaded, if it still exists and the chat is untouched
     */
    private loadSessions(isRestoringLastSession: boolean = false): void {
        this.assistantService.getMySessions(this.effectivePromptName()).subscribe({
            next: sessions => {
                this.sessions.set(sessions ?? []);
                this.isLoadingSessions.set(false);
                if (isRestoringLastSession) this.restoreLastSession();
            },
            error: () => this.isLoadingSessions.set(false)
        });
    }

    /**
     * sends a text to the agent and adds the user and the pending assistant message to the chat log
     * @param text
     */
    private sendMessage(text: string): void {
        const userMessage = this.createMessage('user', text || this.language.getLabel('LBL_AI_ASSISTANT_FILES_ATTACHED'));
        const pendingMessage = {...this.createMessage('assistant', ''), pending: true};

        const previousMessages = this.messages();
        const previousUsage = this.sessionUsage();

        // a new message supersedes an open plan and open questions
        this.messages.update(messages => [...messages.map(message => ({...message, actions: undefined, questionsAnswered: !!message.questions})), userMessage, pendingMessage]);
        this.busy.set(true);
        this.isAnalyzing.set(true);
        this.scrollToBottom();

        let hasResult = false;

        const subscription = this.assistantService.analyzeStream(this.model.id, {promptName: this.effectivePromptName(), messageId: pendingMessage.id, message: text, ...this.getRecordContext()}).subscribe({
            next: event => {
                if (event.type === 'step') {
                    this.addStep(pendingMessage.id, 'steps', event);
                } else if (event.type === 'usage') {
                    this.sessionUsage.set(event.usage.session);
                    this.patchMessage(pendingMessage.id, {usage: event.usage.turn});
                } else if (event.type === 'result') {
                    hasResult = true;
                    this.applyResponse(pendingMessage.id, event.data);
                    this.finishRequest();
                } else {
                    this.fail(pendingMessage.id, event.message);
                }
            },
            complete: () => hasResult || this.fail(pendingMessage.id),
            error: (error: unknown) => this.fail(pendingMessage.id, this.assistantService.readErrorMessage(error))
        });

        if (!subscription.closed) {
            this.runningTurn = {subscription, messageId: pendingMessage.id, userMessageId: userMessage.id, text, previousMessages, previousUsage};
        }
    }

    /**
     * ends a failed plan execution with an error toast and shows the reason, e.g. a missing permission, in the chat
     * @param reason the error message of the backend
     */
    private failExecution(reason?: string): void {
        if (!this.busy()) return;
        this.busy.set(false);
        this.toast.sendToast(this.language.getLabel('LBL_AI_ASSISTANT_ERROR'), 'error');
        this.messages.update(messages => [...messages, this.createMessage('assistant', this.describeError(reason))]);
        this.scrollToBottom();
    }

    /**
     * shows the answer, question or plan of the agent in the pending chat message
     * @param messageId
     * @param response
     */
    private applyResponse(messageId: string, response: GenerativeAIAssistantResponseI): void {
        this.changeRequest.set(response.changeRequest ?? null);
        if (response.usage) this.sessionUsage.set(response.usage.session);
        this.patchMessage(messageId, {
            pending: false,
            text: response.message,
            labelKey: response.labelKey,
            usage: response.usage?.turn,
            agentName: response.agentName,
            linkHosts: response.linkHosts,
            charts: response.charts,
            questions: response.questions?.length ? response.questions : undefined,
            actions: response.actions?.length ? response.actions.map(action => ({...action, included: true})) : undefined
        });
    }

    /**
     * ends a request: re-enables input and scrolls to the latest message
     */
    private finishRequest(): void {
        this.busy.set(false);
        this.isAnalyzing.set(false);
        this.runningTurn = null;
        this.scrollToBottom();
        this.rememberSession(this.model.id);
        this.loadSessions();
    }

    /**
     * shows the error with its reason, e.g. a missing permission, in the pending chat message, once
     * @param messageId
     * @param reason the error message of the backend
     */
    private fail(messageId: string, reason?: string): void {
        if (!this.messages().find(message => message.id === messageId)?.pending) return;

        this.patchMessage(messageId, {pending: false, text: this.describeError(reason)});
        this.busy.set(false);
        this.isAnalyzing.set(false);
        this.runningTurn = null;
        this.toast.sendToast(this.language.getLabel('LBL_AI_ASSISTANT_ERROR'), 'error');
    }

    /**
     * shows a loaded session: sets the session record on the model, restores the chat log with its pending plan and loads its uploaded files
     * @param session the session record with its plan actions
     */
    private loadExistingSession(session: GenerativeAIAssistantSessionI): void {
        const {planActions, ...sessionRecord} = session;

        this.model.id = session.id;
        this.model.isNew = false;
        this.model.setData(sessionRecord);
        this.model.isEditing = true;
        this.view.isEditable = true;
        this.activeSessionId.set(session.id);
        this.messages.set(this.restoreMessages(this.model.getField('conversation'), planActions ?? []));
        this.sessionUsage.set(this.readSessionUsage(this.model.getField('token_usage')));

        this.modelattachments.module = this.model.module;
        this.modelattachments.id = this.model.id;
        this.modelattachments.getAttachments().subscribe();

        this.isEditable.set(true);
        this.isLoadingSession.set(false);
        this.rememberSession(session.id);
        this.scrollToBottom(false);
    }

    /**
     * returns the record the assistant is opened on as request parameters, empty outside a saved record
     */
    private getRecordContext(): Pick<GenerativeAIAssistantAnalyzeRequestI, 'contextBeanModule' | 'contextBeanId'> {
        const contextModel = this.contextModel;
        if (!contextModel?.module || !contextModel.id || contextModel.isNew) return {};

        return {contextBeanModule: contextModel.module, contextBeanId: contextModel.id};
    }

    /**
     * reads the token usage stored on the session record, null if the session has none
     * @param tokenUsage the token_usage field: an object, or its JSON string
     */
    private readSessionUsage(tokenUsage: unknown): GenerativeAIAssistantSessionUsageI | null {
        try {
            const usage = typeof tokenUsage === 'string' ? JSON.parse(tokenUsage) : tokenUsage;
            return usage && typeof usage === 'object' ? {input: 0, output: 0, cacheRead: 0, conversation: 0, ...usage} : null;
        } catch (e) {
            return null;
        }
    }

    /**
     * reads the chat log stored by the backend and attaches the pending plan to the latest assistant message
     * @param conversation the conversation field: an array, or a JSON string for sessions stored by former versions
     * @param planActions
     */
    private restoreMessages(conversation: unknown, planActions: GenerativeAIAssistantActionI[]): GenerativeAIAssistantChatMessageI[] {
        const messages = this.toChatMessages(conversation);
        const lastAssistantMessage = [...messages].reverse().find(message => message.role === 'assistant');

        if (lastAssistantMessage && planActions.length) {
            lastAssistantMessage.actions = planActions.map(action => ({...action, included: true}));
        }

        return messages;
    }

    /**
     * initializes a new, not yet saved session record as the active session and closes the previous one
     */
    private startNewSession(): void {
        this.sessionUsage.set(null);
        // only the flag is sent, the rest of the record belongs to the backend
        if (!this.model.isNew && this.model.id) {
            this.backend.save(this.model.module, this.model.id, {activesession: 0}).subscribe({error: () => undefined});
        }

        this.model.id = null;
        this.model.initialize();
        this.model.isEditing = true;
        this.model.setField('activesession', 1, true);
        this.activeSessionId.set(this.model.id);

        this.modelattachments.module = this.model.module;
        this.modelattachments.id = this.model.id;
        this.modelattachments.files = [];
        this.modelattachments.count = 0;
        this.modelattachments.folderId = null;

        this.view.isEditable = true;
        this.isEditable.set(true);
    }

    /**
     * reopens the last active session from the user preferences, if it is still in the history and the user has not started typing a new one
     */
    private restoreLastSession(): void {
        const sessionId = this.getLastSessions()[this.effectivePromptName()];
        if (!sessionId || !this.noMessages() || !this.sessions().some(session => session.id === sessionId)) return;

        this.selectSession(sessionId);
    }

    /**
     * returns the last active session per prompt name from the user preferences
     */
    private getLastSessions(): GenerativeAIAssistantLastSessionsI {
        return this.userpreferences.getPreference(GenerativeAIAssistant.LAST_SESSIONS_PREFERENCE) || {};
    }

    /**
     * saves the session as the last active one of the prompt in the user preferences, null forgets it; does nothing if unchanged
     * @param sessionId
     */
    private rememberSession(sessionId: string | null): void {
        const promptName = this.effectivePromptName();
        const lastSessions = {...this.getLastSessions()};
        if (!promptName || (lastSessions[promptName] ?? null) === sessionId) return;

        if (sessionId) {
            lastSessions[promptName] = sessionId;
        } else {
            delete lastSessions[promptName];
        }

        this.userpreferences.setPreference(GenerativeAIAssistant.LAST_SESSIONS_PREFERENCE, lastSessions)?.subscribe({error: () => undefined});
    }


    /**
     * a file of the attachments as shown in the chat; the date of a loaded file is stored in UTC, a file just uploaded carries the local time of its upload
     * @param file
     */
    private toChatFile(file: {id?: string, filename: string, file_mime_type?: string, filesize?: number, uploadprogress?: number, date?: GenerativeAIAssistantFileDateT}): GenerativeAIAssistantChatFileI {
        const date = file.date;
        const isMoment: boolean = moment.isMoment(date);
        const input: unknown = isMoment ? (date as GenerativeAIAssistantMomentI).creationData().input : date;
        const time: number = typeof input == 'string' && input ? moment.utc(input).valueOf() : (isMoment ? (date as GenerativeAIAssistantMomentI).valueOf() : Date.now());
        return {
            id: file.id ?? '',
            filename: file.filename,
            mimeType: file.file_mime_type ?? '',
            size: file.filesize ? this.modelattachments.humanFileSize(file.filesize) : '',
            isUploading: file.uploadprogress !== undefined,
            time
        };
    }
}
