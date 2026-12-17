import {ChangeDetectionStrategy, Component, input} from '@angular/core';

/**
 * carries one labeled value of a chart, passed in as a content child of the chart it belongs to
 */
@Component({
    selector: 'system-chart-data-row',
    template: '',
    changeDetection: ChangeDetectionStrategy.OnPush,
    standalone: false
})

export class SystemChartDataRow {

    /**
     * holds the label of the series
     */
    public label = input<string>();
    /**
     * holds the dimension value
     */
    public value = input<number>();
    /**
     * an optional color overriding the one the chart would take from its palette for this value
     */
    public color = input<string>();
}
