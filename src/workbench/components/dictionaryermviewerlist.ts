/**
 * @module WorkbenchModule
 */
import {Component, computed, inject} from '@angular/core';
import {ERM_TYPE_COLORS, ERM_TYPE_LABELS, ErmViewerService} from '../services/ermviewer.service';
import {ErmEntityI, ErmEntityTypeI} from '../interfaces/workbench.interfaces';

/**
 * the definitions of the ERM viewer filtered by search term and type; a click centers the entity in the overview or opens its focus view
 */
@Component({
    selector: 'dictionary-erm-viewer-list',
    templateUrl: '../templates/dictionaryermviewerlist.html',
    standalone: false
})
export class DictionaryErmViewerList {
    /**
     * the ERM viewer service
     */
    public ermviewer = inject(ErmViewerService);
    /**
     * the color of each definition type
     */
    public typeColors = ERM_TYPE_COLORS;
    /**
     * the definition types offered as filter with the number of their definitions
     */
    public typeFilters = computed<{type: ErmEntityTypeI, label: string, count: number, isActive: boolean}[]>(() => {
        const entities = this.ermviewer.entities();
        const types = this.ermviewer.types();
        return (['module', 'metadata', 'relationship', 'system'] as ErmEntityTypeI[]).map(type => ({
            type,
            label: ERM_TYPE_LABELS[type],
            count: entities.filter(entity => entity.type === type).length,
            isActive: types.includes(type)
        }));
    });
    /**
     * the definitions matching the search term and the selected types
     */
    public filteredEntities = computed<ErmEntityI[]>(() => {
        const search = this.ermviewer.search().toLowerCase();
        const types = this.ermviewer.types();
        return this.ermviewer.entities()
            .filter(entity => entity.type !== 'template' && types.includes(entity.type))
            .filter(entity => !search || [entity.name, entity.table, entity.module].some(value => (value || '').toLowerCase().includes(search)))
            .sort((a, b) => a.name.localeCompare(b.name));
    });
    /**
     * the selected entity and, in the focus view, the focused one, both highlighted in the list
     */
    public activeIds = computed<Set<string>>(() => {
        const ids = new Set<string>();
        if (this.ermviewer.selectedId()) ids.add(this.ermviewer.selectedId());
        if (this.ermviewer.mode() === 'focus' && this.ermviewer.focusId()) ids.add(this.ermviewer.focusId());
        return ids;
    });
    /**
     * the number of definitions, templates excluded
     */
    public definitionCount = computed<number>(() => this.ermviewer.entities().filter(entity => entity.type !== 'template').length);

    /**
     * centers an entity of the overview and selects it, opens the focus view when it is not on the canvas
     * @param entity
     */
    public openEntity(entity: ErmEntityI): void {
        if (this.ermviewer.mode() === 'overview' && this.ermviewer.isPlaced(entity.id)) {
            this.ermviewer.select(entity.id);
            this.ermviewer.centerRequest.set(entity.id);
            return;
        }
        this.ermviewer.focusOn(entity.id);
    }
}
