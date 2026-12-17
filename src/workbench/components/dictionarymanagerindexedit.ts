import {Component, Input, OnInit, ChangeDetectionStrategy} from "@angular/core";
import {modelutilities} from '../../services/modelutilities.service';
import {backend} from '../../services/backend.service';
import {dictionarymanager} from "../services/dictionarymanager.service";
import {
    DictionaryDefinition,
    DictionaryIndex,
    DictionaryIndexItem,
    DictionaryItem
} from "../interfaces/dictionarymanager.interfaces";
import {metadata} from "../../services/metadata.service";
import {modal} from "../../services/modal.service";

@Component({
    selector: 'dictionary-manager-index-edit',
    templateUrl: '../templates/dictionarymanagerindexedit.html',
    changeDetection: ChangeDetectionStrategy.Eager,
    standalone: false
})
export class DictionaryManagerIndexEdit implements OnInit {

    public self: any;
    @Input() public index: DictionaryIndex;

    public availableDictionaryItems: DictionaryItem[] = [];
    public indexDictionaryItems = new Map<string, DictionaryItem>();
    public indexItems: DictionaryIndexItem[] = [];

    public dictionaryItemId: string;
    public dictionaryForeignDefinitionId: string;
    public dictionaryForeignItemId: string;

    constructor( public dictionarymanager: dictionarymanager, public modal: modal, public metadata: metadata, public modelutilities: modelutilities, public backend: backend) {}

    ngOnInit() {
        if (this.index) {
            this.populateItems();
        }
    }
    public close() {
        this.self.destroy();
    }

    private populateItems() {
        // Get all items for the current dictionary definition
        const allIDictionaryItems = this.dictionarymanager.getDictionaryDefinitionItems(this.index.sysdictionarydefinition_id).filter(item => item.non_db != 1)
            .sort((a, b) => a.name.localeCompare(b.name));

        if (this.index.indextype === 'foreign') {
            const foreignItem = this.dictionarymanager.dictionaryindexitems
                .find(item => item.sysdictionaryindex_id === this.index.id);
            if (foreignItem) {
                this.dictionaryItemId = foreignItem.sysdictionaryitem_id;
                this.dictionaryForeignDefinitionId = foreignItem.sysdictionaryforeigndefinition_id;
                this.dictionaryForeignItemId = foreignItem.sysdictionaryforeignitem_id;

                // Ensure the selected item is in availableDictionaryItems
                this.availableDictionaryItems = allIDictionaryItems;
            }
        } else {
            // Existing logic for non-foreign indexes
            const indexItems = this.dictionarymanager.dictionaryindexitems
                .filter(item => item.sysdictionaryindex_id === this.index.id);

            this.indexItems = indexItems.map(i => ({...i}));

            indexItems.forEach(indexItem => {

                const dicItem = allIDictionaryItems.find(i => i.id === indexItem.sysdictionaryitem_id);

                if (!dicItem) return;

                this.indexDictionaryItems.set(dicItem.id, dicItem);
            });

            this.availableDictionaryItems = allIDictionaryItems.filter(dicItem =>
                !indexItems.some(indexItem => indexItem.sysdictionaryitem_id === dicItem.id)
            );
        }
    }

    public onFieldDrop(event) {

        if (event.previousContainer === event.container) return;

        const dropInIndexItemsList = event.container.data instanceof Map;

        if (dropInIndexItemsList) {

            event.previousContainer.data.splice(event.previousIndex, 1);

            let indexItem = this.dictionarymanager.dictionaryindexitems
                .find(item => item.sysdictionaryindex_id === this.index.id && item.sysdictionaryitem_id === event.item.data.id);

            if (!indexItem) {
                indexItem = {
                    id: this.modelutilities.generateGuid(), // Use existing ID if available
                    scope: this.index.scope,
                    status: this.index.status,
                    sysdictionaryindex_id: this.index.id,
                    sysdictionaryitem_id: event.item.data.id,
                    sequence: event.currentIndex,
                    version: this.index.version,
                    package: this.index.package
                }
            }

            this.indexItems.splice(event.currentIndex, 0, {...indexItem});
            this.indexDictionaryItems.set(event.item.data.id, event.item.data);

        } else {
            event.container.data.splice(event.currentIndex, 0, this.indexDictionaryItems.get(event.item.data.sysdictionaryitem_id));
            this.indexDictionaryItems.delete(event.item.data.sysdictionaryitem_id);
            this.indexItems.splice(event.previousIndex, 1);
        }
    }

    canSave(){
        // Validate the index name format (only Latin letters, digits, and underscores)
        const namePattern = /^[a-zA-Z0-9_]+$/;
        if (!namePattern.test(this.index.name)) return false;

        // for non-foreign we need to have fields
        if (this.index.indextype != 'foreign' && this.indexDictionaryItems.size == 0) return false;

        // for foreign we need to have the remote field
        if (this.index.indextype == 'foreign' && (!this.dictionaryItemId || !this.dictionaryForeignItemId)) return false;

        return true;
    }

    public save() {
        let toSave;
        if (this.index.indextype === 'foreign') {
            // Handle foreign type as before
            toSave = {
                index: {
                    ...this.index,
                    status: this.index.status
                },
                items: [{
                    id: this.modelutilities.generateGuid(),
                    scope: this.index.scope,
                    status: this.index.status,
                    sysdictionaryindex_id: this.index.id,
                    sysdictionaryitem_id: this.dictionaryItemId,
                    sysdictionaryforeigndefinition_id: this.dictionaryForeignDefinitionId,
                    sysdictionaryforeignitem_id: this.dictionaryForeignItemId,
                    sequence: 0,
                    version: this.index.version,
                    package: this.index.package
                }]
            };
        } else {

            toSave = {
                index: { ...this.index },
                items: this.indexItems
            };
        }

        let saveModal = this.modal.await('LBL_SAVING');
        this.backend.postRequest(`dictionary/index/${this.index.id}`, {}, toSave).subscribe({
            next: (res) => {

                const existingIndex = this.dictionarymanager.dictionaryindexes.findIndex(i => i.id === this.index.id);

                if (existingIndex !== -1) {
                    this.dictionarymanager.dictionaryindexes[existingIndex] = { ...toSave.index };
                } else {
                    this.dictionarymanager.dictionaryindexes.push({ ...toSave.index });
                }

                // Update dictionary items to reflect saved state
                this.dictionarymanager.dictionaryindexitems = this.dictionarymanager.dictionaryindexitems.filter(
                    item => item.sysdictionaryindex_id !== this.index.id
                ).concat(this.indexItems);

                saveModal.emit(true);
                saveModal.complete();
                this.close();
            },
            error: () => {
                saveModal.emit(true);
                saveModal.complete();
            }
        });
    }

    get foreignDefinitions(): DictionaryDefinition[]{
        return this.dictionarymanager.dictionarydefinitions.filter(d => d.sysdictionary_type != 'template').sort((a, b) => a.name.localeCompare(b.name))
    }

    /**
     * a getter for the foreign dictioanry items
     */
    get foreignItems(): DictionaryItem[]{
        return this.dictionarymanager.getDictionaryDefinitionItems(this.dictionaryForeignDefinitionId).sort((a, b) => a.name.localeCompare(b.name));
    }
}
