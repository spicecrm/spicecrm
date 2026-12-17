/**
 * @module ModuleSpicePath
 */
import {
    Component,
    Input,
    AfterViewInit,
    OnInit,
    Output,
    EventEmitter,
    ChangeDetectionStrategy,
    ChangeDetectorRef,
    DestroyRef,
    inject,
    signal
} from "@angular/core";
import {takeUntilDestroyed} from "@angular/core/rxjs-interop";
import {interval} from "rxjs";
import {model} from "../../../services/model.service";
import {language} from "../../../services/language.service";
import {configurationService} from "../../../services/configuration.service";
import {broadcast} from "../../../services/broadcast.service";
import {metadata} from "../../../services/metadata.service";
import {backend} from "../../../services/backend.service";
import {
    SpiceBeanGuideConfigI,
    SpiceBeanGuidePathStageI,
    SpiceBeanGuideStageI,
    SpicePathStageColorsI,
    SpicePathStageLevelT,
    SpicePathStageMarkI
} from "../interfaces/kanbanmanager.interfaces";
import {STAGE_ALERTS, StageTimerService} from "../services/stagetimer.service";

declare var _: any;

/**
 * the seconds the displayed time of the stage the record sits on is counted up by while the path stays open
 */
const STAGE_TIME_TICK_SECONDS = 60;

/**
 * what a stage of a time tracked bean guide shows while the record never entered it
 */
const STAGE_NEVER_ENTERED = '-';

/**
 * renders a path in the context of a model
 *
 * the component embedding this component needs to provide a model
 */
@Component({
    selector: "spice-path-track",
    templateUrl: "../templates/spicepathtrack.html",
    changeDetection: ChangeDetectionStrategy.OnPush,
    standalone: false
})
export class SpicePathTrack implements OnInit{

    /**
     * holds the current active stage if the user clicks on another stage
     */
    public activeStage: string;

    public beanGuideStatus: 'open' | 'won' | 'lost' = 'open';

    public _stages: any[] = [];

    public _modelstage: string;

    @Input() public componentconfig: any = {};

    /**
     * if set to true the user cannot click ont eh stage and change
     */
    @Input() public locked: boolean = false;

    /**
     * emits the curetn stage
     */
    @Output() public activeStage$: EventEmitter<string> = new EventEmitter<string>();

    /**
     * the time the record spent in each stage in short form, keyed by the id of the stage
     */
    public stageTimes = signal<Record<string, string>>({});

    /**
     * the mark of every stage that ran past its alert or its escalation time, keyed by the id of the stage
     */
    public stageAlerts = signal<Record<string, SpicePathStageMarkI>>({});

    /**
     * the colours the stage the record sits on is painted in, keyed by the id of that stage
     */
    public stageColors = signal<Record<string, SpicePathStageColorsI>>({});

    /**
     * the id of the stage the pointer is over, a stage already passed reveals its mark only then
     */
    public hoveredStageId = signal<string>(undefined);

    /**
     * backend service to load the tracked stage times
     */
    private backend = inject(backend);

    /**
     * change detector to render the path when the model data changes
     */
    private cdRef = inject(ChangeDetectorRef);

    /**
     * destroy ref to end the running subscriptions
     */
    private destroyRef = inject(DestroyRef);

    /**
     * formats the tracked seconds and converts the times of a stage
     */
    private stageTimer = inject(StageTimerService);

    /**
     * the id of the record the tracked stage times were loaded for
     */
    private stageTimesLoadedFor: string;

    /**
     * the tracked seconds of every stage, keyed by the id of the stage
     */
    private stageSeconds: Record<string, number> = {};

    /**
     * true once the counter that keeps the open stage ticking was started
     */
    private stageTimeCounterStarted: boolean = false;

    /**
     * true while the bean guide the path is built from records the time spent in its stages
     */
    private timeTracked: boolean = false;

    constructor(public configuration: configurationService,
                public model: model,
                private metadata: metadata,
                public language: language) {

    }

    public ngOnInit(): void {
        this.model.data$.pipe(takeUntilDestroyed(this.destroyRef)).subscribe(data => {
            this.buildstages();

            if(this._modelstage != this.model.getField(this.statusfield)){
                this._modelstage = this.model.getField(this.statusfield);
                this.activeStage = this._modelstage;
                this.activeStage$.emit(this._modelstage);
            }

            this.cdRef.markForCheck();
        });
    }

    /**
     * builds the stages .. also grouped by the stage_bucket
     */
    public buildstages() {
        let retArray = [];

        const moduleKanbans = this.configuration.getData('spicebeanguides')[this.model.module];

        if (!Array.isArray(moduleKanbans) || moduleKanbans.length == 0) return;

        if (!this.componentconfig?.kanban) {
            const defaultConfig = this.metadata.getComponentConfig('SpicePathWithCoaching', this.model.module);
            this.componentconfig.kanban = defaultConfig.kanban;
        }

        if (!this.componentconfig?.kanban) {
            this.componentconfig.kanban = this.configuration.getData('spicebeanguides')[this.model.module]?.find(k => k.is_default == 1)?.id;
        }

        const kanban = moduleKanbans.find(k => k.id == this.componentconfig?.kanban);
        const stages = kanban?.stages ?? [];

        // get teh current stage
        let modelstage = this.model.getField(this.statusfield);

        // reset the current status
        this.beanGuideStatus = 'open';

        for (let stage of stages) {
            if (stage.stagedata.stage_bucket) {
                let bucketEntryIndex = retArray.findIndex(retItem => retItem.stagedata.stage_bucket == stage.stagedata.stage_bucket);
                if (bucketEntryIndex >= 0) {
                    if (stage.stage == modelstage) {
                        retArray[bucketEntryIndex] = {stage: stage.stage, stagedata: _.clone(stage.stagedata)};
                        if (stage.stagedata.spicebeanguide_status) this.beanGuideStatus = stage.stagedata.spicebeanguide_status;
                    }
                } else {
                    if (stage.stage == modelstage) {
                        retArray.push({stage: stage.stage, stagedata: _.clone(stage.stagedata)});
                        if (stage.stagedata.spicebeanguide_status) this.beanGuideStatus = stage.stagedata.spicebeanguide_status;
                    } else {
                        let tstage = {stage: stage.stage, stagedata: _.clone(stage.stagedata)};
                        tstage.stagedata.stage_label = stage.stagedata.stage_bucket;
                        retArray.push(tstage);
                    }
                }
            } else {
                retArray.push({stage: stage.stage, stagedata: _.clone(stage.stagedata)});
            }
        }

        this._stages = retArray;

        this.loadStageTimes(kanban);
    }

    /**
     * loads the time the record spent in the stages of the bean guide, once per record and only for a guide that is time tracked
     * @param kanban the bean guide the path is built from
     */
    private loadStageTimes(kanban: SpiceBeanGuideConfigI): void {

        this.timeTracked = kanban?.timetracked == 1;

        if (!this.timeTracked) {
            this.stageTimes.set({});
            this.stageAlerts.set({});
            this.stageColors.set({});
            return;
        }

        if (!this.model.id) return;

        // the stages are rebuilt on every model change, so the ones already loaded are rendered again onto them
        if (this.stageTimesLoadedFor == this.model.id) {
            this.renderStageTimes();
            return;
        }

        this.stageTimesLoadedFor = this.model.id;

        this.backend.getRequest(`common/spicebeanguide/${kanban.id}/${this.model.module}/${this.model.id}/timetracking`)
            .pipe(takeUntilDestroyed(this.destroyRef))
            .subscribe((times: Record<string, number>) => {
                this.stageSeconds = times;
                this.renderStageTimes();
                this.cdRef.markForCheck();

                this.startStageTimeCounter();
            });
    }

    /**
     * counts the stage the record sits on up by a minute every minute, so the displayed time keeps growing while the path stays open
     */
    private startStageTimeCounter(): void {

        if (this.stageTimeCounterStarted) return;

        this.stageTimeCounterStarted = true;

        interval(STAGE_TIME_TICK_SECONDS * 1000)
            .pipe(takeUntilDestroyed(this.destroyRef))
            .subscribe(() => this.countUpCurrentStage());
    }

    /**
     * adds one tick to the time the record spent in the stage it is on right now
     */
    private countUpCurrentStage(): void {

        const stageId = this.currentStageId;

        if (!stageId) return;

        this.stageSeconds[stageId] = (this.stageSeconds[stageId] ?? 0) + STAGE_TIME_TICK_SECONDS;

        this.renderStageTimes();
        this.cdRef.markForCheck();
    }

    /**
     * the stage of the path the record is on right now, undefined while the path holds none for it
     */
    private get currentStage(): SpiceBeanGuidePathStageI {
        return this._stages.find(stage => stage.stage == this.model.getField(this.statusfield));
    }

    /**
     * the id of the stage the record is on right now, undefined while the path holds no stage for it
     */
    private get currentStageId(): string {
        return this.currentStage?.stagedata.id;
    }

    /**
     * writes what every stage of the path displays, the tracked time in short form or a dash for a stage the record never entered, and nothing for a stage outside the kanban
     */
    private renderStageTimes(): void {

        const times: Record<string, string> = {};

        for (const stage of this._stages) {

            // the stages outside the kanban close it out, no time is recorded on them
            if (stage.stagedata.not_in_kanban == 1) continue;

            const seconds = this.stageSeconds[stage.stagedata.id];
            times[stage.stagedata.id] = seconds === undefined ? STAGE_NEVER_ENTERED : this.stageTimer.formatDuration(seconds);
        }

        this.stageTimes.set(times);
        this.renderStageAlerts();
    }

    /**
     * marks every stage that ran past its escalation or its alert time with an icon and paints the one the record sits on
     */
    private renderStageAlerts(): void {

        const currentStageId = this.currentStageId;
        const marks: Record<string, SpicePathStageMarkI> = {};
        const colors: Record<string, SpicePathStageColorsI> = {};

        for (const stage of this._stages) {

            if (stage.stagedata.not_in_kanban == 1) continue;

            const seconds = this.stageSeconds[stage.stagedata.id];

            if (seconds === undefined) continue;

            const state = this.exceededState(stage.stagedata, seconds);

            if (!state) continue;

            const alert = STAGE_ALERTS[state];
            const isCurrent = stage.stagedata.id == currentStageId;

            // a stage already left carries the icon in the colour the current one would be painted in
            marks[stage.stagedata.id] = {
                icon: alert.icon,
                label: alert.label,
                color: isCurrent ? alert.foreground : alert.background
            };

            if (isCurrent) colors[stage.stagedata.id] = {background: alert.background, foreground: alert.foreground};
        }

        this.stageAlerts.set(marks);
        this.stageColors.set(colors);
    }

    /**
     * whether the time spent in the stage ran past its escalation or its alert time, the escalation taking precedence
     * @param stagedata the stage holding the two times
     * @param seconds the seconds the record spent in the stage
     */
    private exceededState(stagedata: SpiceBeanGuideStageI, seconds: number): SpicePathStageLevelT {

        const escalation = this.stageTimer.thresholdSeconds(stagedata.time_to_escalate, stagedata.time_to_escalate_unit);
        const alert = this.stageTimer.thresholdSeconds(stagedata.time_to_alert, stagedata.time_to_alert_unit);

        if (escalation && seconds >= escalation) return 'escalation';
        if (alert && seconds >= alert) return 'alert';

        return undefined;
    }

    /**
     * returns the stages for the module from teh configuration service
     */
    get stages() {
        // return this.configuration.getData('spicebeanguides') ? this.configuration.getData('spicebeanguides')[this.model.module].stages : [];
        return this._stages;
    }

    /**
     * returns the field on the model that holds the status that is used for the path
     */
    get statusfield() {
            const guides = this.configuration.getData('spicebeanguides');
            const moduleKanbans = guides?.[this.model.module];

            if (!Array.isArray(moduleKanbans) || moduleKanbans.length === 0) return;

            // Try to get the default kanban first
            const defaultKanban = moduleKanbans.find(k => k.is_default == 1);
            if (!defaultKanban?.statusfield) {
                throw new Error('Status field not found in default kanban');
            }

            return defaultKanban.statusfield;
    }

    /**
     * used as part of ngClass in the template. This function determines the status of the stage
     *
     * @param currentstage the stage to be evaluated for which the class is queried.
     */
    public stageClass(currentstage) {
        let itemstati = [];
        let modelstatus = this.model.getField(this.statusfield);

        if (this.beanGuideStatus == 'won' && currentstage.stagedata.spicebeanguide_status == 'won') {
            itemstati.push('slds-is-won');
        } else if (this.beanGuideStatus == 'won') {
            itemstati.push('slds-is-complete');
        }

        if (this.beanGuideStatus == 'lost' && currentstage.stagedata.spicebeanguide_status == 'lost') {
            itemstati.push('slds-is-lost');
        } else if (this.beanGuideStatus == 'lost') {
            itemstati.push('slds-is-incomplete');
        }
        if ((this.activeStage && this.activeStage == currentstage.stage) || (!this.activeStage && modelstatus == currentstage.stage)) {
            if (this.beanGuideStatus == 'lost') {
                itemstati.push('slds-is-current');
            } else {
                itemstati.push('slds-is-active');
            }
        }

        if (this.beanGuideStatus == 'open' && modelstatus) {
            let currentIndex = this.stages.findIndex(s => s.stage == currentstage.stage);
            let modelIndex = this.stages.findIndex(s => s.stage == modelstatus);

            if (currentIndex < modelIndex) itemstati.push('slds-is-complete');
            if (currentIndex > modelIndex) itemstati.push('slds-is-incomplete');
            if (currentIndex == modelIndex && itemstati.indexOf('slds-is-active') == -1) itemstati.push('slds-is-current');
        }

        if (!modelstatus) {
            itemstati.push('slds-is-incomplete');
        }

        // only the stage the record sits on is painted, a stage already left carries the icon alone
        if (this.stageColors()[currentstage.stagedata.id]) itemstati.push('slds-is-lost');

        return itemstati.join(' ');
    }

    /**
     * called from the template when the stage is clicked in the path
     *
     * @param stage the selected stage
     */
    public setActiveStage(stage) {
        if(this.locked) return;

        // only allow if status is open
        // if(this.beanGuideStatus != 'open') return;

        // set the value internally
        this.activeStage = stage;

        // emit for the parent
        this.activeStage$.emit(stage);
    }


    /**
     * returns the name for the stage to be displayed
     *
     * @param stagedata
     */
    public getStageLabel(stagedata) {
        if (stagedata.stage_label) {
            return this.language.getLabel(stagedata.stage_label);
        } else {
            return stagedata.stage_name;
        }
    }
}
