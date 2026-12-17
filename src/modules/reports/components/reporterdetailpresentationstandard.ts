/**
 * @module ModuleReports
 */
import {
    AfterViewInit,
    ChangeDetectionStrategy,
    ChangeDetectorRef,
    Component,
    Injector,
    OnDestroy,
    OnInit,
    QueryList,
    ViewChildren
} from '@angular/core';
import {language} from '../../../services/language.service';
import {model} from '../../../services/model.service';
import {modal} from '../../../services/modal.service';
import {toast} from '../../../services/toast.service';
import {backend} from '../../../services/backend.service';
import {reporterconfig} from '../services/reporterconfig';
import {SystemResizeDirective} from "../../../directives/directives/systemresize";
import {ReporterListFieldI} from "../interfaces/reports.interfaces";
import {Subscription} from "rxjs";

/**
 * renders the standard view for a report which is a simple column based view
 */
@Component({
    selector: 'reporter-detail-presentation-standard',
    templateUrl: '../templates/reporterdetailpresentationstandard.html',
    changeDetection: ChangeDetectionStrategy.OnPush,
    standalone: false
})
export class ReporterDetailPresentationStandard implements AfterViewInit, OnInit, OnDestroy {
    /**
     * reference id will be sent with each backend request to enable canceling the pending requests
     */
    public httpRequestsRefID: string = window._.uniqueId('reporter_presentation_http_ref_');

    /**
     * holds the presentation params decoded as set in the report
     */
    public presParams: any = {};
    /**
     * holds the presentation Data as returned form the backend
     */
    public presData: any = {};
    /**
     * save the report fields data
     */
    public fieldsData: any = {};
    /**
     * check for changes in the override alignment
     */
    public overrideAlignChanged: boolean = false;
    /**
     * save the report fields data
     */
    public fieldsDisplayClasses: any = {};
    /**
     * save total with of the reports fields
     */
    public totalWidth: number = 0;
    /**
     * save show/hide footer boolean
     */
    public showFooter: boolean = true;
    /**
     * indicates that the view is loading
     */
    public isLoading: boolean = true;
    /**
     * hold the current set sort data with the field and the sort direction
     */
    public sortData: any = {
        sortField: '',
        sortDirection: ''
    };
    /**
     * save the display fields for template
     */
    public displayFields: any[] = [];

    /**
     * the number of stencil rows rendered while records load and none are shown yet
     */
    public readonly STENCIL_ROWS: number = 10;

    /**
     * holds the resize directive elements - table header
     */
    @ViewChildren(SystemResizeDirective) public resizeElements: QueryList<SystemResizeDirective>;
    /**
     * save the current page number for pagination
     */
    public currentPage: number = 1;
    /**
     * holds any subscription
     */
    public subscriptions = new Subscription();

    constructor(public language: language,
                public model: model,
                public modal: modal,
                public injector: Injector,
                public backend: backend,
                public reporterconfig: reporterconfig,
                public cdRef: ChangeDetectorRef,
                public toast: toast) {
        this.subscriptions.add(
            this.reporterconfig.refresh$.subscribe({
                next: event => {
                    if (event) {
                        this.getPresentation();
                    } else {
                        this.handleCancel();
                    }
                }
            })
        );
    }

    /**
     * returns the set listentries from the pres params if set ... by default 25
     */
    get listEntries() {
        try {
            return this.presParams.pluginData.standardViewProperties.listEntries;
        } catch (e) {
            return 25;
        }
    }

    /**
     * returns a formatted string for the records from and to that are to be displayed
     */
    get displayRecords() {
        let startRecords = (this.currentPage - 1) * this.listEntries + 1;
        let endRecords = this.currentPage * this.listEntries;

        return startRecords + ' - ' + (endRecords > this.presData.count ? this.presData.count : endRecords);
    }

    /**
     * checks if the user has edit right on the report
     */
    get canSave() {
        return this.model.checkAccess('edit');
    }

    /**
     * check function if the previous button should be disabled
     */
    get prevDisabled() {
        return this.currentPage <= 1;
    }

    /**
     * check function if the next button should be disabled
     */
    get nextDisabled() {
        return this.currentPage * this.listEntries >= this.presData.count;
    }

    public ngOnInit() {
        this.presParams = this.model.getField('presentation_params');
    }

    public ngAfterViewInit() {
        this.getPresentation();
    }

    /**
     * unsubscribe from any subscriptions
     */
    public ngOnDestroy(): void {
        this.subscriptions.unsubscribe();
        this.backend.cancelPendingRequests([this.httpRequestsRefID]);
    }

    /**
     * fetches the presentation with the set dynamic filters
     */
    public getPresentation() {
        this.isLoading = true;
        this.reporterconfig.isLoading.presentation = true;
        this.setPlaceholderFields();
        this.cdRef.detectChanges();

        // build where conditions
        let whereConditions: any[] = [];
        for (let userFilter of this.reporterconfig.userFilters) {
            whereConditions.push({
                fieldid: userFilter.fieldid,
                operator: userFilter.operator,
                value: userFilter.value,
                valuekey: userFilter.valuekey,
                valueto: userFilter.valueto,
                valuetokey: userFilter.valuetokey
            });
        }

        let body = {
            start: (this.currentPage - 1) * this.listEntries,
            limit: this.listEntries,
            whereConditions: JSON.stringify(whereConditions),
            parentbeanId: (this.model as any).parentBeanId,
            parentbeanModule: (this.model as any).parentBeanModule,
            sort: undefined
        };

        if (this.sortData.sortField) {
            body.sort = JSON.stringify([{
                direction: this.sortData.sortDirection.toUpperCase(),
                property: this.sortData.sortField
            }]);
        }

        this.backend.cancelPendingRequests([this.httpRequestsRefID]);

        // checking if override alignement is changed
        this.backend.getRequest(`module/KReports/${this.model.id}`).subscribe({
            next: (res) => {
                if(res.reportoptions !== "") this.overrideAlignChanged = true;

                this.backend.postRequest(`module/KReports/${this.model.id}/presentation/dynamicoptions`, {}, body, this.httpRequestsRefID).subscribe({
                    next: (presData: any) => {

                        this.presData = [];
                        this.cdRef.detectChanges();

                        if (!presData) return;

                        // get field width if not previous set
                        if (this.totalWidth == 0) {
                            for (let field of presData.reportmetadata.fields) {
                                this.fieldsData[field.fieldid] = field;
                                this.fieldsDisplayClasses[field.fieldid] = this.generateFieldDisplayClass(field);
                                this.totalWidth += field.width;
                            }
                        }

                        if(this.overrideAlignChanged) {
                            for (let field of presData.metaData.gridColumns) {
                                this.fieldsDisplayClasses[field.dataIndex] = this.generateFieldDisplayClass(field);
                            }
                        }

                        this.presData = presData;

                        this.setDisplayFields();
                        this.processPresData();

                        this.isLoading = false;
                        this.reporterconfig.isLoading.presentation = false;
                        this.cdRef.detectChanges();
                    },
                    error: () => {
                        this.toast.sendToast('ERR_LOADING_RECORD', 'error');
                        this.isLoading = false;
                        this.reporterconfig.isLoading.presentation = false;
                        this.cdRef.detectChanges();
                    }
                });
            }
        });
    }

    /**groupByValue
     * public method that can be overwritten
     */
    public processPresData() {
        return;
    }

    /*
    * A function that defines how to track changes for items in the iterable (ngForOf).
    * https://angular.io/api/common/NgForOf#properties
    * @param index
    * @param item
    * @return index
    */
    public trackByFn(index, item) {
        return item.id;
    }

    /**
     * true while records load, the table renders stencil rows below its headers meanwhile
     */
    get isShowingStencils(): boolean {
        return this.isLoading;
    }

    /**
     * the number of stencil rows rendered while records load: as many as are shown, so the table keeps its height, otherwise a default number
     */
    get stencilRowCount(): number {
        return this.presData?.records?.length || this.STENCIL_ROWS;
    }

    /**
     * the list fields of the report in the order of their sequence, as the report record holds them before its data is loaded
     */
    protected getListFieldsInSequence(): ReporterListFieldI[] {
        const listFields: ReporterListFieldI[] = this.model.getField('listfields') ?? [];

        return [...listFields].sort((first, second) => Number(first.sequence) - Number(second.sequence));
    }

    /**
     * renders the headers from the list fields of the report until the data with the field metadata arrived, only before the first load
     */
    public setPlaceholderFields(): void {
        if (this.displayFields.length > 0) return;

        this.displayFields = this.getListFieldsInSequence().filter(field => field.display == 'yes');
        for (let field of this.displayFields) {
            this.fieldsData[field.fieldid] = field;
            this.fieldsDisplayClasses[field.fieldid] = this.generateFieldDisplayClass(field);
        }
    }

    /**
     * set presentation fields from report metadata
     */
    public setDisplayFields() {

        this.displayFields = [];
        this.cdRef.detectChanges();

        if (!this.presData.reportmetadata || !this.presData.reportmetadata.fields) return;

        this.displayFields = this.presData.reportmetadata.fields
            .filter(field => field.display == 'yes')
            .sort((a, b) => !!a.sequence && !!b.sequence ? parseInt(a.sequence, 10) > parseInt(b.sequence, 10) ? 1 : -1 : 0);

        this.cdRef.detectChanges();

    }

    /**
     * generate additional display classes for the header field
     * @param field
     */
    public generateFieldDisplayClass(field) {
        let classes = [];

        if (!!field.sort && field.sort != '-') {
            classes.push('slds-is-sortable');
            if (field.fieldid == this.sortData.sortField) {
                classes.push('slds-is-sorted');
                if (this.sortData.sortDirection == 'asc') {
                    classes.push('slds-is-sorted_asc');
                }
            }
        }

        if(!this.overrideAlignChanged || !field.align) {
            switch (field.type) {
                case 'currency':
                case 'currencyint':
                    classes.push('slds-grid_align-end');
                    break;
                case 'enum':
                case 'multienum':
                case 'radioenum':
                    classes.push('slds-grid_align-center');
                    break;
            }
        } else {
            switch (field.align) {
                case 'right':
                    classes.push('slds-grid_align-end');
                    break;
                case 'center':
                    classes.push('slds-grid_align-center');
                    break;
                case 'left':
                    // left is the grid default - no alignment class needed
                    break;
            }
        }

        return classes.join(' ');
    }

    /**
     * toggles the sort field
     *
     * @param field
     */
    public toggleSort(field) {
        if (field.sort == 'sortable') {
            if (this.sortData.sortField == field.fieldid) {
                if (this.sortData.sortDirection == 'asc') {
                    this.sortData.sortDirection = 'desc';
                } else {
                    this.sortData.sortField = '';
                    this.sortData.sortDirection = '';
                }
                this.getPresentation();
            } else {
                this.sortData.sortField = field.fieldid;
                this.sortData.sortDirection = 'asc';
                this.getPresentation();
            }
        }
    }

    /**
     * handles the resize event and recalculates the width of the various columns
     */
    public onresize() {
        let elementWidths = {};
        let totalwidth = 0;

        this.resizeElements.forEach(element => {
            let elementWidth = element.getElementWidth();
            totalwidth += elementWidth;
            elementWidths[element.resizeid] = element.getElementWidth();
        });

        for (let fieldid in this.fieldsData) {
            if (!this.fieldsData.hasOwnProperty(fieldid)) continue;
            this.fieldsData[fieldid].width = Math.round((elementWidths[fieldid] / totalwidth) * 100);
        }

        this.totalWidth = 100;
    }

    /**
     * saves the current layout
     */
    public saveLayout() {
        if (this.model.checkAccess('edit')) {
            let layoutdata = [];
            for (let field of this.model.getField('listfields').filter(field => field.display != 'hidden')) {
                layoutdata.push({
                    dataIndex: field.fieldid,
                    width: this.fieldsData[field.fieldid].width,
                    sequence: parseInt(this.fieldsData[field.fieldid].sequence, 10),
                    isHidden: this.fieldsData[field.fieldid].display != 'yes'
                });
            }
            this.backend.postRequest('module/KReports/' + this.model.id + '/layout', {}, {layout: layoutdata}).subscribe(result => {
                if (result.success) {
                    this.toast.sendToast('Layout saved');
                }
            });
        }
    }

    /**
     * navigate tot he first page
     */
    public firstPage() {
        this.currentPage = 1;
        this.getPresentation();
    }

    /**
     * navigate to the previous page
     */
    public prevPage() {
        this.currentPage--;
        this.getPresentation();
    }

    /**
     * navigate to the next page
     */
    public nextPage() {
        this.currentPage++;
        this.getPresentation();
    }

    /**
     * navigate to the last page
     */
    public lastPage() {
        this.currentPage = Math.ceil(this.presData.count / this.listEntries);
        this.getPresentation();
    }

    /**
     * opens the select fields modal
     */
    public selectFields() {
        this.modal.openModal('ReporterDetailSelectFieldsModal', true, this.injector).subscribe(modalref => {
            modalref.instance.presentationFields = this.presData.reportmetadata.fields;
            modalref.instance.dataChanged$.subscribe(res => {
                if (res) {
                    this.setDisplayFields();
                }
            });
        });
    }

    /**
     * handle canceling the get request
     */
    public handleCancel() {
        this.isLoading = false;
        this.reporterconfig.isLoading.presentation = false;
        this.backend.cancelPendingRequests([this.httpRequestsRefID]);
        this.cdRef.detectChanges();
    }
}
