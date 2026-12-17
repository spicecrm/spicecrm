
export interface SpiceBeanGuideStageI {
    id: string;
    spicebeanguide_id: string;
    stage: string;
    secondary_stage: string;
    stage_sequence: number;
    stage_bucket: string;
    stage_color: string;
    stage_add_data: string;
    stage_label: string;
    stage_componentset: string;
    not_in_kanban: number;
    spicebeanguide_status: string;
    time_to_alert?: number | string;
    time_to_alert_unit?: string;
    time_to_escalate?: number | string;
    time_to_escalate_unit?: string;
    scope?: string;
    deleted?: 0 | 1;
    package?: string;
    version?: string;
}

export interface SpiceBeanGuideActiveStageI extends SpiceBeanGuideStageI {
    not_in_kanban: 0 | undefined;
}

export interface SpiceBeanGuideInactiveStageI extends SpiceBeanGuideStageI {
    not_in_kanban: 1;
}

export interface SpiceBeanGuidesI {
    id: string;
    module: string;
    status_field: string;
    build_language?: string;
    scope?: string;
    name: string;
    systextid: string;
    is_default?: 0 | 1;
    timetracked?: 0 | 1;
    package?: string;
    version?: string;
}

/**
 * a stage of a bean guide as the path renders it, the status value with the full stage definition behind it
 */
export interface SpiceBeanGuidePathStageI {
    stage: string;
    stagedata: SpiceBeanGuideStageI;
}

/**
 * a bean guide the way the configuration service hands it out at runtime, with its stages already resolved
 */
export interface SpiceBeanGuideConfigI {
    id: string;
    name: string;
    type: 'global' | 'custom';
    is_default: 0 | 1;
    timetracked: 0 | 1;
    statusfield: string;
    stages: SpiceBeanGuidePathStageI[];
}

/**
 * a highlight a kanban tile draws on itself, describing a state some source has flagged about the record: a
 * stage timer past its times today, a validation rule or anything else later. A source describes the state and
 * the colour it stands for, the tile decides how to draw it, and the strongest priority wins when several apply
 */
export interface SpiceKanbanTileHighlightI {
    source: string;
    level: string;
    color: string;
    contrast: string;
    label: string;
    priority: number;
}

/**
 * the level the time a record spent in a stage reached
 */
export type SpicePathStageLevelT = 'alert' | 'escalation';

/**
 * the stage timer of a record, the seconds it spent in the stage it sits on and the level that time reached
 */
export interface SpicePathStageTimerI {
    stage_id: string;
    duration: number;
    level: SpicePathStageLevelT | '';
}

/**
 * how a stage that ran past its alert or its escalation time is marked in the path: the icon, the colour it
 * carries on a stage already left, and the colours the stage the record sits on is painted in
 */
export interface SpicePathStageAlertI {
    icon: string;
    label: string;
    background: string;
    foreground: string;
}

/**
 * the mark one stage of the path carries, its icon with the colour already resolved for that stage
 */
export interface SpicePathStageMarkI {
    icon: string;
    label: string;
    color: string;
}

/**
 * the colours the stage the record sits on is painted in while it ran past one of its times
 */
export interface SpicePathStageColorsI {
    background: string;
    foreground: string;
}

export interface SpiceBeanGuideCheckI {
    id: string;
    spicebeanguide_id: string;
    stage_id: string;
    check_sequence: number;
    check_include: string;
    check_class: string;
    check_method: string;
    check_label: string;
    scope?: string;
}

export interface SpiceTextsI {
    id: string;
    description: string;
    parent_id: string;
    parent_type: string;
    text_id: string;
    text_language: string;
    deleted: 0 | 1;
}
