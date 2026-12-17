import {Component, computed, inject, input, OnInit, signal, ChangeDetectionStrategy} from '@angular/core';
import {language} from "../../../services/language.service";
import {KanbanManagerService} from "../services/kanbanmanager.service";
import {modelutilities} from "../../../services/modelutilities.service";
import {SpiceBeanGuideStageI, SpiceTextsI} from "../interfaces/kanbanmanager.interfaces";

/**
 * the units an alert or escalation time of a stage can be set in
 */
const TIME_UNITS: {value: string, label: string}[] = [
    {value: 'minutes', label: 'LBL_MINUTES'},
    {value: 'hours', label: 'LBL_HOURS'},
    {value: 'days', label: 'LBL_DAYS'},
    {value: 'weeks', label: 'LBL_WEEKS'},
    {value: 'months', label: 'LBL_MONTHS'},
    {value: 'years', label: 'LBL_YEARS'}
];

/**
 * manages the details of the kanban
 * i.d. componentset, spicetext in available languages etc.
 */
@Component({
    selector: 'spice-kanban-manager-details',
    templateUrl: '../templates/spicekanbanmanagerdetails.html',
    changeDetection: ChangeDetectionStrategy.Eager,
    standalone: false
})
export class SpiceKanbanManagerDetails implements OnInit {

    /**
     * selected stage; the record handed in is a tracked record from the kanban manager change tracker
     */
    public selectedStageInput = input<SpiceBeanGuideStageI>(undefined, {alias: 'selectedStage'});

    /**
     * kanban manager service holding the tracked data
     */
    public kanban = inject(KanbanManagerService);

    /**
     * language service for system languages and labels
     */
    public language = inject(language);

    /**
     * model utilities for guid generation
     */
    private utils = inject(modelutilities);

    /**
     * system languages array
     */
    public systemLanguages: any[] = [];

    /**
     * language of the active text tab
     */
    public selectedLanguage = signal<string>('');

    /**
     * the units an alert or escalation time can be set in, their labels resolved once for the select
     */
    public timeUnits: {value: string, display: string}[] = [];

    /**
     * true while the bean guide the stage belongs to records the time spent in its stages
     */
    public isTimeTracked = computed<boolean>(() => this.kanban.selectedBeanGuide?.timetracked == 1);

    /**
     * the spice text of the selected stage in the active language: the tracked record when one exists, otherwise
     * an untracked empty draft that enters change tracking on its first non-empty content
     */
    public selectedStageText = computed<SpiceTextsI>(() => {
        const stage = this.selectedStageInput();
        if (!stage) return undefined;
        return this.kanban.getStageText(stage.id, this.selectedLanguage()) ?? this.generateSpiceTextObject(stage);
    });

    /**
     * the selected stage record for template bindings
     */
    get selectedStage(): SpiceBeanGuideStageI {
        return this.selectedStageInput();
    }

    public ngOnInit() {
        // get languages
        this.systemLanguages = this.language.getAvialableLanguages();
        this.selectedLanguage.set(this.language.currentlanguage);

        // system-select shows the display of an option as it is given, so the labels are resolved here
        this.timeUnits = TIME_UNITS.map(unit => ({value: unit.value, display: this.language.getLabel(unit.label)}));
    }

    /**
     * changes the current tab
     * @param langTab string
     */
    public switchTab(langTab: string) {
        this.selectedLanguage.set(langTab);
    }

    /**
     * writes the description of the active stage text; an untracked empty draft is registered as a new tracked
     * record on its first non-empty content, so visiting language tabs alone never marks the view as changed
     * @param value the new description
     */
    public setStageTextDescription(value: string) {
        const stage = this.selectedStageInput();
        const tracked = this.kanban.getStageText(stage.id, this.selectedLanguage());

        if (tracked) {
            tracked.description = value;
        } else if (!!value) {
            this.kanban.tracker.addItem('spiceTexts', {...this.generateSpiceTextObject(stage), description: value});
        }
    }

    /**
     * generate data details for a new SpiceText
     * @param stage the parent stage of the text
     */
    private generateSpiceTextObject(stage: SpiceBeanGuideStageI): SpiceTextsI {

        return {
            id: this.utils.generateGuid(),
            description: '',
            parent_id: stage.id,
            parent_type: 'SpiceBeanGuideStages',
            text_id: this.kanban.selectedBeanGuide.systextid,
            text_language: this.selectedLanguage(),
            deleted: 0
        };
    }
}
