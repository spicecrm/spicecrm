/**
 * @module SpiceCharts
 */
import {SpiceChartAxis, SpiceChartCategoryLabelI, SpiceChartLayerI, SpiceChartLineI, SpiceChartMultiDimensionalInputI, SpiceChartRectangleI, SpiceChartScaleI, SpiceChartSeriesPlotType, SpiceChartValueLabelI, SpiceChartWedgeI} from './interfaces/spicecharts.interfaces';
import {SpiceChartGeometry} from './spicechartgeometry';

/**
 * the measures the multi dimensional spice chart is drawn with
 */
export const SPICE_CHART_MULTI_DIMENSIONAL = {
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
     * the share of a category band that stays empty between two categories
     */
    BAND_PADDING: 0.25,
    /**
     * the thickness of the lines
     */
    LINE_WIDTH: 2,
    /**
     * the radius of the point rendered on a line for every value
     */
    POINT_RADIUS: 3,
    /**
     * the opacity of the area below a line
     */
    AREA_OPACITY: 0.25,
    /**
     * the share of the radius the innermost ring of a doughnut leaves empty
     */
    DOUGHNUT_HOLE: 0.35,
    /**
     * the gap between two rings of a doughnut
     */
    RING_GAP: 3,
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
     * the share of the width a legend rendered on the right takes
     */
    LEGEND_WIDTH: 30,
    /**
     * the opacity the series that are not hovered are rendered with
     */
    HOVER_OPACITY: 0.4,
    /**
     * the smallest share of its ring a doughnut slice needs to have its value written into it
     */
    MIN_LABEL_SHARE: 0.04,
    /**
     * the gap between a bar or point and the value written next to it
     */
    LABEL_GAP: 4,
    /**
     * the opacity of the legend entry of a hidden series
     */
    HIDDEN_OPACITY: 0.4
} as const;

/**
 * the geometry of a multi dimensional spice chart from its series and size: bars, lines, areas, polar wedges, doughnut rings, axes and value labels; the frontend component and the server renderer draw from it
 */
export class SpiceChartMultiDimensionalLayout {

    /**
     * the scale, line and ring geometry the spice charts share
     */
    private geometry = new SpiceChartGeometry();

    /**
     * the values computed so far, every one is computed once per layout
     */
    private cache = new Map<string, unknown>();

    /**
     * @param input the series, settings, size and animation progress the chart is laid out for
     */
    constructor(private input: SpiceChartMultiDimensionalInputI) {
    }

    /**
     * true when there is at least one category and one series to render
     */
    public get hasData(): boolean {
        return this.memo('hasData', () => this.input.categories.length > 0 && this.input.series.length > 0);
    }

    /**
     * true when the categories run down the vertical axis
     */
    public get isHorizontal(): boolean {
        return this.memo('isHorizontal', () => this.input.chartType == 'Bar');
    }

    /**
     * how every series is drawn: its plot type, the chart type unless the series brings its own, its axis and the stack it is stacked in; a horizontal bar chart and a doughnut draw all series alike on one axis
     */
    public get seriesPlots(): {plotType: SpiceChartSeriesPlotType, axis: SpiceChartAxis, isBar: boolean, isArea: boolean, isSmooth: boolean, stack: string}[] {
        return this.memo('seriesPlots', () => {
        const chartType = this.input.chartType;
        const isRound = chartType == 'Doughnut' || chartType == 'Doughnut180';
        const chartPlotType: SpiceChartSeriesPlotType = chartType == 'Bar' || isRound ? 'Column' : chartType as SpiceChartSeriesPlotType;
        const canCombine = chartType != 'Bar' && !isRound;

        return this.input.cols.map(col => {
            const plotType = (canCombine && col.plotType) || chartPlotType;
            const axis: SpiceChartAxis = canCombine && col.axis == 'secondary' ? 'secondary' : 'primary';
            const isBar = plotType == 'Column';

            return {plotType, axis, isBar, isArea: ['Area', 'AreaSpline', 'SteppedArea'].includes(plotType), isSmooth: ['Spline', 'AreaSpline'].includes(plotType), stack: `${isBar ? 'bar' : 'line'}|${axis}`};
        });
    });
    }

    /**
     * true when at least one series is drawn as bars, the lines then run through the middle of the category bands
     */
    public get hasBars(): boolean {
        return this.memo('hasBars', () => this.seriesPlots.some(plot => plot.isBar));
    }

    /**
     * true when a shown series is scaled on the secondary axis, which is then drawn on the right
     */
    public get hasSecondaryAxis(): boolean {
        return this.memo('hasSecondaryAxis', () => this.seriesPlots.some((plot, index) => plot.axis == 'secondary' && !this.input.hiddenSeries.includes(index)));
    }

    /**
     * true when the categories are drawn as rings of a doughnut, each split into the values of the series
     */
    public get isDoughnut(): boolean {
        return this.memo('isDoughnut', () => this.input.chartType == 'Doughnut' || this.input.chartType == 'Doughnut180');
    }

    /**
     * true for the doughnut drawn over a half circle open at the bottom
     */
    public get isHalfCircle(): boolean {
        return this.memo('isHalfCircle', () => this.input.chartType == 'Doughnut180');
    }

    /**
     * true when the categories are drawn around a circle and the values as its radius
     */
    public get isPolar(): boolean {
        return this.memo('isPolar', () => this.input.polar && !this.isHorizontal && !this.isDoughnut);
    }

    /**
     * the center and the radius of a polar chart, leaving room for the category labels around it
     */
    public get polarFrame(): {x: number, y: number, radius: number} {
        return this.memo('polarFrame', () => this.geometry.circleFrame(this.input.size, SPICE_CHART_MULTI_DIMENSIONAL.MARGIN_TOP + 2 * SPICE_CHART_MULTI_DIMENSIONAL.FONT_SIZE, false));
    }

    /**
     * the grid of a polar chart: a circle with its label for every tick of the primary axis and a spoke with its label for every category
     */
    public get polarGrid(): {circles: {radius: number, label: string, y: number}[], spokes: {x: number, y: number, labelX: number, labelY: number, anchor: string, label: string}[]} {
        return this.memo('polarGrid', () => {
        if (!this.isPolar) return {circles: [], spokes: []};

        const frame = this.polarFrame;
        const circles = this.tickValues('primary').map(tick => {
            const radius = this.valueRatio(tick.value, 'primary') * frame.radius;
            return {radius, label: tick.label, y: frame.y - radius};
        });
        const spokes = this.input.categories.map((label, category) => {
            const angle = this.categoryAngle(category);
            const end = this.geometry.pointAt(frame, frame.radius, angle);
            const labelPoint = this.geometry.pointAt(frame, frame.radius + SPICE_CHART_MULTI_DIMENSIONAL.FONT_SIZE, angle);
            const side = Math.sin(angle * Math.PI / 180);

            return {...end, labelX: labelPoint.x, labelY: labelPoint.y, anchor: side > 0.1 ? 'start' : side < -0.1 ? 'end' : 'middle', label};
        });

        return {circles, spokes};
    });
    }

    /**
     * true when the values of a category are stacked onto each other, as they are or as their share in percent
     */
    public get isStacked(): boolean {
        return this.memo('isStacked', () => ['stacked', 'percent'].includes(this.input.stacking));
    }

    /**
     * true when every value is drawn from the end of the one before, only side by side columns, bars and lines can be drawn as a waterfall
     */
    public get isWaterfall(): boolean {
        return this.memo('isWaterfall', () => ['growing', 'falling'].includes(this.input.waterfall) && !this.isStacked && !this.isPolar && !this.isDoughnut);
    }

    /**
     * true when the value axis is scaled logarithmically
     */
    public get isLogarithmic(): boolean {
        return this.memo('isLogarithmic', () => this.input.logarithmic && !this.isDoughnut && this.input.stacking != 'percent');
    }

    /**
     * the viewbox of the svg, mapping one unit of the coordinate system to one pixel
     */
    public get viewBox(): string {
        return this.memo('viewBox', () => `0 0 ${this.input.size.width} ${this.input.size.height}`);
    }

    /**
     * the total of the shown values of every category per stack, ignoring their sign, the base of the shares a 100 percent stacking draws
     */
    public get stackTotals(): {[stack: string]: number[]} {
        return this.memo('stackTotals', () => {
        const totals: {[stack: string]: number[]} = {};

        this.seriesPlots.forEach((plot, index) => {
            totals[plot.stack] ??= this.input.categories.map(() => 0);
            totals[plot.stack] = totals[plot.stack].map((total, category) => total + Math.abs(this.shownValue(index, category)));
        });

        return totals;
    });
    }

    /**
     * the start and the end of every value on the value axis, by series and category, stacked onto the values of the series before when the chart is stacked
     */
    public get segments(): {from: number, to: number}[][] {
        return this.memo('segments', () => {
        const sums: {[stack: string]: {positive: number[], negative: number[]}} = {};
        const totals = this.stackTotals;

        return this.input.series.map((series, index) => {
            if (this.isWaterfall) return this.waterfallSegments(index);

            const stack = this.seriesPlots[index].stack;
            sums[stack] ??= {positive: this.input.categories.map(() => 0), negative: this.input.categories.map(() => 0)};

            return series.values.map((rawValue, category) => {
                const seriesValue = this.shownValue(index, category);
                const total = totals[stack][category];
                const value = this.input.stacking == 'percent' ? (total > 0 ? seriesValue / total * 100 : 0) : seriesValue;
                if (!this.isStacked) return {from: 0, to: value};

                const side = value < 0 ? sums[stack].negative : sums[stack].positive;
                const segment = {from: side[category], to: side[category] + value};
                side[category] += value;

                return segment;
            });
        });
    });
    }

    /**
     * the scales of both value axes, each fitted to the shown series scaled on it
     */
    public get scales(): {[axis in SpiceChartAxis]: SpiceChartScaleI} {
        return this.memo('scales', () => ({primary: this.scaleFor('primary'), secondary: this.scaleFor('secondary')}));
    }

    /**
     * the scale of the primary value axis
     */
    public get scale(): SpiceChartScaleI {
        return this.memo('scale', () => this.scales.primary);
    }

    /**
     * the area the values are drawn in, the labels of both axes are placed around it
     */
    public get plot(): {left: number, top: number, width: number, height: number} {
        return this.memo('plot', () => {
        const left = this.isHorizontal ? this.categoryAxisWidth : this.axisLabelWidth('primary');
        const right = SPICE_CHART_MULTI_DIMENSIONAL.MARGIN_RIGHT + this.valueSpace.right + (this.hasSecondaryAxis ? this.axisLabelWidth('secondary') : 0);

        return {
            left,
            top: SPICE_CHART_MULTI_DIMENSIONAL.MARGIN_TOP + this.valueSpace.top,
            width: Math.max(this.input.size.width - left - right, 0),
            height: Math.max(this.input.size.height - SPICE_CHART_MULTI_DIMENSIONAL.MARGIN_TOP - this.valueSpace.top - SPICE_CHART_MULTI_DIMENSIONAL.MARGIN_BOTTOM, 0)
        };
    });
    }

    /**
     * the space the values written beside the bars or above the columns and points need around the plot area, stacked values are written inside
     */
    public get valueSpace(): {top: number, right: number} {
        return this.memo('valueSpace', () => {
        const hasOutsideValues = !this.isStacked || this.seriesPlots.some(plot => !plot.isBar);
        if (!this.input.showValues || this.isDoughnut || this.isPolar || !hasOutsideValues) return {top: 0, right: 0};
        if (!this.isHorizontal) return {top: SPICE_CHART_MULTI_DIMENSIONAL.FONT_SIZE + SPICE_CHART_MULTI_DIMENSIONAL.LABEL_GAP, right: 0};

        const longest = this.input.series.reduce((length, series, index) => Math.max(length, ...series.values.map(value => this.labelValue(value, index).length)), 0);

        return {top: 0, right: longest * SPICE_CHART_MULTI_DIMENSIONAL.CHAR_WIDTH + SPICE_CHART_MULTI_DIMENSIONAL.LABEL_GAP};
    });
    }

    /**
     * the space the category labels of a bar chart need on the left of the plot area
     */
    public get categoryAxisWidth(): number {
        return this.memo('categoryAxisWidth', () => {
        const longestLabel = this.input.categories.reduce((longest, label) => Math.max(longest, label.length), 0);

        return Math.min(Math.max(longestLabel * SPICE_CHART_MULTI_DIMENSIONAL.CHAR_WIDTH + 12, SPICE_CHART_MULTI_DIMENSIONAL.MARGIN_LEFT), this.input.size.width / 2);
    });
    }

    /**
     * the ticks of the primary value axis with the position and the label they are rendered at
     */
    public get valueTicks(): {position: number, label: string}[] {
        return this.memo('valueTicks', () => this.ticksFor('primary'));
    }

    /**
     * the ticks of the secondary value axis drawn on the right, none while no shown series is scaled on it
     */
    public get secondaryTicks(): {position: number, label: string}[] {
        return this.memo('secondaryTicks', () => this.hasSecondaryAxis ? this.ticksFor('secondary') : []);
    }

    /**
     * the position and the size of the band every category is drawn in on the category axis
     */
    public get bands(): {start: number, center: number, size: number}[] {
        return this.memo('bands', () => {
        const available = this.isHorizontal ? this.plot.height : this.plot.width;
        const unit = available / Math.max(this.totalCategoryWeight, 1e-6);
        let start = 0;

        return this.input.categories.map((label, index) => {
            const size = this.categoryWeight(index) * unit;
            const band = {start, center: start + size / 2, size};
            start += size;
            return band;
        });
    });
    }

    /**
     * the labels of every category, shortened to the space of their category or, on horizontal bars, of the axis on the left
     */
    public get categoryLabels(): SpiceChartCategoryLabelI[] {
        return this.memo('categoryLabels', () => {
        const c = SPICE_CHART_MULTI_DIMENSIONAL;
        const width = this.isHorizontal ? this.plot.left - 12 : this.plot.width / Math.max(this.input.categories.length, 1) - c.LABEL_GAP;

        return this.input.categories.map((label, index) => ({position: this.categoryPosition(index), label, text: this.geometry.fitLabel(label, width, c.CHAR_WIDTH)}));
    });
    }

    /**
     * the distance of the zero line from the start of the value axis, pinned to the scale for values that do not cross it
     */
    public get zeroPosition(): number {
        return this.memo('zeroPosition', () => this.valueToPosition(Math.min(Math.max(0, this.scale.min), this.scale.max)));
    }

    /**
     * the rectangles of a column or bar chart in the coordinate system of the svg, side by side in a category or stacked onto each other
     */
    public get rectangles(): SpiceChartRectangleI[] {
        return this.memo('rectangles', () => {
        if (this.isDoughnut || this.isPolar) return [];

        const plot = this.plot;
        const plots = this.seriesPlots;
        const isSideBySide = this.input.stacking == 'none';
        const shown = this.input.series.map((series, index) => index).filter(index => plots[index].isBar && !this.input.hiddenSeries.includes(index));
        // side by side every bar series has a slot of its own, stacked every stack has one, so the stacks of both axes stand next to each other
        const slots = [...new Set(shown.map(index => isSideBySide ? String(index) : plots[index].stack))];

        return shown.flatMap(seriesIndex => this.bands.map((band, category) => {
            const series = this.input.series[seriesIndex];
            const thickness = band.size * (1 - SPICE_CHART_MULTI_DIMENSIONAL.BAND_PADDING);
            const slotSize = thickness / slots.length;
            const slotStart = band.start + band.size * SPICE_CHART_MULTI_DIMENSIONAL.BAND_PADDING / 2 + slots.indexOf(isSideBySide ? String(seriesIndex) : plots[seriesIndex].stack) * slotSize;
            const segment = this.drawnSegment(seriesIndex, category);
            const low = this.valueToPosition(Math.min(segment.from, segment.to), plots[seriesIndex].axis);
            const high = this.valueToPosition(Math.max(segment.from, segment.to), plots[seriesIndex].axis);

            return this.isHorizontal
                ? {x: plot.left + low, y: plot.top + slotStart, width: high - low, height: slotSize, series: seriesIndex, category, color: series.color}
                : {x: plot.left + slotStart, y: plot.top + plot.height - high, width: slotSize, height: high - low, series: seriesIndex, category, color: series.color};
        }));
    });
    }

    /**
     * the series drawn as lines with their points and the area below them, the area of a stacked series ends at the series below it
     */
    public get lines(): SpiceChartLineI[] {
        return this.memo('lines', () => {
        if (this.isDoughnut) return [];

        const plots = this.seriesPlots;

        return this.input.series
            .map((series, seriesIndex) => ({series, seriesIndex, plot: plots[seriesIndex]}))
            .filter(entry => !entry.plot.isBar && !this.input.hiddenSeries.includes(entry.seriesIndex))
            .map(({series, seriesIndex, plot}) => {
                const scale = this.scales[plot.axis];
                const zero = scale.min > 0 ? scale.min : Math.min(0, scale.max);
                const isStepped = plot.plotType == 'SteppedArea';
                const segments = this.input.categories.map((label, category) => this.drawnSegment(seriesIndex, category));
                const upper = this.linePoints(segments.map(segment => segment.to), isStepped, plot.axis);
                const lower = this.linePoints(segments.map(segment => this.isStacked ? segment.from : zero), isStepped, plot.axis).reverse();
                if (this.isPolar) return this.polarLine(series.color, seriesIndex, segments, plot);

                const line = this.geometry.linePath(upper, plot.isSmooth, SPICE_CHART_MULTI_DIMENSIONAL.SPLINE_TENSION);

                return {
                    line,
                    area: plot.isArea ? `${line} ${this.geometry.linePath(lower, plot.isSmooth, SPICE_CHART_MULTI_DIMENSIONAL.SPLINE_TENSION).replace(/^M/, 'L')} Z` : '',
                    color: series.color,
                    series: seriesIndex,
                    points: segments.map((segment, category) => ({x: this.plot.left + this.categoryPosition(category), y: this.valueToY(segment.to, plot.axis), category}))
                };
            });
    });
    }

    /**
     * the bars and lines of the series as layers in the order of their definition, the first series in front: the layers are drawn from the last series to the first
     */
    public get layers(): SpiceChartLayerI[] {
        return this.memo('layers', () => {
        const rectangles = this.rectangles;
        const lines = this.lines;
        const wedges = this.wedges;

        return this.input.series
            .map((series, index) => ({
                series: index,
                rectangles: rectangles.filter(rectangle => rectangle.series == index),
                line: lines.find(line => line.series == index),
                wedges: wedges.filter(wedge => wedge.series == index)
            }))
            .filter(layer => layer.rectangles.length > 0 || layer.wedges.length > 0 || !!layer.line)
            .reverse();
    });
    }

    /**
     * the bars of a polar chart as wedges reaching out from the center, side by side or stacked in the angle of their category like the bars
     */
    public get wedges(): SpiceChartWedgeI[] {
        return this.memo('wedges', () => {
        if (!this.isPolar) return [];

        const frame = this.polarFrame;
        const plots = this.seriesPlots;
        const isSideBySide = this.input.stacking == 'none';
        const shown = this.input.series.map((series, index) => index).filter(index => plots[index].isBar && !this.input.hiddenSeries.includes(index));
        const slots = [...new Set(shown.map(index => isSideBySide ? String(index) : plots[index].stack))];
        const band = 360 / Math.max(this.input.categories.length, 1);

        return shown.flatMap(seriesIndex => this.input.categories.map((label, category) => {
            const width = band * (1 - SPICE_CHART_MULTI_DIMENSIONAL.BAND_PADDING) / slots.length;
            const start = this.categoryAngle(category) - band * (1 - SPICE_CHART_MULTI_DIMENSIONAL.BAND_PADDING) / 2 + slots.indexOf(isSideBySide ? String(seriesIndex) : plots[seriesIndex].stack) * width;
            const segment = this.drawnSegment(seriesIndex, category);
            const inner = this.valueRatio(Math.min(segment.from, segment.to), plots[seriesIndex].axis) * frame.radius;
            const outer = this.valueRatio(Math.max(segment.from, segment.to), plots[seriesIndex].axis) * frame.radius;
            const middle = start + width / 2;

            return {
                path: this.geometry.sectorPath(frame, {outer, inner}, start, start + width),
                series: seriesIndex,
                category,
                color: this.input.series[seriesIndex].color,
                outside: this.geometry.pointAt(frame, outer + SPICE_CHART_MULTI_DIMENSIONAL.LABEL_GAP + SPICE_CHART_MULTI_DIMENSIONAL.FONT_SIZE / 2, middle),
                inside: this.geometry.pointAt(frame, (inner + outer) / 2, middle),
                thickness: outer - inner
            };
        })).filter(wedge => !!wedge.path);
    });
    }

    /**
     * the center of a doughnut and the inner and outer radius of every ring, the first category outermost
     */
    public get rings(): {center: {x: number, y: number}, radii: {outer: number, inner: number}[]} {
        return this.memo('rings', () => {
        const frame = this.geometry.circleFrame(this.input.size, SPICE_CHART_MULTI_DIMENSIONAL.MARGIN_TOP, this.isHalfCircle);
        const center = {x: frame.x, y: frame.y};
        const outer = frame.radius;
        const count = Math.max(this.totalCategoryWeight, 1e-6);
        const width = Math.max((outer * (1 - SPICE_CHART_MULTI_DIMENSIONAL.DOUGHNUT_HOLE) - Math.max(count - 1, 0) * SPICE_CHART_MULTI_DIMENSIONAL.RING_GAP) / count, 1);
        let ringOuter = outer;

        return {
            center,
            // a ring takes the space of its weight, one shrinking away to nothing gives its space to the others
            radii: this.input.categories.map((label, index) => {
                const weight = this.categoryWeight(index);
                const radii = {outer: ringOuter, inner: Math.max(ringOuter - width * weight, 0)};
                ringOuter -= (width + SPICE_CHART_MULTI_DIMENSIONAL.RING_GAP) * weight;
                return radii;
            })
        };
    });
    }

    /**
     * the slices of the doughnut rings, one ring per category split into the values of the series, values of zero or less are left out
     */
    public get sectors(): {path: string, series: number, category: number, color: string, ratio: number, middle: number}[] {
        return this.memo('sectors', () => {
        if (!this.isDoughnut) return [];

        const rings = this.rings;
        const sweep = this.growth;
        // a half circle spans 180 degrees from nine to three o'clock
        const arc = this.isHalfCircle ? 180 : 360;
        const offset = this.isHalfCircle ? -90 : 0;

        return this.input.categories.flatMap((label, category) => {
            const values = this.input.series.map((series, index) => Math.max(this.shownValue(index, category), 0));
            const total = values.reduce((sum, value) => sum + value, 0);
            let angle = 0;

            return values.map((value, seriesIndex) => {
                const share = total > 0 ? value / total * arc : 0;
                const path = this.geometry.sectorPath(rings.center, rings.radii[category], offset + angle * sweep, offset + (angle + share) * sweep);
                angle += share;

                return {path, series: seriesIndex, category, color: this.input.series[seriesIndex].color, ratio: share / arc, middle: offset + (angle - share / 2) * sweep};
            }).filter(sector => !!sector.path);
        });
    });
    }

    /**
     * the values written into the chart when showValues is set; values of zero on bars and values that do not fit their stacked segment or doughnut slice are left out
     */
    public get valueLabels(): SpiceChartValueLabelI[] {
        return this.memo('valueLabels', () => {
        if (!this.input.showValues || this.input.hidesValues) return [];

        const text = (series: number, category: number) => this.labelValue(this.input.series[series].values[category], series);

        if (this.isDoughnut) {
            const rings = this.rings;

            return this.sectors
                .filter(sector => sector.ratio >= SPICE_CHART_MULTI_DIMENSIONAL.MIN_LABEL_SHARE && rings.radii[sector.category].outer - rings.radii[sector.category].inner >= SPICE_CHART_MULTI_DIMENSIONAL.FONT_SIZE)
                .map((sector): SpiceChartValueLabelI => {
                    const radii = rings.radii[sector.category];
                    return {...this.geometry.pointAt(rings.center, (radii.outer + radii.inner) / 2, sector.middle), text: text(sector.series, sector.category), anchor: 'middle', color: this.geometry.labelColor(sector.color)};
                });
        }

        const lineLabels = this.lines.flatMap(line => line.points.map((point): SpiceChartValueLabelI => (
            {x: point.x, y: point.y - SPICE_CHART_MULTI_DIMENSIONAL.LABEL_GAP - SPICE_CHART_MULTI_DIMENSIONAL.FONT_SIZE / 2, text: this.isWaterfall ? this.labelValue(this.segments[line.series][point.category].to, line.series) : text(line.series, point.category), anchor: 'middle', color: this.geometry.labelColor()}
        )));

        const barLabels = this.rectangles
            .map((rectangle): SpiceChartValueLabelI => {
                const value = this.input.series[rectangle.series].values[rectangle.category];
                if (value == 0) return undefined;

                const label = text(rectangle.series, rectangle.category);
                const isNegative = value < 0;

                if (this.isStacked) {
                    const fits = this.isHorizontal ? rectangle.width >= label.length * SPICE_CHART_MULTI_DIMENSIONAL.CHAR_WIDTH + SPICE_CHART_MULTI_DIMENSIONAL.LABEL_GAP : rectangle.height >= SPICE_CHART_MULTI_DIMENSIONAL.FONT_SIZE + 2;
                    return fits ? {x: rectangle.x + rectangle.width / 2, y: rectangle.y + rectangle.height / 2, text: label, anchor: 'middle', color: this.geometry.labelColor(rectangle.color)} : undefined;
                }

                return this.isHorizontal
                    ? {x: isNegative ? rectangle.x - SPICE_CHART_MULTI_DIMENSIONAL.LABEL_GAP : rectangle.x + rectangle.width + SPICE_CHART_MULTI_DIMENSIONAL.LABEL_GAP, y: rectangle.y + rectangle.height / 2, text: label, anchor: isNegative ? 'end' : 'start', color: this.geometry.labelColor()}
                    : {x: rectangle.x + rectangle.width / 2, y: isNegative ? rectangle.y + rectangle.height + SPICE_CHART_MULTI_DIMENSIONAL.LABEL_GAP + SPICE_CHART_MULTI_DIMENSIONAL.FONT_SIZE / 2 : rectangle.y - SPICE_CHART_MULTI_DIMENSIONAL.LABEL_GAP - SPICE_CHART_MULTI_DIMENSIONAL.FONT_SIZE / 2, text: label, anchor: 'middle', color: this.geometry.labelColor()};
            })
            .filter(label => !!label);

        const wedgeLabels = this.wedges
            .map((wedge): SpiceChartValueLabelI => {
                const value = this.input.series[wedge.series].values[wedge.category];
                if (value == 0) return undefined;
                if (!this.isStacked) return {...wedge.outside, text: text(wedge.series, wedge.category), anchor: 'middle', color: this.geometry.labelColor()};

                return wedge.thickness >= SPICE_CHART_MULTI_DIMENSIONAL.FONT_SIZE + 2 ? {...wedge.inside, text: text(wedge.series, wedge.category), anchor: 'middle', color: this.geometry.labelColor(wedge.color)} : undefined;
            })
            .filter(label => !!label);

        return [...barLabels, ...wedgeLabels, ...lineLabels];
    });
    }

    /**
     * a value of a series as spice displays numbers, in the decimals and currency of the series, otherwise of the chart
     * @param value
     * @param series
     */
    public formatValue(value: number, series?: number): string {
        const col = this.input.cols[series];

        return this.input.formatter.formatValue(value, col?.precision ?? this.input.precision, col?.currencyId ?? this.input.currencyId, this.input.unit);
    }

    /**
     * a value of a series as written into the chart, shortened to thousands, millions and billions when the chart is set to
     * @param value
     * @param series
     */
    public labelValue(value: number, series?: number): string {
        if (!this.input.shortValues) return this.formatValue(value, series);

        const col = this.input.cols[series];

        return this.input.formatter.formatShortValue(value, col?.precision ?? this.input.precision, col?.currencyId ?? this.input.currencyId, this.input.unit);
    }

    /**
     * the value of a series in a category as it is drawn, zero for a hidden series
     * @param series
     * @param category
     */
    private shownValue(series: number, category: number): number {
        const value = this.input.hiddenSeries.includes(series) ? 0 : this.input.series[series].values[category];
        const previous = this.input.previousValues?.[series]?.[category];

        return previous == null ? value : previous + (value - previous) * this.input.progress;
    }

    /**
     * the progress the values grow out of the zero line with, the full values when they move from previous values instead
     */
    private get growth(): number {
        return this.input.previousValues ? 1 : this.input.progress;
    }

    /**
     * the share of the space on the category axis or of the rings the category takes, one unless weights are set
     * @param category
     */
    private categoryWeight(category: number): number {
        return this.input.categoryWeights?.[category] ?? 1;
    }

    /**
     * the weights of all categories added up, the number of categories unless weights are set
     */
    private get totalCategoryWeight(): number {
        return this.memo('totalCategoryWeight', () => this.input.categories.reduce((sum, label, category) => sum + this.categoryWeight(category), 0));
    }

    /**
     * the scale of a value axis fitted to the shown series scaled on it, rounded to steps that read well; lines that are neither stacked nor areas are scaled to their values only
     * @param axis
     */
    private scaleFor(axis: SpiceChartAxis): SpiceChartScaleI {
        if (this.input.stacking == 'percent') return {min: 0, max: 100, step: 25};

        // values growing or shrinking as a whole carry the axis along, so they keep their size on screen while the ticks change
        if (this.input.interpolatesScale && this.input.previousValues && this.input.progress > 0 && this.input.progress < 1 && !this.isLogarithmic) {
            const start = new SpiceChartMultiDimensionalLayout({...this.input, progress: 0}).scales[axis];
            const end = new SpiceChartMultiDimensionalLayout({...this.input, progress: 1}).scales[axis];
            const between = (from: number, to: number): number => from + (to - from) * this.input.progress;
            return {min: between(start.min, end.min), max: between(start.max, end.max), step: between(start.step, end.step)};
        }

        // values moving towards their final size keep the axis of the final values, they stay within it on their way
        if (this.input.keepsScale && this.input.previousValues && this.input.progress < 1 && !this.isLogarithmic) {
            return new SpiceChartMultiDimensionalLayout({...this.input, progress: 1}).scales[axis];
        }

        const plots = this.seriesPlots;
        const indexes = plots.map((plot, index) => index).filter(index => plots[index].axis == axis && !this.input.hiddenSeries.includes(index));
        const segments = indexes.flatMap(index => this.segments[index]);
        if (this.isLogarithmic) return this.logarithmicScale(segments);

        // lines are fitted to their values only in a chart of lines, next to bars their axis starts at zero as well
        const fromZero = this.isStacked || this.hasBars || indexes.some(index => plots[index].isArea);
        const values = segments.flatMap(segment => fromZero ? [segment.from, segment.to] : [segment.to]);
        if (values.length == 0) return {min: 0, max: 1, step: 1};

        return this.geometry.niceScale(Math.min(...values), Math.max(...values), SPICE_CHART_MULTI_DIMENSIONAL.TICK_COUNT);
    }

    /**
     * the ticks of a value axis with the position and the label they are rendered at
     * @param axis
     */
    private ticksFor(axis: SpiceChartAxis): {position: number, label: string}[] {
        return this.tickValues(axis).map(tick => ({position: this.valueToPosition(tick.value, axis), label: tick.label}));
    }

    /**
     * the values and labels of the ticks of a value axis, powers of ten on a logarithmic axis
     * @param axis
     */
    private tickValues(axis: SpiceChartAxis): {value: number, label: string}[] {
        const scale = this.scales[axis];
        const ticks: {value: number, label: string}[] = [];

        if (this.isLogarithmic) {
            for (let value = scale.min; value <= scale.max * 1.001; value *= scale.step) {
                ticks.push({value, label: this.input.formatter.tickLabel(value, value)});
            }
            return ticks;
        }

        for (let value = scale.min; value <= scale.max + scale.step / 2; value += scale.step) {
            ticks.push({value, label: this.input.formatter.tickLabel(value, scale.step) + (this.input.stacking == 'percent' ? '%' : '')});
        }

        return ticks;
    }

    /**
     * the width the tick labels of a value axis need beside the plot area, at least the default margin
     * @param axis
     */
    private axisLabelWidth(axis: SpiceChartAxis): number {
        const longest = this.tickValues(axis).reduce((length, tick) => Math.max(length, tick.label.length), 0);
        const width = Math.max(SPICE_CHART_MULTI_DIMENSIONAL.MARGIN_LEFT, longest * SPICE_CHART_MULTI_DIMENSIONAL.CHAR_WIDTH + 12);

        // an axis carried along with the values widens or narrows gradually from the room of its previous labels to the one of its final labels
        if (this.input.interpolatesScale && this.input.previousValues) {
            if (this.input.progress <= 0 || this.input.progress >= 1) return width;

            const start = new SpiceChartMultiDimensionalLayout({...this.input, progress: 0}).axisLabelWidth(axis);
            const end = new SpiceChartMultiDimensionalLayout({...this.input, progress: 1}).axisLabelWidth(axis);
            return start + (end - start) * this.input.progress;
        }

        // values moving from previous values keep the room the labels of their final values need, so the plot does not shift while the ticks change
        if (this.input.previousValues && this.input.progress < 1) {
            return Math.max(width, new SpiceChartMultiDimensionalLayout({...this.input, progress: 1}).axisLabelWidth(axis));
        }

        return width;
    }

    /**
     * the steps of a series drawn as a waterfall, every value running from the end of the one before
     * @param series
     */
    private waterfallSegments(series: number): {from: number, to: number}[] {
        return this.geometry.waterfallSteps(this.input.categories.map((label, category) => this.shownValue(series, category)), this.input.waterfall == 'falling');
    }

    /**
     * the start and the end of a value as currently drawn, growing out of the zero line while the chart animates in
     * @param series
     * @param category
     */
    private drawnSegment(series: number, category: number): {from: number, to: number} {
        const segment = this.segments[series][category];
        const progress = this.growth;

        return {from: segment.from * progress, to: segment.to * progress};
    }

    /**
     * the points a line runs through for the given values, two per category for a stepped area so the line runs flat across the band
     * @param values
     * @param isStepped
     * @param axis
     */
    private linePoints(values: number[], isStepped: boolean, axis: SpiceChartAxis): {x: number, y: number}[] {
        const left = this.plot.left;

        if (!isStepped) return values.map((value, category) => ({x: left + this.categoryPosition(category), y: this.valueToY(value, axis)}));

        return values.flatMap((value, category) => {
            const band = this.bands[category];
            return [{x: left + band.start, y: this.valueToY(value, axis)}, {x: left + band.start + band.size, y: this.valueToY(value, axis)}];
        });
    }

    /**
     * the position of a category on the category axis, measured from the start of the plot area; lines alone run from edge to edge, next to bars or as stepped areas they keep to the middle of the bands
     * @param index
     */
    private categoryPosition(index: number): number {
        if (this.isHorizontal || this.hasBars || this.seriesPlots.some(plot => plot.plotType == 'SteppedArea')) return this.bands[index].center;

        const count = this.totalCategoryWeight;
        const before = this.input.categories.slice(0, index).reduce((sum, label, category) => sum + this.categoryWeight(category), 0);

        return count > 1 ? before * this.plot.width / (count - 1) : this.plot.width / 2;
    }

    /**
     * the vertical coordinate of a value in the svg for the charts with a vertical value axis
     * @param value
     * @param axis
     */
    private valueToY(value: number, axis: SpiceChartAxis = 'primary'): number {
        return this.plot.top + this.plot.height - this.valueToPosition(value, axis);
    }

    /**
     * the distance of the given value from the start of a value axis, in pixels, values below the start of a logarithmic axis are drawn at its start
     * @param value
     * @param axis
     */
    private valueToPosition(value: number, axis: SpiceChartAxis = 'primary'): number {
        return this.valueRatio(value, axis) * (this.isHorizontal ? this.plot.width : this.plot.height);
    }

    /**
     * the share of a value axis the given value reaches, from zero at its start to one at its end, values below the start of a logarithmic axis at its start
     * @param value
     * @param axis
     */
    private valueRatio(value: number, axis: SpiceChartAxis): number {
        const scale = this.scales[axis];

        if (this.isLogarithmic) {
            const span = Math.log10(scale.max) - Math.log10(scale.min);
            return span > 0 ? (Math.log10(Math.max(value, scale.min)) - Math.log10(scale.min)) / span : 0;
        }

        const span = scale.max - scale.min;

        return span > 0 ? (value - scale.min) / span : 0;
    }

    /**
     * the angle a category is drawn at in a polar chart, measured clockwise from twelve o'clock
     * @param category
     */
    private categoryAngle(category: number): number {
        return category * 360 / Math.max(this.input.categories.length, 1);
    }

    /**
     * a series of a polar chart drawn as closed line around the center, an area filled down to the center or, stacked, down to the series below
     * @param color
     * @param seriesIndex
     * @param segments the drawn segments of the series by category
     * @param plot how the series is drawn
     */
    private polarLine(color: string, seriesIndex: number, segments: {from: number, to: number}[], plot: {axis: SpiceChartAxis, isArea: boolean, isSmooth: boolean}): SpiceChartLineI {
        const frame = this.polarFrame;
        const at = (value: number, category: number) => this.geometry.pointAt(frame, this.valueRatio(value, plot.axis) * frame.radius, this.categoryAngle(category));
        const upper = segments.map((segment, category) => at(segment.to, category));
        const closed = (points: {x: number, y: number}[]) => `${this.geometry.linePath([...points, points[0]], plot.isSmooth, SPICE_CHART_MULTI_DIMENSIONAL.SPLINE_TENSION)} Z`;
        const line = closed(upper);
        // a stacked area is a ring between its line and the one of the series below, the hole is cut out by the even odd rule
        const lower = this.isStacked ? ` ${closed(segments.map((segment, category) => at(segment.from, category)).reverse())}` : '';

        return {
            line,
            area: plot.isArea ? `${line}${lower}` : '',
            color,
            series: seriesIndex,
            points: upper.map((point, category) => ({...point, category}))
        };
    }

    /**
     * the scale of a logarithmic value axis, from the power of ten below the smallest positive value to the one above the largest, the step being the factor between two ticks
     * @param segments the segments of the series scaled on the axis
     */
    private logarithmicScale(segments: {from: number, to: number}[]): SpiceChartScaleI {
        const values = segments.map(segment => segment.to).filter(value => value > 0);

        if (values.length == 0) return {min: 1, max: 10, step: 10};

        const min = Math.pow(10, Math.floor(Math.log10(Math.min(...values))));
        const max = Math.pow(10, Math.ceil(Math.log10(Math.max(...values))));

        return {min, max: max > min ? max : min * 10, step: 10};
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
