/**
 * @module ModuleSpicePath
 */
import {inject, Injectable} from "@angular/core";

import {language} from "../../../services/language.service";
import {
    SpiceKanbanTileHighlightI,
    SpicePathStageAlertI,
    SpicePathStageColorsI,
    SpicePathStageLevelT,
    SpicePathStageTimerI
} from "../interfaces/kanbanmanager.interfaces";

/**
 * the units a tracked stage time is displayed in, from the largest one down, with the seconds it holds and the label of its name
 */
export const DURATION_UNITS: {unit: string, label: string, seconds: number}[] = [
    {unit: 'years', label: 'LBL_YEARS', seconds: 31536000},
    {unit: 'months', label: 'LBL_MONTHS', seconds: 2592000},
    {unit: 'weeks', label: 'LBL_WEEKS', seconds: 604800},
    {unit: 'days', label: 'LBL_DAYS', seconds: 86400},
    {unit: 'hours', label: 'LBL_HOURS', seconds: 3600},
    {unit: 'minutes', label: 'LBL_MINUTES', seconds: 60}
];

/**
 * the field type the stage timer domain renders through, by which a container recognises a module field built on it
 */
export const STAGE_TIMER_FIELD_TYPE = 'spicebeanguidestagetimer';

/**
 * the source name the stage timer offers its highlight under
 */
export const STAGE_TIMER_HIGHLIGHT_SOURCE = 'stagetimer';

/**
 * how strongly each level of the stage timer outranks the highlights other sources offer
 */
const STAGE_TIMER_PRIORITIES: Record<SpicePathStageLevelT, number> = {
    alert: 10,
    escalation: 20
};

/**
 * the colours the stage timer pill carries while the record ran past neither of its times
 */
export const STAGE_TIMER_NEUTRAL: SpicePathStageColorsI = {
    background: '#e5e5e5',
    foreground: '#2e2e2e'
};

/**
 * how a stage that ran past its alert or its escalation time is marked: the icon it carries anywhere, and the
 * colours the stage the record sits on is painted in, which a stage already left uses for its icon instead
 */
export const STAGE_ALERTS: Record<SpicePathStageLevelT, SpicePathStageAlertI> = {
    alert: {
        icon: 'warning',
        label: 'LBL_TIME_TO_ALERT',
        background: '#ff6a00',
        foreground: '#1a1a1a'
    },
    escalation: {
        icon: 'error',
        label: 'LBL_TIME_TO_ESCALATE',
        background: '#e3001b',
        foreground: '#ffffff'
    }
};

/**
 * formats the time a record spent in a bean guide stage and converts the alert and escalation times of a stage
 */
@Injectable({providedIn: 'root'})
export class StageTimerService {

    /**
     * language service resolving the short labels of the time units
     */
    private language = inject(language);

    /**
     * the highlight a stage timer stands for, undefined while it reports no level, so what draws the record asks
     * for it rather than having to know a stage timer exists
     * @param value the raw value of the timer field
     */
    public getHighlight(value: string): SpiceKanbanTileHighlightI {

        const level = this.parseTimer(value)?.level;

        if (!level) return undefined;

        const alert = STAGE_ALERTS[level];

        return {
            source: STAGE_TIMER_HIGHLIGHT_SOURCE,
            level,
            color: alert.background,
            contrast: alert.foreground,
            label: alert.label,
            priority: STAGE_TIMER_PRIORITIES[level]
        };
    }

    /**
     * the stage timer held by a field value, undefined for an empty value and for one that is not a stage timer
     * @param value the raw field value the domain handler wrote
     */
    public parseTimer(value: string): SpicePathStageTimerI {

        if (!value) return undefined;

        try {
            const timer = JSON.parse(value);
            return timer?.duration === undefined ? undefined : timer;
        } catch (e) {
            // the kanban tile lets an administrator name any field as its timer field, so this can be anything
            return undefined;
        }
    }

    /**
     * the given seconds in the largest whole unit they amount to, e.g. "3 d", and 0 minutes for anything below a minute
     * @param seconds
     */
    public formatDuration(seconds: number): string {

        const unit = DURATION_UNITS.find(u => seconds >= u.seconds) ?? DURATION_UNITS[DURATION_UNITS.length - 1];

        return `${Math.floor(seconds / unit.seconds)} ${this.language.getLabel(unit.label, '', 'short')}`;
    }

    /**
     * the given amount of the given unit in seconds, 0 while there is no amount or the unit is unknown
     * @param amount the amount of units, delivered as a string by the configuration payload
     * @param unit the unit the amount is set in
     */
    public thresholdSeconds(amount: number | string, unit: string): number {

        const unitSeconds = DURATION_UNITS.find(u => u.unit == unit)?.seconds;

        return +amount > 0 && unitSeconds ? +amount * unitSeconds : 0;
    }
}
