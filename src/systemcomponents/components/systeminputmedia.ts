/**
 * @module SystemComponents
 */
import {
  Component,
  ViewChild,
  Input,
  OnDestroy,
  ElementRef,
  Renderer2,
  ChangeDetectorRef,
  forwardRef, EventEmitter, Output,
  ChangeDetectionStrategy
} from "@angular/core";
import {DomSanitizer, SafeResourceUrl} from '@angular/platform-browser';
import {language} from "../../services/language.service";
import {metadata} from "../../services/metadata.service";
import {toast} from '../../services/toast.service';
import {userpreferences} from '../../services/userpreferences.service';
import {HttpClient} from '@angular/common/http';
import {libloader} from '../../services/libloader.service';
import {NG_VALUE_ACCESSOR} from "@angular/forms";

/**
 * @ignore
 */
declare var Cropper: any;

/**
 * @ignore
 */
declare var _: any;

/**
 * The meta data of the image.
 */
interface mediaMetaData {
    mimetype: string;
    fileformat: string;
    filename: string;
    width: number;
    height: number;
    originalWidth: number;
    originalHeight: number;
}

@Component({
    selector: "system-input-media",
    templateUrl: "../templates/systeminputmedia.html",
    providers: [
        {
            provide: NG_VALUE_ACCESSOR,
            useExisting: forwardRef(() => SystemInputMedia),
            multi: true
        }
    ],
    changeDetection: ChangeDetectionStrategy.Eager,
    standalone: false
})
export class SystemInputMedia implements OnDestroy {

    /**
     * for the value accessor
     */
    public onChange: (value: any) => void;
    public onTouched: () => void;

    /**
     * the height of the complete component in px
     */
    @Input() public componentHeight = 500;

    /**
     * show or hide toolbars
     */
    @Input() public showToolBars = true;

    /**
     * Should image modifications (mirroring, resizing, rotating, cropping, ...) be allowed? Default is true.
     * It is important to keep the input variable "allowModifications" at first position, before the other allowXY variables.
     * @param val
     */
    @Input()
    public set allowModifications(val: boolean) {
        this.allowMirroring = this.allowResizing = this.allowRotating = this.allowCropping = val;
    }

    /**
     * a getter to get if any of the modifications is allowed
     */
    get allowModifications(){
        return this.allowMirroring || this.allowResizing || this.allowRotating || this.allowCropping;
    }
    /**
     * Should cropping be allowed?
     */
    @Input() public allowCropping = true;

    /**
     * Should resizing be allowed?
     */
    @Input() public allowResizing = true;

    /**
     * Should rotating be allowed?
     */
    @Input() public allowRotating = true;

    /**
     * Should mirroring be allowed?
     */
    @Input() public allowMirroring = true;

    /**
     * The mime type (image/jpg, image/png, ...) of the image file when provided from outside.
     */
    @Input('mimetype') public set _mimetype( value: string ) {
        if ( this.fileFromBrowser ) return;
        if ( value ) {
            this.mediaMetaData.mimetype = value;
            this.mediaMetaData.fileformat = this.getFileformatFromMimetype( this.mediaMetaData.mimetype ) as string;
        }
    }

    @Output('mimetype') public mimetype = new EventEmitter<string>();
    /**
     * The reference to the file input field.
     */
    @ViewChild('fileselector', {static: false}) public fileSelector: ElementRef;

    /**
     * The reference to the image element.
     */
    @ViewChild('imgelement', {static: false}) public imageElement: ElementRef;

    /**
     * The reference to the bottom toolbar.
     */
    @ViewChild('bottomtoolbar', {static: false}) public bottomToolbar: ElementRef;

    /**
     * The reference to the toolbar.
     */
    @ViewChild('toolbar', {static: false}) public toolbar: ElementRef;

    /**
     * The base64 encoded string of the image.
     */
    public mediaBase64: SafeResourceUrl = null;

    /**
     * The reference to the cropper object.
     */
    public cropper: any = null;

    /**
     * The message code of the last toast in case of a file type error.
     */
    public fileformatErrorMessageCode: string = null;

    /**
     * The file delivered from the browser - via clipboard or file selection.
     */
    public fileFromBrowser: File = null;

    /**
     * Maximal image width set by the user. The value from the input field (string).
     */
    public maxSizeInput:number = null;

    /**
     * Maximal allowed (by system) pixel width.
     */
    public _maxSizeBySystem: number = null;

    /**
     * Simple getter.
     */
    public get maxSizeBySystem(): number {
        return this._maxSizeBySystem;
    }

    /**
     * Setter for maximal allowed (by system) pixel width.
     */
    @Input('maxSize') public set maxSizeBySystem( value ) {
        this._maxSizeBySystem = value;
    }

    /**
     * Is the current image cropped?
     */
    public isCropped = false;

    /**
     * Is the current image imported? From clipboard or from file system.
     */
    public isImported = false;

    /**
     * Holds the metadata of the image.
     */
    public mediaMetaData: mediaMetaData;

    /**
     * The internal value for the resize checkbox.
     */
    public _doResizeByUser = false;

    /**
     * Loading indicator. Used for pasting from clipboard.
     */
    public isLoading = false;

    /**
     * The method for unlisten allow pasting an image. This is the listener that catches the past event on the window
     */
    public unlistenPasteEvent: any;

    /**
     * The current x-mirror value of the image.
     */
    public xMirrored = 1;

    /**
     * The current y-mirror value of the image.
     */
    public yMirrored = 1;

    /**
     * The current rotation of the image.
     */
    public currentRotation = 0;

    /**
     * The compression level in case the image for a new jpeg compression the image as jpeg.
     */
    public _imageQuality = 0.85;
    @Input('system-input-media-imagequality') public set quality( value: number ) {
        if ( value ) this._imageQuality = value;
    }

    get displayToolbars(){
        return this.showToolBars && this.allowModifications;
    }

    get imageQuality(){
        return this._imageQuality
    }

    set imageQuality(q){
        this._imageQuality = q;
        this.emitChange();
    }
    /**
     * Holds the data of the crop box from the last crop-end event.
     */
    public lastCropBoxData = {};

    constructor(
        public language: language,
        public metadata: metadata,
        public sanitizer: DomSanitizer,
        public toast: toast,
        public userprefs: userpreferences,
        public componentElRef: ElementRef,
        public renderer: Renderer2,
        public http: HttpClient,
        public cd: ChangeDetectorRef,
        public libloader: libloader
    ) {

        this.resetMediaMetaData();

        // Start listening to the clipboard for an pasted image.
        this.unlistenPasteEvent = this.renderer.listen('window', 'paste', (e: ClipboardEvent) => {
            this.handlePaste(e);
        });

    }

    /**
     * Handles the paste event.
     * @param e The clipboard event from the browser.
     */
    public handlePaste(e) {

        e.preventDefault();
        e.stopPropagation();

        if (this.isLoading) return;

        if (e.clipboardData.files && e.clipboardData.files[0]) {
            this.fileFromBrowser = e.clipboardData.files[0];
            this.fileSelectedOrDropped();
        }

        if (e.clipboardData.items && e.clipboardData.items[0]) {
            const pastedItem = e.clipboardData.items[0];

            if (pastedItem.kind === 'string') {

                pastedItem.getAsString((url: string) => {
                    if (this.stringLooksLikeUrl(url)) {
                        this.resetFileNotAllowedError();
                        this.isLoading = true;
                        this.cd.detectChanges();
                        this.http.get('proxy/?useurl=' + btoa(url), {
                            observe: 'response',
                            responseType: 'blob'
                        }).subscribe({
                            next: (data) => {
                                this.isLoading = false;
                                this.cd.detectChanges();
                                this.fileFromBrowser = null;
                                if (!this.checkMimetype(data.body.type)) { // We only accept a file with these mime types
                                    this.showFileNotAllowedError(data.body.type);
                                    return;
                                }
                                this.mediaBase64 = this.sanitizer.bypassSecurityTrustResourceUrl(window.URL.createObjectURL(data.body));
                                this.cd.detectChanges();
                                this.resetMediaMetaData();
                                this.resetModificationStati();
                                this.isImported = true;
                                this.mediaMetaData.filename = url.substring(url.lastIndexOf('/') + 1);
                                this.mediaMetaData.mimetype = data.body.type;
                                this.mediaMetaData.fileformat = this.getFileformatFromMimetype(data.body.type);
                            }, error: (err) => {
                                this.isLoading = false;
                            }
                        });
                    }
                });

            } else {

                this.resetFileNotAllowedError();
                const blob = pastedItem.getAsFile();
                if ( !this.checkMimetype( blob.type )) { // We only accept a file with these image extensions
                    this.showFileNotAllowedError( blob.type );
                    return;
                }
                this.mediaMetaData.fileformat = this.getFileformatFromMimetype( blob );
                this.mediaMetaData.mimetype = blob.type;
                this.resetModificationStati();
                this.isImported = true;
                this.mediaBase64 = this.sanitizer.bypassSecurityTrustResourceUrl(window.URL.createObjectURL(blob));

            }

        }
    }

    /*
    public ngOnChanges(): void {
        if (this.mediaBase64 !== null) {
            this.metaData.fileformat = this.fileformat;
            this.resetModificationStati();
            this.isImported = false;
        }
    }
    */

    /**
     * Resets the image meta data.
     */
    public resetMediaMetaData() {
        this.mediaMetaData = {
            mimetype: null,
            fileformat: null,
            filename: null,
            width: 0,
            height: 0,
            originalWidth: 0,
            originalHeight: 0
        };
    }

    /**
     * Does a given string look like an url?
     * @param string The string.
     */
    public stringLooksLikeUrl(string): boolean {
        return /^(http|https|ftp|file):\/\//.test(string);
    }

    /**
     * Calculates the height of the image/cropper area and returns it for the ngStyle on the element.
     */
    get cropperHeight() {
        try {
            return this.componentHeight - this.toolbar.nativeElement.offsetHeight - this.bottomToolbar.nativeElement.offsetHeight + 'px';
        } catch (e) {
            return '0px';
        }
    }

    /**
     * Trigger the file selection dialog of the operating system / web browser and prompt the user to select an image.
     */
    public triggerFileSelectionDialog(): void {
        this.fileSelector.nativeElement.dispatchEvent(new MouseEvent('click', {bubbles: true}));
    }

    public getMediaFromFileSystem(): void {
        let reader = new FileReader();
        reader.onloadend = e => {
            this.resetModificationStati();
            this.isImported = true;
            this.mediaBase64 = reader.result;
        };
        // reader.onerror = e => { };
        reader.readAsDataURL(this.fileFromBrowser);
    }

    /**
     * All the stuff that has to be done after the image of the image tag has been loaded.
     * @param event
     */
    public imageLoaded(event): void {
        if(!this.allowModifications){
            this.emitChange();
        } else {
            let image = this.imageElement.nativeElement;

            if (this.cropper) this.cropper.destroy();
            this.cropper = new Cropper(image, {
                autoCrop: true,
                autoCropArea: 1,
                viewMode: 1,
                zoom: -0.1,
                toggleDragModeOnDblclick: this.allowCropping,
                dragMode: this.allowCropping ? 'crop' : 'move'
            });

            if (this.allowCropping) {
                this.cropper.crop();
            }

            image.addEventListener('ready', () => {
                if (this.cropper) {
                    this.mediaMetaData.originalWidth = this.cropper.getImageData().naturalWidth;
                    this.mediaMetaData.originalHeight = this.cropper.getImageData().naturalHeight;
                    if (this.isDirty) this.emitChange();
                    // this.cropper.zoomTo(1);
                }
            });

            if (this.allowCropping) {
                image.addEventListener('cropend', () => {
                    let cropBoxData = this.cropper.getCropBoxData();
                    this.isCropped = !_.isEmpty(this.cropper.getCropBoxData());
                    if (_.isEqual(cropBoxData, this.lastCropBoxData)) return;
                    this.lastCropBoxData = _.clone(cropBoxData);
                    this.emitChange();
                });
            }

            image.addEventListener('zoom', () => {
                if (this.isEdited) this.emitChange();
            });
        }
    }

    /**
     * The Handler when a file has been dropped.
     * @param droppedFiles
     */
    public onDrop( droppedFiles ): void {
        this.fileFromBrowser = droppedFiles[0];
        this.fileSelectedOrDropped();
    }

    /**
     * Handler in case a file has been dropped externally (image field)
     */
    @Input('droppedFiles') public set onDropExtern( droppedFiles ) {
        if ( droppedFiles ) this.onDrop( droppedFiles );
    }

    /**
     * Get the file type from the mime type.
     * @param fileOrMimetype A file or a string with the mime type.
     */
    public getFileformatFromMimetype(fileOrMimetype: File | string): string {
        if ( fileOrMimetype === null ) return '';
        // @ts-ignore
        const mimetype = ( typeof fileOrMimetype === 'object' ? fileOrMimetype?.type : fileOrMimetype );
        if ( typeof mimetype === 'string' && /^image\/\w+/.test(mimetype)) return mimetype.split('/').pop();
        return '';
    }

    /**
     * Check if the mimetype is allowed.
     * @param type The mimetype.
     */
    public checkMimetype( type ): boolean {
        return type === 'image/jpeg' || type === 'image/webp' || type === 'image/png' || type === 'image/gif';
    }

    public hasLossyCompression(): boolean {
        return this.mediaMetaData.mimetype === 'image/jpeg' || this.mediaMetaData.mimetype === 'image/webp';
    }

    /**
     * Show an error toast in case the file is not an image file or the file type is not allowed.
     * @param type The (possibly not allowed) file type.
     */
    public showFileNotAllowedError( mimetype: string | boolean ): void {
        if (this.fileformatErrorMessageCode) this.toast.clearToast(this.fileformatErrorMessageCode);
        this.fileformatErrorMessageCode = this.toast.sendToast('Not an image file or file type ' + ( mimetype ? '"' + mimetype + '"' : '' ) + ' not supported.', 'error', null, false, this.fileformatErrorMessageCode);
    }

    /**
     * Remove the toast of the last file type error.
     */
    public resetFileNotAllowedError() {
        if (this.fileformatErrorMessageCode) this.toast.clearToast(this.fileformatErrorMessageCode);
    }

    /**
     * The handler when a file has been selected from the file selection window of the operating system / web browser.
     */
    public fileSelectionChange(): boolean {
        if (this.fileSelector.nativeElement.files.length === 1) {
            this.fileFromBrowser = this.fileSelector.nativeElement.files[0];
            this.fileSelectedOrDropped();
        }
        this.fileSelector.nativeElement.value = null;
        return false;
    }

    /**
     * The handler when a new file has been imported (dropped or selected).
     */
    public fileSelectedOrDropped(): void {
        this.resetFileNotAllowedError();
        if ( !this.checkMimetype( this.fileFromBrowser.type )) { // We only accept a file with these image extensions
            this.showFileNotAllowedError( this.getFileExtension( this.fileFromBrowser ));
            this.fileFromBrowser = null;
            return;
        }
        this.resetMediaMetaData();
        this.mediaMetaData.fileformat = this.getFileformatFromMimetype(this.fileFromBrowser);
        this.mediaMetaData.filename = this.fileFromBrowser.name;
        this.mediaMetaData.mimetype = this.fileFromBrowser.type;
        this.getMediaFromFileSystem();
    }

    /**
     * Get the file name extension of a file.
     * @param file
     */
    public getFileExtension(file: File): string {
        return file.name.split('.').pop();
    }

    /**
     * removes the image, resets the base64 string and destroys the cropper instance
     */
    public removeImage(): void {
        this.resetMediaMetaData();

        // if we have A CROPPER DESTROY IT AND SET TO UNDEFINED
        if (this.cropper) {
            this.cropper.destroy();
            this.cropper = undefined;
        }

        // reset the image data and emit the change
        this.mediaBase64 = null;
        this.fileFromBrowser = null;
        this.emitChange();
    }

    /**
     * The parent component wants the image (rotated, mirrored, cropped, resized, ...)
     */
    public getImage(): string {

        // no cropper no image return null
        if (!this.cropper) return null;

        // otherwise extract the aimge
        let image;
        let cropParams: any;

        if(this.maxSizeBySystem || this.maxSizeInput) {
            const box = this.cropper.getCropBoxData();
            cropParams = {
                width: this.maxSizeBySystem ?? this.maxSizeInput,
                height: this.maxSizeBySystem ?? this.maxSizeInput
            }

            // if no heigth and with are set use the media size
            if(!box.width) box.width = this.mediaMetaData.originalWidth;
            if(!box.height) box.height = this.mediaMetaData.originalHeight;

            if (box.width > box.height) {
                cropParams.height = cropParams.height / box.width * box.height;
            } else {
                cropParams.width = cropParams.width / box.height * box.width;
            }
        }

        // workaround for jpeg to remove the gray border bug resize the crop box to -1 of the original size
        const data = this.cropper.getData();
        const widthCropped = data.x > 0 || Math.abs(data.width - this.mediaMetaData.originalWidth) >= 1;
        const heightCropped = data.y > 0 || Math.abs(data.height - this.mediaMetaData.originalHeight) >= 1;

        if (this.mediaMetaData.mimetype == 'image/jpeg') {

            if (!heightCropped || this.maxSizeInput) {
                this.cropper.setData({height: data.height -1});
            }

            if (!widthCropped || this.maxSizeInput) {
                this.cropper.setData({width: data.width -1});
            }
        }


        // generate the image
        image = this.cropper.getCroppedCanvas(cropParams).toDataURL(this.mediaMetaData.mimetype, this.imageQuality);

        // workaround for jpeg to remove the gray border bug restore the previous crop box size
        if (this.mediaMetaData.mimetype == 'image/jpeg') {
            if (!heightCropped || this.maxSizeInput) {
                this.cropper.setData({height: data.height});
            }

            if (!widthCropped || this.maxSizeInput) {
                this.cropper.setData({width: data.width});
            }
        }

        return image.substring(image.indexOf('base64,') + 7);
    }

    /**
     * sets the cropper to move mode
     */
    public setMoveMode() {
        this.cropper.setDragMode('move');
    }

    /**
     * sets the cropper to crop mode
     */
    public setCropMode() {
        this.cropper.setDragMode('crop');
    }

    /**
     * Removes the cropping frame.
     */
    public removeCropping(): void {
        this.cropper.clear();
        this.isCropped = false;
        this.lastCropBoxData = {};
        this.emitChange();
    }

    /**
     * Offer the possibility to resize the image? (button)
     */
    public get canResize(): boolean {
        return this.allowResizing && this.cropper;
    }

    /**
     * Offer the possibility to mirror the image? (button)
     */
    public get canMirror(): boolean {
        return this.allowMirroring && this.cropper;
    }

    /**
     * Offer the possibility to rotate the image? (button)
     */
    public get canRotate(): boolean {
        return this.allowRotating && this.cropper;
    }

    /**
     * Handler if the user has changed the maximal height of the image.
     */
    public maxSizeChanged(): void {
        this.emitChange();
    }

    /**
     * Gets the internal status for the resize checkbox.
     */
    get doResizeByUser() {
        return this._doResizeByUser;
    }

    public ngOnDestroy(): void {
        if (this.fileformatErrorMessageCode) this.toast.clearToast(this.fileformatErrorMessageCode); // In case there is a open toast.
        this.unlistenPasteEvent(); // Don´t leave event listening.
    }

    /**
     * Zoom into the image.
     */
    public zoomIn() {
        this.cropper.zoom(0.1);
    }

    /**
     * Zoom out of the image.
     */
    public zoomOut() {
        this.cropper.zoom(-0.1);
    }

    /**
     * Mirror the image horizontally.
     */
    public mirrorX(): void {
        // if ... else: Workaround for strange behavior of cropper.js in case the image lies sideways (90 or 270 degrees)
        if (this.currentRotation === 90 || this.currentRotation === 270) this.cropper.scaleY(this.yMirrored = this.yMirrored * -1);
        else this.cropper.scaleX(this.xMirrored = this.xMirrored * -1);
        this.emitChange();
    }

    /**
     * Mirror the image vertically.
     */
    public mirrorY(): void {
        // if ... else: Workaround for strange behavior of cropper.js in case the image lies sideways (90 or 270 degrees)
        if (this.currentRotation === 90 || this.currentRotation === 270) this.cropper.scaleX(this.xMirrored = this.xMirrored * -1);
        else this.cropper.scaleY(this.yMirrored = this.yMirrored * -1);
        this.emitChange();
    }

    /**
     * Rotate the image.
     * @param degrees Number of degrees to rotate.
     */
    public rotate(degrees): void {
        this.currentRotation += degrees;
        this.currentRotation = this.currentRotation % 360;
        if (this.currentRotation < 0) this.currentRotation += 360;
        this.cropper.rotateTo(this.currentRotation);
        this.emitChange();
    }

    /**
     * Is the image rotated?
     */
    public get isRotated(): boolean {
        return this.currentRotation !== 0;
    }

    /**
     * Is the image mirrored?
     */
    public get isMirrored(): boolean {
        return this.xMirrored === -1 || this.yMirrored === -1;
    }

    /**
     * Is the image resized?
     */
    public get isResized(): boolean {
        return this.mediaMetaData.width !== this.mediaMetaData.originalWidth || this.mediaMetaData.height !== this.mediaMetaData.originalHeight;
    }

    /**
     * Is the image edited? That means rotated or mirrored or cropped.
     */
    public get isEdited(): boolean {
        return this.isRotated || this.isMirrored || this.isCropped;
    }

    /**
     * Is the image dirty? That means edited, resized or imported.
     */
    public get isDirty(): boolean {
        return this.isEdited || this.isImported || this.isResized;
    }

    /**
     * strips the base64 prefix from the mediaBase64String
     */
    get base64Raw(){
        let b64index = this.mediaBase64.toString().indexOf('base64,')
        return this.mediaBase64.toString().slice(b64index+7);
    }

    public emitChange() {
        this.mimetype.emit( this.mediaMetaData.mimetype );
        this.onChange( this.allowCropping ? this.getImage() : this.base64Raw);
    }

    /**
     * Resets all the modification stati.
     */
    public resetModificationStati(): void {
        this.xMirrored = this.yMirrored = 1;
        this.currentRotation = 0;
        this.isCropped = false;
        this.lastCropBoxData = {};
    }

    /**
     * Handler when the user removes all modifications from the image (button).
     */
    public removeModifications(): void {
        this.cropper.rotateTo(0);
        this.cropper.scale(1, 1); // this.cropper.scale( this.xMirrored === -1 ? -1:1, this.yMirrored === -1 ? -1:1 );
        this.cropper.clear();
        this.isCropped = false;
        this.lastCropBoxData = {};
        this.emitChange();
    }

    /**
     * Is editing (cropping or rotating or mirroring) allowed?
     */
    public get allowEditing(): boolean {
        return this.allowCropping || this.allowRotating || this.allowMirroring;
    }

    /**
     * Set the function to be called
     * when the control receives a change event.
     *
     * @param fn a function
     */
    public registerOnChange(fn: any): void {
        this.onChange = fn;
    }

    /**
     * Set the function to be called
     * when the control receives a touch event.
     *
     * @param fn a function
     */
    public registerOnTouched(fn: any): void {
        this.onTouched = fn;
    }

    /**
     * Write a new value to the element.
     *
     * @param value
     */
    public writeValue( value: string ): void {
        if ( this.fileFromBrowser ) return;
        if ( value && value != '' ) {
            this.mediaBase64 = this.sanitizer.bypassSecurityTrustResourceUrl('data:' + this.mediaMetaData.mimetype + ';base64,' + value );
        }
        this.resetModificationStati();
        this.isImported = false;
    }

    get width(){
        if(this.cropper) {
            const box = this.cropper.getCropBoxData();
            return Math.round(box.width);
        }

        return this.mediaMetaData.originalWidth;
    }

    get height(){
        if(this.cropper) {
            const box = this.cropper.getCropBoxData();
            return Math.round(box.height);
        }

        return this.mediaMetaData.originalHeight;
    }

    get maxSize(){
        return this.maxSizeBySystem ?? this.maxSizeInput;
    }

    get resizedWidth(){
        if(!this.maxSize) return 0;

        let max = this.height > this.width ? this.height : this.width;
        return Math.round(this.width * this.maxSize / max);
    }
    get resizedHeigth(){
        if(!this.maxSize) return 0;

        let max = this.height > this.width ? this.height : this.width;
        return Math.round(this.height * this.maxSize / max);
    }

}
