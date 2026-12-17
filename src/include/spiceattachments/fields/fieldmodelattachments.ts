/**
 * @module ModuleSpiceAttachments
 */
import {ChangeDetectorRef, Component, computed, DestroyRef, effect, ElementRef, inject, Injector, OnDestroy, OnInit, signal, viewChild, WritableSignal} from '@angular/core';
import {takeUntilDestroyed} from '@angular/core/rxjs-interop';
import {CdkDragDrop} from '@angular/cdk/drag-drop';
import {BehaviorSubject} from 'rxjs';
import {fieldGeneric} from '../../../objectfields/components/fieldgeneric';
import {modal} from '../../../services/modal.service';
import {SpiceAttachmentsService} from '../services/spiceattachments.service';
import {SpiceAttachmentsFieldViewerModal} from '../components/spiceattachmentsfieldviewermodal';
import {
    SpiceAttachmentFieldConfigI,
    SpiceAttachmentFieldFileI,
    SpiceAttachmentFieldSlotI,
    SpiceAttachmentFieldTileI,
    SpiceAttachmentFieldUploadI
} from '../interfaces/spiceattachments.interfaces';

/**
 * field of type multifile: several attachments as tiles or a list, with named pages, upload progress and reordering
 */
@Component({
    selector: 'field-model-attachments',
    templateUrl: '../templates/fieldmodelattachments.html',
    standalone: false
})
export class fieldModelAttachments extends fieldGeneric implements OnInit, OnDestroy {
    /**
     * the files listed in the field
     */
    public files = signal<SpiceAttachmentFieldFileI[]>([]);

    /**
     * the files being uploaded
     */
    public uploads = signal<SpiceAttachmentFieldUploadI[]>([]);

    /**
     * the named pages of the field as they apply to the record right now
     */
    public slots = signal<SpiceAttachmentFieldSlotI[]>([]);

    /**
     * true while the record is edited
     */
    public isEditing = signal<boolean>(false);

    /**
     * shows the files as tiles or as a list
     */
    public viewMode = signal<'tiles' | 'list'>('tiles');

    /**
     * the files removed last, with their positions, until they are restored or the next ones are removed
     */
    public removed = signal<{file: SpiceAttachmentFieldFileI, index: number}[]>([]);

    /**
     * a notice under the field, e.g. for a file of a type that is not allowed
     */
    public notice = signal<string>('');

    /**
     * the number of files dragged over the field, 0 when nothing is dragged
     */
    public dragFileCount = signal<number>(0);

    /**
     * the number of previews showing the field, a file is opened in the viewer only when there is none
     */
    public previewCount: WritableSignal<number> = signal<number>(0);



    /**
     * the tiles in display order: the pages, the other files and uploads, and the tile to add a file
     */
    public tiles = computed<SpiceAttachmentFieldTileI[]>(() => this.buildTiles());

    /**
     * the required pages
     */
    public requiredSlots = computed<SpiceAttachmentFieldSlotI[]>(() => this.slots().filter(slot => slot.required));

    /**
     * the required pages the field holds no file for
     */
    public missingSlots = computed<SpiceAttachmentFieldSlotI[]>(() => this.requiredSlots().filter(slot => !this.files().some(file => file.slot == slot.key)));

    /**
     * true while at least one upload runs
     */
    public isUploading = computed<boolean>(() => this.uploads().some(upload => !upload.failed));

    /**
     * true while another file may be added
     */
    public canAddFile = computed<boolean>(() => !this.config.maxfiles || this.files().length + this.uploads().length < this.config.maxfiles);

    /**
     * the counter of required pages in the header, e.g. 1 von 2 Pflichtseiten
     */
    public requiredCounter = computed<string>(() => this.requiredSlots().length == 0 ? '' : this.language.getLabelFormatted('LBL_X_OF_Y_REQUIRED_SIDES', [this.requiredSlots().length - this.missingSlots().length, this.requiredSlots().length]));

    /**
     * the notice under the field after a file was removed
     */
    public removedText = computed<string>(() => this.removed().length == 0 ? '' : this.language.getLabelFormatted('LBL_FILE_REMOVED', [this.removed().map(removed => removed.file.filename).join(', ')]));

    /**
     * the text shown while files are dragged over the field
     */
    public dropText = computed<string>(() => this.language.getLabelFormatted('LBL_DROP_TO_ADD_N_FILES', [this.dragFileCount()]));

    /**
     * the hint under the field with the allowed types, the size limit and how to reorder
     */
    public hint = computed<string>(() => {
        const parts = [this.attachmentsService.acceptHint(this.config.accept)];
        if (this.attachmentsService.maxUploadSize) {
            parts.push(`${this.language.getLabel('LBL_MAX')} ${this.attachmentsService.formatSize(this.attachmentsService.maxUploadSize)} ${this.language.getLabel('LBL_PER_FILE')}`);
        }
        if (this.isEditing() && this.config.reorder !== false && this.files().some(file => !this.slotOf(file))) {
            parts.push(this.language.getLabel('LBL_REORDER_BY_DRAGGING'));
        }
        return parts.filter(part => !!part).join(' · ');
    });

    /**
     * the file input used to replace a file
     */
    private replaceInput = viewChild<ElementRef<HTMLInputElement>>('replaceinput');

    /**
     * the md5 of the file the replace dialog was opened for
     */
    private replaceTarget: string | null = null;

    /**
     * the key the field shares its selection and pages under
     */
    private fieldKey: string = '';

    /**
     * uploads, thumbnails and the shared state of field and preview
     */
    private attachmentsService = inject(SpiceAttachmentsService);
    /**
     * asks for a new name and opens the viewer
     */
    private modal = inject(modal);
    /**
     * repaints the field when the record changes or switches between view and edit
     */
    private cdRef = inject(ChangeDetectorRef);
    /**
     * hands the record to the viewer
     */
    private injector = inject(Injector);
    /**
     * ends the subscriptions with the field
     */
    private destroyRef = inject(DestroyRef);

    /**
     * blocks saving while a required page is missing or an upload runs, through the messages of the field
     */
    private updateMessages = effect(() => {
        const messages: string[] = [];

        if (this.isEditing()) {
            if (this.isUploading()) messages.push(this.language.getLabel('MSG_UPLOAD_IN_PROGRESS'));
            this.missingSlots().forEach(slot => messages.push(this.language.getLabelFormatted('MSG_REQUIRED_SIDE_MISSING', [this.language.getLabel(slot.label)])));
        }

        if (messages.length > 0) {
            this.model.setFieldMessage('error', messages.join(' '), this.fieldname, 'multifile');
        } else {
            this.model.resetFieldMessages(this.fieldname, 'error', 'multifile');
        }
    });

    /**
     * hands the pages of the field to its preview
     */
    private shareSlots = effect(() => {
        const slots = this.slots();
        if (this.fieldKey) this.attachmentsService.slots(this.fieldKey).set(slots);
    });

    /**
     * the configuration of the field in its fieldset
     */
    get config(): SpiceAttachmentFieldConfigI {
        return this.fieldconfig ?? {};
    }

    /**
     * reads the files and pages from the record and keeps them in line with it
     */
    public ngOnInit(): void {
        super.ngOnInit();

        this.fieldKey = this.attachmentsService.fieldKey(this.model.module, this.model.id, this.fieldname);
        this.previewCount = this.attachmentsService.previewCount(this.fieldKey);
        this.viewMode.set(this.storedViewMode() ?? this.config.viewmode ?? 'tiles');
        this.readRecord();

        this.model.data$.pipe(takeUntilDestroyed(this.destroyRef)).subscribe(() => {
            this.readRecord();
            this.cdRef.markForCheck();
        });
        this.view.mode$.pipe(takeUntilDestroyed(this.destroyRef)).subscribe(() => {
            this.isEditing.set(this.isEditMode());
            this.cdRef.markForCheck();
        });
    }

    /**
     * releases the local pictures of running uploads and the messages of the field
     */
    public ngOnDestroy(): void {
        this.uploads().forEach(upload => upload.preview && URL.revokeObjectURL(upload.preview));
        this.model.resetFieldMessages(this.fieldname, 'error', 'multifile');
        super.ngOnDestroy();
    }

    /**
     * the page definition of a file, undefined for a file without a page of the current configuration
     * @param file
     */
    public slotOf(file: SpiceAttachmentFieldFileI): SpiceAttachmentFieldSlotI | undefined {
        return file.slot ? this.slots().find(slot => slot.key == file.slot) : undefined;
    }

    /**
     * the key a tile is tracked by in the list
     * @param tile
     */
    public tileKey(tile: SpiceAttachmentFieldTileI): string {
        switch (tile.kind) {
            case 'file': return 'file:' + tile.file.filemd5;
            case 'upload': return 'upload:' + tile.upload.id;
            case 'slot': return 'slot:' + tile.slot.key;
            default: return 'add';
        }
    }

    /**
     * true when the tile may be dragged to another place: a file without a page while the record is edited
     * @param tile
     */
    public isDraggable(tile: SpiceAttachmentFieldTileI): boolean {
        return this.isEditing() && this.config.reorder !== false && tile.kind == 'file' && !this.slotOf(tile.file);
    }

    /**
     * switches between tiles and list and remembers the choice for the field
     * @param mode
     */
    public setViewMode(mode: 'tiles' | 'list'): void {
        this.viewMode.set(mode);
        try {
            localStorage.setItem(this.viewModeStorageKey(), mode);
        } catch {
            // the choice is only a convenience, a browser without storage simply starts with the configured view
        }
    }

    /**
     * uploads the picked or dropped files, the first one into the given page; refuses files of a type that is not allowed or above the size limit
     * @param fileList
     * @param slotKey the page to fill, none to add the files at the end
     */
    public addFiles(fileList: FileList | File[] | null, slotKey?: string): void {
        const notices: string[] = [];

        for (const file of Array.from(fileList ?? [])) {
            if (!this.attachmentsService.isAccepted(file, this.config.accept)) {
                notices.push(this.language.getLabelFormatted('MSG_FILETYPE_NOT_ALLOWED', [file.name]));
                continue;
            }
            if (this.attachmentsService.exceedsMaxSize(file)) {
                notices.push(this.language.getLabelFormatted('LBL_EXCEEDS_MAX_UPLOADFILESIZE', [file.name, this.attachmentsService.formatSize(this.attachmentsService.maxUploadSize)]));
                continue;
            }
            if (!slotKey && !this.canAddFile()) break;

            this.startUpload({id: this.model.generateGuid(), file, slot: slotKey, progress: 0, failed: false, preview: file.type.startsWith('image/') ? URL.createObjectURL(file) : undefined});
            slotKey = undefined;
        }

        this.notice.set(notices.join(' '));
    }

    /**
     * uploads a failed file again
     * @param upload
     */
    public retry(upload: SpiceAttachmentFieldUploadI): void {
        this.uploads.update(uploads => uploads.filter(running => running.id != upload.id));
        this.startUpload({...upload, progress: 0, failed: false});
    }

    /**
     * drops a failed upload
     * @param upload
     */
    public discard(upload: SpiceAttachmentFieldUploadI): void {
        if (upload.preview) URL.revokeObjectURL(upload.preview);
        this.uploads.update(uploads => uploads.filter(running => running.id != upload.id));
    }

    /**
     * opens a file in the viewer dialog, only for layouts that show no preview next to the field
     * @param file
     */
    public preview(file: SpiceAttachmentFieldFileI): void {
        if (this.previewCount() > 0) return;

        this.modal.openStaticModal(SpiceAttachmentsFieldViewerModal, true, this.injector).subscribe(modalRef => {
            modalRef.instance.startMd5 = file.filemd5;
            modalRef.instance.fieldname = this.fieldname;
        });
    }

    /**
     * keyboard on a tile: enter opens the viewer, delete removes
     * @param event
     * @param file
     */
    public onTileKeydown(event: KeyboardEvent, file: SpiceAttachmentFieldFileI): void {
        switch (event.key) {
            case 'Enter':
                this.preview(file);
                break;
            case 'Delete':
                if (this.isEditing()) this.remove([file]);
                break;
            default:
                return;
        }
        event.preventDefault();
    }

    /**
     * downloads a file
     * @param file
     */
    public download(file: SpiceAttachmentFieldFileI): void {
        this.attachmentsService.loadFieldFile(this.model.module, this.model.id, this.fieldname, file).subscribe(loaded => this.attachmentsService.downloadFile(loaded));
    }

    /**
     * removes files from the field, they can be restored until others are removed; the stored files are kept
     * @param files
     */
    public remove(files: SpiceAttachmentFieldFileI[]): void {
        const md5s = files.map(file => file.filemd5);
        this.removed.set(this.files().map((file, index) => ({file, index})).filter(listed => md5s.includes(listed.file.filemd5)));
        this.storeFiles(this.files().filter(listed => !md5s.includes(listed.filemd5)));
    }

    /**
     * puts the files removed last back where they were
     */
    public undoRemove(): void {
        const files = [...this.files()];
        this.removed().forEach(removed => files.splice(Math.min(removed.index, files.length), 0, removed.file));
        this.removed.set([]);
        this.storeFiles(files);
    }

    /**
     * asks for a new name of the file, which only changes the name in the field
     * @param file
     */
    public rename(file: SpiceAttachmentFieldFileI): void {
        this.modal.input(this.language.getLabel('LBL_RENAME'), file.filename, null, file.filename).subscribe(name => {
            if (!name || name == file.filename) return;
            this.storeFiles(this.files().map(listed => listed.filemd5 == file.filemd5 ? {...listed, filename: name} : listed));
        });
    }

    /**
     * opens the file dialog to replace a file, the new file takes its page
     * @param file
     */
    public replace(file: SpiceAttachmentFieldFileI): void {
        this.replaceTarget = file.filemd5;
        this.replaceInput()?.nativeElement.click();
    }

    /**
     * uploads the file chosen to replace another one
     * @param fileList
     */
    public onReplaceChosen(fileList: FileList | null): void {
        const target = this.files().find(file => file.filemd5 == this.replaceTarget);
        const file = fileList?.[0];
        this.replaceTarget = null;
        if (!target || !file) return;

        if (!this.attachmentsService.isAccepted(file, this.config.accept)) {
            this.notice.set(this.language.getLabelFormatted('MSG_FILETYPE_NOT_ALLOWED', [file.name]));
            return;
        }
        this.startUpload({id: this.model.generateGuid(), file, slot: target.slot, replaces: target.filemd5, progress: 0, failed: false, preview: file.type.startsWith('image/') ? URL.createObjectURL(file) : undefined});
    }

    /**
     * marks a file as a page, taking the page from the file that held it
     * @param file
     * @param slotKey
     */
    public markAs(file: SpiceAttachmentFieldFileI, slotKey: string): void {
        this.storeFiles(this.files().map(listed => {
            if (listed.filemd5 == file.filemd5) return {...listed, slot: slotKey};
            if (listed.slot == slotKey) return {...listed, slot: undefined};
            return listed;
        }));
    }

    /**
     * moves a file without a page before or after another one, the pages keep their place
     * @param event
     */
    public onReorder(event: CdkDragDrop<SpiceAttachmentFieldTileI[]>): void {
        const dragged: SpiceAttachmentFieldFileI = event.item.data;
        const target = this.tiles()[event.currentIndex];
        if (!dragged || target?.kind != 'file' || this.slotOf(target.file) || target.file.filemd5 == dragged.filemd5) return;

        const files = this.files().filter(file => file.filemd5 != dragged.filemd5);
        const targetIndex = files.findIndex(file => file.filemd5 == target.file.filemd5);
        files.splice(event.currentIndex > event.previousIndex ? targetIndex + 1 : targetIndex, 0, dragged);
        this.storeFiles(files);
    }

    /**
     * shows how many files would be added while they are dragged over the field
     * @param event
     */
    public onFrameDragOver(event: DragEvent): void {
        if (!this.isEditing() || !event.dataTransfer?.types?.includes('Files')) return;
        event.preventDefault();
        this.dragFileCount.set(event.dataTransfer.items?.length || 1);
    }

    /**
     * ends the drag highlight when the files leave the field
     * @param event
     */
    public onFrameDragLeave(event: DragEvent): void {
        const frame = event.currentTarget as HTMLElement;
        if (!frame.contains(event.relatedTarget as Node)) this.dragFileCount.set(0);
    }

    /**
     * adds the files dropped on the field at the end
     * @param event
     */
    public onFrameDrop(event: DragEvent): void {
        if (!this.isEditing()) return;
        event.preventDefault();
        this.dragFileCount.set(0);
        this.addFiles(event.dataTransfer?.files ?? null);
    }

    /**
     * uploads a file, shows it as a tile meanwhile and adds it to the field once it is stored
     * @param upload
     */
    private startUpload(upload: SpiceAttachmentFieldUploadI): void {
        const progress = new BehaviorSubject<number>(0);
        this.uploads.update(uploads => [...uploads, upload]);

        progress.pipe(takeUntilDestroyed(this.destroyRef)).subscribe(value => this.updateUpload(upload.id, {progress: Math.floor(value)}));

        this.attachmentsService.uploadFile(upload.file, progress).pipe(takeUntilDestroyed(this.destroyRef)).subscribe({
            next: stored => {
                const file: SpiceAttachmentFieldFileI = {filename: stored.filename, filemd5: stored.filemd5, file_mime_type: stored.file_mime_type, filesize: stored.filesize};
                if (upload.slot) file.slot = upload.slot;

                const files = upload.replaces
                    ? this.files().map(listed => listed.filemd5 == upload.replaces ? file : listed)
                    : [...this.files().filter(listed => !upload.slot || listed.slot != upload.slot), file];

                this.discard(upload);
                this.storeFiles(files);
            },
            error: () => this.updateUpload(upload.id, {failed: true})
        });
    }

    /**
     * changes the state of a running upload
     * @param id
     * @param changes
     */
    private updateUpload(id: string, changes: Partial<SpiceAttachmentFieldUploadI>): void {
        this.uploads.update(uploads => uploads.map(upload => upload.id == id ? {...upload, ...changes} : upload));
    }

    /**
     * the tiles in display order: every page with its file, upload or empty place, then the other files and uploads, then the tile to add a file
     */
    private buildTiles(): SpiceAttachmentFieldTileI[] {
        const tiles: SpiceAttachmentFieldTileI[] = [];
        const slotKeys = this.slots().map(slot => slot.key);

        for (const slot of this.slots()) {
            const file = this.files().find(listed => listed.slot == slot.key);
            const upload = this.uploads().find(running => running.slot == slot.key && !running.replaces);
            if (upload) tiles.push({kind: 'upload', upload, slot});
            else if (file) tiles.push({kind: 'file', file, slot});
            else tiles.push({kind: 'slot', slot});
        }

        for (const file of this.files().filter(listed => !listed.slot || !slotKeys.includes(listed.slot))) {
            const replacing = this.uploads().find(running => running.replaces == file.filemd5);
            tiles.push(replacing ? {kind: 'upload', upload: replacing} : {kind: 'file', file});
        }

        this.uploads().filter(running => !running.replaces && (!running.slot || !slotKeys.includes(running.slot))).forEach(upload => tiles.push({kind: 'upload', upload}));

        if (this.isEditing() && this.canAddFile()) tiles.push({kind: 'add'});

        return tiles;
    }

    /**
     * reads the files and the pages that apply from the record
     */
    private readRecord(): void {
        this.files.set(this.attachmentsService.parseFieldFiles(this.value));
        this.slots.set(this.resolveSlots());
    }

    /**
     * the pages of the configuration, those of the value of the slotsby field when it lists one
     */
    private resolveSlots(): SpiceAttachmentFieldSlotI[] {
        const slotsBy = this.config.slotsby;
        if (slotsBy?.field) {
            const slots = slotsBy.values?.[this.model.getField(slotsBy.field)];
            if (slots) return slots;
        }
        return this.config.slots ?? [];
    }

    /**
     * writes the files to the record, the pages first in the order of the configuration
     * @param files
     */
    private storeFiles(files: SpiceAttachmentFieldFileI[]): void {
        const slotKeys = this.slots().map(slot => slot.key);
        const ordered = [
            ...slotKeys.map(key => files.find(file => file.slot == key)).filter(file => !!file),
            ...files.filter(file => !file.slot || !slotKeys.includes(file.slot))
        ];
        this.value = ordered.length > 0 ? JSON.stringify(ordered) : '';
    }

    /**
     * the view the user chose for the field before, if any
     */
    private storedViewMode(): 'tiles' | 'list' | null {
        try {
            const mode = localStorage.getItem(this.viewModeStorageKey());
            return mode == 'tiles' || mode == 'list' ? mode : null;
        } catch {
            return null;
        }
    }

    /**
     * the browser storage key of the view chosen for the field
     */
    private viewModeStorageKey(): string {
        return `spicecrm.multifile.viewmode.${this.model.module}.${this.fieldname}`;
    }
}
