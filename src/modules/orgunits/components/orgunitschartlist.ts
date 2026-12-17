/**
 * @module ModuleOrgunits
 */
import {Component, computed, inject, Signal} from '@angular/core';
import {orgunitsViewService} from '../services/orgunitsview.service';
import {OrgChartListRowI} from '../interfaces/orgunits.interfaces';

/**
 * renders the org chart as an indented list for narrow screens, with the same collapsed units and linked org charts as the diagram
 */
@Component({
    selector: 'orgunits-chart-list',
    templateUrl: '../templates/orgunitschartlist.html',
    standalone: false
})
export class OrgunitsChartList {

    /**
     * the service holding the org units and their collapsed state
     */
    private oview: orgunitsViewService = inject(orgunitsViewService);

    /**
     * the rows of the list, rebuilt when units are loaded or collapsed and when linked org charts are shown or hidden
     */
    public rows: Signal<OrgChartListRowI[]> = computed(() => {
        this.oview.dataVersion();
        this.oview.collapsed();
        this.oview.expandedCharts();
        this.oview.focusedUnitId();
        return this.oview.listRows();
    });
}
