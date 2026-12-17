/**
 * @module SystemComponents
 */
import {Component, input} from '@angular/core';
import {ngModelProvider, SystemInputGeneric} from './systeminputgeneric';

/**
 * ngModel two way binding component - an icon button toggling between union (false, both circles filled: any of the conditions applies) and intersection (true, only the overlap filled: all of them apply)
 */
@Component({
    selector: 'system-venn-toggle-button',
    templateUrl: '../templates/systemvenntogglebutton.html',
    providers: [ngModelProvider(SystemVennToggleButton)],
    standalone: false
})
export class SystemVennToggleButton extends SystemInputGeneric<boolean> {

    /**
     * the label shown as tooltip while the union is set
     */
    public unionTitle = input<string>('LBL_OR');

    /**
     * the label shown as tooltip while the intersection is set
     */
    public intersectionTitle = input<string>('LBL_AND');

    /**
     * switches between union and intersection and reports the new value
     */
    public toggle(): void {
        this.setValue(!this.value());
        this.onTouched();
    }
}
