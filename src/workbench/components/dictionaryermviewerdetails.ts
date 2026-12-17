/**
 * @module WorkbenchModule
 */
import {Component, computed, inject, signal} from '@angular/core';
import {ERM_TYPE_COLORS, ErmViewerService} from '../services/ermviewer.service';
import {ErmEntityI, ErmFieldI, ErmFieldValidationI, ErmRelationshipGroupI, ErmRelationshipI, ErmRelationshipRowI} from '../interfaces/workbench.interfaces';

/**
 * the details of the entity or relationship selected in the ERM viewer: table, type, templates, grouped relationships and all fields, or both sides and the join table of a relationship
 */
@Component({
    selector: 'dictionary-erm-viewer-details',
    templateUrl: '../templates/dictionaryermviewerdetails.html',
    standalone: false
})
export class DictionaryErmViewerDetails {
    /**
     * the ERM viewer service
     */
    public ermviewer = inject(ErmViewerService);
    /**
     * the color of each definition type
     */
    public typeColors = ERM_TYPE_COLORS;
    /**
     * the term filtering the field list
     */
    public fieldFilter = signal<string>('');
    /**
     * the selected relationship, null when an entity or nothing is selected
     */
    public relationship = computed<ErmRelationshipI>(() => this.ermviewer.selectedEdge()?.relationship ?? null);
    /**
     * the selected entity
     */
    public entity = computed<ErmEntityI>(() => this.ermviewer.selectedId() ? this.ermviewer.getEntity(this.ermviewer.selectedId()) : null);
    /**
     * the selected field of the selected entity, null when no field is selected
     */
    public field = computed<ErmFieldI>(() => {
        const selection = this.ermviewer.selectedField();
        if (!selection || selection.entityId !== this.entity()?.id) return null;
        return this.fields().find(field => field.name === selection.fieldName) ?? null;
    });
    /**
     * the validations the selected field is checked against, with the values each allows
     */
    public fieldValidations = computed<ErmFieldValidationI[]>(() => this.field() ? this.ermviewer.getFieldValidations(this.field()) : []);
    /**
     * the relationships using the selected field as key
     */
    public fieldRelationships = computed<ErmRelationshipRowI[]>(() => this.field() ? this.ermviewer.getFieldRelationships(this.entity().id, this.field().name) : []);
    /**
     * the templates of the selected entity
     */
    public templates = computed<ErmEntityI[]>(() => this.entity() ? this.ermviewer.getTemplates(this.entity().id) : []);
    /**
     * the relationships of the selected entity, grouped
     */
    public relationshipGroups = computed<ErmRelationshipGroupI[]>(() => this.entity() ? this.ermviewer.getRelationshipGroups(this.entity().id) : []);
    /**
     * the number of relationships of the selected entity
     */
    public relationshipCount = computed<number>(() => this.relationshipGroups().reduce((sum, group) => sum + group.rows.length, 0));
    /**
     * all fields of the selected entity
     */
    public fields = computed<ErmFieldI[]>(() => this.entity() ? this.ermviewer.getAllFields(this.entity().id) : []);
    /**
     * the key role of the fields of the selected entity
     */
    private keys = computed<Map<string, 'pk' | 'fk'>>(() => this.entity() ? this.ermviewer.getKeyInfo(this.entity().id) : new Map());
    /**
     * the fields matching the filter, with their key role
     */
    public filteredFields = computed<(ErmFieldI & {key: string})[]>(() => {
        const filter = this.fieldFilter().toLowerCase();
        const keys = this.keys();
        return this.fields()
            .filter(field => !filter || field.name.toLowerCase().includes(filter) || field.label.toLowerCase().includes(filter))
            .map(field => ({...field, key: field.name === 'id' ? 'pk' : (keys.get(field.name) ?? '')}));
    });
    /**
     * the possible left sides of the selected polymorphic relationship
     */
    public polymorphEntities = computed<ErmEntityI[]>(() => (this.relationship()?.polymorphs ?? []).map(polymorph => this.ermviewer.getEntity(polymorph.lhsId)).filter(entity => !!entity));
    /**
     * the label of the type of the selected relationship
     */
    public relationshipTypeLabel = computed<string>(() => this.relationship() ? this.ermviewer.relationshipTypeLabels()[this.relationship().type] ?? this.relationship().type : '');

    /**
     * shows an entity: selects it when it is on the canvas, opens its focus view otherwise
     * @param id
     */
    public openEntity(id: string): void {
        if (!id || !this.ermviewer.getEntity(id)) return;
        if (this.ermviewer.isPlaced(id)) {
            this.ermviewer.select(id);
        } else {
            this.ermviewer.focusOn(id);
        }
    }

    /**
     * returns the name of an entity, empty when it does not exist
     * @param id
     */
    public getEntityName(id: string): string {
        return this.ermviewer.getEntity(id)?.name ?? '';
    }
}
