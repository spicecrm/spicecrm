/**
 * @module ModuleSpiceNotes
 */
import {Component, input} from '@angular/core';

/**
 * the round picture of the author of a note, a placeholder icon while they have none
 */
@Component({
    selector: 'spice-note-avatar',
    templateUrl: '../templates/spicenoteavatar.html',
    standalone: false
})
export class SpiceNoteAvatar {

    /**
     * the image as a data url, empty for the placeholder
     */
    public image = input<string>();

    /**
     * small for a comment, medium for a note
     */
    public size = input<'small' | 'medium'>('medium');
}
