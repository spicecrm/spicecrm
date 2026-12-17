/**
 * @module SystemComponents
 */

import {ElementRef} from "@angular/core";
import {CdkDragDrop, Point} from "@angular/cdk/drag-drop";

import {SpiceChartColumnI, SpiceChartSeriesI, SpiceChartTypeOneDimensional} from "../../include/spicecharts/interfaces/spicecharts.interfaces";

export * from "../../include/spicecharts/interfaces/spicecharts.interfaces";

/**
 * used for input radio group input
 */
export interface InputRadioOptionI {
    /** to be emitted when the input is checked */
    value: string;
    /** display label */
    label?: string;
    /** for dom unique id (will be set in the group) */
    id?: string;
    /** display icon instead of text */
    icon?: string;
    /** used for title attribute (will be defined from label if it is undefined) */
    title?: string;
    /** disabled value for the input */
    disabled?: boolean;
}

export interface SystemTreeItemI {
    id: string;
    name: string;
    parent_id?: string;
    parent_sequence?: string;
    clickable?: boolean;
    icon?: string;
    systemTreeDefs?: {
        icon?: string,
        expanded?: boolean,
        clickable?: boolean,
        level?: number,
        isSelected?: boolean,
        hasChildren?: boolean,
    };
}

export interface SystemTreeConfigI {
    draggable?: boolean;
    canadd?: boolean;
    expandall?: boolean;
    collapsible?: boolean;
}

export  type GoogleChartTypeOneDimensional = 'Area' | 'SteppedArea' | 'Bar' | 'Column' | 'Line' | 'Pie' | 'Donut' | 'Gauge';

export interface SystemSelectNgModelValue {
    id: string;
    name: string;
    group?: string;
}

/**
 * a field reached from the module of a filter through one or more links, as a condition stores it: parent:Module::link:Module:link::field:name
 */
export interface SystemFilterBuilderFieldPathI {
    /** the module at the end of the links, the module the field belongs to */
    module: string;
    /** the name of the field in that module */
    field: string;
    /** the links followed, each with the module it starts from */
    links: {module: string, link: string}[];
}

/**
 * the link the field path dialog of the filter builder starts from
 */
export interface SystemFilterBuilderStartLinkI {
    /** the module of the filter, the module the link belongs to */
    module: string;
    /** the name of the link in that module */
    link: string;
    /** the module the link leads to, the start of the tree */
    targetModule: string;
}

/**
 * a node of the module tree as it is selected in the field path dialog of the filter builder
 */
export interface SystemFilterBuilderTreeNodeI {
    /** the path from the start module to the node, e.g. root:Leads::link:Leads:emails */
    path: string;
    /** the module of the node */
    module: string;
    /** root for the start module itself */
    nodeId: string;
}

export interface SystemSelectOptionI {
    id: string;
    name: string;
    group?: string;
    content?: string;
    isGroup?: boolean;
    inactive?: boolean;
    /** the name of a utility icon shown in front of the option */
    icon?: string;
    /** the text shown when hovering the option, the content when not set */
    tooltip?: string;
}

export interface GoogleChartOptionsI {
    legend?: GoogleChartOptionLegendI;
    colors?: string[];
    fontSize?: number;
    is3D?: boolean;
    isStacked?: boolean;
    animation?: any;
    // for the Gauge
    greenFrom?:number;
    greenTo?:number;
    greenColor?:string;
    yellowFrom?:number;
    yellowTo?:number;
    yellowColor?:string;
    redFrom?:number;
    redTo?:number;
    redColor?:string;
    minorTicks?: number;
    max?: number;
    min?: number;
}

export interface GoogleChartOptionLegendI {
    position: 'right' | 'left' | 'top' | 'bottom' | 'none',
    alignment?: 'start' | 'center' | 'end'
}

export interface GoogleChartDataRowI {
    c: { v: string | number }[]
}

export interface GoogleChartDataColI {
    id: string;
    label?: string;
    type: string;
    role?: string
}

export interface GoogleChartDataI {
    cols: GoogleChartDataColI[];
    rows: GoogleChartDataRowI[]
}

export interface GoogleChartSelectedObject {
    column: number;
    row: number;
}

/**
 * the chart types a one dimensional chart renders a single series of values as
 */
export type ChartJSTypeOneDimensional = SpiceChartTypeOneDimensional;

export type GenerativeAIInputI = string | GenerativeAIInputObjectI;

/**
 * input object for the generative AI service
 */
interface GenerativeAIInputObjectI {
    type: 'file' | 'text';
    mime?: string;
    md5?: string;
    content?: string;
}

/**
 * this params config can be one of multiple interfaces based on the system selected service provider
 */
export type GenerativeAIParams = GeminiAIParams;

export interface GeminiAIParams {
    responseItemsSchema: {
        [key: string]: {
            type: 'STRING' | 'NUMBER' | 'INTEGER' | 'BOOLEAN' | 'ARRAY';
            maxLength?: number; // for string
            minLength?: number; // for string
            minimum?: number; // for integer
            maximum?: number; // for integer
            nullable?: boolean;
            enum?: string[];
            items?: {} // for array type
        };
    }

}

export interface ResizeEvent {
    left: number;
    width: number;
    top: number;
    height: number;
    deltaWidth: number;
    deltaHeight: number;
    handle: ResizeHandle;
}

export type ResizeConstrainFn = (
    userSize: { width: number; height: number; top: number; left: number },
    handle: ResizeHandle,
    element: ElementRef,
    dimensions: DOMRect,
    pickupPositionInElement: Point
) => { width?: number; height?: number, top?: number, left?: number };

export type ResizeHandle =
    | 'bottom-right'
    | 'bottom-left'
    | 'top-right'
    | 'top-left'
    | 'top'
    | 'bottom'
    | 'right'
    | 'left';

/**
 * object emitted by the SystemSizeListener Directive
 */
export interface SizeChangeI {
    rect: DOMRectReadOnly;
    element: HTMLElement;
}

/**
 * describes where a dragged item should currently be inserted, expressed as a reference to another item's own
 * cdkDragData rather than a numeric array index - a reference into the target array can never drift out of sync
 * with that array the way a separately-tracked index can (e.g. across a mid-drag DOM resort, or a shift-compensation
 * mismatch when the array is later mutated). Consumers resolve this into a concrete splice index themselves, by
 * looking `item` up in their own data array - see SystemInnerDropListService's class doc.
 */
export interface SystemInnerDropListAnchor {
    /**
     * the cdkDragData of the item to anchor against; undefined means the target list is empty, or that the
     * dragged item should land at the very start of it
     */
    item: any;
    /**
     * insert before ('start') or after ('end') item, matching that item's own start/end half-zones
     */
    position: 'start' | 'end';
}

/**
 * implemented by SystemInnerDropListDirective - lets SystemInnerDropListService notify the list an item actually
 * ended up anchored in, rather than the one CDK's own dropped event fired on (always the started list - CDK never
 * reassigns this itself unless the lists are natively connected via cdkDropListGroup/connectedTo, which this
 * service deliberately doesn't use - see the service's own class doc). Declared as an interface, rather than
 * importing the directive class directly into the service, to avoid a circular import between the two files.
 */
export interface SystemInnerDropListDropHandler {
    /**
     * @param event
     */
    notifyDropped(event: CdkDragDrop<any>): void;
}
/**
 * a range on the scale of the SystemSpiceGauge that is rendered in its own color
 */
export interface SpiceGaugeRangeI {
    /**
     * the value the range starts at, defaults to the lower end of the scale
     */
    from: number;
    /**
     * the value the range ends at, defaults to the upper end of the scale
     */
    to: number;
    /**
     * an optional css color overriding the default color of the range
     */
    color?: string;
}

/**
 * a property of an object json schema rendered as own input by system-json-object
 */
export interface SystemJsonObjectPropertyI {
    /**
     * the property name in the json object
     */
    name: string;
    /**
     * the json schema type of the property
     */
    type: string;
    /**
     * the label key shown for the property, the property name when not set
     */
    title?: string;
    /**
     * the value shown while the property is not set
     */
    default?: unknown;
    /**
     * the json schema of the property, passed on to the nested editor of array and object properties
     */
    definition: {[keyword: string]: unknown};
    /**
     * the input the property is rendered with, derived from its type, its enum or oneOf and its format
     */
    kind: SystemJsonObjectPropertyKindT;
    /**
     * the values a property with an enum or a oneOf list may take
     */
    options?: SystemJsonObjectPropertyOptionI[];
    /**
     * the modules a relate property picks its record from, in the order they are offered
     */
    modules?: string[];
    /**
     * the module a relate property offers first
     */
    defaultModule?: string;
    /**
     * the table, value field and display field a foreign key property takes its values from
     */
    foreignKey?: SystemJsonForeignKeyI;
    /**
     * whether the input takes half the row on wider screens, nested objects, tables, text areas and html take the full row
     */
    isHalfWidth: boolean;
    /**
     * whether the property must be filled in, listed in the required keyword of the object schema
     */
    isRequired: boolean;
}

/**
 * the input a property of an object json schema is rendered with by system-json-object
 */
export type SystemJsonObjectPropertyKindT = 'boolean' | 'number' | 'integer' | 'label' | 'array' | 'object' | 'enum' | 'date' | 'textarea' | 'html' | 'relate' | 'foreignkey' | 'multiselect' | 'address' | 'time' | 'datetime' | 'text';

/**
 * a value a json schema property with an enum or a oneOf list may take
 */
export interface SystemJsonObjectPropertyOptionI {
    /**
     * the value stored in the json object
     */
    value: string;
    /**
     * the label key shown for the value, the value itself when the schema gives no title
     */
    title: string;
    /**
     * the translated title shown in the list
     */
    display: string;
}

/**
 * a chapter of a markdown document, listed in the navigation of the markdown viewer
 */
export interface MarkdownChapterI {
    /**
     * the heading text without markdown formatting
     */
    title: string;
    /**
     * the heading level, 1 for h1
     */
    depth: number;
    /**
     * the anchor in-document links use for the heading, generated like github does
     */
    anchor: string;
    /**
     * the index of the section the chapter starts
     */
    sectionIndex: number;
}

/**
 * a part of a markdown document rendered as html, starting at a heading unless it is the text before the first heading
 */
export interface MarkdownSectionI {
    /**
     * the rendered html of the section
     */
    html: string;
    /**
     * the chapter the section starts, missing for the text before the first heading
     */
    chapter?: MarkdownChapterI;
}

/**
 * a color as hue, saturation and brightness, the model of the custom range of the color picker
 */
export interface SystemColorHsbI {
    /** the hue in degrees, 0 to 360 */
    hue: number;
    /** the saturation in percent, 0 to 100 */
    saturation: number;
    /** the brightness in percent, 0 to 100 */
    brightness: number;
}

/**
 * a color as red, green and blue channels, each 0 to 255
 */
export interface SystemColorRgbI {
    /** the red channel */
    red: number;
    /** the green channel */
    green: number;
    /** the blue channel */
    blue: number;
}

/**
 * the parts of a ckeditor 5 instance the markdown editor uses
 */
export interface CKEditorI {
    /** the registered commands by name */
    commands: {get(name: string): {value: unknown, isEnabled: boolean} | undefined};
    /** the editor model holding the document */
    model: {document: {on(eventName: string, callback: () => void): void}};
    /** the editing view, used to focus and style the editable */
    editing: {view: {
        focus(): void,
        change(callback: (writer: {setStyle(property: string, value: string, element: unknown): void}) => void): void,
        document: {getRoot(): unknown}
    }};
    /** the editor ui, its focus tracker tells whether the editable has the focus */
    ui: {focusTracker: {on(eventName: string, callback: (event: unknown, name: string, isFocused: boolean) => void): void}};
    /**
     * executes a command
     * @param name
     * @param options
     */
    execute(name: string, options?: unknown): void;
    /**
     * returns the content, markdown when the markdown plugin is active
     */
    getData(): string;
    /**
     * replaces the content, markdown when the markdown plugin is active
     * @param data
     */
    setData(data: string): void;
    /**
     * makes the editor read only for the given lock id
     * @param lockId
     */
    enableReadOnlyMode(lockId: string): void;
    /**
     * lifts the read only lock of the given lock id
     * @param lockId
     */
    disableReadOnlyMode(lockId: string): void;
    /**
     * destroys the editor and removes its ui
     */
    destroy(): Promise<void>;
}

/**
 * a toolbar button of the markdown editor executing a ckeditor command
 */
export interface MarkdownEditorButtonI {
    /** the ckeditor command the button executes */
    command: string;
    /** the utility icon of the button */
    icon: string;
    /** the label key shown as the button title */
    label: string;
    /** the options passed to the command */
    options?: unknown;
}

/**
 * a block format of the markdown editor heading select
 */
export interface MarkdownEditorHeadingI {
    /** the ckeditor model element name, paragraph or headingN */
    model: string;
    /** the html element the format renders as */
    view: string;
    /** the title shown in the select */
    title: string;
    /** the ckeditor css class of the format */
    class: string;
}

/**
 * a row of a heatmap with its label and one value per column
 */
export interface SystemHeatmapRowI {
    label: string;
    values: number[];
}

/**
 * a row of a heatmap as it is drawn, with the background and tooltip of every cell
 */
export interface SystemHeatmapCellRowI {
    key: string;
    label: string;
    isStencil: boolean;
    cells: {key: string, background: string, title: string}[];
}

/**
 * the grouping of a date heatmap: day and hour, week and weekday, or month and day of the month
 */
export type SystemChartTimeStreamHeatmapModeI = 'dayHour' | 'weekDay' | 'monthDay' | 'weekdayHour';

/**
 * a count of a date heatmap with the local date and time it belongs to, as YYYY-MM-DD HH:mm
 */
export interface SystemChartTimeStreamHeatmapValueI {
    date: string;
    count: number;
}

/**
 * the morph of a multi dimensional chart out of its placeholders into the loaded values
 */
export interface SpiceChartMorphI {
    /**
     * 'categories' while the placeholder categories grow or shrink to the loaded number, 'scale' while the placeholder values keep their relations and grow or shrink to the size of the loaded values, 'values' while the values move out of them
     */
    phase: 'categories' | 'scale' | 'values';
    /**
     * the placeholder series drawn last while loading
     */
    stencil: SpiceChartSeriesI[];
    /**
     * the series definitions the placeholder series were laid out with
     */
    stencilCols: SpiceChartColumnI[];
    /**
     * how far the placeholders had grown when the loaded values arrived, they keep growing from there
     */
    startGrowth: number;
}

/**
 * the categories, series and progress a multi dimensional chart is laid out with
 */
export interface SpiceChartMultiDimensionalDataI {
    /**
     * the series definitions with their plot type and axis
     */
    cols: SpiceChartColumnI[];
    /**
     * the labels of the categories
     */
    categories: string[];
    /**
     * the series with their color and values
     */
    series: SpiceChartSeriesI[];
    /**
     * the values of every series by category the animation moves from instead of growing out of the zero line
     */
    previousValues?: number[][];
    /**
     * the share of the space every category takes
     */
    categoryWeights?: number[];
    /**
     * the progress of the animation
     */
    progress: number;
}

/**
 * a word of a word cloud with the weight that sizes and colors it
 */
export interface SystemWordCloudItemI {
    /**
     * identifies the word, emitted back when it is clicked
     */
    key: string;
    /**
     * the text shown
     */
    label: string;
    /**
     * the weight of the word, e.g. how often it occurs
     */
    weight: number;
    /**
     * true when the word is selected
     */
    isActive?: boolean;
}

/**
 * a word of a word cloud as it is drawn
 */
export interface SystemWordCloudWordI {
    /**
     * the word it is drawn for
     */
    item: SystemWordCloudItemI;
    /**
     * the font size in px
     */
    fontSize: number;
    /**
     * the text color
     */
    color: string;
    /**
     * the opacity, lowered for the words that are not selected while others are
     */
    opacity: number;
    /**
     * the tooltip with the label and the weight
     */
    title: string;
}

/**
 * a tag suggested while tagging a record, with the number of records holding it
 */
export interface SystemInputTagSuggestionI {
    /**
     * the tag as it is spelled on the records
     */
    tag: string;
    /**
     * the number of records holding the tag
     */
    count: number;
}

/**
 * the colour scheme of the surface an image is shown on, for an image that only works on a light resp. a dark background
 */
export enum ImageSurface {
    light = 'light',
    dark = 'dark'
}

/**
 * the attributes the componentset sets on a component it renders
 */
export interface SystemComponentSetAttributesI {
    /**
     * the id of the componentset item the component is rendered from
     */
    componentsetitemid: string;
}

/**
 * a package repository the package loader can load from
 */
export interface PackageLoaderRepositoryI {
    /**
     * the id of the repository, empty for the default repository
     */
    id?: string;
    /**
     * the name shown in the repository selection
     */
    name?: string;
}

/**
 * a configuration package as the repository describes it
 */
export interface PackageLoaderPackageI {
    /**
     * the key of the package
     */
    package: string;
    /**
     * the display name of the package
     */
    name: string;
    /**
     * what the package contains
     */
    description?: string;
    /**
     * the tab the package is listed in
     */
    type: 'essentials' | 'config' | 'content';
    /**
     * comma separated keys of the packages it requires
     */
    packages?: string;
    /**
     * comma separated capabilities it requires on the server
     */
    extensions?: string;
    /**
     * true while the package is loaded on this system
     */
    installed?: boolean;
}

/**
 * a language package as the repository describes it
 */
export interface PackageLoaderLanguageI {
    /**
     * the language code, e.g. en_us
     */
    language_code: string;
    /**
     * the display name of the language
     */
    language_name: string;
    /**
     * true while the language is loaded on this system
     */
    installed?: boolean;
}

/**
 * the status group a package or language is shown in
 */
export type PackageLoaderStateT = 'loaded' | 'available' | 'blocked';

/**
 * the status filter of the package loader toolbar
 */
export type PackageLoaderFilterT = 'all' | PackageLoaderStateT;

/**
 * one requirement of a package, a required package or a server capability
 */
export interface PackageLoaderRequirementI {
    /**
     * whether a package or a server capability is required
     */
    kind: 'package' | 'extension';
    /**
     * the key of the package or the name of the capability
     */
    key: string;
    /**
     * the text shown on the chip
     */
    label: string;
    /**
     * true when the required package is loaded resp. the capability is active
     */
    isMet: boolean;
}

/**
 * a package together with everything the package loader derives from it to render its card
 */
export interface PackageLoaderPackageViewI {
    /**
     * the package itself
     */
    package: PackageLoaderPackageI;
    /**
     * the status group of the package
     */
    state: PackageLoaderStateT;
    /**
     * the packages and capabilities it requires
     */
    requirements: PackageLoaderRequirementI[];
    /**
     * the names of the loaded packages that require it
     */
    usedBy: string[];
    /**
     * why it cannot be loaded, null when it can
     */
    loadBlockedReason: string | null;
    /**
     * why it cannot be removed, null when it can
     */
    removeBlockedReason: string | null;
}

/**
 * a package that is loaded on this system but unknown to the repository
 */
export interface PackageLoaderErrorPackageI {
    /**
     * the package key found on the configuration rows
     */
    key: string;
    /**
     * the number of versioned configuration rows carrying the key, null when the backend does not tell
     */
    rowCount: number | null;
    /**
     * the text telling how many configuration rows carry the key, null when the number is unknown
     */
    rowCountLabel: string | null;
}

/**
 * a tab of the package loader
 */
export interface PackageLoaderTabI {
    /**
     * the package type the tab shows, or languages
     */
    scope: string;
    /**
     * the label of the tab
     */
    label: string;
    /**
     * false for content packages, whose loading leaves no trace, so they are never shown as loaded
     */
    isLoadTracked: boolean;
}

/**
 * the number of loaded and of all entries of one package loader tab
 */
export interface PackageLoaderCountI {
    /**
     * the number of loaded entries
     */
    loaded: number;
    /**
     * the number of all entries
     */
    total: number;
}

/**
 * a status group of the package loader with the packages it shows
 */
export interface PackageLoaderGroupI {
    /**
     * the status of the packages in the group
     */
    state: PackageLoaderStateT;
    /**
     * the label of the group heading
     */
    label: string;
    /**
     * the packages of the group
     */
    views: PackageLoaderPackageViewI[];
}

/**
 * a button of the package loader status filter
 */
export interface PackageLoaderFilterOptionI {
    /**
     * the filter the button sets
     */
    filter: PackageLoaderFilterT;
    /**
     * the label of the button
     */
    label: string;
    /**
     * the number of packages the filter shows
     */
    count: number;
}

/**
 * the definition of a package loader status group
 */
export interface PackageLoaderGroupDefinitionI {
    /**
     * the status of the packages in the group
     */
    state: PackageLoaderStateT;
    /**
     * the label of the group heading
     */
    label: string;
    /**
     * the label of the status filter button
     */
    filterLabel: string;
}

/**
 * the step a package card is in while it loads or removes its package, empty when idle
 */
export type PackageLoaderStepT = '' | 'package' | 'removing' | 'configuration';

/**
 * a dictionary whose database table does not match it, reported when a package fails to load
 */
export interface PackageLoaderDictionaryMismatchI {
    /**
     * what the detail is about, dictionary for a dictionary mismatch
     */
    scope: string;
    /**
     * the name of the dictionary
     */
    name: string;
    /**
     * the mismatching fields per dictionary name
     */
    mismatch: Record<string, unknown>;
}

/**
 * the error response of a failed package load
 */
export interface PackageLoaderLoadErrorI {
    /**
     * the error body
     */
    error?: {
        /**
         * the error itself
         */
        error?: {
            /**
             * the message to show
             */
            message?: string;
            /**
             * the dictionaries that do not match the database
             */
            details?: PackageLoaderDictionaryMismatchI[];
        };
    };
}

/**
 * a status group of the package loader languages tab
 */
export interface PackageLoaderLanguageGroupI {
    /**
     * the status of the languages in the group
     */
    state: PackageLoaderStateT;
    /**
     * the label of the group heading
     */
    label: string;
    /**
     * the languages of the group
     */
    languages: PackageLoaderLanguageI[];
    /**
     * the grid columns of the cards: the loaded languages twice as wide as the available ones
     */
    gridColumns: string;
}

/**
 * the error of a failed language load or removal, either a failed request or a 200 with success false
 */
export interface PackageLoaderLanguageErrorI {
    /**
     * the error body of a failed request
     */
    error?: {
        /**
         * the error itself
         */
        error?: {
            /**
             * the message to show
             */
            message?: string;
        };
    };
    /**
     * the reasons of a 200 with success false
     */
    errors?: string[];
}

/**
 * a timezone as option of the city select of the timezone input
 */
export interface SystemTimezoneOptionI {
    /**
     * the timezone, e.g. Europe/Vienna
     */
    value: string;
    /**
     * the city with the offset, e.g. Vienna (GMT+01:00)
     */
    display: string;
}

/**
 * the kind of field the json schema editor offers, each written to the schema as its own combination of type, format and oneOf
 */
export type SystemJsonSchemaFieldTypeT = 'text' | 'textarea' | 'html' | 'date' | 'time' | 'datetime' | 'dropdown' | 'multiselect' | 'address' | 'relate' | 'foreignkey' | 'decimal' | 'integer' | 'checkbox' | 'section' | 'table';

/**
 * what the right pane of the json schema editor shows: the attributes of the selected entry, the preview of the form in display or edit mode, the schema as json or the details projected by the host
 */
export type SystemJsonSchemaEditorPaneT = 'field' | 'preview' | 'source' | 'details';

/**
 * where the values of a dropdown field of the json schema editor come from: entered by hand or taken from a domain validation
 */
export type SystemJsonSchemaOptionSourceT = 'manual' | 'domain';

/**
 * a field type the json schema editor offers, with the label and the icon it is shown with
 */
export interface SystemJsonSchemaFieldTypeOptionI {
    /**
     * the field type
     */
    value: SystemJsonSchemaFieldTypeT;
    /**
     * the label key of the field type
     */
    label: string;
    /**
     * the utility icon of the field type in the structure tree
     */
    icon: string;
}

/**
 * a value of a dropdown field in a json schema
 */
export interface SystemJsonSchemaOptionI {
    /**
     * the value stored in the json object
     */
    const: string;
    /**
     * the label key shown for the value
     */
    title?: string;
}

/**
 * the json schema of an object or of one of its properties, as far as the json schema editor writes it
 */
export interface SystemJsonSchemaDefinitionI {
    /**
     * the json schema type
     */
    type?: string;
    /**
     * the label key shown for the property
     */
    title?: string;
    /**
     * the format of a string property, date for a date field
     */
    format?: string;
    /**
     * the value of a property while it is not set
     */
    default?: unknown;
    /**
     * the values of a dropdown field
     */
    oneOf?: SystemJsonSchemaOptionI[];
    /**
     * the properties of an object
     */
    properties?: {[property: string]: SystemJsonSchemaDefinitionI};
    /**
     * the names of the properties of an object that must be filled in
     */
    required?: string[];
    /**
     * false when an object allows no properties besides the ones it describes, set on address and relate fields
     */
    additionalProperties?: boolean;
    /**
     * the least number of rows of a table
     */
    minItems?: number;
    /**
     * the most rows a table may hold
     */
    maxItems?: number;
    /**
     * the schema of the rows of an array
     */
    items?: SystemJsonSchemaDefinitionI;
    /**
     * the modules a relate field picks its record from, in the order they are offered
     */
    'x-modules'?: string[];
    /**
     * the module a relate field offers first
     */
    'x-default-module'?: string;
    /**
     * the name of the domain validation a dropdown field takes its values from
     */
    'x-domainvalidation'?: string;
    /**
     * the table, value field and display field a foreign key field takes its values from
     */
    'x-foreignkey'?: SystemJsonForeignKeyI;
    /**
     * any other json schema keyword, kept as it is
     */
    [keyword: string]: unknown;
}

/**
 * an entry of the structure tree of the json schema editor
 */
export interface SystemJsonSchemaEditorNodeI {
    /**
     * the property names from the root down to the entry
     */
    path: string[];
    /**
     * the property name of the entry
     */
    name: string;
    /**
     * the label key of the entry
     */
    title?: string;
    /**
     * the field type of the entry
     */
    fieldType: SystemJsonSchemaFieldTypeT;
    /**
     * the utility icon of the field type
     */
    icon: string;
    /**
     * the nesting level, 0 for a property of the root object
     */
    depth: number;
    /**
     * whether the entry holds fields of its own, a section or a table, so fields can be added underneath
     */
    isContainer: boolean;
}


/**
 * the value of a relate property of a json object: the picked record with its module and summary text
 */
export interface SystemJsonRelateValueI {
    /**
     * the module of the record
     */
    module: string;
    /**
     * the id of the record
     */
    id: string;
    /**
     * the summary text of the record when it was picked
     */
    summary_text: string;
}

/**
 * a module a relate input offers, with its translated name for the module switcher
 */
export interface SystemInputRelateModuleOptionI {
    /**
     * the module name
     */
    module: string;
    /**
     * the translated module name
     */
    display: string;
}

/**
 * the reference of a foreign key field of a json schema: the rows of the table are offered, the value field is stored and the display field shown
 */
export interface SystemJsonForeignKeyI {
    /**
     * the dictionary table the values come from
     */
    table: string;
    /**
     * the column whose value is stored
     */
    value: string;
    /**
     * the column shown for a row
     */
    display: string;
}

/**
 * a message system-json-object shows below a property: the label and the values replacing its %s placeholders
 */
export interface SystemJsonObjectMessageI {
    /**
     * the label of the message
     */
    label: string;
    /**
     * the values replacing the %s placeholders of the label, in their order
     */
    nestedValues?: string[];
}

/**
 * a postal address as system-input-address edits it, with the coordinates it lies at
 */
export interface SystemAddressI {
    /**
     * the street, with the number when the system keeps no separate street number
     */
    street?: string;
    /**
     * the house number
     */
    street_number?: string;
    /**
     * the suffix of the house number, e.g. a stair or door
     */
    street_number_suffix?: string;
    /**
     * the person the address is to the attention of
     */
    attn?: string;
    /**
     * the postal code
     */
    postalcode?: string;
    /**
     * the city
     */
    city?: string;
    /**
     * the district of the city
     */
    district?: string;
    /**
     * the code of the state
     */
    state?: string;
    /**
     * the code of the country
     */
    country?: string;
    /**
     * the latitude the address lies at
     */
    latitude?: number;
    /**
     * the longitude the address lies at
     */
    longitude?: number;
}

/**
 * the parts of a postal address a user enters, without the coordinates
 */
export type SystemAddressPartT = 'street' | 'street_number' | 'street_number_suffix' | 'attn' | 'postalcode' | 'city' | 'district' | 'state' | 'country';

/**
 * the input a column of system-json-array needs beyond its type, read from the format of its schema
 */
export type SystemJsonArrayCellKindT = 'date' | 'time' | 'datetime';

/**
 * the type of a link of system-gantt-chart: finish to start, start to start, finish to finish, start to finish
 */
export type SystemGanttLinkTypeT = 'FS' | 'SS' | 'FF' | 'SF';

/**
 * how a row of system-gantt-chart is drawn: a bar, a summary bracket over its children, a diamond on one day, or nothing
 */
export type SystemGanttBarTypeT = 'task' | 'summary' | 'milestone' | 'none';

/**
 * an end of a bar of system-gantt-chart
 */
export type SystemGanttEdgeT = 'start' | 'end';

/**
 * the time scale system-gantt-chart is zoomed to, the unit of its lower header line
 */
export type SystemGanttScaleT = 'day' | 'week' | 'month' | 'quarter';

/**
 * one row of system-gantt-chart, in the order the rows are rendered top down
 */
export interface SystemGanttRowI {
    /** id of the row, what links and the emitted changes refer to */
    id: string;
    /** how the row is drawn */
    type: SystemGanttBarTypeT;
    /** first day of the bar as YYYY-MM-DD, the day of a milestone */
    start?: string;
    /** last day of the bar as YYYY-MM-DD, ignored on a milestone */
    end?: string;
    /** completion in percent, drawn as the filled part of a bar */
    progress?: number;
    /** true when the bar can be moved and resized */
    isEditable?: boolean;
    /** the latest day as YYYY-MM-DD the bar may start on when it is moved or its start is dragged */
    latestStart?: string;
    /** the earliest day as YYYY-MM-DD the bar may end on when it is moved or its end is dragged */
    earliestEnd?: string;
    /** first day as YYYY-MM-DD of a period marked on the bar, e.g. the time already booked on it */
    markerStart?: string;
    /** last day as YYYY-MM-DD of the period marked on the bar */
    markerEnd?: string;
    /** true when links can be drawn from and to the bar */
    isLinkable?: boolean;
    /** true when the bar shows a date that is not saved yet */
    isChanged?: boolean;
    /** true when the row is the selected one */
    isSelected?: boolean;
    /** the text the bar shows as its tooltip */
    title?: string;
}

/**
 * a link between two rows of system-gantt-chart
 */
export interface SystemGanttLinkI {
    /** id of the link */
    id: string;
    /** id of the row the link starts at, the predecessor */
    sourceId: string;
    /** id of the row the link points to, the successor */
    targetId: string;
    /** which end of the source the link leaves from and which end of the target it points to */
    type: SystemGanttLinkTypeT;
    /** true when the dates of the two rows break the link */
    isViolated?: boolean;
}

/**
 * a bar moved or resized in system-gantt-chart
 */
export interface SystemGanttBarChangeI {
    /** id of the row of the bar */
    rowId: string;
    /** the new first day as YYYY-MM-DD */
    start: string;
    /** the new last day as YYYY-MM-DD */
    end: string;
    /** true when the bar was moved as a whole, false when one of its ends was dragged */
    isMoved: boolean;
}

/**
 * a link drawn in system-gantt-chart from one bar to another
 */
export interface SystemGanttLinkCreateI {
    /** id of the row the link was drawn from */
    sourceId: string;
    /** id of the row the link was drawn to */
    targetId: string;
    /** the link type given by the ends the link was drawn from and to */
    type: SystemGanttLinkTypeT;
}

/**
 * a bar of system-gantt-chart as it is positioned in the timeline
 */
export interface SystemGanttBarI {
    /** the row the bar renders */
    row: SystemGanttRowI;
    /** pixels from the left of the timeline */
    left: number;
    /** width in pixels */
    width: number;
    /** pixels from the top of the timeline to the top of the row */
    top: number;
    /** pixels from the top of the timeline to the top of the bar itself */
    barTop: number;
    /** height of the bar in pixels */
    height: number;
    /** width of the filled part in pixels */
    progressWidth: number;
    /** pixels from the left of the timeline and width of the marked period, absent when the row marks none */
    marker?: {left: number, width: number};
}

/**
 * a link of system-gantt-chart as an svg path
 */
export interface SystemGanttLinkPathI {
    /** the link the path draws */
    link: SystemGanttLinkI;
    /** the svg path data */
    path: string;
}

/**
 * a cell of a header line of system-gantt-chart
 */
export interface SystemGanttScaleCellI {
    /** unique key of the cell */
    key: string;
    /** the text of the cell */
    label: string;
    /** pixels from the left of the timeline */
    left: number;
    /** width in pixels */
    width: number;
}

/**
 * a drag in progress in system-gantt-chart
 */
export interface SystemGanttDragI {
    /** id of the row whose bar is dragged */
    rowId: string;
    /** what the drag does: move the bar, drag one of its ends, or draw a link from one of its ends */
    mode: 'move' | 'start' | 'end' | 'link';
    /** the end a link is drawn from, true for the start */
    isFromStart?: boolean;
    /** the x position the pointer went down at, in pixels from the left of the viewport */
    originX: number;
    /** days the bar or one of its ends moved so far */
    deltaDays: number;
    /** the pointer position relative to the timeline while a link is drawn */
    pointer?: {x: number, y: number};
}

/**
 * one action of the rich text editor toolbar
 */
export interface RichTextToolbarItemI {
    /**
     * the icon of the button
     */
    icon: string;
    /**
     * the label key, shown as title on the button and as text in the overflow list
     */
    label: string;
    /**
     * the editor command state that marks the button active
     */
    activeCommand?: string;
    /**
     * runs the action
     */
    execute: () => void;
}

/**
 * a group of toolbar actions rendered as one button group, moved to the overflow list as a whole when the toolbar is too narrow
 */
export interface RichTextToolbarGroupI {
    /**
     * identifies the group
     */
    id: string;
    /**
     * the actions of the group
     */
    items: RichTextToolbarItemI[];
}
