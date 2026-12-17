import {computed, inject, Injectable, signal} from '@angular/core';

import {forkJoin, Observable} from "rxjs";
import {map} from "rxjs/operators";

import {backend} from "../../../services/backend.service";
import {
    SpiceBeanGuideCheckI,
    SpiceBeanGuidesI,
    SpiceBeanGuideStageI, SpiceTextsI
} from "../interfaces/kanbanmanager.interfaces";
import {toast} from "../../../services/toast.service";
import {ChangeTrackerService} from "../../../workbench/services/changetracker.service";
import {modal} from "../../../services/modal.service";
import {configurationService} from "../../../services/configuration.service";
import {metadata} from "../../../services/metadata.service";
import {modelutilities} from "../../../services/modelutilities.service";

/**
 * manages the kanban workbench data: the stages, checks and stage texts of all bean guides live in a per-view
 * ChangeTrackerService, so every edit through the records handed out by the computeds below is tracked
 * automatically and drives the change report, undo/redo and the save payloads
 */
@Injectable()
export class KanbanManagerService {

    /**
     * change tracker holding the stages/checks/spiceTexts datasets, including undo/redo and the change report
     */
    public tracker = inject(ChangeTrackerService);

    /**
     * backend service for REST requests
     */
    private backend = inject(backend);

    /**
     * toast service for notifications
     */
    private toast = inject(toast);

    /**
     * modal service for confirmation dialogs
     */
    private modal = inject(modal);

    /**
     * configuration service for capability configs and task data reload
     */
    private configurationService = inject(configurationService);

    /**
     * metadata service for field and domain definitions
     */
    private metadata = inject(metadata);

    /**
     * model utilities for guid generation
     */
    private modelUtilities = inject(modelutilities);

    /**
     * true when the stages list panel is minimized
     */
    public minimized = signal(false);

    /**
     * the currently selected stage
     */
    public selectedStage = signal<SpiceBeanGuideStageI>(undefined);

    /**
     * workbench edit mode
     */
    public editMode: 'all' | 'custom' | 'none';

    /**
     * holds the selected bean guide
     */
    private _selectedBeanGuide = signal<SpiceBeanGuidesI>(undefined);

    /**
     * stages of the selected bean guide
     */
    public currentStages = computed<SpiceBeanGuideStageI[]>(() => {
        const guide = this._selectedBeanGuide();
        return guide ? this.tracker.data<SpiceBeanGuideStageI>('stages')().filter(s => s.spicebeanguide_id == guide.id) : [];
    });

    /**
     * stages of the selected bean guide shown on the kanban board, sorted by sequence
     */
    public activeStages = computed<SpiceBeanGuideStageI[]>(() =>
        this.currentStages().filter(s => s.not_in_kanban == 0).sort((a, b) => +a.stage_sequence - +b.stage_sequence)
    );

    /**
     * stages of the selected bean guide not shown on the kanban board, sorted by sequence
     */
    public inactiveStages = computed<SpiceBeanGuideStageI[]>(() =>
        this.currentStages().filter(s => s.not_in_kanban == 1).sort((a, b) => +a.stage_sequence - +b.stage_sequence)
    );

    /**
     * checks of the selected bean guide
     */
    public currentChecks = computed<SpiceBeanGuideCheckI[]>(() => {
        const guide = this._selectedBeanGuide();
        return guide ? this.tracker.data<SpiceBeanGuideCheckI>('checks')().filter(c => c.spicebeanguide_id == guide.id) : [];
    });

    /**
     * true if any stage, check or stage text has unsaved changes
     */
    public hasChanges = computed<boolean>(() => this.tracker.changes().hasAnyChanges);

    public constructor() {
        this.editMode = this.configurationService.getCapabilityConfig('core').edit_mode;

        this.tracker.init('stages', []);
        this.tracker.init('checks', []);
        this.tracker.init('spiceTexts', []);

        this.loadItems();
        this.loadChecks();
        this.loadSpiceTexts();
    }

    set selectedBeanGuide(val: SpiceBeanGuidesI) {

        new Promise((res) => {

            if (!!this._selectedBeanGuide() && this.hasChanges()) {
                this.modal.confirm('LBL_ALL_CHANGES_WOULD_BE_DELETED', 'LBL_ARE_YOU_SURE').subscribe(answer => {
                    if (!answer) return;
                    this.tracker.revert();
                    res(true);
                });
            } else {
                res(true);
            }

        }).then(() => {
            this._selectedBeanGuide.set(val);
            this.selectedStage.set(undefined);
        });
    }

    get selectedBeanGuide() {
        return this._selectedBeanGuide();
    }

    /**
     * the tracked spice text of a stage in a given language, or undefined if none exists yet
     * @param stageId parent stage id
     * @param textLanguage language code of the text
     */
    public getStageText(stageId: string, textLanguage: string): SpiceTextsI {
        return this.tracker.data<SpiceTextsI>('spiceTexts')().find(t => t.parent_id == stageId && t.text_language == textLanguage);
    }

    /**
     * removes a stage and clears the stage selection if it was the selected one
     * @param id the stage id
     */
    public removeStage(id: string): void {
        this.tracker.removeItem('stages', id);
        if (this.selectedStage()?.id == id) this.selectedStage.set(undefined);
    }

    public getBeanGuides(): Observable<SpiceBeanGuidesI[]> {
        const custom: Observable<SpiceBeanGuidesI[]> = this.backend.getRequest(`configuration/configurator/entries/spicebeancustomguides`);
        const global: Observable<SpiceBeanGuidesI[]> = this.backend.getRequest(`configuration/configurator/entries/spicebeanguides`);

        return forkJoin([custom, global]).pipe(map(([c, g]) => [...c.map(i => ({...i, scope: 'custom'})), ...g.map(i => ({...i, scope: 'global'}))]));
    }

    /**
     * load spice bean guide items from backend
     * @param selected bean guide to select after loading
     */
    public loadItems(selected = null) {
        const stagesCustom = this.backend.getRequest(`configuration/configurator/entries/spicebeancustomguidestages`);
        const stagesGlobal = this.backend.getRequest(`configuration/configurator/entries/spicebeanguidestages`)

        forkJoin([stagesCustom, stagesGlobal])
            .pipe(map(([c, g]) => [...c.map(i => ({...i, scope: 'custom'})), ...g.map(i => ({...i, scope: 'global'}))]))
            .subscribe(stages => {
                this.tracker.init('stages', stages.filter(s => s.deleted != 1).map(s => ({...s, not_in_kanban: s.not_in_kanban == 1 ? 1 : 0})));
                this.selectedBeanGuide = selected;
            })
    }

    /**
     * load spice texts for SpiceBeanGuideStages from backend
     */
    public loadSpiceTexts() {
        this.backend.getRequest(`module/SpiceTexts/SpiceBeanGuideStages/load`).subscribe({
            next: (resp: SpiceTextsI[]) => {
                // transform Object to Array
                this.tracker.init('spiceTexts', window._.toArray(resp));
            }, error: (err) => {
                this.toast.sendToast('LBL_ERROR' + ': ' + err, 'error');
            }
        })
    }

    /**
     * load checks from backend
     */
    public loadChecks() {
        const custom = this.backend.getRequest(`configuration/configurator/entries/spicebeancustomguidestages_checks`);
        const global = this.backend.getRequest(`configuration/configurator/entries/spicebeanguidestages_checks`);
        forkJoin([custom, global])
            .pipe(map(([c, g]) => [...c.map(i => ({...i, scope: 'custom'})), ...g.map(i => ({...i, scope: 'global'}))]))
            .subscribe(checks => {
                this.tracker.init('checks', checks);
            });
    }

    /**
     * saves all pending changes from the tracker report to the configurator endpoints and commits the tracker,
     * so the saved state becomes the new baseline while undo/redo history stays available
     */
    public save() {

        const changes = this.tracker.changes();
        const requests: Observable<any>[] = [];

        const stageReport = changes['stages'];

        if (stageReport.hasChanges) {
            const upserts = this.splitByScope([...stageReport.added, ...stageReport.modified.map(m => m.current)]);

            if (upserts.custom.length > 0) {
                requests.push(this.backend.postRequest(`configuration/configurator/spicebeancustomguidestages`, null, {config: upserts.custom}));
            }
            if (upserts.global.length > 0) {
                requests.push(this.backend.postRequest(`configuration/configurator/spicebeanguidestages`, null, {config: upserts.global}));
            }

            stageReport.removed.forEach(stage => {
                const table = stage.scope == 'custom' ? 'spicebeancustomguidestages' : 'spicebeanguidestages';
                requests.push(this.backend.deleteRequest(`configuration/configurator/${table}/${stage.id}`));
            });
        }

        const checkReport = changes['checks'];

        if (checkReport.hasChanges) {
            // a brand-new check without method and label is not complete yet and not posted
            const validAdded = checkReport.added.filter(c => !!c.check_method && !!c.check_label);
            const upserts = this.splitByScope([...validAdded, ...checkReport.modified.map(m => m.current)]);

            if (upserts.custom.length > 0) {
                requests.push(this.backend.postRequest(`configuration/configurator/spicebeancustomguidestages_checks`, null, {config: upserts.custom}));
            }
            if (upserts.global.length > 0) {
                requests.push(this.backend.postRequest(`configuration/configurator/spicebeanguidestages_checks`, null, {config: upserts.global}));
            }
        }

        const textReport = changes['spiceTexts'];

        if (textReport.hasChanges) {
            // a brand-new text without description is an empty draft and not posted
            const upserts = [...textReport.added.filter(t => !!t.description), ...textReport.modified.map(m => m.current)].map(t => ({...t}));

            if (upserts.length > 0) {
                requests.push(this.backend.postRequest(`configuration/configurator/spicetexts`, null, {config: upserts}));
            }
        }

        if (requests.length == 0) return;

        forkJoin(requests).subscribe(() => {
            this.toast.sendToast('LBL_DATA_SAVED', 'success');
            this.tracker.commit();
            this.configurationService.reloadTaskData('spicebeanguides');
        });
    }

    /**
     * splits records into custom and global save payloads, stripping the frontend-only fields
     * @param records the records to split by their scope field
     */
    private splitByScope(records: any[]): { custom: any[], global: any[] } {
        const payload = records.map(record => window._.omit({...record}, ['scope', 'deleted']));

        return {
            custom: payload.filter((p, index) => records[index].scope == 'custom'),
            global: payload.filter((p, index) => records[index].scope != 'custom')
        };
    }

    /**
     * toggles the minimized flag
     */
    public toggleMinimized() {
        this.minimized.update(minimized => !minimized);
    }

    /**
     * refresh kanban stages: adds stages for new domain values and removes stages whose value no longer exists,
     * grouped as one undo step
     */
    public refreshSelectedKanbanStages() {

        const guide = this._selectedBeanGuide();
        const latestStages = this.generateKanbanStages(guide);
        const current = this.currentStages();

        const obsolete = current.filter(s => !latestStages.some(latestStage => latestStage.stage == s.stage));
        const missing = latestStages.filter(s => !current.some(currentStage => currentStage.stage == s.stage));

        if (missing.length == 0 && obsolete.length == 0) {
            this.toast.sendToast('LBL_COMPLETED', "success");
            return;
        }

        let sequence = Math.max(0, ...current.map(s => +s.stage_sequence));

        this.tracker.batch(() => {
            obsolete.forEach(stage => this.removeStage(stage.id));
            missing.forEach(stage => this.tracker.addItem('stages', {...stage, stage_sequence: ++sequence, not_in_kanban: 1, scope: guide.scope}));
        });

        this.toast.sendToast('LBL_COMPLETED', "success");
    }

    /**
     * generate the current kanban stages for the selected bean guide from the domain field validations
     * @param guide the bean guide to generate the stages for
     */
    public generateKanbanStages(guide: SpiceBeanGuidesI): SpiceBeanGuideStageI[] {
        const validationId = this.metadata.getFieldValidationId(guide.module, guide.status_field);
        const validation = this.metadata.getDomainValidationById(validationId).validationvalues;

        return Object.values(validation).map(res => {
            return {
                id: this.modelUtilities.generateGuid(),
                spicebeanguide_id: guide.id,
                stage: res.enumvalue,
                stage_sequence: res.sequence,
                stage_label: res.label,
                not_in_kanban: 0
            } as SpiceBeanGuideStageI
        });
    }
}
