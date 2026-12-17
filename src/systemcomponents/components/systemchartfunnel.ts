/**
 * @module SystemComponents
 */
import {Component, computed, contentChildren, effect, inject, input, output, signal, untracked} from '@angular/core';
import {language} from '../../services/language.service';
import {SizeChangeI, SpiceChartColumnI, SpiceChartFunnelOrientation, SpiceChartFunnelSegmentI, SpiceChartFunnelShare, SpiceChartFunnelStageI, SpiceChartLegendLayoutI, SpiceChartLegendPosition, SpiceChartSelectedValueI} from '../interfaces/systemcomponents.interfaces';
import {SystemAnimationService} from '../services/systemanimation.service';
import {SystemChartColorsService} from '../services/systemchartcolors.service';
import {SystemSpiceChartGeometryService} from '../services/systemspicechartgeometry.service';
import {SystemSpiceChartFormatService} from '../services/systemspicechartformat.service';
import {SystemChartDataColumn} from './systemchartdatacolumn';
import {SPICE_CHART_FUNNEL, SpiceChartFunnelLayout} from '../../include/spicecharts/spicechartfunnel';

/**
 * renders the stages passed in as system-chart-data-column children as a funnel flowing from top to bottom or from left to right, several series stacked into each stage, every stage with its total and optionally its share
 */
@Component({
    selector: 'system-chart-funnel',
    templateUrl: '../templates/systemchartfunnel.html',
    providers: [SystemAnimationService],
    host: {
        style: 'display:block;height:100%'
    },
    standalone: false
})
export class SystemChartFunnel {

    /**
     * the series stacked into the stages, a value of a stage belongs to the series whose label its data row carries; one series colors every stage on its own
     */
    public cols = input<SpiceChartColumnI[]>([]);
    /**
     * the direction the stages follow each other
     */
    public orientation = input<SpiceChartFunnelOrientation>('vertical');
    /**
     * the percentage written under the total of every stage: none, its share of the total of all stages or of the first stage
     */
    public share = input<SpiceChartFunnelShare>('first');
    /**
     * the colors of the series by their position, of the stages for a single series, replacing the colors configured for the charts
     */
    public colors = input<string[]>();
    /**
     * the decimals the values are written with, the default decimals of the user when undefined
     */
    public precision = input<number>();
    /**
     * the currency the values are in, written in front of them with its symbol
     */
    public currencyId = input<string>();
    /**
     * set to true to write the value of every series into its band, once the funnel is drawn in full
     */
    public showValues = input<boolean>(false);
    /**
     * set to true to write the values drawn into the chart shortened to thousands, millions and billions with the postfixes of the language, tooltips keep the full value
     */
    public shortValues = input<boolean>(false);
    /**
     * set to false to render the funnel without the legend of the series, a single series never has one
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
     * the milliseconds the funnel takes to open up, zero renders it without animation
     */
    public animationDuration = input<number>(1000);
    /**
     * the milliseconds the values written into the chart take to fade in once the chart is drawn in full
     */
    public valueFadeDuration = input<number>(400);
    /**
     * true while the values are loaded: placeholder stages are drawn in shades of grey without labels; once it turns false the funnel opens up to the values
     */
    public loading = input<boolean>(false);
    /**
     * the placeholder values of the stages drawn while loading, random descending ones of their own for every funnel when not set
     */
    public loadingValues = input<number[]>();
    /**
     * the number of placeholder stages drawn while loading when it is known beforehand, a random number when not set
     */
    public loadingCount = input<number>();


    /**
     * emits the value the user clicked on, the stage as category
     */
    public valueClick$ = output<SpiceChartSelectedValueI>();

    /**
     * the stages with their values
     */
    public columns = contentChildren(SystemChartDataColumn);

    /**
     * the size of the box the chart is drawn in
     */
    public size = signal<{width: number, height: number}>({width: 0, height: 0});

    /**
     * the band the pointer is currently on
     */
    public hovered = signal<{series: number, stage: number}>(undefined);

    /**
     * the series the pointer is currently on in the legend
     */
    public hoveredLegend = signal<number>(undefined);

    /**
     * the indexes of the series the user hid by clicking their legend entry
     */
    public hiddenSeries = signal<number[]>([]);

    /**
     * the measures the chart is drawn with
     */
    public readonly constants = SPICE_CHART_FUNNEL;

    /**
     * the language service resolving the labels of the series
     */
    private language = inject(language);

    /**
     * the service serving the colors configured for the charts
     */
    private chartColors = inject(SystemChartColorsService);

    /**
     * the animation opening the funnel up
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
     * the legend layout the spice charts share
     */
    private geometry = inject(SystemSpiceChartGeometryService);

    /**
     * the random placeholder values of the stages drawn while loading when none are set
     */
    private randomLoadingValues = computed<number[]>(() => this.geometry.randomPlaceholderValues(this.loadingCount() ?? 3, this.loadingCount() ?? 6, true));

    /**
     * formats the values the way spice displays numbers
     */
    private format = inject(SystemSpiceChartFormatService);

    /**
     * the values the running animation was started for
     */
    private animatedState: string;

    constructor() {
        // the values written into the chart fade in whenever they appear
        effect(() => {
            if (this.areValuesShown()) untracked(() => this.valueFade.start(this.valueFadeDuration()));
        });

        // the funnel opens up again whenever it is drawn with other values
        effect(() => {
            const state = `${this.orientation()}|${this.hiddenSeries().join(',')}|${this.values().map(values => values.join(',')).join('|')}`;

            untracked(() => {
                if (state == this.animatedState) return;

                this.animatedState = state;

                // a reload draws the stages shown before as placeholders right where they are, they only turn grey
                if (this.loading() && this.reloadValues()) return;
                if (!this.loading() && this.stageLabels().length > 0) {
                    this.reloadValues.set(this.stageLabels().map((label, stage) => this.values().reduce((sum, values) => sum + values[stage], 0)));
                }

                this.animation.start(this.animationDuration());
            });
        });

        // other series are shown again in full
        effect(() => {
            this.cols();
            untracked(() => this.hiddenSeries.set([]));
        });
    }

    /**
     * the colors the series or, for a single series, the stages are rendered in
     */
    public palette = computed<string[]>(() => {
        if (this.loading()) return this.chartColors.LOADING_COLORS;

        return this.colors()?.length > 0 ? this.colors() : this.chartColors.colors();
    });

    /**
     * the placeholder values of the stages: the set ones, the ones shown before a reload, or the random ones
     */
    private placeholderValues(): number[] {
        return this.loadingValues() ?? this.reloadValues() ?? this.randomLoadingValues();
    }

    /**
     * the totals of the stages the funnel showed last, a reload draws them as placeholders instead of starting over from random ones
     */
    private reloadValues = signal<number[]>(undefined);

    /**
     * the series as they are laid out, a single placeholder series while loading
     */
    private layoutCols = computed<SpiceChartColumnI[]>(() => this.loading() ? [{id: 'loading', label: ''}] : this.cols());

    /**
     * the labels of the stages
     */
    public stageLabels = computed<string[]>(() => this.loading() ? this.placeholderValues().map(() => '') : this.columns().map(column => String(column.value() ?? '')));

    /**
     * the values by series and stage, negative values count as zero
     */
    public values = computed<number[][]>(() => this.loading() ? [this.placeholderValues()] : this.cols().map(col => this.columns().map(column => {
        const value = Number(column.rows().find(row => row.label() == col.label)?.value());
        return isFinite(value) ? Math.max(value, 0) : 0;
    })));

    /**
     * the geometry of the funnel laid out from the stages, the series, the size and the progress of the animation
     */
    public layout = computed<SpiceChartFunnelLayout>(() => {
        // a changed number format of the user lays the chart out anew
        this.format.version();

        return new SpiceChartFunnelLayout({
            cols: this.layoutCols(),
            stageLabels: this.stageLabels(),
            values: this.values(),
            orientation: this.orientation(),
            share: this.share(),
            palette: this.palette(),
            precision: this.precision(),
            currencyId: this.currencyId(),
            showValues: this.showValues(),
            hidesValues: !this.areValuesShown(),
            shortValues: this.shortValues(),
            size: this.size(),
            hiddenSeries: this.hiddenSeries(),
            progress: this.animation.progress(),
            formatter: this.format
        });
    });

    /**
     * true when there is at least one stage and one series
     */
    public hasData = computed<boolean>(() => this.stageLabels().length > 0 && this.layoutCols().length > 0);

    /**
     * the entries of the legend, one per series, with whether the user hid the series
     */
    public legendItems = computed<{label: string, color: string, hidden: boolean}[]>(() => this.layoutCols().map((col, index) => ({
        label: this.language.getLabel(col.label),
        color: this.layout().seriesColor(index, 0),
        hidden: this.hiddenSeries().includes(index)
    })));

    /**
     * true when the legend is rendered, never for a single series
     */
    public hasLegend = computed<boolean>(() => this.showLegend() && !this.layout().isSingleSeries);

    /**
     * the padding class for the container
     */
    public paddingClass = computed<string>(() => `slds-p-around_${this.padding()}`);

    /**
     * the classes and the width laying out the chart and its legend for the position of the legend
     */
    public legendLayout = computed<SpiceChartLegendLayoutI>(() => this.geometry.legendLayout(this.legendPosition(), this.constants.LEGEND_WIDTH));

    /**
     * the tooltip of the band the pointer is currently on
     */
    public tooltip = computed<{x: number, y: number, width: number, text: string}>(() => {
        const hovered = this.hovered();
        const segment = this.layout().segments.find(entry => entry.series == hovered?.series && entry.stage == hovered?.stage);
        if (!segment || this.loading()) return undefined;

        const value = this.format.formatValue(this.values()[segment.series][segment.stage], this.precision(), this.currencyId());
        const series = this.layout().isSingleSeries ? '' : ` · ${this.language.getLabel(this.cols()[segment.series].label)}`;
        const text = `${this.stageLabels()[segment.stage]}${series}: ${value}`;
        const width = text.length * this.constants.CHAR_WIDTH + 12;

        return {text, width, x: Math.min(Math.max(segment.center.x - width / 2, 0), Math.max(this.size().width - width, 0)), y: Math.max(segment.center.y - this.constants.TOOLTIP_HEIGHT - 6, 0)};
    });

    /**
     * takes the size of the box the chart is drawn in
     * @param event
     */
    public onSizeChange(event: SizeChangeI): void {
        this.size.set({width: event.rect.width, height: event.rect.height});
    }

    /**
     * the opacity a band is rendered with, the bands not under the pointer or not belonging to the hovered legend entry are dimmed
     * @param series
     * @param stage
     */
    public segmentOpacity(series: number, stage: number): number {
        const hovered = this.hovered();
        if (hovered) return hovered.series == series && hovered.stage == stage ? 1 : this.constants.HOVER_OPACITY;

        const hoveredLegend = this.hoveredLegend();

        return hoveredLegend == undefined || hoveredLegend == series ? 1 : this.constants.HOVER_OPACITY;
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
     * emits the band the user clicked on, the stage as category
     * @param series
     * @param stage
     */
    public onValueClick(series: number, stage: number): void {
        if (this.loading()) return;
        this.valueClick$.emit({series, category: stage});
    }
}
