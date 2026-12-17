/**
 * @module ModuleSpicePath
 */
import {ChangeDetectionStrategy, ChangeDetectorRef, Component, inject, OnInit} from '@angular/core';
import {Router} from "@angular/router";

import {fieldGeneric} from "../../../objectfields/components/fieldgeneric";
import {language} from "../../../services/language.service";
import {metadata} from "../../../services/metadata.service";
import {model} from "../../../services/model.service";
import {view} from "../../../services/view.service";
import {SpicePathStageTimerI} from "../interfaces/kanbanmanager.interfaces";
import {STAGE_ALERTS, STAGE_TIMER_NEUTRAL, StageTimerService} from "../services/stagetimer.service";

/**
 * renders the time the record spent in the stage of the default time tracked bean guide of its module
 */
@Component({
    selector: 'field-spice-bean-guide-stage-timer',
    templateUrl: '../templates/fieldspicebeanguidestagetimer.html',
    changeDetection: ChangeDetectionStrategy.OnPush,
    standalone: false
})
export class fieldSpiceBeanGuideStageTimer extends fieldGeneric implements OnInit {

    /**
     * the time spent in the stage in short form, empty while the record has no tracked stage
     */
    public duration: string = '';

    /**
     * the background of the pill the time is shown in
     */
    public pillBackground: string = '';

    /**
     * the text colour of the pill
     */
    public pillForeground: string = '';

    /**
     * the label the pill carries as its tooltip, naming the time that was passed
     */
    public pillTitle: string = '';

    /**
     * formats the tracked seconds
     */
    private stageTimer = inject(StageTimerService);

    /**
     * change detector rendering the field when the model data changes
     */
    private cdRef = inject(ChangeDetectorRef);

    constructor() {
        super(inject(model), inject(view), inject(language), inject(metadata), inject(Router));

        this.subscriptions.add(
            this.model.data$.subscribe(() => this.setTimer())
        );
    }

    /**
     * initializes the field and renders the timer the record was loaded with
     */
    public ngOnInit(): void {
        super.ngOnInit();
        this.setTimer();
    }

    /**
     * reads the timer the domain handler wrote to the field and resolves what the field displays
     */
    private setTimer(): void {

        const timer: SpicePathStageTimerI = this.stageTimer.parseTimer(this.value);

        const alert = timer?.level ? STAGE_ALERTS[timer.level] : undefined;

        this.duration = timer ? this.stageTimer.formatDuration(timer.duration) : '';
        this.pillBackground = (alert ?? STAGE_TIMER_NEUTRAL).background;
        this.pillForeground = (alert ?? STAGE_TIMER_NEUTRAL).foreground;
        this.pillTitle = alert ? alert.label : 'LBL_STAGE_TIMER';

        this.cdRef.markForCheck();
    }
}
