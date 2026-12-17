/**
 * @module ModuleSpiceAttachments
 */
import {Component} from '@angular/core';

/**
 * shows the files of a multifile field of the record with paging and rotating, next to the field in the record view
 */
@Component({
    selector: 'spice-attachments-model-field-files-preview',
    templateUrl: '../templates/spiceattachmentsmodelfieldfilespreview.html',
    standalone: false
})
export class SpiceAttachmentsModelFieldFilesPreview {
    /**
     * the multifile field whose files are shown, set by the component set
     */
    public componentconfig: {fieldname?: string} = {};
}
