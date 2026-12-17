import {Observable} from 'rxjs';

/**
 * one file listed in a multifile field
 */
export interface SpiceAttachmentFieldFileI {
    /**
     * the name the file is shown and downloaded under
     */
    filename: string;
    /**
     * the md5 the file is stored under
     */
    filemd5: string;
    /**
     * the mime type of the file
     */
    file_mime_type: string;
    /**
     * the size of the file in bytes
     */
    filesize: number;
    /**
     * the key of the named page the file is, e.g. front, none for a file without a page
     */
    slot?: string;
    /**
     * the quarter turns in degrees the file is shown rotated by: 0, 90, 180 or 270
     */
    rotation?: number;
}

/**
 * a file of a multifile field together with its content
 */
export interface SpiceAttachmentFieldFileContentI extends SpiceAttachmentFieldFileI {
    /**
     * the content of the file, base64 encoded
     */
    file: string;
}

/**
 * a file stored in the upload store, as the upload answers it
 */
export interface SpiceAttachmentUploadedFileI extends SpiceAttachmentFieldFileI {
    /**
     * a 300 x 300 jpeg preview, base64 encoded, empty for files that are no image
     */
    thumbnail: string;
}

/**
 * a named page of a multifile field, e.g. the front of an identity card
 */
export interface SpiceAttachmentFieldSlotI {
    /**
     * the key stored in the slot of the file
     */
    key: string;
    /**
     * the label the page is shown with, e.g. LBL_FRONT_SIDE
     */
    label: string;
    /**
     * true when the record cannot be saved without this page
     */
    required?: boolean;
}

/**
 * the configuration of a multifile field in its fieldset
 */
export interface SpiceAttachmentFieldConfigI {
    /**
     * the named pages of the field
     */
    slots?: SpiceAttachmentFieldSlotI[];
    /**
     * pages depending on the value of another field of the record, the value's list replaces slots
     */
    slotsby?: {
        /**
         * the field whose value selects the pages
         */
        field: string;
        /**
         * the pages by value of that field
         */
        values: Record<string, SpiceAttachmentFieldSlotI[]>;
    };
    /**
     * the allowed file types as for the accept attribute of a file input, e.g. image/*,application/pdf
     */
    accept?: string;
    /**
     * the most files the field may hold, pages included
     */
    maxfiles?: number;
    /**
     * the view the field starts with
     */
    viewmode?: 'tiles' | 'list';
    /**
     * false to keep the files without a page from being reordered by dragging
     */
    reorder?: boolean;
}

/**
 * a file being uploaded into a multifile field
 */
export interface SpiceAttachmentFieldUploadI {
    /**
     * identifies the upload while it runs
     */
    id: string;
    /**
     * the file picked or dropped
     */
    file: File;
    /**
     * the page the file is uploaded for, none to add it at the end
     */
    slot?: string;
    /**
     * the file it replaces, none for a new file
     */
    replaces?: string;
    /**
     * the progress in percent
     */
    progress: number;
    /**
     * true when the upload failed
     */
    failed: boolean;
    /**
     * an object url showing an image before it is stored
     */
    preview?: string;
}

/**
 * one tile of a multifile field: a file, an upload, an empty page or the tile to add a file
 */
export type SpiceAttachmentFieldTileI =
    { kind: 'file', file: SpiceAttachmentFieldFileI, slot?: SpiceAttachmentFieldSlotI } |
    { kind: 'upload', upload: SpiceAttachmentFieldUploadI, slot?: SpiceAttachmentFieldSlotI } |
    { kind: 'slot', slot: SpiceAttachmentFieldSlotI } |
    { kind: 'add' };

/**
 * a one-time token with which a file is taken or picked on another device through the mobile upload landing page
 */
export interface SpiceAttachmentMobileUploadI {
    /**
     * the token, also the socket room the dialog is told in when the file arrives
     */
    token: string;
    /**
     * the landing page url of the token, shown as QR code
     */
    url: string;
    /**
     * the unix time the token expires at
     */
    expires: number;
    /**
     * how many files the token takes
     */
    maxFiles: number;
}

/**
 * the members of the record search modal the attachments panel uses to pick a document
 */
export interface SpiceAttachmentDocumentLookupModalI {
    /**
     * the module searched, the documents
     */
    module: string;
    /**
     * false to pick a single document
     */
    multiselect: boolean;
    /**
     * emits the picked documents
     */
    selectedItems: Observable<{id: string}[]>;
}
