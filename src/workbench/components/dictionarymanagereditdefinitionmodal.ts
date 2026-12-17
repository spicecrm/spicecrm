/**
 * @module WorkbenchModule
 */
import {
  Component,
  ChangeDetectionStrategy
} from '@angular/core';
import {metadata} from '../../services/metadata.service';
import {modelutilities} from '../../services/modelutilities.service';
import {dictionarymanager} from '../services/dictionarymanager.service';
import {DictionaryDefinition} from "../interfaces/dictionarymanager.interfaces";
import {backend} from "../../services/backend.service";
import {view} from "../../services/view.service";

@Component({
    selector: 'dictionary-manager-edit-definition-modal',
    templateUrl: '../templates/dictionarymanagereditdefinitionmodal.html',
    providers: [view],
    changeDetection: ChangeDetectionStrategy.Eager,
    standalone: false
})
export class DictionaryManagerEditDefinitionModal {

    /**
     * reference to the modal self
     */
    public self: any;

    /**
     * the domain definition
     */
    public dictionarydefinition: DictionaryDefinition;

    constructor(public dictionarymanager: dictionarymanager, public metadata: metadata, public modelutilities: modelutilities, public backend: backend) {

    }

    /**
     * close the modal
     */
    public close() {
        this.self.destroy();
    }

    /**
     * returns if the content type is a config table
     */
    get isConfig(){
        return this.dictionarydefinition.sysdictionary_contenttype == 'config' || this.dictionarydefinition.sysdictionary_contenttype == 'custom_config';
    }

    /**
     * saves the definition changes
     */
    public save() {
        this.dictionarymanager.dictionarydefinitions.some(d => {
           if (d.id != this.dictionarydefinition.id) return false;
           d.package = this.dictionarydefinition.package;
           d.version = this.dictionarydefinition.version;
           d.sysdictionary_contenttype = this.dictionarydefinition.sysdictionary_contenttype;
            this.backend.postRequest(`dictionary/definition/${this.dictionarydefinition.id}`, {}, this.dictionarydefinition).subscribe({
                next: (res) => {
                    this.close();
                },
                error: () => {
                    this.close();
                }
            })
           return true;
        });
    }
}
