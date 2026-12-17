/**
 * @module ObjectFields
 */

/**
 * the part of a user record a linked user field needs to display it as its parent object
 */
export interface UserLinkDataI {
    id: string;
    full_name?: string;
    user_name?: string;
    parent_type?: string;
    parent_id?: string;
    parent_name?: string;
}

/**
 * the record a linked user field displays: the user's parent object, or the user when it has none
 */
export interface UserLinkDisplayI {
    module: string;
    id: string;
    name: string;
}

/**
 * the data of a record a linked user field displays through a fieldset
 */
export interface UserLinkRecordDataI {
    id: string;
    [field: string]: unknown;
}

/**
 * a unit an iso duration field offers, by its ISO 8601 designator
 */
export interface IsoDurationUnitI {
    designator: 'D' | 'W' | 'M' | 'Y';
    singularLabel: string;
    pluralLabel: string;
}

/**
 * a value of the domain validation of a field with its label and color, for the enum badge and the enum bar
 */
export interface FieldEnumOptionI {
    value: string;
    label: string;
    color: string | null;
}

/**
 * a handler class a landing page can use, as listed by the backend
 */
export interface LandingPageHandlerOptionI {
    handlerclass: string;
    name: string;
}

/**
 * an AI entry agent a field of the domain aiagent_id can hold, e.g. the import agent of a knowledge book
 */
export interface AIAgentOptionI {
    /**
     * the prompt id of the agent, the value the record stores
     */
    id: string;
    /**
     * the prompt name of the agent
     */
    name: string;
    /**
     * the translated name of the agent
     */
    label: string;
    /**
     * what the agent does
     */
    description: string | null;
}
