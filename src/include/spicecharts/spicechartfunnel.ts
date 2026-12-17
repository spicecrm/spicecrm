/**
 * @module SpiceCharts
 */
import {SpiceChartFunnelInputI, SpiceChartFunnelSegmentI, SpiceChartFunnelStageI} from './interfaces/spicecharts.interfaces';
import {SpiceChartGeometry} from './spicechartgeometry';

/**
 * the measures the spice funnel is drawn with
 */
export const SPICE_CHART_FUNNEL = {
    /**
     * the space around the funnel
     */
    MARGIN: 8,
    /**
     * the font size of the labels
     */
    FONT_SIZE: 11,
    /**
     * the font size of the stage totals
     */
    TOTAL_FONT_SIZE: 14,
    /**
     * the width one character of a label takes, used to reserve space for it
     */
    CHAR_WIDTH: 6,
    /**
     * the space the stage headers take above a horizontal funnel
     */
    HEADER_HEIGHT: 58,
    /**
     * the opacity of the bands that are not hovered
     */
    HOVER_OPACITY: 0.4,
    /**
     * the opacity of the legend entry of a hidden series
     */
    HIDDEN_OPACITY: 0.4,
    /**
     * the height of the tooltip
     */
    TOOLTIP_HEIGHT: 20,
    /**
     * the share of the width a legend rendered on the side takes
     */
    LEGEND_WIDTH: 30
} as const;

/**
 * the geometry of a spice funnel from its stages and series: the bands of the series flowing from stage to stage, the stage headers and the value labels; the frontend component and the server renderer draw from it
 */
export class SpiceChartFunnelLayout {

    /**
     * the scale, line and ring geometry the spice charts share
     */
    private geometry = new SpiceChartGeometry();

    /**
     * the values computed so far, every one is computed once per layout
     */
    private cache = new Map<string, unknown>();

    /**
     * @param input what the chart is laid out from
     */
    constructor(private input: SpiceChartFunnelInputI) {
    }

    /**
     * true when the funnel shows one series, its stages are then colored one by one
     */
    public get isSingleSeries(): boolean {
        return this.memo('isSingleSeries', () => this.input.cols.length == 1);
    }

    /**
     * true when the stages follow each other from left to right
     */
    public get isHorizontal(): boolean {
        return this.memo('isHorizontal', () => this.input.orientation == 'horizontal');
    }

    /**
     * the total of the shown series in every stage
     */
    public get totals(): number[] {
        return this.memo('totals', () => this.input.stageLabels.map((label, stage) =>
        this.input.values.reduce((total, values, series) => total + (this.input.hiddenSeries.includes(series) ? 0 : values[stage]), 0)));
    }

    /**
     * the viewbox of the svg, mapping one unit of the coordinate system to one pixel
     */
    public get viewBox(): string {
        return this.memo('viewBox', () => `0 0 ${this.input.size.width} ${this.input.size.height}`);
    }

    /**
     * the area the funnel flows through, the stage headers are placed above it or on its left
     */
    public get plot(): {left: number, top: number, width: number, height: number} {
        return this.memo('plot', () => {
        const header = this.isHorizontal ? {left: 0, top: SPICE_CHART_FUNNEL.HEADER_HEIGHT} : {left: this.headerWidth, top: 0};

        return {
            left: SPICE_CHART_FUNNEL.MARGIN + header.left,
            top: SPICE_CHART_FUNNEL.MARGIN + header.top,
            width: Math.max(this.input.size.width - 2 * SPICE_CHART_FUNNEL.MARGIN - header.left, 0),
            height: Math.max(this.input.size.height - 2 * SPICE_CHART_FUNNEL.MARGIN - header.top, 0)
        };
    });
    }

    /**
     * the width the stage headers take on the left of a vertical funnel, fitted to the longest label but at most a third of the chart
     */
    public get headerWidth(): number {
        return this.memo('headerWidth', () => {
        const longest = this.input.stageLabels.reduce((length, label) => Math.max(length, label.length), 0);

        return Math.min(Math.max(longest * SPICE_CHART_FUNNEL.CHAR_WIDTH, SPICE_CHART_FUNNEL.TOTAL_FONT_SIZE * 5) + 16, this.input.size.width / 3);
    });
    }

    /**
     * the length every stage takes along the flow of the funnel
     */
    public get stageLength(): number {
        return this.memo('stageLength', () => (this.isHorizontal ? this.plot.width : this.plot.height) / Math.max(this.input.stageLabels.length, 1));
    }

    /**
     * the stages with their total, their share as the funnel is set to show it and their position along the flow
     */
    public get stages(): SpiceChartFunnelStageI[] {
        return this.memo('stages', () => {
        const totals = this.totals;

        return this.input.stageLabels.map((label, stage) => ({
            label,
            total: this.labelValue(totals[stage]),
            share: this.stageShare(stage),
            position: (this.isHorizontal ? this.plot.left : this.plot.top) + stage * this.stageLength
        }));
    });
    }

    /**
     * a value as written into the funnel, shortened to thousands, millions and billions when the funnel is set to
     * @param value
     */
    private labelValue(value: number): string {
        return this.input.shortValues
            ? this.input.formatter.formatShortValue(value, this.input.precision, this.input.currencyId)
            : this.input.formatter.formatValue(value, this.input.precision, this.input.currencyId);
    }

    /**
     * the share of a stage as a percentage of the total of all stages or of the first stage, empty when the funnel shows no share or there is nothing to compare with
     * @param stage
     */
    private stageShare(stage: number): string {
        const totals = this.totals;
        const share = this.input.share ?? 'first';
        if (share == 'none' || share == 'first' && stage == 0) return '';

        const base = share == 'total' ? totals.reduce((sum, total) => sum + total, 0) : totals[0] ?? 0;

        return base > 0 ? `${this.input.formatter.formatValue(totals[stage] / base * 100, 1)}%` : '';
    }

    /**
     * the bands of the series in every stage, stacked across the funnel around its middle and flowing in a smooth curve into their band in the next stage
     */
    public get segments(): SpiceChartFunnelSegmentI[] {
        return this.memo('segments', () => {
        const edges = this.edges;
        const length = this.stageLength;
        const start = this.isHorizontal ? this.plot.left : this.plot.top;
        const count = this.input.stageLabels.length;

        return this.input.cols.flatMap((col, series) => this.input.hiddenSeries.includes(series) ? [] : this.input.stageLabels.map((label, stage) => {
            const from = edges[series][stage];
            const to = edges[series][Math.min(stage + 1, count - 1)];
            const flowStart = start + stage * length;
            const flowEnd = flowStart + length;
            const flowMiddle = flowStart + length / 2;

            return {
                path: this.bandPath([flowStart, flowMiddle, flowEnd], from, to),
                series,
                stage,
                color: this.seriesColor(series, stage),
                center: this.point(flowStart + length / 4, (from.low + from.high) / 2)
            };
        }));
    });
    }

    /**
     * the values written into the bands when showValues is set, left out where the band is too thin for its value
     */
    public get valueLabels(): {x: number, y: number, text: string, color: string}[] {
        return this.memo('valueLabels', () => {
        if (!this.input.showValues || this.input.hidesValues) return [];

        const edges = this.edges;

        return this.segments
            .map(segment => {
                const text = this.labelValue(this.input.values[segment.series][segment.stage]);
                const thickness = edges[segment.series][segment.stage].high - edges[segment.series][segment.stage].low;
                const fits = this.isHorizontal ? thickness >= SPICE_CHART_FUNNEL.FONT_SIZE + 2 : thickness >= text.length * SPICE_CHART_FUNNEL.CHAR_WIDTH + 4;

                return fits ? {...segment.center, text, color: this.geometry.labelColor(segment.color)} : undefined;
            })
            .filter(label => !!label);
    });
    }

    /**
     * the low and high edge of the band of every series in every stage across the funnel, the series stacked around the middle in proportion to the largest stage
     */
    private get edges(): {low: number, high: number}[][] {
        return this.memo('edges', () => {
        const cross = this.isHorizontal ? {start: this.plot.top, size: this.plot.height} : {start: this.plot.left, size: this.plot.width};
        const middle = cross.start + cross.size / 2;
        const largest = Math.max(...this.totals, 0);
        const progress = this.input.progress;
        const scale = (value: number) => largest > 0 ? value / largest * cross.size * progress : 0;
        const offsets = this.totals.map(total => middle - scale(total) / 2);

        return this.input.values.map((values, series) => values.map((value, stage) => {
            const thickness = this.input.hiddenSeries.includes(series) ? 0 : scale(value);
            const low = offsets[stage];
            offsets[stage] += thickness;

            return {low, high: low + thickness};
        }));
    });
    }

    /**
     * the color of a series, of the stage when the funnel shows a single series
     * @param series
     * @param stage
     */
    public seriesColor(series: number, stage: number): string {
        const palette = this.input.palette;

        return palette[(this.isSingleSeries ? stage : series) % palette.length];
    }

    /**
     * a point of the funnel from its position along the flow and across it
     * @param flow
     * @param cross
     */
    private point(flow: number, cross: number): {x: number, y: number} {
        return this.isHorizontal ? {x: flow, y: cross} : {x: cross, y: flow};
    }

    /**
     * the path of a band from its edges at the start of a stage to its edges at the start of the next one, the edges flowing in a curve that leaves and arrives flat
     * @param flow the start, the middle and the end of the stage along the flow
     * @param from the edges at the start of the stage
     * @param to the edges at the start of the next stage
     */
    private bandPath(flow: number[], from: {low: number, high: number}, to: {low: number, high: number}): string {
        const [start, middle, end] = flow;
        const at = (flowPosition: number, cross: number) => {
            const point = this.point(flowPosition, cross);
            return `${point.x.toFixed(2)} ${point.y.toFixed(2)}`;
        };

        return `M ${at(start, from.low)} C ${at(middle, from.low)} ${at(middle, to.low)} ${at(end, to.low)} `
            + `L ${at(end, to.high)} C ${at(middle, to.high)} ${at(middle, from.high)} ${at(start, from.high)} Z`;
    }

    /**
     * returns the value computed for the given key, computing it on first use
     * @param key
     * @param compute
     */
    private memo<T>(key: string, compute: () => T): T {
        if (!this.cache.has(key)) this.cache.set(key, compute());

        return this.cache.get(key) as T;
    }
}
