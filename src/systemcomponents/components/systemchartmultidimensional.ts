/**
 * @module SystemComponents
 */
import {Component, computed, contentChildren, effect, inject, input, output, signal, untracked} from '@angular/core';
import {language} from '../../services/language.service';
import {modelutilities} from '../../services/modelutilities.service';
import {SizeChangeI, SpiceChartAxis, SpiceChartColumnI, SpiceChartLayerI, SpiceChartLineI, SpiceChartRectangleI, SpiceChartWedgeI, SpiceChartSeriesPlotType, SpiceChartLegendLayoutI, SpiceChartLegendPosition, SpiceChartScaleI, SpiceChartSelectedValueI, SpiceChartSeriesI, SpiceChartStacking, SpiceChartTypeMultiDimensional, SpiceChartValueLabelI, SpiceChartWaterfall, SpiceChartMorphI, SpiceChartMultiDimensionalDataI} from '../interfaces/systemcomponents.interfaces';
import {SystemAnimationService} from '../services/systemanimation.service';
import {SystemChartColorsService} from '../services/systemchartcolors.service';
import {SystemSpiceChartGeometryService} from '../services/systemspicechartgeometry.service';
import {SystemSpiceChartFormatService} from '../services/systemspicechartformat.service';
import {SystemChartDataColumn} from './systemchartdatacolumn';
import {SPICE_CHART_MULTI_DIMENSIONAL, SpiceChartMultiDimensionalLayout} from '../../include/spicecharts/spicechartmultidimensional';

/**
 * renders several series over the categories passed in as system-chart-data-column children as a native svg chart: bars, columns, lines and areas side by side, stacked or stacked to 100 percent, or one doughnut ring per category split into its series
 */
@Component({
    selector: 'system-chart-multi-dimensional',
    templateUrl: '../templates/systemchartmultidimensional.html',
    providers: [SystemAnimationService],
    host: {
        style: 'display:block;height:100%'
    },
    standalone: false
})
export class SystemChartMultiDimensional {

    /**
     * the type of chart the series are rendered as
     */
    public chartType = input<SpiceChartTypeMultiDimensional>('Column');
    /**
     * the series, a value of a category belongs to the series whose label its data row carries
     */
    public cols = input<SpiceChartColumnI[]>([]);
    /**
     * how the values of the series are placed in a category, a doughnut always draws one ring per series
     */
    public stacking = input<SpiceChartStacking>('none');
    /**
     * set to true to scale the value axis logarithmically in powers of ten, ignored for a doughnut and for a 100 percent stacking
     */
    public logarithmic = input<boolean>(false);
    /**
     * draws side by side columns, bars and lines as a waterfall growing from the bottom or falling from the top, every value starting at the end of the one before, ignored when stacked, polar or for a doughnut
     */
    public waterfall = input<SpiceChartWaterfall>('none');
    /**
     * set to true to draw the categories around a circle and the values as its radius, ignored for horizontal bars and doughnuts
     */
    public polar = input<boolean>(false);
    /**
     * the colors of the series by their position, replacing the colors configured for the charts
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
     * the currency the values are in, a series can bring a currency of its own
     */
    public currencyId = input<string>();
    /**
     * set to false to render the chart without the legend of the series
     */
    public showLegend = input<boolean>(true);
    /**
     * set to true to write every value into the chart: beside or above bars and points, inside stacked segments and doughnut slices, once the values are drawn in full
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
     * the milliseconds the values take to grow to their value, zero renders them without animation
     */
    public animationDuration = input<number>(1000);
    /**
     * the milliseconds the values written into the chart take to fade in once the chart is drawn in full
     */
    public valueFadeDuration = input<number>(400);
    /**
     * true while the values are loaded: the series are drawn over placeholder categories in shades of grey without labels and the legend shows stencils; once it turns false the values grow to their size
     */
    public loading = input<boolean>(false);
    /**
     * the placeholder values of every series drawn while loading, one per placeholder category, random ones of their own for every series when not set
     */
    public loadingValues = input<number[]>();
    /**
     * the number of placeholder categories drawn while loading when it is known beforehand, a random number when not set
     */
    public loadingCount = input<number>();
    /**
     * the number of placeholder series drawn while loading when it is known beforehand, one when not set
     */
    public loadingSeriesCount = input<number>();

    /**
     * emits the value the user clicked on
     */
    public valueClick$ = output<SpiceChartSelectedValueI>();

    /**
     * the categories with their values
     */
    public columns = contentChildren(SystemChartDataColumn);

    /**
     * the size of the box the chart is drawn in
     */
    public size = signal<{width: number, height: number}>({width: 0, height: 0});

    /**
     * the value the pointer is currently on
     */
    public hovered = signal<SpiceChartSelectedValueI>(undefined);

    /**
     * the series the pointer is currently on in the legend
     */
    public hoveredLegend = signal<number>(undefined);

    /**
     * the indexes of the series the user hid by clicking their legend entry, left out of the chart until clicked again
     */
    public hiddenSeries = signal<number[]>([]);

    /**
     * the measures the chart is drawn with
     */
    public readonly constants = SPICE_CHART_MULTI_DIMENSIONAL;

    /**
     * the language service resolving the labels of the series
     */
    private language = inject(language);

    /**
     * the service serving the colors configured for the charts
     */
    private chartColors = inject(SystemChartColorsService);

    /**
     * the animation growing the values out of the zero line
     */
    private animation = inject(SystemAnimationService);

    /**
     * the animation fading in the values written into the chart
     */
    private valueFade = new SystemAnimationService();

    /**
     * true once the values are drawn in full and are to be written into the chart
     */
    public areValuesShown = computed<boolean>(() => this.showValues() && !this.loading() && !this.morph() && this.animation.progress() >= 1);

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
    private animatedState: string;

    /**
     * the reference of the clip path keeping lines and areas inside the plot area, unique per chart on the page
     */
    public plotClip: string = `url(#spice-chart-plot-${inject(modelutilities).generateGuid()})`;

    /**
     * the id of the clip path keeping lines and areas inside the plot area
     */
    public plotClipId: string = this.plotClip.slice(5, -1);

    constructor() {
        // the values written into the chart fade in whenever they appear
        effect(() => {
            if (this.areValuesShown()) untracked(() => this.valueFade.start(this.valueFadeDuration()));
        });

        // the chart grows out of the zero line whenever it is drawn as another type or with other values
        effect(() => {
            const plots = this.layoutCols().map(col => `${col.plotType}:${col.axis}`).join(',');
            const state = `${this.loading()}|${this.chartType()}|${this.stacking()}|${this.waterfall()}|${plots}|${this.hiddenSeries().join(',')}|${this.series().map(series => series.values.join(',')).join('|')}`;

            untracked(() => {
                if (state == this.animatedState) return;

                this.animatedState = state;
                this.startAnimation();
            });
        });

        // the morph out of the placeholders moves on to the values once the categories are in place, and ends with the values
        effect(() => {
            if (this.animation.progress() < 1) return;

            untracked(() => {
                const morph = this.morph();
                if (morph?.phase == 'categories') {
                    this.morph.set({...morph, phase: 'scale'});
                    this.animation.start(this.animationDuration() / 2);
                } else if (morph?.phase == 'scale') {
                    this.morph.set({...morph, phase: 'values'});
                    this.animation.start(this.animationDuration());
                } else if (morph) {
                    this.morph.set(undefined);
                }
            });
        });

        // other series are shown again in full
        effect(() => {
            this.cols();
            untracked(() => this.hiddenSeries.set([]));
        });
    }

    /**
     * the geometry of the chart laid out from the series, the settings, the size and the progress of the animation
     */
    public layout = computed<SpiceChartMultiDimensionalLayout>(() => {
        // a changed number format of the user lays the chart out anew
        this.format.version();

        const data = this.layoutData();

        return new SpiceChartMultiDimensionalLayout({
            chartType: this.chartType(),
            cols: data.cols,
            categories: data.categories,
            series: data.series,
            previousValues: data.previousValues,
            categoryWeights: data.categoryWeights,
            keepsScale: this.morph()?.phase == 'values',
            interpolatesScale: this.morph()?.phase == 'scale',
            stacking: this.stacking(),
            logarithmic: this.logarithmic(),
            waterfall: this.waterfall(),
            polar: this.polar(),
            unit: this.unit(),
            precision: this.precision(),
            currencyId: this.currencyId(),
            showValues: this.showValues(),
            hidesValues: !this.areValuesShown(),
            shortValues: this.shortValues(),
            size: this.size(),
            hiddenSeries: this.hiddenSeries(),
            progress: data.progress,
            formatter: this.format
        });
    });

    /**
     * true while the chart shows placeholders: while loading and while the placeholder categories turn into the loaded ones; labels, values and tooltips are left out meanwhile
     */
    public isShowingPlaceholders = computed<boolean>(() => this.loading() || this.morph()?.phase == 'categories');

    /**
     * the morph out of the placeholders into the loaded chart while it runs: first the categories, then the size, then the values
     */
    private morph = signal<SpiceChartMorphI>(undefined);

    /**
     * true when the chart was loading when it was animated last, the loaded values then morph out of the placeholders
     */
    private wasLoading: boolean = false;

    /**
     * the placeholder series drawn last while loading
     */
    private stencilSeries: SpiceChartSeriesI[];

    /**
     * the series definitions the placeholder series were laid out with
     */
    private stencilCols: SpiceChartColumnI[];

    /**
     * the categories, series and progress the chart is laid out with: the loaded ones, or while morphing out of the placeholders the placeholder series on weighted categories first and then the loaded series moving out of the placeholder values
     */
    private layoutData = computed<SpiceChartMultiDimensionalDataI>(() => {
        const morph = this.morph();
        const progress = this.animation.progress();

        if (!morph) return {cols: this.layoutCols(), categories: this.categories(), series: this.series(), progress};

        const placeholderCount = morph.stencil[0]?.values.length ?? 0;
        const loadedCount = this.categories().length;

        if (morph.phase == 'values') {
            return {cols: this.layoutCols(), categories: this.categories(), series: this.series(), previousValues: this.morphStartValues(morph.stencil, this.series(), true), progress};
        }

        // the placeholder values keep their relations while they grow or shrink to the size of the loaded values, still in grey
        if (morph.phase == 'scale') {
            const scaled = this.morphStartValues(morph.stencil, this.series(), true);
            return {
                cols: this.layoutCols(),
                categories: this.categories(),
                series: this.series().map((series, index) => ({...series, color: morph.stencil[index % morph.stencil.length].color, values: scaled[index]})),
                previousValues: this.morphStartValues(morph.stencil, this.series(), false),
                progress
            };
        }

        // the categories only one of both has grow into place or shrink away, the shared ones keep their space
        const count = Math.max(placeholderCount, loadedCount);
        return {
            cols: morph.stencilCols,
            categories: Array(count).fill(''),
            series: morph.stencil.map(series => ({...series, values: Array.from({length: count}, (value, category) => series.values[category] ?? 0)})),
            categoryWeights: Array.from({length: count}, (value, category) => category < Math.min(placeholderCount, loadedCount) ? 1 : placeholderCount > loadedCount ? 1 - progress : progress),
            // placeholders that had not grown in full when the values arrived keep growing
            progress: morph.startGrowth + (1 - morph.startGrowth) * progress
        };
    });

    /**
     * the placeholder values mapped onto the loaded series, shared evenly by the series where they are stacked or ringed, nothing for a category without placeholder; scaled to the largest loaded value of their series or, stacked or ringed, to the largest total on their axis
     * @param stencil the placeholder series
     * @param loaded the loaded series
     * @param isScaled false for the placeholder values in their own size
     */
    private morphStartValues(stencil: SpiceChartSeriesI[], loaded: SpiceChartSeriesI[], isScaled: boolean): number[][] {
        const isShared = this.stacking() != 'none' || this.chartType() == 'Doughnut' || this.chartType() == 'Doughnut180';
        const largest = (values: number[]): number => values.reduce((max, value) => Math.max(max, Math.abs(value)), 0);
        const categoryTotals = (series: SpiceChartSeriesI[]): number[] => (series[0]?.values ?? []).map((value, category) => series.reduce((sum, entry) => sum + Math.abs(entry.values[category] ?? 0), 0));
        const stencilTotals = categoryTotals(stencil);
        const axisOf = (index: number): string => this.cols()[index]?.axis || 'primary';

        return loaded.map((series, index) => {
            const axisSeries = loaded.filter((entry, entryIndex) => axisOf(entryIndex) == axisOf(index));
            // a series the placeholders did not have grows in with the values
            if (!isShared && index >= stencil.length) return series.values.map(() => 0);

            const stencilValues = isShared ? stencilTotals : stencil[index].values;
            const stencilMax = largest(stencilValues);
            const loadedMax = isShared ? largest(categoryTotals(axisSeries)) : largest(series.values);
            const scale = !isScaled ? 1 : stencilMax > 0 ? loadedMax / stencilMax : 0;

            return series.values.map((value, category) => {
                if (category >= stencilValues.length) return 0;

                return isShared ? stencilValues[category] * scale / axisSeries.length : stencilValues[category] * scale;
            });
        });
    }

    /**
     * restarts the animation for the current state: placeholders are kept to morph out of, loaded values following placeholders morph out of them, any other change grows out of the zero line
     */
    private startAnimation(): void {
        if (this.loading()) {
            this.stencilSeries = this.series();
            this.stencilCols = this.layoutCols();
            this.morph.set(undefined);

            // a reload keeps the values shown and only turns them grey
            if (this.shownValues()) {
                this.wasLoading = true;
                return;
            }
        } else if (this.wasLoading || this.morph()) {
            // values settling in right after loading restart the morph out of the same placeholders
            const stencil = this.morph()?.stencil ?? this.stencilSeries;
            const stencilCols = this.morph()?.stencilCols ?? this.stencilCols;
            const placeholderCount = stencil?.[0]?.values.length ?? 0;
            const startGrowth = this.morph()?.startGrowth ?? this.animation.progress();
            this.morph.set(stencil ? {stencil, stencilCols, startGrowth, phase: placeholderCount == this.categories().length ? 'scale' : 'categories'} : undefined);
        }

        if (!this.loading() && this.categories().length > 0) this.shownValues.set(this.series().map(series => [...series.values]));

        this.wasLoading = this.loading();
        this.animation.start(this.morph() ? this.animationDuration() / 2 : this.animationDuration());
    }

    /**
     * the colors the series are rendered in, the ones passed by the caller, otherwise the ones configured for the charts
     */
    public palette = computed<string[]>(() => this.colors()?.length > 0 ? this.colors() : this.chartColors.colors());

    /**
     * the labels of the categories
     */
    public categories = computed<string[]>(() => this.loading() ? this.placeholderValues(0).map(() => '') : this.columns().map(column => String(column.value() ?? '')));

    /**
     * the number of placeholder categories drawn while loading when no placeholder values are set
     */
    private randomCategoryCount: number = this.geometry.randomPlaceholderValues(3, 6).length;

    /**
     * the number of placeholder categories drawn while loading, the known one or a random one
     */
    private placeholderCategoryCount = computed<number>(() => this.loadingCount() ?? this.randomCategoryCount);

    /**
     * the random placeholder values of the series drawn while loading, by series
     */
    private randomLoadingValues: number[][] = [];

    /**
     * the values the chart showed last, a reload draws them as placeholders instead of starting over from random ones
     */
    private shownValues = signal<number[][]>(undefined);

    /**
     * the placeholder values of the series at the given position: the set ones, the ones shown before a reload, or random ones drawn once per series
     * @param series
     */
    private placeholderValues(series: number): number[] {
        if (this.loadingValues()) return this.loadingValues();
        if (this.shownValues()?.[series]) return this.shownValues()[series];

        const count = this.placeholderCategoryCount();
        if (this.randomLoadingValues[series]?.length != count) this.randomLoadingValues[series] = this.geometry.randomPlaceholderValues(count, count);

        return this.randomLoadingValues[series];
    }

    /**
     * the series as they are laid out, placeholder series while loading a chart whose series are not known yet, as many as are known or one
     */
    private layoutCols = computed<SpiceChartColumnI[]>(() => {
        if (!this.loading() || this.cols().length > 0) return this.cols();

        return Array.from({length: this.loadingSeriesCount() ?? 1}, (value, index) => ({id: `loading${index}`, label: ''}));
    });

    /**
     * the series with their color and their value in every category
     */
    public series = computed<SpiceChartSeriesI[]>(() => {
        if (this.loading()) {
            const loadingColors = this.chartColors.LOADING_COLORS;
            return this.layoutCols().map((col, index) => ({label: '', color: loadingColors[index % loadingColors.length], values: this.placeholderValues(index)}));
        }

        const palette = this.palette();

        return this.cols().map((col, index) => ({
            label: this.language.getLabel(col.label),
            color: palette[index % palette.length],
            values: this.columns().map(column => {
                const value = Number(column.rows().find(row => row.label() == col.label)?.value());
                return isFinite(value) ? value : 0;
            })
        }));
    });

    /**
     * the entries of the legend, one per series, with whether the user hid the series
     */
    public legendItems = computed<{label: string, color: string, hidden: boolean}[]>(() => this.series().map((series, index) => ({
        label: series.label,
        color: series.color,
        hidden: this.hiddenSeries().includes(index)
    })));

    /**
     * the padding class for the container
     */
    public paddingClass = computed<string>(() => `slds-p-around_${this.padding()}`);

    /**
     * the classes and the width laying out the chart and its legend for the position of the legend
     */
    public legendLayout = computed<SpiceChartLegendLayoutI>(() => this.geometry.legendLayout(this.legendPosition(), this.constants.LEGEND_WIDTH));

    /**
     * the tooltip of the value the pointer is currently on, with its share of the category when stacked to 100 percent
     */
    public tooltip = computed<{x: number, y: number, width: number, text: string}>(() => {
        const hovered = this.hovered();
        const series = this.series()[hovered?.series];

        if (!series || this.isShowingPlaceholders()) return undefined;

        const value = series.values[hovered.category];
        const total = this.layout().stackTotals[this.layout().seriesPlots[hovered.series].stack][hovered.category];
        const share = this.stacking() == 'percent' && total > 0 ? ` (${Math.round(Math.abs(value) / total * 100)}%)` : '';
        const text = `${this.categories()[hovered.category]} · ${series.label}: ${this.formatValue(value, hovered.series)}${share}`;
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
     * a value of a series as spice displays numbers, in the decimals and currency of the series, otherwise of the chart
     * @param value
     * @param series
     */
    public formatValue(value: number, series?: number): string {
        return this.layout().formatValue(value, series);
    }

    /**
     * the opacity a value is rendered with, the values not under the pointer or not belonging to the hovered legend entry are dimmed
     * @param series
     * @param category
     */
    public valueOpacity(series: number, category: number): number {
        const hovered = this.hovered();
        if (hovered) return hovered.series == series && hovered.category == category ? 1 : this.constants.HOVER_OPACITY;

        return this.legendOpacity(series);
    }

    /**
     * the opacity a series is rendered with while the pointer is on an entry of the legend
     * @param entry
     */
    public legendOpacity(entry: number): number {
        const hoveredLegend = this.hoveredLegend();

        return hoveredLegend == undefined || hoveredLegend == entry ? 1 : this.constants.HOVER_OPACITY;
    }

    /**
     * hides a series or shows it again, as a click on its legend entry does
     * @param series
     */
    public toggleSeries(series: number): void {
        if (this.loading()) return;
        this.hiddenSeries.update(hidden => hidden.includes(series) ? hidden.filter(index => index != series) : [...hidden, series]);
        this.hoveredLegend.set(undefined);
    }

    /**
     * emits the value the user clicked on
     * @param series
     * @param category
     */
    public onValueClick(series: number, category: number): void {
        if (this.loading()) return;
        this.valueClick$.emit({series, category});
    }

    /**
     * the point the tooltip of the currently hovered value points at
     */
    private tooltipAnchor = computed<{x: number, y: number}>(() => {
        const hovered = this.hovered();

        if (this.layout().isDoughnut) {
            const rings = this.layout().rings;
            return {x: rings.center.x, y: rings.center.y - rings.radii[hovered.category].outer};
        }
        if (!this.layout().seriesPlots[hovered.series].isBar) return this.layout().lines.find(line => line.series == hovered.series).points[hovered.category];
        if (this.layout().isPolar) return this.layout().wedges.find(wedge => wedge.series == hovered.series && wedge.category == hovered.category).outside;

        const rectangle = this.layout().rectangles.find(entry => entry.series == hovered.series && entry.category == hovered.category);

        return this.layout().isHorizontal
            ? {x: rectangle.x + rectangle.width, y: rectangle.y + rectangle.height / 2}
            : {x: rectangle.x + rectangle.width / 2, y: rectangle.y};
    });
}
