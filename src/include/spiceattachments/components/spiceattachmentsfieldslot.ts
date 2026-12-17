/**
 * @module ModuleSpiceAttachments
 */
import {Component, input, output, signal} from '@angular/core';
import {SpiceAttachmentFieldSlotI} from '../interfaces/spiceattachments.interfaces';

/**
 * the empty place of a named page of a multifile field: choosing or dropping a file there fills exactly this page
 */
@Component({
    selector: 'spice-attachments-field-slot',
    templateUrl: '../templates/spiceattachmentsfieldslot.html',
    standalone: false
})
export class SpiceAttachmentsFieldSlot {
    /**
     * the page the place is for
     */
    public slot = input.required<SpiceAttachmentFieldSlotI>();
    /**
     * true while the record is edited, which lets the user fill the page
     */
    public isEditing = input<boolean>(false);
    /**
     * true when the page is required and the user tried or tries to save without it, which marks the place red
     */
    public isMissing = input<boolean>(false);
    /**
     * shows the place as a tile or as a list row
     */
    public viewMode = input<'tiles' | 'list'>('tiles');
    /**
     * the allowed file types for the file dialog
     */
    public accept = input<string>('');
    /**
     * a unique id for the file input of the place
     */
    public inputId = input.required<string>();

    /**
     * emits the files chosen or dropped for the page
     */
    public files$ = output<FileList>();

    /**
     * true while files are dragged over the place
     */
    public isDragOver = signal<boolean>(false);

    /**
     * accepts a drag over the place
     * @param event
     */
    public onDragOver(event: DragEvent): void {
        if (!this.isEditing()) return;
        event.preventDefault();
        event.stopPropagation();
        this.isDragOver.set(true);
    }

    /**
     * ends the drag highlight
     */
    public onDragLeave(): void {
        this.isDragOver.set(false);
    }

    /**
     * hands the dropped files on for this page, not to the field around it
     * @param event
     */
    public onDrop(event: DragEvent): void {
        if (!this.isEditing()) return;
        event.preventDefault();
        event.stopPropagation();
        this.isDragOver.set(false);
        if (event.dataTransfer?.files?.length) this.files$.emit(event.dataTransfer.files);
    }

    /**
     * hands the chosen files on for this page
     * @param fileList
     */
    public onFilesChosen(fileList: FileList | null): void {
        if (fileList?.length) this.files$.emit(fileList);
    }
}
