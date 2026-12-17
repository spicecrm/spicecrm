/**
 * @module ObjectComponents
 */
import {
    ChangeDetectionStrategy,
    ChangeDetectorRef,
    Component,
    Input,
    OnChanges,
    OnDestroy,
    OnInit, SimpleChanges
} from "@angular/core";
import {inject} from "@angular/core";
import {modellist} from "../../services/modellist.service";
import {Subscription} from "rxjs";
import {SpiceChartSelectMode, SpiceChartTypeOneDimensional, SpiceChartTypeSelectable} from "../../systemcomponents/interfaces/systemcomponents.interfaces";

import {EnumDisplayOptionArray, language} from "../../services/language.service";
import {SystemChartColorsService} from "../../systemcomponents/services/systemchartcolors.service";

/**
 * a component that displays a chart based on one set of aggregates returned from the Elastic Search
 */
@Component({
    selector: 'object-listview-aggregate-chart',
    templateUrl: '../templates/objectlistviewaggregatechart.html',
    changeDetection: ChangeDetectionStrategy.OnPush,
    standalone: false
})

export class ObjectListViewAggregateChart implements OnInit, OnDestroy, OnChanges{
    /**
     * the aggregate
     */
    @Input() public aggregate: any;

    /**
     * the metric to be displayed
     */
    @Input() public metric: string = 'doc_count';

    /**
     * the selected chart type, default = 'Pie'
     */
    @Input() public chartType: SpiceChartTypeSelectable;

    /**
     * buckets in which the aggregate info arrives
     */
    public buckets: {label: string, value: number, aggdata: string, color: string}[] = [];

    /**
     * the indexes of the buckets that are currently set as an aggregate filter
     */
    public selectedIndexes: number[] = [];

    /**
     * the color a value that the domain of the field does not define is rendered in
     */
    public readonly UNDEFINED_VALUE_COLOR = 'var(--slds-g-color-neutral-base-80, #c9c9c9)';

    /**
     * the key the search returns for the records that carry no value at all
     */
    public readonly NOT_SET_KEY = '#not#set#';

    /**
     * the height in rem the chart is rendered with, fixed so that every aggregate renders its chart at the same size
     */
    public readonly CHART_HEIGHT = 11;

    /**
     * the values the field can take, in the sequence the domain defines them in, empty when the field is not an enum
     */
    private enumOptions: EnumDisplayOptionArray = [];

    /**
     * the service serving the colors configured for the charts
     */
    private chartColors = inject(SystemChartColorsService);

    /**
     * subsription to data changes in buckets.
     * @private
     */
    private subscriptions: Subscription = new Subscription();

    constructor(public modellist: modellist, public language: language, public cdref: ChangeDetectorRef) {
        this.subscriptions.add(
            this.language.currentlanguage$.subscribe(() => {
                this.buildBuckets();
            })
        );
    }

    public ngOnInit() {
        this.subscriptions.add(
            this.modellist.listDataChanged$.subscribe(data => {
                this.buildBuckets();
            })
        );
        this.buildBuckets();
    }

    public ngOnChanges(changes: SimpleChanges) {
        if(changes.metric) this.buildBuckets();
    }

    public ngOnDestroy() {
        this.subscriptions.unsubscribe();
    }

    /**
     * the type the chart is rendered as, a spline being a line drawn with smoothed segments
     */
    get spiceChartType(): SpiceChartTypeOneDimensional {
        return this.chartType == 'Spline' ? 'Line' : this.chartType;
    }

    /**
     * true to draw the line through the values as a spline instead of straight segments
     */
    get smooth(): boolean {
        return this.chartType == 'Spline';
    }

    /**
     * the name of the aggregate the buckets belong to
     */
    get aggregatename(): string {
        return this.aggregate.indexfieldname?.replace(/>/g, '');
    }

    /**
     * true while the selection cannot be changed because the list is loading or another aggregate carries unapplied changes
     */
    get disabled(): boolean {
        return this.modellist.isLoading || !this.modellist.canChangeAggegate(this.aggregatename);
    }

    /**
     * the values can be selected as long as the aggregate can be changed, as many at a time as the checkboxes of the aggregate allow
     */
    get selectMode(): SpiceChartSelectMode {
        return this.disabled ? 'none' : 'multiple';
    }

    /**
     * sets and removes the aggregate filters of the values the user selected in the chart and reloads the list, acting like the checkboxes of the aggregate, a selection made while the aggregate is disabled is taken back
     * @param selected
     */
    public setSelection(selected: number[]): void {
        if (this.disabled) return this.readSelection();

        let changed = false;

        this.buckets.forEach((bucket, index) => {
            const isSelected = selected.includes(index);

            if (isSelected == this.modellist.checkAggregate(this.aggregatename, bucket.aggdata)) return;

            if (isSelected) {
                this.modellist.setAggregate(this.aggregatename, bucket.aggdata);
                changed = true;
            } else {
                changed = this.modellist.removeAggregate(this.aggregatename, bucket.aggdata) || changed;
            }
        });

        this.selectedIndexes = selected;

        if (changed) this.modellist.scheduleReloadList();
    }

    /**
     * builds buckets based on modellist data for aggregates
     * @private
     */
    private buildBuckets(){
        if(this.aggregate) {
            this.enumOptions = this.language.getFieldDisplayOptions(this.modellist.module, this.aggregate.fieldname, true, true);
            this.buckets = this.modellist.searchAggregates?.[this.aggregate.fielddetails.field]?.buckets?.map(i => ({
                label: this.bucketLabel(i.key, i.displayName),
                value: this.metric == 'doc_count' ? i.doc_count : i[this.metric].value,
                aggdata: i.aggdata,
                color: this.bucketColor(i.key)
            })) ?? [];
            this.readSelection();
            this.cdref.detectChanges();
        }
    }

    /**
     * the label a bucket is rendered with, the display value the domain of the field defines for it, so that a value of a domain resolved over a foreign key reads as its name and not as its key
     * @param key
     * @param displayName
     */
    private bucketLabel(key: string, displayName: string): string {
        if (key == this.NOT_SET_KEY) return this.language.getLabel('LBL_NOT_SET');

        const option = this.enumOptions.find(entry => entry.value == key);

        return option ? option.display : this.language.getFieldDisplayOptionValue(this.modellist.module, this.aggregate.fieldname, displayName);
    }

    /**
     * the color a bucket is rendered in, taken from the position its value holds in the domain of the field so that a value keeps its color when others drop out of the chart, only set for enum fields
     * @param key
     */
    private bucketColor(key: string): string {
        if (this.enumOptions.length == 0) return undefined;

        const sequence = this.enumOptions.findIndex(option => option.value == key);

        return sequence < 0 ? this.UNDEFINED_VALUE_COLOR : this.chartColors.colorAt(sequence);
    }

    /**
     * takes the selection of the chart from the aggregate filters that are currently set
     * @private
     */
    private readSelection(): void {
        this.selectedIndexes = this.buckets.flatMap((bucket, index) => this.modellist.checkAggregate(this.aggregatename, bucket.aggdata) ? [index] : []);
    }

}