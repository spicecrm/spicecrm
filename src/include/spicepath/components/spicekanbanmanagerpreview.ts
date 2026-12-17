import {Component, Input, ChangeDetectionStrategy} from '@angular/core';

@Component({
    selector: 'spice-kanban-manager-preview',
    templateUrl: '../templates/spicekanbanmanagerpreview.html',
    changeDetection: ChangeDetectionStrategy.Eager,
    standalone: false
})

export class SpiceKanbanManagerPreview{

    @Input() active: any;

}
