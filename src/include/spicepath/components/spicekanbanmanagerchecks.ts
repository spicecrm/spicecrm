import {Component, computed, inject, input, linkedSignal, ChangeDetectionStrategy} from '@angular/core';
import {CdkDragDrop, moveItemInArray} from "@angular/cdk/drag-drop";
import {SpiceBeanGuideCheckI, SpiceBeanGuideStageI} from "../interfaces/kanbanmanager.interfaces";
import {KanbanManagerService} from "../services/kanbanmanager.service";
import {modelutilities} from "../../../services/modelutilities.service";

/**
 * renders the checks of the selected stage with drag and drop reordering; the list is computed live from the
 * kanban manager change tracker, so add/undo/redo update it automatically
 */
@Component({
    selector: 'spice-kanban-manager-checks',
    templateUrl: '../templates/spicekanbanmanagerchecks.html',
    changeDetection: ChangeDetectionStrategy.Eager,
    standalone: false
})
export class SpiceKanbanManagerChecks {

    /**
     * selected stage whose checks are managed
     */
    public selectedStageInput = input<SpiceBeanGuideStageI>(undefined, {alias: 'selectedStage'});

    /**
     * kanban manager service holding the tracked check data
     */
    public kanbanManagerService = inject(KanbanManagerService);

    /**
     * model utilities for guid generation
     */
    private modelutilities = inject(modelutilities);

    /**
     * checks of the selected stage, sorted by sequence
     */
    public stageChecks = computed<SpiceBeanGuideCheckI[]>(() => {
        const stage = this.selectedStageInput();
        if (!stage) return [];
        return this.kanbanManagerService.currentChecks().filter(check => check.stage_id == stage.id).sort((a, b) => +a.check_sequence - +b.check_sequence);
    });

    /**
     * the check selected for editing, reset when the selected stage changes
     */
    public selectedCheck = linkedSignal<SpiceBeanGuideCheckI>(() => {
        this.selectedStageInput();
        return null;
    });

    /**
     * the selected check record for template bindings
     */
    get check(): SpiceBeanGuideCheckI {
        return this.selectedCheck();
    }

    /**
     * drag and drop of check labels: renumbers the check sequences as one undo step
     * @param event the drop event
     */
    public dropCheckLabels(event: CdkDragDrop<SpiceBeanGuideCheckI[]>) {
        const checks = [...event.container.data];
        moveItemInArray(checks, event.previousIndex, event.currentIndex);

        this.kanbanManagerService.tracker.batch(() => {
            checks.forEach((check, index) => {
                check.check_sequence = index + 1;
            });
        });
    }

    /**
     * selects a check for editing
     * @param check the clicked check
     */
    public setSelectedCheck(check: SpiceBeanGuideCheckI) {
        this.selectedCheck.set(check);
    }

    /**
     * add new check stage label
     * @param e the click event
     */
    public addCheck(e: MouseEvent) {
        e.stopPropagation();

        const newCheck: SpiceBeanGuideCheckI = {
            id: this.modelutilities.generateGuid(),
            spicebeanguide_id: this.kanbanManagerService.selectedBeanGuide.id,
            stage_id: this.selectedStageInput().id,
            check_sequence: this.stageChecks().length,
            check_include: '',
            check_class: '',
            check_method: '',
            check_label: '',
            scope: this.kanbanManagerService.selectedBeanGuide.scope
        };

        this.selectedCheck.set(this.kanbanManagerService.tracker.addItem('checks', newCheck));
    }
}
