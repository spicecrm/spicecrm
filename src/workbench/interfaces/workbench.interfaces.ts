import {Signal, WritableSignal} from "@angular/core";

export interface ChangeHistoryRecordI {
    id: string;
    /**
     * when applying multiple changes at once e.g. field sequence for all objects
     * set this property to mark all related object to be changed simultaneously
     */
    groupId?: string;
    obj: any;
    action: ChangeHistoryActionI;
    scope: string;
    key?: string | symbol;
    previousValue?: any;
    newValue?: any;
}

export type ChangeHistoryActionI = 'new' | 'update' | 'delete';

export interface ChangeReport<T> {
    dataset: string;
    added: T[];
    removed: T[];
    /**
     * records whose current content differs from their saved baseline; `properties` lists the top-level keys that changed
     */
    modified: { original: T; current: T; properties: string[] }[];
    hasChanges: boolean;
}

/**
 * a single atomic operation applied to a tracked dataset; doubles as one undo/redo step. an 'update' carries a
 * whole-record snapshot from before and after the edit, so undo/redo just swap the record's content wholesale
 */
export interface TrackerChangeEvent {
    type: 'add' | 'delete' | 'update';
    datasetName: string;
    id: string;
    /**
     * order position affected by an 'add' or 'delete' event
     */
    index?: number;
    /**
     * top-level property changed by an 'update' event; used only to scope coalescing to one field, not for diffing
     */
    prop?: string;
    /**
     * whole-record snapshot before an 'update', stored as a detached clone so later edits can never pollute history
     */
    before?: any;
    /**
     * whole-record snapshot after an 'update', stored as a detached clone so later edits can never pollute history
     */
    after?: any;
    /**
     * ms timestamp of an 'update' event, used to coalesce rapid consecutive edits of the same property into one undo step
     */
    timestamp?: number;
    /**
     * set on every event recorded inside one batch() call; undo/redo revert or reapply the whole group as one step
     */
    batchId?: string;
}

/**
 * internal bookkeeping ChangeTrackerService keeps for one tracked dataset
 */
export interface TrackerDatasetState<T> {
    idKey: string;
    /**
     * ids currently visible, in display order; excludes soft-deleted ids
     */
    order: WritableSignal<string[]>;
    /**
     * bumped on every in-place mutation to invalidate the memoized data/report signals below
     */
    version: WritableSignal<number>;
    /**
     * live, mutable raw record per id, wrapped for consumers by ChangeTrackerService.wrap
     */
    records: Map<string, T>;
    /**
     * snapshot per id as of the last init()/commit() call, used to detect modifications
     */
    baseline: Map<string, T>;
    /**
     * cached edit-tracking Proxy per id, handed out to consumers
     */
    proxies: Map<string, T>;
    /**
     * ids removed from order via removeItem(), retained here so undo can restore them
     */
    deletedIds: Set<string>;
    /**
     * baselined ids whose current record differs from baseline, maintained incrementally on each edit so the
     * report is O(dirty) instead of deep-comparing every record on every recompute
     */
    dirtyIds: Set<string>;
    /**
     * memoized signal of the currently visible records, in order
     */
    data: Signal<T[]>;
    /**
     * memoized added/removed/modified report for this dataset
     */
    report: Signal<ChangeReport<T>>;
}
/**
 * a category tree as maintained in the category tree manager
 */
export interface CategoryTreeI {
    /**
     * the unique id of the tree
     */
    id: string;
    /**
     * the display name of the tree
     */
    name: string;
    /**
     * the name of an optional component rendering the additional parameters of a node
     */
    add_params_component?: string;
    /**
     * the id of an optional json schema describing the additional parameters of a node
     */
    sysjsonschema_id?: string;
}

/**
 * a single node of a category tree as maintained in the category tree manager
 */
export interface CategoryTreeNodeI {
    /**
     * the unique id of the node
     */
    id: string;
    /**
     * the name resp label of the node
     */
    node_name: string;
    /**
     * a short description to be displayed
     */
    node_description?: string;
    /**
     * a key value, unique within the siblings of the node
     */
    node_key: string;
    /**
     * the sort order of the node within its siblings, maintained by drag and drop
     */
    node_sequence: number;
    /**
     * the id of the parent node, empty for a node on the top level
     */
    parent_id: string;
    /**
     * the id of the tree the node belongs to
     */
    syscategorytree_id: string;
    /**
     * set to true to make the node selectable
     */
    selectable: boolean;
    /**
     * set to mark the node as favorite
     */
    favorite: boolean;
    /**
     * the status, a for active, i for inactive, c for created
     */
    node_status: string;
    /**
     * an optional color assigned to the node
     */
    color?: string;
    /**
     * optional additional data maintained by the add params component
     */
    add_params?: Record<string, unknown>;
    /**
     * the date the node is valid from
     */
    valid_from?: string;
    /**
     * the date the node is valid to
     */
    valid_to?: string;
    /**
     * set to 1 to mark the node as deleted
     */
    deleted: number;
}

/**
 * a module of the system as returned by the admin module list
 */
export interface SysModuleI {
    /**
     * the unique id of the module
     */
    id: string;
    /**
     * the name of the module
     */
    module: string;
}

/**
 * an object repository entry mapping a component name to the module repository declaring it
 */
export interface ObjectRepositoryItemI {
    /**
     * the unique id of the entry
     */
    id: string;
    /**
     * the component name the entry is resolved by
     */
    object: string;
    /**
     * the component class name
     */
    component: string;
    /**
     * the component configuration as json string
     */
    componentconfig: string;
    /**
     * flag whether the component is deprecated
     */
    deprecated: '0' | '1';
    /**
     * the description of the component
     */
    description: string;
    /**
     * the package the entry belongs to
     */
    package: string;
    /**
     * the version the entry belongs to
     */
    version: string;
}

/**
 * the view modes of the ERM viewer
 */
export type ErmModeI = 'overview' | 'focus';

/**
 * the end notation of an edge: exactly one, zero or one, zero to many
 */
export type ErmEndTypeI = 'one' | 'zone' | 'zm';

/**
 * the type of a dictionary definition as shown in the ERM viewer
 */
export type ErmEntityTypeI = 'module' | 'metadata' | 'relationship' | 'system' | 'template';

/**
 * a database column a composite domain adds for a field
 */
export interface ErmSubFieldI {
    /**
     * the column name, the domain field name with the field name filled in
     */
    name: string;
    /**
     * the database type
     */
    dbType: string;
    /**
     * the length
     */
    length: string;
    /**
     * the id of the validation the column is checked against, empty where it has none
     */
    validationId: string;
}

/**
 * a field of an entity in the ERM viewer
 */
export interface ErmFieldI {
    /**
     * the dictionary item id
     */
    id: string;
    /**
     * the field name
     */
    name: string;
    /**
     * the name of the domain the field is based on
     */
    domain: string;
    /**
     * the id of the domain the field is based on
     */
    domainId: string;
    /**
     * the field type the domain declares
     */
    fieldType: string;
    /**
     * the description of the domain
     */
    domainDescription: string;
    /**
     * the id of the validation the field's own column is checked against, empty where it has none
     */
    validationId: string;
    /**
     * the database type of the domain's first field
     */
    dbType: string;
    /**
     * the length of the domain's first field
     */
    length: string;
    /**
     * the translated label of the field
     */
    label: string;
    /**
     * whether the field is required
     */
    isRequired: boolean;
    /**
     * whether the field is not stored in the database
     */
    isNonDb: boolean;
    /**
     * the description of the dictionary item
     */
    description: string;
    /**
     * the name of the template the field is inherited from, empty for an own field
     */
    source: string;
    /**
     * the columns the domain adds besides the field itself, empty for a simple domain
     */
    subFields: ErmSubFieldI[];
}

/**
 * one validation a field is checked against, with the values it allows
 */
export interface ErmFieldValidationI {
    /**
     * the column the validation belongs to, empty for the field's own column
     */
    column: string;
    /**
     * the name of the validation
     */
    name: string;
    /**
     * the kind of validation, enum for a value list
     */
    type: string;
    /**
     * the values it allows, in the order the validation sorts them
     */
    values: ErmValidationValueI[];
}

/**
 * one value a domain validation allows
 */
export interface ErmValidationValueI {
    /**
     * the value as it is stored
     */
    value: string;
    /**
     * the translated label of the value
     */
    label: string;
    /**
     * the color the value is shown in, empty where it has none
     */
    color: string;
    /**
     * the icon of the value, empty where it has none
     */
    icon: string;
    /**
     * whether the value is in force
     */
    isActive: boolean;
}

/**
 * a dictionary definition as an entity of the ERM viewer
 */
export interface ErmEntityI {
    /**
     * the dictionary definition id
     */
    id: string;
    /**
     * the dictionary definition name
     */
    name: string;
    /**
     * the database table
     */
    table: string;
    /**
     * the definition type
     */
    type: ErmEntityTypeI;
    /**
     * the content type of the definition
     */
    contentType: string;
    /**
     * the package the definition belongs to
     */
    packageName: string;
    /**
     * the version the definition belongs to
     */
    version: string;
    /**
     * the description of the definition
     */
    description: string;
    /**
     * the module using the definition, null when none does
     */
    module: string | null;
    /**
     * the fields defined by the definition itself
     */
    fields: ErmFieldI[];
    /**
     * the ids of the templates the definition references directly
     */
    templateIds: string[];
}

/**
 * one possible left side of a polymorphic relationship
 */
export interface ErmPolymorphI {
    /**
     * the dictionary definition id of the left side
     */
    lhsId: string;
    /**
     * the link name on the right side
     */
    linkName: string;
}

/**
 * a dictionary relationship as shown in the ERM viewer
 */
export interface ErmRelationshipI {
    /**
     * the relationship id
     */
    id: string;
    /**
     * the relationship name
     */
    name: string;
    /**
     * the relationship type
     */
    type: string;
    /**
     * the dictionary definition id of the left side
     */
    lhsId: string;
    /**
     * the dictionary definition id of the right side
     */
    rhsId: string;
    /**
     * the key field of the left side
     */
    lhsKey: string;
    /**
     * the key field of the right side
     */
    rhsKey: string;
    /**
     * the link name on the left side
     */
    lhsLink: string;
    /**
     * the link name on the right side
     */
    rhsLink: string;
    /**
     * the relate field on the right side
     */
    rhsRelate: string;
    /**
     * the dictionary definition id of the join table
     */
    joinId: string;
    /**
     * the join table column pointing to the left side
     */
    joinLhsKey: string;
    /**
     * the join table column pointing to the right side
     */
    joinRhsKey: string;
    /**
     * the role column of the join table
     */
    roleColumn: string;
    /**
     * the value of the role column
     */
    roleValue: string;
    /**
     * the package the relationship belongs to
     */
    packageName: string;
    /**
     * the version the relationship belongs to
     */
    version: string;
    /**
     * the description of the relationship
     */
    description: string;
    /**
     * the possible left sides of a polymorphic relationship
     */
    polymorphs: ErmPolymorphI[];
}

/**
 * the cardinality of an edge: one to many, many to many or one to one
 */
export type ErmEdgeKindI = '1n' | 'nm' | '11';

/**
 * an edge between two entities, one relationship can yield several edges
 */
export interface ErmEdgeI {
    /**
     * the edge id
     */
    id: string;
    /**
     * the relationship the edge represents
     */
    relationship: ErmRelationshipI;
    /**
     * the entity on the one side
     */
    fromId: string;
    /**
     * the entity on the many side
     */
    toId: string;
    /**
     * the cardinality
     */
    kind: ErmEdgeKindI;
    /**
     * whether it is a system relationship (user, orgunit, email address)
     */
    isSystem: boolean;
    /**
     * whether it is one side of a polymorphic relationship
     */
    isPolymorph: boolean;
    /**
     * the side of an N:M relationship this edge draws when join tables are shown as entities
     */
    viaJoin?: 'l' | 'r';
}

/**
 * a row of an entity box, a field or the row expanding the box
 */
export interface ErmNodeRowI {
    /**
     * the text of the row
     */
    name: string;
    /**
     * the role of the row
     */
    role: '' | 'pk' | 'fk' | 'more' | 'less';
    /**
     * the domain shown on the right
     */
    domain: string;
    /**
     * whether the field is required
     */
    isRequired: boolean;
    /**
     * whether the field has a composite domain whose columns can be shown
     */
    isExpandable?: boolean;
    /**
     * whether the columns of the composite domain are shown
     */
    isExpanded?: boolean;
    /**
     * whether the row is a column of the composite domain of the row above
     */
    isSubField?: boolean;
}

/**
 * a field selected in an entity box of the ERM viewer
 */
export interface ErmFieldSelectionI {
    /**
     * the entity id
     */
    entityId: string;
    /**
     * the field name
     */
    fieldName: string;
}

/**
 * an entity placed on the canvas
 */
export interface ErmNodeI {
    /**
     * the entity id
     */
    id: string;
    /**
     * the entity
     */
    entity: ErmEntityI;
    /**
     * the distance from the focused entity
     */
    depth: number;
    /**
     * the horizontal center
     */
    x: number;
    /**
     * the vertical center
     */
    y: number;
    /**
     * the width
     */
    w: number;
    /**
     * the height
     */
    h: number;
    /**
     * the field rows of the box
     */
    rows: ErmNodeRowI[];
    /**
     * the row index by field name
     */
    rowIndex: Map<string, number>;
    /**
     * whether the position was set before and is kept on the next build
     */
    isPlaced: boolean;
}

/**
 * the pan and zoom of the canvas
 */
export interface ErmViewportI {
    /**
     * the horizontal offset
     */
    x: number;
    /**
     * the vertical offset
     */
    y: number;
    /**
     * the zoom factor
     */
    k: number;
}

/**
 * an edge ready to be drawn
 */
export interface ErmEdgeViewI {
    /**
     * the edge id
     */
    id: string;
    /**
     * the svg path of the line
     */
    path: string;
    /**
     * the svg path of the crow's foot notation
     */
    decoration: string;
    /**
     * the circles of the crow's foot notation
     */
    circles: {x: number, y: number}[];
    /**
     * the stroke color
     */
    color: string;
    /**
     * the stroke width
     */
    width: number;
    /**
     * whether the line is dashed
     */
    isDashed: boolean;
    /**
     * the opacity
     */
    opacity: number;
    /**
     * the label, null when labels are off or the edge has none
     */
    label: {x: number, y: number, text: string, width: number} | null;
}

/**
 * a relationship listed in the details of an entity
 */
export interface ErmRelationshipRowI {
    /**
     * the edge
     */
    edge: ErmEdgeI;
    /**
     * the entity on the other side
     */
    other: ErmEntityI;
    /**
     * the cardinality as seen from the entity
     */
    cardinality: string;
    /**
     * the key columns
     */
    keys: string;
    /**
     * the color of the edge
     */
    color: string;
}

/**
 * the relationships of an entity grouped for the details
 */
export interface ErmRelationshipGroupI {
    /**
     * the label of the group
     */
    label: string;
    /**
     * the relationships of the group
     */
    rows: ErmRelationshipRowI[];
}

/**
 * a field row of an entity box ready to be drawn
 */
export interface ErmNodeRowViewI extends ErmNodeRowI {
    /**
     * the top of the row inside the box
     */
    y: number;
    /**
     * the background color, alternating
     */
    fill: string;
    /**
     * whether the row expands or collapses the box
     */
    isToggle: boolean;
}

/**
 * an entity box ready to be drawn
 */
export interface ErmNodeViewI {
    /**
     * the entity id
     */
    id: string;
    /**
     * the svg transform placing the box
     */
    transform: string;
    /**
     * the entity name
     */
    name: string;
    /**
     * the tooltip
     */
    title: string;
    /**
     * the width
     */
    w: number;
    /**
     * the height
     */
    h: number;
    /**
     * the header color
     */
    headerColor: string;
    /**
     * the border color
     */
    strokeColor: string;
    /**
     * the border width
     */
    strokeWidth: number;
    /**
     * the opacity
     */
    opacity: number;
    /**
     * the field rows
     */
    rows: ErmNodeRowViewI[];
}
