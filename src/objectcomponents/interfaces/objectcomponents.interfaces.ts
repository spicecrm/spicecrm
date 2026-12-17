import {ComponentRef, OutputRef, Signal, TemplateRef} from "@angular/core";


/**
 * holds an interface for object checklists component checklist item
 */
export interface ChecklistItemI {
    id: string;
    isCompleted: boolean;
    text: string;
    textBackup?: string;
    isChanged?: boolean;
}/**
 * holds an interface for object checklists component checklist
 */
export interface ChecklistI {
    id: string;
    name: string;
    items: ChecklistItemI[];
    showCompleted: boolean;
    showAddButton?: boolean;
}

/**
 * holds an interface for one selectable list component in the list view header list selector
 */
export interface ListSelectorEntryI {
    component: string;
    icon: string;
    label: string;
    hideOnMobile?: boolean;
}

/**
 * To be implemented when creating a new action set item button component
 */
export interface ActionSetItemI {
    /**
     * public method will be called from the ObjectActionContainerItem component,
     * when the action set item container (parent element) is clicked
     **/
    execute(): void;
    /**
     * public property contains the action set item config
     * will be set in AfterViewInit Hook in the ObjectActionContainerItem component
     */
    actionconfig?: any;
    /**
     * public property to be set in the button component that implements the interface
     * ObjectActionContainerItem will propagate the flag to the parent to implement
     * the disabled property on the button html element
     */
    disabled?: boolean;
    /**
     * public property to be set in the button component that implements the interface
     * ObjectActionContainerItem will propagate the flag to the parent to set the slds-hide
     * class on the button html element
     */
    hidden?: boolean;
    /**
     * public property holds a reference of the modal component which implements this interface
     * will be set by metadata.service.addComponentDirect when rendering the component dynamically
     */
    self?: ComponentRef<unknown>;
}

/**
 * To be implemented when creating a modal component
 */
export interface ModalComponentI {
    /**
     * public property holds a reference of the modal component which implements this interface
     * will be set by metadata.service.addComponentDirect when rendering the component dynamically
     */
    self: ComponentRef<unknown>;
}

/**
 * To be implemented when creating a component set item
 */
export interface ComponentSetItemI {
    /**
     * public property contains the component set item config
     * will be set by the SystemComponentSet component
     */
    componentconfig: any;
    /**
     * public property holds a reference of the modal component which implements this interface
     * will be set by metadata.service.addComponentDirect when rendering the component dynamically
     */
    self?: ComponentRef<unknown>;
}

/**
 * a filter of the lookup modal the user can switch off in its header, shown with a label and optionally a module name
 */
export interface ObjectModalLookupSwitchableFilterI {
    /**
     * the label of the checkbox that switches the filter
     */
    label: string;
    /**
     * the module whose name is shown after the label
     */
    module?: string;
    /**
     * the conditions applied while the filter is on
     */
    filter: ObjectListFilterI;
}

export interface ObjectListFilterI {
    logicaloperator: string,
    groupscope: 'all' | 'own' | 'creator',
    groupstate?: 'active' | 'inactive' | 'activeAndInactive',
    conditions: Array<any>,
    geography?: Object,
    field?: string,
    operator?: string,
    filtervalue?: string
}

export interface ObjectActionMenuItemI {
    disabled: boolean,
    id: string,
    sequence: number,
    action: string,
    component: string | undefined,
    actionconfig: Object,
    singlebutton:  boolean,
    displayasicon?: boolean
}

/**
 * generic basic bean interface
 */
export interface SpiceBeanI {
    id: string;
    name?: string;
    summary_text?: string;
    deleted?: boolean;
    [key: string]: any
}

/**
 * possible states for a model field
 */
export type ModelFieldStateI = 'editable' | 'invalid' | 'required' | 'incomplete' | 'disabled' | 'hidden' | 'readonly';
/**
 * field states object
 */
export type ModelFieldStatesI  = {
    [State in ModelFieldStateI]: boolean
}

export interface ModuleFieldTranslationI {
    id?: string;
    translation_language: string;
    bean_module?: string;
    bean_id?: string;
    field_name?: string;
    translation_text: string;
}

export interface ModuleFieldTranslationsObjectI {
    [key: string]: ModuleFieldTranslationI;
}

export interface ModuleCharacteristicI extends SpiceBeanI {
    sequence: number;
    parent_id: string;
    parent_type: string;
    sysjsonschema_id: string;
    value: any;
}

/**
 * the format a text snippet is compiled to, depending on the editor it is inserted into
 */
export type TextSnippetFormatT = 'HTML' | 'PLAIN';

/**
 * the componentconfig of the administration tab of a record
 */
export interface AdministrationTabConfigI {
    name?: string;
    collapsed?: boolean;
    unlinkorgunit?: boolean;
    requiredmodelstate?: string;
}

/**
 * an org unit as it is set into the assigned org unit of a record
 */
export interface AssignedOrgunitI {
    id: string;
    name: string;
}

/**
 * the componentconfig of the header of a model popover
 */
export interface ModelPopoverHeaderConfigI {
    field?: string;
    fieldconfig?: object;
}

/**
 * a bucket of a search aggregate: one value with the number of records holding it
 */
export interface ObjectListViewAggregateBucketI {
    /**
     * the value as it is filtered by
     */
    aggdata: string;
    /**
     * the value as it is shown
     */
    displayName: string;
    /**
     * the number of records holding the value
     */
    doc_count: number;
}

/**
 * one link of a related list fed by several links, as configured in the componentconfig links
 */
export interface ObjectRelatedLinkConfigI {
    /**
     * the name of the link field on the parent module
     */
    link: string;
    /**
     * the label shown for records related through the link, the link field's label when empty
     */
    label?: string;
    /**
     * set on the link new and selected records are related through
     */
    default?: boolean;
    /**
     * the css color of the pill shown for records related through the link, a neutral pill when empty
     */
    color?: string;
}

/**
 * how a link is shown as pill in a related list fed by several links
 */
export interface ObjectRelatedLinkDisplayI {
    /**
     * the text shown in the pill, the translated label or its first letter
     */
    label: string;
    /**
     * the full translated label, shown as title of the pill
     */
    title: string;
    /**
     * the background color, a neutral pill when empty
     */
    color?: string;
    /**
     * the text color readable on the background color
     */
    textColor?: string;
}

/**
 * the componentconfig of ObjectRelatedlistFlow: the related records as chronological flow by a date and a status
 */
export interface ObjectRelatedlistFlowConfigI {
    /**
     * the related module
     */
    object: string;
    /**
     * the link of the parent record to the related records
     */
    link?: string;
    /**
     * the fieldset of the main line of a card
     */
    fieldset: string;
    /**
     * the fieldset of the small line below the main line of a card
     */
    subfieldset?: string;
    /**
     * the actionset of the panel header, e.g. to create a related record
     */
    actionset?: string;
    /**
     * the actionset of the menu on a card
     */
    listitemactionset?: string;
    /**
     * the number of records loaded at once, the next ones load when the list is scrolled to its older end; 10 when not set
     */
    items?: number | string;
    /**
     * the date field that orders the flow
     */
    datefield: string;
    /**
     * further date fields of a record whose date counts, in this order, while the date field is empty
     */
    fallbackdatefields?: string[];
    /**
     * ASC shows the oldest record first and scrolls to the newest at the end, DESC shows the newest first; DESC when not set
     */
    sortdirection?: 'ASC' | 'DESC';
    /**
     * the height of the list: a number of pixels or a css height as maximum height, or full to fill the window down to its bottom; 400 when not set
     */
    height?: number | string;
    /**
     * shows only the flow without the related card around it, set when view all shows the flow
     */
    fullview?: boolean;
    /**
     * the enum field holding the status, rendered as status network field; its domain colours colour the dot
     */
    statusfield: string;
    /**
     * the statuses of a record still to be done, they count for overdue and for the next record
     */
    openstatuses?: string[];
    /**
     * the statuses of a record that does not take place, shown struck through
     */
    cancelledstatuses?: string[];
    /**
     * the statuses of a finished record, shown with a check in its dot
     */
    completedstatuses?: string[];
    /**
     * shows an open record whose date has passed as overdue
     */
    showoverdue?: boolean;
    /**
     * the label shown when there are no records, MSG_NO_RECORDS_FOUND when not set
     */
    emptylabel?: string;
}

/**
 * one value of the status domain of an ObjectRelatedlistFlow with the colour maintained in the Domain Manager
 */
export interface ObjectRelatedlistFlowStatusI {
    value: string;
    label: string;
    color: string | null;
}

/**
 * a related record as a node of an ObjectRelatedlistFlow
 */
export interface ObjectRelatedlistFlowEntryI {
    /**
     * the related record as held by the related models
     */
    data: Record<string, unknown>;
    /**
     * the date as YYYY-MM-DD, empty without a date
     */
    date: string;
    /**
     * the day and month of the date
     */
    day: string;
    /**
     * the year of the date
     */
    year: string;
    /**
     * the status value of the record
     */
    status: string;
    /**
     * the status domain value of the record, null for an unknown status
     */
    statusOption: ObjectRelatedlistFlowStatusI | null;
    /**
     * the colour of the dot and the pill: overdue, the status colour or a neutral grey
     */
    color: string;
    /**
     * true for an open record whose date has passed, when overdue is shown
     */
    isOverdue: boolean;
    /**
     * true for a record still to be done
     */
    isOpen: boolean;
    /**
     * true for a record that does not take place
     */
    isCancelled: boolean;
    /**
     * true for a finished record
     */
    isCompleted: boolean;
    /**
     * true when the record lies before today
     */
    isPast: boolean;
}

/**
 * a field of a fieldset as metadata.getFieldSetFields returns it
 */
export interface ObjectFieldsetFieldI {
    field: string;
    fieldconfig: Record<string, unknown>;
}

/**
 * a right column of the split record view, shown while the model is in a state, with its width on large screens
 */
export interface ObjectRecordViewSplitVariantI {
    /**
     * the model state the variant is shown in
     */
    requiredmodelstate: string;
    /**
     * the componentset of the right column
     */
    componentset: string;
    /**
     * the width of the right column on large screens, half by default
     */
    size?: '1-of-2' | '1-of-3';
}

/**
 * the comparison of two pdfs as the pdf diff route returns it
 */
export interface ObjectPdfDiffI {
    /**
     * the base64 encoded diff pdf
     */
    file: string;
    /**
     * a file name for the diff
     */
    file_name: string;
    /**
     * always application/pdf
     */
    file_mime_type: string;
    /**
     * the number of compared pages
     */
    pages_total: number;
    /**
     * the number of pages with differences, 0 when both pdfs have the same text
     */
    pages_differ: number;
    /**
     * the number of words only in the pdf compared with
     */
    words_removed: number;
    /**
     * the number of words only in the current pdf
     */
    words_added: number;
    /**
     * every change in reading order
     */
    changes: ObjectPdfDiffChangeI[];
}

/**
 * the layout of a pdf comparison: every page side by side, or only the changed sections
 */
export type ObjectPdfDiffModeT = 'full' | 'changes';

/**
 * one change of a pdf comparison as the pdf diff route returns it
 */
export interface ObjectPdfDiffChangeI {
    /**
     * removed, added or replaced
     */
    type: 'removed' | 'added' | 'replaced';
    /**
     * the page of the change in the pdf compared with, 1 based, null when it has no words there
     */
    originalPage: number | null;
    /**
     * the page of the change in the current pdf, 1 based, null when it has no words there
     */
    changedPage: number | null;
    /**
     * the removed words, shortened, empty for an addition
     */
    originalText: string;
    /**
     * the added words, shortened, empty for a removal
     */
    changedText: string;
    /**
     * the page of the comparison pdf showing the change, 1 based
     */
    outputPage: number;
}

/**
 * a change of a pdf comparison prepared for the list in the dialog
 */
export interface ObjectPdfDiffChangeItemI {
    /**
     * the page of the comparison pdf showing the change, 1 based
     */
    outputPage: number;
    /**
     * the pages of the change in both pdfs, e.g. 3 → 4
     */
    pages: string;
    /**
     * the display text of the kind of change
     */
    typeLabel: string;
    /**
     * the removed words
     */
    removedText: string;
    /**
     * the added words
     */
    addedText: string;
}

/**
 * the component config of the edit dialog: its actionset and the componentset it renders
 */
export interface ObjectEditModalConfigI {
    actionset?: string;
    componentset?: string;
}

/**
 * the email composer of the emails module as the send by email modal uses it, loaded by name
 */
export interface ObjectEmailComposerI {
    /**
     * emits when the composer is done: cancelled, sent, saved as draft or the draft discarded
     */
    action$: OutputRef<string>;
    /**
     * the footer with related record, cancel, draft and send, shown in the modal footer
     */
    footerTemplate: Signal<TemplateRef<unknown>>;
}
