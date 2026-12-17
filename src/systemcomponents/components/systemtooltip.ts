/**
 * @module SystemComponents
 */
import {Component, input} from '@angular/core';

/**
 * info icon that shows the given text in a popover on hover, positioned to stay inside the viewport
 */
@Component({
    selector: 'system-tooltip',
    templateUrl: '../templates/systemtooltip.html',
    standalone: false
})
export class SystemTooltip {

    /**
     * the text shown in the popover
     */
    public tooltiptext = input<string>('');
}
