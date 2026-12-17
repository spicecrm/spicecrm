/**
 * @module WorkbenchModule
 */
import {
  Component, OnInit,
  ChangeDetectionStrategy
} from '@angular/core';
import {modal} from '../../services/modal.service';
import {metadata} from '../../services/metadata.service';
import {modelutilities} from '../../services/modelutilities.service';
import {backend} from '../../services/backend.service';
import {dictionarymanager} from '../services/dictionarymanager.service';
import {DictionaryItem, DictionaryManagerMessage} from "../interfaces/dictionarymanager.interfaces";

@Component({
    selector: 'dictionary-manager-add-item-modal',
    templateUrl: '../templates/dictionarymanageradditemmodal.html',
    changeDetection: ChangeDetectionStrategy.Eager,
    standalone: false
})
export class DictionaryManagerAddItemModal implements OnInit{

    /**
     * reference to the modal self
     */
    public self: any;

    /**
     * the domain definition
     */
    public dictionaryitem: DictionaryItem;

    /**
     * the list of the domains
     */
    public domains: any[] = [];

    /**
     * the list fo the didsctionary items
     */
    public templates: any[] = [];

    /**
     * the type of the item to be added
     */
    public itemtype: 'i' | 't' = 'i';

    /**
     * messages collected
     * @private
     */
    public messages: DictionaryManagerMessage[] = [];

    /**
     * the type tof the current dictionary item
     * currently no deep nesting of templates is allowed so templates cannot be added within templates
     *
     * @private
     */
    public currentType: string;

    constructor(public dictionarymanager: dictionarymanager, public backend: backend, public modal: modal, public metadata: metadata, public modelutilities: modelutilities) {

    }

    public ngOnInit() {
        let currentDefinition = this.dictionarymanager.dictionarydefinitions.find(d => d.id == this.dictionarymanager.currentDictionaryDefinition);
        this.dictionaryitem = {
            id: this.modelutilities.generateGuid(),
            sysdictionarydefinition_id: this.dictionarymanager.currentDictionaryDefinition,
            name: '',
            non_db: 0,
            exclude_from_audited: 0,
            default_value: '',
            required: 0,
            scope: this.dictionarymanager.currentDictionaryScope,
            status: 'd',
            package: currentDefinition.package,
            version: currentDefinition.version,
            duplicate_merge: this.dictionarymanager.currentDictionaryScope == 'g' ? 1 : 0,
            sequence: this.dictionarymanager.dictionaryitems.filter(d => d.sysdictionarydefinition_id == this.dictionarymanager.currentDictionaryDefinition).length
        };

        for (let domain of this.dictionarymanager.domaindefinitions) {
            if(domain.name) {
                this.domains.push({
                    id: domain.id,
                    name: domain.name
                });
            }
        }

        // sort the domain name alphabetically
        this.domains.sort((a, b) => a.name.localeCompare(b.name) > 0 ? 1 : -1);

        // add the other dictioanry items
        for (let template of this.dictionarymanager.dictionarydefinitions) {
            if(template.sysdictionary_type == 'template') {
                this.templates.push({
                    id: template.id,
                    name: template.name
                });
            }
        }

        // sort the domain name alphabetically
        this.templates.sort((a, b) => a.name.localeCompare(b.name) > 0 ? 1 : -1);

        // if scope is not all reset to custom in any case
        if(this.dictionaryitem.scope == 'g' && this.dictionarymanager.changescope != 'all') this.dictionaryitem.scope = 'c';

        // get the current type
        this.currentType = this.dictionarymanager.dictionarydefinitions.find(d => d.id == this.dictionarymanager.currentDictionaryDefinition).sysdictionary_type;

    }

    /**
     * close the modal
     */
    public close() {
        this.self.destroy();
    }

    /**
     * returns the messages for a specific field
     * @param field
     * @private
     */
    public getMessages(field) {
        return this.messages.filter(m => m.field == field);
    }

    /**
     * check if we can save
     *
     * name and fieldtype are defined and name does not exists yet
     *
     */
    get canSave() {
        this.messages = [];

        if (this.itemtype == 'i' && !this.dictionaryitem.name) {
            this.messages.push({field: 'name', message: 'please specifiy the name'});
        }

        if (this.itemtype == 'i' && !this.dictionaryitem.sysdomaindefinition_id) {
            this.messages.push({field: 'sysdomaindefinition_id', message: 'please select a domain'});
        }

        if (this.itemtype == 'i' && this.dictionaryitem.name && this.dictionarymanager.dictionaryitems.find(d => d.name == this.dictionaryitem.name && d.sysdictionarydefinition_id == this.dictionarymanager.currentDictionaryDefinition)) {
            this.messages.push({field: 'name', message: 'name already used'});
        }

        if (!this.dictionaryitem.non_db && this.dictionaryitem.name && this.dictionarymanager.reservedwords && this.dictionarymanager.reservedwords.indexOf(this.dictionaryitem.name.toUpperCase()) >= 0) {
            // add a check if the field in teh domein is non-db -> if yes we are still good to go
            let domainField = this.dictionarymanager.domainfields.find(df => df.sysdomaindefinition_id == this.dictionaryitem.sysdomaindefinition_id && df.name == '{sysdictionaryitems.name}');
            if(domainField && domainField.dbtype != 'non-db') {
                this.messages.push({field: 'name', message: 'name cannot be used (reserved word)'});
            }
        }

        if (this.itemtype == 't' && !this.dictionaryitem.sysdictionary_ref_id) {
            this.messages.push({field: 'sysdictionary_ref_id', message: 'no ref id defined'});
        }

        if (this.itemtype == 't' && this.dictionaryitem.sysdictionary_ref_id && this.dictionarymanager.dictionaryitems.find(d => d.sysdictionary_ref_id == this.dictionaryitem.sysdictionary_ref_id && d.sysdictionarydefinition_id == this.dictionarymanager.currentDictionaryDefinition)) {
            this.messages.push({
                field: 'sysdictionary_ref_id',
                message: 'ref id already used in dictionary definition'
            });
        }

        return this.messages.length == 0;
    }

    /**
     * saves the modal
     */
    public save() {
        if (this.canSave) {

            // handle the itemtype and reset the other option
            if (this.itemtype == 'i') {
                this.dictionaryitem.sysdictionary_ref_id = null;
            } else {
                this.dictionaryitem.name = this.templates.find(t => t.id == this.dictionaryitem.sysdictionary_ref_id).name;
                this.dictionaryitem.sysdomaindefinition_id = null;
            }

            this.dictionaryitem.id = this.modelutilities.generateGuid();
            this.dictionaryitem.sysdictionarydefinition_id = this.dictionarymanager.currentDictionaryDefinition;

            let saveModal = this.modal.await('LBL_SAVING');
            this.backend.postRequest(`dictionary/item/${this.dictionaryitem.id}`, {}, this.dictionaryitem).subscribe({
                next: (res) => {
                    this.dictionarymanager.dictionaryitems = [...this.dictionarymanager.dictionaryitems, this.dictionaryitem];
                    saveModal.emit(true);
                    this.close();
                },
                error: () => {
                    saveModal.emit(true);
                }
            })
        }
    }

    /**
     * reset duplicate merge if the item is non-db
     */
    public onNonDBSet(nonDB: 1 | 0) {
        if (nonDB == 1) {
            this.dictionaryitem.duplicate_merge = 0;
        }
    }
}
