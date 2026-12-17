/**
 * @module WorkbenchModule
 */
import {Component, ComponentRef, inject, input, output, ChangeDetectionStrategy} from '@angular/core';
import {backend} from '../../services/backend.service';
import {modal} from '../../services/modal.service';


import {dictionarymanager} from '../services/dictionarymanager.service';
import {DictionaryItem} from "../interfaces/dictionarymanager.interfaces";

/**
 * lets the columns a table carries beyond its dictionary definition be picked and dropped from the database
 */
@Component({
    selector: 'dictionary-manager-deletefields-modal',
    templateUrl: '../templates/dictionarymanagerdeletefieldsmodal.html',
    changeDetection: ChangeDetectionStrategy.Eager,
    standalone: false
})
export class DictionaryManagerDeleteFieldsModal {

    /**
     * the table to drop the columns from, defaults to the table of the definition currently selected in the manager
     */
    public tablename = input<string>();

    /**
     * emits the names of the columns once they have been dropped
     */
    public response = output<string[]>();

    /**
     * the columns to choose from
     */
    public items: DictionaryItem[] = [];

    /**
     * modal wrapper, set by the modal service when the component is created
     */
    private self: ComponentRef<this>;

    /**
     * the dictionary manager service
     */
    public dictionarymanager = inject(dictionarymanager);

    /**
     * the backend service
     */
    public backend = inject(backend);

    /**
     * the modal service
     */
    public modal = inject(modal);

    /**
     * true as long as at least one column is selected
     */
    get canDelete(){
        return this.items.filter(i => i.selected).length > 0;
    }

    /**
     * drops the selected columns from the table and closes, without asking again
     */
    public delete(){
        let fields = this.items.filter(i => i.selected).map(i => i.name);
        this.backend.deleteRequest(`dictionary/columns/${this.getTablename()}`, {fields}).subscribe({
            next: (res) => {
                // the backend drops the selected columns in a single statement, so a successful request
                // means every one of them is gone
                this.response.emit(fields);
                this.close();
            }
        })
    }

    /**
     * closes the modal
     */
    public close(){
        this.self.destroy();
    }

    /**
     * the table to drop the columns from, falling back to the definition currently selected in the manager
     */
    private getTablename(): string {
        return this.tablename() ?? this.dictionarymanager.dictionarydefinitions.find(d => d.id == this.dictionarymanager.currentDictionaryDefinition).tablename;
    }

}
