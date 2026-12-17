/**
 * @module ModuleSpiceNotes
 */
import {Component, inject, OnInit, signal, WritableSignal} from '@angular/core';
import {session} from '../../../services/session.service';
import {SpiceNotePublishI} from '../interfaces/spicenotes.interfaces';
import {SpiceNotesService} from '../services/spicenotes.service';

/**
 * the note feed of a record: a publisher for a new private or global note and the notes with their comments
 */
@Component({
    templateUrl: '../templates/spicenotes.html',
    providers: [SpiceNotesService],
    standalone: false
})
export class SpiceNotes implements OnInit {

    /**
     * the note feed of the record
     */
    public notes = inject(SpiceNotesService);

    /**
     * the current user, whose picture the publisher shows
     */
    private session = inject(session);

    /**
     * true while a new note is saved
     */
    public isSaving: WritableSignal<boolean> = signal<boolean>(false);

    /**
     * the picture of the current user, the one of the record behind them if they have one
     */
    public currentUserImage: string = this.session.authData.parent?.image ?? this.session.authData.user?.user_image;

    /**
     * loads the notes of the record
     */
    public ngOnInit(): void {
        this.notes.load();
    }

    /**
     * saves a new note
     * @param publish
     */
    public addNote(publish: SpiceNotePublishI): void {
        this.isSaving.set(true);
        this.notes.add(publish).subscribe({
            next: () => this.isSaving.set(false),
            error: () => this.isSaving.set(false)
        });
    }
}
