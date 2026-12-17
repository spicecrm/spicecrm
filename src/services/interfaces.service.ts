import {Observable} from "rxjs";

/**
 * @module services
 */


    export interface telephonyCallI {
    id: string;
    callid?: string;
    status: 'preview' | 'initial' | 'connecting' | 'ringing' | 'connected' | 'disconnected' | 'error';
    msisdn: string;
    direction: 'outbound' | 'inbound';
    start?: any;
    end?: any;
    relatedmodule?: string;
    relatedid?: string;
    relateddata?: any;
    call?: string;
    note?: string;
    campaignid?: string;
}

/**
 * holds the list data object interface
 */
export interface listDataI {
    list: any[];
    totalcount: number;
    source?: 'fts' | 'db';
}

/**
 * holds the module custom list interface
 */
export interface ListTypeI {
    id: string;
    created_by?: string;
    module?: string;
    name?: string;
    listcomponent?: string;
    global?: '0' | '1';
    basefilter?: string;
    fielddefs?: string;
    filterdefs?: string;
    aggregates?: string;
    sortfields?: string;
    date_last_used?: string;
    icon?: string;
}

/**
 * holds the geo search object interface
 */
export interface geoSearch {
    radius: number;
    lat: number;
    lng: number;
}

/**
 * refines an interface for the relate filter
 * this can be used to limit results to relationships
 * used in modellist service
 */
export interface relateFilter {
    module: string;
    relationship: string;
    id: string;
    display: string;
    active: boolean;
    required: boolean;
}

/**
 * holds interface for a bucket object which
 * used in modellist service
 */
export interface BucketsI {
    bucketfield?: string;
    bucketitems?: any[];
    buckettotal?: any[];
}

/**
 * holds the socket service received event data interface
 */
export interface SocketEventDataI {
    message: {
        module?: string,
        id?: string,
        sessionId: string,
        error?: string
    };
    type: 'error' | 'message';
}

/**
 * the record a file taken or picked on another device is uploaded for
 */
export interface MobileUploadRecordI {
    /**
     * the module of the record
     */
    module: string;
    /**
     * the id of the record
     */
    id: string;
}

/**
 * a file taken or picked on another device through the mobile upload landing page
 */
export interface MobileUploadFileI {
    /**
     * the name of the file on the device
     */
    filename: string;
    /**
     * the mime type of the file
     */
    filemimetype: string;
    /**
     * the content of the file, base64 encoded
     */
    file: string;
}

/**
 * holds the socket service socket object interface
 */
export interface SocketEventI {
    type: string;
    data?: any;
}

/**
 * holds the socket service socket object interface
 */
export interface SocketObjectI {
    instance: any;
    isConnected: () => boolean;
    event$: Observable<SocketEventI>;
    /**
     * holds the joined rooms.
     * the key is the name of the room and the number is the number of the room participants in the current instance
     */
    rooms: {
        [key: string]: number
    };
}

/**
 * holds the notification object interface
 */
export interface NotificationI {
    id: string;
    bean_module: string;
    bean_id: string;
    created_by: string;
    created_by_name: string;
    user_id: string;
    notification_date: string;
    notification_type: 'generic' | 'assign' | 'delete' | 'change' |'reminder' | 'workflow';
    notification_read: 1 | 0;
    notification_text?: string;
    additional_infos: {
        fieldsNames: string[]
    } | any;
    bean_name: string;
}
/**
 * the data of the socket event telling the user which of their notifications were deleted
 */
export interface NotificationsDeletedEventI {
    ids: string[];
}
/**
 * the additional infos of a workflow notification: the workflow task that was assigned on the record of the notification
 */
export interface WorkflowNotificationInfosI {
    workflowTaskId: string;
    workflowTaskName: string;
}
/**
 * holds the subscription object interface
 */
export interface SubscriptionI {
    user_id: string;
    bean_id: string;
    bean_module: string;
    data: any;
}

/**
 * holds alerts for a field
 */
export interface FieldsAlertI {
    alertType: 'error' | 'warning' | 'offline' | 'info' | 'success' | 'custom',
    fieldName: string,
    alert: string,
    source: string
}

/**
 * one api extension the backend registers, as the sysinfo returns it
 */
export interface SysinfoExtensionI {
    /**
     * the version the extension registers itself with
     */
    version: string;
    /**
     * the config the extension publishes, the keys depend on the extension
     */
    config: Record<string, unknown> | unknown[];
}

/**
 * the sysinfo only an authenticated session receives from GET /sysinfo/session
 */
export interface SessionSysinfoI {
    /**
     * the version of the installed system
     */
    version: string;
    /**
     * the system settings the frontend has to know upfront
     */
    systemsettings: {
        upload_maxsize: number;
        stack_trace_errors: number;
        international_email_addresses: number;
        translatable_fields: number;
    };
    /**
     * every registered api extension keyed by the extension name with its full config
     */
    extensions: Record<string, SysinfoExtensionI>;
    /**
     * the url of the socket server, null when no socket is configured
     */
    socket_frontend: string | null;
    /**
     * whether a change request has to be entered before a configuration change can be saved
     */
    ChangeRequestRequired: boolean;
    /**
     * the time a session survives without a request, in seconds
     */
    sessionMaxLifetime: number;
}

/**
 * an aggregate selection handed to the list of a module, which replaces its selected aggregates and search term with it
 */
export interface ListFilterHandoverI {
    /**
     * the module whose list takes the selection
     */
    module: string;
    /**
     * the selected aggregate entries as the list holds them, field::aggdata
     */
    aggregates: string[];
}

/**
 * a component of a componentset as the metadata holds it
 */
export interface ComponentSetEntryI {
    /**
     * the id of the componentset item
     */
    id: string;
    /**
     * the name of the component
     */
    component: string;
    /**
     * the configuration the component is rendered with
     */
    componentconfig: Record<string, unknown>;
    /**
     * the position of the component in the componentset
     */
    sequence: number;
}

/**
 * a toast or alert shown by the toast service
 */
export interface ToastI {
    /**
     * the id the toast is cleared by
     */
    id: string;
    /**
     * the kind of message, e.g. success or error
     */
    type: 'default' | 'warning' | 'info' | 'success' | 'error';
    /**
     * whether it renders as a toast or as an alert
     */
    theme: 'toast' | 'alert';
    /**
     * the label or text of the message
     */
    text: string;
    /**
     * an optional long text below the message
     */
    description: string;
    /**
     * the code that keeps a message from being shown more than once at a time
     */
    code?: string;
}

/**
 * a signed proof of work challenge of the backend (SpiceProofOfWork)
 */
export interface ProofOfWorkChallengeI {
    /**
     * random hex string the nonce is appended to
     */
    salt: string;
    /**
     * number of leading zero bits the SHA-256 hash of salt and nonce must have
     */
    difficulty: number;
    /**
     * unix time the challenge expires at
     */
    expires: number;
    /**
     * signature of the challenge, sent back unchanged
     */
    signature: string;
}

/**
 * a script of a library the libloader loads, from sysuilibs
 */
export interface LibraryScriptI {
    /**
     * true once the script is loaded
     */
    loaded: boolean;
    /**
     * the address of the script, e.g. vendor/mermaid/mermaid.min.js
     */
    src: string;
}

/**
 * a json schema of the sysjsonschemas load task, global or custom
 */
export interface JsonSchemaI {
    /**
     * the id of the schema
     */
    id: string;
    /**
     * the name the schema is listed under
     */
    label: string;
    /**
     * the schema itself as json string
     */
    schema_definition: string;
    /**
     * g for a global schema, c for a custom one
     */
    scope?: string;
}

/**
 * the definition of an object json schema, the properties of the object keyed by name
 */
export interface ObjectJsonSchemaDefinitionI {
    /**
     * always object
     */
    type: string;
    /**
     * the properties of the object
     */
    properties: {[property: string]: {[keyword: string]: unknown}};
    /**
     * the names of the properties that must be filled in
     */
    required?: string[];
}

/**
 * one entry of the add params mapping of a category tree link: copies a property of the add_params of the picked node to a field of the linked module
 */
export interface CategoryTreeAddParamsMappingI {
    /**
     * the property in the add_params of the category node, a property of the json schema of the tree
     */
    addparam: string;
    /**
     * the field of the linked module the value is written to
     */
    field: string;
}

/**
 * the kind of an email address on an email
 */
export type EmailAddressTypeT = 'from' | 'to' | 'cc' | 'bcc';

/**
 * one recipient address of an email as held in the field recipient_addresses
 */
export interface EmailRecipientI {
    /**
     * the id of the entry
     */
    id: string;
    /**
     * whether the address is the sender or a to, cc or bcc recipient
     */
    address_type: EmailAddressTypeT;
    /**
     * the email address itself
     */
    email_address: string;
    /**
     * the id of the email address record, when the address is known
     */
    email_address_id?: string;
    /**
     * the module of the record the address belongs to
     */
    parent_type?: string;
    /**
     * the id of the record the address belongs to
     */
    parent_id?: string;
    /**
     * the name of the record the address belongs to, as delivered with the email
     */
    parent_name?: string;
}

/**
 * a known email address found by a search or for a related record, with the record it belongs to
 */
export interface EmailAddressRecordI {
    /**
     * the id of the record the address belongs to
     */
    id: string;
    /**
     * the module of the record the address belongs to
     */
    module: string;
    /**
     * the display name of the record
     */
    summary_text: string;
    /**
     * the email address
     */
    email_address: string;
    /**
     * the id of the email address record
     */
    email_address_id: string;
}

/**
 * an email template as returned by the template list
 */
export interface EmailTemplateI {
    /**
     * the id of the template
     */
    id: string;
    /**
     * the name of the template
     */
    name: string;
    /**
     * the display name of the template
     */
    summary_text?: string;
    /**
     * the template type, email templates have the type email
     */
    type: string;
    /**
     * the module the template is meant for, * for all modules
     */
    for_bean: string;
    /**
     * the editor the template was written with
     */
    editor_type?: string;
}

/**
 * the email fields a template writes to
 */
export interface EmailTemplateTargetFieldsI {
    /**
     * the field that takes the subject
     */
    subject: string;
    /**
     * the field that takes the body
     */
    body: string;
    /**
     * the field that takes the reply to address, none when the record has no such field
     */
    replyTo?: string;
    /**
     * false to copy the template with its placeholders instead of parsing it for the parent record, e.g. for a scheduled email that is parsed per recipient
     */
    isParsed?: boolean;
}

/**
 * an email template parsed for a record
 */
export interface ParsedEmailTemplateI {
    /**
     * the subject with the record's values filled in
     */
    subject: string;
    /**
     * the html body with the record's values filled in
     */
    body_html: string;
    /**
     * the reply to address set on the template
     */
    reply_to_addr: string;
}

/**
 * the settings of an outbound mailbox as cached by the mailbox field
 */
export interface MailboxSettingsI {
    /**
     * the id of the mailbox
     */
    value: string;
    /**
     * the display name of the mailbox
     */
    display: string;
    /**
     * the email address the mailbox sends from
     */
    email_address?: string;
    /**
     * '1' when attachments may be sent as zip archive
     */
    zip_compress: string;
    /**
     * '1' when a read receipt may be requested
     */
    send_read_receipt: string;
    /**
     * '1' when attachments may be sent as download link
     */
    downloadlink_attachments: string;
    /**
     * the largest total size of the attachments in bytes
     */
    max_upload: number;
}
