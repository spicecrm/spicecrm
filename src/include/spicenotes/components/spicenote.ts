/**
 * @module ModuleSpiceNotes
 */
import {Component, computed, inject, input, Signal, signal, WritableSignal} from '@angular/core';
import {filter} from 'rxjs/operators';
import {modal} from '../../../services/modal.service';
import {session} from '../../../services/session.service';
import {SpiceNoteI, SpiceNotePublishI} from '../interfaces/spicenotes.interfaces';
import {SpiceNotesService} from '../services/spicenotes.service';

declare var moment: any;

/**
 * one note of the feed with its comments, the author can change or delete it and every user who sees it can comment
 */
@Component({
    selector: 'spice-note',
    templateUrl: '../templates/spicenote.html',
    standalone: false
})
export class SpiceNote {

    /**
     * the note with its comments
     */
    public note = input.required<SpiceNoteI>();

    /**
     * the note feed the note and its comments are saved through
     */
    private notes = inject(SpiceNotesService);

    /**
     * asks before the note is deleted
     */
    private modal = inject(modal);

    /**
     * the current user, whose picture the comment publisher shows
     */
    private session = inject(session);

    /**
     * true while the note is changed
     */
    public isEditing: WritableSignal<boolean> = signal<boolean>(false);

    /**
     * true while the comment publisher is open
     */
    public isCommenting: WritableSignal<boolean> = signal<boolean>(false);

    /**
     * true while a change or a comment is saved
     */
    public isSaving: WritableSignal<boolean> = signal<boolean>(false);

    /**
     * the picture of the current user, the one of the record behind them if they have one
     */
    public currentUserImage: string = this.session.authData.parent?.image ?? this.session.authData.user?.user_image;

    /**
     * true when the current user may change the note
     */
    public canChange: Signal<boolean> = computed(() => this.note().own == '1');

    /**
     * how long ago the note was written
     */
    public timeFromNow: Signal<string> = computed(() => moment.utc(this.note().date).fromNow());

    /**
     * the label after the number of comments, singular for one comment
     */
    public commentCountLabel: Signal<string> = computed(() => this.note().replies.length == 1 ? 'LBL_COMMENT' : 'LBL_COMMENTS');

    /**
     * true while the comments area below the note is shown
     */
    public showsComments: Signal<boolean> = computed(() => this.note().replies.length > 0 || this.isCommenting());

    /**
     * saves the changed note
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
     * saves a comment on the note
     * @param publish
     */
    public comment(publish: SpiceNotePublishI): void {
        this.isSaving.set(true);
        this.notes.add(publish, this.note()).subscribe({
            next: () => {
                this.isSaving.set(false);
                this.isCommenting.set(false);
            },
            error: () => this.isSaving.set(false)
        });
    }

    /**
     * deletes the note with all its comments after the user confirmed it
     */
    public delete(): void {
        this.modal.confirm('MSG_DELETE_CONFIRM', 'MSG_DELETE_RECORD').pipe(filter(Boolean)).subscribe(() => this.notes.delete(this.note()));
    }
}
