/**
 * @module ModuleOrgunits
 */
import {Component, computed, effect, inject, input, Signal} from '@angular/core';
import {model} from '../../../services/model.service';
import {view} from '../../../services/view.service';
import {metadata} from '../../../services/metadata.service';
import {OrgUnitHeadRecordI} from '../interfaces/orgunits.interfaces';

/**
 * renders one head of an org unit on its node with the configured Employees fieldset and the employee popover
 */
@Component({
    selector: 'orgunits-chart-view-head',
    templateUrl: '../templates/orgunitschartviewhead.html',
    providers: [model, view],
    standalone: false
})
export class OrgunitsChartViewHead {

    /**
     * the employee heading the unit
     */
    public employee = input.required<OrgUnitHeadRecordI>();

    /**
     * the model of the employee
     */
    private model: model = inject(model, {self: true});

    /**
     * the view of the head, always read only
     */
    private view: view = inject(view, {self: true});

    /**
     * the metadata, holds the fieldset configured for the heads
     */
    private metadata: metadata = inject(metadata);

    /**
     * the id of the Employees fieldset the head is rendered with, the plain name when none is configured
     */
    public fieldset: Signal<string> = computed(() => this.metadata.getComponentConfig('OrgunitsChartViewBox', 'OrgUnits')?.headfieldset ?? '');

    constructor() {
        this.view.isEditable = false;
        effect(() => {
            const employee = this.employee();
            this.model.module = 'Employees';
            this.model.id = employee.id;
            this.model.setData({...employee});
        });
    }
}
