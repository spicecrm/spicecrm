import {Component, contentChildren, input} from '@angular/core';
import {SystemChartDataRow} from "./systemchartdatarow";

/**
 * carries one category of a multi dimensional chart, its values passed in as system-chart-data-row children labeled with the series they belong to
 */
@Component({
    selector: 'system-chart-data-column',
    template: '',
    standalone: false
})
export class SystemChartDataColumn {
    /**
     * the label of the category
     */
    public value = input<string | number>();
    /**
     * the values of the category, one per series
     */
    public rows = contentChildren(SystemChartDataRow);
}
