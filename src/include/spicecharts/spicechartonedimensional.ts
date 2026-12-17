/**
 * @module SpiceCharts
 */
import {SpiceChartCategoryLabelI, SpiceChartOneDimensionalInputI, SpiceChartSliceLabelI, SpiceChartTypeOneDimensional, SpiceChartScaleI, SpiceChartValueLabelI} from './interfaces/spicecharts.interfaces';
import {SpiceChartGeometry} from './spicechartgeometry';

/**
 * the measures the one dimensional spice chart is drawn with
 */
export const SPICE_CHART_ONE_DIMENSIONAL = {
    /**
     * the space above the plot area
     */
    MARGIN_TOP: 12,
    /**
     * the space right of the plot area
     */
    MARGIN_RIGHT: 12,
    /**
     * the space below the plot area holding the labels of the horizontal axis
     */
    MARGIN_BOTTOM: 26,
    /**
     * the space left of the plot area holding the labels of the vertical axis
     */
    MARGIN_LEFT: 48,
    /**
     * the number of ticks on the value axis
     */
    TICK_COUNT: 4,
    /**
     * the font size of all labels
     */
    FONT_SIZE: 11,
    /**
     * the width one character of a label takes, used to reserve space for it
     */
    CHAR_WIDTH: 6,
    /**
     * the share of a band that stays empty between two bars
     */
    BAND_PADDING: 0.35,
    /**
     * the thickness of the line
     */
    LINE_WIDTH: 2,
    /**
     * the radius of the point rendered on the line for every value
     */
    POINT_RADIUS: 3,
    /**
     * the radius of the hole of a doughnut chart, as a share of the radius of the chart
     */
    DOUGHNUT_HOLE: 0.62,
    /**
     * the height of the tooltip
     */
    TOOLTIP_HEIGHT: 20,
    /**
     * how far the control points of a spline reach out towards the neighbors of a point
     */
    SPLINE_TENSION: 1,
    /**
     * the height the plot area keeps in a container that does not give it one
     */
    MIN_PLOT_HEIGHT: 120,
    /**
     * the share of the width a legend rendered on the right takes, fixed so that the chart next to it keeps its size no matter how long the labels are
     */
    LEGEND_WIDTH: 45,
    /**
     * the opacity the values that are not hovered are rendered with
     */
    HOVER_OPACITY: 0.65,
    /**
     * the smallest share of the whole a slice needs to have its value written into it
     */
    MIN_LABEL_SHARE: 0.04,
    /**
     * the gap between a bar or point and the value written next to it
     */
    LABEL_GAP: 4,
    /**
     * the length of the line leading from a slice out to its label before it bends towards the label
     */
    CONNECTOR_LENGTH: 12,
    /**
     * the space between the bend of a connector and its label
     */
    CONNECTOR_GAP: 14,
    /**
     * the share of the width the labels beside a circle may take at most on either side
     */
    MAX_SIDE_LABEL_SHARE: 0.3,
    /**
     * the opacity of the legend entry of a hidden value
     */
    HIDDEN_OPACITY: 0.4,
    /**
     * the opacity the values outside the selection are rendered with
     */
    UNSELECTED_OPACITY: 0.3,
    /**
     * the width of the outline a selected value is rendered with
     */
    SELECTED_STROKE_WIDTH: 3
} as const;

/**
 * true for the chart types drawn as pie or doughnut, full or half
 * @param chartType
 */
export function isCircularSpiceChart(chartType: SpiceChartTypeOneDimensional): boolean {
    return ['Pie', 'Doughnut', 'Pie180', 'Doughnut180'].includes(chartType);
}

/**
 * the geometry of a one dimensional spice chart from its values and size: columns, bars, a line, pie and doughnut slices, axes and value labels; the frontend component and the server renderer draw from it
 */
export class SpiceChartOneDimensionalLayout {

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
    constructor(private input: SpiceChartOneDimensionalInputI) {
    }

    /**
     * true for the chart types drawn on a value and a category axis
     */
    public get isCartesian(): boolean {
        return this.memo('isCartesian', () => ['Line', 'Column', 'Bar'].includes(this.input.chartType));
    }

    /**
     * true for the chart types drawn as a ring of slices
     */
    public get isCircular(): boolean {
        return isCircularSpiceChart(this.input.chartType);
    }

    /**
     * true for the pie and doughnut drawn over a half circle open at the bottom
     */
    public get isHalfCircle(): boolean {
        return this.memo('isHalfCircle', () => ['Pie180', 'Doughnut180'].includes(this.input.chartType));
    }

    /**
     * true for the doughnuts, the pies with a hole
     */
    public get hasHole(): boolean {
        return this.memo('hasHole', () => ['Doughnut', 'Doughnut180'].includes(this.input.chartType));
    }

    /**
     * true while the whole chart grows out of the zero line, as it does when it is drawn for the first time or as another type
     */
    public get growsFromZero(): boolean {
        return this.memo('growsFromZero', () => Object.keys(this.input.previousValues).length == 0);
    }

    /**
     * the viewbox of the svg, mapping one unit of the coordinate system to one pixel
     */
    public get viewBox(): string {
        return this.memo('viewBox', () => `0 0 ${this.input.size.width} ${this.input.size.height}`);
    }

    /**
     * the area the values are drawn in, the labels of both axes are placed around it
     */
    public get plot(): {left: number, top: number, width: number, height: number} {
        return this.memo('plot', () => {
        const left = this.input.chartType == 'Bar' ? this.categoryAxisWidth : SPICE_CHART_ONE_DIMENSIONAL.MARGIN_LEFT;
        const top = SPICE_CHART_ONE_DIMENSIONAL.MARGIN_TOP + this.valueSpace.top;
        const right = SPICE_CHART_ONE_DIMENSIONAL.MARGIN_RIGHT + this.valueSpace.right;

        return {
            left,
            top,
            width: Math.max(this.input.size.width - left - right, 0),
            height: Math.max(this.input.size.height - top - SPICE_CHART_ONE_DIMENSIONAL.MARGIN_BOTTOM, 0)
        };
    });
    }

    /**
     * the space the values written next to the bars or above the columns and points need around the plot area
     */
    public get valueSpace(): {top: number, right: number} {
        return this.memo('valueSpace', () => {
        if (!this.input.showValues || this.isCircular) return {top: 0, right: 0};
        if (this.input.chartType != 'Bar') return {top: SPICE_CHART_ONE_DIMENSIONAL.FONT_SIZE + SPICE_CHART_ONE_DIMENSIONAL.LABEL_GAP, right: 0};

        const longest = this.input.items.reduce((length, item) => Math.max(length, this.labelValue(item.value).length), 0);

        return {top: 0, right: longest * SPICE_CHART_ONE_DIMENSIONAL.CHAR_WIDTH + SPICE_CHART_ONE_DIMENSIONAL.LABEL_GAP};
    });
    }

    /**
     * the space the category labels of a bar chart need on the left of the plot area
     */
    public get categoryAxisWidth(): number {
        return this.memo('categoryAxisWidth', () => {
        const longestLabel = this.input.items.reduce((longest, item) => Math.max(longest, item.label?.length ?? 0), 0);

        return Math.min(Math.max(longestLabel * SPICE_CHART_ONE_DIMENSIONAL.CHAR_WIDTH + 12, SPICE_CHART_ONE_DIMENSIONAL.MARGIN_LEFT), this.input.size.width / 2);
    });
    }

    /**
     * true when every value is drawn from the end of the one before, only columns, bars and lines can be drawn as a waterfall
     */
    public get isWaterfall(): boolean {
        return this.memo('isWaterfall', () => ['growing', 'falling'].includes(this.input.waterfall) && ['Column', 'Bar', 'Line'].includes(this.input.chartType));
    }

    /**
     * the steps of a waterfall, every shown value running from the end of the one before, a hidden value adds nothing
     */
    public get waterfallSteps(): {from: number, to: number}[] {
        return this.memo('waterfallSteps', () => this.geometry.waterfallSteps(
            this.input.items.map((item, index) => this.input.hiddenIndexes.includes(index) || !isFinite(item.value) ? 0 : item.value),
            this.input.waterfall == 'falling'
        ));
    }

    /**
     * the scale of the value axis, rounded to steps that read well, bars are always scaled from zero on
     */
    public get scale(): SpiceChartScaleI {
        return this.memo('scale', () => {
        const values = this.isWaterfall
            ? this.waterfallSteps.flatMap(step => this.input.chartType == 'Line' ? [step.to] : [step.from, step.to])
            : this.input.items.filter((item, index) => !this.input.hiddenIndexes.includes(index)).map(item => item.value).filter(value => isFinite(value));

        if (values.length == 0) return {min: 0, max: 1, step: 1};

        const lowest = this.input.chartType == 'Line' ? Math.min(...values) : Math.min(0, ...values);
        const highest = this.input.chartType == 'Line' ? Math.max(...values) : Math.max(0, ...values);

        return this.geometry.niceScale(lowest, highest, SPICE_CHART_ONE_DIMENSIONAL.TICK_COUNT);
    });
    }

    /**
     * the ticks of the value axis with the position and the label they are rendered at
     */
    public get valueTicks(): {position: number, label: string}[] {
        return this.memo('valueTicks', () => {
        const scale = this.scale;
        const ticks: {position: number, label: string}[] = [];

        for (let value = scale.min; value <= scale.max + scale.step / 2; value += scale.step) {
            ticks.push({position: this.valueToPosition(value), label: this.input.formatter.tickLabel(value, scale.step)});
        }

        return ticks;
    });
    }

    /**
     * the labels of every category, shortened to the space of their category or, on bars, of the axis on the left
     */
    public get categoryLabels(): SpiceChartCategoryLabelI[] {
        return this.memo('categoryLabels', () => {
        const c = SPICE_CHART_ONE_DIMENSIONAL;
        const bands = this.bands;
        const width = this.input.chartType == 'Bar' ? this.plot.left - 12 : this.plot.width / Math.max(bands.length, 1) - c.LABEL_GAP;

        return bands.map(band => {
            const label = this.input.items[band.index].label ?? '';
            return {position: this.categoryPosition(band.index), label, text: this.geometry.fitLabel(label, width, c.CHAR_WIDTH)};
        });
    });
    }

    /**
     * the position and the size of the band every value is drawn in on the category axis
     */
    public get bands(): {index: number, start: number, center: number, size: number}[] {
        return this.memo('bands', () => {
        const available = this.input.chartType == 'Bar' ? this.plot.height : this.plot.width;
        const size = available / Math.max(this.input.items.length, 1);

        return this.input.items.map((item, index) => ({index, start: index * size, center: index * size + size / 2, size}));
    });
    }

    /**
     * the points of the line chart in the coordinate system of the svg
     */
    public get points(): {x: number, y: number, index: number}[] {
        return this.memo('points', () => {
        const plot = this.plot;

        return this.input.items.map((item, index) => ({
            index,
            x: plot.left + this.categoryPosition(index),
            y: plot.top + plot.height - this.valueToPosition(this.drawnValues[index])
        }));
    });
    }

    /**
     * the path of the line connecting all points, a spline through them when smooth is set
     */
    public get linePath(): string {
        return this.memo('linePath', () => {
        return this.geometry.linePath(this.points, this.input.smooth, SPICE_CHART_ONE_DIMENSIONAL.SPLINE_TENSION);
    });
    }

    /**
     * the path of the area between the line and the baseline of the plot area
     */
    public get areaPath(): string {
        return this.memo('areaPath', () => {
        const points = this.points;

        if (points.length < 2) return '';

        const baseline = (this.plot.top + this.plot.height).toFixed(2);

        return `${this.linePath} L ${points[points.length - 1].x.toFixed(2)} ${baseline} L ${points[0].x.toFixed(2)} ${baseline} Z`;
    });
    }

    /**
     * the values as they are currently drawn, growing from the zero line to their value while the chart animates in
     */
    public get drawnValues(): number[] {
        return this.memo('drawnValues', () => {
        const zero = Math.min(Math.max(0, this.scale.min), this.scale.max);
        const progress = this.input.progress;

        const previous = this.input.previousValues;
        if (this.isWaterfall) return this.waterfallSteps.map(step => step.to * progress);

        return this.input.items.map((item, index) => {
            const from = isFinite(previous[item.label]) ? previous[item.label] : zero;

            return from + (this.input.shownValues[index] - from) * progress;
        });
    });
    }

    /**
     * the distance of the zero line from the start of the value axis, pinned to the scale for a series that does not cross it
     */
    public get zeroPosition(): number {
        return this.memo('zeroPosition', () => this.valueToPosition(Math.min(Math.max(0, this.scale.min), this.scale.max)));
    }

    /**
     * the rectangles of a column or bar chart in the coordinate system of the svg
     */
    public get rectangles(): {x: number, y: number, width: number, height: number, index: number, color: string}[] {
        return this.memo('rectangles', () => {
        const plot = this.plot;
        const zero = this.zeroPosition;

        return this.bands.map(band => {
            const thickness = band.size * (1 - SPICE_CHART_ONE_DIMENSIONAL.BAND_PADDING);
            // a waterfall step floats from the total before it, any other value stands on the zero line
            const start = this.isWaterfall ? this.valueToPosition(this.waterfallSteps[band.index].from * this.input.progress) : zero;
            const length = Math.abs(this.valueToPosition(this.drawnValues[band.index]) - start);
            const offset = Math.min(this.valueToPosition(this.drawnValues[band.index]), start);

            return this.input.chartType == 'Bar'
                ? {x: plot.left + offset, y: plot.top + band.start + band.size * SPICE_CHART_ONE_DIMENSIONAL.BAND_PADDING / 2, width: length, height: thickness, index: band.index, color: this.input.items[band.index].color}
                : {x: plot.left + band.start + band.size * SPICE_CHART_ONE_DIMENSIONAL.BAND_PADDING / 2, y: plot.top + plot.height - offset - length, width: thickness, height: length, index: band.index, color: this.input.items[band.index].color};
        });
    });
    }

    /**
     * the slices of a pie or doughnut chart, values of zero or less are left out
     */
    public get slices(): {path: string, index: number, color: string, share: string, ratio: number, middle: number}[] {
        return this.memo('slices', () => {
        const drawn = this.drawnValues.map(value => Math.max(value, 0));
        const drawnTotal = drawn.reduce((sum, value) => sum + value, 0);

        // a chart drawn from scratch sweeps its ring open, on changed values the ring stays closed and the slices grow and shrink into each other, a value that was not there before starting out at nothing
        const startSweep = this.input.startSweep ?? 1;
        const sweep = this.growsFromZero ? this.input.progress : startSweep + (1 - startSweep) * this.input.progress;
        // a half circle spans 180 degrees from nine to three o'clock
        const arc = this.isHalfCircle ? 180 : 360;
        const offset = this.isHalfCircle ? -90 : 0;
        let angle = 0;

        return this.input.items
            .map((item, index) => {
                const share = drawnTotal > 0 ? drawn[index] / drawnTotal : 0;
                const slice = {path: this.slicePath(offset + angle * sweep, offset + (angle + share * arc) * sweep), index, color: item.color, share: `${Math.round(share * 100)}%`, ratio: share, middle: offset + (angle + share * arc / 2) * sweep};
                angle += share * arc;

                return slice;
            })
            .filter(slice => !!slice.path);
    });
    }

    /**
     * the values written into the chart when showValues is set: inside the slices, above the columns and points, beside the bars; hidden values, values of zero on bars and slices too small for their value are left out
     */
    public get valueLabels(): SpiceChartValueLabelI[] {
        return this.memo('valueLabels', () => {
        if (!this.input.showValues || this.input.hidesValues) return [];

        const shown = (index: number) => !this.input.hiddenIndexes.includes(index);
        const text = (index: number) => this.labelValue(this.input.items[index].value);

        if (this.isCircular) {
            const circle = this.circle;
            const radius = this.hasHole ? circle.radius * (1 + SPICE_CHART_ONE_DIMENSIONAL.DOUGHNUT_HOLE) / 2 : circle.radius * 0.62;

            return this.slices
                .filter(slice => shown(slice.index) && slice.ratio >= SPICE_CHART_ONE_DIMENSIONAL.MIN_LABEL_SHARE)
                .map((slice): SpiceChartValueLabelI => ({...this.geometry.pointAt(circle, radius, slice.middle), text: text(slice.index), anchor: 'middle', color: this.geometry.labelColor(slice.color)}));
        }

        if (this.input.chartType == 'Line') {
            return this.points
                .filter(point => shown(point.index))
                .map((point): SpiceChartValueLabelI => ({x: point.x, y: point.y - SPICE_CHART_ONE_DIMENSIONAL.LABEL_GAP - SPICE_CHART_ONE_DIMENSIONAL.FONT_SIZE / 2, text: this.isWaterfall ? this.labelValue(this.waterfallSteps[point.index].to) : text(point.index), anchor: 'middle', color: this.geometry.labelColor()}));
        }

        return this.rectangles
            .filter(rectangle => shown(rectangle.index) && this.input.items[rectangle.index].value != 0)
            .map((rectangle): SpiceChartValueLabelI => {
                const isNegative = this.input.items[rectangle.index].value < 0;

                return this.input.chartType == 'Bar'
                    ? {x: isNegative ? rectangle.x - SPICE_CHART_ONE_DIMENSIONAL.LABEL_GAP : rectangle.x + rectangle.width + SPICE_CHART_ONE_DIMENSIONAL.LABEL_GAP, y: rectangle.y + rectangle.height / 2, text: text(rectangle.index), anchor: isNegative ? 'end' : 'start', color: this.geometry.labelColor()}
                    : {x: rectangle.x + rectangle.width / 2, y: isNegative ? rectangle.y + rectangle.height + SPICE_CHART_ONE_DIMENSIONAL.LABEL_GAP + SPICE_CHART_ONE_DIMENSIONAL.FONT_SIZE / 2 : rectangle.y - SPICE_CHART_ONE_DIMENSIONAL.LABEL_GAP - SPICE_CHART_ONE_DIMENSIONAL.FONT_SIZE / 2, text: text(rectangle.index), anchor: 'middle', color: this.geometry.labelColor()};
            });
    });
    }

    /**
     * true when the slices of a pie or doughnut carry their name and share outside the circle
     */
    public get hasOutsideLabels(): boolean {
        return this.memo('hasOutsideLabels', () => !!this.input.outsideLabels && this.isCircular);
    }

    /**
     * the width of the column of labels beside the circle, as wide as the longest label but at most a share of the chart
     */
    public get sideLabelWidth(): number {
        return this.memo('sideLabelWidth', () => {
        const longest = this.input.items.reduce((length, item, index) => Math.max(length, this.sliceLabelText(index).length), 0);

        return Math.min(longest * SPICE_CHART_ONE_DIMENSIONAL.CHAR_WIDTH, this.input.size.width * SPICE_CHART_ONE_DIMENSIONAL.MAX_SIDE_LABEL_SHARE);
    });
    }

    /**
     * the name and share of every shown slice written beside the circle once it is drawn, connected to its slice, the labels of a side moved apart so they do not overlap
     */
    public get sliceLabels(): SpiceChartSliceLabelI[] {
        return this.memo('sliceLabels', () => {
        if (!this.hasOutsideLabels || this.input.progress < 1) return [];

        const c = SPICE_CHART_ONE_DIMENSIONAL;
        const circle = this.circle;
        const entries = this.slices
            .filter(slice => !this.input.hiddenIndexes.includes(slice.index) && slice.ratio > 0)
            .map(slice => {
                const edge = this.geometry.pointAt(circle, circle.radius, slice.middle);
                const bend = this.geometry.pointAt(circle, circle.radius + c.CONNECTOR_LENGTH, slice.middle);

                return {slice, edge, bend, y: bend.y, isRight: bend.x >= circle.x};
            });

        return [true, false].flatMap(isRight => this.spreadLabels(entries.filter(entry => entry.isRight == isRight)).map(entry => {
            const x = isRight ? circle.x + circle.radius + c.CONNECTOR_LENGTH + c.CONNECTOR_GAP : circle.x - circle.radius - c.CONNECTOR_LENGTH - c.CONNECTOR_GAP;
            const end = isRight ? x - c.LABEL_GAP : x + c.LABEL_GAP;
            const label = this.sliceLabelText(entry.slice.index);

            return {
                index: entry.slice.index,
                x,
                y: entry.y,
                label,
                text: this.geometry.fitLabel(label, this.sideLabelWidth, c.CHAR_WIDTH),
                anchor: isRight ? 'start' : 'end',
                connector: `M ${entry.edge.x.toFixed(2)} ${entry.edge.y.toFixed(2)} L ${entry.bend.x.toFixed(2)} ${entry.bend.y.toFixed(2)} L ${end.toFixed(2)} ${entry.y.toFixed(2)}`,
                color: entry.slice.color
            } as SpiceChartSliceLabelI;
        }));
    });
    }

    /**
     * the name of a slice with its share of the shown total, written beside the circle
     * @param index
     */
    private sliceLabelText(index: number): string {
        const shown = this.input.items.map((item, itemIndex) => this.input.hiddenIndexes.includes(itemIndex) ? 0 : Math.max(item.value, 0));
        const total = shown.reduce((sum, value) => sum + value, 0);
        const share = total > 0 ? shown[index] / total * 100 : 0;

        return `${this.input.items[index].label ?? ''} ${this.input.formatter.formatValue(share, 1)} %`;
    }

    /**
     * moves the labels of one side of the circle apart from top to bottom so they keep a line between each other and inside the chart
     * @param entries the labels of the side with the height they would be written at
     */
    private spreadLabels<T extends {y: number}>(entries: T[]): T[] {
        const lineHeight = SPICE_CHART_ONE_DIMENSIONAL.FONT_SIZE + 3;
        const top = lineHeight / 2;
        const bottom = this.input.size.height - lineHeight / 2;
        const sorted = [...entries].sort((one, other) => one.y - other.y);

        sorted.forEach((entry, index) => entry.y = Math.max(entry.y, top, index > 0 ? sorted[index - 1].y + lineHeight : top));
        for (let index = sorted.length - 1; index >= 0; index--) {
            sorted[index].y = Math.min(sorted[index].y, index < sorted.length - 1 ? sorted[index + 1].y - lineHeight : bottom);
        }

        return sorted;
    }

    /**
     * the center and the radius of a pie or doughnut chart
     */
    public get circle(): {x: number, y: number, radius: number} {
        return this.memo('circle', () => {
        const c = SPICE_CHART_ONE_DIMENSIONAL;
        if (!this.hasOutsideLabels) return this.geometry.circleFrame(this.input.size, c.MARGIN_TOP, this.isHalfCircle);

        // the circle leaves room for a column of labels on either side and for the connectors above and below
        const side = this.sideLabelWidth + c.CONNECTOR_LENGTH + c.CONNECTOR_GAP;
        const frame = this.geometry.circleFrame({width: Math.max(this.input.size.width - 2 * side, 0), height: this.input.size.height}, c.MARGIN_TOP + c.CONNECTOR_LENGTH, this.isHalfCircle);

        return {...frame, x: frame.x + side};
    });
    }

    /**
     * the value as spice displays numbers, with its currency and unit, as rendered in tooltips, legends and value labels
     * @param value
     */
    public formatValue(value: number): string {
        return this.input.formatter.formatValue(value, this.input.precision, this.input.currencyId, this.input.unit);
    }

    /**
     * the value as written into the chart, shortened to thousands, millions and billions when the chart is set to
     * @param value
     */
    public labelValue(value: number): string {
        return this.input.shortValues
            ? this.input.formatter.formatShortValue(value, this.input.precision, this.input.currencyId, this.input.unit)
            : this.formatValue(value);
    }

    /**
     * the position of the value with the given index on the category axis, measured from the start of the plot area
     * @param index
     */
    private categoryPosition(index: number): number {
        if (this.input.chartType != 'Line') return this.bands[index].center;

        return this.input.items.length > 1 ? index * this.plot.width / (this.input.items.length - 1) : this.plot.width / 2;
    }

    /**
     * the distance of the given value from the zero line of the value axis, in pixels
     * @param value
     */
    private valueToPosition(value: number): number {
        const scale = this.scale;
        const available = this.input.chartType == 'Bar' ? this.plot.width : this.plot.height;
        const span = scale.max - scale.min;

        return span > 0 ? (value - scale.min) / span * available : 0;
    }

    /**
     * the path of the slice of a pie or doughnut chart between the two given angles, empty for a slice without an angle
     * @param fromAngle
     * @param toAngle
     */
    private slicePath(fromAngle: number, toAngle: number): string {
        const circle = this.circle;
        const hole = this.hasHole ? circle.radius * SPICE_CHART_ONE_DIMENSIONAL.DOUGHNUT_HOLE : 0;

        return this.geometry.sectorPath(circle, {outer: circle.radius, inner: hole}, fromAngle, toAngle);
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
