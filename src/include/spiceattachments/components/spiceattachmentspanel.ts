/**
 * @module ModuleSpiceAttachments
 */
import {
  signal,
  WritableSignal,
  Component,
  Output,
  EventEmitter,
  ViewChild,
  ViewContainerRef,
  Renderer2,
  Injector,
  Optional,
  SkipSelf,
  AfterViewInit,
  ComponentRef, Input, ElementRef,
  ChangeDetectionStrategy,
  inject
} from '@angular/core';
import {outputToObservable} from '@angular/core/rxjs-interop';
import {EMPTY} from 'rxjs';
import {catchError, filter, mergeMap, switchMap, take, tap} from 'rxjs/operators';
import {metadata} from "../../../services/metadata.service";
import {model} from "../../../services/model.service";
import {view} from "../../../services/view.service";
import {modal} from "../../../services/modal.service";
import {language} from "../../../services/language.service";
import {toast} from "../../../services/toast.service";
import {modelattachments} from "../../../services/modelattachments.service";
import {SpiceAttachmentAddFromRecordModal} from "./spiceattachmentaddfromrecordmodal";
import {broadcast} from "../../../services/broadcast.service";
import {SpiceAttachmentAddImageModal} from "./spiceattachmentaddimagemodal";
import {backend} from "../../../services/backend.service";
import {configurationService} from "../../../services/configuration.service";
import {SpiceAttachmentAddFromPhoneModal} from "./spiceattachmentaddfromphonemodal";
import {MobileUploadFileI} from "../../../services/interfaces.service";
import {SpiceAttachmentDocumentLookupModalI} from "../interfaces/spiceattachments.interfaces";

/**
 * renders a panel for the attachments. The modelatatchment service can be provided by the component or by the parent
 * if the parent provides the service the parent is also responsible for the laoding of atatchments
 */
@Component({
    selector: 'spice-attachments-panel',
    templateUrl: '../templates/spiceattachmentspanel.html',
    providers: [modelattachments],
    changeDetection: ChangeDetectionStrategy.Eager,
    standalone: false
})
export class SpiceAttachmentsPanel implements AfterViewInit {

    /**
     * the fileupload elelent
     */
    @ViewChild("fileupload", {read: ViewContainerRef, static: false}) public fileupload: ViewContainerRef;

    /**
     * an object array with base64 files that shoudl be loaded when the panel initializes itself
     */
    public uploadfiles: any[] = [];

    /**
     * set to true if we know the upload files exist and thus do not need to be extra uploaded
     */
    public uploadfilesExist: boolean = false;

    /**
     * set to true once the input upload files have been added, so that a reload of the attachments does not add them a second time
     */
    private uploadfilesLoaded: boolean = false;

    /**
     * whether a file can be taken or picked on another device, which needs the mobile upload landing page and the socket
     */
    public isMobileUploadEnabled: boolean = !!inject(configurationService).getCapabilityConfig('spiceattachments').mobileupload;

    /**
     * how many files one QR code takes, set on the attachments administration
     */
    private mobileUploadMaxFiles: number = inject(configurationService).getCapabilityConfig('spiceattachments').mobileuploadmaxfiles ?? 1;

    /**
     * true when the document management is available to the user, a document's released pdf can be attached then
     */
    public canAddDocument: boolean = false;

    public maxUpload: string;

    public maxUploadBytes: number;

    /**
     * emits when the attachments are loaded
     */
    @Output() public attachmentsLoaded: EventEmitter<boolean> = new EventEmitter<boolean>();

    /**
     * a paramater to be set to force the previe of the attachments ina  modal
     */
    @Input() public forceModalPreview: boolean = false;

    /**
     * @ignore
     *
     * passed in component config; collapsedTileCount shows only that many tiles until the user expands them
     */
    public componentconfig: {
        systemCateogryId?: string,
        requiredmodelstate?: string,
        disableupload?: boolean,
        compact?: boolean,
        hideWhenEmpty?: boolean,
        tiles?: boolean,
        collapsedTileCount?: number
    } = {};

    /**
     * true when all tiles are shown although collapsedTileCount limits them
     */
    public isShowingAllTiles: WritableSignal<boolean> = signal<boolean>(false);

    /**
     * the field config when the panel is placed in a fieldset through a field type mapping, used as component config
     * @param config
     */
    public set fieldconfig(config: {systemCateogryId?: string, requiredmodelstate?: string, disableupload?: boolean, compact?: boolean, hideWhenEmpty?: boolean, tiles?: boolean}) {
        this.componentconfig = config ?? {};
    }

    constructor(
        public _modelattachments: modelattachments,
        @Optional() @SkipSelf() public parentmodelattachments: modelattachments,
        public language: language,
        public modal: modal,
        public model: model,
        @Optional() public view: view,
        public renderer: Renderer2,
        public toast: toast,
        public metadata: metadata,
        public modalservice: modal,
        public injector: Injector,
        @SkipSelf() private parentModel: model,
        public broadcast: broadcast,
        public backend: backend,
        public elementRef: ElementRef
    ) {
        this._modelattachments.module = this.model.module;
        this._modelattachments.id = this.model.id;
        this.canAddDocument = !!this.metadata.checkModuleAcl('Documents', 'list');

        this.setUploadSettings(this.model.getField('mailbox_id'));

        this.model.observeFieldChanges('mailbox_id').subscribe(id =>
            this.setUploadSettings(id)
        );
    }

    /**
     * how many tiles collapsedTileCount hides at the moment, 0 when all are shown
     */
    get hiddenTileCount(): number {
        const collapsedTileCount: number = this.collapsedTileCount;
        if (!collapsedTileCount || this.isShowingAllTiles()) return 0;

        return Math.max(this.modelattachments.files.length - collapsedTileCount, 0);
    }

    /**
     * how many tiles are shown until the user expands them: as configured, in the compact panel by default the first one, 0 for all
     */
    get collapsedTileCount(): number {
        return this.componentconfig.collapsedTileCount ?? (this.componentconfig.compact ? 1 : 0);
    }

    /**
     * true when the tiles can be collapsed to the first collapsedTileCount, the more or less button is shown then
     */
    get canCollapseTiles(): boolean {
        return this.collapsedTileCount > 0 && this.modelattachments.files.length > this.collapsedTileCount;
    }

    /**
     * true while only the first collapsedTileCount tiles are shown, followed by the more button in the same row
     */
    get isCollapsedTiles(): boolean {
        return this.canCollapseTiles && !this.isShowingAllTiles();
    }

    /**
     * shows all tiles or only the first collapsedTileCount again
     */
    public toggleAllTiles(): void {
        this.isShowingAllTiles.update(isShowingAll => !isShowingAll);
    }

    /**
     * @return matchedModelState: boolean
     */
    get isHidden() {
        if (this.componentconfig.hideWhenEmpty && !this.editing && !this.modelattachments.loading && this.modelattachments.files.length == 0) return true;
        return (!!this.componentconfig.requiredmodelstate && !this.model.checkModelState(this.componentconfig.requiredmodelstate));
    }

    /**
     * returns the proper modelattachments instance .. wither from the component or provided by the parent
     */
    get modelattachments(): modelattachments {
        return this.parentmodelattachments && this.parentmodelattachments.module == this.model.module && this.parentmodelattachments.id == this.model.id ? this.parentmodelattachments : this._modelattachments;
    }

    /**
     * returns if the model is editing
     */
    get editing() {
        return this.model.isEditing && (!this.view || this.view.isEditable);
    }

    private setUploadSettings(mailboxId: string) {
        if (!!mailboxId) {
            this.backend.getRequest("module/Mailboxes/scope").subscribe(
                (results: any) => {
                    const selectedMailboxData = results.find(m => m.value == mailboxId);
                    this.maxUploadBytes = +selectedMailboxData.max_upload;
                    this.maxUpload = this.modelattachments.humanFileSize(this.maxUploadBytes);
                });
        }
    }

    /**
     * initializes the model attachments service and loads the attachments
     */
    public loadFiles() {
        this.modelattachments.getAttachments(this.componentconfig.systemCateogryId).subscribe({
            next: () => {
                this.attachmentsLoaded.emit(true);
                this.loadInputFiles();
                this.processAttachmentsSize();
            }
        })
    }

    /**
     * true when the attachments are larger than the sender mailbox allows and are not sent as download link
     */
    get isMaxUploadExceeded(): boolean {
        return this.maxUploadBytes > 0 && this.modelattachments.totalFileSize > this.maxUploadBytes && !+this.model.getField('downloadlink_attachments');
    }

    public processAttachmentsSize() {
        if (this.isMaxUploadExceeded) {
            let headerText = `LBL_ERROR`;
            let text = this.language.getLabelFormatted('LBL_EXCEEDS_MAX_ATTACHMENTS', [this.modelattachments.totalHumanFileSize, this.maxUpload]);
            this.modal.info(text, headerText);
        }
        this.model.setField('attachments_size', this.modelattachments.totalFileSize, false);
        this.model.setField('attachments_count', this.modelattachments.files.length, false);
    }

    /**
     * loads files that are to be added dynamically in the call from a compoinent adding a base64 file, only once per set of upload files
     */
    public loadInputFiles() {
        if (this.uploadfilesLoaded) return;
        this.uploadfilesLoaded = true;

        if(this.uploadfilesExist){
            this.modelattachments.addFiles(this.uploadfiles);
        } else {
            this.modelattachments.uploadAttachmentsBase64FromArray(this.uploadfiles);
        }
    }

    /**
     * sets new uploadfiles, removes any files that have been in the upload file before and are changed
     *
     * @param newUploadFiles
     */
    public setUploadFiles(newUploadFiles) {

        // remove current upload files
        for (let f of this.uploadfiles) {
            let ff = this._modelattachments.files.find(af => af.filename == f.name);
            if (ff) {
                this._modelattachments.deleteAttachment(ff.id);
            }
        }

        // set the new upload files
        this.uploadfiles = newUploadFiles;
        this.uploadfilesLoaded = false;
        this.loadInputFiles();
    }

    /**
     * load the attachments .. unless the service is provided from teh parent .. then the parent is responsible for the load
     */
    public ngAfterViewInit() {
        if (!this.parentmodelattachments) {
            setTimeout(() => this.loadFiles(), 10);
        }
    }


    /**
     * gets the width
     */
    get width() {
        return this.elementRef.nativeElement.parentElement.getBoundingClientRect().width;
    }

    /**
     * a getter if we have a parent attachment service
     */
    get hasParentAttachments(){
        return !!this.parentModel.data.parent_type && !!this.parentModel.data.parent_id;
    }

    /**
     * getter to determine if we shoudl display the size info
     */
    get displaySizeInfo(){
       return this.modelattachments.files.length > 0 && (this.model.module == 'Emails' || this.model.module == 'EmailSchedules');
    }

    /**
     * handler for the dragover event.- Checks if we only have files dragged over the div
     *
     * @param event
     */
    public preventdefault(event: any) {
        if ((event.dataTransfer.items.length >= 1 && this.hasOneItemsFile(event.dataTransfer.items)) || (event.dataTransfer.files.length > 0)) {
            event.preventDefault();
            event.stopPropagation();

            // ensure we are copying the element
            event.dataTransfer.dropEffect = 'copy';
        }
    }

    /**
     * helper to check if all elements of the drag over event are files
     *
     * @param items the items from the event
     */
    public hasOneItemsFile(items) {
        for (let item of items) {
            if (item.kind == 'file') {
                return true;
            }
        }

        return false;
    }

    /**
     * handle the drop and upload the files
     *
     * @param event the drop event
     */
    public onDrop(event: any) {
        this.preventdefault(event);
        let files = event.dataTransfer.files;
        if (files && files.length >= 1) {
            this.doupload(files);
        }
    }

    /**
     * handle the drop and upload the files
     *
     * @param event the drop event
     */
    public fileDrop(files) {
        if (files && files.length >= 1) {
            this.doupload(files);
        }
    }

    /**
     * triggers a file upload. From the select button firing the hidden file upload input
     */
    public selectFile() {
        let event = new MouseEvent("click", {bubbles: true});
        this.fileupload.element.nativeElement.dispatchEvent(event);
    }

    /**
     * does the upload oif the files
     */
    public uploadFile() {
        let files = this.fileupload.element.nativeElement.files;
        this.doupload(files);
    }

    /**
     * the upload itself
     *
     * @param files an array with files
     */
    public doupload(files) {
        this.modelattachments.uploadAttachmentsBase64(files, this.componentconfig.systemCateogryId).subscribe({
            next: () => {
                this.broadcastUpload();
                this.processAttachmentsSize();
            }
        });
    }

    /**
     * opens the add Image modal
     */
    public addImage() {
        this.modal.openModal('SpiceAttachmentAddImageModal', true, this.injector).subscribe((modalRef: ComponentRef<SpiceAttachmentAddImageModal>) => {
            modalRef.instance.systemCategoryId = this.componentconfig.systemCateogryId;

            // wait for modal to finish upload
            modalRef.instance.responseSubject.subscribe({
                next: () => {
                    this.broadcastUpload();
                    this.processAttachmentsSize();
                }
            })
        });
    }

    /**
     * opens the QR code modal and uploads every file taken or picked on another device as it arrives
     */
    public addFromPhone(): void {
        this.modal.openStaticModal(SpiceAttachmentAddFromPhoneModal, true, this.injector).pipe(
            tap((modalRef: ComponentRef<SpiceAttachmentAddFromPhoneModal>) => modalRef.setInput('maxFiles', this.mobileUploadMaxFiles)),
            switchMap((modalRef: ComponentRef<SpiceAttachmentAddFromPhoneModal>) => outputToObservable(modalRef.instance.response)),
            mergeMap((file: MobileUploadFileI) => this.modelattachments.uploadFileBase64(file.file, file.filename, file.filemimetype, this.componentconfig.systemCateogryId) ?? EMPTY)
        ).subscribe(() => {
            this.broadcastUpload();
            this.processAttachmentsSize();
        });
    }

    /**
     * opens the add from record modal
     */
    public addFromRecord() {
        this.modal.openModal('SpiceAttachmentAddFromRecordModal', true, this.injector).subscribe((modalRef: ComponentRef<SpiceAttachmentAddFromRecordModal>) => {
            modalRef.instance.parent = this.parentModel;
        });
    }
    /**
     * opens the document search and attaches the pdf of the latest released revision of the picked document, a message tells when it has none
     */
    public addDocument(): void {
        this.modal.openModal('ObjectModalModuleLookup', true, this.injector).pipe(
            switchMap((lookupRef: ComponentRef<SpiceAttachmentDocumentLookupModalI>) => {
                lookupRef.instance.module = 'Documents';
                lookupRef.instance.multiselect = false;
                return lookupRef.instance.selectedItems.pipe(take(1));
            }),
            filter(documents => documents.length > 0),
            switchMap(documents => this.backend.postRequest(`common/spiceattachments/module/${this.modelattachments.module}/${this.modelattachments.id}/document/${documents[0].id}`, {}, {categoryId: this.componentconfig.systemCateogryId}).pipe(
                catchError(error => {
                    if (error?.error?.error?.errorCode == 'noReleasedRevision') this.toast.sendToast(this.language.getLabel('MSG_DOCUMENT_NO_RELEASED_REVISION'), 'error');
                    return EMPTY;
                })
            ))
        ).subscribe(() => {
            this.loadFiles();
            this.broadcastUpload();
            this.processAttachmentsSize();
        });
    }

    /**
     * broadcasts uploaded data to _modelattachments service
     * @private
     */
    private broadcastUpload() {
        this._modelattachments.broadcast.broadcastMessage('attachments.uploaded', {
            module: this.modelattachments.module,
            id: this.modelattachments.id,
            uploadedFiles: this.modelattachments.files,
            uniqueID: this.modelattachments.httpRequestsRefID,
            reload: true
        })
    }
}
