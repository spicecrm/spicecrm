/**
 * @module SystemComponents
 */
import {Component, Input, ChangeDetectionStrategy} from "@angular/core";

@Component({
    selector: "system-trend-indicator",
    templateUrl: "../templates/systemtrendindicator.html",
    changeDetection: ChangeDetectionStrategy.Eager,
    standalone: false
})
export class SystemTrendIndicator {
    @Input() public trend: 'neutral'|'down'|'up' = 'neutral';

}

