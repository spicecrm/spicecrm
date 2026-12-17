/**
 * @module SystemComponents
 */
import {Component, computed, contentChildren, effect, inject, input, output, signal, untracked} from '@angular/core';
import {language} from '../../services/language.service';
import {SizeChangeI, SpiceChartItemI, SpiceChartLegendLayoutI, SpiceChartLegendPosition, SpiceChartTypeMultipleValues} from '../interfaces/systemcomponents.interfaces';
import {SystemAnimationService} from '../services/systemanimation.service';
import {SystemChartColorsService} from '../services/systemchartcolors.service';
import {SystemSpiceChartFormatService} from '../services/systemspicechartformat.service';
import {SystemSpiceChartGeometryService} from '../services/systemspicechartgeometry.service';
import {SystemChartDataRow} from './systemchartdatarow';

/**
 * renders several values passed in as system-chart-data-row children as a native svg chart: a doughnut of one ring per value nested into each other, or bars and columns side by side or stacked into one
 */
@Component({
    selector: 'system-chart-multiple-values',
    templateUrl: '../templates/systemchartmultiplevalues.html',
    providers: [SystemAnimationService],
    standalone: false
})
export class SystemChartMultipleValues {

    /**
     * the type of chart the values are rendered as
     */
    public chartType = input<SpiceChartTypeMultipleValues>('Doughnut');
    /**
     * set to true to stack the bars or columns of all values into one, the doughnuts always draw one ring per value
     */
    public stacked = input<boolean>(false);
    /**
     * the colors the values are rendered in, replacing the colors configured for the charts
     */
    public colors = input<string[]>();
    /**
     * the unit rendered behind every value
     */
    public unit = input<string>('');
    /**
     * the number of decimals the values are rounded to
     */
    public precision = input<number>(0);
    /**
     * renders a value as text in tooltips and the legend instead of the precision and the unit, e.g. minutes as h:mm
     */
    public valueFormatter = input<(value: number) => string>();
    /**
     * set to false to render the chart without the legend
     */
    public showLegend = input<boolean>(true);
    /**
     * the side the legend is rendered on
     */
    public legendPosition = input<SpiceChartLegendPosition>('bottom');
    /**
     * an optional padding around the chart
     */
    public padding = input<'none' | 'xx-small' | 'x-small' | 'small' | 'medium'>('small');
    /**
     * the milliseconds the values take to grow to their value, zero renders them without animation
     */
    public animationDuration = input<number>(1000);
    /**
     * set to true while the values are loaded, the chart then draws placeholders in the loading colors
     */
    public loading = input<boolean>(false);
    /**
     * the number of placeholder values drawn while loading
     */
    public loadingCount = input<number>(3);

    /**
     * emits the index of the value that has been clicked
     */
    public valueClick$ = output<number>();

    /**
     * the data rows holding the values to be rendered
     */
    public rows = contentChildren(SystemChartDataRow, {descendants: true});

    /**
     * the size of the box the chart is drawn in
     */
    public size = signal<{width: number, height: number}>({width: 0, height: 0});

    /**
     * the index of the value the pointer is currently on
     */
    public hoveredIndex = signal<number>(undefined);

    /**
     * the space kept free around the drawing
     */
    public readonly MARGIN = 8;
    /**
     * the font size of all labels
     */
    public readonly FONT_SIZE = 11;
    /**
     * the width one character of a label takes, used to reserve space for it
     */
    public readonly CHAR_WIDTH = 6;
    /**
     * the space below the columns holding their labels
     */
    public readonly LABEL_HEIGHT = 20;
    /**
     * the share of a band that stays empty between two bars
     */
    public readonly BAND_PADDING = 0.35;
    /**
     * the thickness of a stacked bar or column
     */
    public readonly STACK_THICKNESS = 28;
    /**
     * the share of the radius the innermost ring of the doughnut leaves empty
     */
    public readonly DOUGHNUT_HOLE = 0.3;
    /**
     * the gap between two rings of the doughnut
     */
    public readonly RING_GAP = 3;
    /**
     * the thickest a ring of the doughnut is drawn
     */
    public readonly MAX_RING_WIDTH = 18;
    /**
     * the angle the rings of each doughnut type span, the ones short of a full circle open at the bottom
     */
    public readonly RING_ANGLES: {[chartType: string]: number} = {Doughnut: 360, Doughnut270: 270, Doughnut180: 180};
    /**
     * the height of the tooltip
     */
    public readonly TOOLTIP_HEIGHT = 20;
    /**
     * the height the drawing keeps in a container that does not give it one
     */
    public readonly MIN_PLOT_HEIGHT = 120;
    /**
     * the share of the width a legend rendered on the right takes
     */
    public readonly LEGEND_WIDTH = 45;
    /**
     * the opacity the values that are not hovered are rendered with
     */
    public readonly HOVER_OPACITY = 0.5;

    /**
     * the language service resolving the labels of the data rows
     */
    private language = inject(language);

    /**
     * the service serving the colors configured for the charts
     */
    private chartColors = inject(SystemChartColorsService);

    /**
     * the legend layout the spice charts share
     */
    private geometry = inject(SystemSpiceChartGeometryService);

    /**
     * formats the values the way spice displays numbers
     */
    private format = inject(SystemSpiceChartFormatService);

    /**
     * the animation growing the values to their value
     */
    private animation = inject(SystemAnimationService);

    /**
     * the chart type and the values the running animation was started for
     */
    private animatedState: string;

    /**
     * the shares of the placeholder values drawn while loading, descending from the largest, picked once per chart
     */
    private placeholderShares: number[] = Array.from({length: 12}, (value, index) => 1 - index * (0.15 + Math.random() * 0.1));

    constructor() {
        // a chart drawn for the first time, as another type or with other values grows to its values again
        effect(() => {
            const state = `${this.chartType()}|${this.stacked()}|${this.items().map(item => `${item.label}:${item.value}`).join('|')}`;

            untracked(() => {
                if (state == this.animatedState) return;

                this.animatedState = state;
                this.animation.start(this.animationDuration());
            });
        });
    }

    /**
     * the colors the values are rendered in, the ones passed by the caller, otherwise the ones configured for the charts
     */
    public palette = computed<string[]>(() => this.colors()?.length > 0 ? this.colors() : this.chartColors.colors());

    /**
     * the values to be rendered with their label and their color, a data row naming no color takes the next color of the palette
     */
    public items = computed<SpiceChartItemI[]>(() => {
        if (this.loading()) return this.placeholderItems();

        const palette = this.palette();

        return this.rows().map((row, index) => ({
            label: this.language.getLabel(row.label()),
            value: Math.max(Number(row.value()) || 0, 0),
            color: row.color() ?? palette[index % palette.length]
        }));
    });

    /**
     * the placeholder values drawn while loading, in the loading colors and without a label
     */
    private placeholderItems = computed<SpiceChartItemI[]>(() => {
        const loadingColors = this.chartColors.LOADING_COLORS;
        return Array.from({length: Math.max(this.loadingCount(), 1)}, (value, index) => ({
            label: '',
            value: Math.max(this.placeholderShares[index % this.placeholderShares.length], 0.1),
            color: loadingColors[index % loadingColors.length]
        }));
    });

    /**
     * the value the drawing is scaled to: the sum of all values when they are stacked, otherwise the largest one
     */
    public scaleMax = computed<number>(() => {
        const values = this.items().map(item => item.value);
        const max = this.isStacked() ? values.reduce((sum, value) => sum + value, 0) : Math.max(0, ...values);

        return max || 1;
    });

    /**
     * true when the bars or columns are stacked into one
     */
    public isStacked = computed<boolean>(() => this.stacked() && !this.isDoughnut());

    /**
     * true for the chart types drawn as nested rings
     */
    public isDoughnut = computed<boolean>(() => !!this.RING_ANGLES[this.chartType()]);

    /**
     * the padding class for the container
     */
    public paddingClass = computed<string>(() => `slds-p-around_${this.padding()}`);

    /**
     * the classes and the width laying out the chart and its legend for the position of the legend
     */
    public legendLayout = computed<SpiceChartLegendLayoutI>(() => this.geometry.legendLayout(this.legendPosition(), this.LEGEND_WIDTH));

    /**
     * the viewbox of the svg, mapping one unit of the coordinate system to one pixel
     */
    public viewBox = computed<string>(() => `0 0 ${this.size().width} ${this.size().height}`);

    /**
     * the values with their label and color as rendered in the legend, the value as text
     */
    public legendItems = computed<{label: string, color: string, text: string}[]>(() =>
        this.items().map(item => ({label: item.label, color: item.color, text: this.formatValue(item.value)}))
    );

    /**
     * the rings of the doughnut, the first value outermost, each drawn as an arc of the share its value has of the largest one, over the whole circle or over 270 or 180 degrees open at the bottom
     */
    public rings = computed<{index: number, cx: number, cy: number, radius: number, width: number, circumference: number, track: string, dash: string, rotation: string, color: string}[]>(() => {
        const {width, height} = this.size();
        const angle = this.RING_ANGLES[this.chartType()] ?? 360;
        const isHalf = angle <= 180;
        // a half ring only needs the upper half of its circle, so it may be as high as the box and sits on its bottom
        const outer = Math.max(isHalf ? Math.min(width / 2, height - this.MARGIN) - this.MARGIN : Math.min(width, height) / 2 - this.MARGIN, 0);
        const cx = width / 2;
        const cy = isHalf ? (height + outer) / 2 : height / 2;
        const count = Math.max(this.items().length, 1);
        const ringWidth = Math.max(Math.min(this.MAX_RING_WIDTH, (outer * (1 - this.DOUGHNUT_HOLE)) / count - this.RING_GAP), 2);
        const progress = this.animation.progress();
        const span = angle / 360;
        // an svg circle starts at three o'clock, a full ring is turned to start at twelve, an open one to leave its gap centered at six
        const startAngle = angle == 360 ? -90 : 90 + (360 - angle) / 2;

        return this.items().map((item, index) => {
            const radius = Math.max(outer - index * (ringWidth + this.RING_GAP) - ringWidth / 2, 0);
            const circumference = 2 * Math.PI * radius;
            const length = circumference * span * item.value / this.scaleMax() * progress;

            return {
                index, cx, cy, radius, width: ringWidth, circumference,
                track: `${(circumference * span).toFixed(2)} ${circumference.toFixed(2)}`,
                dash: `${length.toFixed(2)} ${circumference.toFixed(2)}`,
                rotation: `rotate(${startAngle} ${cx} ${cy})`,
                color: item.color
            };
        });
    });

    /**
     * the rectangles of a bar or column chart, one band per value side by side or one band of segments when stacked
     */
    public rectangles = computed<{index: number, x: number, y: number, width: number, height: number, color: string}[]>(() => {
        const {width, height} = this.size();
        const isBar = this.chartType() == 'Bar';
        const labelSpace = isBar ? (this.isStacked() ? 0 : this.labelWidth()) : (this.isStacked() ? 0 : this.LABEL_HEIGHT);
        const length = Math.max((isBar ? width : height) - 2 * this.MARGIN - labelSpace, 0);
        const across = Math.max((isBar ? height : width) - 2 * this.MARGIN, 0);
        const progress = this.animation.progress();
        const items = this.items();

        if (this.isStacked()) {
            const thickness = Math.min(this.STACK_THICKNESS, across);
            const start = this.MARGIN + (across - thickness) / 2;
            let offset = 0;

            return items.map((item, index) => {
                const size = length * item.value / this.scaleMax() * progress;
                const rectangle = isBar
                    ? {index, x: this.MARGIN + offset, y: start, width: size, height: thickness, color: item.color}
                    : {index, x: start, y: height - this.MARGIN - offset - size, width: thickness, height: size, color: item.color};
                offset += size;

                return rectangle;
            });
        }

        const band = across / Math.max(items.length, 1);
        const thickness = band * (1 - this.BAND_PADDING);

        return items.map((item, index) => {
            const size = length * item.value / this.scaleMax() * progress;
            const bandStart = this.MARGIN + index * band + (band - thickness) / 2;

            return isBar
                ? {index, x: this.MARGIN + labelSpace, y: bandStart, width: size, height: thickness, color: item.color}
                : {index, x: bandStart, y: height - this.MARGIN - labelSpace - size, width: thickness, height: size, color: item.color};
        });
    });

    /**
     * the labels of the values next to their bar or below their column, none when the values are stacked into one
     */
    public categoryLabels = computed<{x: number, y: number, anchor: string, label: string}[]>(() => {
        if (this.isStacked() || this.isDoughnut()) return [];

        const isBar = this.chartType() == 'Bar';

        return this.rectangles().map(rectangle => isBar
            ? {x: rectangle.x - 6, y: rectangle.y + rectangle.height / 2, anchor: 'end', label: this.items()[rectangle.index].label}
            : {x: rectangle.x + rectangle.width / 2, y: this.size().height - this.MARGIN - this.LABEL_HEIGHT / 2 + this.FONT_SIZE / 2, anchor: 'middle', label: this.items()[rectangle.index].label});
    });

    /**
     * the tooltip of the value the pointer is currently on
     */
    public tooltip = computed<{x: number, y: number, width: number, text: string}>(() => {
        const item = this.items()[this.hoveredIndex()];

        if (!item || this.loading()) return undefined;

        const text = `${item.label}: ${this.formatValue(item.value)}`;
        const width = text.length * this.CHAR_WIDTH + 12;
        const anchor = this.tooltipAnchor();

        return {text, width, x: Math.min(Math.max(anchor.x - width / 2, 0), Math.max(this.size().width - width, 0)), y: Math.max(anchor.y - this.TOOLTIP_HEIGHT - 6, 0)};
    });

    /**
     * takes the size of the box the chart is drawn in
     * @param event
     */
    public onSizeChange(event: SizeChangeI): void {
        this.size.set({width: event.rect.width, height: event.rect.height});
    }

    /**
     * the value as rendered in tooltips and the legend, through the formatter when one is passed, otherwise with its precision and unit
     * @param value
     */
    public formatValue(value: number): string {
        const formatter = this.valueFormatter();

        return formatter ? formatter(value) : this.format.formatValue(value, this.precision(), undefined, this.unit());
    }

    /**
     * the opacity the value with the given index is rendered with, the values next to the hovered one are dimmed
     * @param index
     */
    public valueOpacity(index: number): number {
        return this.hoveredIndex() == undefined || this.hoveredIndex() == index ? 1 : this.HOVER_OPACITY;
    }

    /**
     * takes the click on a value
     * @param index
     */
    public onValueClick(index: number): void {
        this.valueClick$.emit(index);
    }

    /**
     * the space the labels of a bar chart need on the left of the bars
     */
    private labelWidth = computed<number>(() => {
        const longest = this.items().reduce((max, item) => Math.max(max, item.label?.length ?? 0), 0);

        return Math.min(longest * this.CHAR_WIDTH + 12, this.size().width / 2);
    });

    /**
     * the point the tooltip of the currently hovered value points at
     */
    private tooltipAnchor = computed<{x: number, y: number}>(() => {
        const index = this.hoveredIndex();

        if (this.isDoughnut()) {
            const ring = this.rings()[index];

            return {x: ring.cx, y: ring.cy - ring.radius};
        }

        const rectangle = this.rectangles()[index];

        return {x: rectangle.x + rectangle.width / 2, y: rectangle.y};
    });
}
