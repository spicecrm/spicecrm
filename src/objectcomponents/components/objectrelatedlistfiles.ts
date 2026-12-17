/**
 * @module ObjectComponents
 */
import {
  AfterViewInit,
  ChangeDetectorRef,
  Component,
  ComponentRef,
  ElementRef,
  Injector,
  Input,
  effect,
  OnChanges,
  OnDestroy,
  Renderer2,
  SimpleChanges,
  viewChild,
  ViewChild,
  ViewContainerRef,
  ChangeDetectionStrategy,
  OutputEmitterRef
} from "@angular/core";
import {outputToObservable} from '@angular/core/rxjs-interop';
import {filter, switchMap, tap} from 'rxjs/operators';
import {MobileUploadFileI} from '../../services/interfaces.service';
import {model} from "../../services/model.service";
import {language} from "../../services/language.service";
import {toast} from "../../services/toast.service";
import {modelattachments} from "../../services/modelattachments.service";
import {metadata} from "../../services/metadata.service";
import {footer} from "../../services/footer.service";
import {modal} from "../../services/modal.service";
import {configurationService} from "../../services/configuration.service";
import {backend} from "../../services/backend.service";
import {broadcast} from "../../services/broadcast.service";
import {firstValueFrom, Subscription} from "rxjs";
import {AgreementsAddRevisionModal} from "../../modules/agreements/components/agreementsaddrevisionmodal";
import {userpreferences} from "../../services/userpreferences.service";
import {SystemInputSearchTerm} from "../../systemcomponents/components/systeminputsearchterm";
import {navigationtab} from "../../services/navigationtab.service";
import {Router} from "@angular/router";

/**
 * @ignore
 */
declare var moment: any;

/**
 * milliseconds after the last keystroke the indexed file content is searched
 */
const CONTENT_SEARCH_DELAY = 1000;

/**
 * a generic component that renders a panel in teh contect of a model. This allows uploading files and also has a drag and drop functionality to cimply drop files over the component and upload the file
 */
@Component({
    selector: "object-relatedlist-files",
    templateUrl: "../templates/objectrelatedlistfiles.html",
    providers: [modelattachments],
    changeDetection: ChangeDetectionStrategy.Eager,
    standalone: false
})
export class ObjectRelatedlistFiles implements AfterViewInit, OnDestroy, OnChanges {

    /**
     * an object array with base64 files
     */
    @Input() public files: any[] = [];
    /**
     * holds the filtered files list
     * @private
     */
    public filteredFiles: any[] = [];
    /**
     * the fileupload elelent
     */
    @ViewChild("fileupload", {read: ViewContainerRef, static: true}) public fileupload: ViewContainerRef;

    /**
     * the itemcontainer element
     */
    @ViewChild("itemcontainer", {read: ViewContainerRef, static: false}) public itemcontainer: ViewContainerRef;

    /**
     * @ignore
     *
     * passed in component config
     */
    @Input() public componentconfig: any = {};
    /**
     * @ignore
     *
     * keeps if the modal is open or not
     */
    public isopen: boolean = false;
    /**
     * holds the selected category value
     * @private
     */
    public selectedCategoryId: string = '';

    /**
     * holds the default category value
     * @private
     */
    public defaultCategoryId: string = '';

    /**
     * subscribe to the broadcast to catch when files list shall be reloaded
     */
    public broadcastSubscription: any = {};

    /**
     * holds the filter term for files
     * @private
     */
    public filterTerm: string = '';
    /**
     * holds the available categories
     * @private
     */
    public categories: any[] = [];
    /**
     * holds the search timeout
     * @private
     */
    public filterTimeout: number;

    /**
     * the search field of the panel header, focused again when a content search answered
     */
    private searchTermInput = viewChild(SystemInputSearchTerm);

    /**
     * holds the md5 hashes of the files the content search matched, null while no content search has answered
     */
    public contentMatches: string[] = null;

    /**
     * holds the timeout of the content search, which trails the local filtering
     */
    public contentSearchTimeout: number;

    /**
     * indicates that a content search is scheduled but has not been sent yet
     */
    public contentSearchScheduled: boolean = false;

    /**
     * indicates that a content search has been sent and is waiting for its response
     */
    public contentSearchRunning: boolean = false;

    /**
     * show or hide folders
     */
    public showFolders: boolean = false;

    /**
     * if configured, limit the file types to be considered on upload
     */
    public fileTypeActionObject: any;

    /**
     * checks if the upload is allowed
     */
    public allowUpload: boolean = true;

    /**
     * file types that are allowed/not allowed
     */
    public fileTypes: string;

    /**
     * message to be displayed based on the configured file types and the action to perform
     */
    public toastMessage: string;

    /**
     * default sort order
     */
    public fileViewAndSort: {fileview: string, field: string, order: 'desc'|'asc'} = {
        fileview: '',
        field: '',
        order: 'asc'
    }

    /**
     * uploading state
     */
    public isUploading: boolean = false;

    /**
     * whether a file can be taken or picked on another device, which needs the mobile upload landing page and the socket
     */
    public isMobileUploadEnabled: boolean = false;

    /**
     * how many files one QR code takes, set on the attachments administration
     */
    private mobileUploadMaxFiles: number = 1;

    /**
     * holds the components subscriptions     *
     * @private
     */
    public subscriptions: Subscription = new Subscription();

    public tableViewActions: {action: string, label: string}[] = [
        {
            action: 'selectall',
            label: 'LBL_SELECT_ALL'
        },
        {
            action: 'unselectall',
            label: 'LBL_UNSELECT_ALL'
        },
        {
            action: 'download',
            label: 'LBL_DOWNLOAD'
        },
        {
            action: 'delete',
            label: 'LBL_DELETE'
        }
    ]

    constructor(public modelattachments: modelattachments,
                public language: language,
                public model: model,
                public renderer: Renderer2,
                public toast: toast,
                public footer: footer,
                public metadata: metadata,
                public backend: backend,
                public broadcast: broadcast,
                public elementRef: ElementRef,
                public configurationService: configurationService,
                public modal: modal,
                public userpreferences: userpreferences,
                public navigationtab: navigationtab,
                public router: Router,
                public injector: Injector,
                public cdRef: ChangeDetectorRef,
    ) {
        this.isMobileUploadEnabled = !!this.configurationService.getCapabilityConfig('spiceattachments').mobileupload;
        this.mobileUploadMaxFiles = this.configurationService.getCapabilityConfig('spiceattachments').mobileuploadmaxfiles ?? 1;
        this.broadcastSubscription = this.broadcast.message$.subscribe(message => {
            this.handleMessage(message);
        });

        // default category
        if(this.componentconfig.hasOwnProperty('defaultcategory') && this.componentconfig.defaultcategory){
            this.defaultCategoryId = this.componentconfig.defaultcategory;
        }
        // in case no defaultCategoryId is set, load all & display all files
        if(!this.defaultCategoryId && !this.selectedCategoryId) {
            this.selectedCategoryId = '*';
        }

        // if the config exists, limit the file based on it
        this.fileTypeActionObject = this.configurationService.getCapabilityConfig('spiceattachments')?.fileTypes;

        effect(() => {
            if (this.modelattachments.fileActionPerformed() > 0) {
                this.sort(this.fileViewAndSort.field, false, false);
            }
        });
    }

    /**
     * Total number of files available in the display
     */
    get countFiles(){
        return this.modelattachments.files.filter(a => a.file_mime_type != 'folder').length;
    }
    /**
     * Total number of filtered files available in the display (search)
     */
    get countFilteredFiles(){
        return this.filteredFiles.filter(a => a.file_mime_type != 'folder').length;
    }

    /**
     * @ignore
     */
    public ngAfterViewInit() {
        this.setModelData();

        setTimeout(() => this.loadFiles(), 10);

        // subscribe to the broadcast to get a merge notification or reload the file list
        this.subscriptions.add(
            this.broadcast.message$.subscribe(message => this.handleMessage(message))
        );

        // subscribe to the folder change
        this.subscriptions.add(
            this.modelattachments.folderId$.subscribe({
                next: () => {
                    // the content search runs within one folder, so its matches do not survive a change of it
                    this.contentMatches = null;
                    this.searchFileContent();

                    this.filteredFiles = this.filterFiles();
                    if (this.componentconfig.displayAs == 'table') {
                        this.sort(this.fileViewAndSort.field, false, false);
                    }
                }
            })
        )

        this.subscriptions.add(
            this.modelattachments.attachmentDeleted$.subscribe({
                next: () => {
                    this.sort(this.fileViewAndSort.field, false, false);
                }
            })
        )

        this.subscriptions.add(
            this.modelattachments.folderId$.subscribe({
                next: () => {
                    this.modelattachments._files.forEach(file => file.selected = null);
                }
            })
        )

        // set to open if we have set to alwysopen per config
        if(this.componentconfig.alwaysExpanded) this.isopen = true;

        let fileViewPref = this.userpreferences.getPreference('fileviewpref');
        if (fileViewPref) {
            this.fileViewAndSort = fileViewPref;
            this.toggleView(fileViewPref.fileview, true);
        }

        if (fileViewPref && fileViewPref.field != '') {
            this.sort(fileViewPref.field, false, false);
        }
    }

    /**
     * check that we have edit rights on the record
     */
    get canUpload(){
        return this.metadata.checkModuleAcl('Application', "manageattachments") || this.model.checkAccess('edit');
    }

    /**
     * gets the folder id and consider the root value
     */
    get treeFolder(){
        return this.modelattachments.folderId ?? 'root';
    }

    /**
     * sets the folder id and considers the root value
     *
     * @param folderId
     */
    public  setTreeFolder(folderId){
        this.modelattachments.folderId = folderId == 'root' ? null : folderId;
    }

    public ngOnChanges(changes: SimpleChanges) {

        // default category
        if(this.componentconfig.hasOwnProperty('defaultcategory') && this.componentconfig.defaultcategory){
            this.defaultCategoryId = this.componentconfig.defaultcategory;
        }
        // in case no defaultCategoryId is set, load all & display all files
        if(!this.defaultCategoryId && !this.selectedCategoryId) {
            this.selectedCategoryId = '*';
        }
    }

    /**
     * load categories from backend or from configuration data
      * @private
     */
    public loadCategories() {
        // handle default / selected category
        if(!this.selectedCategoryId && this.defaultCategoryId) {
            this.selectedCategoryId = this.defaultCategoryId;
        }

        // categories
        if (this.configurationService.getData('spiceattachments_categories')) {
            this.categories = this.configurationService.getData('spiceattachments_categories');
        }
        this.backend.getRequest('common/spiceattachments/categories/' + this.model.module).subscribe(res => {
            if (!res || !Array.isArray(res)) return;
            this.categories = res;
            this.configurationService.setData('spiceattachments_categories', res);
        });
    }

    /**
     * handle merge message and if the model has beenmerged reload the attachments
     *
     * @param message
     * @private
     */
    public handleMessage(message: any) {
        if(message.messagetype == 'model.merge' && message.messagedata.module == this.model.module && message.messagedata.id == this.model.id){
            this.loadFiles();
        }

        // reload file list
        switch (message.messagetype) {
            case 'attachments.loaded':
                // load attachments only, if we are in the same model
                if(message.messagedata.reload && message.messagedata.module == this.model.module && message.messagedata.id == this.model.id) {
                    // open if we have files
                    if(this.modelattachments._files.length > 0) this.isopen = true;
                    // keep closed
                    this.setFilteredFiles('category', this.selectedCategoryId);
                }
                break;
            case 'attachments.cloned':
                // reload files after cloning
                const clonedFiles = message.messagedata.clonedFiles;
                clonedFiles.forEach((item) => {
                    if (!this.filteredFiles.find(a => a.id == item.id)) {
                        this.filteredFiles.push(item);
                        this.cdRef.detectChanges();
                    }
                });
                break;
        }

    }

    /**
     * initializes the model attachments service and loads the attachments
     */
    public loadFiles() {
        // set the name if we have one
        this.modelattachments.name = this.model.getField('summary_text');

        // set input base64 files
        if (this.files.length > 0) {
            this.doupload(this.files);
        }
        this.modelattachments.getAttachments().subscribe(res => {
            this.filteredFiles = res.map(file => ({...file, selected: null}));
            this.loadCategories();
            // reload container
            this.setFilteredFiles('category', this.selectedCategoryId);

            this.sort(this.fileViewAndSort.field, false, false);
        });
    }

    public setModelData() {
        this.modelattachments.module = this.model.module;
        this.modelattachments.id = this.model.id;
    }

    /**
     * toggle open and closed .. called from teh template button
     */
    public toggleOpen(e: MouseEvent) {
        e.stopPropagation();
        this.isopen = !this.isopen;
    }

    get width(){
        return this.elementRef.nativeElement.getBoundingClientRect().width;
    }

    get containerWidth(){
        return this.itemcontainer ? this.itemcontainer.element.nativeElement.getBoundingClientRect().width : 0;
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
     * extracts the file types that are configured in the general settings
     * and performs a check if the types are allowed to be uploaded
     * @param filesObject
     * @param files
     */
    public handleConfiguredFileTypesAndActions(filesObject: any, files: File): void {
        let parsedObject = JSON.parse(filesObject);
        const [action, fileTypes] = Object.entries(parsedObject)[0]

        this.fileTypes = String(fileTypes);

        // extract file names
        let fileNames: string[] = [];
        Object.entries(files).forEach(obj => fileNames.push((obj[1]['name'])))

        // extract files that are in the upload process
        let fileTypesToBeUploaded: string[] = [];
        fileNames.forEach(fileName => {
            const lastDotIndex = fileName.lastIndexOf('.');
            const fileExtension = lastDotIndex === -1 ? fileName : fileName.substring(lastDotIndex);
            fileTypesToBeUploaded.push(fileExtension);
        });

        // reset allowUpload if previously set to false
        this.allowUpload = true;

        // check each file type based on file types that we allow/not allow
        fileTypesToBeUploaded.forEach(file => {
            const isFileIncluded = this.fileTypes.includes(file);

            if (
                (action === 'exclude' && isFileIncluded) ||
                (action === 'include' && !isFileIncluded)
            ) {
                this.allowUpload = false;
                this.toastMessage = `'${fileTypes}' ${this.language.getLabel(
                    action === 'exclude' ? 'LBL_FILETYPES_NOT_ALLOWED' : 'LBL_FILETYPES_ALLOWED'
                )}`;
            }
        });
    }

    /**
     * handle the drop and upload the files
     * @param files
     */
    public fileDrop(files) {
        if(this.componentconfig.disableupload && this.componentconfig.disableupload === true && !this.canUpload){
            this.toast.sendToast(this.language.getLabel('LBL_UPLOAD_IS_DISABLED'), 'error');
            return false;
        }

        if (this.fileTypeActionObject) {
            this.handleConfiguredFileTypesAndActions(this.fileTypeActionObject, files);
        }

        if (files && files.length >= 1 && this.allowUpload) {
            this.doupload(files);
        } else {
            this.toast.sendToast(this.toastMessage, 'error')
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
     * triggers a file upload. From the select button firing the hidden file upload input
     */
    public addImage() {
        this.modal.openModal('SpiceAttachmentAddImageModal', true, this.injector);
    }

    /**
     * opens the QR code modal and uploads every file taken or picked on another device as it arrives
     */
    public addFromPhone(): void {
        this.modal.openModal('SpiceAttachmentAddFromPhoneModal', true, this.injector).pipe(
            filter((modalRef: ComponentRef<{response: OutputEmitterRef<MobileUploadFileI>}>) => !!modalRef?.instance),
            tap((modalRef: ComponentRef<{response: OutputEmitterRef<MobileUploadFileI>}>) => modalRef.setInput('maxFiles', this.mobileUploadMaxFiles)),
            switchMap((modalRef: ComponentRef<{response: OutputEmitterRef<MobileUploadFileI>}>) => outputToObservable(modalRef.instance.response))
        ).subscribe((file: MobileUploadFileI) =>
            this.doupload([new File([this.decodeBase64(file.file)], file.filename, {type: file.filemimetype})])
        );
    }

    /**
     * the bytes of a base64 encoded file content
     * @param content
     */
    private decodeBase64(content: string): Uint8Array<ArrayBuffer> {
        return Uint8Array.from(atob(content), char => char.charCodeAt(0));
    }

    /**
     * does the upload oif the files
     */
    public uploadFile() {
        let files = this.fileupload.element.nativeElement.files;

        if (this.fileTypeActionObject) {
            this.handleConfiguredFileTypesAndActions(this.fileTypeActionObject, files);
        }

        if(this.allowUpload) {
            this.doupload(files);
        } else {
            this.toast.sendToast(this.toastMessage, 'error');
        }
    }

    /**
     * the upload itself
     *
     * @param files an array with files
     */
    public doupload(files) {
        if (this.componentconfig.revComponent) {
            if (files.length != 1) {
                this.toast.sendToast(this.language.getLabel('LBL_ONE_FILE_ONLY'), 'error');
                return false;
            }
        }

        // handle default / selected category
        if(!this.selectedCategoryId && this.defaultCategoryId) {
            this.selectedCategoryId = this.defaultCategoryId;
        }

        this.isUploading = true;

        this.modelattachments.uploadAttachmentsBase64(files, (this.selectedCategoryId == '*' ? this.defaultCategoryId : this.selectedCategoryId)).subscribe({
            next: (res) => {
                if (this.componentconfig.revComponent) {
                    this.openRevisionModal(files);
                }

                this.sort(this.fileViewAndSort.field, false, false);
                this.isUploading = false;

            },
            error: () => {
                this.toast.sendToast(this.language.getLabel('LBL_ERROR'), 'error');
                this.isUploading = false;
            }
        });
    }

    /**
     *
     * @param files
     * opens AgreementsRevisionModal
     * used only in Agreements Module
     */
    public openRevisionModal(files) {
        let loadingModal = this.modal.await(this.language.getLabel('LBL_LOADING'));
        this.backend.getRequest('common/spiceattachments/module/' + this.model.module + '/' + this.model.id).subscribe(result => {
            loadingModal.emit(true);
            if (result) {
                this.modal.openModal('AgreementsAddRevisionModal', true, this.injector).subscribe(
                    (modalRef: ComponentRef<AgreementsAddRevisionModal>) => {
                        modalRef.instance.files = files;
                        modalRef.instance.revComponent = this.componentconfig;
                        modalRef.instance.spiceattachment = files[0];

                        modalRef.instance.responseSubject.subscribe({
                            next: res => {
                                if (!res) return;
                                this.toast.sendToast('MSG_REVISION_CREATED', 'success');
                                // re-initialize modelattachments model for Agreements
                                this.setModelData();
                            }
                        })
                    }
                );
            } else {
                this.toast.sendToast(this.language.getLabel('LBL_ERROR'), 'error');
            }
        });
    }

    /**
     * set filtered files by action
     * @param action
     * @param value
     * @private
     */
    public setFilteredFiles(action: string, value: string) {
        switch (action) {
            case 'category':
                this.selectedCategoryId = value;
                this.filteredFiles = this.filterFiles();
                break;
            case 'input':
                const term = value.toLowerCase();
                this.filterTerm = value;
                this.contentMatches = null;
                window.clearTimeout(this.filterTimeout);
                this.filterTimeout = window.setTimeout(() => {
                    // the items on display stay until the content search answers and the filtering is complete
                    if (!this.contentSearchActive) this.filteredFiles = this.filterFiles();
                }, 600);
                this.searchFileContent();
        }
    }

    /**
     * true if the record has anything attached at all, folders included and independent of the selected folder
     */
    get hasAttachments() {
        return this.modelattachments._files.length > 0;
    }

    /**
     * true if the content of at least one of the files has been indexed, nothing is searchable otherwise
     */
    get hasIndexedFiles() {
        return this.modelattachments.files.some(file => !!file.date_indexed);
    }

    /**
     * searches the indexed content of the files a second after the last keystroke, skipped while no file is indexed
     * @private
     */
    private searchFileContent() {
        window.clearTimeout(this.contentSearchTimeout);
        this.contentSearchScheduled = false;

        if (!this.filterTerm || !this.hasIndexedFiles) return;

        // scheduled counts as searching, so the empty result of the local filtering is not rendered in between
        this.contentSearchScheduled = true;

        this.contentSearchTimeout = window.setTimeout(() => {
            this.contentSearchScheduled = false;
            this.contentSearchRunning = true;

            this.backend.postRequest('search/attachments', {}, {
                searchterm: this.filterTerm,
                bean_module: this.model.module,
                bean_id: this.model.id,
                folder_id: this.modelattachments.folderId ?? ''
            }).subscribe({
                next: (res) => {
                    this.contentSearchRunning = false;
                    this.setContentMatches(res?.files ?? []);
                    this.filteredFiles = this.filterFiles();
                    this.focusSearchTerm();
                },
                error: () => {
                    this.contentSearchRunning = false;
                    this.filteredFiles = this.filterFiles();
                    this.focusSearchTerm();
                }
            });
        }, CONTENT_SEARCH_DELAY);
    }

    /**
     * keeps the matched files and the passages the search highlighted in them, the passages on the file itself so
     * every rendering of it can offer them
     * @param matchedFiles
     * @private
     */
    private setContentMatches(matchedFiles: {filemd5: string, highlight: {[field: string]: string[]}}[]) {
        this.contentMatches = matchedFiles.map(matchedFile => matchedFile.filemd5);

        this.modelattachments._files.forEach(file =>
            file.highlight = matchedFiles.find(matchedFile => matchedFile.filemd5 == file.filemd5)?.highlight ?? null
        );
    }

    /**
     * focuses the search field of the header again, deferred since the field is only enabled again with the next
     * change detection run and a disabled input takes no focus
     * @private
     */
    private focusSearchTerm() {
        window.setTimeout(() => this.searchTermInput()?.focus());
    }

    /**
     * true while a content search is scheduled or on its way, so nothing is reported as not found yet
     */
    get contentSearchActive() {
        return this.contentSearchScheduled || this.contentSearchRunning;
    }

    /**
     * return the filtered files
     * @private
     */
    private filterFiles(){
        let filteredFiles = this.modelattachments.files;

        if(this.selectedCategoryId){
            filteredFiles = (this.selectedCategoryId == '*' || !this.selectedCategoryId) ? filteredFiles : filteredFiles
                .filter(file => !!file.category_ids && file.category_ids.includes(this.selectedCategoryId));
        }

        if(this.filterTerm){
            const term = this.filterTerm.toLowerCase();
            filteredFiles = term.length == 0 ? filteredFiles : filteredFiles
                .filter(file => file.filename.toLowerCase().includes(term) || (!!file.display_name && file.display_name.toLowerCase().includes(term)) || (!!file.text && file.text.toLowerCase().includes(term)) || (!!this.contentMatches && this.contentMatches.includes(file.filemd5)));
        }

        return /*this.showFolders ? filteredFiles.filter(f => f.file_mime_type != 'folder') : */  filteredFiles;
    }

    /**
     * toggle big thumbnail value
     */
    public toggleView(view: string, isInit: boolean = false) {
        if (!this.componentconfig) {
            this.componentconfig = {};
        }
        this.componentconfig.displayAs = view;

        this.fileViewAndSort.fileview = view;

        if (!isInit) {
            this.userpreferences.setPreference('fileviewpref', this.fileViewAndSort);
        }
    }

    get changeViewIcon() {
        switch (this.fileViewAndSort.fileview) {
            case 'table':
                return 'table';
            case 'file':
                return 'file';
            case 'bigThumbnail':
                return 'ad_set';
        }
    }

    public filedate(date) {
        let formattedDate = date ? new moment(date) : '';
        return formattedDate.format(this.userpreferences.getDateFormat());
    }

    get selectedFiles() {
        return this.modelattachments._files.filter(file => file.selected);
    }

    public fileSize(file): any {
        if (file.file_mime_type == 'folder') {
            let folderSize = this.modelattachments.calcFolderSize(file.id);
            return folderSize ? this.modelattachments.humanFileSize(folderSize) : '';
        }

        return file.filesize ? this.modelattachments.humanFileSize(file.filesize) : '';
    }

    public filename(file) {
        return file.display_name ? file.display_name : file.filename;
    }

    public toggleSelectFile(file) {
        file.selected = !file.selected;
    }

    public actionDisabled(action) {
        if (action == 'selectall') return false;
        return this.selectedFiles.length == 0;
    }

    public async doAction(action) {
        if (this.actionDisabled(action)) return;

        switch (action) {
            case 'selectall':
                this.filteredFiles.forEach(file => file.selected = true);
                break;
            case 'unselectall':
                this.filteredFiles.forEach(file => file.selected = false);
                break;
            case 'download':
                const loading = this.modal.await(this.language.getLabel('LBL_DOWNLOADING'));
                this.backend.downloadFile({
                    route: `common/spiceattachments/module/${this.model.module}/${this.model.id}/download`,
                    method: 'POST',
                    params: null,
                    body: { selectedAttachments: this.selectedFiles.map(file => file.id) },
                    headers: null
                } as any, 'testing', 'application/zip').subscribe({
                    next: () => {
                        loading.emit(true);
                    },
                    error: () => {
                        loading.emit(true);
                        this.toast.sendToast(this.language.getLabel('LBL_ERROR'), 'error');
                    }
                });
                break;
            case 'delete':
                let modalRes = await firstValueFrom(this.modal.prompt('confirm', 'MSG_DELETE_RECORD', 'LBL_DELETE'));

                if (modalRes) {
                    this.backend.deleteRequest(`common/spiceattachments/module/${this.model.module}/${this.model.id}/deleteattachments`,
                        {selectedAttachments: this.selectedFiles.map(file => file.id).join(',')}
                    ).subscribe(() => {
                        this.toast.sendToast(this.language.getLabel('LBL_DELETED'), 'success');
                        this.loadFiles();
                    });
                }

        }
    }

    public openInTab(file) {
        if(file.file_mime_type == 'folder') {
            this.modelattachments.folderId = file.id;
            this.sort(this.fileViewAndSort.field, false, false);
        } else {

            let fileTypeArray = file.file_mime_type.toLowerCase().split("/");

            let supportedMimeTypes = ['pdf', 'msg'];

            if (this.metadata.configuration.getCapabilityConfig('txcontrol').isActive) {
                supportedMimeTypes.push('vnd.openxmlformats-officedocument.wordprocessingml.document');
            }

            const applicationFile =  fileTypeArray[0] == 'application' && !supportedMimeTypes.includes(fileTypeArray[1]);
            const csvFile = fileTypeArray[0] == 'text' && fileTypeArray[1] == 'csv';

            if(applicationFile || csvFile) {
                this.modelattachments.downloadAttachment(file.id, file.filename);
                return;
            }

            let routePrefix = '';
            if (this.navigationtab?.tabid) {
                routePrefix = '/tab/' + this.navigationtab.tabid;
            }
            this.router.navigate([`${routePrefix}/attachment/${file.id}/${this.modelattachments.module}/${this.modelattachments.id}`]);
        }
    }

    /**
     *
     * @param sortField field to be used for sorting
     * @param toggle if the sort order should be toggled
     * @param setPref on init don't set prefs
     */
    public sort(sortField: string, toggle: boolean = true, setPref: boolean = true) {
        if (toggle) {
            this.fileViewAndSort.order = this.fileViewAndSort.order == 'asc' ? 'desc' : 'asc';
        }

        this.fileViewAndSort.field = sortField;

        if (setPref) {
            this.userpreferences.setPreference('fileviewpref', this.fileViewAndSort);
        }

        this.filteredFiles.sort((a, b) => {
            const aIsFolder = a.file_mime_type === 'folder';
            const bIsFolder = b.file_mime_type === 'folder';

            if (aIsFolder !== bIsFolder) {
                return aIsFolder ? -1 : 1;
            }

            let aVal = a[sortField];
            let bVal = b[sortField];

            if (this.fileViewAndSort.field == 'filename') {
                aVal = this.filename(a);
                bVal = this.filename(b);
            }

            if (sortField == 'date') {
                aVal = new Date(aVal);
                bVal = new Date(bVal);
                const comparison = aVal - bVal;
                return this.fileViewAndSort.order === 'desc' ? -comparison : comparison;
            } else {
                const comparison = String(aVal).localeCompare(
                    String(bVal),
                    undefined,
                    { numeric: true, sensitivity: 'base' }
                );
                return this.fileViewAndSort.order === 'desc' ? -comparison : comparison;
            }
        });
    }

    public toggleFolders(){
        this.showFolders = !this.showFolders;
        this.filteredFiles = this.filterFiles();
        this.sort(this.fileViewAndSort.field, false, false);
        this.cdRef.detectChanges();
    }

    /**
     * make sure on destroy to unsubscribe from the broadcast
     */
    public ngOnDestroy() {
        this.broadcastSubscription.unsubscribe();
        window.clearTimeout(this.filterTimeout);
        window.clearTimeout(this.contentSearchTimeout);
        this.contentSearchScheduled = false;
        this.contentSearchRunning = false;
    }

    /**
     * adds a folder
     */
    public addFolder(){
        this.modal.prompt('input', null, 'LBL_FOLDER_NAME').subscribe({
            next: (foldername) => {
                if(foldername){
                    this.modelattachments.createFolder(foldername).subscribe({
                        next: (folderID) => {
                            this.modelattachments.folderId = folderID;
                            // this.filteredFiles = this.filterFiles();
                        }
                    });
                }
            }
        })
    }
}
