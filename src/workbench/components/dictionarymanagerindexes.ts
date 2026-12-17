/**
 * @module WorkbenchModule
 */
import {
  Component, Injector,
  ChangeDetectionStrategy, inject, signal
} from '@angular/core';
import {modelutilities} from '../../services/modelutilities.service';
import {backend} from '../../services/backend.service';
import {broadcast} from '../../services/broadcast.service';
import {modal} from '../../services/modal.service';
import {metadata} from '../../services/metadata.service';
import {language} from '../../services/language.service';


import {dictionarymanager} from '../services/dictionarymanager.service';
import {DictionaryIndex, DictionaryItem} from "../interfaces/dictionarymanager.interfaces";

/**
 * displays the indexes related to the dictionary definition selected
 */
@Component({
    selector: 'dictionary-manager-indexes',
    templateUrl: '../templates/dictionarymanagerindexes.html',
    changeDetection: ChangeDetectionStrategy.Eager,
    standalone: false
})
export class DictionaryManagerIndexes {
    /**
     * the dictionary manager service
     */
    public dictionarymanager = inject(dictionarymanager);
    /**
     * the backend service
     */
    public backend = inject(backend);
    /**
     * the metadata service
     */
    public metadata = inject(metadata);
    /**
     * the language service
     */
    public language = inject(language);
    /**
     * the modal service
     */
    public modal = inject(modal);
    /**
     * the injector handed to the modals
     */
    public injector = inject(Injector);
    /**
     * the model utilities service
     */
    public modelutilities = inject(modelutilities);
    /**
     * the term filtering the indexes by their name or their fields
     */
    public filterTerm = signal<string>('');
    /**
     * whether the panel listing the fields is shown
     */
    public isFieldPanelOpen = signal<boolean>(false);
    /**
     * the dictionary item the indexes are filtered by
     */
    public selectedFieldId = signal<string>(null);
    /**
     * the term filtering the fields of the field panel by their name
     */
    public fieldFilterTerm = signal<string>('');
    /**
     * whether the field panel lists only the fields that are part of an index or of a relationship without an index
     */
    public isIndexedOnly = signal<boolean>(false);

    /**
     * gets the indexes of the current definition matching the filter, sorted by name
     */
    get dictionaryIndexes(): DictionaryIndex[] {

        // return an empty array when no DictionaryDefinition is set
        if (!this.dictionarymanager.currentDictionaryDefinition) return [];

        let objectIndexes =  this.dictionarymanager.dictionaryindexes.filter(d => d.sysdictionarydefinition_id == this.dictionarymanager.currentDictionaryDefinition && this.matchesFilter(d));

        return objectIndexes.sort((a, b) => a.name.localeCompare(b.name) ? 1 : -1);
    }

    /**
     * gets the indexes of the templates of the current definition matching the filter
     */
    get dictionaryIndexesForTemplates(): {relatedTemplateId: string, indexes: DictionaryIndex[]}[] {
        return this.getTemplateIds()
            .map(templateId => ({relatedTemplateId: templateId, indexes: this.dictionarymanager.dictionaryindexes.filter(d => d.sysdictionarydefinition_id == templateId && this.matchesFilter(d))}))
            .filter(related => related.indexes.length > 0);
    }

    /**
     * gets the fields of the current definition and its templates with the number of indexes and the relationships each one is part of, in the order of the item list, filtered by the field search and the filter keeping only indexed fields and related fields without an index
     */
    get indexFields(): {id: string, name: string, indexCount: number, relationships: {name: string, otherName: string}[], isMissingIndex: boolean}[] {
        if (!this.dictionarymanager.currentDictionaryDefinition) return [];
        const definitionIds = [this.dictionarymanager.currentDictionaryDefinition, ...this.getTemplateIds()];
        const indexIds = new Set<string>(this.dictionarymanager.dictionaryindexes.filter(index => definitionIds.includes(index.sysdictionarydefinition_id)).map(index => index.id));
        const counts = new Map<string, number>();
        this.dictionarymanager.dictionaryindexitems.filter(indexItem => indexIds.has(indexItem.sysdictionaryindex_id)).forEach(indexItem => counts.set(indexItem.sysdictionaryitem_id, (counts.get(indexItem.sysdictionaryitem_id) ?? 0) + 1));
        const bySequence = (a: DictionaryItem, b: DictionaryItem): number => a.sequence > b.sequence ? 1 : -1;
        const itemsOf = (definitionId: string): DictionaryItem[] => this.dictionarymanager.dictionaryitems.filter(item => item.sysdictionarydefinition_id == definitionId).sort(bySequence);
        return itemsOf(this.dictionarymanager.currentDictionaryDefinition)
            .flatMap(item => item.sysdictionary_ref_id ? itemsOf(item.sysdictionary_ref_id) : [item])
            .filter(item => !item.sysdictionary_ref_id && item.non_db != 1)
            .map(item => {
                const indexCount = counts.get(item.id) ?? 0;
                const relationships = this.getFieldRelationships(item.id);
                return {id: item.id, name: item.name, indexCount, relationships, isMissingIndex: indexCount == 0 && relationships.length > 0};
            })
            .filter(field => (!this.isIndexedOnly() || field.indexCount > 0 || field.isMissingIndex) && (!this.fieldFilterTerm() || field.name.toLowerCase().includes(this.fieldFilterTerm().toLowerCase())));
    }

    /**
     * filters the indexes by the given field, a second click on the same field removes the filter
     * @param fieldId
     */
    public toggleField(fieldId: string): void {
        this.selectedFieldId.set(this.selectedFieldId() === fieldId ? null : fieldId);
    }

    /**
     * shows or hides the field panel, hiding it removes the field filter
     */
    public toggleFieldPanel(): void {
        this.isFieldPanelOpen.set(!this.isFieldPanelOpen());
        if (!this.isFieldPanelOpen()) this.selectedFieldId.set(null);
    }

    /**
     * returns the relationships of the current definition using the given item as key or join table column, with the definition on the other side
     * @param itemId
     */
    private getFieldRelationships(itemId: string): {name: string, otherName: string}[] {
        const definitionId = this.dictionarymanager.currentDictionaryDefinition;
        const relationships: {name: string, otherName: string}[] = [];
        this.dictionarymanager.dictionaryrelationships.filter(relationship => relationship.deleted != 1).forEach(relationship => {
            let otherId: string;
            if (relationship.lhs_sysdictionarydefinition_id == definitionId && relationship.lhs_sysdictionaryitem_id == itemId) otherId = relationship.rhs_sysdictionarydefinition_id;
            else if (relationship.rhs_sysdictionarydefinition_id == definitionId && relationship.rhs_sysdictionaryitem_id == itemId) otherId = relationship.lhs_sysdictionarydefinition_id;
            else if (relationship.join_sysdictionarydefinition_id == definitionId && relationship.join_lhs_sysdictionaryitem_id == itemId) otherId = relationship.lhs_sysdictionarydefinition_id;
            else if (relationship.join_sysdictionarydefinition_id == definitionId && relationship.join_rhs_sysdictionaryitem_id == itemId) otherId = relationship.rhs_sysdictionarydefinition_id;
            else return;
            relationships.push({name: relationship.relationship_name || relationship.name, otherName: otherId ? this.dictionarymanager.getDictionaryDefinitionName(otherId) : ''});
        });
        return relationships.sort((a, b) => a.name.localeCompare(b.name));
    }

    /**
     * returns the ids of the templates the current definition uses
     */
    private getTemplateIds(): string[] {
        return this.dictionarymanager.dictionaryitems.filter(d => d.sysdictionary_ref_id && d.sysdictionarydefinition_id == this.dictionarymanager.currentDictionaryDefinition).map(d => d.sysdictionary_ref_id);
    }

    /**
     * whether an index contains the selected field and matches the filter term by its name or one of its fields
     * @param index
     */
    private matchesFilter(index: DictionaryIndex): boolean {
        const indexItems = this.dictionarymanager.dictionaryindexitems.filter(indexItem => indexItem.sysdictionaryindex_id == index.id);
        if (this.selectedFieldId() && !indexItems.some(indexItem => indexItem.sysdictionaryitem_id == this.selectedFieldId())) return false;
        const term = this.filterTerm().toLowerCase();
        return !term || index.name.toLowerCase().includes(term) || this.getIndexFields(index.id).toLowerCase().includes(term);
    }

    /**
     * returns the status of the current definiton
     *
     * we can only activate when the definition is active as well
     */
    get definitionStatus(){
        return this.dictionarymanager.dictionarydefinitions.find(d => d.id == this.dictionarymanager.currentDictionaryDefinition).status;
    }

    /**
     * sets the status and also cfreates or drops the index
     *
     * @param index
     * @param status
     */
    public setStatus(index, status){
        let loadingModal;
        switch(status){
            case 'a':
                loadingModal = this.modal.await('LBL_EXECUTING');
                this.backend.postRequest(`dictionary/index/${index.id}/activate`).subscribe({
                    next: () => {
                        this.dictionarymanager.handleAfterActivate();
                        index.status = status;
                        loadingModal.emit(true);
                    },
                    error: () => {
                        this.dictionarymanager.toast.sendToast('ERR_FAILED_TO_EXECUTE', 'error');
                        loadingModal.emit(true);
                    }
                })
                break;
            case 'i':
                loadingModal = this.modal.await('LBL_EXECUTING');
                this.backend.deleteRequest(`dictionary/index/${index.id}/activate`).subscribe({
                    next: () => {
                        this.dictionarymanager.handleAfterActivate();
                        index.status = status;
                        loadingModal.emit(true);
                    },
                    error: () => {
                        this.dictionarymanager.toast.sendToast('ERR_FAILED_TO_EXECUTE', 'error');
                        loadingModal.emit(true);
                    }
                })
                break;
            default:
                index.status = status;
        }
    }

    public translateIndexName(indexname: string){
        return indexname.replace('{tablename}', this.dictionarymanager.getCurrentDefinition().tablename);
    }

    /**
     * react to the click to add a new dictionary definition
     */
    public addIndex(event: MouseEvent) {
        event.stopPropagation();
        this.modal.openModal('DictionaryManagerIndexAddType', true, this.injector);
    }

    /**
     * react to the click to edit a dictionary definition
     */

    public editIndex(index: DictionaryIndex) {
        this.modal.openModal('DictionaryManagerIndexEdit', true, this.injector).subscribe({
            next: (modalRef) => {
                modalRef.instance.index = index;
            }
        });
    }

    /**
     * prompts the user and delets the dictionary definition
     *
     * @param event
     * @param id
     */
    public deleteIndex(event: MouseEvent, id: string) {
        event.stopPropagation();
        this.modal.prompt('confirm', this.language.getLabel('MSG_DELETE_RECORD', '', 'long'), this.language.getLabel('MSG_DELETE_RECORD')).subscribe(answer => {
            if (answer) {
                let deleteModal = this.modal.await('LBL_DELETING');
                this.backend.deleteRequest(`dictionary/index/${id}`).subscribe({
                    next: (res) => {
                        let i = this.dictionarymanager.dictionaryindexes.findIndex(f => f.id == id);
                        this.dictionarymanager.dictionaryindexes.splice(i, 1);
                        // handle the items
                        this.dictionarymanager.dictionaryindexitems.filter(i => i.sysdictionaryindex_id == id).forEach(i => {
                            let index = this.dictionarymanager.dictionaryindexitems.findIndex(ti => ti.id == i.id);
                            this.dictionarymanager.dictionaryindexitems.splice(index, 1);
                        })
                        deleteModal.emit(true);
                    },
                    error: () => {
                        this.dictionarymanager.toast.sendToast('ERR_FAILED_TO_EXECUTE', 'error');
                        deleteModal.emit(true);
                    }
                });
            }
        });
    }

    /**
     * returns a list of index fields
     * @param indexid
     * @private
     */
    public getIndexFields(indexid: string): string {
        let indexfields = [];

        for (let field of this.dictionarymanager.dictionaryindexitems.filter(i => i.sysdictionaryindex_id == indexid).sort((a, b) => a.sequence > b.sequence ? 1 : -1)) {
            let name = this.dictionarymanager.dictionaryitems.find(di => di.id == field.sysdictionaryitem_id)?.name;
            if (name) indexfields.push(name);
        }

        return indexfields.join();
    }

    /**
     * sets the current active id
     *
     * @param id
     */
    public setActiveId(id) {
        this.dictionarymanager.currentDictionaryIndex = id;
    }
}
