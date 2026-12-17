/**
 * @module ObjectFields
 */
import {ChangeDetectorRef, Component, DestroyRef, inject, OnInit, signal, WritableSignal} from '@angular/core';
import {takeUntilDestroyed} from '@angular/core/rxjs-interop';
import {Router} from '@angular/router';
import {fieldGeneric} from './fieldgeneric';
import {backend} from '../../services/backend.service';
import {language} from '../../services/language.service';
import {metadata} from '../../services/metadata.service';
import {model} from '../../services/model.service';
import {view} from '../../services/view.service';
import {AIAgentOptionI} from '../interfaces/objectfields.interfaces';

/**
 * field of the domain aiagent_id that holds the id of an AI entry agent: shows the translated name of the agent and offers the entry agents to select from
 */
@Component({
    selector: 'field-ai-agent',
    templateUrl: '../templates/fieldaiagent.html',
    standalone: false
})
export class fieldAIAgent extends fieldGeneric implements OnInit {

    /**
     * the entry agents to select from
     */
    public agents: WritableSignal<AIAgentOptionI[]> = signal<AIAgentOptionI[]>([]);

    /**
     * the translated name of the selected agent, its id when the agent is not known
     */
    public agentLabel: WritableSignal<string> = signal<string>('');

    /**
     * loads the agents
     */
    private backend = inject(backend);

    /**
     * marks the field for check when the record or the view mode changes
     */
    private cdRef = inject(ChangeDetectorRef);

    /**
     * ends the subscriptions with the field
     */
    private destroyRef = inject(DestroyRef);

    /**
     * hands the services the generic field is built with to it
     */
    constructor() {
        super(inject(model), inject(view), inject(language), inject(metadata), inject(Router));
    }

    /**
     * loads the agents and follows the record and the view mode
     */
    public ngOnInit(): void {
        super.ngOnInit();

        this.view.mode$.pipe(takeUntilDestroyed(this.destroyRef)).subscribe(() => this.cdRef.markForCheck());
        this.model.data$.pipe(takeUntilDestroyed(this.destroyRef)).subscribe(() => {
            this.setAgentLabel();
            this.cdRef.markForCheck();
        });

        this.backend.getRequest('common/ai/agents').subscribe({
            next: (agents: AIAgentOptionI[]) => {
                this.agents.set(agents ?? []);
                this.setAgentLabel();
                this.cdRef.markForCheck();
            }
        });
    }

    /**
     * sets the selected agent
     * @param id the prompt id of the agent, empty for none
     */
    public selectAgent(id: string): void {
        this.value = id;
        this.setAgentLabel();
    }

    /**
     * takes the translated name of the selected agent
     */
    private setAgentLabel(): void {
        const id: string = this.value ?? '';
        this.agentLabel.set(this.agents().find(agent => agent.id == id)?.label ?? id);
    }
}
