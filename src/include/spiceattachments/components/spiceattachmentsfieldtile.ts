/**
 * @module ModuleSpiceAttachments
 */
import {Component, computed, DestroyRef, effect, inject, input, output, signal} from '@angular/core';
import {takeUntilDestroyed} from '@angular/core/rxjs-interop';
import {language} from '../../../services/language.service';
import {SpiceAttachmentsService} from '../services/spiceattachments.service';
import {SpiceAttachmentFieldFileI, SpiceAttachmentFieldSlotI, SpiceAttachmentFieldTileI} from '../interfaces/spiceattachments.interfaces';

/**
 * one file of a multifile field as a tile or a list row: preview picture or file icon, page badge, name, size, upload progress or error, and its actions
 */
@Component({
    selector: 'spice-attachments-field-tile',
    templateUrl: '../templates/spiceattachmentsfieldtile.html',
    standalone: false
})
export class SpiceAttachmentsFieldTile {
    /**
     * the file or upload shown
     */
    public tile = input.required<SpiceAttachmentFieldTileI>();
    /**
     * the pages of the field, offered in the menu to mark the file as one of them
     */
    public slots = input<SpiceAttachmentFieldSlotI[]>([]);
    /**
     * true when no preview shows the field, which offers to open the file in the viewer
     */
    public canPreview = input<boolean>(false);
    /**
     * true while the record is edited, which offers the menu
     */
    public isEditing = input<boolean>(false);
    /**
     * shows the file as a tile or as a list row
     */
    public viewMode = input<'tiles' | 'list'>('tiles');
    /**
     * the module of the record, to load the thumbnail
     */
    public module = input<string>('');
    /**
     * the id of the record, to load the thumbnail
     */
    public recordId = input<string>('');
    /**
     * the field, to load the thumbnail
     */
    public fieldname = input<string>('');

    /**
     * emits when the file is clicked, to open it in the viewer
     */
    public preview$ = output<void>();
    /**
     * emits to download the file
     */
    public download$ = output<void>();
    /**
     * emits to rename the file
     */
    public rename$ = output<void>();
    /**
     * emits to replace the file
     */
    public replace$ = output<void>();
    /**
     * emits the key of the page to mark the file as
     */
    public markAs$ = output<string>();
    /**
     * emits to remove the file
     */
    public remove$ = output<void>();
    /**
     * emits to upload a failed file again
     */
    public retry$ = output<void>();
    /**
     * emits to discard a failed upload
     */
    public discard$ = output<void>();

    /**
     * the preview picture as a data or object url, empty when the file has none
     */
    public thumbnailUrl = signal<string>('');

    /**
     * the file of the tile, undefined while it is uploaded
     */
    public file = computed<SpiceAttachmentFieldFileI | undefined>(() => {
        const tile = this.tile();
        return tile.kind == 'file' ? tile.file : undefined;
    });

    /**
     * the page the tile shows, if any
     */
    public slot = computed<SpiceAttachmentFieldSlotI | undefined>(() => {
        const tile = this.tile();
        return tile.kind == 'file' || tile.kind == 'upload' ? tile.slot : undefined;
    });

    /**
     * the name shown on the tile
     */
    public filename = computed<string>(() => {
        const tile = this.tile();
        if (tile.kind == 'file') return tile.file.filename;
        return tile.kind == 'upload' ? tile.upload.file.name : '';
    });

    /**
     * the mime type, for the file icon
     */
    public mimeType = computed<string>(() => {
        const tile = this.tile();
        if (tile.kind == 'file') return tile.file.file_mime_type;
        return tile.kind == 'upload' ? tile.upload.file.type : '';
    });

    /**
     * the size for display
     */
    public size = computed<string>(() => {
        const tile = this.tile();
        if (tile.kind == 'file') return this.attachmentsService.formatSize(tile.file.filesize);
        return tile.kind == 'upload' ? this.attachmentsService.formatSize(tile.upload.file.size) : '';
    });

    /**
     * the upload progress in percent, undefined for a stored file
     */
    public progress = computed<number | undefined>(() => {
        const tile = this.tile();
        return tile.kind == 'upload' && !tile.upload.failed ? tile.upload.progress : undefined;
    });

    /**
     * true when the upload failed
     */
    public isFailed = computed<boolean>(() => {
        const tile = this.tile();
        return tile.kind == 'upload' && tile.upload.failed;
    });

    /**
     * the rotation the preview picture is shown with, as a css transform
     */
    public rotation = computed<string>(() => `rotate(${this.file()?.rotation ?? 0}deg)`);

    /**
     * the pages the menu offers to mark the file as, all but the one it already is, with their menu text
     */
    public markableSlots = computed<{key: string, text: string}[]>(() => this.slots()
        .filter(slot => slot.key != this.file()?.slot)
        .map(slot => ({key: slot.key, text: this.language.getLabelFormatted('LBL_MARK_AS', [this.language.getLabel(slot.label)])})));

    /**
     * loads the thumbnail
     */
    private attachmentsService = inject(SpiceAttachmentsService);
    /**
     * translates the menu texts
     */
    private language = inject(language);
    /**
     * ends the thumbnail loading with the tile
     */
    private destroyRef = inject(DestroyRef);

    /**
     * keeps the preview picture in line with the file: the local picture of an upload, the stored thumbnail of a file
     */
    private loadThumbnail = effect(onCleanup => {
        const tile = this.tile();

        if (tile.kind == 'upload') {
            this.thumbnailUrl.set(tile.upload.preview ?? '');
            return;
        }

        if (tile.kind != 'file') return;

        const subscription = this.attachmentsService.thumbnail(this.module(), this.recordId(), this.fieldname(), tile.file)
            .pipe(takeUntilDestroyed(this.destroyRef))
            .subscribe(url => this.thumbnailUrl.set(url));
        onCleanup(() => subscription.unsubscribe());
    });
}
