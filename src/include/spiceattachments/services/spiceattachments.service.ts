import {inject, Injectable, signal, WritableSignal} from '@angular/core';
import {BehaviorSubject, Observable, of} from 'rxjs';
import {catchError, map, shareReplay, switchMap} from 'rxjs/operators';
import {backend} from '../../../services/backend.service';
import {configurationService} from '../../../services/configuration.service';
import {helper} from '../../../services/helper.service';
import {
    SpiceAttachmentFieldFileContentI,
    SpiceAttachmentFieldFileI,
    SpiceAttachmentFieldSlotI,
    SpiceAttachmentUploadedFileI
} from '../interfaces/spiceattachments.interfaces';

/**
 * reads, uploads and downloads the files of multifile fields, and holds what a field and its preview share: the selected file, the pages and the thumbnails
 */
@Injectable({
    providedIn: 'root'
})
export class SpiceAttachmentsService {
    /**
     * talks to the attachment routes
     */
    private backend = inject(backend);
    /**
     * holds the maximum upload size
     */
    private configuration = inject(configurationService);
    /**
     * converts base64 content to a blob for the download
     */
    private helper = inject(helper);

    /**
     * the pages of the field by field key, as the field resolved them
     */
    private slotDefinitions = new Map<string, WritableSignal<SpiceAttachmentFieldSlotI[]>>();
    /**
     * how many previews show the field, by field key
     */
    private previews = new Map<string, WritableSignal<number>>();
    /**
     * the thumbnails as data urls by md5, an empty string for a file without one
     */
    private thumbnails = new Map<string, Observable<string>>();

    /**
     * the key a field of a record is shared under
     * @param module
     * @param id
     * @param fieldname
     */
    public fieldKey(module: string, id: string, fieldname: string): string {
        return `${module}:${id}:${fieldname}`;
    }

    /**
     * the pages of the field, set by the field and read by its preview
     * @param key
     */
    public slots(key: string): WritableSignal<SpiceAttachmentFieldSlotI[]> {
        if (!this.slotDefinitions.has(key)) this.slotDefinitions.set(key, signal<SpiceAttachmentFieldSlotI[]>([]));
        return this.slotDefinitions.get(key);
    }

    /**
     * the number of previews showing the field, a field without one opens a file in a dialog
     * @param key
     */
    public previewCount(key: string): WritableSignal<number> {
        if (!this.previews.has(key)) this.previews.set(key, signal<number>(0));
        return this.previews.get(key);
    }

    /**
     * the files listed in the value of a multifile field, empty for a value that is no valid list
     * @param value the field value, a JSON string or an already parsed list
     */
    public parseFieldFiles(value: unknown): SpiceAttachmentFieldFileI[] {
        let files: unknown = value;

        if (typeof value === 'string') {
            try {
                files = JSON.parse(value);
            } catch {
                return [];
            }
        }

        return Array.isArray(files) ? files.filter(file => !!file?.filemd5) : [];
    }

    /**
     * the largest file the system allows to upload in bytes, 0 without a limit
     */
    public get maxUploadSize(): number {
        return Number(this.configuration.getSystemParamater('upload_maxsize')) || 0;
    }

    /**
     * true when the file is larger than the system allows to upload
     * @param file
     */
    public exceedsMaxSize(file: File): boolean {
        return this.maxUploadSize > 0 && file.size > this.maxUploadSize;
    }

    /**
     * true when the file matches the allowed types, given as for the accept attribute of a file input; anything is allowed without types
     * @param file
     * @param accept
     */
    public isAccepted(file: File, accept?: string): boolean {
        if (!accept) return true;

        const fileType = (file.type || '').toLowerCase();
        const fileName = file.name.toLowerCase();

        return accept.split(',').map(type => type.trim().toLowerCase()).filter(type => !!type).some(type => {
            if (type.startsWith('.')) return fileName.endsWith(type);
            if (type.endsWith('/*')) return fileType.startsWith(type.slice(0, -1));
            return fileType == type;
        });
    }

    /**
     * the allowed types for the hint under a field, e.g. JPG, PNG, PDF for image/*,application/pdf
     * @param accept
     */
    public acceptHint(accept?: string): string {
        if (!accept) return '';

        return accept.split(',').map(type => type.trim().toLowerCase()).filter(type => !!type).map(type => {
            if (type == 'image/*') return 'JPG, PNG';
            if (type.startsWith('.')) return type.substring(1).toUpperCase();
            return (type.split('/')[1] ?? type).replace('*', '').toUpperCase();
        }).filter(type => !!type).join(', ');
    }

    /**
     * a file size for display, e.g. 1,8 MB
     * @param bytes
     */
    public formatSize(bytes: number): string {
        if (!bytes) return '';
        if (bytes < 1024 * 1024) return Math.max(1, Math.round(bytes / 1024)) + ' KB';
        return (bytes / (1024 * 1024)).toFixed(1).replace('.', ',') + ' MB';
    }

    /**
     * stores a file in the upload store, reporting the progress in percent, and returns it with its thumbnail
     * @param file
     * @param progress receives the progress in percent
     */
    public uploadFile(file: File, progress: BehaviorSubject<number>): Observable<SpiceAttachmentUploadedFileI> {
        const mimeType = file.type || 'application/octet-stream';

        return this.readAsBase64(file).pipe(
            switchMap(content => this.backend.postRequestWithProgress('common/spiceattachments', null, {file: content, filename: file.name, filemimetype: mimeType}, progress)),
            map(stored => {
                const uploaded: SpiceAttachmentUploadedFileI = {
                    filename: stored[0].filename,
                    filemd5: stored[0].filemd5,
                    file_mime_type: stored[0].file_mime_type,
                    filesize: stored[0].filesize,
                    thumbnail: stored[0].thumbnail ?? ''
                };
                this.thumbnails.set(uploaded.filemd5, of(this.thumbnailUrl(uploaded.thumbnail)));
                return uploaded;
            })
        );
    }

    /**
     * the thumbnail of a file of a multifile field as a data url, loaded once per file; an empty string for a file without one
     * @param module
     * @param id
     * @param fieldname
     * @param file
     */
    public thumbnail(module: string, id: string, fieldname: string, file: SpiceAttachmentFieldFileI): Observable<string> {
        if (!file.file_mime_type?.startsWith('image/')) return of('');

        if (!this.thumbnails.has(file.filemd5)) {
            this.thumbnails.set(file.filemd5, this.backend.getRequest(`common/spiceattachments/module/${module}/${id}/byfield/${fieldname}/${file.filemd5}`, {thumbnail: 1}).pipe(
                map(loaded => this.thumbnailUrl(loaded.thumbnail)),
                catchError(() => of('')),
                shareReplay(1)
            ));
        }

        return this.thumbnails.get(file.filemd5);
    }

    /**
     * loads the content of one file of a multifile field of a record
     * @param module
     * @param id
     * @param fieldname
     * @param file
     */
    public loadFieldFile(module: string, id: string, fieldname: string, file: SpiceAttachmentFieldFileI): Observable<SpiceAttachmentFieldFileContentI> {
        return this.backend.getRequest(`common/spiceattachments/module/${module}/${id}/byfield/${fieldname}/${file.filemd5}`).pipe(
            map(loaded => ({...file, file: loaded.file}))
        );
    }

    /**
     * the content of a file as a data url, e.g. to show an image
     * @param file
     */
    public toDataUrl(file: SpiceAttachmentFieldFileContentI): string {
        return `data:${file.file_mime_type};base64,${file.file}`;
    }

    /**
     * hands the file to the browser as a download
     * @param file
     */
    public downloadFile(file: SpiceAttachmentFieldFileContentI): void {
        const url = URL.createObjectURL(this.helper.b64toBlob(file.file, file.file_mime_type));
        const link = document.createElement('a');
        link.href = url;
        link.download = file.filename;
        link.click();
        setTimeout(() => URL.revokeObjectURL(url));
    }

    /**
     * a thumbnail as a data url, an empty string for none
     * @param thumbnail base64 encoded jpeg
     */
    private thumbnailUrl(thumbnail: string): string {
        return thumbnail ? `data:image/jpeg;base64,${thumbnail}` : '';
    }

    /**
     * reads a file as base64 without the data url prefix
     * @param file
     */
    private readAsBase64(file: File): Observable<string> {
        return new Observable<string>(subscriber => {
            const reader = new FileReader();
            reader.onload = () => {
                const dataUrl = reader.result as string;
                subscriber.next(dataUrl.substring(dataUrl.indexOf('base64,') + 'base64,'.length));
                subscriber.complete();
            };
            reader.onerror = () => subscriber.error(reader.error);
            reader.readAsDataURL(file);
        });
    }
}
