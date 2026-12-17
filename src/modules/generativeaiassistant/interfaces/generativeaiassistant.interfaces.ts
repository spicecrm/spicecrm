/**
 * @module ModuleGenerativeAIAssistant
 */
import {Subscription} from 'rxjs';
import {OutputRef} from '@angular/core';
import {MobileUploadFileI} from '../../../services/interfaces.service';

/**
 * status of an assistant session after a message was handled
 */
export type GenerativeAIAssistantStatusI = 'idle' | 'running' | 'awaiting_input' | 'awaiting_approval' | 'executing' | 'done' | 'failed';

/**
 * an answer the user can choose for a question of an agent
 */
export interface GenerativeAIAssistantQuestionOptionI {
    /**
     * the answer in a few words
     */
    label: string;
    /**
     * what choosing the answer means
     */
    description?: string;
}

/**
 * a question an agent asks the user while it waits for input
 */
export interface GenerativeAIAssistantQuestionI {
    /**
     * the complete question
     */
    question: string;
    /**
     * a short topic label of the question
     */
    header?: string;
    /**
     * the answers to choose from, empty for a free text question
     */
    options?: GenerativeAIAssistantQuestionOptionI[];
    /**
     * true if several options may be chosen together
     */
    multiSelect?: boolean;
}

/**
 * the kind of a step of an agent run
 */
export type GenerativeAIAssistantStepKindI = 'agent' | 'text' | 'skill' | 'read' | 'planned' | 'executed' | 'question';

/**
 * one step of an agent run, streamed while the agents work
 */
export interface GenerativeAIAssistantStepI {
    /**
     * name of the agent that made the step
     */
    agent: string;
    /**
     * what kind of step it is
     */
    kind: GenerativeAIAssistantStepKindI;
    /**
     * what happened, readable for the user
     */
    text: string;
    /**
     * true if the step failed
     */
    isError: boolean;
}

/**
 * one line of a streamed response: a step, the token usage after a model call, the final result or an error
 */
export type GenerativeAIAssistantStreamEventI<T> =
    ({type: 'step'} & GenerativeAIAssistantStepI)
    | {type: 'usage', usage: GenerativeAIAssistantUsageI}
    | {type: 'result', data: T}
    | {type: 'error', message: string};

/**
 * a change planned by an agent, executed only after the user approved it
 */
export interface GenerativeAIAssistantActionI {
    /**
     * id of the planned change, sent back to execute it
     */
    id: string;
    /**
     * kind of the planned change, a recorded tool call
     */
    kind: 'toolCall';
    /**
     * true if the latest turn added or changed this change in a pending plan
     */
    isChanged?: boolean;
    /**
     * name of the agent that planned the change
     */
    agentName: string;
    /**
     * display name of the agent that planned the change
     */
    agentLabel: string;
    /**
     * human readable description of the change
     */
    description: string;
    /**
     * name of the tool that is called
     */
    tool: string;
    /**
     * http method of the route behind the tool
     */
    method: string;
    /**
     * path of the route behind the tool
     */
    route: string;
    /**
     * arguments the tool is called with
     */
    arguments: Record<string, unknown>;
    /**
     * module of a record save
     */
    module?: string;
    /**
     * id of the record a record save creates or updates
     */
    recordId?: string;
    /**
     * whether a record save creates or updates the record
     */
    operation?: 'create' | 'update';
    /**
     * field values of a record save
     */
    fields?: Record<string, unknown>;
    /**
     * UI only: whether the change is part of the selection the user approves
     */
    included?: boolean;
}

/**
 * the planned changes of one agent within a plan
 */
export interface GenerativeAIAssistantPlanSectionI {
    /**
     * name of the agent
     */
    agentName: string;
    /**
     * display name of the agent
     */
    agentLabel: string;
    /**
     * the changes the agent planned
     */
    actions: GenerativeAIAssistantActionI[];
}

/**
 * an existing record the answer of the agent links to
 */
export interface GenerativeAIAssistantRecordRefI {
    /**
     * module of the record
     */
    module: string;
    /**
     * id of the record
     */
    id: string;
    /**
     * display text of the link
     */
    label: string;
}

/**
 * response of the agent to a user message
 */
export interface GenerativeAIAssistantResponseI {
    /**
     * the answer, or the text of the questions while the status is awaiting_input
     */
    message: string;
    /**
     * the hosts the answer may link to, from the prompt_params linkHosts of the agent
     */
    linkHosts?: string[];
    /**
     * the charts the answer shows by their id, the answer places each one with a chart block
     */
    charts?: Record<string, GenerativeAIAssistantChartI>;
    /**
     * token usage of this message and of the whole session, missing for a stopped message
     */
    usage?: GenerativeAIAssistantUsageI;
    /**
     * label shown instead of a message, e.g. after the user stopped the agents
     */
    labelKey?: string;
    /**
     * the questions the agent waits for while the status is awaiting_input
     */
    questions?: GenerativeAIAssistantQuestionI[];
    /**
     * session status after the message
     */
    status: GenerativeAIAssistantStatusI;
    /**
     * true when actions holds planned changes waiting for approval
     */
    needsConfirmation: boolean;
    /**
     * the complete pending plan
     */
    actions: GenerativeAIAssistantActionI[];
    /**
     * name of the specialist that asked the question
     */
    agentName?: string | null;
    /**
     * id of the active change request capturing configuration changes
     */
    changeRequest?: string | null;
    /**
     * the result an agent produced for a task, e.g. a generated template, handed to the caller of the task modal
     */
    taskResult?: GenerativeAIAssistantTaskResultI;
}

/**
 * the outcome of one executed change
 */
export interface GenerativeAIAssistantExecuteResultI {
    /**
     * id of this result
     */
    resultId: string;
    /**
     * id of the planned change that produced the result
     */
    actionId: string;
    /**
     * module of a saved record
     */
    module?: string | null;
    /**
     * description of the change
     */
    description?: string;
    /**
     * id of the created or changed record
     */
    id?: string | null;
    /**
     * summary shown for a successful change
     */
    summary?: string;
    /**
     * true if the change was executed
     */
    success: boolean;
    /**
     * the error of a failed change
     */
    error?: string | null;
}

/**
 * one turn in the chat log
 */
export interface GenerativeAIAssistantChatMessageI {
    /**
     * client generated id of the message
     */
    id: string;
    /**
     * the hosts the web links of the answer may point to, other web links show their text only
     */
    linkHosts?: string[];
    /**
     * the charts the answer shows by their id, the answer places each one with a chart block
     */
    charts?: Record<string, GenerativeAIAssistantChartI>;
    /**
     * author of the message
     */
    role: 'user' | 'assistant';
    /**
     * text of the message
     */
    text: string;
    /**
     * time the message was created
     */
    time: Date;
    /**
     * name of the specialist that asked this question
     */
    agentName?: string | null;
    /**
     * label shown instead of the text, e.g. for a discarded plan
     */
    labelKey?: string;
    /**
     * the steps of the agents for this answer
     */
    steps?: GenerativeAIAssistantStepI[];
    /**
     * the steps of the execution of the plan of this message
     */
    executionSteps?: GenerativeAIAssistantStepI[];
    /**
     * the questions asked with this message
     */
    questions?: GenerativeAIAssistantQuestionI[];
    /**
     * true once the user answered the questions of this message
     */
    questionsAnswered?: boolean;
    /**
     * the plan proposed with this message
     */
    actions?: GenerativeAIAssistantActionI[];
    /**
     * the results of the executed plan
     */
    results?: GenerativeAIAssistantExecuteResultI[];
    /**
     * true while waiting for the answer to this turn
     */
    pending?: boolean;
    /**
     * token usage of the model calls that produced this answer
     */
    usage?: GenerativeAIAssistantTokenUsageI;
}

/**
 * a session record of the current user with the actions of its plan waiting for approval, as returned by the backend
 */
export interface GenerativeAIAssistantSessionI {
    /**
     * id of the session record
     */
    id?: string;
    /**
     * session status
     */
    status?: GenerativeAIAssistantStatusI;
    /**
     * actions of the plan waiting for approval
     */
    planActions?: GenerativeAIAssistantActionI[];
}

/**
 * a session of the current user in the history
 */
export interface GenerativeAIAssistantSessionListItemI {
    /**
     * id of the session record
     */
    id: string;
    /**
     * the name of the session, or else its first user message, shortened
     */
    title: string;
    /**
     * the last change, UTC in database format
     */
    date_modified: string;
    /**
     * session status
     */
    status: GenerativeAIAssistantStatusI;
    /**
     * true if the session is pinned to the top of the history
     */
    pinned: boolean;
}

/**
 * the outcome of executing a plan
 */
export interface GenerativeAIAssistantExecutionI {
    /**
     * the result per executed change
     */
    results: GenerativeAIAssistantExecuteResultI[];
    /**
     * the changes still pending after a failed execution
     */
    actions?: GenerativeAIAssistantActionI[];
}

/**
 * a readable line of the details of a planned change, with nested lines for structured values
 */
export interface GenerativeAIAssistantDetailI {
    /**
     * the readable name of the value
     */
    label: string;
    /**
     * the value of a simple entry
     */
    value?: string;
    /**
     * the entries of a structured value
     */
    children: GenerativeAIAssistantDetailI[];
}

/**
 * configuration of the dashlet set through its componentconfig or dashletconfig
 */
export interface GenerativeAIAssistantDashletConfigI {
    /**
     * name of the entry agent prompt of the assistant
     */
    promptName?: string;
}

/**
 * the message the agents work on
 */
export interface GenerativeAIAssistantRunningTurnI {
    /**
     * the subscription of the streamed answer, unsubscribed to stop
     */
    subscription: Subscription;
    /**
     * id of the pending assistant message
     */
    messageId: string;
    /**
     * id of the user message
     */
    userMessageId: string;
    /**
     * the text the user sent
     */
    text: string;
    /**
     * the chat log before the message, with its open plan and questions
     */
    previousMessages: GenerativeAIAssistantChatMessageI[];
    /**
     * the token usage of the session before the message
     */
    previousUsage: GenerativeAIAssistantSessionUsageI | null;
}

/**
 * configuration of the assistant set through componentconfig
 */
export interface GenerativeAIAssistantConfigI {
    /**
     * name of the entry agent prompt
     */
    promptName?: string;
    /**
     * label of the placeholder of the message input
     */
    placeholder?: string;
    /**
     * true to reload the cached configuration after a plan was executed, for assistants that change configuration (e.g. the workbench assistant)
     */
    reloadConfiguration?: boolean;
    /**
     * true to open the session history once the assistant is wide enough to show it beside the chat
     */
    isHistoryOpen?: boolean;
    /**
     * true to hide the header with the icon and the title
     */
    isHeaderHidden?: boolean;
}

/**
 * a titled group of sessions in the history
 */
export interface GenerativeAIAssistantHistoryGroupI {
    /**
     * label key of the group title
     */
    label: string;
    /**
     * the sessions of the group
     */
    rows: GenerativeAIAssistantSessionListItemI[];
}

/**
 * a question with the state of its answer, prepared for display
 */
export interface GenerativeAIAssistantQuestionRowI {
    /**
     * the question
     */
    question: GenerativeAIAssistantQuestionI;
    /**
     * the options with their selection state
     */
    options: {label: string, description?: string, selected: boolean}[];
    /**
     * true if the other answer is chosen
     */
    otherSelected: boolean;
    /**
     * the other answer typed by the user
     */
    otherText: string;
}

/**
 * the SLDS icon colors of the steps
 */
export type GenerativeAIAssistantStepColorI = 'slds-icon-text-default' | 'slds-icon-text-success' | 'slds-icon-text-error';

/**
 * a step prepared for display
 */
export interface GenerativeAIAssistantStepRowI extends GenerativeAIAssistantStepI {
    /**
     * utility icon of the step
     */
    icon: string;
    /**
     * SLDS icon color of the step: success for an executed change, error for a failed step
     */
    colorClass: GenerativeAIAssistantStepColorI;
    /**
     * true for the latest step while the agents still work, shown with a spinner instead of its icon
     */
    isActive: boolean;
}

/**
 * token usage of one or more model calls
 */
export interface GenerativeAIAssistantTokenUsageI {
    /**
     * all input tokens sent to the model, including the ones read from the cache
     */
    input: number;
    /**
     * tokens the model generated
     */
    output: number;
    /**
     * input tokens the provider read from its prompt cache
     */
    cacheRead: number;
}

/**
 * token usage summed over all messages of a session
 */
export interface GenerativeAIAssistantSessionUsageI extends GenerativeAIAssistantTokenUsageI {
    /**
     * current size of the conversation: the input tokens of the latest model call of the entry agent
     */
    conversation: number;
}

/**
 * token usage returned with the answer to a message
 */
export interface GenerativeAIAssistantUsageI {
    /**
     * the model calls of this message, subagents included
     */
    turn: GenerativeAIAssistantTokenUsageI;
    /**
     * the whole session including this message
     */
    session: GenerativeAIAssistantSessionUsageI;
}

/**
 * the body of a user message sent to the agent of a session
 */
export interface GenerativeAIAssistantAnalyzeRequestI {
    /**
     * name of the entry agent prompt of the assistant
     */
    promptName: string;
    /**
     * id of the pending assistant chat message the response belongs to
     */
    messageId: string;
    /**
     * the user message, may be empty when files were uploaded
     */
    message: string;
    /**
     * module of the record the assistant is opened on
     */
    contextBeanModule?: string;
    /**
     * id of the record the assistant is opened on
     */
    contextBeanId?: string;
}

/**
 * the last active session of the user per entry agent prompt name, kept in the user preferences
 */
export type GenerativeAIAssistantLastSessionsI = Record<string, string>;

/**
 * the result an agent produced for a task: the task result of a meta tool, or the final answer of the agent as message
 */
export type GenerativeAIAssistantTaskResultI = Record<string, unknown>;

/**
 * a file handed to the agent of a task, uploaded to the session before the first message
 */
export interface GenerativeAIAssistantTaskFileI {
    /**
     * the file name shown to the agent
     */
    filename: string;
    /**
     * the mime type of the file, e.g. text/html
     */
    mimetype: string;
    /**
     * the base64 encoded content of the file
     */
    content: string;
}

/**
 * a task run in the agent task modal: the agent, what it is asked for and what it works with
 */
export interface GenerativeAIAssistantTaskI {
    /**
     * name of the entry agent prompt that runs the task
     */
    promptName: string;
    /**
     * label of the modal header
     */
    titleLabel: string;
    /**
     * the first message to the agent, not shown in the modal; empty with a prompt, the task then starts with what the user enters, and empty without one, the agent then works from its prompt, the files and the record alone
     */
    message: string;
    /**
     * placeholder label of the prompt field, shows the prompt field so the user can describe the task and talk to the agent
     */
    promptPlaceholder?: string;
    /**
     * files the agent works with
     */
    files?: GenerativeAIAssistantTaskFileI[];
    /**
     * module of the record the task is run on
     */
    contextBeanModule?: string;
    /**
     * id of the record the task is run on
     */
    contextBeanId?: string;
}

/**
 * a message of an anonymous visitor to a public assistant
 */
export interface GenerativeAIAssistantPublicAnalyzeRequestI {
    /**
     * name of the public entry agent prompt
     */
    promptName: string;
    /**
     * the visitor token of the visitor verification
     */
    visitorToken: string;
    /**
     * id of the pending assistant chat message the response belongs to
     */
    messageId: string;
    /**
     * the question or answer of the visitor
     */
    message: string;
    /**
     * the language the visitor chose with the language button, else the language of the browser, e.g. de_DE or de-DE: the language a new session starts in until the agent sets the language of the first message
     */
    language?: string;
}

/**
 * the visitor token an anonymous visitor gets for a solved proof of work challenge
 */
export interface GenerativeAIAssistantVisitorTokenI {
    /**
     * the signed token sent with every message
     */
    token: string;
    /**
     * unix time the token and the sessions of the visitor expire at
     */
    expires: number;
}

/**
 * the componentconfig of the public assistant chat
 */
export interface GenerativeAIAssistantPublicChatConfigI {
    /**
     * name of the public entry agent prompt
     */
    promptName?: string;
    /**
     * label of the placeholder of the message input
     */
    placeholder?: string;
}

/**
 * the turn of the public chat the agents are working on
 */
export interface GenerativeAIAssistantPublicTurnI {
    /**
     * the subscription of the streamed answer, unsubscribed to stop the turn
     */
    subscription: Subscription;
    /**
     * id of the pending assistant message of the turn
     */
    messageId: string;
    /**
     * the message of the visitor
     */
    text: string;
}

/**
 * the decoded error body of a failed assistant request
 */
export interface GenerativeAIAssistantErrorResponseI {
    /**
     * the error of a REST error response
     */
    error?: {
        /**
         * the error message
         */
        message?: string;
        /**
         * the error code, e.g. invalidVisitorToken
         */
        errorCode?: string;
    };
    /**
     * the message of a plain error body
     */
    message?: string;
}

/**
 * the latest session of an anonymous visitor with a public assistant, as the public session route returns it
 */
export interface GenerativeAIAssistantPublicConversationI {
    /**
     * the id of the session to continue, null when the visitor has none
     */
    sessionId: string | null;
    /**
     * the chat messages of the session in order, empty when the visitor has none
     */
    messages: unknown;
}

/**
 * the componentconfig of the assistant icon when it is rendered dynamically
 */
export interface GenerativeAIAssistantIconConfigI {
    /**
     * full gradient tile, the plain red glyph, or the plain white glyph for a dark background
     */
    variant?: 'tile' | 'mark' | 'inverse';
}

/**
 * a screenshot of a documentation page in an answer of the agents: ![caption](docs:<documentId>/image/<number>)
 */
export interface GenerativeAIAssistantDocumentImageI {
    /**
     * the id of the documentation page
     */
    documentId: string;
    /**
     * the number of the image in the documentation page, starting at 1
     */
    number: number;
    /**
     * what the screenshot shows, written by the agent
     */
    caption: string;
    /**
     * the address the image is loaded from
     */
    url: string;
}

/**
 * a part of the text of an answer: paragraphs, headings and lists in the markdown the agents write
 */
export interface GenerativeAIAssistantTextBlockI {
    /**
     * the kind of the block
     */
    type: 'text';
    /**
     * the markdown of the part, without code blocks, diagrams and screenshots
     */
    markdown: string;
}

/**
 * a fenced code block of an answer
 */
export interface GenerativeAIAssistantCodeBlockI {
    /**
     * the kind of the block
     */
    type: 'code';
    /**
     * the language after the opening fence, e.g. typescript, empty when there is none
     */
    language: string;
    /**
     * the code, unescaped
     */
    code: string;
}

/**
 * a diagram of an answer, a closed fenced block of a diagram language
 */
export interface GenerativeAIAssistantDiagramBlockI {
    /**
     * the kind of the block
     */
    type: 'diagram';
    /**
     * the diagram language, only mermaid so far
     */
    language: 'mermaid';
    /**
     * the source of the diagram
     */
    source: string;
}

/**
 * a chart of an answer, a closed fenced block of the language chart with the id of the chart the agent drew
 */
export interface GenerativeAIAssistantChartBlockI {
    /**
     * the kind of the block
     */
    type: 'chart';
    /**
     * the chart, null when the answer has no chart with the id of the block
     */
    chart: GenerativeAIAssistantChartI | null;
}

/**
 * a chart an agent drew of figures from its tools
 */
export interface GenerativeAIAssistantChartI {
    /**
     * the title in the language of the answer
     */
    title: string;
    /**
     * the chart type, Pie and Doughnut have one series only
     */
    type: 'Column' | 'Bar' | 'Line' | 'Area' | 'Pie' | 'Doughnut';
    /**
     * the labels of the categories
     */
    categories: string[];
    /**
     * the series, each with one value per category
     */
    series: GenerativeAIAssistantChartSeriesI[];
    /**
     * the unit shown with the values, e.g. %, empty for none
     */
    unit: string;
    /**
     * the decimal places of the values
     */
    precision: number;
    /**
     * true stacks the series of a Column, Bar or Area chart
     */
    stacked: boolean;
}

/**
 * one series of a chart
 */
export interface GenerativeAIAssistantChartSeriesI {
    /**
     * the name of the series
     */
    label: string;
    /**
     * one value per category in the order of the categories
     */
    values: number[];
}

/**
 * a screenshot of a documentation page in an answer
 */
export interface GenerativeAIAssistantImageBlockI {
    /**
     * the kind of the block
     */
    type: 'image';
    /**
     * the screenshot
     */
    image: GenerativeAIAssistantDocumentImageI;
}

/**
 * one block of an answer of the agents
 */
export type GenerativeAIAssistantAnswerBlockI = GenerativeAIAssistantTextBlockI | GenerativeAIAssistantCodeBlockI | GenerativeAIAssistantDiagramBlockI | GenerativeAIAssistantChartBlockI | GenerativeAIAssistantImageBlockI;

/**
 * the colors of the application a diagram is drawn in, resolved from its color variables in the current color scheme into rgb values mermaid can read
 */
export interface GenerativeAIAssistantDiagramColorsI {
    /**
     * the page background and the fill of groups, --color-grey-1
     */
    background: string;
    /**
     * the border of groups, --slds-g-color-border-1
     */
    border: string;
    /**
     * the fill of the main boxes and sequence actors, --slds-g-color-brand-base-95 in the light scheme, -80 in the dark one
     */
    primary: string;
    /**
     * the border of the main boxes and sequence actors, --slds-g-color-brand-base-50
     */
    primaryBorder: string;
    /**
     * the fill of alternative boxes and activations, --slds-g-color-palette-blue-95 in the light scheme, -80 in the dark one
     */
    secondary: string;
    /**
     * the border of alternative boxes and activations, --slds-g-color-palette-blue-50
     */
    secondaryBorder: string;
    /**
     * the fill of notes, --slds-g-color-palette-teal-95 in the light scheme, -80 in the dark one
     */
    note: string;
    /**
     * the border of notes, --slds-g-color-palette-teal-50
     */
    noteBorder: string;
    /**
     * the lines and arrows, --color-grey-9
     */
    line: string;
    /**
     * the text, --color-grey-13
     */
    text: string;
    /**
     * the font of the application
     */
    fontFamily: string;
}

/**
 * the part of the global mermaid library the diagrams use, loaded from the vendor folder by the libloader
 */
export interface GenerativeAIAssistantMermaidI {
    /**
     * sets the configuration of the following drawings, e.g. the theme and its variables
     * @param config
     */
    initialize(config: Record<string, unknown>): void;
    /**
     * draws a diagram into an svg
     * @param id the id of the svg element
     * @param source the mermaid source
     */
    render(id: string, source: string): Promise<{svg: string}>;
}

/**
 * a file of the session shown in the chat at the time it was added
 */
export interface GenerativeAIAssistantChatFileI {
    /**
     * the id of the attachment, empty while it uploads
     */
    id: string;
    /**
     * the file name
     */
    filename: string;
    /**
     * the mime type of the file
     */
    mimeType: string;
    /**
     * the human readable size of the file
     */
    size: string;
    /**
     * true while the file is still uploading
     */
    isUploading: boolean;
    /**
     * when the file was added, as milliseconds since 1970
     */
    time: number;
}

/**
 * the files of the session placed in the chat: before the first message after them, or after the last message
 */
export interface GenerativeAIAssistantChatFilesI {
    /**
     * the files added before a message, by the id of that message
     */
    beforeMessage: Map<string, GenerativeAIAssistantChatFileI[]>;
    /**
     * the files added after the last message
     */
    trailing: GenerativeAIAssistantChatFileI[];
}

/**
 * the members of the add from phone modal of the attachments the assistant uses
 */
export interface GenerativeAIAssistantAddFromPhoneModalI {
    /**
     * emits every file taken or picked on the phone
     */
    response: OutputRef<MobileUploadFileI>;
}

/**
 * the parts of a moment the chat reads from the date of a file
 */
export interface GenerativeAIAssistantMomentI {
    /**
     * the input the moment was created from, the stored UTC date string of a loaded file
     */
    creationData(): {input: unknown};
    /**
     * the time as milliseconds since 1970
     */
    valueOf(): number;
}

/**
 * the date of a file of the session: a moment, or the stored date string
 */
export type GenerativeAIAssistantFileDateT = GenerativeAIAssistantMomentI | string;
