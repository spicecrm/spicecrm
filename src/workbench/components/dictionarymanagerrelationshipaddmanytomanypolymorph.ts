/**
 * @module WorkbenchModule
 */
import {Component, ComponentRef, computed, inject, signal} from '@angular/core';
import {modelutilities} from '../../services/modelutilities.service';
import {backend} from '../../services/backend.service';
import {dictionarymanager} from '../services/dictionarymanager.service';
import {Relationship, RelationshipPolymorph, RelationshipType} from "../interfaces/dictionarymanager.interfaces";

/**
 * modal to add a many to many polymorph relationship from the current module definition
 */
@Component({
    selector: 'dictionary-manager-relationship-add-many-to-many-polymorph',
    templateUrl: '../templates/dictionarymanagerrelationshipaddmanytomanypolymorph.html',
    standalone: false
})
export class DictionaryManagerRelationshipAddManyToManyPolymorph {
    /**
     * reference to the modal set by the modal service
     */
    public self: ComponentRef<this>;

    /**
     * the relationship type, set by the dialog that opens this one
     */
    public type: RelationshipType = null;

    /**
     * the modules that can be linked
     */
    public relationshipPolymorphs = signal<RelationshipPolymorph[]>([]);

    /**
     * true while the relationship is saved
     */
    public isSaving = signal<boolean>(false);

    /**
     * the dictionary manager service
     */
    private dictionarymanager = inject(dictionarymanager);

    /**
     * the backend service
     */
    private backend = inject(backend);

    /**
     * the model utilities for the guid
     */
    private modelutilities = inject(modelutilities);

    /**
     * the new relationship with the current definition as left side and its id item as key
     */
    public relationship: Relationship = this.buildRelationship();

    /**
     * true when everything needed to save the relationship is set
     */
    public canAdd = computed<boolean>(() => this.relationshipPolymorphs().length > 0 && !this.isSaving());

    /**
     * the new relationship with the defaults of the current definition
     */
    private buildRelationship(): Relationship {
        const definitionId = this.dictionarymanager.currentDictionaryDefinition;
        const idItem = this.dictionarymanager.getDictionaryDefinitionItems(definitionId).find(i => i.name == 'id');

        return {
            id: this.modelutilities.generateGuid(),
            name: '',
            scope: this.dictionarymanager.changescope == 'all' ? 'g' : 'c',
            status: 'd',
            relationship_name: '',
            relationship_type: 'many-to-many-polymorph',
            lhs_sysdictionarydefinition_id: definitionId,
            lhs_sysdictionaryitem_id: idItem?.id ?? '',
            lhs_linkname: '',
            lhs_linklabel: '',
            lhs_duplicatemerge: 0,
            lhs_linkdefault: 0,
            rhs_sysdictionarydefinition_id: '',
            rhs_sysdictionaryitem_id: '',
            rhs_linkname: '',
            rhs_linklabel: '',
            rhs_relatename: '',
            rhs_relatelabel: '',
            deleted: 0
        };
    }

    /**
     * true when the relationship has a name, a left side and a complete join table
     */
    public isComplete(): boolean {
        const r = this.relationship;
        return !!r.name && !!r.relationship_name && !!r.lhs_sysdictionaryitem_id && !!r.lhs_linkname && !!r.join_sysdictionarydefinition_id
            && !!r.join_lhs_sysdictionaryitem_id && !!r.join_rhs_sysdictionaryitem_id && !!r.relationship_role_column;
    }

    /**
     * closes the modal
     */
    public close(): void {
        this.self.destroy();
    }

    /**
     * saves the relationship with its polymorph entries and closes the modal
     */
    public add(): void {
        this.isSaving.set(true);
        this.backend.postRequest(`dictionary/relationship/${this.relationship.id}`, {}, {relationship: this.relationship, relationshippolymorphs: this.relationshipPolymorphs()}).subscribe({
            next: () => {
                this.dictionarymanager.pushNewRelationshipToArray(this.relationship);
                this.dictionarymanager.dictionaryrelationshippolymorphs.push(...this.relationshipPolymorphs());
                this.close();
            },
            error: () => this.isSaving.set(false)
        });
    }
}
