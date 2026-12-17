import {ChangeDetectorRef, Component, ElementRef, OnDestroy, OnInit, ViewChild, ViewContainerRef, ChangeDetectionStrategy} from "@angular/core";
import {modellist} from "../../../services/modellist.service";
import {metadata} from "../../../services/metadata.service";
import {model} from "../../../services/model.service";
import {modal} from "../../../services/modal.service";
import {navigation} from "../../../services/navigation.service";
import {broadcast} from "../../../services/broadcast.service";
import {configurationService} from "../../../services/configuration.service";
import {backend} from "../../../services/backend.service";
import {take} from "rxjs/operators";
import {toast} from "../../../services/toast.service";

declare var _: any;

@Component({
    selector: 'person-cards',
    templateUrl: '../templates/personcards.html',
    host: {
        '(window:resize)': 'handleResize()'
    },
    changeDetection: ChangeDetectionStrategy.Eager,
    standalone: false
})

export class PersonCards implements OnInit, OnDestroy{

    /**
     * The part of the html page which has to get exported.
     */
    @ViewChild('forExport', {read: ElementRef, static: false}) public htmlForExport: ElementRef;

    /**
     * Data for the export (base64 url).
     */
    public loadUrl: any = undefined;

    /**
     * File name for the export.
     */
    public downloadFilename: string = 'export.pdf';

    /**
     * the sort fields
     */
    public sortfields: any[] = [];

    public rowTiles: number = 1;

    constructor(
        public modellist: modellist,
        public metadata: metadata,
        public changeDetectorRef: ChangeDetectorRef,
        public model: model,
        public modal: modal,
        public navigation: navigation,
        public broadcast: broadcast,
        public config: configurationService,
        public backend: backend,
        public elementRef: ElementRef,
        public toast: toast
    ) {

    }

    /**
     * setthe loadlimit and the load images
     */
    public ngOnInit() {
        this.handleResize();
        // this.modellist.loadlimit = 50;
        this.modellist.loadimages = true;
        this.modellist.reLoadList();
        this.loadSortFields();
    }

    /**
     * add resize listener to rebuild the period duration
     */
    public handleResize(){
        const tileWidth = 400;
        let componentwidth = this.elementRef.nativeElement.getBoundingClientRect().width;
        if(componentwidth < tileWidth) return 1;

        let tiles = Math.floor(componentwidth / tileWidth);
        this.rowTiles = tiles;
    }

    /**
     * reset the loadimage attribute
     */
    public ngOnDestroy() {
        this.modellist.loadimages = false;
    }


    /**
     * geturns the width class
     */
    get tileWidthClass(){
        return 'slds-size_1-of-' + this.rowTiles;
    }

    /**
     * checks if there are more records to load
     */
    public loadmore() {
        this.modellist.loadMoreList();
    }

    /**
     * build a stencils array
     */
    get stencilsArray(){
        let rowRound = 0;
        if(this.modellist.listData.list.length > 0){
            rowRound = this.modellist.listData.list.length % this.rowTiles;
        }

        return Array.from({ length: this.rowTiles * 2 + rowRound}, (_, i) => ({
            id: i + 1,
            name: `Item ${i + 1}`
        }));
    }

    /**
     * loads the sortfields from the fts configuration
     * @private
     */
    public loadSortFields() {
        let moduleDefs = this.metadata.getModuleDefs(this.modellist.module);
        if(moduleDefs.ftssortable){
            this.sortfields = moduleDefs.ftssortable.map(field => field.field);
        }
    }

    /**
     * getter for the sortfield
     */
    get sortField() {
        return !_.isEmpty(this.modellist.sortArray) ? this.modellist.sortArray[0].sortfield : 'select';
    }

    /**
     * sets the sortfield and pushes it to the sortArray of the modellist
     * @param field
     */
    set sortField(field: string) {
        !_.isEmpty(this.modellist.sortArray) ? this.modellist.sortArray[0].sortfield = field :
            this.modellist.sortArray.push({
                sortfield: field,
                sortdirection: this.sortDirection
            });
    }

    /**
     * getter for disabling the sortdirection selection if the sortfield is an empty string
     */
    get isDisabled() {
        return this.sortField == 'select';
    }
    /**
     * getter for the sortfield
     */
    get sortDirection() {
        return !_.isEmpty(this.modellist.sortArray) ? this.modellist.sortArray[0].sortdirection : 'ASC';
    }

    set sortDirection(direction: string) {
        this.modellist.sortArray[0].sortdirection = direction;
    }

    get canExport(){
        return this.metadata.checkModuleAcl(this.modellist.module, 'export');
    }

    /**
     * Export evaluation by submitting the html code (of the ui-rendered evaluation) to the backend, which will return it as pdf file.
     */
    public export(): void {

        let html =  this.htmlForExport.nativeElement.innerHTML;

        let awaitModal = this.modal.await('LBL_GENERATING');
        this.backend.getDownloadPostRequestFile(`module/OutputTemplates/fromhtml/${this.modellist.module}`, null, {
            html: html.replace(/slds-size_1-of-\d+/g, "slds-size_1-of-1"),
        })
            .pipe(take(1))
            .subscribe({
                next: url => {
                    // handle the download
                    let a: any = document.createElement("a");
                    document.body.appendChild(a);

                    // append an <a> element and trigger the download
                    a.href = url;
                    a.download = 'export ' + this.modellist.module + '.pdf';
                    a.click();
                    a.remove();

                    // close the await modal
                    awaitModal.emit(true);
                },
                error: () => {
                    awaitModal.emit(true);
                    this.toast.sendToast('LBL_ERROR_GENERATING_PDF', "error");
                }
            });
    }
}
