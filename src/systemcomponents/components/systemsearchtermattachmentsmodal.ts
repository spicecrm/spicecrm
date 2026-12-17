/**
 * @module SystemComponents
 */
import {ChangeDetectionStrategy, Component, input, linkedSignal, output} from '@angular/core';

/**
 * dialog to enter and edit the search term the attachments of the records are searched by
 */
@Component({
    selector: 'system-search-term-attachments-modal',
    templateUrl: '../templates/systemsearchtermattachmentsmodal.html',
    changeDetection: ChangeDetectionStrategy.OnPush,
    standalone: false
})
export class SystemSearchTermAttachmentsModal {

    /**
     * the search term the dialog opens with
     */
    public searchTerm = input<string>('');

    /**
     * emits the entered search term, empty when it is cleared, nothing when the dialog is cancelled
     */
    public response = output<string>();

    /**
     * the search term while it is edited
     */
    public term = linkedSignal(() => this.searchTerm());

    /**
     * modal wrapper, set by the modal service when the component is created
     */
    public self: any;

    /**
     * hand the entered search term back and close
     */
    public confirm(): void {
        this.response.emit(this.term().trim());
        this.self.destroy();
    }

    /**
     * hand back an empty search term, so the attachments are no longer searched, and close
     */
    public clear(): void {
        this.response.emit('');
        this.self.destroy();
    }

    /**
     * close without changing the search term
     */
    public close(): void {
        this.self.destroy();
    }
}
