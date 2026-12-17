/**
 * @module ModuleSpiceNotes
 */
import {computed, inject, Injectable, Signal, signal, WritableSignal} from '@angular/core';
import {Observable} from 'rxjs';
import {map} from 'rxjs/operators';
import {backend} from '../../../services/backend.service';
import {broadcast} from '../../../services/broadcast.service';
import {model} from '../../../services/model.service';
import {SpiceNoteI, SpiceNotePublishI} from '../interfaces/spicenotes.interfaces';

/**
 * holds the note feed of one record, provided by the feed so its notes, replies and publishers share it
 */
@Injectable()
export class SpiceNotesService {

    /**
     * the record the notes belong to
     */
    private model = inject(model);

    /**
     * the backend service
     */
    private backend = inject(backend);

    /**
     * the app wide event bus, the panel header reads the count from it
     */
    private broadcast = inject(broadcast);

    /**
     * the top level notes, newest first, each with its replies
     */
    public notes: WritableSignal<SpiceNoteI[]> = signal<SpiceNoteI[]>([]);

    /**
     * true while the notes are loaded
     */
    public isLoading: WritableSignal<boolean> = signal<boolean>(false);

    /**
     * the number of top level notes, what the panel header shows
     */
    public count: Signal<number> = computed(() => this.notes().length);

    /**
     * the base url of the notes of the record
     */
    private get notesUrl(): string {
        return `module/${this.model.module}/${this.model.id}/note`;
    }

    /**
     * loads the notes of the record
     */
    public load(): void {
        this.isLoading.set(true);
        this.backend.getRequest(this.notesUrl).subscribe({
            next: (notes: SpiceNoteI[]) => {
                this.notes.set(notes ?? []);
                this.isLoading.set(false);
                this.broadcastCount();
            },
            error: () => this.isLoading.set(false)
        });
    }

    /**
     * posts a new top level note, or a reply when a parent is given
     * @param publish
     * @param parent
     */
    public add(publish: SpiceNotePublishI, parent?: SpiceNoteI): Observable<SpiceNoteI> {
        return this.backend.postRequest(this.notesUrl, {}, {text: publish.text, global: publish.global, parent_id: parent?.id}).pipe(
            map((saved: SpiceNoteI[]) => {
                const note = saved[0];

                if (parent) {
                    this.replaceNote(parent.id, top => ({...top, replies: [...top.replies, note]}));
                } else {
                    this.notes.update(notes => [note, ...notes]);
                    this.broadcastCount();
                }

                return note;
            })
        );
    }

    /**
     * saves the changed text and visibility of a note
     * @param note
     * @param publish
     */
    public update(note: SpiceNoteI, publish: SpiceNotePublishI): Observable<SpiceNoteI> {
        return this.backend.postRequest(`${this.notesUrl}/${note.id}`, {}, {text: publish.text, global: publish.global}).pipe(
            map(() => {
                const updated = {...note, text: publish.text, global: note.parent_id ? note.global : publish.global};
                this.storeNote(updated);
                return updated;
            })
        );
    }

    /**
     * deletes a note, a top level note together with its replies
     * @param note
     */
    public delete(note: SpiceNoteI): void {
        this.backend.deleteRequest(`${this.notesUrl}/${note.id}`).subscribe(() => {
            if (note.parent_id) {
                this.replaceNote(note.parent_id, top => ({...top, replies: top.replies.filter(reply => reply.id != note.id)}));
                return;
            }

            this.notes.update(notes => notes.filter(existing => existing.id != note.id));
            this.broadcastCount();
        });
    }

    /**
     * puts a changed note back into the feed, as a top level note or as the reply of one
     * @param note
     */
    private storeNote(note: SpiceNoteI): void {
        if (note.parent_id) {
            this.replaceNote(note.parent_id, top => ({...top, replies: top.replies.map(reply => reply.id == note.id ? note : reply)}));
            return;
        }

        this.replaceNote(note.id, top => ({...note, replies: top.replies.map(reply => ({...reply, global: note.global}))}));
    }

    /**
     * replaces the top level note with the given id by what the change makes of it
     * @param noteId
     * @param change
     */
    private replaceNote(noteId: string, change: (note: SpiceNoteI) => SpiceNoteI): void {
        this.notes.update(notes => notes.map(note => note.id == noteId ? change(note) : note));
    }

    /**
     * tells the panel header how many notes the record has
     */
    private broadcastCount(): void {
        this.broadcast.broadcastMessage('spicenotes.loaded', {module: this.model.module, id: this.model.id, spicenotescount: this.count()});
    }
}
