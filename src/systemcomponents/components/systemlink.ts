/**
 * @module SystemComponents
 */
import {Component, Output, EventEmitter, ChangeDetectionStrategy} from '@angular/core';

@Component({
    selector: 'system-link',
    templateUrl: '../templates/systemlink.html',
    changeDetection: ChangeDetectionStrategy.Eager,
    standalone: false
})
export class SystemLink {

    @Output() public click: EventEmitter<any> = new EventEmitter<any>();

    public clicked(event) {
        this.click.emit(event);
    }


}
