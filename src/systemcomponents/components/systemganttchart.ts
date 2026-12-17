/**
 * @module SystemComponents
 */
import {Component, computed, ElementRef, input, model, output, Signal, signal, viewChild} from '@angular/core';
import {
    SystemGanttBarChangeI,
    SystemGanttBarI,
    SystemGanttDragI,
    SystemGanttEdgeT,
    SystemGanttLinkCreateI,
    SystemGanttLinkI,
    SystemGanttLinkPathI,
    SystemGanttLinkTypeT,
    SystemGanttRowI,
    SystemGanttScaleCellI,
    SystemGanttScaleT
} from '../interfaces/systemcomponents.interfaces';

declare var moment: any;

/**
 * the share of the row height a bar takes, a summary drawn thinner than the bars below it
 */
const BAR_HEIGHT_SHARE: {[type: string]: number} = {task: 0.6, summary: 0.3};

/**
 * milliseconds of one day, what the day numbers of the chart count in
 */
const DAY_MS = 86400000;

/**
 * per scale the pixels one day takes, the days of space left before the first and after the last bar, the unit of the
 * upper and the lower header line and how a cell of each is labelled
 */
const SCALES: {[scale in SystemGanttScaleT]: {dayWidth: number, padding: number, upper: TimeUnitT, lower: TimeUnitT, upperFormat: string, lowerFormat: string}} = {
    day: {dayWidth: 28, padding: 7, upper: 'month', lower: 'day', upperFormat: 'MMMM YYYY', lowerFormat: 'D'},
    week: {dayWidth: 12, padding: 14, upper: 'month', lower: 'week', upperFormat: 'MMMM YYYY', lowerFormat: 'D MMM'},
    month: {dayWidth: 4, padding: 31, upper: 'year', lower: 'month', upperFormat: 'YYYY', lowerFormat: 'MMM'},
    quarter: {dayWidth: 1.5, padding: 92, upper: 'year', lower: 'quarter', upperFormat: 'YYYY', lowerFormat: '[Q]Q'}
};

/**
 * the scales from the finest to the coarsest, the order zooming walks through
 */
export const SYSTEM_GANTT_SCALE_ORDER: SystemGanttScaleT[] = ['day', 'week', 'month', 'quarter'];

/**
 * the unit a cell of a header line spans
 */
type TimeUnitT = 'day' | 'week' | 'month' | 'quarter' | 'year';

/**
 * the pixels a link runs straight out of a bar before it turns
 */
const LINK_STUB = 8;

/**
 * the edge length in pixels of the diamond a milestone is drawn as
 */
const MILESTONE_SIZE = 12;

/**
 * the day number of a date given as YYYY-MM-DD, days since 1970-01-01
 * @param date
 */
function toDay(date: string): number {
    const [year, month, day] = date.substring(0, 10).split('-').map(Number);
    return Math.round(Date.UTC(year, month - 1, day) / DAY_MS);
}

/**
 * the date of a day number as YYYY-MM-DD
 * @param day
 */
function toDate(day: number): string {
    return new Date(day * DAY_MS).toISOString().substring(0, 10);
}

/**
 * the first day of the unit the given day lies in, weeks starting on monday
 * @param day
 * @param unit
 */
function unitStart(day: number, unit: TimeUnitT): number {
    const date = new Date(day * DAY_MS);
    switch (unit) {
        case 'day':
            return day;
        case 'week':
            return day - (date.getUTCDay() + 6) % 7;
        case 'month':
            return Date.UTC(date.getUTCFullYear(), date.getUTCMonth(), 1) / DAY_MS;
        case 'quarter':
            return Date.UTC(date.getUTCFullYear(), date.getUTCMonth() - date.getUTCMonth() % 3, 1) / DAY_MS;
        case 'year':
            return Date.UTC(date.getUTCFullYear(), 0, 1) / DAY_MS;
    }
}

/**
 * the first day of the unit following the one that starts on the given day
 * @param day
 * @param unit
 */
function nextUnit(day: number, unit: TimeUnitT): number {
    const date = new Date(day * DAY_MS);
    switch (unit) {
        case 'day':
            return day + 1;
        case 'week':
            return day + 7;
        case 'month':
            return Date.UTC(date.getUTCFullYear(), date.getUTCMonth() + 1, 1) / DAY_MS;
        case 'quarter':
            return Date.UTC(date.getUTCFullYear(), date.getUTCMonth() + 3, 1) / DAY_MS;
        case 'year':
            return Date.UTC(date.getUTCFullYear() + 1, 0, 1) / DAY_MS;
    }
}

/**
 * timeline of a Gantt chart for rows rendered by a grid next to it: bars, summaries and milestones on a zoomable time scale, links between them, moving and resizing bars and drawing links by dragging
 */
@Component({
    selector: 'system-gantt-chart',
    templateUrl: '../templates/systemganttchart.html',
    host: {
        '[class.system-gantt-is-linking]': 'drag()?.mode == "link"'
    },
    styles: [`
        :host { display: block; position: relative; flex: 0 0 auto }
        .system-gantt-header { position: sticky; top: 0; z-index: 2; background: var(--slds-g-color-neutral-base-95, #f3f3f3); border-bottom: 1px solid var(--slds-g-color-border-base-1, #e5e5e5) }
        .system-gantt-header-line { position: relative; overflow: hidden }
        .system-gantt-header-cell { position: absolute; top: 0; bottom: 0; padding: 0 0.25rem; display: flex; align-items: center; border-left: 1px solid var(--slds-g-color-border-base-1, #e5e5e5); white-space: nowrap; overflow: hidden }
        .system-gantt-body { position: relative; overflow: hidden; touch-action: none; background-color: var(--slds-g-color-neutral-base-100, #fff) }
        .system-gantt-column { position: absolute; top: 0; bottom: 0; border-left: 1px solid var(--slds-g-color-border-base-1, #e5e5e5) }
        .system-gantt-row-selected { position: absolute; left: 0; right: 0; background: var(--slds-g-color-neutral-base-95, #f3f3f3) }
        .system-gantt-outside { position: absolute; top: 0; bottom: 0; background: var(--slds-g-color-neutral-base-30, #444); opacity: 0.08; pointer-events: none }
        .system-gantt-boundary { position: absolute; top: 0; bottom: 0; border-left: 2px dashed var(--slds-g-color-neutral-base-50, #747474); pointer-events: none; z-index: 1 }
        .system-gantt-today { position: absolute; top: 0; bottom: 0; width: 2px; background: var(--slds-g-color-error-base-50, #ea001e); opacity: 0.6; z-index: 1 }
        .system-gantt-bar { position: absolute; border-radius: 0.25rem; background: var(--slds-g-color-palette-blue-80, #aacbff); cursor: default; z-index: 1 }
        .system-gantt-bar-editable { cursor: grab }
        .system-gantt-bar-progress { position: absolute; left: 0; top: 0; bottom: 0; border-radius: 0.25rem; background: var(--slds-g-color-palette-blue-50, #0176d3) }
        .system-gantt-bar-summary { border-radius: 0; background: var(--slds-g-color-neutral-base-30, #444) }
        .system-gantt-bar-summary .system-gantt-bar-progress { border-radius: 0; background: var(--slds-g-color-neutral-base-10, #181818) }
        .system-gantt-bar-summary::before, .system-gantt-bar-summary::after { content: ''; position: absolute; bottom: -0.3rem; border: 0.3rem solid transparent; border-top-color: var(--slds-g-color-neutral-base-30, #444) }
        .system-gantt-bar-summary::before { left: 0; border-left-color: var(--slds-g-color-neutral-base-30, #444) }
        .system-gantt-bar-summary::after { right: 0; border-right-color: var(--slds-g-color-neutral-base-30, #444) }
        .system-gantt-bar-milestone { border-radius: 2px; transform: rotate(45deg); background: var(--slds-g-color-warning-base-60, #dd7a01) }
        .system-gantt-bar-changed { outline: 2px dashed var(--slds-g-color-warning-base-60, #dd7a01); outline-offset: 1px }
        .system-gantt-marker { position: absolute; z-index: 2; pointer-events: none; border-radius: 0.25rem; background: repeating-linear-gradient(135deg, var(--slds-g-color-neutral-base-10, #181818) 0 2px, transparent 2px 6px); opacity: 0.45 }
        .system-gantt-bar-handle { position: absolute; top: 0; bottom: 0; width: 6px; cursor: ew-resize }
        .system-gantt-bar-handle-start { left: 0 }
        .system-gantt-bar-handle-end { right: 0 }
        .system-gantt-link-dot { position: absolute; top: 50%; width: 10px; height: 10px; margin-top: -5px; border-radius: 50%; background: var(--slds-g-color-neutral-base-100, #fff); border: 2px solid var(--slds-g-color-palette-blue-50, #0176d3); cursor: crosshair; opacity: 0; z-index: 2 }
        .system-gantt-link-dot-start { left: -14px }
        .system-gantt-link-dot-end { right: -14px }
        .system-gantt-bar-milestone .system-gantt-link-dot { transform: rotate(-45deg) }
        .system-gantt-bar:hover .system-gantt-link-dot, :host.system-gantt-is-linking .system-gantt-link-dot { opacity: 1 }
        .system-gantt-links { position: absolute; top: 0; left: 0; pointer-events: none; overflow: visible; z-index: 1 }
        .system-gantt-link { fill: none; stroke: var(--slds-g-color-neutral-base-50, #747474); stroke-width: 1.5 }
        .system-gantt-link-violated { stroke: var(--slds-g-color-error-base-50, #ea001e) }
        .system-gantt-link-hit { fill: none; stroke: transparent; stroke-width: 10; pointer-events: stroke; cursor: pointer }
        .system-gantt-link-hit:hover + .system-gantt-link { stroke: var(--slds-g-color-palette-blue-50, #0176d3); stroke-width: 2.5 }
        .system-gantt-link-draft { fill: none; stroke: var(--slds-g-color-palette-blue-50, #0176d3); stroke-width: 1.5; stroke-dasharray: 4 3 }
    `],
    standalone: false
})
export class SystemGanttChart {

    /**
     * the rows in the order they are rendered top down, matching the grid next to the chart line by line
     */
    public rows = input<SystemGanttRowI[]>([]);

    /**
     * the links between the rows, a link to a row that is not rendered is left out
     */
    public links = input<SystemGanttLinkI[]>([]);

    /**
     * the first day as YYYY-MM-DD bars may start on, drawn as a line with the time before it shaded; no limit when unset
     */
    public boundaryStart = input<string>();

    /**
     * the last day as YYYY-MM-DD bars may end on, drawn as a line with the time after it shaded; no limit when unset
     */
    public boundaryEnd = input<string>();

    /**
     * the height of one row in pixels, the height of a line of the grid next to the chart
     */
    public rowHeight = input<number>(32);

    /**
     * the height of the two header lines together in pixels, the height of the header of the grid next to the chart
     */
    public headerHeight = input<number>(48);

    /**
     * set to true to render the chart without moving, resizing and linking
     */
    public readonly = input<boolean>(false);

    /**
     * the time scale the chart is zoomed to
     */
    public scale = model<SystemGanttScaleT>('week');

    /**
     * emits a bar that was moved or resized, the rows are not changed by the chart itself
     */
    public barChange$ = output<SystemGanttBarChangeI>();

    /**
     * emits a link drawn from one bar to another
     */
    public linkCreate$ = output<SystemGanttLinkCreateI>();

    /**
     * emits a link that was clicked
     */
    public linkClick$ = output<SystemGanttLinkI>();

    /**
     * emits the id of the row whose bar was clicked without being moved
     */
    public barClick$ = output<string>();

    /**
     * the drag going on, undefined while nothing is dragged
     */
    public drag = signal<SystemGanttDragI | undefined>(undefined);

    /**
     * the settings of the current scale
     */
    public scaleSettings = computed(() => SCALES[this.scale()]);

    /**
     * the day number of today
     */
    public today: number = toDay(moment().format('YYYY-MM-DD'));

    /**
     * the first and the one after the last day number of the timeline
     */
    public range: Signal<{start: number, end: number}> = computed(() => this.buildRange());

    /**
     * the width of the timeline in pixels
     */
    public timelineWidth: Signal<number> = computed(() => (this.range().end - this.range().start) * this.scaleSettings().dayWidth);

    /**
     * the height of the timeline in pixels, one row height per row
     */
    public bodyHeight: Signal<number> = computed(() => this.rows().length * this.rowHeight());

    /**
     * the cells of the upper header line
     */
    public upperCells: Signal<SystemGanttScaleCellI[]> = computed(() => this.buildCells(this.scaleSettings().upper, this.scaleSettings().upperFormat));

    /**
     * the cells of the lower header line, which are also the columns of the timeline
     */
    public lowerCells: Signal<SystemGanttScaleCellI[]> = computed(() => this.buildCells(this.scaleSettings().lower, this.scaleSettings().lowerFormat));

    /**
     * the background of the timeline: a line below every row and the weekends shaded on the scales fine enough to show them
     */
    public bodyBackground: Signal<string> = computed(() => this.buildBackground());

    /**
     * pixels from the left of the timeline to today, undefined when today lies outside of it
     */
    public todayLeft: Signal<number | undefined> = computed(() => this.today >= this.range().start && this.today < this.range().end ? this.toX(this.today) + this.scaleSettings().dayWidth / 2 : undefined);

    /**
     * pixels from the left of the timeline to the start of the first allowed day, undefined without a start boundary
     */
    public boundaryStartX: Signal<number | undefined> = computed(() => this.boundaryStart() ? this.toX(toDay(this.boundaryStart())) : undefined);

    /**
     * pixels from the left of the timeline to the end of the last allowed day, undefined without an end boundary
     */
    public boundaryEndX: Signal<number | undefined> = computed(() => this.boundaryEnd() ? this.toX(toDay(this.boundaryEnd()) + 1) : undefined);

    /**
     * the bars of the rows that carry dates, with the drag going on applied
     */
    public bars: Signal<SystemGanttBarI[]> = computed(() => this.buildBars());

    /**
     * the links whose two rows are rendered, as svg paths
     */
    public linkPaths: Signal<SystemGanttLinkPathI[]> = computed(() => this.buildLinkPaths());

    /**
     * the svg path of the link being drawn, from the end it was drawn from to the pointer
     */
    public draftLinkPath: Signal<string | undefined> = computed(() => this.buildDraftLinkPath());

    /**
     * the timeline the pointer positions are measured against
     */
    private timeline = viewChild<ElementRef<HTMLElement>>('timeline');

    /**
     * pixels from the left of the timeline to the start or the end of the bar of a row, undefined when the row has no bar
     * @param rowId
     * @param edge
     */
    public barEdgeX(rowId: string, edge: SystemGanttEdgeT): number | undefined {
        const bar = this.bars().find(candidate => candidate.row.id == rowId);
        return bar ? (edge == 'start' ? bar.left : bar.left + bar.width) : undefined;
    }

    /**
     * starts moving or resizing a bar, or drawing a link from one of its ends, capturing the pointer so the drag goes on outside the bar
     * @param event
     * @param bar
     * @param mode
     * @param isFromStart
     */
    public startDrag(event: PointerEvent, bar: SystemGanttBarI, mode: SystemGanttDragI['mode'], isFromStart?: boolean): void {

        event.stopPropagation();

        if (event.button != 0) return;

        const isAllowed = !this.readonly() && (mode == 'link' ? bar.row.isLinkable : bar.row.isEditable);

        // a bar that cannot be changed is still followed, so releasing it reads as a click on it
        if (!isAllowed) {
            if (mode == 'move') this.drag.set({rowId: bar.row.id, mode: 'move', originX: event.clientX, deltaDays: 0});
            return;
        }

        (event.target as Element).setPointerCapture(event.pointerId);
        event.preventDefault();

        this.drag.set({rowId: bar.row.id, mode, isFromStart, originX: event.clientX, deltaDays: 0, pointer: mode == 'link' ? this.toTimelinePoint(event) : undefined});
    }

    /**
     * follows the pointer while a bar is dragged, snapping to whole days
     * @param event
     */
    public moveDrag(event: PointerEvent): void {

        const drag = this.drag();

        if (!drag) return;

        if (drag.mode == 'link') {
            this.drag.set({...drag, pointer: this.toTimelinePoint(event)});
            return;
        }

        const bar = this.bars().find(candidate => candidate.row.id == drag.rowId);

        if (!bar?.row.isEditable || this.readonly()) return;

        const deltaDays = Math.round((event.clientX - drag.originX) / this.scaleSettings().dayWidth);

        if (deltaDays != drag.deltaDays) this.drag.set({...drag, deltaDays});
    }

    /**
     * ends a drag, emitting the moved or resized bar, the drawn link or the click on a bar that did not move
     * @param event
     */
    public endDrag(event: PointerEvent): void {

        const drag = this.drag();

        if (!drag) return;

        this.drag.set(undefined);

        if (drag.mode == 'link') {
            this.emitDrawnLink(drag, this.toTimelinePoint(event));
            return;
        }

        if (drag.deltaDays == 0) {
            if (drag.mode == 'move') this.barClick$.emit(drag.rowId);
            return;
        }

        const row = this.rows().find(candidate => candidate.id == drag.rowId);
        const [start, end] = this.applyDrag(row, drag);

        this.barChange$.emit({rowId: row.id, start: toDate(start), end: toDate(end), isMoved: drag.mode == 'move'});
    }

    /**
     * drops a drag the browser took the pointer away from
     */
    public cancelDrag(): void {
        this.drag.set(undefined);
    }

    /**
     * emits a click on a link
     * @param event
     * @param link
     */
    public clickLink(event: MouseEvent, link: SystemGanttLinkI): void {
        event.stopPropagation();
        this.linkClick$.emit(link);
    }

    /**
     * the first and the one after the last day number of the timeline: every bar with some room around it and today,
     * aligned to the units of the lower header line
     */
    private buildRange(): {start: number, end: number} {

        const settings = this.scaleSettings();
        let first = this.today;
        let last = this.today;

        for (const row of this.rows()) {
            if (!row.start || row.type == 'none') continue;
            first = Math.min(first, toDay(row.start));
            last = Math.max(last, toDay(row.type == 'milestone' || !row.end ? row.start : row.end));
        }

        if (this.boundaryStart()) first = Math.min(first, toDay(this.boundaryStart()));
        if (this.boundaryEnd()) last = Math.max(last, toDay(this.boundaryEnd()));

        const start = unitStart(unitStart(first - settings.padding, settings.lower), settings.lower == 'day' ? 'week' : settings.lower);

        return {start, end: nextUnit(unitStart(last + settings.padding, settings.lower), settings.lower)};
    }

    /**
     * the cells of a header line, cut to the timeline at its two ends
     * @param unit
     * @param format
     */
    private buildCells(unit: TimeUnitT, format: string): SystemGanttScaleCellI[] {

        const {start, end} = this.range();
        const cells: SystemGanttScaleCellI[] = [];

        for (let day = unitStart(start, unit); day < end; day = nextUnit(day, unit)) {
            const left = Math.max(day, start);
            const right = Math.min(nextUnit(day, unit), end);
            cells.push({key: `${unit}${day}`, label: moment.utc(day * DAY_MS).format(format), left: this.toX(left), width: (right - left) * this.scaleSettings().dayWidth});
        }

        return cells;
    }

    /**
     * the background of the timeline: a line below every row and, on the day and week scales, the weekends shaded.
     * The timeline starts on a monday there, so saturday and sunday are the last two days of every repeated week.
     */
    private buildBackground(): string {

        const rowLine = `linear-gradient(to bottom, transparent ${this.rowHeight() - 1}px, var(--slds-g-color-border-base-1, #e5e5e5) ${this.rowHeight() - 1}px)`;

        if (this.scaleSettings().dayWidth < SCALES.week.dayWidth) return rowLine;

        const dayWidth = this.scaleSettings().dayWidth;
        const weekend = `repeating-linear-gradient(to right, transparent 0, transparent ${5 * dayWidth}px, var(--slds-g-color-neutral-base-95, #f3f3f3) ${5 * dayWidth}px, var(--slds-g-color-neutral-base-95, #f3f3f3) ${7 * dayWidth}px)`;

        return `${rowLine}, ${weekend}`;
    }

    /**
     * the bars of the rows that carry dates
     */
    private buildBars(): SystemGanttBarI[] {

        const drag = this.drag();
        const dayWidth = this.scaleSettings().dayWidth;
        const bars: SystemGanttBarI[] = [];

        this.rows().forEach((row, index) => {

            if (row.type == 'none' || !row.start) return;

            const [start, end] = drag?.rowId == row.id ? this.applyDrag(row, drag) : this.rowDays(row);
            const top = index * this.rowHeight();

            if (row.type == 'milestone') {
                bars.push({row, top, barTop: top + (this.rowHeight() - MILESTONE_SIZE) / 2, height: MILESTONE_SIZE, left: this.toX(start) + dayWidth / 2 - MILESTONE_SIZE / 2, width: MILESTONE_SIZE, progressWidth: 0});
                return;
            }

            const width = Math.max((end - start + 1) * dayWidth, 2);
            const height = this.rowHeight() * BAR_HEIGHT_SHARE[row.type];

            bars.push({row, top, barTop: top + (this.rowHeight() - height) / 2, height, left: this.toX(start), width, progressWidth: width * Math.min(Math.max(row.progress ?? 0, 0), 100) / 100, marker: this.buildMarker(row)});
        });

        return bars;
    }

    /**
     * the position of the period a row marks on its bar, undefined when it marks none
     * @param row
     */
    private buildMarker(row: SystemGanttRowI): {left: number, width: number} | undefined {

        if (!row.markerStart) return undefined;

        const start = toDay(row.markerStart);
        const end = Math.max(toDay(row.markerEnd || row.markerStart), start);

        return {left: this.toX(start), width: Math.max((end - start + 1) * this.scaleSettings().dayWidth, 2)};
    }

    /**
     * the svg paths of the links whose two rows have a bar
     */
    private buildLinkPaths(): SystemGanttLinkPathI[] {

        const barsById = new Map(this.bars().map(bar => [bar.row.id, bar]));

        return this.links()
            .filter(link => barsById.has(link.sourceId) && barsById.has(link.targetId))
            .map(link => ({link, path: this.buildLinkPath(barsById.get(link.sourceId), barsById.get(link.targetId), link.type)}));
    }

    /**
     * the svg path of a link: straight out of the end of the source it leaves from, over to the row of the target and
     * into the end of the target it points to, going around the bars where the two ends face the wrong way
     * @param source
     * @param target
     * @param type
     */
    private buildLinkPath(source: SystemGanttBarI, target: SystemGanttBarI, type: SystemGanttLinkTypeT): string {

        const isFromEnd = type[0] == 'F';
        const isToStart = type[1] == 'S';
        const half = this.rowHeight() / 2;

        const sourceX = isFromEnd ? source.left + source.width : source.left;
        const sourceY = source.top + half;
        const targetX = isToStart ? target.left : target.left + target.width;
        const targetY = target.top + half;

        const sourceStub = sourceX + (isFromEnd ? LINK_STUB : -LINK_STUB);
        const targetStub = targetX + (isToStart ? -LINK_STUB : LINK_STUB);

        // the link can turn down once when the stub of the source already lies on the side the target is entered from
        if (isToStart ? sourceStub <= targetStub : sourceStub >= targetStub) {
            return `M ${sourceX} ${sourceY} H ${sourceStub} V ${targetY} H ${targetX}`;
        }

        const betweenY = sourceY + (targetY >= sourceY ? half : -half);

        return `M ${sourceX} ${sourceY} H ${sourceStub} V ${betweenY} H ${targetStub} V ${targetY} H ${targetX}`;
    }

    /**
     * the svg path of the link being drawn
     */
    private buildDraftLinkPath(): string | undefined {

        const drag = this.drag();

        if (drag?.mode != 'link' || !drag.pointer) return undefined;

        const bar = this.bars().find(candidate => candidate.row.id == drag.rowId);

        if (!bar) return undefined;

        const x = drag.isFromStart ? bar.left : bar.left + bar.width;

        return `M ${x} ${bar.top + this.rowHeight() / 2} L ${drag.pointer.x} ${drag.pointer.y}`;
    }

    /**
     * emits the link drawn to the bar the pointer was released over, pointing to the end of that bar nearer to the pointer
     * @param drag
     * @param point
     */
    private emitDrawnLink(drag: SystemGanttDragI, point: {x: number, y: number}): void {

        const row = this.rows()[Math.floor(point.y / this.rowHeight())];
        const bar = this.bars().find(candidate => candidate.row.id == row?.id);

        if (!bar || !row.isLinkable || row.id == drag.rowId) return;

        const isToStart = point.x < bar.left + bar.width / 2;

        this.linkCreate$.emit({sourceId: drag.rowId, targetId: row.id, type: `${drag.isFromStart ? 'S' : 'F'}${isToStart ? 'S' : 'F'}` as SystemGanttLinkTypeT});
    }

    /**
     * the first and the last day number of a row
     * @param row
     */
    private rowDays(row: SystemGanttRowI): [number, number] {
        const start = toDay(row.start);
        return [start, row.type == 'milestone' || !row.end ? start : Math.max(toDay(row.end), start)];
    }

    /**
     * the first and the last day number of a row with a drag applied, an end never passing the other one and the bar
     * kept within the latest start and the earliest end of the row. A bar already past one of them is not pulled back,
     * it only cannot go further.
     * @param row
     * @param drag
     */
    private applyDrag(row: SystemGanttRowI, drag: SystemGanttDragI): [number, number] {

        const [start, end] = this.rowDays(row);
        const latestStart = row.latestStart ? Math.max(toDay(row.latestStart), start) : Infinity;
        const earliestEnd = row.earliestEnd ? Math.min(toDay(row.earliestEnd), end) : -Infinity;
        const earliestStart = this.boundaryStart() ? Math.min(toDay(this.boundaryStart()), start) : -Infinity;
        const latestEnd = this.boundaryEnd() ? Math.max(toDay(this.boundaryEnd()), end) : Infinity;

        switch (drag.mode) {
            case 'move': {
                const lowest = Math.max(earliestEnd - end, earliestStart - start);
                const highest = Math.min(latestStart - start, latestEnd - end);
                const deltaDays = Math.min(Math.max(drag.deltaDays, lowest), highest);
                return [start + deltaDays, end + deltaDays];
            }
            case 'start':
                return [Math.max(Math.min(start + drag.deltaDays, end, latestStart), earliestStart), end];
            case 'end':
                return [start, Math.min(Math.max(end + drag.deltaDays, start, earliestEnd), latestEnd)];
            default:
                return [start, end];
        }
    }

    /**
     * pixels from the left of the timeline to the start of a day
     * @param day
     */
    private toX(day: number): number {
        return (day - this.range().start) * this.scaleSettings().dayWidth;
    }

    /**
     * the position of the pointer relative to the timeline
     * @param event
     */
    private toTimelinePoint(event: PointerEvent): {x: number, y: number} {
        const rect = this.timeline().nativeElement.getBoundingClientRect();
        return {x: event.clientX - rect.left, y: event.clientY - rect.top};
    }
}
