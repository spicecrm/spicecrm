/**
 * @module SpiceCharts
 */
import {SpiceChartColumnI, SpiceChartItemI, SpiceChartSpecI, SpiceChartTypeMultiDimensional, SpiceChartTypeOneDimensional} from './interfaces/spicecharts.interfaces';
import {SpiceChartFormatter} from './spicechartformat';
import {SPICE_CHART_DEFAULT_COLORS} from './spicechartcolors';
import {isCircularSpiceChart, SPICE_CHART_ONE_DIMENSIONAL, SpiceChartOneDimensionalLayout} from './spicechartonedimensional';
import {SPICE_CHART_MULTI_DIMENSIONAL, SpiceChartMultiDimensionalLayout} from './spicechartmultidimensional';
import {SPICE_CHART_FUNNEL, SpiceChartFunnelLayout} from './spicechartfunnel';

/**
 * the measures of the title and the legend the server renderer adds around a chart
 */
export const SPICE_CHART_SVG = {
    /**
     * the font the texts are written in unless the chart sets another one
     */
    FONT_FAMILY: 'Arial, Helvetica, sans-serif',
    /**
     * the font size of the title
     */
    TITLE_FONT_SIZE: 14,
    /**
     * the height the title takes above the chart
     */
    TITLE_HEIGHT: 26,
    /**
     * the font size of the legend
     */
    LEGEND_FONT_SIZE: 11,
    /**
     * the height of a row of the legend
     */
    LEGEND_ROW_HEIGHT: 18,
    /**
     * the size of the color swatch of a legend entry
     */
    LEGEND_SWATCH: 10,
    /**
     * the space between two legend entries in a row
     */
    LEGEND_GAP: 14,
    /**
     * the width a character of the legend takes, used to lay the entries out
     */
    LEGEND_CHAR_WIDTH: 6
} as const;

/**
 * renders a spice chart as svg markup, the way the frontend draws it but without animation and interaction, so the backend can put charts into pdf documents
 * @param spec the chart with its data, settings, size and number format
 */
export function renderSpiceChart(spec: SpiceChartSpecI): string {
    return new SpiceChartSvgRenderer(spec).render();
}

/**
 * writes a spice chart with its title and legend as one svg from the layouts the frontend draws from
 */
export class SpiceChartSvgRenderer {

    /**
     * writes the values and ticks with the number format of the chart
     */
    private formatter: SpiceChartFormatter;

    /**
     * the colors the series or values take by their position
     */
    private palette: string[];

    /**
     * @param spec the chart with its data, settings, size and number format
     */
    constructor(private spec: SpiceChartSpecI) {
        const numberFormat = spec.numberFormat;
        this.formatter = new SpiceChartFormatter({
            decimalSeparator: numberFormat.decimalSeparator,
            groupSeparator: numberFormat.groupSeparator,
            defaultPrecision: numberFormat.defaultPrecision,
            postfixes: numberFormat.postfixes,
            currencySymbol: currencyId => numberFormat.currencySymbols?.[currencyId] ?? ''
        });
        this.palette = spec.colors?.length > 0 ? spec.colors : SPICE_CHART_DEFAULT_COLORS;
    }

    /**
     * the svg of the chart, its title above and its legend on the side the chart sets
     */
    public render(): string {
        const {width, height} = this.spec;
        const top = this.spec.title ? SPICE_CHART_SVG.TITLE_HEIGHT : 0;
        const legend = this.legendEntries();
        const position = this.spec.legendPosition ?? 'bottom';
        const isSide = position == 'left' || position == 'right';
        const legendWidth = isSide ? width * SPICE_CHART_MULTI_DIMENSIONAL.LEGEND_WIDTH / 100 : width;
        const legendHeight = legend.length > 0 ? (isSide ? 0 : this.legendRows(legend, legendWidth).length * SPICE_CHART_SVG.LEGEND_ROW_HEIGHT + 4) : 0;
        const sideWidth = legend.length > 0 && isSide ? legendWidth : 0;

        const box = {
            x: position == 'left' ? sideWidth : 0,
            y: top + (position == 'top' ? legendHeight : 0),
            width: Math.max(width - sideWidth, 0),
            height: Math.max(height - top - legendHeight, 0)
        };

        const parts = [
            this.spec.title ? this.text(width / 2, SPICE_CHART_SVG.TITLE_FONT_SIZE + 4, this.spec.title, {'text-anchor': 'middle', 'font-size': SPICE_CHART_SVG.TITLE_FONT_SIZE, 'font-weight': 'bold', fill: '#181818'}) : '',
            `<g transform="translate(${this.number(box.x)} ${this.number(box.y)})">${this.chart({width: box.width, height: box.height})}</g>`,
            this.legend(legend, position, box, legendWidth)
        ];

        return `<svg xmlns="http://www.w3.org/2000/svg" width="${width}" height="${height}" viewBox="0 0 ${width} ${height}" font-family="${this.escape(this.spec.fontFamily ?? SPICE_CHART_SVG.FONT_FAMILY)}">${parts.join('')}</svg>`;
    }

    /**
     * the markup of the chart itself in a box of the given size
     * @param size
     */
    private chart(size: {width: number, height: number}): string {
        switch (this.spec.renderer) {
            case 'funnel':
                return this.funnel(size);
            case 'multidimensional':
                return this.multiDimensional(size);
            default:
                return this.oneDimensional(size);
        }
    }

    /**
     * the values of a single series with their label and color, colored one by one for a pie or doughnut and for several colors, otherwise in one color
     */
    private items(): SpiceChartItemI[] {
        const values = this.spec.series[0]?.values ?? [];
        const perValue = isCircularSpiceChart(this.spec.chartType as SpiceChartTypeOneDimensional) || this.spec.colors?.length > 1;

        return this.spec.categories.map((label, index) => ({
            label,
            value: Number(values[index] ?? 0),
            color: this.spec.categoryColors?.[index] ?? this.palette[perValue ? index % this.palette.length : 0]
        }));
    }

    /**
     * the markup of a one dimensional chart
     * @param size
     */
    private oneDimensional(size: {width: number, height: number}): string {
        const items = this.items();
        const layout = new SpiceChartOneDimensionalLayout({
            chartType: this.spec.chartType as SpiceChartTypeOneDimensional,
            items,
            shownValues: items.map(item => item.value),
            hiddenIndexes: [],
            previousValues: {},
            unit: this.spec.unit ?? '',
            precision: this.spec.precision,
            currencyId: this.spec.currencyId,
            showValues: !!this.spec.showValues,
            shortValues: !!this.spec.shortValues,
            smooth: !!this.spec.smooth,
            waterfall: this.spec.waterfall ?? 'none',
            outsideLabels: this.spec.showLegend === false,
            size,
            progress: 1,
            formatter: this.formatter
        });
        const c = SPICE_CHART_ONE_DIMENSIONAL;
        const plot = layout.plot;
        const isBar = this.spec.chartType == 'Bar';
        const out: string[] = [];

        if (layout.isCircular) {
            layout.slices.forEach(slice => out.push(this.element('path', {d: slice.path, fill: slice.color, stroke: '#ffffff', 'stroke-width': 1})));
            layout.sliceLabels.forEach(label => out.push(
                this.element('path', {d: label.connector, fill: 'none', stroke: label.color, 'stroke-width': 1})
                + this.text(label.x, label.y, label.text, {'text-anchor': label.anchor, 'dominant-baseline': 'middle', 'font-size': c.FONT_SIZE, fill: '#444444'})
            ));
        } else {
            layout.valueTicks.forEach(tick => out.push(isBar
                ? this.line(plot.left + tick.position, plot.top, plot.left + tick.position, plot.top + plot.height, '#e5e5e5')
                + this.text(plot.left + tick.position, plot.top + plot.height + c.MARGIN_BOTTOM / 2 + c.FONT_SIZE / 2, tick.label, {'text-anchor': 'middle', 'font-size': c.FONT_SIZE, fill: '#747474'})
                : this.line(plot.left, plot.top + plot.height - tick.position, plot.left + plot.width, plot.top + plot.height - tick.position, '#e5e5e5')
                + this.text(plot.left - 8, plot.top + plot.height - tick.position, tick.label, {'text-anchor': 'end', 'dominant-baseline': 'middle', 'font-size': c.FONT_SIZE, fill: '#747474'})));
            layout.categoryLabels.forEach(label => out.push(isBar
                ? this.text(plot.left - 8, plot.top + label.position, label.text, {'text-anchor': 'end', 'dominant-baseline': 'middle', 'font-size': c.FONT_SIZE, fill: '#747474'})
                : this.text(plot.left + label.position, plot.top + plot.height + c.MARGIN_BOTTOM / 2 + c.FONT_SIZE / 2, label.text, {'text-anchor': 'middle', 'font-size': c.FONT_SIZE, fill: '#747474'})));

            if (this.spec.chartType == 'Line') {
                out.push(this.element('path', {d: layout.areaPath, fill: items[0]?.color, 'fill-opacity': 0.1, stroke: 'none'}));
                out.push(this.element('path', {d: layout.linePath, fill: 'none', stroke: items[0]?.color, 'stroke-width': c.LINE_WIDTH, 'stroke-linejoin': 'round', 'stroke-linecap': 'round'}));
                layout.points.forEach(point => out.push(this.element('circle', {cx: point.x, cy: point.y, r: c.POINT_RADIUS, fill: items[point.index].color, stroke: '#ffffff', 'stroke-width': 1.5})));
            } else {
                layout.rectangles.forEach(rectangle => out.push(this.element('rect', {x: rectangle.x, y: rectangle.y, width: rectangle.width, height: rectangle.height, rx: 2, fill: rectangle.color})));
            }

            out.push(isBar
                ? this.line(plot.left + layout.zeroPosition, plot.top, plot.left + layout.zeroPosition, plot.top + plot.height, '#c9c9c9')
                : this.line(plot.left, plot.top + plot.height - layout.zeroPosition, plot.left + plot.width, plot.top + plot.height - layout.zeroPosition, '#c9c9c9'));
        }

        layout.valueLabels.forEach(label => out.push(this.text(label.x, label.y, label.text, {'text-anchor': label.anchor, 'dominant-baseline': 'middle', 'font-size': c.FONT_SIZE, fill: label.color})));

        return out.join('');
    }

    /**
     * the series as the multi dimensional chart and the funnel expect them
     */
    private cols(): SpiceChartColumnI[] {
        return this.spec.series.map((series, index) => ({
            id: String(index),
            label: series.label,
            plotType: series.plotType,
            axis: series.axis,
            precision: series.precision,
            currencyId: series.currencyId
        }));
    }

    /**
     * the markup of a multi dimensional chart, its series layered in the order of their definition with the first one in front
     * @param size
     */
    private multiDimensional(size: {width: number, height: number}): string {
        const layout = new SpiceChartMultiDimensionalLayout({
            chartType: this.spec.chartType as SpiceChartTypeMultiDimensional,
            cols: this.cols(),
            categories: this.spec.categories,
            series: this.spec.series.map((series, index) => ({label: series.label, color: series.color ?? this.palette[index % this.palette.length], values: series.values.map(value => Number(value ?? 0))})),
            stacking: this.spec.stacking ?? 'none',
            logarithmic: !!this.spec.logarithmic,
            waterfall: this.spec.waterfall ?? 'none',
            polar: !!this.spec.polar,
            unit: this.spec.unit ?? '',
            precision: this.spec.precision,
            currencyId: this.spec.currencyId,
            showValues: !!this.spec.showValues,
            shortValues: !!this.spec.shortValues,
            size,
            hiddenSeries: [],
            progress: 1,
            formatter: this.formatter
        });
        const c = SPICE_CHART_MULTI_DIMENSIONAL;
        const plot = layout.plot;
        const out: string[] = [];
        const clip = 'spice-chart-plot';

        if (layout.isDoughnut) {
            layout.sectors.forEach(sector => out.push(this.element('path', {d: sector.path, fill: sector.color, stroke: '#ffffff', 'stroke-width': 1})));
        } else if (layout.isPolar) {
            const frame = layout.polarFrame;
            layout.polarGrid.circles.forEach(circle => out.push(
                this.element('circle', {cx: frame.x, cy: frame.y, r: circle.radius, fill: 'none', stroke: '#e5e5e5', 'stroke-width': 1})
                + this.text(frame.x + 4, circle.y, circle.label, {'dominant-baseline': 'middle', 'font-size': c.FONT_SIZE, fill: '#747474'})
            ));
            layout.polarGrid.spokes.forEach(spoke => out.push(
                this.line(frame.x, frame.y, spoke.x, spoke.y, '#e5e5e5')
                + this.text(spoke.labelX, spoke.labelY, spoke.label, {'text-anchor': spoke.anchor, 'dominant-baseline': 'middle', 'font-size': c.FONT_SIZE, fill: '#747474'})
            ));
        } else {
            out.push(`<defs><clipPath id="${clip}">${this.element('rect', {x: plot.left, y: plot.top, width: plot.width, height: plot.height})}</clipPath></defs>`);
            layout.valueTicks.forEach(tick => out.push(layout.isHorizontal
                ? this.line(plot.left + tick.position, plot.top, plot.left + tick.position, plot.top + plot.height, '#e5e5e5')
                + this.text(plot.left + tick.position, plot.top + plot.height + c.MARGIN_BOTTOM / 2 + c.FONT_SIZE / 2, tick.label, {'text-anchor': 'middle', 'font-size': c.FONT_SIZE, fill: '#747474'})
                : this.line(plot.left, plot.top + plot.height - tick.position, plot.left + plot.width, plot.top + plot.height - tick.position, '#e5e5e5')
                + this.text(plot.left - 8, plot.top + plot.height - tick.position, tick.label, {'text-anchor': 'end', 'dominant-baseline': 'middle', 'font-size': c.FONT_SIZE, fill: '#747474'})));
            layout.secondaryTicks.forEach(tick => out.push(this.text(plot.left + plot.width + 8, plot.top + plot.height - tick.position, tick.label, {'dominant-baseline': 'middle', 'font-size': c.FONT_SIZE, fill: '#747474'})));
            layout.categoryLabels.forEach(label => out.push(layout.isHorizontal
                ? this.text(plot.left - 8, plot.top + label.position, label.text, {'text-anchor': 'end', 'dominant-baseline': 'middle', 'font-size': c.FONT_SIZE, fill: '#747474'})
                : this.text(plot.left + label.position, plot.top + plot.height + c.MARGIN_BOTTOM / 2 + c.FONT_SIZE / 2, label.text, {'text-anchor': 'middle', 'font-size': c.FONT_SIZE, fill: '#747474'})));
        }

        layout.layers.forEach(layer => {
            layer.rectangles.forEach(rectangle => out.push(this.element('rect', {x: rectangle.x, y: rectangle.y, width: rectangle.width, height: rectangle.height, rx: 2, fill: rectangle.color})));
            layer.wedges.forEach(wedge => out.push(this.element('path', {d: wedge.path, fill: wedge.color, stroke: '#ffffff', 'stroke-width': 1})));
            if (!layer.line) return;

            const clipPath = layout.isPolar ? undefined : `url(#${clip})`;
            if (layer.line.area) out.push(this.element('path', {d: layer.line.area, fill: layer.line.color, 'fill-opacity': c.AREA_OPACITY, 'fill-rule': 'evenodd', stroke: 'none', 'clip-path': clipPath}));
            out.push(this.element('path', {d: layer.line.line, fill: 'none', stroke: layer.line.color, 'stroke-width': c.LINE_WIDTH, 'stroke-linejoin': 'round', 'stroke-linecap': 'round', 'clip-path': clipPath}));
            layer.line.points.forEach(point => out.push(this.element('circle', {cx: point.x, cy: point.y, r: c.POINT_RADIUS, fill: layer.line.color, stroke: '#ffffff', 'stroke-width': 1.5})));
        });

        if (!layout.isDoughnut && !layout.isPolar) {
            out.push(layout.isHorizontal
                ? this.line(plot.left + layout.zeroPosition, plot.top, plot.left + layout.zeroPosition, plot.top + plot.height, '#c9c9c9')
                : this.line(plot.left, plot.top + plot.height - layout.zeroPosition, plot.left + plot.width, plot.top + plot.height - layout.zeroPosition, '#c9c9c9'));
        }

        layout.valueLabels.forEach(label => out.push(this.text(label.x, label.y, label.text, {'text-anchor': label.anchor, 'dominant-baseline': 'middle', 'font-size': c.FONT_SIZE, fill: label.color})));

        return out.join('');
    }

    /**
     * the markup of a funnel with its stage headers, dividers, bands and values
     * @param size
     */
    private funnel(size: {width: number, height: number}): string {
        const isSingle = this.spec.series.length == 1;
        const palette = isSingle
            ? this.spec.categories.map((label, index) => this.spec.categoryColors?.[index] ?? this.palette[index % this.palette.length])
            : this.spec.series.map((series, index) => series.color ?? this.palette[index % this.palette.length]);
        const layout = new SpiceChartFunnelLayout({
            cols: this.cols(),
            stageLabels: this.spec.categories,
            values: this.spec.series.map(series => this.spec.categories.map((label, index) => Math.max(Number(series.values[index] ?? 0), 0))),
            orientation: this.spec.orientation ?? 'vertical',
            share: this.spec.funnelShare,
            palette,
            precision: this.spec.precision,
            currencyId: this.spec.currencyId,
            showValues: !!this.spec.showValues,
            shortValues: !!this.spec.shortValues,
            size,
            hiddenSeries: [],
            progress: 1,
            formatter: this.formatter
        });
        const c = SPICE_CHART_FUNNEL;
        const plot = layout.plot;
        const out: string[] = [];

        layout.stages.forEach((stage, index) => {
            if (layout.isHorizontal) {
                if (index > 0) out.push(this.line(stage.position, c.MARGIN, stage.position, plot.top + plot.height, '#c9c9c9'));
                out.push(this.text(stage.position + 8, c.MARGIN + c.TOTAL_FONT_SIZE, stage.total, {'font-size': c.TOTAL_FONT_SIZE, fill: '#181818'}));
                out.push(this.text(stage.position + 8, c.MARGIN + c.TOTAL_FONT_SIZE + c.FONT_SIZE + 6, stage.label, {'font-size': c.FONT_SIZE, 'font-weight': 'bold', fill: '#444444'}));
                out.push(this.text(stage.position + 8, c.MARGIN + c.TOTAL_FONT_SIZE + 2 * c.FONT_SIZE + 10, stage.share, {'font-size': c.FONT_SIZE, fill: '#747474'}));
            } else {
                if (index > 0) out.push(this.line(c.MARGIN, stage.position, plot.left + plot.width, stage.position, '#c9c9c9'));
                out.push(this.text(c.MARGIN, stage.position + c.TOTAL_FONT_SIZE + 4, stage.total, {'font-size': c.TOTAL_FONT_SIZE, fill: '#181818'}));
                out.push(this.text(c.MARGIN, stage.position + c.TOTAL_FONT_SIZE + c.FONT_SIZE + 10, stage.label, {'font-size': c.FONT_SIZE, 'font-weight': 'bold', fill: '#444444'}));
                out.push(this.text(c.MARGIN, stage.position + c.TOTAL_FONT_SIZE + 2 * c.FONT_SIZE + 14, stage.share, {'font-size': c.FONT_SIZE, fill: '#747474'}));
            }
        });
        layout.segments.forEach(segment => out.push(this.element('path', {d: segment.path, fill: segment.color})));
        layout.valueLabels.forEach(label => out.push(this.text(label.x, label.y, label.text, {'text-anchor': 'middle', 'dominant-baseline': 'middle', 'font-size': c.FONT_SIZE, fill: label.color})));

        return out.join('');
    }

    /**
     * the entries of the legend: the values of a single series with their value, the series of the other charts; none when the chart shows no legend
     */
    private legendEntries(): {label: string, color: string}[] {
        if (this.spec.renderer == 'onedimensional') {
            const isCircular = isCircularSpiceChart(this.spec.chartType as SpiceChartTypeOneDimensional);
            if (!(this.spec.showLegend ?? isCircular)) return [];

            const series = this.spec.series[0];
            return this.items().map(item => ({label: `${item.label} (${this.formatter.formatValue(item.value, this.spec.precision ?? series?.precision, this.spec.currencyId ?? series?.currencyId, this.spec.unit ?? '')})`, color: item.color}));
        }

        if (this.spec.showLegend === false || this.spec.renderer == 'funnel' && this.spec.series.length < 2) return [];

        return this.spec.series.map((series, index) => ({label: series.label, color: series.color ?? this.palette[index % this.palette.length]}));
    }

    /**
     * the entries of a legend below or above the chart split into the rows they fit in
     * @param entries
     * @param width
     */
    private legendRows(entries: {label: string, color: string}[], width: number): {label: string, color: string, width: number}[][] {
        const rows: {label: string, color: string, width: number}[][] = [[]];
        let used = 0;

        entries.forEach(entry => {
            const entryWidth = SPICE_CHART_SVG.LEGEND_SWATCH + 4 + entry.label.length * SPICE_CHART_SVG.LEGEND_CHAR_WIDTH + SPICE_CHART_SVG.LEGEND_GAP;
            if (used + entryWidth > width && rows[rows.length - 1].length > 0) {
                rows.push([]);
                used = 0;
            }
            rows[rows.length - 1].push({...entry, width: entryWidth});
            used += entryWidth;
        });

        return rows;
    }

    /**
     * the markup of the legend, centered rows below or above the chart, a column on its left or right
     * @param entries
     * @param position
     * @param box the box the chart is drawn in
     * @param width the width the legend may take
     */
    private legend(entries: {label: string, color: string}[], position: string, box: {x: number, y: number, width: number, height: number}, width: number): string {
        if (entries.length == 0) return '';

        const s = SPICE_CHART_SVG;
        const entry = (x: number, y: number, item: {label: string, color: string}, maxChars?: number) =>
            this.element('rect', {x, y: y - s.LEGEND_SWATCH / 2, width: s.LEGEND_SWATCH, height: s.LEGEND_SWATCH, rx: 2, fill: item.color})
            + this.text(x + s.LEGEND_SWATCH + 4, y, maxChars && item.label.length > maxChars ? `${item.label.slice(0, Math.max(maxChars - 1, 1))}…` : item.label, {'dominant-baseline': 'middle', 'font-size': s.LEGEND_FONT_SIZE, fill: '#444444'});

        if (position == 'left' || position == 'right') {
            const x = position == 'right' ? box.x + box.width + 8 : 8;
            const maxChars = Math.floor((width - s.LEGEND_SWATCH - 16) / s.LEGEND_CHAR_WIDTH);
            const top = box.y + Math.max((box.height - entries.length * s.LEGEND_ROW_HEIGHT) / 2, 0) + s.LEGEND_ROW_HEIGHT / 2;

            return entries.map((item, index) => entry(x, top + index * s.LEGEND_ROW_HEIGHT, item, maxChars)).join('');
        }

        const rows = this.legendRows(entries, width);
        const start = position == 'top' ? box.y - rows.length * s.LEGEND_ROW_HEIGHT - 4 : box.y + box.height + 4;

        return rows.map((row, rowIndex) => {
            const rowWidth = row.reduce((sum, item) => sum + item.width, 0) - s.LEGEND_GAP;
            let x = Math.max((width - rowWidth) / 2, 0);

            return row.map(item => {
                const markup = entry(x, start + rowIndex * s.LEGEND_ROW_HEIGHT + s.LEGEND_ROW_HEIGHT / 2, item);
                x += item.width;
                return markup;
            }).join('');
        }).join('');
    }

    /**
     * a line between two points in the given color
     * @param x1
     * @param y1
     * @param x2
     * @param y2
     * @param color
     */
    private line(x1: number, y1: number, x2: number, y2: number, color: string): string {
        return this.element('line', {x1, y1, x2, y2, stroke: color, 'stroke-width': 1});
    }

    /**
     * a text at the given point
     * @param x
     * @param y
     * @param content
     * @param attributes
     */
    private text(x: number, y: number, content: string, attributes: {[name: string]: string | number}): string {
        if (!content) return '';

        return `<text${this.attributes({x, y, ...attributes})}>${this.escape(content)}</text>`;
    }

    /**
     * an empty svg element with the given attributes, attributes without a value are left out
     * @param name
     * @param attributes
     */
    private element(name: string, attributes: {[name: string]: string | number | undefined}): string {
        return `<${name}${this.attributes(attributes)}/>`;
    }

    /**
     * the attributes of an element, numbers rounded to two decimals and the css variables of the frontend colors resolved to their fallback color
     * @param attributes
     */
    private attributes(attributes: {[name: string]: string | number | undefined}): string {
        return Object.entries(attributes)
            .filter(([, value]) => value !== undefined && value !== null && value !== '')
            .map(([name, value]) => ` ${name}="${typeof value == 'number' ? this.number(value) : this.escape(this.plainColor(value))}"`)
            .join('');
    }

    /**
     * a color without the css variable the frontend wraps it in, the fallback color of the variable
     * @param value
     */
    private plainColor(value: string): string {
        return value.replace(/var\(--[\w-]+,\s*([^)]+)\)/g, '$1').trim();
    }

    /**
     * a number rounded to two decimals without trailing zeros
     * @param value
     */
    private number(value: number): string {
        return isFinite(value) ? String(Math.round(value * 100) / 100) : '0';
    }

    /**
     * a text with the characters that have a meaning in xml escaped
     * @param value
     */
    private escape(value: string): string {
        return String(value).replace(/&/g, '&amp;').replace(/</g, '&lt;').replace(/>/g, '&gt;').replace(/"/g, '&quot;');
    }
}
