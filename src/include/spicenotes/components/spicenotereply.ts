/**
 * @module ModuleSpiceNotes
 */
import {Component, computed, inject, input, Signal, signal, WritableSignal} from '@angular/core';
import {filter} from 'rxjs/operators';
import {modal} from '../../../services/modal.service';
import {SpiceNoteI, SpiceNotePublishI} from '../interfaces/spicenotes.interfaces';
import {SpiceNotesService} from '../services/spicenotes.service';

declare var moment: any;

/**
 * one comment below a note, changeable by its author
 */
@Component({
    selector: 'spice-note-reply',
    templateUrl: '../templates/spicenotereply.html',
    standalone: false
})
export class SpiceNoteReply {

    /**
     * the comment
     */
    public note = input.required<SpiceNoteI>();

    /**
     * the note feed the comment is saved through
     */
    private notes = inject(SpiceNotesService);

    /**
     * asks before the comment is deleted
     */
    private modal = inject(modal);

    /**
     * true while the comment is changed
     */
    public isEditing: WritableSignal<boolean> = signal<boolean>(false);

    /**
     * true while the changed comment is saved
     */
    public isSaving: WritableSignal<boolean> = signal<boolean>(false);

    /**
     * true when the current user may change the comment
     */
    public canChange: Signal<boolean> = computed(() => this.note().own == '1');

    /**
     * how long ago the comment was written
     */
    public timeFromNow: Signal<string> = computed(() => moment.utc(this.note().date).fromNow());

    /**
     * saves the changed comment
     * @param publish
     */
    public save(publish: SpiceNotePublishI): void {
        this.isSaving.set(true);
        this.notes.update(this.note(), publish).subscribe({
            next: () => {
                this.isSaving.set(false);
                this.isEditing.set(false);
            },
            error: () => this.isSaving.set(false)
        });
    }

    /**
     * deletes the comment after the user confirmed it
     */
    public delete(): void {
        this.modal.confirm('MSG_DELETE_CONFIRM', 'MSG_DELETE_RECORD').pipe(filter(Boolean)).subscribe(() => this.notes.delete(this.note()));
    }
}
