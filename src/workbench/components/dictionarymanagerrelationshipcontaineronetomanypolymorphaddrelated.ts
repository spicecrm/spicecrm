/**
 * @module WorkbenchModule
 */
import {
  Component, Injector, OnInit, Input, Output, EventEmitter,
  ChangeDetectionStrategy
} from '@angular/core';
import {modelutilities} from '../../services/modelutilities.service';
import {modal} from '../../services/modal.service';
import {metadata} from '../../services/metadata.service';
import {language} from '../../services/language.service';

import {dictionarymanager} from '../services/dictionarymanager.service';
import {DictionaryDefinition,DictionaryItem, RelationshipPolymorph} from "../interfaces/dictionarymanager.interfaces";

/**
 * a modal to allow selction of a related module and id
 */
@Component({
    selector: 'dictionary-manager-relationship-container-onetomanypolymorph-addrelated',
    templateUrl: '../templates/dictionarymanagerrelationshipcontaineronetomanypolymorphaddrelated.html',
    changeDetection: ChangeDetectionStrategy.Eager,
    standalone: false
})
export class DictionaryManagerRelationshipContainerOneToManyPolymorphAddRelated implements OnInit{

    public self: any;

    public relationshipscope: 'g'|'c';
    public scope: 'g'|'c' = 'g';

    relationship_id: string;
    /**
     * the technical name of the relationship, a default is built from the tables when it is left empty
     */
    public relationship_name: string;

    /**
     * RHS link name
     */
    public rhs_link_name: string;
    /**
     * RHS link label
     */
    public rhs_link_label: string;
    /**
     * RHS duplicate merge
     */
    public rhs_duplicatemerge: '1' | '0';

    /**
     * package
     */
    package: string;

    /**
     * version
     */
    version: string;

    public _lhsRelatedId: string;
    public lhs_sysdictionaryitem_id: string;

    public lhs_items: DictionaryItem[] = []

    /**
     * the polymorph record being edited, null when a new one is added
     */
    public editedPolymorph: RelationshipPolymorph | null = null;

    @Output() newrelated: EventEmitter<RelationshipPolymorph> = new EventEmitter<RelationshipPolymorph>();


    constructor(public dictionarymanager: dictionarymanager, public metadata: metadata, public language: language, public modal: modal, public injector: Injector, public modelutilities: modelutilities) {
    }


    /**
     * the module dictionary definitions the right side can be picked from, sorted by name
     */
    public relatedIds: DictionaryDefinition[] = [];


    get lhsRelatedId(){
        return this._lhsRelatedId
    }

    set lhsRelatedId(id){
        this._lhsRelatedId = id;
        this.lhs_sysdictionaryitem_id = '';
        this.lhs_items = this.dictionarymanager.getDictionaryDefinitionItems(id);
    }

    public ngOnInit() {
        this.relatedIds = this.dictionarymanager.dictionarydefinitions.filter(d => d.sysdictionary_type == 'module').sort((a, b) => a.name.localeCompare(b.name));

        // an edited record keeps the scope it has
        if (this.editedPolymorph) return;

        this.scope = this.dictionarymanager.changescope == 'all' ? this.relationshipscope : 'c';
    }

    /**
     * fills the dialog with a polymorph record to edit it, saving emits the record with its id and relationship name
     * @param polymorph
     */
    public editPolymorph(polymorph: RelationshipPolymorph): void {
        this.editedPolymorph = polymorph;
        this.relationship_id = polymorph.relationship_id;
        this.lhsRelatedId = polymorph.lhs_sysdictionarydefinition_id;
        this.lhs_sysdictionaryitem_id = polymorph.lhs_sysdictionaryitem_id;
        this.scope = polymorph.scope;
        this.relationship_name = polymorph.relationship_name;
        this.rhs_link_name = polymorph.rhs_link_name;
        this.rhs_link_label = polymorph.rhs_link_label;
        this.rhs_duplicatemerge = polymorph.rhs_duplicatemerge;
        this.package = polymorph.package;
        this.version = polymorph.version;
    }

    public save(){
        let rhsPoly: RelationshipPolymorph = {
            ...this.editedPolymorph,
            id: this.editedPolymorph?.id ?? this.modelutilities.generateGuid(),
            relationship_id: this.relationship_id,
            lhs_sysdictionarydefinition_id: this._lhsRelatedId,
            lhs_sysdictionaryitem_id:this.lhs_sysdictionaryitem_id,
            relationship_name: this.relationship_name,
            rhs_link_name:this.rhs_link_name,
            rhs_link_label:this.rhs_link_label,
            rhs_duplicatemerge:this.rhs_duplicatemerge,
            scope: this.scope,
            package: this.package,
            version: this.version
        }
        this.newrelated.emit(rhsPoly);
        this.close();
    }

    public close(){
        this.self.destroy();
    }
}
