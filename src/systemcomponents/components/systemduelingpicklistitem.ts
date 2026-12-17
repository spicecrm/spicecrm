/**
 * @module SystemComponents
 */
import {
  Component, Input,
  ChangeDetectionStrategy
} from "@angular/core";

/**
 * a simple component to be used as component in system-dueling-picklist ....usage see there
 */
@Component({
    selector: "system-dueling-picklist-item",
    template: "",
    changeDetection: ChangeDetectionStrategy.Eager,
    standalone: false
})
export class SystemDuelingPicklistItem  {

    /**
     * the value of the item
     */
    @Input() public id: string = '';

    /**
     * the value of the item
     */
    @Input() public label: string = '';

}
