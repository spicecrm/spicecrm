/**
 * @module services
 */

import {Injectable, OnDestroy} from "@angular/core";
import {broadcast} from "./broadcast.service";
import {backend} from "./backend.service";
import {metadata} from "./metadata.service";
import type {model} from "./model.service";
import {modelutilities} from "./modelutilities.service";
import {forkJoin, Observable, of, Subject} from "rxjs";
import {toast} from "./toast.service";
import {language} from './language.service';

declare var _;

/**
 * @ignore
 */
declare var moment: any;

/**
 * handles related models for subpanels etc.
 */
@Injectable()
export class relatedmodels implements OnDestroy {
    /**
     * the parent module
     */
    public module = '';

    /**
     * the id of the parent records
     */
    public id = '';
    /**
     * reference id will be sent with each backend request to enable canceling the pending requests
     */
    public httpRequestsRefID: string = _.uniqueId('related_models_http_ref_');

    /**
     * the related Model
     */
    public model: any;

    /**
     * the related module
     */
    public relatedModule = '';

    /**
     * the link in the parents vardefs. If none is set it is assmed that the name of the link is the same as the name of the module but in lowercase
     */
    public linkName = '';

    /**
     * the id of the componentset item the panel showing the related models is rendered from, the view all route opens with it
     */
    public componentsetitemid: string;
    /**
     * the search term
     */
    public searchTerm: string = '';

    /**
     * counts the full loads, a next page requested before the latest full load is dropped when it arrives
     */
    private loadGeneration: number = 0;

    /**
     * alternative to the link a specific endoint can be specified that is called instead of the relationship
     * instead of the regular endpoint the endppint is then composed out of module/${this.module}/${this.id}/ + the endpoint defined here
     * the endpoint needs to be defined as extension on the module and needs to be implemented as GET request
     */
    public linkEndPoint: string;

    /**
     * further links of the parent read together with the link, each related record then appears once with relatedlinks
     */
    public additionalLinks: string[] = [];

    /**
     * an optional filterid to be applied to the selection of the related models
     */
    public modulefilter = '';

    /**
     * add filters by fieldname and fieldvalue
     */
    public fieldfilters: any = {};

    /**
     * an array with the related records
     */
    public items: any[] = [];

    /**
     * the offset to load from
     */
    public offset: number = 0;

    /**
     * the total count o related records
     */
    public count = 0;

    /**
     * default value for number of items loaded with a backend request
     */
    public loaditems = 5;

    /**
     * inidcates if the servic eis currently retrieving data from teh backend
     */
    public isloading: boolean = false;

    /**
     * inidcates if the servic eis currently retrieving data from teh backend
     */
    public isonlyfiltered = false;

    /**
     * prevent saving the relationship entry to the backend, instead save the data in the model link object
     */
    public saveToLinkOnly = false;

    /**
     * an edit componentset that can  be set by the related püanel and is then used for the edit modal
     */
    public editcomponentset: string;

    /**
     * sort parameters
     */
    public sort: any = {
        sortfield: '',
        sortdirection: 'ASC'
    };
    /**
     * passed to the get request to force resolving link fields for related items
     */
    public forceResolveLinks: boolean = false;

    /**
     *  a moment object for the indication when the data was last loaded
     *
     *  currently only used for display purposes
     */
    public lastLoad: any = new moment();

    /**
     * an optional sequence field. if a value is set the table can be sequenced by drag and drop
     */
    public sequencefield: string = null;

    /**
     * a handler to the broadcast subscrition. Making sure the susbcription is cancelled whent he component is destroyed
     */
    public serviceSubscriptions: any[] = [];

    /**
     * filter based on assigned user id
     */
    public filterown: boolean = false;

    constructor(
        public metadata: metadata,
        public backend: backend,
        public broadcast: broadcast,
        public modelutilities: modelutilities,
        public toast: toast,
        public language: language
    ) {
        // subscribe to the broadcast service
        this.serviceSubscriptions.push(
            this.broadcast.message$.subscribe(message => {
                this.handleMessage(message);
            })
        );
    }

    /**
     * @ignore
     *
     * cancel the subscription
     */
    public ngOnDestroy(): void {
        this.stopSubscriptions();
    }

    /**
     * to be called when the component for this servuice is destroyed
     */
    public stopSubscriptions() {
        for (let subscription of this.serviceSubscriptions) {
            subscription.unsubscribe();
        }
        this.serviceSubscriptions = [];
        this.backend.cancelPendingRequests([this.httpRequestsRefID]);
    }

    /**
     * a getter for the sortfield currently set
     */
    get sortfield() {
        return this.sort.sortfield;
    }

    /**
     * set the sortfield and sort the results
     *
     * @param field the fieldname
     */
    set sortfield(field) {
        if (this.sort.sortfield == field) {
            this.sort.sortdirection = this.sort.sortdirection == "ASC" ? "DESC" : "ASC";
        } else {
            this.sort.sortfield = field;
            this.sort.sortdirection = "ASC";
        }

        this.getData();
    }

    /**
     * simple getter for the linkname
     *
     * @private
     */
    get _linkName() {
        return this.linkName != "" ? this.linkName : this.relatedModule.toLowerCase();
    }

    /**
     * getter for the sequencefield
     */
    get sortBySequencefield() {
        return (this.sequencefield && !this.modulefilter && !this.sort.sortfield);
    }

    /**
     * handler for teh broadcast messeg
     *
     * this handles delete and save actions and updates the related list items when in opther areas of the application a model is changed
     *
     * @param message
     */
    public handleMessage(message: any) {
        // only handle if the module is the list module
        if (message.messagetype.indexOf("model") === -1 || message.messagedata.module !== this.relatedModule) {
            return;
        }

        switch (message.messagetype) {
            case "model.delete":
                this.items.some((item, i) => {
                    if (item.id === message.messagedata.id) {
                        this.items.splice(i, 1);
                        this.count--;
                        // emit that a change has happened
                        // this.items$.emit(this.items);
                        return true;
                    }
                });
                break;
            case "model.save":
                let eventHandled = false;
                for (let item of this.items) {
                    if (item.id === message.messagedata.id) {
                        for (let key in item) {
                            if (item.hasOwnProperty(key) && message.messagedata.data.hasOwnProperty(key)) {
                                item[key] = message.messagedata.data[key];
                            }
                        }
                        eventHandled = true;
                    }
                }

                if (!eventHandled || this.modulefilter) {
                    this.getData(true);
                }

                break;
            case "relatedmodels.reload":
                this.getData(true);
                break;
        }
    }

    /**
     * true if the current user may relate records to the parent record: edit or editrelated on it, true while no parent record is known
     */
    public canAddRelations(): boolean {
        if (!this.model?.checkAccess) return true;

        return !!(this.model.checkAccess('edit') || this.model.checkAccess('editrelated'));
    }

    /**
     * names of the related record's fields that hold the values of the link, read from the rel_fields of the link
     */
    public getRelationFieldNames(): string[] {
        const relFields: Record<string, {map: string}> = this.metadata.getFieldDefs(this.module, this._linkName)?.rel_fields ?? {};

        return Object.values(relFields).map(relField => relField.map);
    }

    /**
     * true if the field of a related record holds a value of the link and both the parent record and the related record allow edit or editrelated, which makes it editable without edit on the related record
     * @param field
     * @param relatedModel the related record the field belongs to
     */
    public canEditRelationshipMappedField(field: string, relatedModel: model): boolean {
        const relatedAllowsLinkEdit = !!(relatedModel.checkAccess('edit') || relatedModel.checkAccess('editrelated'));
        return relatedAllowsLinkEdit && this.canAddRelations() && this.getRelationFieldNames().includes(field);
    }

    /**
     * true if the given related record may be removed from the parent record: edit or deleterelated on both the parent record and the related record
     * @param relatedModel the related record to be removed
     */
    public canRemoveRelation(relatedModel: model): boolean {
        return this.canRemoveRelations() && !!(relatedModel.checkAccess('edit') || relatedModel.checkAccess('deleterelated'));
    }

    /**
     * true if the current user may remove related records from the parent record: edit or deleterelated on it, true while no parent record is known
     */
    public canRemoveRelations(): boolean {
        if (!this.model?.checkAccess) return true;

        return !!(this.model.checkAccess('edit') || this.model.checkAccess('deleterelated'));
    }

    /**
     * returns the last load time
     *
     * ToDo: change to user preferences so it is properly displayed in the users time settings
     */
    public getLastLoadTime(): string {
        return this.lastLoad.format("HH:mm");
    }

    /**
     * get the data. Resets all currently loaded data and reloads from scratch
     *
     * @param silent if set to true all items will remain in the list and the user will not dierclty see that the related list is loading
     */
    public getData(silent: boolean = false): Observable<any> {
        let responseSubject = new Subject<any>();

        // check if we can list per acl
        if (this.metadata.checkModuleAcl(this.relatedModule, "list") === false && this.metadata.checkModuleAcl(this.relatedModule, "listrelated") === false) {
            return of(false);
        }

        this.loadGeneration++;

        // set that we are loading
        if (!silent) {
            this.resetData();
            this.isloading = true;
        }

        // build the params
        let params: any = {
            module: this.relatedModule,
            getcount: true,
            offset: this.offset,
            limit: this.loaditems,
            fieldfilters: this.fieldfilters,
            searchterm: this.searchTerm,
            filterown: this.filterown,
            forceResolveLinks: this.forceResolveLinks ? '1' : '0'
        };

        // check if we have a sortfield
        if (this.modulefilter) {
            params.modulefilter = this.modulefilter;
        }

        // check if we have a sortfield
        if (this.sort.sortfield) {
            params.sort = JSON.stringify(this.sort);
        }

        if (this.additionalLinks.length > 0) {
            params.additionallinks = this.additionalLinks;
        }

        // get the data
        let url = `module/${this.module}/${this.id}/` + (this.linkEndPoint ? this.linkEndPoint : `related/${this._linkName}`);

        this.backend.getRequest(url, params, this.httpRequestsRefID).subscribe({
            next: (response: any) => {

                    // get the count
                    this.count = parseInt(response.count, 10);

                    this.items = response.list.map(item => ({...this.modelutilities.backendModel2spice(this.relatedModule, item), relid: item.relid}));

                    // if we have a sequence field sort by that
                    if(this.sequencefield){
                        this.items.sort((a, b) => Number(a[this.sequencefield]) - Number(b[this.sequencefield]));
                    }

                    // set loaded
                    this.isloading = false;

                    // set the load time
                    this.lastLoad = new moment();

                    // complete the Observable
                    responseSubject.next(true);
                    responseSubject.complete();
                },
        error: (error) => {
            // set loaded
            this.isloading = false;

            // propagate the error so callers' own error handling (e.g. catchError) runs
            responseSubject.error(error);
        }
    });

        return responseSubject.asObservable();
    }

    /**
     * a short getter to indicate if more items can be loaded
     */
    get canloadmore() {
        return !this.isloading && this.count && this.count - this.items.length > 0;
    }

    /**
     * loads the next set of items
     *
     * @param loaditems the number of items to be laoded
     */
    public getMoreData(loaditems = 5): Observable<any> {

        // check if we can list per acl
        if (this.metadata.checkModuleAcl(this.relatedModule, "list") === false) {
            return of(true);
        }

        this.isloading = true;

        let params: any = {
            module: this.relatedModule,
            getcount: true,
            offset: this.items.length,
            limit: this.items.length + loaditems,
            // the next page has to be filtered like the first one
            fieldfilters: this.fieldfilters,
            searchterm: this.searchTerm,
            filterown: this.filterown
        };

        // check if we have a sortfield
        if (this.modulefilter) {
            params.modulefilter = this.modulefilter;
        }

        // check if we have a sortfield
        if (this.sort.sortfield) {
            params.sort = JSON.stringify(this.sort);
        }

        if (this.additionalLinks.length > 0) {
            params.additionallinks = this.additionalLinks;
        }

        let retSubject = new Subject<any>();
        const loadGeneration = this.loadGeneration;

        // compose a URL depending if wee have a specific endpoint defined
        let url = `module/${this.module}/${this.id}/` + (this.linkEndPoint ? this.linkEndPoint : `related/${this._linkName}`);

        // get the data
        this.backend.getRequest(url, params, this.httpRequestsRefID).subscribe(
            (response: any) => {

                // a full load started meanwhile, this page belongs to the list before it
                if (loadGeneration != this.loadGeneration) {
                    retSubject.complete();
                    return;
                }

                // get the count
                this.count = parseInt(response.count, 10);

                // count .. this is not an array but an object
                for (let key in response.list) {
                    if (response.list.hasOwnProperty(key)) {
                        response.list[key].relid = key;

                        response.list[key] = this.modelutilities.backendModel2spice(this.relatedModule, response.list[key]);

                        this.items.push(response.list[key]);
                    }
                }

                // if we have a sequence field sort by that
                if(this.sequencefield){
                    this.items.sort((a, b) => Number(a[this.sequencefield]) - Number(b[this.sequencefield]));
                }

                // set the load time
                this.lastLoad = new moment();

                // emit that a change has happened
                // this.items$.emit(this.items);

                this.isloading = false;

                retSubject.next(true);
                retSubject.complete();
            }
        );

        return retSubject.asObservable();
    }

    /**
     * helper method to reset the items
     */
    public resetData() {
        this.items = [];
    }

    /**
     * helper to add items when called from the handler
     *
     * @param items
     * @param addLinkName
     */
    public addItems(items, addLinkName?: string): Observable<any> {
        let retSubject = new Subject<any>();

        if (!addLinkName) addLinkName = this._linkName;

        if (this.saveToLinkOnly) {
            this.model.addRelatedRecords(addLinkName, items);
            this.items = this.items.concat(items);
            this.count = this.count + items.length;
            return of(false) ;
        }

        // only id and rel fields will be processed in the backend
        let body = {beansData: items.map(e => (this.modelutilities.spiceModel2backend(this.relatedModule, e)))};

        this.backend.postRequest("module/" + this.module + "/" + this.id + "/related/" + addLinkName, [], body, this.httpRequestsRefID).subscribe({
            next: () => {
                    for (let item of items) {
                        let itemfound = false;
                        this.items.some(curitem => {
                            if (curitem.id == item.id) {
                                itemfound = true;
                                return true;
                            }
                        });
                        if (!itemfound) {
                            this.items.push(item);
                            this.count++;
                        }
                    }
                    retSubject.next(true);
                    retSubject.complete();
                },
        error: () => {
            retSubject.error('error adding items');
        }

    });
        return retSubject.asObservable();
    }

    /**
     * set item data
     *
     * ToDo: check where this is called from
     *
     * @param item the item
     */
    public setItem(item): Observable<any> {
        if (!this.isonlyfiltered) {
            let retSubject = new Subject<any>();
            this.backend.putRequest("module/" + this.module + "/" + this.id + "/related/" + this._linkName, [], this.modelutilities.spiceModel2backend(this.relatedModule, item), this.httpRequestsRefID).subscribe({
                next: () => {
                    retSubject.next(true);
                    retSubject.complete();
                },
                error: error => {
                    retSubject.error(error);
                    retSubject.complete();
                }
            });
            return retSubject.asObservable();
        } else {
            this.toast.sendToast(this.language.getLabel('LBL_NOT_POSSIBLE_TO_SET'), 'error');
            return of(true);
        }
    }

    /**
     * update items data
     *
     * @param beans the item
     */
    public updateItems(beans: any[]): Observable<any> {

        if (!this.isonlyfiltered) {

            const retSubject = new Subject<any>();

            beans = beans.map(item => this.modelutilities.spiceModel2backend(this.relatedModule, item));

            this.backend.putRequest(`module/${this.module}/${this.id}/related/beans/${this._linkName}`, [], {beans}, this.httpRequestsRefID).subscribe({
                next: () => {
                    retSubject.next(true);
                    retSubject.complete();
                },
                error: error => {
                    retSubject.error(error);
                    retSubject.complete();
                }
            });
            return retSubject.asObservable();
        } else {

            this.toast.sendToast(this.language.getLabel('LBL_NOT_POSSIBLE_TO_SET'), 'error');
            return of(true);
        }
    }

    /**
     * removes the relationship for an item, through every link the item is related through when it carries relatedlinks
     * @param id the related id
     * @param relId
     */
    public deleteItem(id, relId?: string) {
        if (!this.isonlyfiltered) {
            const relatedids = [{beanId: id, relId}];
            const linkNames: string[] = this.items.find(item => item.id == id)?.relatedlinks ?? [this._linkName];

            forkJoin(linkNames.map(linkName => this.backend.deleteRequest("module/" + this.module + "/" + this.id + "/related/" + linkName, {relatedids}, this.httpRequestsRefID))).subscribe(() => {
                this.items.some((item, index) => {
                    if (item.id == id) {
                        this.items.splice(index, 1);
                        this.count--;
                        // emit that a change has happened
                        // this.items$.emit(this.items);
                        // return
                        return true;
                    }
                });
            });
        } else {
            this.toast.sendToast(this.language.getLabel('LBL_NOT_POSSIBLE_TO_SET'), 'error');
        }
    }
}

