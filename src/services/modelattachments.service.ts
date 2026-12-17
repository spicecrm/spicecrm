/**
 * @module services
 */
import {Injectable, OnDestroy, signal, WritableSignal} from "@angular/core";
import {BehaviorSubject, Observable, Subject, Subscription} from "rxjs";

import {configurationService} from "./configuration.service";
import {session} from "./session.service";
import {backend} from "./backend.service";
import {toast} from "./toast.service";
import {language} from "./language.service";
import {broadcast} from "./broadcast.service";
import {model} from "./model.service";
import {modal} from "./modal.service";
import {readUsedSize} from "chart.js/helpers";

/**
 * @ignore
 */
declare var moment: any;

/**
 * handles the model attachments. Can be instantiated in the contect of a model with an id and allows the dsplay as well as manipulation of attachments
 */
@Injectable()
export class modelattachments implements OnDestroy {
    /**
     * reference id will be sent with each backend request to enable canceling the pending requests
     */
    public httpRequestsRefID: string = window._.uniqueId('model_attachments_http_ref_');
    /**
     * the module of the parent object this is linked to
     */
    public module: string;

    /**
     * the id of the parent bean
     */
    public id: string;

    /**
     * the name of an object
     */
    public name: string;

    /**
     * the toal attachment count
     */
    public count: number = 0;

    /**
     * the files loaded
     */
    public _files: any[] = [];

    /**
     * true while the list of files is being loaded, held in a signal so views reading loading refresh inside OnPush hosts
     */
    private loadingState: WritableSignal<boolean> = signal<boolean>(false);

    /**
     * true while the list of files is being loaded
     */
    public get loading(): boolean {
        return this.loadingState();
    }

    /**
     * sets whether the list of files is being loaded
     * @param isLoading
     */
    public set loading(isLoading: boolean) {
        this.loadingState.set(isLoading);
    }

    /**
     * an emitter that emits when the atatchments are loaded
     */
    public loaded: boolean = false;

    /**
     * an emitter that emits when the atatchments are loaded
     */
    public loaded$: BehaviorSubject<boolean>;

    /**
     * the current folderid
     */
    public _folderId: string = null;

    /**
     * an emitter that emits when the atatchments are loaded
     */
    public folderId$: BehaviorSubject<string>;

    /**
     * an array for the breadcrumbs
     */
    public folderBreadCrumbs: any[] = [];

    /**
     * holds the folders in a structure for the system-tree
     */
    public folderTreeItems: any[] = [];

    /**
     * total file size of the attachments
     */
    public totalFileSize: number = 0;

    /**
     * total human-readable file size
     */
    public totalHumanFileSize: string = '0 B';

    /**
     * emits the action when the attachment is deleted
     */
    public attachmentDeleted$: Subject<boolean> = new Subject<boolean>();

    /**
     * counter incremented whenever the attachment list or an upload state changes, for components to react to
     */
    public fileActionPerformed: WritableSignal<number> = signal(0);

    /**
     * a colection of subscriptions
     */
    public subscriptions: Subscription = new Subscription();

    constructor(
        public backend: backend,
        public configurationService: configurationService,
        public session: session,
        public toast: toast,
        public broadcast: broadcast,
        public language: language,
        public modal: modal
    ) {
        this.loaded$ = new BehaviorSubject<boolean>(false);
        this.folderId$ = new BehaviorSubject<string>(null);

        // listen once for the lifetime of the service, a subscription per load would multiply the handling
        this.subscriptions.add(
            this.broadcast.message$.subscribe(message => {
                this.handleMessage(message);
            })
        );
    }

    get files() {
        return this._files.filter(f => (this._folderId && f.folder_id == this._folderId) || (!this._folderId && !f.folder_id)).sort((a, b) => {
            if (a.file_mime_type == 'folder' && b.file_mime_type != 'folder') return -1;
            if (b.file_mime_type == 'folder' && a.file_mime_type != 'folder') return 1;
            return a.filename.localeCompare(b.filename);
        });
    }

    set files(f) {
        this._files = f;
        this.calculateTotalFileSize();
    }

    get folderId() {
        return this._folderId;
    }

    set folderId(f) {
        this._folderId = f;
        this.folderId$.next(f);

        // build the breadcrumbs
        this.folderBreadCrumbs = [];
        this.buildBreadCrumbs(f);
    }

    /**
     * builds the breadcrumbs
     *
     * @private
     */
    private buildBreadCrumbs(folderId) {
        // get the current Item
        let f = this._files.find(f => f.id == folderId);
        if(f) {
            this.folderBreadCrumbs.unshift({
                id: f.id,
                name: f.filename
            });

            if (f.folder_id) this.buildBreadCrumbs(f.folder_id);
        }
    }

    public buildTree() {
        this.folderTreeItems = this._files.filter(f => f.file_mime_type == 'folder').map(f => {
            return {
                id: f.id,
                parent_id: f.folder_id ?? 'root',
                name: f.filename + ' (' + this.itemsInFolder(f.id, true) + ')',
                clickable: true
            }
        });

        // add the top folder
        this.folderTreeItems.unshift({
            id: 'root',
            parent_id: null,
            name: (this.name ?? 'root') + ' (' + this.itemsInFolder(null, true) + ')',
            clickable: true
        })
    }

    /**
     * returns the count of the attachments
     */
    public getCount(categoryId?: string): Observable<any> {
        let retSubject = new Subject();
        this.backend.getRequest(`common/spiceattachments/module/${this.module}/${this.id}/count`, {categoryId}, this.httpRequestsRefID).subscribe({
            next: response => {
                // set the count
                this.count = response.count;

                retSubject.next(this.count);
                retSubject.complete();
            },
            error: () => {
                retSubject.complete();
            }
        });
        return retSubject.asObservable();
    }

    /**
     * broadcasts the total number of files found
     * sends a reload information
     */
    public broadcastAttachmentCount() {
        this.fileActionPerformed.update(value => value + 1);
        this.broadcast.broadcastMessage('attachments.loaded', {
            module: this.module,
            id: this.id,
            attachmentcount: this.count,
            reload: true
        });
    }

    /**
     * loads the attachments
     */
    public getAttachments(categoryId?: string): Observable<any> {
        let retSubject = new Subject();

        this._files = [];
        this.loading = true;
        this.backend.getRequest(`common/spiceattachments/module/${this.module}/${this.id}`, {categoryId}, this.httpRequestsRefID).subscribe({
            next: response => {
                for (let attId in response) {
                    if (!this._files.find(a => a.id == attId)) {
                        response[attId].date = new moment(response[attId].date);
                        this._files.push(response[attId]);
                    }
                }

                this.calculateTotalFileSize();

                // set the count
                this.count = this._files.filter(a => a.file_mime_type != 'folder').length;

                // broadcast the count
                this.broadcastAttachmentCount();

                this.loading = false;
                // this._files = response;

                // close the subject
                retSubject.next(this._files);
                retSubject.complete();

                this.loaded = true;

                // build the folder tree
                this.buildTree();

                // emit on the service
                this.loaded$.next(true);
            },
            error: error => {
                this.loading = false;

                // close the subject
                retSubject.error(error);
                retSubject.complete();
            }

        });

        return retSubject.asObservable();
    }

    /**
     * clones the attachments from another model
     *
     * @param parentModel
     * @param categoryId
     * @param excludedFileIds
     */
    public cloneAttachments(parentModel: model, categoryId?: string, excludedFileIds?: string[]): Observable<any> {
        let retSubject = new Subject();
        this.backend.postRequest(`common/spiceattachments/module/${this.module}/${this.id}/clone/${parentModel.module}/${parentModel.id}`, {}, {
            categoryId,
            excludedFileIds
        }, this.httpRequestsRefID).subscribe({
            next: response => {
                for (let attId in response) {
                    if (!this._files.find(a => a.id == attId)) {
                        response[attId].date = new moment(response[attId].date);
                        this._files.push(response[attId]);
                    }
                }

                this.calculateTotalFileSize();

                // set the count
                this.count = this._files.length;

                // broadcast the count
                this.broadcastAttachmentCount();

                // close the subject
                retSubject.next(this._files);
                retSubject.complete();
            },
            error: error => {
                this.loading = false;

                // close the subject
                retSubject.error(error);
                retSubject.complete();
            }

        });
        return retSubject.asObservable();
    }

    /**
     * calculate the file size of the available files
     * @private
     */
    private calculateTotalFileSize() {
        let sum = 0;
        this._files.forEach((f) => {
            sum += parseInt(f.filesize) || 0;
        });
        this.totalFileSize = sum;
        this.totalHumanFileSize = this.humanFileSize(sum)
    }

    /**
     * returns the passages a content search matched in the file, formatted for a help text popover, empty for a file
     * the search did not match
     * @param file
     */
    public getHighlightText(file: any): string {
        if (!file.highlight) return '';

        return Object.values(file.highlight)
            .flat()
            .map((passage: string) => '\u2022 ' + this.toPlainText(passage))
            .join('\n\n');
    }

    /**
     * turns a passage the search engine highlighted into plain text, keeping the matched words in brackets, as a
     * popover renders text rather than markup
     * @param passage
     */
    private toPlainText(passage: string): string {
        return passage
            .replace(/<em>/g, '[')
            .replace(/<\/em>/g, ']')
            .replace(/<[^>]*>/g, '')
            .replace(/&amp;/g, '&')
            .replace(/&lt;/g, '<')
            .replace(/&gt;/g, '>')
            .replace(/&quot;/g, '"')
            .replace(/&#39;/g, "'");
    }

    /**
     * returns the human-readable file size for the display
     *
     * @param filesize
     */
    public humanFileSize(filesize) {
        let thresh = 1024;
        let bytes: number = filesize;
        if (Math.abs(filesize) < thresh) {
            return bytes + " B";
        }
        let units = ["kB", "MB", "GB", "TB", "PB", "EB", "ZB", "YB"];
        let u = -1;
        do {
            bytes /= thresh;
            ++u;
        } while (Math.abs(bytes) >= thresh && u < units.length - 1);
        return bytes.toFixed(1) + " " + units[u];
    }

    /**
     * upload files from teh files passed back from a drop or a file select input
     *
     * @param files
     * @param systemCategoryId
     */
    public uploadAttachmentsBase64(files, systemCategoryId?: string): Observable<any> {
        if (files.length === 0) {
            return;
        }

        let retSub = new Subject<any>();
        let maxSize = this.configurationService.getSystemParamater('upload_maxsize');

        for (let file of files) {
            // check max filesize
            if (maxSize && file.size > maxSize) {
                this.toast.sendToast(this.language.getLabelFormatted('LBL_EXCEEDS_MAX_UPLOADFILESIZE', [file.name, this.humanFileSize(maxSize)]), 'error');
                continue;
            }

            let newfile = {
                date: new moment(),
                file: '',
                file_mime_type: file.type ? file.type : 'application/octet-stream',
                filesize: file.size,
                filename: file.name,
                category_ids: systemCategoryId,
                filemd5: undefined,
                id: '',
                text: '',
                thumbnail: '',
                user_id: '1',
                user_name: 'admin',
                uploadprogress: 0,
                folder_id: this.folderId ?? ''
            };
            this._files.unshift(newfile);
            this.calculateTotalFileSize();

            // broadcast the count
            this.count++;
            this.broadcastAttachmentCount();

            this.readFile(file).subscribe(() => {
                this.uploadForUploadAttachmentsBase64(newfile, retSub, file);
            });

        }

        return retSub.asObservable();
    }

    /**
     * uploads  set of files based on an array with the files where the filecontent is the base64 encoded string
     *
     * @param files
     */
    public uploadAttachmentsBase64FromArray(files): Observable<any> {
        if (files.length === 0) {
            return;
        }

        let retSub = new Subject<any>();
        let maxSize = this.configurationService.getSystemParamater('upload_maxsize');

        for (let file of files) {
            // check max filesize
            if (maxSize && file.size > maxSize) {
                this.toast.sendToast(this.language.getLabelFormatted('LBL_EXCEEDS_MAX_UPLOADFILESIZE', [file.name, this.humanFileSize(maxSize)]), 'error');
                continue;
            }

            let newfile = {
                date: new moment(),
                file: '',
                file_mime_type: file.type ? file.type : 'application/octet-stream',
                filesize: file.size,
                filename: file.name,
                filemd5: undefined,
                id: '',
                text: '',
                thumbnail: '',
                user_id: this.session.authData.userId,
                user_name: this.session.authData.userName,
                uploadprogress: 0,
                folder_id: this.folderId
            };
            this._files.unshift(newfile);
            this.calculateTotalFileSize();

            // broadcast the count
            this.count++;
            this.broadcastAttachmentCount();

            this.uploadForUploadAttachmentsBase64(newfile, retSub, file);
        }

        return retSub.asObservable();
    }

    /**
     * simply adds the files .. assuming the upload files exist
     *
     * @param files
     */
    public addFiles(files) {
        if (files.length === 0) {
            return;
        }

        for (let file of files) {

            let newfile = {
                date: new moment(),
                file: '',
                file_mime_type: file.type ? file.type : 'application/octet-stream',
                filesize: file.size,
                filename: file.name,
                filemd5: file.filemd5,
                id: '',
                text: '',
                thumbnail: file.thumbnail,
                user_id: this.session.authData.userId,
                user_name: this.session.authData.userName,
                folder_id: this.folderId
            };
            this._files.unshift(newfile);
            this.calculateTotalFileSize();
        }
    }

    /**
     * upload part of "uploadAttachmentsBase64" function
     *
     * @param newfile
     * @param retSub
     * @param file
     */
    public uploadForUploadAttachmentsBase64(newfile, retSub, file) {


        let progressSubscription = new BehaviorSubject<number>(0);
        progressSubscription.subscribe(value => {
            newfile.uploadprogress = Math.floor(value);
            // retSub.next({progress: {total: e.total, loaded: e.loaded}});
        });

        let fileBody = {
            file: file.filecontent,
            filename: file.name,
            filemimetype: file.type ? file.type : 'application/octet-stream',
            category_ids: newfile.category_ids,
            folder_id: newfile.folder_id
        };

        // determine the upload URL
        // if we just upload or also link to a bean
        let url = 'common/spiceattachments';
        if (this.module && this.id) {
            url += `/module/${this.module}/${this.id}`;
        }

        this.backend.postRequestWithProgress(url, null, fileBody, progressSubscription, this.httpRequestsRefID).subscribe({
            next: (retVal) => {
                newfile.id = retVal[0].id;
                newfile.thumbnail = retVal[0].thumbnail;
                newfile.filemd5 = retVal[0].filemd5;
                newfile.user_id = retVal[0].user_id;
                newfile.user_name = retVal[0].user_name;
                delete (newfile.uploadprogress);
                this.fileActionPerformed.update(value => value + 1);

                retSub.next({files: retVal});
                retSub.complete();
            }
        });

    }

    /**
     * upload a file from  a base 64 string directly
     *
     * @param filecontent
     * @param filename
     * @param filetype
     * @param systemCategoryId
     */
    public uploadFileBase64(filecontent: string, filename: string, filetype: string, systemCategoryId?: string): Observable<any> {

        let retSub = new Subject<any>();
        let maxSize = this.configurationService.getSystemParamater('upload_maxsize');

        // check max filesize
        if (maxSize && atob(filecontent).length > maxSize) {
            this.toast.sendToast(this.language.getLabelFormatted('LBL_EXCEEDS_MAX_UPLOADFILESIZE', [filename, this.humanFileSize(maxSize)]), 'error');
            return;
        }

        let newfile = {
            date: new moment(),
            file: '',
            file_mime_type: filetype ? filetype : 'application/octet-stream',
            filesize: atob(filecontent).length,
            filename: filename,
            filemd5: undefined,
            id: '',
            text: '',
            thumbnail: '',
            user_id: '1',
            user_name: 'admin',
            category_ids: systemCategoryId,
            uploadprogress: 0,
            folder_id: this.folderId
        };
        this._files.unshift(newfile);
        this.calculateTotalFileSize();

        // broadcast the count
        this.count++;
        this.broadcastAttachmentCount();

        let progressSubscription = new BehaviorSubject<number>(0);
        progressSubscription.subscribe(value => {
            newfile.uploadprogress = Math.floor(value);
            // retSub.next({progress: {total: e.total, loaded: e.loaded}});
        });

        let fileBody = {
            file: filecontent,
            filename: filename,
            filemimetype: filetype ? filetype : 'application/octet-stream',
            category_ids: newfile.category_ids,
            folder_id: newfile.folder_id
        };

        // determine the upload URL
        // if we just upload or also link to a bean
        let url = 'common/spiceattachments';
        if (this.module && this.id) {
            url += `/module/${this.module}/${this.id}`;
        }

        this.backend.postRequestWithProgress(url, null, fileBody, progressSubscription, this.httpRequestsRefID).subscribe({
            next: (retVal) => {
                newfile.id = retVal[0].id;
                newfile.thumbnail = retVal[0].thumbnail;
                newfile.filemd5 = retVal[0].filemd5;
                newfile.user_id = retVal[0].user_id;
                newfile.user_name = retVal[0].user_name;
                delete (newfile.uploadprogress);
                this.fileActionPerformed.update(value => value + 1);

                retSub.next({files: retVal});
                retSub.complete();
            }
        });

        return retSub.asObservable();
    }

    /**
     * loads the file locally using the HTML5 FileReader
     * @param file
     */
    public readFile(file): Observable<any> {
        let responseSubject = new Subject<any>();
        let reader: any = new FileReader();
        reader.file = file;
        reader.onloadend = (e) => {
            let filecontent = reader.result.toString();
            filecontent = filecontent.substring(filecontent.indexOf('base64,') + 7);

            let file = reader.file;
            file.filecontent = filecontent;
            responseSubject.next(file);
            responseSubject.complete();
        };
        reader.readAsDataURL(file);
        return responseSubject.asObservable();
    }

    /**
     * creates a new folder
     *
     * @param folderName
     */
    public createFolder(folderName) {
        let retSubject: Subject<string> = new Subject<string>();

        this.backend.postRequest(`common/spiceattachments/module/${this.module}/${this.id}/folder`, {}, {
            folder_name: folderName,
            folder_id: this._folderId
        }).subscribe({
            next: (f) => {
                this._files.unshift(f);
                this.buildTree();
                retSubject.next(f.id);
            },
            error: () => {
                retSubject.error('error creating folder');
                retSubject.complete();
            }
        })

        return retSubject.asObservable();
    }

    /**
     * returns the items ina given Folder
     *
     * @param folderId
     */
    public itemsInFolder(folderId, filesonly = false) {
        return this._files.filter(f => f.folder_id == folderId && (!filesonly || (filesonly && f.file_mime_type != 'folder'))).length;
    }

    /**
     * delete an attachment
     *
     * @param id
     */
    public deleteAttachment(id) {
        this.backend.deleteRequest(`common/spiceattachments/module/${this.module}/${this.id}/${id}`, null, this.httpRequestsRefID)
            .subscribe({
                next: () => {
                    let index = this._files.findIndex(f => f.id == id);
                    this._files.splice(index, 1);

                    this.calculateTotalFileSize();

                    // rebuild the tree
                    this.buildTree();

                    // emit the current folder id so components redraw
                    this.folderId$.next(this.folderId);

                    // broadcast the count
                    this.count--;
                    this.broadcastAttachmentCount();

                    this.attachmentDeleted$.next(true);
                },
                error: (error) => {
                    this.toast.sendToast('Cannot delete attachment.', 'error', error.error.error.message, false);
                }
            });
    }

    /**
     * doanloads an attachment int he local browser
     *
     * @param id
     * @param name
     */
    public downloadAttachment(id, name?) {
        this.backend.getRequest(`common/spiceattachments/module/${this.module}/${this.id}/${id}`, null, this.httpRequestsRefID).subscribe({
            next: (fileData) => {
                let blob = this.b64toBlob(fileData.file, fileData.file_mime_type);
                let blobUrl = URL.createObjectURL(blob);
                let a = document.createElement("a");
                document.body.appendChild(a);
                a.href = blobUrl;
                a.download = name ? name : fileData.filename;
                a.type = fileData.file_mime_type;
                a.click();
                a.remove();
            }
        });
    }


    /**
     * doanloads an attachment in he local browser that is retrived from a field on a bean
     *
     * @param id
     * @param name
     */
    public downloadAttachmentForField(module, id, field, name?) {
        this.backend.getRequest(`common/spiceattachments/module/${module}/${id}/byfield/${field}`, null, this.httpRequestsRefID).subscribe(fileData => {
            let blob = this.b64toBlob(fileData.file, fileData.file_mime_type);
            let blobUrl = URL.createObjectURL(blob);
            let a = document.createElement("a");
            document.body.appendChild(a);
            a.href = blobUrl;
            a.download = fileData.filename;
            a.type = fileData.file_mime_type;
            a.click();
            a.remove();
        });
    }


    /**
     * retrueves an attachment with a given id for a model
     * @param id
     */
    public getAttachment(id): Observable<any> {
        let retSubject = new Subject();

        this.backend.getRequest(`common/spiceattachments/module/${this.module}/${this.id}/${id}`, null, this.httpRequestsRefID).subscribe({
            next:
                fileData => {
                    retSubject.next(fileData.file);
                    retSubject.complete();
                },
            error: err => {
                retSubject.error(err);
                retSubject.complete();
            }
        });

        return retSubject.asObservable();
    }

    /**
     * helper to convert a base64 string to a BLOB the browser can use
     * @param b64Data
     * @param contentType
     * @param sliceSize
     */
    public b64toBlob(b64Data, contentType = '', sliceSize = 512) {

        let byteCharacters = atob(b64Data);
        let byteArrays = [];

        for (let offset = 0; offset < byteCharacters.length; offset += sliceSize) {
            let slice = byteCharacters.slice(offset, offset + sliceSize);

            let byteNumbers = new Array(slice.length);
            for (let i = 0; i < slice.length; i++) {
                byteNumbers[i] = slice.charCodeAt(i);
            }

            let byteArray = new Uint8Array(byteNumbers);

            byteArrays.push(byteArray);
        }

        let blob = new Blob(byteArrays, {type: contentType});
        return blob;
    }

    /**
     * opens the attachment
     *
     * @param id
     * @param name
     */
    public openAttachment(id, name?) {
        this.backend.getRequest(`common/spiceattachments/module/${this.module}/${this.id}/${id}`, null, this.httpRequestsRefID).subscribe(fileData => {
            let blob = this.b64toBlob(fileData.file, fileData.file_mime_type);
            let blobUrl = URL.createObjectURL(blob);
            window.open(blobUrl, "_blank");
        });
    }

    /**
     * retrieves all attachment data from backend
     * @param attachmentId
     */
    public getAttachmentData(attachmentId): Observable<any> {
        let retSubject = new Subject();

        this.backend.getRequest(`common/spiceattachments/module/${this.module}/${this.id}/${attachmentId}`, null, this.httpRequestsRefID).subscribe({
            next: (fileData) => {
                retSubject.next(fileData);
                retSubject.complete();
            },
            error: (err) => {
                retSubject.error(err);
                retSubject.complete();
            }
        });

        return retSubject.asObservable();
    }

    /**
     * retrieves attachment from the backend for a file on a bean
     * @param attachmentId
     */
    public getAttachmentDataByField(fieldname): Observable<any> {
        let retSubject = new Subject();

        this.backend.getRequest(`common/spiceattachments/module/${this.module}/${this.id}/byfield/${fieldname}`).subscribe({
            next: (fileData) => {
                retSubject.next(fileData);
                retSubject.complete();
            },
            error: (err) => {
                retSubject.error(err);
                retSubject.complete();
            }
        });

        return retSubject.asObservable();
    }

    public ngOnDestroy() {
        this.backend.cancelPendingRequests([this.httpRequestsRefID]);
        this.subscriptions.unsubscribe();
    }

    /**
     * handle broadcast message data, attachments.added ({module, id}) makes every loaded list of that record reload
     * @param message
     */
    public handleMessage(message) {
        // reload file list
        switch (message.messagetype) {
            case 'attachments.added':
                if (this.loaded && message.messagedata.module == this.module && message.messagedata.id == this.id) {
                    this.getAttachments().subscribe();
                }
                break;
            case 'attachments.uploaded':
                if (message.messagedata.reload && message.messagedata.module == this.module && message.messagedata.id == this.id) {
                    this._files = message.messagedata.uploadedFiles;
                    this.calculateTotalFileSize();
                }
                break;
        }
    }

    /**
     * calculates the folder size
     * @param fileId
     */
    public calcFolderSize(fileId: string): number {
        let folderFiles = this._files.filter(f => f.folder_id === fileId);
        let sum = 0;

        const calcNestedFolderSize = (nestedFileId: string): void => {
            let folderFiles = this._files.filter(f => f.folder_id === nestedFileId);
            folderFiles.forEach(f => {
                if (f.file_mime_type === 'folder') {
                    calcNestedFolderSize(f.id);
                } else {
                    sum += parseInt(f.filesize) || 0;
                }
            });
        };

        folderFiles.forEach(f => {
            if (f.file_mime_type === 'folder') {
                calcNestedFolderSize(f.id);
            } else {
                sum += parseInt(f.filesize) || 0;
            }
        });

        return sum;
    }
}
