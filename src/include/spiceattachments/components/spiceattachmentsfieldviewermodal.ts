/**
 * @module ModuleSpiceAttachments
 */
import {Component, ComponentRef} from '@angular/core';

/**
 * full size viewer of the files of a multifile field with paging and rotating, for layouts that show no preview next to the field
 */
@Component({
    templateUrl: '../templates/spiceattachmentsfieldviewermodal.html',
    standalone: false
})
export class SpiceAttachmentsFieldViewerModal {
    /**
     * the multifile field whose files are shown, set by the field opening the viewer
     */
    public fieldname: string = '';

    /**
     * the md5 of the file the viewer opens with, set by the field opening the viewer
     */
    public startMd5: string = '';

    /**
     * the modal wrapper reference, set by the modal service
     */
    public self: ComponentRef<this>;

    /**
     * closes the viewer
     */
    public close(): void {
        this.self.destroy();
    }
}
