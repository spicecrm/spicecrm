import {ChangeDetectionStrategy, Component, inject, output, signal} from '@angular/core';
import {CdkDragDrop, moveItemInArray, transferArrayItem} from "@angular/cdk/drag-drop";
import {KanbanManagerService} from "../services/kanbanmanager.service";
import {SpiceBeanGuideStageI} from "../interfaces/kanbanmanager.interfaces";

/**
 * renders the active/inactive stage lists of the selected bean guide with drag and drop reordering; the lists are
 * computed live from the kanban manager change tracker, so add/remove/undo/redo update them automatically
 */
@Component({
    changeDetection: ChangeDetectionStrategy.OnPush,
    selector: 'spice-kanban-manager-list',
    templateUrl: '../templates/spicekanbanmanagerlist.html',
    standalone: false
})
export class SpiceKanbanManagerList {

    /**
     * emits the stage selected for editing, or undefined when the selection is cleared
     */
    public selectedStage$ = output<SpiceBeanGuideStageI>();

    /**
     * kanban manager service holding the tracked stage data
     */
    public kanbanManagerService = inject(KanbanManagerService);

    /**
     * id of the currently highlighted stage in the lists
     */
    public selected = signal<string>(undefined);

    /**
     * drag and drop for beanguidestages: renumbers the sequences of the affected lists (and toggles the kanban
     * visibility on a cross-list move) as one undo step
     * @param event the drop event
     */
    public drop(event: CdkDragDrop<SpiceBeanGuideStageI[]>) {

        const sameContainer = event.previousContainer === event.container;
        const source = [...event.previousContainer.data];
        const target = sameContainer ? source : [...event.container.data];

        if (sameContainer) {
            moveItemInArray(target, event.previousIndex, event.currentIndex);
        } else {
            transferArrayItem(source, target, event.previousIndex, event.currentIndex);
        }

        this.kanbanManagerService.tracker.batch(() => {

            if (!sameContainer) {
                source.forEach((stage, index) => stage.stage_sequence = index + 1);
                event.item.data.not_in_kanban = event.container.id == 'notInKanbanList' ? 1 : 0;
            }

            target.forEach((stage, index) => stage.stage_sequence = index + 1);
        });
    }

    /**
     * highlights a stage and emits it for the details view
     * @param selectedStage the clicked stage
     */
    public openDetails(selectedStage: SpiceBeanGuideStageI) {
        this.selected.set(selectedStage.id);
        this.selectedStage$.emit(selectedStage);
    }

    /**
     * removes a stage and clears the selection
     * @param event the click event
     * @param stage the stage to remove
     */
    public deleteStage(event: MouseEvent, stage: SpiceBeanGuideStageI) {
        event.stopPropagation();

        this.selected.set(undefined);
        this.selectedStage$.emit(undefined);
        this.kanbanManagerService.removeStage(stage.id);
    }
}
