/**
 * @module SystemComponents
 */
import {Component, ChangeDetectionStrategy} from '@angular/core';

@Component({
    selector: 'system-component-missing',
    templateUrl: '../templates/systemcomponentmissing.html',
    changeDetection: ChangeDetectionStrategy.Eager,
    standalone: false
})
export class SystemComponentMissing {

    public component: string = '';

}
