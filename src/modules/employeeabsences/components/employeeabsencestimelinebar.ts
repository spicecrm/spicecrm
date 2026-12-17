/**
 * @module ModuleEmployeeAbsences
 */
import {ChangeDetectionStrategy, Component, effect, inject, input} from '@angular/core';
import {model} from '../../../services/model.service';
import {EmployeeAbsenceBarI} from '../interfaces/employeeabsences.interfaces';
import {ABSENCES_MODULE, BAR_HEIGHT} from './employeeabsencestimelinedashlet';

/**
 * one absence as a bar on the timeline, carrying its own model so hovering it opens the popover of the record
 */
@Component({
    selector: 'employee-absences-timeline-bar',
    templateUrl: '../templates/employeeabsencestimelinebar.html',
    providers: [model],
    changeDetection: ChangeDetectionStrategy.OnPush,
    standalone: false
})
export class EmployeeAbsencesTimelineBar {

    /**
     * the absence the bar stands for and where and how it is drawn
     */
    public bar = input.required<EmployeeAbsenceBarI>();

    /**
     * the module of the record, what the popover and the link on the bar are opened for
     */
    public module: string = ABSENCES_MODULE;

    /**
     * how tall the bar is, in rem
     */
    public barHeight: number = BAR_HEIGHT;

    /**
     * the model of the absence, what the popover on the bar reads
     */
    public model = inject(model);

    /**
     * keeps the own model on the record of the bar, so a reloaded absence reaches the popover as well
     */
    private recordSync = effect(() => this.applyRecord());

    /**
     * hands a copy of the record of the absence to the own model of the bar
     */
    private applyRecord(): void {
        const record = this.bar().record;

        this.model.module = this.module;
        this.model.id = record.id;
        this.model.initialize();
        // the model transforms the record it is handed in place, so it gets a copy of the one the timeline holds
        this.model.setData({...record});
    }
}
