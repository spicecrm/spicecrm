/**
 * @module ModuleSpiceNotes
 */
import {Component, inject} from '@angular/core';
import {filter, switchMap} from 'rxjs/operators';
import {ObjectActionSetItemBase} from '../../../objectcomponents/interfaces/objectactionsetitembase';
import {backend} from '../../../services/backend.service';
import {modal} from '../../../services/modal.service';
import {toast} from '../../../services/toast.service';

/**
 * standard action NOTE: asks for a text in a simple prompt and adds it as a global SpiceNote to the record of any module
 */
@Component({
    selector: 'spice-notes-add-note-button',
    templateUrl: '../templates/spicenotesaddnotebutton.html',
    standalone: false
})
export class SpiceNotesAddNoteButton extends ObjectActionSetItemBase {

    /**
     * a note only needs the record to be visible
     */
    public aclAction: string = 'view';

    /**
     * prompts for the text of the note
     */
    private modal = inject(modal);

    /**
     * the backend service
     */
    private backend = inject(backend);

    /**
     * confirms the saved note
     */
    private toast = inject(toast);

    /**
     * hidden while the record is edited, a note is added to a saved record
     */
    public get hidden(): boolean {
        return this.model.isEditing;
    }

    /**
     * the base class keeps a hidden flag of its own, this action derives it from the record instead
     * @param value
     */
    public set hidden(value: boolean) {
        this._hidden = value;
    }

    /**
     * disabled without view access or while the record is not saved yet
     */
    public get disabled(): boolean {
        return super.disabled || this.model.isNew || !this.model.id;
    }

    /**
     * prompts for the note and saves it on the record once the user confirms a text
     */
    public execute(): void {
        this.modal.prompt('input_text', null, 'LBL_ADD_NOTE').pipe(
            filter((text: string | boolean) => typeof text == 'string' && !!text.trim()),
            switchMap((text: string) => this.backend.postRequest(`module/${this.model.module}/${this.model.id}/note`, {}, {text: text.trim(), global: true}))
        ).subscribe(() => this.toast.sendToast('LBL_DATA_SAVED', 'success'));
    }
}
