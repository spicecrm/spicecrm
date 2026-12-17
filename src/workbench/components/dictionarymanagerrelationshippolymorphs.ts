/**
 * @module WorkbenchModule
 */
import {Component, inject, Injector, input, model} from '@angular/core';
import {modal} from '../../services/modal.service';
import {language} from '../../services/language.service';
import {dictionarymanager} from '../services/dictionarymanager.service';
import {Relationship, RelationshipPolymorph} from "../interfaces/dictionarymanager.interfaces";

/**
 * table of the polymorph entries of a polymorphic relationship with add, edit and delete
 */
@Component({
    selector: 'dictionary-manager-relationship-polymorphs',
    templateUrl: '../templates/dictionarymanagerrelationshippolymorphs.html',
    standalone: false
})
export class DictionaryManagerRelationshipPolymorphs {
    /**
     * the relationship the entries belong to
     */
    public relationship = input.required<Relationship>();

    /**
     * builds the relationship name of a new entry when none was entered
     */
    public buildDefaultName = input.required<(polymorph: RelationshipPolymorph) => string>();

    /**
     * disables adding and editing entries
     */
    public readonly = input<boolean>(false);

    /**
     * the polymorph entries of the relationship
     */
    public polymorphs = model<RelationshipPolymorph[]>([]);

    /**
     * the dictionary manager service
     */
    public dictionarymanager = inject(dictionarymanager);

    /**
     * the language service
     */
    public language = inject(language);

    /**
     * the modal service
     */
    private modal = inject(modal);

    /**
     * the injector handed to the entry dialog
     */
    private injector = inject(Injector);

    /**
     * opens the dialog to add an entry and appends it to the list
     */
    public addRelated(): void {
        this.modal.openModal('DictionaryManagerRelationshipContainerOneToManyPolymorphAddRelated', true, this.injector).subscribe(modalRef => {
            modalRef.instance.relationship_id = this.relationship().id;
            modalRef.instance.relationshipscope = this.relationship().scope;
            modalRef.instance.newrelated.subscribe((polymorph: RelationshipPolymorph) => {
                if (!polymorph.relationship_name) polymorph.relationship_name = this.buildDefaultName()(polymorph);
                this.polymorphs.set([...this.polymorphs(), polymorph]);
            });
        });
    }

    /**
     * opens the dialog of an entry to edit it and replaces the entry in the list with the saved one
     * @param polymorph
     */
    public editRelated(polymorph: RelationshipPolymorph): void {
        this.modal.openModal('DictionaryManagerRelationshipContainerOneToManyPolymorphAddRelated', true, this.injector).subscribe(modalRef => {
            modalRef.instance.relationshipscope = this.relationship().scope;
            modalRef.instance.editPolymorph(polymorph);
            modalRef.instance.newrelated.subscribe((savedPolymorph: RelationshipPolymorph) => {
                this.polymorphs.set(this.polymorphs().map(p => p.id == savedPolymorph.id ? savedPolymorph : p));
            });
        });
    }

    /**
     * removes an entry from the list
     * @param polymorph
     */
    public deleteRelated(polymorph: RelationshipPolymorph): void {
        this.polymorphs.set(this.polymorphs().filter(p => p.id != polymorph.id));
    }
}
