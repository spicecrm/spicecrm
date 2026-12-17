/**
 * @module ModuleOrgunits
 */

/**
 * the screen position and scale of the org chart content, used to convert screen coordinates into content coordinates
 */
export interface OrgChartOriginI {
    /**
     * the left screen coordinate of the content in px
     */
    left: number;
    /**
     * the top screen coordinate of the content in px
     */
    top: number;
    /**
     * the factor the content is currently scaled with
     */
    scale: number;
}

/**
 * the kind of an org chart connector: a solid line to a sub unit, a dashed line to a staff unit, a solid line ending in a diamond at a linked org chart or the spine and branches of stacked teams
 */
export type OrgChartConnectorTypeT = 'line' | 'staff' | 'chart' | 'stack';

/**
 * how the org chart is laid out: compact stacks teams of leaf units, classic always draws a plain tree
 */
export type OrgChartLayoutT = 'compact' | 'classic';

/**
 * one connector path of the org chart
 */
export interface OrgChartConnectorI {
    /**
     * the svg path in unscaled content coordinates
     */
    path: string;
    /**
     * whether the connector leads to a sub unit or to a staff unit
     */
    type: OrgChartConnectorTypeT;
}

/**
 * the figures a node shows, as the figures route of the org unit delivers them
 */
export interface OrgUnitFiguresI {
    /**
     * the employees holding a position of the unit today
     */
    hc: number;
    /**
     * the FTE of the current position assignments of the unit
     */
    fte: number;
    /**
     * the employees holding a position marked as head as full records, a unit can have several
     */
    heads: OrgUnitHeadRecordI[];
    /**
     * whether a position of the unit is marked as head, held or not
     */
    hasHeadPosition: boolean;
}

/**
 * the units and linked org charts of an org chart as the allOrgunits route delivers them
 */
export interface OrgChartContentI {
    /**
     * the units of the org chart, the root has no parent
     */
    orgunits: OrgChartUnitRecordI[];
    /**
     * the org charts linked below units of the org chart
     */
    orgcharts: OrgChartLinkRecordI[];
}

/**
 * an org unit of a chart, sourcechartid is set on units of a linked org chart shown inline
 */
export interface OrgChartUnitRecordI {
    /**
     * the id of the unit
     */
    id: string;
    /**
     * the name of the unit
     */
    name: string;
    /**
     * the parent unit, empty for the root
     */
    parent_id?: string;
    /**
     * the org chart the unit belongs to
     */
    orgchart_id?: string;
    /**
     * whether the unit is a staff unit, arrives as "0"/"1", number or boolean
     */
    is_staff_unit?: string | number | boolean;
    /**
     * the order of the unit among its siblings, empty while the siblings sort by name
     */
    sequence?: string | number | null;
    /**
     * the access of the user to the unit
     */
    acl?: { edit?: boolean, [action: string]: boolean };
    /**
     * the linked org chart the unit was loaded from, empty for units of the chart itself
     */
    sourcechartid?: string;
    /**
     * any other field of the unit
     */
    [field: string]: unknown;
}

/**
 * an org chart linked below a unit, sourcechartid is set when it was loaded with a linked org chart shown inline
 */
export interface OrgChartLinkRecordI {
    /**
     * the id of the linked org chart
     */
    id: string;
    /**
     * the name of the linked org chart
     */
    name: string;
    /**
     * the unit the org chart hangs below
     */
    orgunit_id: string;
    /**
     * the access of the user to the linked org chart
     */
    acl?: { view?: boolean, [action: string]: boolean };
    /**
     * the linked org chart it was loaded with, empty for charts linked in the chart itself
     */
    sourcechartid?: string;
    /**
     * any other field of the org chart
     */
    [field: string]: unknown;
}

/**
 * one step of the path above an org chart: the parent org chart and the unit the chart below hangs under
 */
export interface OrgChartBreadcrumbI {
    /**
     * the id of the parent org chart
     */
    chartId: string;
    /**
     * the name of the parent org chart
     */
    chartName: string;
    /**
     * the name of the unit the chart below hangs under
     */
    unitName: string;
}

/**
 * an employee heading an org unit, a full employee record with the fields of the position assignment
 */
export interface OrgUnitHeadRecordI {
    /**
     * the id of the employee
     */
    id: string;
    /**
     * the full name of the employee
     */
    summary_text?: string;
    /**
     * any other field of the employee
     */
    [field: string]: unknown;
}

/**
 * one row of the list the org chart is shown as on narrow screens
 */
export interface OrgChartListRowI {
    /**
     * the id of the unit or linked org chart
     */
    id: string;
    /**
     * whether the row is an org unit or a linked org chart
     */
    module: 'OrgUnits' | 'OrgCharts';
    /**
     * the name of the unit or linked org chart
     */
    name: string;
    /**
     * the indentation level, the top unit has 0
     */
    depth: number;
    /**
     * whether the unit is a staff unit
     */
    isStaff: boolean;
    /**
     * the sub units and linked org charts below the unit, shown on the collapse toggle
     */
    childCount: number;
    /**
     * whether the sub units of the unit are hidden
     */
    isCollapsed: boolean;
}

/**
 * a unit or linked org chart below a unit, in the order the chart shows them
 */
export interface OrgChartChildI {
    /**
     * whether the child is an org unit or a linked org chart
     */
    module: 'OrgUnits' | 'OrgCharts';
    /**
     * the id of the unit or linked org chart
     */
    id: string;
    /**
     * the name of the unit or linked org chart
     */
    name: string;
    /**
     * the root unit of the frame when the child is a linked org chart shown inline
     */
    rootId?: string;
    /**
     * whether the user may move the child within its siblings
     */
    canArrange?: boolean;
}

/**
 * an employee holding a position of an org unit, a full employee record with the position it holds
 */
export interface OrgUnitMemberI extends OrgUnitHeadRecordI {
    /**
     * the id of the position the employee holds
     */
    hcmjobposition_id: string;
    /**
     * the name of the position the employee holds
     */
    hcmjobposition_name: string;
    /**
     * whether the position heads the unit
     */
    is_head: boolean;
}

/**
 * the chart image the backend rendered
 */
export interface OrgChartExportResultI {
    /**
     * the file content, base64 encoded
     */
    content: string;
    /**
     * the mime type of the file
     */
    mimetype: string;
}
