/**
 * @module ModuleUsers
 */
import {Component, ChangeDetectionStrategy} from "@angular/core";

/**
 * render the content of the field with a form element style
 */
@Component({
    selector: "system-preferences-panel-item-edit",
    templateUrl: "../templates/systempreferencespanelitemedit.html",
    changeDetection: ChangeDetectionStrategy.Eager,
    standalone: false
})
export class SystemPreferencesPanelItemEdit {
}
