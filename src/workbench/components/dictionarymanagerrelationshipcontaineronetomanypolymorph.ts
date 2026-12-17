/**
 * @module WorkbenchModule
 */
import {
  Component, Injector, OnInit, Input, EventEmitter, Output,
  ChangeDetectionStrategy
} from '@angular/core';
import {modelutilities} from '../../services/modelutilities.service';
import {modal} from '../../services/modal.service';
import {metadata} from '../../services/metadata.service';
import {backend} from '../../services/backend.service';
import {language} from '../../services/language.service';

import {dictionarymanager} from '../services/dictionarymanager.service';
import {Relationship, RelationshipPolymorph} from "../interfaces/dictionarymanager.interfaces";

/**
 * renders a modal to add a one to many relationship
 */
@Component({
    selector: 'dictionary-manager-relationship-container-onetomanypolymorph',
    templateUrl: '../templates/dictionarymanagerrelationshipcontaineronetomanypolymorph.html',
    changeDetection: ChangeDetectionStrategy.Eager,
    standalone: false
})
export class DictionaryManagerRelationshipContainerOneToManyPolymorph implements OnInit {

    /**
     * the items for the left hand side
     * @private
     */
    public rhs_items: any[] = [];

    /**
     * the reltionship itself
     *
     * @private
     */
    @Input() public relationship: Relationship;

    /**
     * the polymorph records
     */
    @Input() public relationshipPolymorphs: RelationshipPolymorph[] = [];

    /**
     * the polymorph records
     */
    @Output() public relationshipPolymorphsChange = new EventEmitter<RelationshipPolymorph[]>();

    /**
     * to set to readonly
     */
    @Input() public readonly: boolean = false;



    constructor(public dictionarymanager: dictionarymanager, public backend: backend, public metadata: metadata, public language: language, public modal: modal, public injector: Injector, public modelutilities: modelutilities) {
    }

    /**
     * initialize and build the names
     */
    public ngOnInit() {
        // load the items
        this.loadItems();

    }

    /**
     * builds the relationship name of a new polymorph entry from the table of the module and the table of this relationship
     */
    public buildPolymorphName = (polymorph: RelationshipPolymorph): string => {
        const rhsTable = this.dictionarymanager.dictionarydefinitions.find(d => d.id == this.relationship.rhs_sysdictionarydefinition_id)?.tablename;
        const lhsTable = this.dictionarymanager.dictionarydefinitions.find(d => d.id == polymorph.lhs_sysdictionarydefinition_id)?.tablename;
        return `${lhsTable}_${rhsTable}`;
    };

    /**
     * takes over the changed polymorph entries and passes them on
     * @param polymorphs
     */
    public setPolymorphs(polymorphs: RelationshipPolymorph[]): void {
        this.relationshipPolymorphs = polymorphs;
        this.relationshipPolymorphsChange.emit(polymorphs);
    }

    /**
     * loads items for left and right definitions
     * @private
     */
    public loadItems() {
        // build the left hand and right hand items
        this.rhs_items = this.dictionarymanager.getDictionaryDefinitionItems(this.relationship.rhs_sysdictionarydefinition_id);
    }

    /**
     * update the parent field name on the child
     * @param itemId
     */
    public updateRHSParentFieldName(itemId: string) {
        this.relationship.rhs_relatename = this.rhs_items.find(e => e.id == itemId).name.replace('_id', '_name');
    }
}
