/**
 * @module ModuleSpiceAttachments
 */
import {Component, computed, DestroyRef, effect, inject, input, OnInit, signal, WritableSignal} from '@angular/core';
import {takeUntilDestroyed, toObservable} from '@angular/core/rxjs-interop';
import {Observable, of} from 'rxjs';
import {catchError, map, switchMap} from 'rxjs/operators';
import {model} from '../../../services/model.service';
import {SpiceAttachmentsService} from '../services/spiceattachments.service';
import {SpiceAttachmentFieldFileI, SpiceAttachmentFieldSlotI} from '../interfaces/spiceattachments.interfaces';

/**
 * shows the files of a multifile field large, one at a time, with paging, rotating and downloading
 */
@Component({
    selector: 'spice-attachments-field-stage',
    templateUrl: '../templates/spiceattachmentsfieldstage.html',
    standalone: false
})
export class SpiceAttachmentsFieldStage implements OnInit {
    /**
     * the multifile field whose files are shown
     */
    public fieldname = input.required<string>();
    /**
     * the md5 of the file shown first, the first file when not set
     */
    public startMd5 = input<string>('');

    /**
     * the files of the field
     */
    public files = signal<SpiceAttachmentFieldFileI[]>([]);

    /**
     * the content of the file shown: an image as data url, a pdf as binary string
     */
    public content = signal<{md5: string, image?: string, pdf?: string} | null>(null);

    /**
     * true while the file shown is loaded
     */
    public isLoading = signal<boolean>(false);

    /**
     * the rotation of files shown while the record is not edited, which is not stored
     */
    public viewRotations = signal<Record<string, number>>({});

    /**
     * the record whose field is shown
     */
    public model = inject(model);

    /**
     * the md5 of the file shown, the first file when none or a removed one is set
     */
    public selectedMd5 = signal<string | null>(null);

    /**
     * the pages of the field as the field resolved them
     */
    public slots: WritableSignal<SpiceAttachmentFieldSlotI[]> = signal<SpiceAttachmentFieldSlotI[]>([]);

    /**
     * the file shown: the selected one, the first one when none or a removed one is selected
     */
    public current = computed<SpiceAttachmentFieldFileI | undefined>(() => this.files().find(file => file.filemd5 == this.selectedMd5()) ?? this.files()[0]);

    /**
     * the position of the file shown
     */
    public currentIndex = computed<number>(() => this.files().indexOf(this.current()));

    /**
     * the page of the file shown
     */
    public currentSlot = computed<SpiceAttachmentFieldSlotI | undefined>(() => this.slots().find(slot => slot.key == this.current()?.slot));

    /**
     * the rotation of the file shown as a css transform
     */
    public rotation = computed<string>(() => `rotate(${this.rotationOf(this.current())}deg)`);

    /**
     * loads the files
     */
    private attachmentsService = inject(SpiceAttachmentsService);
    /**
     * ends the subscriptions with the stage
     */
    private destroyRef = inject(DestroyRef);

    /**
     * loads the content of the file shown whenever another one is shown
     */
    private loadContent = toObservable(this.current).pipe(
        switchMap(file => this.loadFile(file)),
        takeUntilDestroyed()
    ).subscribe(content => {
        this.content.set(content);
        this.isLoading.set(false);
    });

    /**
     * registers the stage as a preview of the field, so the field shows files here rather than in a dialog
     */
    private registerPreview = effect(onCleanup => {
        const counter = this.attachmentsService.previewCount(this.fieldKey());
        counter.update(count => count + 1);
        onCleanup(() => counter.update(count => count - 1));
    });

    /**
     * reads the files of the field and keeps them in line with the record
     */
    public ngOnInit(): void {
        const key = this.fieldKey();
        this.selectedMd5.set(this.startMd5() || null);
        this.slots = this.attachmentsService.slots(key);

        this.model.data$.pipe(
            map(() => this.attachmentsService.parseFieldFiles(this.model.getField(this.fieldname()))),
            takeUntilDestroyed(this.destroyRef)
        ).subscribe(files => this.files.set(files));
    }

    /**
     * shows another file
     * @param file
     */
    public show(file: SpiceAttachmentFieldFileI): void {
        this.selectedMd5.set(file.filemd5);
    }

    /**
     * shows the previous or the next file, wrapping around
     * @param step -1 for the previous, 1 for the next file
     */
    public page(step: number): void {
        const count = this.files().length;
        if (count < 2) return;
        this.show(this.files()[(this.currentIndex() + step + count) % count]);
    }

    /**
     * turns the file shown by a quarter, stored with the file while the record is edited
     */
    public rotate(): void {
        const file = this.current();
        if (!file) return;

        const rotation = (this.rotationOf(file) + 90) % 360;

        if (!this.model.isEditing) {
            this.viewRotations.update(rotations => ({...rotations, [file.filemd5]: rotation}));
            return;
        }

        const files = this.files().map(listed => {
            if (listed.filemd5 != file.filemd5) return listed;
            const rotated: SpiceAttachmentFieldFileI = {...listed, rotation};
            if (!rotation) delete rotated.rotation;
            return rotated;
        });
        this.model.setField(this.fieldname(), JSON.stringify(files));
    }

    /**
     * downloads the file shown
     */
    public download(): void {
        const file = this.current();
        if (!file) return;
        this.attachmentsService.loadFieldFile(this.model.module, this.model.id, this.fieldname(), file).subscribe(loaded => this.attachmentsService.downloadFile(loaded));
    }

    /**
     * the rotation of a file in degrees: the one shown while viewing, else the stored one
     * @param file
     */
    private rotationOf(file?: SpiceAttachmentFieldFileI): number {
        if (!file) return 0;
        return this.viewRotations()[file.filemd5] ?? file.rotation ?? 0;
    }

    /**
     * the key the field shares its selection and pages under
     */
    private fieldKey(): string {
        return this.attachmentsService.fieldKey(this.model.module, this.model.id, this.fieldname());
    }

    /**
     * loads the content of a file to show it: images and pdfs, nothing for other types
     * @param file
     */
    private loadFile(file?: SpiceAttachmentFieldFileI): Observable<{md5: string, image?: string, pdf?: string} | null> {
        const type = file?.file_mime_type ?? '';
        if (!file || (!type.startsWith('image/') && type != 'application/pdf')) return of(null);
        if (this.content()?.md5 == file.filemd5) return of(this.content());

        this.isLoading.set(true);
        return this.attachmentsService.loadFieldFile(this.model.module, this.model.id, this.fieldname(), file).pipe(
            map(loaded => type == 'application/pdf' ? {md5: file.filemd5, pdf: atob(loaded.file)} : {md5: file.filemd5, image: this.attachmentsService.toDataUrl(loaded)}),
            catchError(() => of(null))
        );
    }

}
