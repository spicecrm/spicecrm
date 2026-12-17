/**
 * @module ModuleReportsDesigner
 */
import {Component, Renderer2, ChangeDetectionStrategy} from '@angular/core';
import {language} from '../../../services/language.service';
import {model} from '../../../services/model.service';
import {ReportsDesignerService} from "../services/reportsdesigner.service";
import {ReportsDesignerVisualizeItemChartDataPanel} from "./reportsdesignervisualizeitemchartdatapanel";

@Component({
    selector: 'reports-designer-visualize-item-chart-data-panel-multiple-series',
    templateUrl: '../templates/reportsdesignervisualizeitemchartdatapanelmultipleseries.html',
    changeDetection: ChangeDetectionStrategy.Eager,
    standalone: false
})
export class ReportsDesignerVisualizeItemChartDataPanelMultipleSeries extends ReportsDesignerVisualizeItemChartDataPanel {

    constructor(public language: language,
                public model: model,
                public renderer: Renderer2,
                public reportsDesignerService: ReportsDesignerService) {
        super(language, model, reportsDesignerService);
    }

    /**
     * the fields that can still be added as series, neither a series yet nor chosen as a dimension
     */
    get availableListFields() {
        const dimensions = Object.values(this.properties.dimensions ?? {});

        return this.listFields.filter(field => !dimensions.includes(field.fieldid) && !(this.properties.dataseries ?? []).some(series => series.fieldid === field.fieldid));
    }

    /**
     * drops the empty placeholder series the single series panel leaves behind and names the series it set without a name after their field
     */
    public initializeDataSeries(): void {
        this.properties.dataseries = (this.properties.dataseries ?? [])
            .filter(series => !!series.fieldid)
            .map(series => series.name ? series : {...series, name: this.listFields.find(field => field.fieldid == series.fieldid)?.name ?? ''});
    }
}
