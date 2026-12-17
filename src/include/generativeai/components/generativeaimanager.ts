import {ChangeDetectionStrategy, Component, OnInit, signal} from '@angular/core';
import {GenerativeAIService} from "../services/generativeai.service";
import {ChangeTrackerService} from "../../../workbench/services/changetracker.service";

@Component({
    selector: 'generative-ai-manager',
    templateUrl: '../templates/generativeaimanager.html',
    standalone: false,
    changeDetection: ChangeDetectionStrategy.OnPush,
    providers: [GenerativeAIService, ChangeTrackerService]
})
export class GenerativeAIManager implements OnInit {

    constructor(public aIService: GenerativeAIService) {}

    public isSaving = signal(false);

    public ngOnInit(): void {
        this.aIService.loadAll();
    }

    public save(): void {
        if (this.isSaving()) return;
        this.isSaving.set(true);
        this.aIService.save().finally(() => this.isSaving.set(false));
    }
}