/**
 * @module ModuleEmails
 */
import {OutputRef, WritableSignal} from '@angular/core';
import {Observable} from 'rxjs';
import {model} from '../../../services/model.service';
import {EmailTemplateI} from '../../../services/interfaces.service';
import {ObjectListFilterI, ObjectModalLookupSwitchableFilterI} from '../../../objectcomponents/interfaces/objectcomponents.interfaces';

/**
 * the form factor of the email composer, taken from its own width
 */
export type EmailComposerFormFactorT = 'small' | 'mid' | 'large';

/**
 * what the composer writes: an email to its recipients, or a scheduled email to a list of records that has no recipients and keeps the template placeholders
 */
export type EmailComposerModeT = 'email' | 'schedule';

/**
 * the settings of the composer when it is placed in a componentset, e.g. in the record view of a scheduled email
 */
export interface EmailComposerPanelConfigI {
    /**
     * what the composer writes, an email when not set
     */
    mode?: EmailComposerModeT;
    /**
     * true to leave out the footer with related record, cancel, draft and send
     */
    hideFooter?: boolean;
}

/**
 * what the email composer reports to its container once it is done
 */
export type EmailComposerActionT = 'cancel' | 'emailsent' | 'emaildraftsaved' | 'emaildraftdiscarded';

/**
 * the templates of one group in the template picker
 */
export interface EmailTemplateGroupI {
    /**
     * the heading of the group: general, or the module the templates are meant for
     */
    label: string;
    /**
     * the templates of the group
     */
    templates: EmailTemplateI[];
}

/**
 * a file the composer attaches to the email when it opens, e.g. a generated pdf
 */
export interface EmailComposerUploadFileI {
    /**
     * the file name
     */
    name: string;
    /**
     * the mime type of the file
     */
    type: string;
    /**
     * the size of the file in bytes
     */
    size: number;
    /**
     * the content of the file base64 encoded
     */
    filecontent: string;
}

/**
 * an attachment of the email as listed by the attachments service
 */
export interface EmailComposerAttachmentI {
    /**
     * the id of the attachment, empty while it is uploaded
     */
    id: string;
    /**
     * the file name
     */
    filename: string;
    /**
     * the mime type of the file
     */
    file_mime_type: string;
    /**
     * the size of the file in bytes
     */
    filesize: string | number;
    /**
     * when the file was attached
     */
    date?: {format: (format: string) => string};
    /**
     * the upload progress in percent, only set while the file is uploaded
     */
    uploadprogress?: number;
}

/**
 * an attachment as shown in the attachment list of the composer
 */
export interface EmailComposerAttachmentItemI {
    /**
     * the id of the attachment, empty while it is uploaded
     */
    id: string;
    /**
     * the file name
     */
    filename: string;
    /**
     * the mime type of the file
     */
    fileMimeType: string;
    /**
     * the formatted date the file was attached
     */
    dateText: string;
    /**
     * the readable size of the file
     */
    sizeText: string;
    /**
     * true while the file is uploaded
     */
    isUploading: boolean;
    /**
     * the upload progress in percent
     */
    uploadProgress: number;
}

/**
 * the members of the attachments module's add image dialog the composer uses
 */
export interface EmailAttachmentImageModalI {
    /**
     * emits once the image is uploaded
     */
    responseSubject: Observable<unknown>;
}

/**
 * a file taken or picked on the phone, as emitted by the attachments module's add from phone dialog
 */
export interface EmailAttachmentPhoneFileI {
    /**
     * the base64 encoded file content
     */
    file: string;
    /**
     * the file name
     */
    filename: string;
    /**
     * the mime type of the file
     */
    filemimetype: string;
}

/**
 * the members of the attachments module's add from phone dialog the composer uses
 */
export interface EmailAttachmentPhoneModalI {
    /**
     * emits every file that arrives from the phone
     */
    response: OutputRef<EmailAttachmentPhoneFileI>;
}

/**
 * the members of the attachments module's add from record dialog the composer uses
 */
export interface EmailAttachmentRecordModalI {
    /**
     * the email whose related record the attachments are taken from
     */
    parent: model;
}

/**
 * the settings of the attachments capability the composer uses
 */
export interface EmailAttachmentsCapabilityI {
    /**
     * true when files can be added from a phone
     */
    mobileupload?: boolean;
    /**
     * how many files the phone dialog accepts at once
     */
    mobileuploadmaxfiles?: number;
}

/**
 * the field config of the email header when it is placed in a fieldset
 */
export interface EmailComposerHeaderConfigI {
    /**
     * true to leave out the reply to address
     */
    hideReplyTo?: boolean;
    /**
     * true to show only the recipient lines, without sender and subject
     */
    recipientsOnly?: boolean;
    /**
     * true to leave the to row empty instead of starting with the address of the related record
     */
    nodetermination?: boolean;
}

/**
 * a sender or recipient as shown in the header of an email
 */
export interface EmailViewAddressI {
    /**
     * the id of the address entry of the email
     */
    id: string;
    /**
     * the email address
     */
    emailAddress: string;
    /**
     * the name of the linked record, empty for an unknown address
     */
    name: string;
    /**
     * the module of the linked record, empty for an unknown address
     */
    module: string;
    /**
     * the id of the linked record, empty for an unknown address
     */
    recordId: string;
}

/**
 * the recipients of one address type in the header of an email
 */
export interface EmailViewRecipientGroupI {
    /**
     * the label of the address type
     */
    label: string;
    /**
     * the recipients of the type
     */
    recipients: EmailViewAddressI[];
    /**
     * the first names or addresses shown in the compact recipient line
     */
    summary: string;
    /**
     * how many recipients the compact line leaves out
     */
    moreCount: number;
}

/**
 * a tracking action of an email as delivered by the related records route
 */
export interface EmailTrackingActionI {
    /**
     * the id of the tracking action
     */
    id: string;
    /**
     * when the action happened, in utc database format
     */
    date_entered: string;
    /**
     * the action, a value of the tracking action domain
     */
    action: string;
    /**
     * the name of the clicked link
     */
    trackinglink_name?: string;
    /**
     * the mail client the action came from
     */
    mail_client?: string;
    /**
     * the device the action came from
     */
    device?: string;
}

/**
 * a tracking action as shown in the tracking timeline of an email
 */
export interface EmailTrackingItemI {
    /**
     * the id of the tracking action
     */
    id: string;
    /**
     * the translated action
     */
    actionText: string;
    /**
     * the formatted date and time of the action
     */
    dateText: string;
    /**
     * the clicked link, mail client and device, as far as known
     */
    detailText: string;
}

/**
 * a module whose records can be assigned to an email, with the fieldsets and actions of its entries
 */
export interface EmailAssignmentModuleI {
    /**
     * the module of the records
     */
    module: string;
    /**
     * the link of the email to the records of the module
     */
    link: string;
    /**
     * the fieldset shown in one line below the name
     */
    headerfieldset?: string;
    /**
     * the fieldset shown as details of an entry
     */
    fieldset?: string;
    /**
     * the actionset of an entry
     */
    actionset?: string;
}

/**
 * the component config of the assignment list of an email
 */
export interface EmailAssignmentListConfigI {
    /**
     * the modules whose records are listed and can be added
     */
    modules?: EmailAssignmentModuleI[];
    /**
     * the actionset of the primary assignment
     */
    primaryactionset?: string;
}

/**
 * a record as delivered by the related records route
 */
export interface EmailAssignmentRecordDataI {
    /**
     * the id of the record
     */
    id: string;
    /**
     * the name of the record
     */
    summary_text?: string;
    /**
     * the other fields of the record
     */
    [field: string]: unknown;
}

/**
 * a record assigned to an email, with the module it belongs to
 */
export interface EmailAssignmentRecordI {
    /**
     * the module settings of the record
     */
    moduleConfig: EmailAssignmentModuleI;
    /**
     * the record
     */
    data: EmailAssignmentRecordDataI;
}

/**
 * the tabs of the side panel of a sent or received email
 */
export type EmailViewTabT = 'crm' | 'tracking';

/**
 * the component config of the view of a sent or received email
 */
export interface EmailViewConfigI {
    /**
     * the modules, fieldsets and actions of the assignments in the CRM tab
     */
    assignments?: EmailAssignmentListConfigI;
}

/**
 * the tabs of the schedule email modal: the composer or the preview of the email
 */
export type EmailScheduleTabT = 'details' | 'preview';

/**
 * the frame of the sending mailbox the preview of a scheduled email is rendered in
 */
export interface EmailScheduleMailboxFrameI {
    /**
     * the html above the text
     */
    header: string;
    /**
     * the html below the text
     */
    footer: string;
    /**
     * the css of the mailbox stylesheet
     */
    stylesheet: string;
}

/**
 * the fields of a mailbox the preview frame is built from
 */
export interface EmailScheduleMailboxDataI {
    /**
     * the html above the text
     */
    mailbox_header?: string;
    /**
     * the html below the text
     */
    mailbox_footer?: string;
    /**
     * the id of the html stylesheet
     */
    stylesheet?: string;
}

/**
 * whom a reply goes to: the sender, or the sender with every other recipient in cc
 */
export type EmailReplyModeT = 'reply' | 'replyall';

/**
 * subject and text of a reply or forward with the quoted history
 */
export interface EmailReplyTextsI {
    /**
     * the subject with the reply or forward prefix
     */
    name: string;
    /**
     * the text with the quoted history
     */
    body: string;
}
