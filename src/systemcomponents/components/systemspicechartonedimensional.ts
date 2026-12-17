/**
 * @module SystemComponents
 */
import {ChangeDetectionStrategy, Component, computed, contentChildren, effect, inject, input, model, output, signal, untracked} from '@angular/core';
import {language} from "../../services/language.service";
import {SizeChangeI, SpiceChartItemI, SpiceChartValueLabelI, SpiceChartScaleI, SpiceChartLegendLayoutI, SpiceChartLegendPosition, SpiceChartSelectMode, SpiceChartTypeOneDimensional, SpiceChartWaterfall} from "../interfaces/systemcomponents.interfaces";
import {SystemAnimationService} from "../services/systemanimation.service";
import {SystemChartColorsService} from "../services/systemchartcolors.service";
import {SystemSpiceChartGeometryService} from "../services/systemspicechartgeometry.service";
import {SystemSpiceChartFormatService} from "../services/systemspicechartformat.service";
import {SystemChartDataRow} from "./systemchartdatarow";
import {isCircularSpiceChart, SPICE_CHART_ONE_DIMENSIONAL, SpiceChartOneDimensionalLayout} from "../../include/spicecharts/spicechartonedimensional";

/**
 * renders one series of values passed in as system-chart-data-row children as a native svg chart, 'Column' draws vertical and 'Bar' horizontal bars
 */
@Component({
    selector: 'system-spice-chart-onedimensional',
    templateUrl: '../templates/systemspicechartonedimensional.html',
    providers: [SystemAnimationService],
    changeDetection: ChangeDetectionStrategy.OnPush,
    host: {
        style: 'display:block;height:100%'
    },
    standalone: false
})
export class SystemSpiceChartOneDimensional {

    /**
     * the type of chart the values are rendered as
     */
    public chartType = input<SpiceChartTypeOneDimensional>('Line');
    /**
     * the colors the values are rendered in, replacing the default palette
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
     * the currency the values are in, written in front of them with its symbol
     */
    public currencyId = input<string>();
    /**
     * set to true or false to render the chart with or without the legend, by default only pie and doughnut charts have one
     */
    public showLegend = input<boolean>();
    /**
     * set to true to write every value into the chart, on its bar, point or slice, once the values are drawn in full
     */
    public showValues = input<boolean>(false);
    /**
     * set to true to write the values drawn into the chart shortened to thousands, millions and billions with the postfixes of the language, tooltips keep the full value
     */
    public shortValues = input<boolean>(false);
    /**
     * the side the legend is rendered on
     */
    public legendPosition = input<SpiceChartLegendPosition>('bottom');
    /**
     * an optional padding around the chart
     */
    public padding = input<'none' | 'xx-small' | 'x-small' | 'small' | 'medium'>('small');
    /**
     * set to true to connect the points of a line chart with a spline instead of straight segments
     */
    public smooth = input<boolean>(false);
    /**
     * draws a column, bar or line chart as a waterfall growing from the bottom or falling from the top, every value starting at the end of the one before
     */
    public waterfall = input<SpiceChartWaterfall>('none');
    /**
     * the milliseconds the values take to grow from the zero line to their value, zero renders them without animation
     */
    public animationDuration = input<number>(1000);
    /**
     * the milliseconds the values written into the chart take to fade in once the chart is drawn in full
     */
    public valueFadeDuration = input<number>(400);
    /**
     * set to 'single' or 'multiple' to let the user select values by clicking them
     */
    public selectMode = input<SpiceChartSelectMode>('none');
    /**
     * true while the values are loaded: the placeholder values are drawn in shades of grey and the legend shows stencils; once it turns false the values take their colors and grow out of the placeholders to their size
     */
    public loading = input<boolean>(false);
    /**
     * the placeholder values drawn while loading, as relative sizes, random ones of their own for every chart when not set
     */
    public loadingValues = input<number[]>();
    /**
     * the number of placeholder values drawn while loading when it is known beforehand, a random number when not set
     */
    public loadingCount = input<number>();

    /**
     * the indexes of the selected values, two way bound so a caller can preselect and follow the selection
     */
    public selected = model<number[]>([]);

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
     * the indexes of the values the user hid by clicking their legend entry, drawn as nothing until clicked again
     */
    public hiddenIndexes = signal<number[]>([]);

    /**
     * the measures the chart is drawn with
     */
    public readonly constants = SPICE_CHART_ONE_DIMENSIONAL;

    /**
     * the language service resolving the labels of the data rows
     */
    private language = inject(language);

    /**
     * the service serving the colors configured for the charts
     */
    private chartColors = inject(SystemChartColorsService);

    /**
     * the animation growing the values to their value
     */
    private animation = inject(SystemAnimationService);

    /**
     * the animation fading in the values written into the chart
     */
    private valueFade = new SystemAnimationService();

    /**
     * true once the values are drawn in full and are to be written into the chart
     */
    public areValuesShown = computed<boolean>(() => this.showValues() && !this.loading() && this.animation.progress() >= 1);

    /**
     * the opacity the values written into the chart are rendered with while they fade in
     */
    public valueLabelOpacity = computed<number>(() => this.valueFade.progress());

    /**
     * the scale, tick and line geometry the spice charts share
     */
    private geometry = inject(SystemSpiceChartGeometryService);

    /**
     * formats values and ticks the way spice displays numbers
     */
    private format = inject(SystemSpiceChartFormatService);

    /**
     * the chart type and the values the running animation was started for
     */
    private animatedType: SpiceChartTypeOneDimensional;

    /**
     * the chart type and the values the running animation was started for
     */
    private animatedState: string;

    /**
     * the values the running animation grows to, by label
     */
    private animatedValues: {[label: string]: number} = {};

    /**
     * the values the running animation grows out of, by label, a value without an entry grows out of the zero line
     */
    private previousValues = signal<{[label: string]: number}>({});

    /**
     * the random placeholder values drawn while loading when none are set
     */
    private randomLoadingValues = computed<number[]>(() => this.geometry.randomPlaceholderValues(this.loadingCount() ?? 3, this.loadingCount() ?? 6));

    /**
     * the values the chart showed last, a reload draws them as placeholders instead of starting over from random ones
     */
    private reloadValues = signal<number[]>(undefined);

    /**
     * the share of the circle a pie or doughnut leaving its placeholders starts from, the placeholders may not have swept the full circle yet
     */
    private startSweep = signal<number>(1);

    /**
     * the placeholder values drawn last while loading, the real values grow out of them in their order
     */
    private loadingState: number[];

    constructor() {
        // the values written into the chart fade in whenever they appear
        effect(() => {
            if (this.areValuesShown()) untracked(() => this.valueFade.start(this.valueFadeDuration()));
        });

        // a chart drawn for the first time or as another type grows up from the zero line, on new data only the values that really changed move, each out of the value drawn for it before
        effect(() => {
            const type = this.chartType();
            const items = this.items();
            const shownValues = this.shownValues();
            const state = `${type}|${this.waterfall()}|${items.map((item, index) => `${item.label}:${shownValues[index]}`).join('|')}`;

            untracked(() => {
                if (state == this.animatedState) return;

                // loaded values that have not all arrived yet are waited for, so they grow out of the placeholders instead of the zero line
                if (this.loadingState && !this.loading() && !(items.length > 0 && items.every((item, index) => isFinite(shownValues[index])))) return;

                const values: {[label: string]: number} = {};

                // a value that is not a number yet belongs to a data row whose inputs have not been applied, it is left out so that it grows out of the zero line
                items.forEach((item, index) => {
                    if (isFinite(shownValues[index])) values[item.label] = shownValues[index];
                });

                // a reload draws the values shown before as placeholders right where they are, they only turn grey
                const isReloading = this.loading() && !!this.reloadValues() && !this.loadingState;
                // placeholders that had not grown in full when the values arrived keep growing from where they are
                const isLeavingPlaceholders = type == this.animatedType && !!this.loadingState && !this.loading();
                const startGrowth = isLeavingPlaceholders ? this.animation.progress() : 1;
                this.startSweep.set(isLeavingPlaceholders && isCircularSpiceChart(type) ? startGrowth : 1);
                this.previousValues.set(type != this.animatedType ? {} : isReloading ? values : isLeavingPlaceholders ? this.growOutOfPlaceholders(items, values, isCircularSpiceChart(type) ? 1 : startGrowth) : this.animatedValues);
                this.loadingState = this.loading() ? items.map(item => item.value) : undefined;
                this.animatedValues = values;
                this.animatedState = state;
                this.animatedType = type;
                if (!this.loading() && items.length > 0) this.reloadValues.set(items.map(item => item.value));
                this.animation.start(this.animationDuration());
            });
        });

        // other values are shown again in full
        effect(() => {
            this.rows();
            untracked(() => this.hiddenIndexes.set([]));
        });
    }

    /**
     * the geometry of the chart laid out from the values, the settings, the size and the progress of the animation
     */
    public layout = computed<SpiceChartOneDimensionalLayout>(() => {
        // a changed number format of the user lays the chart out anew
        this.format.version();

        return new SpiceChartOneDimensionalLayout({
            chartType: this.chartType(),
            items: this.items(),
            shownValues: this.shownValues(),
            hiddenIndexes: this.hiddenIndexes(),
            previousValues: this.previousValues(),
            unit: this.unit(),
            precision: this.precision(),
            currencyId: this.currencyId(),
            showValues: this.showValues(),
            hidesValues: !this.areValuesShown(),
            shortValues: this.shortValues(),
            smooth: this.smooth(),
            waterfall: this.waterfall(),
            // like the highcharts a pie or doughnut without legend writes the names beside its slices
            outsideLabels: this.showLegend() === false && !this.loading(),
            size: this.size(),
            progress: this.animation.progress(),
            startSweep: this.startSweep(),
            formatter: this.format
        });
    });

    /**
     * the colors the values are rendered in, the ones passed by the caller, otherwise the ones configured for the charts
     */
    public palette = computed<string[]>(() => this.colors()?.length > 0 ? this.colors() : this.chartColors.colors());

    /**
     * the values to be rendered, together with their label and color, one color per value for slices and for callers passing more than one color, otherwise one color for the whole series
     */
    public items = computed<SpiceChartItemI[]>(() => {
        if (this.loading()) {
            const loadingColors = this.chartColors.LOADING_COLORS;
            return (this.loadingValues() ?? this.reloadValues() ?? this.randomLoadingValues()).map((value, index) => ({label: `loading${index}`, value, color: loadingColors[index % loadingColors.length]}));
        }

        const palette = this.palette();
        const perValue = isCircularSpiceChart(this.chartType()) || this.colors()?.length > 1;

        return this.rows().map((row, index) => ({
            label: this.language.getLabel(row.label()),
            value: Number(row.value()),
            color: row.color() ?? palette[perValue ? index % palette.length : 0]
        }));
    });

    /**
     * the values as they are drawn, zero for the values the user hid
     */
    public shownValues = computed<number[]>(() => this.items().map((item, index) => this.hiddenIndexes().includes(index) ? 0 : item.value));

    /**
     * the entries of the legend, one per value, with whether the user hid it
     */
    public legendEntries = computed<(SpiceChartItemI & {hidden: boolean})[]>(() => this.items().map((item, index) => ({...item, hidden: this.hiddenIndexes().includes(index)})));

    /**
     * the widths in rem of the stencils the legend shows while loading, longer for the larger placeholder values
     */
    public legendStencilWidths = computed<number[]>(() => {
        const largest = this.items().reduce((max, item) => Math.max(max, Math.abs(item.value)), 0);

        return this.items().map(item => 2 + (largest > 0 ? 3 * Math.abs(item.value) / largest : 0));
    });

    /**
     * true when a click on a legend entry hides its value: not for a selectable chart, whose legend selects, and not for a line, which would drop to zero
     */
    public canHideValues = computed<boolean>(() => this.selectMode() == 'none' && this.chartType() != 'Line');

    /**
     * true when the legend below the chart is rendered
     */
    public hasLegend = computed<boolean>(() => this.showLegend() ?? this.layout().isCircular);

    /**
     * true while at least one value is selected
     */
    public hasSelection = computed<boolean>(() => this.selected()?.length > 0);

    /**
     * the padding class for the container
     */
    public paddingClass = computed<string>(() => `slds-p-around_${this.padding()}`);

    /**
     * the classes and the width laying out the chart and its legend for the position of the legend
     */
    public legendLayout = computed<SpiceChartLegendLayoutI>(() => this.geometry.legendLayout(this.legendPosition(), this.constants.LEGEND_WIDTH));

    /**
     * the tooltip of the value the pointer is currently on
     */
    public tooltip = computed<{x: number, y: number, width: number, text: string}>(() => {
        if (this.loading()) return undefined;
        const item = this.items()[this.hoveredIndex()];

        if (!item) return undefined;

        const text = `${item.label}: ${this.formatValue(item.value)}`;
        const width = text.length * this.constants.CHAR_WIDTH + 12;
        const anchor = this.tooltipAnchor();

        return {text, width, x: Math.min(Math.max(anchor.x - width / 2, 0), Math.max(this.size().width - width, 0)), y: Math.max(anchor.y - this.constants.TOOLTIP_HEIGHT - 6, 0)};
    });

    /**
     * takes the size of the box the chart is drawn in
     * @param event
     */
    public onSizeChange(event: SizeChangeI): void {
        this.size.set({width: event.rect.width, height: event.rect.height});
    }

    /**
     * the value as spice displays numbers, with its currency and unit, as rendered in tooltips, legends and value labels
     * @param value
     */
    public formatValue(value: number): string {
        return this.layout().formatValue(value);
    }

    /**
     * true when the value with the given index is part of the selection
     * @param index
     */
    public isSelected(index: number): boolean {
        return !!this.selected()?.includes(index);
    }

    /**
     * the opacity the value with the given index is rendered with, values outside the selection and values next to the hovered one are dimmed
     * @param index
     */
    public valueOpacity(index: number): number {
        if (this.hoveredIndex() == index) return 1;
        if (this.hasSelection()) return this.isSelected(index) ? 1 : this.constants.UNSELECTED_OPACITY;

        return this.hoveredIndex() != undefined ? this.constants.HOVER_OPACITY : 1;
    }

    /**
     * takes the click on a legend entry: hides its value or shows it again where values can be hidden, otherwise it acts as a click on the value
     * @param index
     */
    public onLegendClick(index: number): void {
        if (this.loading()) return;
        if (!this.canHideValues()) {
            this.onValueClick(index);
            return;
        }

        this.hiddenIndexes.update(hidden => hidden.includes(index) ? hidden.filter(entry => entry != index) : [...hidden, index]);
        this.hoveredIndex.set(undefined);
    }

    /**
     * takes the click on a value, adding it to or removing it from the selection as long as the chart is selectable
     * @param index
     */
    public onValueClick(index: number): void {
        if (this.loading()) return;
        switch (this.selectMode()) {
            case 'single':
                this.selected.set(this.isSelected(index) ? [] : [index]);
                break;
            case 'multiple':
                this.selected.set(this.isSelected(index) ? this.selected().filter(entry => entry != index) : [...this.selected(), index]);
                break;
        }

        this.valueClick$.emit(index);
    }

    /**
     * the values the real ones grow out of once loaded: the placeholder at the same position scaled to the total of the real values and to how far it had grown, nothing for a value without placeholder
     * @param items
     * @param values the real values by label
     * @param growth how far the placeholders had grown, from zero to one
     */
    private growOutOfPlaceholders(items: SpiceChartItemI[], values: {[label: string]: number}, growth: number): {[label: string]: number} {
        const placeholderTotal = this.loadingState.reduce((sum, value) => sum + value, 0);
        const total = Object.values(values).reduce((sum, value) => sum + value, 0);
        const start: {[label: string]: number} = {};

        items.forEach((item, index) => {
            if (index < this.loadingState.length && placeholderTotal > 0) start[item.label] = this.loadingState[index] / placeholderTotal * total * growth;
        });

        return start;
    }

    /**
     * the point the tooltip of the currently hovered value points at
     */
    private tooltipAnchor = computed<{x: number, y: number}>(() => {
        const index = this.hoveredIndex();

        if (this.layout().isCircular) return {x: this.layout().circle.x, y: this.layout().circle.y - this.layout().circle.radius / 2};
        if (this.chartType() == 'Line') return {x: this.layout().points[index].x, y: this.layout().points[index].y};

        const rectangle = this.layout().rectangles.find(entry => entry.index == index);

        return this.chartType() == 'Bar'
            ? {x: rectangle.x + rectangle.width, y: rectangle.y + rectangle.height / 2}
            : {x: rectangle.x + rectangle.width / 2, y: rectangle.y};
    });
}
