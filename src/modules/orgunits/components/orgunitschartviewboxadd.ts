/**
 * @module ModuleOrgunits
 */
import {AfterViewInit, Component, ElementRef, Input, OnInit, SkipSelf, ViewChild, ChangeDetectionStrategy} from '@angular/core';
import {orgunitsViewService} from "../services/orgunitsview.service";
import {model} from "../../../services/model.service";
import {modal} from "../../../services/modal.service";
import {backend} from "../../../services/backend.service";
import {Observable} from "rxjs";
import {filter, switchMap, take} from "rxjs/operators";


/**
 * renders a view with an org chart based on the org units
 */
@Component({
    selector: 'orgunits-chart-view-box-add',
    templateUrl: '../templates/orgunitschartviewboxadd.html',
    providers: [model],
    changeDetection: ChangeDetectionStrategy.Eager,
    standalone: false
})
export class OrgunitsChartViewBoxAdd {

    /**
     * enables inheritance of custom color styles
     */
    @Input() customStyles: any = {};

    constructor(
        public oview: orgunitsViewService,
        public backend: backend,
        public modal: modal,
        public model: model, @SkipSelf() public parent: model
    ) {
    }

    public add(){
        this.modal.openModal('OrgunitsChartViewBoxAddOptions').subscribe(
            modalref => {
                modalref.instance.selection.subscribe({
                    next: (selection) => {
                        switch(selection){
                            case 'addorgunit':
                            case 'addstaffunit':
                                this.model.module = 'OrgUnits';
                                this.model.initialize();
                                this.model.addModel(null, this.parent, {
                                    parent_id: this.parent.id,
                                    parent_name: this.parent.getField('name'),
                                    orgchart_id: this.oview.orgChart.id,
                                    orgchart_name: this.oview.orgChart.getField('name'),
                                    is_staff_unit: selection == 'addstaffunit'
                                }).subscribe({
                                    next: (data) => {
                                        this.oview.orgunits.push(data);
                                    }
                                });
                                break;
                            case 'addorgchart':
                                this.model.module = 'OrgCharts';
                                this.model.initialize();
                                this.model.addModel(null, this.parent, {
                                    parent_id: this.oview.orgChart.getField('parent_id'),
                                    parent_type: this.oview.orgChart.getField('parent_type'),
                                    parent_name: this.oview.orgChart.getField('parent_name'),
                                    orgchart_id: this.oview.orgChart.id,
                                    orgchart_name: this.oview.orgChart.getField('name'),
                                    orgunit_id: this.parent.id,
                                    orgunit_name: this.parent.getField('name')
                                }).subscribe({
                                    next: (data) => {
                                        this.oview.addLinkedChart(data);
                                    }
                                });
                                break;
                            case 'selectorgunit':
                                this.modal.prompt('confirm', 'MSG_CONFIG_SELECT_ORGUNIT', 'MSG_CONFIG_SELECT_ORGUNIT').subscribe({
                                    next: (res) => {
                                        if(res) {
                                            this.modal.openModal('ObjectModalModuleLookup').subscribe(selectModal => {
                                                selectModal.instance.module = 'OrgUnits';
                                                selectModal.instance.multiselect = false;

                                                selectModal.instance.selectedItems.subscribe(items => {
                                                    let awaitModal = this.modal.await('LBL_LOADING');
                                                    this.backend.putRequest(`module/OrgCharts/${this.oview.orgChart.id}/orgunit/${this.parent.id}/${items[0].id}`).subscribe({
                                                        next: (res) => {
                                                            this.oview.loadOrgUnits().subscribe({
                                                                next: (loaded) => {
                                                                    awaitModal.emit(true);
                                                                },
                                                                error: () => {
                                                                    awaitModal.emit(true);
                                                                }
                                                            });
                                                        },
                                                        error: () => {
                                                            awaitModal.emit(true);
                                                        }
                                                    })
                                                });
                                            });
                                        }
                                    }
                                })
                                break;
                            case 'selectorgchart':
                                this.selectOrgChart();
                                break;
                        }
                    }
                })
            }
        )
    }

    /**
     * lets the user pick an existing org chart and hangs it below the unit
     */
    private selectOrgChart(): void {
        this.modal.openModal('ObjectModalModuleLookup').pipe(
            switchMap(selectModal => {
                selectModal.instance.module = 'OrgCharts';
                selectModal.instance.multiselect = false;
                return selectModal.instance.selectedItems as Observable<{ id: string }[]>;
            }),
            take(1),
            filter(items => items?.length > 0),
            switchMap(items => this.oview.linkOrgChart(items[0].id, this.parent.id))
        ).subscribe();
    }
}
