/**
 * @module ModuleSpiceNotes
 */
import {Component, output} from '@angular/core';

/**
 * the dropdown in the corner of a note or comment offering to edit or delete it
 */
@Component({
    selector: 'spice-note-action-menu',
    templateUrl: '../templates/spicenoteactionmenu.html',
    standalone: false
})
export class SpiceNoteActionMenu {

    /**
     * emits when the user picks edit
     */
    public edit$ = output<void>();

    /**
     * emits when the user picks delete
     */
    public delete$ = output<void>();
}
