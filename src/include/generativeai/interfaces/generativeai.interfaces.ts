/**
 * the types of an AI prompt
 */
export const AI_PROMPT_TYPES = {
    /** single shot prompt called directly by code */
    PROMPT: 'prompt',
    /** entry agent of an assistant session */
    AGENT: 'agent',
    /** isolated specialist run started by an agent */
    SUBAGENT: 'subagent',
    /** instructions loaded into a running agent */
    SKILL: 'skill'
} as const;

/**
 * a type of an AI prompt
 */
export type AIPromptTypeI = typeof AI_PROMPT_TYPES[keyof typeof AI_PROMPT_TYPES];

export interface AIPrompt {
    id: string;
    name: string;
    prompt_text: string;
    prompt_params: string;
    scope: 'g'|'c';
    /**
     * how the prompt is used: called by code, entry agent, specialist or skill
     */
    type: AIPromptTypeI;
    /**
     * what the prompt does, agents choose specialists and skills by it
     */
    description?: string;
    /**
     * comma separated API scopes ("extension.scope") of the routes the agent may call as tools
     */
    tool_scopes?: string;
    /**
     * 1 if the changes of an agent are planned and executed only after the user approved them
     */
    requires_approval?: number | string;
    /**
     * 1 if the requests of the prompt are logged when its handler leaves logging to the agent
     */
    log_requests?: number | string;
    deleted?: number;
    version?: string;
    package?: string;
}

export interface AIPromptMethods {
    id: string;
    prompt_id: string;
    prompt_method: string;
    method_params: string;
    scope: 'g'|'c';
    deleted?: number;
    version?: string;
    package?: string;
}

/**
 * a link from an agent prompt to a subagent or skill prompt it may use
 */
export interface AIPromptLinkI {
    /**
     * id of the link
     */
    id: string;
    /**
     * id of the prompt that uses the linked prompt
     */
    parent_id: string;
    /**
     * id of the linked prompt
     */
    child_id: string;
    /**
     * order in which linked specialists run
     */
    sequence: number | string;
    /**
     * 'g' for a link between two global prompts, otherwise 'c'
     */
    scope: 'g' | 'c';
    /**
     * soft delete flag of the configurator
     */
    deleted?: number;
    /**
     * version the link belongs to
     */
    version?: string;
    /**
     * package the link belongs to
     */
    package?: string;
}

/**
 * one tool scope of an agent in the row shape the user scopes modal edits
 */
export interface AIToolScopeGrantI {
    /**
     * id of the row, only used while the modal is open
     */
    id: string;
    /**
     * always empty, the scopes belong to a prompt and not to a user
     */
    user_id: string;
    /**
     * the API scope ("extension.scope", "extension.*" or "*.*")
     */
    user_scope: string;
}

/**
 * a linked prompt prepared for display
 */
export interface AIPromptLinkRowI {
    /**
     * the link
     */
    link: AIPromptLinkI;
    /**
     * name of the linked prompt
     */
    name: string;
    /**
     * translated type of the linked prompt
     */
    typeName: string;
}

/**
 * a meta tool of an agent prompt: a tool implemented in code, a class extending AIMetaTool
 */
export interface AIPromptMetaToolI {
    /**
     * id of the row
     */
    id: string;
    /**
     * the prompt that may use the tool
     */
    prompt_id: string;
    /**
     * the full name of the PHP class
     */
    class_name: string;
    /**
     * position of the tool; the meta tools of a session adjust the calls in this order
     */
    sequence: number;
    /**
     * g for the global table, c for the custom table
     */
    scope: 'g' | 'c';
    /**
     * the version of the row
     */
    version?: string;
    /**
     * the package of the row
     */
    package?: string;
}

/**
 * a meta tool available in the system, as listed by the backend
 */
export interface AIMetaToolClassI {
    /**
     * the full PHP class name, stored as class_name of a prompt meta tool
     */
    className: string;
    /**
     * the tool name the declaring agent calls, null for a meta tool that only adds behaviour
     */
    name: string | null;
    /**
     * what the meta tool does
     */
    description: string;
}

/**
 * the tabs of the prompt detail: the prompt itself, its linked prompts, its meta tools and its input methods
 */
export type AIPromptDetailTabI = 'details' | 'links' | 'metatools' | 'methods';

/**
 * one request to an AI provider in the AI request log
 */
export interface AIRequestLogEntryI {
    /** the id of the entry */
    id: string;
    /** when the request was sent, UTC */
    date_entered: string;
    /** the user who invoked the request */
    user_id: string;
    /** the user name of that user */
    user_name: string;
    /** the prompt or agent name, or the calling class and method */
    agent: string;
    /** the AI handler record the request went through */
    handler_id: string;
    /** the model that answered */
    model: string;
    /** content for a single prompt, tools for a model turn of an agent */
    request_type: string;
    /** the input tokens, cached tokens included */
    input_tokens: string;
    /** the output tokens */
    output_tokens: string;
    /** the input tokens read from the provider cache */
    cache_read_tokens: string;
    /** the runtime in milliseconds */
    runtime: string;
    /** success, error or stopped */
    status: string;
    /** the error message of a failed request */
    error: string;
}

/**
 * a page of entries of the AI request log
 */
export interface AIRequestLogEntriesI {
    /** the entries, newest first */
    entries: AIRequestLogEntryI[];
    /** the number of entries returned */
    count: number;
}

/**
 * the counters of a group of requests in the AI request log summary
 */
export interface AIRequestLogCountersI {
    /** the number of requests */
    calls: number;
    /** the number of failed requests */
    errors: number;
    /** the input tokens */
    input_tokens: number;
    /** the output tokens */
    output_tokens: number;
    /** the input tokens read from the provider cache */
    cache_read_tokens: number;
}

/**
 * the counters of one UTC day in the AI request log summary
 */
export interface AIRequestLogDayI extends AIRequestLogCountersI {
    /** the day, YYYY-MM-DD */
    day: string;
}

/**
 * the counters of one agent in the AI request log summary
 */
export interface AIRequestLogAgentI extends AIRequestLogCountersI {
    /** the agent */
    agent: string;
}

/**
 * the counters of one user in the AI request log summary
 */
export interface AIRequestLogUserI extends AIRequestLogCountersI {
    /** the user who invoked the requests, empty for requests without a user */
    user_id: string;
    /** the user name of that user */
    user_name: string;
}

/**
 * the share of an agent or user in all tokens of the AI request log summary
 */
export interface AIRequestLogShareI {
    /** the agent or user name */
    label: string;
    /** the share in percent */
    percent: number;
}

/**
 * the summary of the AI request log for a period
 */
export interface AIRequestLogSummaryI {
    /** the start of the period, UTC */
    date_start: string;
    /** the end of the period, UTC */
    date_end: string;
    /** the counters of the whole period */
    totals: AIRequestLogCountersI;
    /** the counters per day, oldest first */
    days: AIRequestLogDayI[];
    /** the counters per agent, most tokens first */
    agents: AIRequestLogAgentI[];
    /** the counters per user, most tokens first */
    users: AIRequestLogUserI[];
}

/**
 * the tabs of the AI request log viewer: the summary with its charts and the detailed log
 */
export type AIRequestLogTabI = 'summary' | 'log';
