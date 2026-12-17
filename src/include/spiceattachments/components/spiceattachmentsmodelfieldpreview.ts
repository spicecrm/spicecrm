/**
 * @module ModuleSpiceAttachments
 */
import {ChangeDetectionStrategy, ChangeDetectorRef, Component, Input, OnDestroy, OnInit} from '@angular/core';
import {Subscription} from 'rxjs';
import {model} from '../../../services/model.service';
import {backend} from '../../../services/backend.service';

/**
 * renders a full width/height attachment preview container for the file stored in a given
 * model field, similar to fieldModelAttachmentPreview but without the fieldset/field wrapper
 *
 * the component embedding this component needs to provide a model
 */
@Component({
    selector: 'spice-attachments-model-field-preview',
    templateUrl: '../templates/spiceattachmentsmodelfieldpreview.html',
    changeDetection: ChangeDetectionStrategy.OnPush,
    standalone: false
})
export class SpiceAttachmentsModelFieldPreview implements OnInit, OnDestroy {

    /**
     * componentconfig.fieldname holds the name of the model field to render the attachment for
     */
    @Input() public componentconfig: any = {};

    /**
     * holds the file object once loaded
     */
    public file: any = {};

    /**
     * loading indicator
     */
    public loading: boolean = false;

    private modelsubscription: Subscription;

    /**
     * since the component runs OnPush, changes originating outside its own template (model
     * loading/reloading, the attachment fetch completing) need to be marked explicitly
     */
    constructor(public model: model, public backend: backend, private changedetectorref: ChangeDetectorRef) {
    }

    public ngOnInit() {
        this.modelsubscription = this.model.data$.subscribe(() => {
            if (!!this.filename) {
                this.getAttachment();
            } else {
                this.file = {};
            }
            this.changedetectorref.markForCheck();
        });
    }

    public ngOnDestroy() {
        this.modelsubscription?.unsubscribe();
    }

    get fieldname() {
        return this.componentconfig.fieldname;
    }

    get filename() {
        return this.model.getField(this.fieldname + '_name');
    }

    get fileType() {
        if (!this.mimeType) return '';

        let typeArray = this.mimeType.split('/');
        switch (typeArray[0]) {
            case 'image':
                return typeArray[0];
            default:
                return 'notImage';
        }
    }

    get mimeType() {
        return this.file.file_mime_type?.toLowerCase();
    }

    get fileData() {
        return atob(this.file.file);
    }

    get imgData() {
        return 'data:' + this.file.file_mime_type.toLowerCase() + ';base64,' + this.file.file;
    }

    get filemd5() {
        return this.model.getField(this.fieldname + '_md5');
    }

    /**
     * retrieves the attachment for the model field
     * also handles legacy methods where the file is stored with the bean id and not the MD5 in the backend
     */
    public getAttachment() {
        this.loading = true;
        this.changedetectorref.markForCheck();

        let url = `common/spiceattachments/module/${this.model.module}/${this.model.id}/byfield/${this.fieldname}`;
        if (this.model.isEditing) url += `/${this.filemd5}`;

        this.backend.getRequest(url).subscribe({
            next: (fileData) => {
                this.file = fileData;
                if (this.model.isEditing) {
                    this.file.filename = this.model.getField(this.fieldname + '_name');
                    this.file.file_mime_type = this.model.getField(this.fieldname + '_mime_type');
                    this.file.filesize = this.model.getField(this.fieldname + '_size');
                }
                this.loading = false;
                this.changedetectorref.markForCheck();
            },
            error: () => {
                this.loading = false;
                this.changedetectorref.markForCheck();
            }
        });
    }
}
