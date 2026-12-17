/**
 * @module AdminComponentsModule
 */
import {Component, Output, EventEmitter, ChangeDetectionStrategy} from '@angular/core';
import {language} from '../../services/language.service';

@Component({
    selector: 'administration-system-sessionviewer-details',
    templateUrl: '../templates/administrationsystemsessionviewerdetails.html',
    changeDetection: ChangeDetectionStrategy.Eager,
    standalone: false
})
export class AdministrationSystemSessionViewerDetails {

    /**
     * reference to the modal itself
     */
    public self: any;

    constructor(public language: language) {
    }

    public sessionHash: string;
    public sessionData: any;
    public isCurrent: boolean = false;

    @Output() deleteitem: EventEmitter<boolean> = new EventEmitter<boolean>();

    get displayData() {
        return this.sessionData ? JSON.stringify(this.sessionData, null, '\t') : ''
    }

    public delete() {
        if (this.isCurrent) return;
        this.deleteitem.emit(true);
        this.close();
    }

    public close() {
        this.self.destroy();
    }
}
