/**
 * @module ModuleLMS
 */
import {Component, computed, inject, Signal} from '@angular/core';
import {toObservable, toSignal} from '@angular/core/rxjs-interop';
import {Observable} from 'rxjs';
import {filter, map, switchMap, take} from 'rxjs/operators';
import {fieldGeneric} from '../../../objectfields/components/fieldgeneric';
import {backend} from '../../../services/backend.service';
import {LMSAssessmentAgentI, LMSRecordT} from '../interfaces/lms.interfaces';

/**
 * selects the AI agent that writes the questions of an AI assessment, from the prompts whose answer is a list of questions
 */
@Component({
    selector: 'field-lms-assessment-agent',
    templateUrl: '../templates/fieldlmsassessmentagent.html',
    standalone: false
})
export class fieldLMSAssessmentAgent extends fieldGeneric {

    /**
     * the backend service
     */
    private backend = inject(backend);

    /**
     * the data of the unit as a copy per change, so the field follows its changes although the model emits the same object
     */
    private unitData: Signal<LMSRecordT> = toSignal(this.model.data$.pipe(map(data => ({...data}))));

    /**
     * the mode of the view, so the field switches between display and edit
     */
    private viewMode: Signal<'view' | 'edit'> = toSignal(this.view.mode$);

    /**
     * true when the field is edited
     */
    public isEditing: Signal<boolean> = computed(() => this.viewMode() === 'edit' && !!this.unitData() && this.isEditable());

    /**
     * the agents to choose from, loaded the first time the field is edited
     */
    public agents: Signal<LMSAssessmentAgentI[]> = toSignal(toObservable(this.isEditing).pipe(
        filter(isEditing => isEditing),
        take(1),
        switchMap(() => this.backend.getRequest('module/LMSCourseUnits/assessment/agents') as Observable<LMSAssessmentAgentI[]>)
    ), {initialValue: []});

    /**
     * the name of the selected agent
     */
    public agentName: Signal<string> = computed(() => (this.unitData()?.assessmentagent as string) ?? '');

    /**
     * what the selected agent does
     */
    public agentDescription: Signal<string> = computed(() => this.agents().find(agent => agent.name === this.agentName())?.description ?? '');

    /**
     * sets the agent of the unit
     * @param name
     */
    public setAgent(name: string): void {
        this.value = name;
    }
}
