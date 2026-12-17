/**
 * @module ModuleReportsDesigner
 */
import {Component, Input, OnChanges, ChangeDetectionStrategy, computed, input} from '@angular/core';
import {language} from '../../../services/language.service';
import {model} from '../../../services/model.service';
import {ReportsDesignerService} from "../services/reportsdesigner.service";
import {CdkDragDrop, moveItemInArray} from "@angular/cdk/drag-drop";
import {ReportsDesignerRendererOptionI} from "../interfaces/reportsdesigner.interfaces";

@Component({
    selector: 'reports-designer-visualize-item-chart-data-panel',
    templateUrl: '../templates/reportsdesignervisualizeitemchartdatapanel.html',
    changeDetection: ChangeDetectionStrategy.Eager,
    standalone: false
})
export class ReportsDesignerVisualizeItemChartDataPanel implements OnChanges {

    /**
     * the types a data series can be rendered as, the ones every chart plugin knows unless a plugin passes its own
     */
    public rendererOptions = input<ReportsDesignerRendererOptionI[]>([
        {value: 'bars', label: 'LBL_BAR_CHART'},
        {value: 'line', label: 'LBL_LINE_CHART'},
        {value: 'area', label: 'LBL_AREA_CHART'}
    ]);

    /**
     * the render types with their translated names as the select lists them
     */
    public rendererSelectOptions = computed<{value: string, name: string}[]>(() => this.rendererOptions().map(option => ({value: option.value, name: this.language.getLabel(option.label)})));

    /**
     * @input properties: object
     */
    @Input() public properties: any = {};

    constructor(public language: language, public model: model, public reportsDesignerService: ReportsDesignerService) {
    }

    /**
     * @return listFields: object[]
     */
    get listFields() {
        return this.model.getField('listfields');
    }

    public ngOnChanges() {
        this.initializeDataSeries();
    }

    /**
     * moves a series within the list to change the order the series are displayed in, or adds a dropped field as series where it is dropped
     * @param event
     */
    public onDrop(event: CdkDragDrop<any>) {

        // a series moved within the list changes the order the series are displayed in
        if (event.previousContainer === event.container) {
            moveItemInArray(this.properties.dataseries, event.previousIndex, event.currentIndex);
            return;
        }

        this.properties.dataseries.splice(event.currentIndex, 0, {
            id: this.reportsDesignerService.generateGuid(),
            fieldid: event.item.data.fieldid,
            name: event.item.data.name,
            chartfunction: '-',
            meaning: 'value',
            axis: '',
            renderer: '',
            color: ''
        });
    }

    /**
     * delete item from dataseries array
     * @param fieldId
     */
    public deleteSeries(fieldId) {
        this.properties.dataseries = this.properties.dataseries.filter(item => item.fieldid != fieldId);
    }

    /*
    * A function that defines how to track changes for items in the iterable (ngForOf).
    * https://angular.io/api/common/NgForOf#properties
    * @param index
    * @param item
    * @return index
    */
    public trackByFn(index, item) {
        return item.fieldid;
    }

    /**
     * initialize the plugin dataseries
     */
    public initializeDataSeries() {
        if (this.properties.dataseries && this.properties.dataseries.length > 0) return;

        // check if single series or multiple
        if (this.properties.dims[2] == '1') {
            this.properties.dataseries = [{
                fieldid: '',
                name: '',
                chartfunction: '-',
                meaning: 'value',
                axis: 'P',
                renderer: ''
            }];
        } else {
            this.properties.dataseries = [];
        }
    }
}
