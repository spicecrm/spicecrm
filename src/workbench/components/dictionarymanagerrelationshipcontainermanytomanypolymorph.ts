/**
 * @module WorkbenchModule
 */
import {Component, computed, inject, input, linkedSignal, model} from '@angular/core';
import {dictionarymanager} from '../services/dictionarymanager.service';
import {DictionaryDefinition, DictionaryItem, Relationship, RelationshipPolymorph} from "../interfaces/dictionarymanager.interfaces";

/**
 * edits a many to many polymorph relationship: the left side, the join table with its key and module columns and the modules that can be linked
 */
@Component({
    selector: 'dictionary-manager-relationship-container-manytomanypolymorph',
    templateUrl: '../templates/dictionarymanagerrelationshipcontainermanytomanypolymorph.html',
    standalone: false
})
export class DictionaryManagerRelationshipContainerManyToManyPolymorph {
    /**
     * the relationship being edited
     */
    public relationship = input.required<Relationship>();

    /**
     * disables all inputs
     */
    public readonly = input<boolean>(false);

    /**
     * the polymorph entries, one per module that can be linked
     */
    public relationshipPolymorphs = model<RelationshipPolymorph[]>([]);

    /**
     * the dictionary manager service
     */
    public dictionarymanager = inject(dictionarymanager);

    /**
     * the id of the join table definition
     */
    public joinDefinitionId = linkedSignal<string>(() => this.relationship().join_sysdictionarydefinition_id);

    /**
     * the items of the left side definition
     */
    public lhsItems = computed<DictionaryItem[]>(() => this.dictionarymanager.getDictionaryDefinitionItems(this.relationship().lhs_sysdictionarydefinition_id));

    /**
     * the items of the join table
     */
    public joinItems = computed<DictionaryItem[]>(() => this.joinDefinitionId() ? this.dictionarymanager.getDictionaryDefinitionItems(this.joinDefinitionId()) : []);

    /**
     * the relationship and metadata definitions that can serve as join table, sorted by name
     */
    public joinDefinitions = computed<DictionaryDefinition[]>(() => this.dictionarymanager.dictionarydefinitions
        .filter(d => d.sysdictionary_type == 'relationship' || d.sysdictionary_type == 'metadata')
        .sort((a, b) => a.name.localeCompare(b.name)));

    /**
     * builds the relationship name of a new polymorph entry from the relationship name and the table of the module
     */
    public buildPolymorphName = (polymorph: RelationshipPolymorph): string => {
        const tablename = this.dictionarymanager.dictionarydefinitions.find(d => d.id == polymorph.lhs_sysdictionarydefinition_id)?.tablename;
        return `${this.relationship().relationship_name}_${tablename}`;
    };

    /**
     * sets the join table and clears its key and module columns when it changes
     * @param definitionId
     */
    public setJoinDefinition(definitionId: string): void {
        if (definitionId == this.joinDefinitionId()) return;

        const relationship = this.relationship();
        relationship.join_sysdictionarydefinition_id = definitionId;
        relationship.join_lhs_sysdictionaryitem_id = null;
        relationship.join_rhs_sysdictionaryitem_id = null;
        relationship.relationship_role_column = null;
        this.joinDefinitionId.set(definitionId);
    }
}
