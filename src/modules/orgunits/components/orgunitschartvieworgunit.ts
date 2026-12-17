/**
 * @module ModuleOrgunits
 */
import {Component, Input, OnInit, QueryList, ViewChild, ViewChildren, ChangeDetectionStrategy} from '@angular/core';
import {OrgunitsChartViewBox} from "./orgunitschartviewbox";
import {orgunitsViewService} from "../services/orgunitsview.service";
import {CdkDragDrop} from "@angular/cdk/drag-drop";
import {OrgChartChildI} from "../interfaces/orgunits.interfaces";

/**
 * renders a view with an org unit
 */
@Component({
    selector: '[orgunits-chart-view-orgunit]',
    templateUrl: '../templates/orgunitschartvieworgunit.html',
    changeDetection: ChangeDetectionStrategy.Eager,
    standalone: false
})
export class OrgunitsChartOrgViewOrgunit{

    @Input() public orgunitid: string;

    constructor(public oview: orgunitsViewService) {

    }

    /**
     * whether the sub units and linked org charts of the unit are hidden
     */
    get isCollapsed(): boolean {
        return this.oview.isCollapsed(this.orgunitid);
    }

    /**
     * whether the sub units are drawn as a stack of compact rows instead of side by side
     */
    get isStacked(): boolean {
        return this.oview.isStacked(this.orgunitid);
    }

    /**
     * the sub units and linked org charts below the unit in their order, a linked org chart shown inline with the root unit of its frame
     */
    get subUnits(): OrgChartChildI[] {
        return this.oview.lineChildren(this.orgunitid);
    }

    /**
     * the staff units of the unit in their order
     */
    get staffUnits(): OrgChartChildI[] {
        return this.oview.staffChildren(this.orgunitid);
    }

    /**
     * stores the new order after a sibling was dragged to another place
     * @param event
     * @param siblings the siblings as they were shown when the drag started
     */
    public arrange(event: CdkDragDrop<OrgChartChildI[]>, siblings: OrgChartChildI[]): void {
        this.oview.arrangeSiblings(siblings, event.previousIndex, event.currentIndex);
    }

    get subOrgUnits() {
        let so = this.oview.orgunits.filter(o => {
            return  o.parent_id == this.orgunitid && !this.oview.isStaffUnit(o);
        });
        return so;
    }

    get staffOrgUnits() {
        return this.oview.orgunits.filter(o => o.parent_id == this.orgunitid && this.oview.isStaffUnit(o));
    }

    get subOrgCharts() {
        return this.oview.orgcharts.filter(o => o.orgunit_id == this.orgunitid);
    }

    /**
     * hides the linked org chart shown inline again
     * @param chartId
     */
    public collapseChart(chartId: string): void {
        this.oview.toggleChartExpanded(chartId);
    }

    /**
     * A function that defines how to track changes for items in the iterable (ngForOf).
     * @param index
     * @param item
     * @return index
     */
    public trackByFn(index, item) {
        return item.id;
    }

}
