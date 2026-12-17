/**
 * @module ModuleReports
 */
import {Component, Input, ChangeDetectionStrategy} from '@angular/core';
import {backend} from '../../../services/backend.service';
import {Router} from '@angular/router';

/**
 * represents a tile in the cockpit that is one report the user can visualize
 */
@Component({
    selector: 'reporter-cockpit-tile',
    templateUrl: '../templates/reportercockpittile.html',
    host: {
        class: 'slds-tile slds-media slds-p-vertical_small slds-card__tile slds-p-horizontal_small slds-size_1-of-3 slds-hint-parent'
    },
    changeDetection: ChangeDetectionStrategy.Eager,
    standalone: false
})
export class ReporterCockpitTile {

    /**
     * an Input parameter set that holds the report object
     */
    @Input() public report: any = {};

    constructor(public backend: backend, public router: Router) {

    }

    /**
     * changes the route and displays the report
     */
    public navigateDetail() {
        this.router.navigate(['/module/KReports/' + this.report.id]);
    }
}
