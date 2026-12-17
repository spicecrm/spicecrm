/**
 * @module ModuleGenerativeAIAssistant
 */
import {Component, computed, input} from '@angular/core';
import {SpiceChartColumnI, SpiceChartStacking} from '../../../include/spicecharts/interfaces/spicecharts.interfaces';
import {GenerativeAIAssistantChartI} from '../interfaces/generativeaiassistant.interfaces';

/**
 * a chart of an answer of the agents drawn with the system charts: one series as a one dimensional chart, several series side by side or stacked
 */
@Component({
    selector: 'generative-ai-assistant-chart-block',
    templateUrl: '../templates/generativeaiassistantchartblock.html',
    host: {
        'class': 'slds-show slds-m-vertical_small'
    },
    standalone: false
})
export class GenerativeAIAssistantChartBlock {

    /**
     * the chart the agent drew
     */
    public chart = input.required<GenerativeAIAssistantChartI>();

    /**
     * true draws the series with the multi dimensional chart: several series, stacked series or an area
     */
    public isMultiDimensional = computed<boolean>(() => this.chart().series.length > 1 || this.chart().stacked || this.chart().type === 'Area');

    /**
     * the series definitions of the multi dimensional chart
     */
    public cols = computed<SpiceChartColumnI[]>(() => this.chart().series.map((series, index) => ({id: `series${index}`, label: series.label})));

    /**
     * the unit written behind the values: a word or a currency, e.g. EUR, with a blank before it, a sign such as % directly behind the value
     */
    public unit = computed<string>(() => /^[\p{L}\p{Sc}]/u.test(this.chart().unit) ? ` ${this.chart().unit}` : this.chart().unit);

    /**
     * how the series of the multi dimensional chart are stacked
     */
    public stacking = computed<SpiceChartStacking>(() => this.chart().stacked ? 'stacked' : 'none');
}
